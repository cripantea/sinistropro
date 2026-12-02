<?php

namespace App\Jobs;

use App\Mail\AutomazioneNotificaMail;
use App\Models\Automation;
use App\Models\Pratica;
use App\Models\WhatsappSession;
use App\Services\AutomationPlanner;
use App\Support\AllegatiEmail;
use App\Services\TenantMailerResolver;
use App\Services\WhatsappCloudApiClient;
use App\Services\WhatsappInvio;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;

class ExecuteAutomationJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries  = 3;
    public int $backoff = 30;

    /**
     * @param  array{recipients: array, cc: array}|null  $override  Destinatari/CC decisi dall'utente
     *         nella finestra di conferma. Se presente sostituisce quelli calcolati dall'automazione.
     */
    public function __construct(
        public readonly Pratica    $pratica,
        public readonly Automation $automation,
        public readonly ?array     $override = null,
    ) {
        $this->onQueue('automations');
    }

    public function handle(TenantMailerResolver $mailer, AutomationPlanner $planner): void
    {
        $pratica = Pratica::with([
            'tenant',
            'utenteCreatore',
            'currentStatus',
            'allegati',
            'cliente',
            'ispezioni' => fn ($q) => $q->latest()->limit(1)->with(['peritoContatto', 'carrozzeriaContatto', 'assegnatoa', 'carrozzeria']),
        ])->findOrFail($this->pratica->id);

        // Abbonamento non attivo: sola lettura, nessun messaggio automatico.
        if (! $pratica->tenant->hasAccess()) {
            return;
        }

        $automation = $this->automation->loadMissing('documentCategories');

        if ($this->override !== null) {
            $recipientsTo = $this->override['recipients'] ?? [];
            $ccEmails     = $this->override['cc'] ?? [];
        } else {
            $recipientsTo = $planner->defaultRecipientsPratica($pratica, $automation);
            $ccEmails     = array_column($planner->defaultCc($automation), 'email');
        }

        // Teniamo solo chi ha un recapito utilizzabile sul canale scelto.
        $recipientsTo = array_values(array_filter($recipientsTo, fn ($r) => $this->hasContactFor($automation->channel, $r)));

        if (empty($recipientsTo)) {
            Log::warning('ExecuteAutomationJob: nessun destinatario utilizzabile, skip', [
                'pratica_id'    => $pratica->id,
                'automation_id' => $automation->id,
            ]);
            $mailer->registraSaltata(
                $pratica->tenant_id,
                'Nessun destinatario con recapito valido (cliente senza email/telefono, o carrozzeria/perito non assegnato).',
                $this->logContext($pratica)
            );

            return;
        }

        $documentLinks = $planner->documentLinks($pratica, $automation);
        // Letti una volta per tutti i destinatari; servono solo alle email.
        $allegati = $automation->channel === 'whatsapp' ? [] : AllegatiEmail::contenuti($automation);

        foreach ($recipientsTo as $recipient) {
            $compiledMessage = $planner->compilePratica($automation->message_template, $pratica, $recipient['name'] ?? null);
            $this->sendViaChannel($automation->channel, $recipient, $compiledMessage, $pratica, $documentLinks, $ccEmails, $mailer, $allegati);
        }

        Log::info('ExecuteAutomationJob: eseguito con successo', [
            'pratica_id'    => $pratica->id,
            'automation_id' => $automation->id,
            'to_count'      => count($recipientsTo),
            'cc_count'      => count($ccEmails),
            'confermata'    => $this->override !== null,
        ]);
    }

    private function hasContactFor(string $channel, array $recipient): bool
    {
        $email = ! empty($recipient['email']);
        $phone = ! empty($recipient['phone']);

        return match ($channel) {
            'whatsapp' => $phone,
            'both'     => $email || $phone,
            default    => $email,
        };
    }

    // ─────────────────────────────────────────────────────────────────────────
    // 4. Invio sul canale
    // ─────────────────────────────────────────────────────────────────────────

    private function sendViaChannel(
        string $channel,
        array $recipient,
        string $compiledMessage,
        Pratica $pratica,
        array $documentLinks,
        array $ccEmails,
        TenantMailerResolver $mailer,
        array $allegati
    ): void {
        if (in_array($channel, ['email', 'both'], true)) {
            $this->sendEmail($recipient, $compiledMessage, $pratica, $documentLinks, $ccEmails, $mailer, $allegati);
        }

        if (in_array($channel, ['whatsapp', 'both'], true)) {
            $this->sendWhatsapp($recipient, $compiledMessage, $pratica);
        }
    }

    private function sendEmail(array $recipient, string $compiledMessage, Pratica $pratica, array $documentLinks, array $ccEmails, TenantMailerResolver $mailer, array $allegati): void
    {
        if (! $recipient['email']) {
            Log::warning('ExecuteAutomationJob: email vuota, invio saltato', [
                'pratica_id'    => $pratica->id,
                'automation_id' => $this->automation->id,
            ]);
            $mailer->registraSaltata($pratica->tenant_id, 'Email del destinatario mancante.', $this->logContext($pratica));
            return;
        }

        $subject = app(AutomationPlanner::class)->oggettoPratica($this->automation, $pratica, $recipient['name'] ?? null);

        $mailer->send(
            $pratica->tenant,
            $recipient['email'],
            new AutomazioneNotificaMail(
                emailSubject:  $subject,
                compiledBody:  $compiledMessage,
                tenantName:    $pratica->tenant?->name ?? '',
                documentLinks: $documentLinks,
                firma:         \App\Models\EmailFirma::predefinitaPer($pratica->tenant),
                allegati:      $allegati,
            ),
            $ccEmails,
            $this->logContext($pratica)
        );
    }

    /** @return array{tipo: string, pratica_id: int, automation_id: int} */
    private function logContext(Pratica $pratica): array
    {
        return ['tipo' => 'automazione', 'pratica_id' => $pratica->id, 'automation_id' => $this->automation->id];
    }

    private function sendWhatsapp(array $recipient, string $compiledMessage, Pratica $pratica): void
    {
        $phone = $recipient['phone'] ?? null;

        if (! $phone) {
            Log::warning('ExecuteAutomationJob: WhatsApp skip — numero telefono mancante', [
                'pratica_id'    => $pratica->id,
                'automation_id' => $this->automation->id,
            ]);
            return;
        }

        // Con un template approvato il messaggio arriva anche a chi non ha scritto nelle ultime 24 ore.
        $template = $this->automation->whatsappTemplate;
        $planner = app(AutomationPlanner::class);
        $valori = $template
            ? array_map(fn ($codice) => $planner->compilePratica($codice, $pratica, $recipient['name'] ?? null), $template->parametri($this->automation->whatsapp_params ?: null))
            : [];

        $esito = app(WhatsappInvio::class)->invia($pratica->tenant_id, $phone, $compiledMessage, $template, $valori, $pratica->id, null, $recipient['name'] ?? null);

        $contesto = ['pratica_id' => $pratica->id, 'automation_id' => $this->automation->id, 'template' => $template?->name];
        $esito['ok']
            ? Log::info('ExecuteAutomationJob: WhatsApp inviato', $contesto)
            : Log::error('ExecuteAutomationJob: WhatsApp non inviato', $contesto + ['errore' => $esito['errore']]);
    }

    // ─────────────────────────────────────────────────────────────────────────

    public function failed(\Throwable $exception): void
    {
        // Nel Registro email, così l'agenzia sa quale file ricaricare.
        if (str_starts_with($exception->getMessage(), 'Allegato «')) {
            app(TenantMailerResolver::class)->registraSaltata($this->pratica->tenant_id, $exception->getMessage(), $this->logContext($this->pratica));
        }

        Log::error('ExecuteAutomationJob: job fallito definitivamente', [
            'pratica_id'    => $this->pratica->id,
            'automation_id' => $this->automation->id,
            'errore'        => $exception->getMessage(),
        ]);
    }
}
