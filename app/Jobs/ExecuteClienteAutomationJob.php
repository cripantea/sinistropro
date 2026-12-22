<?php

namespace App\Jobs;

use App\Mail\AutomazioneNotificaMail;
use App\Models\Automation;
use App\Models\Cliente;
use App\Models\Veicolo;
use App\Models\WhatsappSession;
use App\Services\AutomationPlanner;
use App\Support\AllegatiEmail;
use App\Services\TenantMailerResolver;
use App\Services\WhatsappInvio;
use App\Services\WhatsappCloudApiClient;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;

class ExecuteClienteAutomationJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries  = 3;
    public int $backoff = 30;

    public function __construct(
        public readonly Cliente    $cliente,
        public readonly Automation $automation,
        public readonly string     $fieldName,
        public readonly ?array     $override = null,
        public readonly ?Veicolo   $veicolo = null,
    ) {
        $this->onQueue('automations');
    }

    public function handle(TenantMailerResolver $mailer, AutomationPlanner $planner): void
    {
        $cliente    = Cliente::with('tenant')->findOrFail($this->cliente->id);
        $automation = $this->automation;

        // Abbonamento non attivo: sola lettura, nessun messaggio automatico.
        if (! $cliente->tenant->hasAccess()) {
            return;
        }

        $veicolo    = $this->veicolo ? Veicolo::acrossAllTenants()->find($this->veicolo->id) : null;
        if ($this->veicolo && ! $veicolo) {
            return; // veicolo eliminato nel frattempo
        }
        $fieldValue = AutomationPlanner::valoreData($cliente, $this->fieldName, $veicolo);

        // Con override (conferma dell'utente) si usano esattamente i destinatari scelti;
        // altrimenti il cliente dell'anagrafica.
        $recipients = $this->override['recipients'] ?? [['name' => $cliente->nome, 'email' => $cliente->email, 'phone' => $cliente->telefono]];

        $allegati = $automation->channel === 'whatsapp' ? [] : AllegatiEmail::contenuti($automation);

        foreach ($recipients as $r) {
            $compiled = $planner->compileCliente($automation->message_template, $cliente, $fieldValue, $veicolo);
            // {nome_cliente} = nome del destinatario scelto, se diverso dal cliente
            if (! empty($r['name']) && $r['name'] !== $cliente->nome) {
                $compiled = str_replace($cliente->nome, $r['name'], $compiled);
            }

            if (in_array($automation->channel, ['email', 'both'], true)) {
                $this->sendEmail($r['email'] ?? null, $r['name'] ?? null, $compiled, $cliente, $mailer, $this->override['cc'] ?? [], $allegati, $veicolo);
            }

            if (in_array($automation->channel, ['whatsapp', 'both'], true)) {
                $this->sendWhatsapp($r['phone'] ?? null, $compiled, $cliente, $fieldValue, $veicolo);
            }
        }

        Log::info('ExecuteClienteAutomationJob: eseguito', [
            'cliente_id'    => $cliente->id,
            'automation_id' => $automation->id,
            'field'         => $this->fieldName,
            'veicolo_id'    => $veicolo?->id,
            'destinatari'   => count($recipients),
            'confermata'    => $this->override !== null,
        ]);
    }

    private function sendEmail(?string $email, ?string $name, string $compiled, Cliente $cliente, TenantMailerResolver $mailer, array $cc = [], array $allegati = [], ?Veicolo $veicolo = null): void
    {
        if (! $email) {
            Log::warning('ExecuteClienteAutomationJob: email mancante', ['cliente_id' => $cliente->id]);
            $mailer->registraSaltata($cliente->tenant_id, "Cliente \"{$cliente->nome}\" senza email.", ['tipo' => 'promemoria_cliente', 'automation_id' => $this->automation->id]);
            return;
        }

        // Mittente/SMTP del tenant (come ExecuteAutomationJob): il mailer di default
        // non è configurato per i tenant e l'invio non partirebbe.
        $mailer->send(
            $cliente->tenant,
            $email,
            new AutomazioneNotificaMail(
                emailSubject:  app(\App\Services\AutomationPlanner::class)->oggettoCliente($this->automation, $cliente, $this->fieldName, $veicolo),
                compiledBody:  $compiled,
                tenantName:    $cliente->tenant?->name ?? '',
                documentLinks: [],
                firma:         \App\Models\EmailFirma::predefinitaPer($cliente->tenant),
                allegati:      $allegati,
            ),
            $cc,
            ['tipo' => 'promemoria_cliente', 'automation_id' => $this->automation->id]
        );
    }

    private function sendWhatsapp(?string $phone, string $compiled, Cliente $cliente, ?string $valore, ?Veicolo $veicolo): void
    {
        if (! $phone) {
            Log::warning('ExecuteClienteAutomationJob: telefono mancante', ['cliente_id' => $cliente->id]);
            return;
        }

        $template = $this->automation->whatsappTemplate;
        $planner = app(AutomationPlanner::class);
        $valori = $template
            ? array_map(fn ($codice) => $planner->compileCliente($codice, $cliente, $valore, $veicolo), $template->parametri($this->automation->whatsapp_params ?: null))
            : [];

        $esito = app(WhatsappInvio::class)->invia($cliente->tenant_id, $phone, $compiled, $template, $valori, null, null, $cliente->nome);
        if (! $esito['ok']) {
            Log::error('ExecuteClienteAutomationJob: WhatsApp non inviato', ['cliente_id' => $cliente->id, 'errore' => $esito['errore']]);
        }
    }

    public function failed(\Throwable $exception): void
    {
        // Nel Registro email, così l'agenzia sa quale file ricaricare.
        if (str_starts_with($exception->getMessage(), 'Allegato «')) {
            app(TenantMailerResolver::class)->registraSaltata($this->cliente->tenant_id, $exception->getMessage(), ['tipo' => 'promemoria_cliente', 'automation_id' => $this->automation->id]);
        }

        Log::error('ExecuteClienteAutomationJob: job fallito', [
            'cliente_id'    => $this->cliente->id,
            'automation_id' => $this->automation->id,
            'errore'        => $exception->getMessage(),
        ]);
    }
}
