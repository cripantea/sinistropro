<?php

namespace App\Services;

use App\Models\Automation;
use App\Models\Cliente;
use App\Models\Contatto;
use App\Models\Pratica;
use App\Models\TenantStatus;
use App\Models\User;
use App\Models\Veicolo;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Calcola COSA farebbe un'automazione (messaggio compilato, destinatari, CC, documenti)
 * senza inviare nulla. È la stessa logica usata dai job al momento dell'invio, così
 * l'anteprima mostrata all'utente per la conferma coincide con ciò che parte davvero.
 *
 * Struttura di un destinatario: ['key', 'kind', 'name', 'email', 'phone'].
 */
class AutomationPlanner
{
    private const EMAIL_KEYS = ['email', 'email_cliente', 'email_contatto', 'email_assicurato'];
    private const PHONE_KEYS = ['telefono', 'telefono_cliente', 'cellulare', 'whatsapp', 'phone'];
    private const NAME_KEYS  = ['nome_cliente', 'nome_assicurato', 'nome', 'cliente', 'controparte', 'ragione_sociale'];

    // ─────────────────────────────────────────────────────────────────────────
    // Pratica
    // ─────────────────────────────────────────────────────────────────────────

    /**
     * @param  array{status_id?: ?int, perito_contatto_id?: ?int, carrozzeria_contatto_id?: ?int}  $ctx
     *         Valori "in arrivo" non ancora salvati (l'anteprima precede il salvataggio).
     * @return array<string, mixed>
     */
    public function planPratica(Pratica $pratica, Automation $automation, array $ctx = []): array
    {
        $pratica->loadMissing([
            'tenant', 'utenteCreatore', 'currentStatus', 'allegati', 'cliente',
            'ispezioni' => fn ($q) => $q->latest()->limit(1)->with(['peritoContatto', 'carrozzeriaContatto', 'assegnatoa', 'carrozzeria']),
        ]);
        $automation->loadMissing('documentCategories');

        $recipients = $this->defaultRecipientsPratica($pratica, $automation, $ctx);
        $cc         = $this->defaultCc($automation);
        $documents  = $this->documentRefs($pratica, $automation);

        $statusName = ! empty($ctx['status_id'])
            ? (TenantStatus::where('tenant_id', $pratica->tenant_id)->find($ctx['status_id'])?->name ?? '')
            : ($pratica->currentStatus?->name ?? '');

        return [
            'id'         => $automation->id,
            'name'       => $automation->name,
            'channel'    => $automation->channel,
            'subject'    => $this->oggettoPratica($automation, $pratica, $recipients[0]['name'] ?? null, $statusName),
            'recipients' => $recipients,
            'cc'         => $cc,
            'documents'  => $documents,
            'allegati'   => $this->allegatiPiano($automation),
            // Categorie di documenti collegate all'automazione: se ci sono ma nessun file
            // corrisponde, l'utente lo vede in conferma ("nessun allegato trovato").
            'document_categories' => $automation->documentCategories->pluck('name')->values()->all(),
            'message'    => $this->compilePratica($automation->message_template, $pratica, $recipients[0]['name'] ?? null, $statusName),
            // Su WhatsApp con template parte il testo approvato da Meta, non il messaggio sopra.
            'whatsapp'   => ($t = $automation->whatsappTemplate) && $automation->channel !== 'email'
                ? [
                    'template' => $t->name,
                    'approvato' => $t->approvato(),
                    'pulsanti' => $t->pulsanti ?? [],
                    'testo' => $t->rendi(array_map(fn ($c) => $this->compilePratica($c, $pratica, $recipients[0]['name'] ?? null, $statusName), $t->parametri($automation->whatsapp_params ?: null))),
                ]
                : null,
        ];
    }

    /** File e foto fissi dell'automazione (solo email), per anteprima e conferma. */
    private function allegatiPiano(Automation $automation): array
    {
        return $automation->channel === 'whatsapp' ? [] : array_map(fn ($a) => ['nome' => $a['nome'], 'nel_testo' => ! empty($a['nel_testo'])], $automation->allegati ?? []);
    }

    /** Id della voce "email di cambio stato al cliente" nella finestra di conferma (non è un'automazione). */
    public const EMAIL_STATO = 0;

    /** Email impostata sullo stato ("invia email al cliente"), mostrata in conferma come le automazioni. */
    public function planEmailStato(Pratica $pratica, TenantStatus $stato): array
    {
        $pratica->loadMissing('cliente');
        $email = $pratica->cliente?->email ?: (($pratica->custom_fields ?? [])['email'] ?? null);

        return [
            'id'         => self::EMAIL_STATO,
            'name'       => 'Email al cliente per il cambio di stato',
            'channel'    => 'email',
            'subject'    => "Aggiornamento sinistro #{$pratica->id}",
            'recipients' => [$this->recipient('cliente', $pratica->cliente?->nome, filter_var($email, FILTER_VALIDATE_EMAIL) ?: null, null, 'cliente')],
            'cc'         => [],
            'documents'  => [],
            'document_categories' => [],
            'message'    => "Email standard di SinistroPro: il sinistro #{$pratica->id} è passato allo stato «{$stato->name}».",
        ];
    }

    /** Destinatari risolti per una pratica (anche quelli senza recapito: la UI li segnala). */
    public function defaultRecipientsPratica(Pratica $pratica, Automation $automation, array $ctx = []): array
    {
        $spec = $automation->recipients_to;
        if (empty($spec)) {
            $spec = [['type' => $automation->recipient ?: 'cliente']];
        }

        $userIds = collect($spec)->where('type', 'user')->pluck('user_id')->filter()->map(fn ($i) => (int) $i)->all();
        $users   = $userIds
            ? User::where('tenant_id', $pratica->tenant_id)->where('is_active', true)->whereIn('id', $userIds)->get(['id', 'name', 'email'])->keyBy('id')
            : collect();

        $contattoIds = collect($spec)->where('type', 'contatto')->pluck('contatto_id')->filter()->map(fn ($i) => (int) $i)->all();
        $contatti = $contattoIds
            ? Contatto::acrossAllTenants()->where('tenant_id', $pratica->tenant_id)->where('is_active', true)->whereIn('id', $contattoIds)->get(['id', 'nome', 'email', 'telefono'])->keyBy('id')
            : collect();

        $out = [];
        foreach ($spec as $r) {
            $type = $r['type'] ?? '';
            $resolved = match ($type) {
                'cliente'     => $this->resolveCliente($pratica),
                'carrozzeria' => $this->resolveCarrozzeria($pratica, $ctx),
                'perito'      => $this->resolvePerito($pratica, $ctx),
                'gestore'     => $this->resolveGestore($pratica),
                'user'        => ($u = $users->get((int) ($r['user_id'] ?? 0))) ? ['email' => $u->email, 'phone' => null, 'name' => $u->name] : null,
                'contatto'    => ($c = $contatti->get((int) ($r['contatto_id'] ?? 0))) ? ['email' => $c->email, 'phone' => $c->telefono, 'name' => $c->nome] : null,
                'categoria'   => $this->resolveCategoria($pratica, (string) ($r['categoria'] ?? '')),
                default       => null,
            };
            if ($resolved === null) {
                continue;
            }
            $chiave = match ($type) {
                'user' => 'user'.($r['user_id'] ?? ''),
                'contatto' => 'contatto'.($r['contatto_id'] ?? ''),
                'categoria' => 'categoria:'.($r['categoria'] ?? ''),
                default => $type,
            };
            $out[] = $this->recipient($type, $resolved['name'], $resolved['email'], $resolved['phone'], $chiave);
        }

        // Stesso destinatario due volte (es. cliente + gestore con la stessa email): una sola.
        return collect($out)->unique(fn ($r) => strtolower((string) $r['email']) ?: $r['key'])->values()->all();
    }

    public function defaultCc(Automation $automation): array
    {
        $cc = collect($automation->recipients_cc ?? []);
        $ids = $cc->where('type', '!=', 'contatto')->pluck('user_id')->filter()->map(fn ($i) => (int) $i)->all();
        $contattoIds = $cc->where('type', 'contatto')->pluck('contatto_id')->filter()->map(fn ($i) => (int) $i)->all();

        $utenti = $ids
            ? User::where('tenant_id', $automation->tenant_id)->where('is_active', true)->whereIn('id', $ids)->get(['name', 'email'])
                ->map(fn ($u) => ['name' => $u->name, 'email' => $u->email])
            : collect();
        $contatti = $contattoIds
            ? Contatto::acrossAllTenants()->where('tenant_id', $automation->tenant_id)->where('is_active', true)->whereIn('id', $contattoIds)->get(['nome', 'email'])
                ->map(fn ($c) => ['name' => $c->nome, 'email' => $c->email])
            : collect();

        return $utenti->concat($contatti)->filter(fn ($r) => $r['email'])->unique('email')->values()->all();
    }

    /** Oggetto dell'email: quello scritto nell'automazione (con le variabili) o "Sinistro #N — stato". */
    public function oggettoPratica(Automation $automation, Pratica $pratica, ?string $recipientName, ?string $statusName = null): string
    {
        $statusName ??= $pratica->currentStatus?->name ?? '';
        $oggetto = trim((string) $automation->subject);

        return $oggetto !== ''
            ? $this->compilePratica($oggetto, $pratica, $recipientName, $statusName)
            : "Sinistro ".($pratica->numeroCompagnia() ?? '#'.$pratica->id)." — {$statusName}";
    }

    /** Oggetto del promemoria al cliente: quello scritto nell'automazione o "Promemoria — nome". */
    public function oggettoCliente(Automation $automation, Cliente $cliente, string $field, ?Veicolo $veicolo = null): string
    {
        $oggetto = trim((string) $automation->subject);

        return $oggetto !== ''
            ? $this->compileCliente($oggetto, $cliente, self::valoreData($cliente, $field, $veicolo), $veicolo)
            : "Promemoria — {$cliente->nome}";
    }

    /** La data osservata: dal veicolo (es. scadenza revisione) o dai campi del cliente. */
    public static function valoreData(Cliente $cliente, string $field, ?Veicolo $veicolo = null): ?string
    {
        if (str_starts_with($field, 'veicolo.')) {
            return $veicolo?->{substr($field, 8)}?->format('Y-m-d');
        }

        return $cliente->custom_fields[$field] ?? null;
    }

    /** Variabili dei promemoria su date del cliente. */
    public const VARIABILI_CLIENTE = [
        '{nome_cliente}'  => 'Nome del cliente',
        '{data_scadenza}' => 'La data che scade',
        '{mese_scadenza}' => 'Il mese della scadenza (es. gennaio 2027)',
        '{nome_tenant}'   => 'Nome dell\'agenzia',
    ];

    /** In più, per i promemoria su una data del veicolo. */
    public const VARIABILI_VEICOLO = [
        '{targa}'   => 'Targa del veicolo',
        '{marca}'   => 'Marca del veicolo',
        '{modello}' => 'Modello del veicolo',
    ];

    /** Variabili utilizzabili nei messaggi dei sinistri (mostrate nell'editor delle automazioni). */
    public const VARIABILI_PRATICA = [
        '{nome_cliente}'   => 'Nome di chi riceve il messaggio',
        '{numero_pratica}' => 'Numero del sinistro',
        '{stato_corrente}' => 'Stato del sinistro',
        '{data_perizia}'   => 'Data del sopralluogo/perizia',
        '{compagnia}'      => 'Compagnia assicurativa',
        '{targa}'          => 'Targa del veicolo',
        '{giorni_in_stato}' => 'Da quanti giorni è in questo stato',
        '{nome_tenant}'    => 'Nome dell\'agenzia',
    ];

    /**
     * Categorie della rubrica usabili nei messaggi come {rubrica.studio_peritale} (il nome di chi è scelto
     * nel sinistro). Solo per le agenzie che le hanno in config/agenzie.php.
     *
     * @return array<string, string> codice => etichetta
     */
    public static function variabiliRubrica(int $tenantId): array
    {
        return collect(config("agenzie.{$tenantId}.variabili_rubrica", []))
            ->mapWithKeys(fn ($categoria) => ['{rubrica.'.Str::slug($categoria, '_').'}' => Str::ucfirst($categoria)])
            ->all();
    }

    /** Variabili dei sinistri per un'agenzia: quelle di tutti più quelle della sua rubrica. */
    public static function variabiliPratica(int $tenantId): array
    {
        return self::VARIABILI_PRATICA + self::variabiliRubrica($tenantId);
    }

    public function compilePratica(string $template, Pratica $pratica, ?string $recipientName, ?string $statusName = null): string
    {
        $ispezione = $pratica->relationLoaded('ispezioni') ? $pratica->ispezioni->first() : $pratica->ispezioni()->latest()->first();
        $perizia = $ispezione?->data_appuntamento;

        $replacements = [
            '{numero_pratica}' => $pratica->numeroCompagnia() ?? (string) $pratica->id,
            '{nome_cliente}'   => $recipientName ?: 'Cliente',
            '{stato_corrente}' => $statusName ?? ($pratica->currentStatus?->name ?? ''),
            '{nome_tenant}'    => $pratica->tenant?->name ?? '',
            '{data_perizia}'   => $perizia ? $perizia->format('d/m/Y').($perizia->format('H:i') !== '00:00' ? ' alle '.$perizia->format('H:i') : '') : '',
            '{compagnia}'      => (string) ($pratica->compagnia ?? ''),
            '{targa}'          => (string) ($pratica->veicolo?->targa ?? ''),
            '{giorni_in_stato}' => $pratica->status_changed_at ? (string) (int) $pratica->status_changed_at->copy()->startOfDay()->diffInDays(today()) : '',
            '{link_documenti}' => '',
        ];

        foreach ($pratica->custom_fields ?? [] as $key => $value) {
            $replacements["{campi_custom.{$key}}"] = \App\Support\Formato::valore($value);
        }

        // Nessuno scelto nel sinistro: vuoto, mai il codice nel messaggio.
        foreach (config("agenzie.{$pratica->tenant_id}.variabili_rubrica", []) as $categoria) {
            $codice = '{rubrica.'.Str::slug($categoria, '_').'}';
            if (str_contains($template, $codice)) {
                $replacements[$codice] = (string) $this->contattoCategoria($pratica, $categoria)?->nome;
            }
        }

        return str_replace(array_keys($replacements), array_values($replacements), $template);
    }

    /**
     * Allegati della pratica che l'automazione invierà come link (stessa selezione di
     * documentLinks): servono alla conferma per mostrarli e aprirli prima dell'invio.
     *
     * @return array<int, array{id: int, nome_file: string, categoria: ?string}>
     */
    public function documentRefs(Pratica $pratica, Automation $automation): array
    {
        $categoryIds = $automation->documentCategories->pluck('id');
        if ($categoryIds->isEmpty()) {
            return [];
        }

        return $pratica->allegati
            ->whereIn('document_category_id', $categoryIds)
            ->whereNotNull('s3_key')
            ->map(fn ($a) => [
                'id'        => $a->id,
                'nome_file' => $a->nome_file,
                'categoria' => $automation->documentCategories->firstWhere('id', $a->document_category_id)?->name,
            ])
            ->values()->all();
    }

    /**
     * Link temporanei ai documenti collegati all'automazione. In anteprima non si generano
     * URL firmati (costo S3 inutile): basta l'elenco dei file.
     *
     * @return array<int, array{nome_file: string, url: string}>
     */
    public function documentLinks(Pratica $pratica, Automation $automation, bool $preview = false): array
    {
        $categoryIds = $automation->documentCategories->pluck('id');
        if ($categoryIds->isEmpty()) {
            return [];
        }

        $allegati = $pratica->allegati->whereIn('document_category_id', $categoryIds)->whereNotNull('s3_key');

        $links = [];
        foreach ($allegati as $allegato) {
            if ($preview) {
                $links[] = ['nome_file' => $allegato->nome_file, 'url' => ''];
                continue;
            }
            try {
                $links[] = [
                    'nome_file' => $allegato->nome_file,
                    'url'       => Storage::disk('s3')->temporaryUrl($allegato->s3_key, now()->addDays(7)),
                ];
            } catch (\Throwable $e) {
                Log::warning('AutomationPlanner: S3 temporaryUrl fallita', ['allegato_id' => $allegato->id, 'errore' => $e->getMessage()]);
            }
        }

        return $links;
    }

    // ─────────────────────────────────────────────────────────────────────────
    // Cliente (promemoria su campi data)
    // ─────────────────────────────────────────────────────────────────────────

    /** @return array<string, mixed> */
    public function planCliente(Cliente $cliente, Automation $automation, string $field, ?Veicolo $veicolo = null): array
    {
        $cliente->loadMissing('tenant');
        $recipients = [$this->recipient('cliente', $cliente->nome, $this->filled($cliente->email), $this->filled($cliente->telefono), 'cliente')];
        $valore = self::valoreData($cliente, $field, $veicolo);

        return [
            'id'         => $automation->id,
            'name'       => $automation->name,
            'channel'    => $automation->channel,
            'subject'    => $this->oggettoCliente($automation, $cliente, $field, $veicolo),
            'recipients' => $recipients,
            'cc'         => [],
            'documents'  => [],
            'allegati'   => $this->allegatiPiano($automation),
            'document_categories' => [],
            'message'    => $this->compileCliente($automation->message_template, $cliente, $valore, $veicolo),
            'whatsapp'   => ($t = $automation->whatsappTemplate) && $automation->channel !== 'email'
                ? [
                    'template' => $t->name,
                    'approvato' => $t->approvato(),
                    'pulsanti' => $t->pulsanti ?? [],
                    'testo' => $t->rendi(array_map(fn ($c) => $this->compileCliente($c, $cliente, $valore, $veicolo), $t->parametri($automation->whatsapp_params ?: null))),
                ]
                : null,
        ];
    }

    public function compileCliente(string $template, Cliente $cliente, ?string $fieldValue, ?Veicolo $veicolo = null): string
    {
        $giorno = $fieldValue ? \Carbon\Carbon::parse($fieldValue) : null;
        $data = $giorno?->format('d/m/Y') ?? '';
        $replacements = [
            '{nome_cliente}'  => $cliente->nome,
            '{nome_tenant}'   => $cliente->tenant?->name ?? '',
            '{data_scadenza}' => $data,
            '{campo_data}'    => $data,
            '{mese_scadenza}' => $giorno ? $giorno->locale('it')->translatedFormat('F Y') : '',
            '{targa}'         => (string) $veicolo?->targa,
            '{marca}'         => (string) $veicolo?->marca,
            '{modello}'       => (string) $veicolo?->modello,
        ];
        foreach ($cliente->custom_fields ?? [] as $key => $value) {
            $replacements["{cliente.{$key}}"] = \App\Support\Formato::valore($value);
        }

        return str_replace(array_keys($replacements), array_values($replacements), $template);
    }

    // ─────────────────────────────────────────────────────────────────────────
    // Override decisi dall'utente nella finestra di conferma
    // ─────────────────────────────────────────────────────────────────────────

    /**
     * Normalizza e sanifica gli override inviati dal client:
     *   { "<automationId>": { send: bool, recipients: [{name,email,phone}], cc: [email] } }
     *
     * @return array<int, array{send: bool, recipients: array, cc: array}>
     */
    public static function normalizeOverrides(mixed $raw): array
    {
        if (! is_array($raw)) {
            return [];
        }

        $out = [];
        foreach ($raw as $automationId => $o) {
            if (! is_numeric($automationId) || ! is_array($o)) {
                continue;
            }

            $recipients = [];
            foreach (array_slice((array) ($o['recipients'] ?? []), 0, 25) as $r) {
                $email = filter_var(trim((string) ($r['email'] ?? '')), FILTER_VALIDATE_EMAIL) ?: null;
                $phone = trim((string) ($r['phone'] ?? '')) ?: null;
                if (! $email && ! $phone) {
                    continue;
                }
                $recipients[] = [
                    'name'  => mb_substr(trim((string) ($r['name'] ?? '')), 0, 120) ?: null,
                    'email' => $email ? strtolower($email) : null,
                    'phone' => $phone ? mb_substr($phone, 0, 40) : null,
                ];
            }

            $cc = collect((array) ($o['cc'] ?? []))
                ->map(fn ($e) => filter_var(trim((string) (is_array($e) ? ($e['email'] ?? '') : $e)), FILTER_VALIDATE_EMAIL) ?: null)
                ->filter()->map('strtolower')->unique()->take(25)->values()->all();

            $out[(int) $automationId] = [
                'send'       => filter_var($o['send'] ?? true, FILTER_VALIDATE_BOOLEAN),
                'recipients' => $recipients,
                'cc'         => $cc,
            ];
        }

        return $out;
    }

    // ─────────────────────────────────────────────────────────────────────────
    // Risoluzione destinatari
    // ─────────────────────────────────────────────────────────────────────────

    private function recipient(string $kind, ?string $name, ?string $email, ?string $phone, string $key): array
    {
        return ['key' => $key, 'kind' => $kind, 'name' => $name, 'email' => $email ?: null, 'phone' => $phone ?: null];
    }

    private function resolveCliente(Pratica $pratica): array
    {
        $fields  = $pratica->custom_fields ?? [];
        $cliente = $pratica->cliente;

        // L'anagrafica cliente ha la precedenza; i campi custom della pratica restano
        // come fallback per i tenant che non usano i clienti.
        return [
            'email' => $this->filled($cliente?->email) ?? $this->scanFields($fields, self::EMAIL_KEYS),
            'phone' => $this->filled($cliente?->telefono) ?? $this->scanFields($fields, self::PHONE_KEYS),
            'name'  => $this->filled($cliente?->nome) ?? $this->scanFields($fields, self::NAME_KEYS),
        ];
    }

    private function resolveGestore(Pratica $pratica): array
    {
        // Gli utenti disattivati non ricevono più nulla (come negli avvisi giornalieri).
        $user = $pratica->utenteCreatore;
        $user = $user?->is_active ? $user : null;

        return ['email' => $user?->email, 'phone' => null, 'name' => $user?->name];
    }

    /** Contatto della rubrica scelto nel sinistro per quella categoria (es. lo studio peritale). */
    private function contattoCategoria(Pratica $pratica, string $categoria): ?Contatto
    {
        $id = ($pratica->contatti ?? [])[Contatto::normalizeTag($categoria)] ?? null;

        return $id ? Contatto::acrossAllTenants()->where('tenant_id', $pratica->tenant_id)->where('is_active', true)->find($id) : null;
    }

    private function resolveCategoria(Pratica $pratica, string $categoria): ?array
    {
        $c = $this->contattoCategoria($pratica, $categoria);

        // Nessuno scelto: si segnala come destinatario senza recapito, così in conferma si vede.
        return ['email' => $c?->email, 'phone' => $c?->telefono, 'name' => $c?->nome ?? ucfirst($categoria).' (non scelto nel sinistro)'];
    }

    private function resolvePerito(Pratica $pratica, array $ctx = []): array
    {
        if (array_key_exists('perito_contatto_id', $ctx) && $ctx['perito_contatto_id']) {
            $c = Contatto::tag(Contatto::TAG_PERITO)->find($ctx['perito_contatto_id']);
            if ($c) {
                return ['email' => $c->email, 'phone' => $c->telefono, 'name' => $c->nome];
            }
        }

        $ispezione = $pratica->ispezioni->first(fn ($i) => $i->perito_contatto_id || $i->assegnato_a_user_id);
        $contatto  = $ispezione?->peritoContatto;
        $user      = $ispezione?->assegnatoa?->is_active ? $ispezione->assegnatoa : null;

        return [
            'email' => $contatto?->email ?: $user?->email,
            'phone' => $contatto?->telefono,
            'name'  => $contatto?->nome ?? $user?->name,
        ];
    }

    private function resolveCarrozzeria(Pratica $pratica, array $ctx = []): array
    {
        if (array_key_exists('carrozzeria_contatto_id', $ctx) && $ctx['carrozzeria_contatto_id']) {
            $c = Contatto::tag(Contatto::TAG_CARROZZERIA)->find($ctx['carrozzeria_contatto_id']);
            if ($c) {
                return ['email' => $c->email, 'phone' => $c->telefono, 'name' => $c->nome];
            }
        }

        $ispezione = $pratica->ispezioni->first(fn ($i) => $i->carrozzeria_contatto_id || $i->carrozzeria_user_id);
        $contatto  = $ispezione?->carrozzeriaContatto;
        $user      = $ispezione?->carrozzeria?->is_active ? $ispezione->carrozzeria : null;

        return [
            'email' => $contatto?->email ?: $user?->email,
            'phone' => $contatto?->telefono,
            'name'  => $contatto?->nome ?? $user?->name,
        ];
    }

    private function scanFields(array $fields, array $keys): ?string
    {
        foreach ($keys as $key) {
            $value = trim((string) ($fields[$key] ?? ''));
            if ($value !== '') {
                return $value;
            }
        }

        return null;
    }

    private function filled(?string $value): ?string
    {
        $value = trim((string) $value);

        return $value === '' ? null : $value;
    }
}
