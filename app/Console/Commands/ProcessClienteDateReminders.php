<?php

namespace App\Console\Commands;

use App\Jobs\ExecuteClienteAutomationJob;
use App\Models\Automation;
use App\Models\AutomationRun;
use App\Models\Cliente;
use App\Models\Tenant;
use App\Models\Veicolo;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;

/**
 * Scansiona ogni tenant con la feature `clienti` abilitata e, per ogni automazione
 * di tipo `cliente_date_field` attiva, trova i clienti il cui campo data corrisponde
 * a (oggi + days_before) e dispatcha ExecuteClienteAutomationJob.
 *
 * Le date del veicolo (watched_field "veicolo.scadenza_revisione") si cercano sui veicoli del
 * tenant; days_before = -1 significa "il 1° del mese della scadenza".
 *
 * Esempio:
 *   - automation: watched_field=scadenza_patente, days_before=30, channel=whatsapp
 *   - oggi=2026-09-29 → cerca clienti con scadenza_patente=2026-10-29
 */
class ProcessClienteDateReminders extends Command
{
    protected $signature = 'app:process-cliente-date-reminders
                            {--dry-run : Simula senza accodare job}
                            {--tenant= : Esegui solo per un tenant specifico (ID)}';

    protected $description = 'Dispatcha automazioni WA/email per scadenze date nei campi cliente.';

    public function handle(): int
    {
        $oggi     = today();
        $isDry    = $this->option('dry-run');
        $tenantId = $this->option('tenant');

        $this->info("▶ ProcessClienteDateReminders — {$oggi->toDateString()}" . ($isDry ? ' [DRY-RUN]' : ''));

        $dispatched = 0;
        $skipped    = 0;

        $tenantsQuery = Tenant::query();
        if ($tenantId) {
            $tenantsQuery->where('id', (int) $tenantId);
        }

        $tenantsQuery->chunk(50, function ($tenants) use ($oggi, $isDry, &$dispatched, &$skipped): void {
            foreach ($tenants as $tenant) {
                if (! $tenant->hasFeature('clienti')) {
                    continue;
                }

                $automations = Automation::where('tenant_id', $tenant->id)
                    ->where('trigger_type', 'cliente_date_field')
                    ->where('is_active', true)
                    ->get();

                if ($automations->isEmpty()) {
                    continue;
                }

                foreach ($automations as $automation) {
                    $field = $automation->watched_field;

                    if (! $field) {
                        continue;
                    }

                    // "Il 1° del mese": tutte le scadenze del mese in corso. Gira anche il 2 e il 3
                    // (se il server ha saltato un giorno); la chiave per mese evita i doppioni.
                    $inizioMese = $automation->days_before === Automation::INIZIO_MESE;
                    if ($inizioMese && $oggi->day > 3) {
                        continue;
                    }
                    $targetDate = $inizioMese ? $oggi->format('Y-m') : $oggi->copy()->addDays($automation->days_before)->toDateString();
                    $nelPeriodo = fn (?string $valore) => $valore !== null && ($inizioMese ? str_starts_with($valore, $targetDate) : $valore === $targetDate);

                    if ($automation->suVeicolo()) {
                        $colonna = substr($field, 8);
                        $query = Veicolo::acrossAllTenants()->with('cliente')->where('tenant_id', $tenant->id);
                        $inizioMese
                            ? $query->whereBetween($colonna, [$oggi->copy()->startOfMonth()->toDateString(), $oggi->copy()->endOfMonth()->toDateString()])
                            : $query->whereDate($colonna, $targetDate);

                        $query->chunkById(100, function ($veicoli) use ($automation, $field, $targetDate, $isDry, &$dispatched, &$skipped): void {
                            foreach ($veicoli as $veicolo) {
                                if (! $veicolo->cliente) {
                                    $skipped++;
                                    continue;
                                }
                                if ($isDry) {
                                    $this->line("   [DRY-RUN] Veicolo #{$veicolo->id} ({$veicolo->targa}, {$veicolo->cliente->nome}) → automation #{$automation->id} NON accodata.");
                                    $dispatched++;
                                    continue;
                                }
                                // Una volta sola per veicolo e scadenza (o mese).
                                if (! AutomationRun::prima($automation, 'veicolo', $veicolo->id, $targetDate)) {
                                    $skipped++;
                                    continue;
                                }
                                ExecuteClienteAutomationJob::dispatch($veicolo->cliente, $automation, $field, null, $veicolo);
                                $dispatched++;
                            }
                        });

                        continue;
                    }

                    // Carica tutti i clienti del tenant e filtra in PHP per compatibilità SQLite.
                    // In MySQL/prod si potrebbe usare JSON_EXTRACT per un indice più efficiente.
                    Cliente::acrossAllTenants()
                        ->where('tenant_id', $tenant->id)
                        ->whereNotNull('custom_fields')
                        ->chunk(100, function ($clienti) use ($automation, $field, $targetDate, $nelPeriodo, $isDry, &$dispatched, &$skipped): void {
                            foreach ($clienti as $cliente) {
                                $value = $cliente->custom_fields[$field] ?? null;

                                if (! $nelPeriodo($value)) {
                                    $skipped++;
                                    continue;
                                }

                                if ($isDry) {
                                    $this->line("   [DRY-RUN] Cliente #{$cliente->id} ({$cliente->nome}) → automation #{$automation->id} NON accodata.");
                                    $dispatched++;
                                    continue;
                                }

                                // Una volta sola per cliente e data, anche se il comando gira due volte.
                                if (! AutomationRun::prima($automation, 'cliente', $cliente->id, $targetDate)) {
                                    $skipped++;
                                    continue;
                                }

                                ExecuteClienteAutomationJob::dispatch($cliente, $automation, $field);
                                $dispatched++;
                            }
                        });
                }
            }
        });

        $this->info("✔ Completato: {$dispatched} job accodati, {$skipped} clienti saltati.");

        Log::info('ProcessClienteDateReminders completato', [
            'data'       => $oggi->toDateString(),
            'dispatched' => $dispatched,
            'skipped'    => $skipped,
            'dry_run'    => $isDry,
        ]);

        return Command::SUCCESS;
    }
}
