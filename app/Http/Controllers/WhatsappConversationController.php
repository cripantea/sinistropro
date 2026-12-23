<?php

namespace App\Http\Controllers;

use App\Services\WhatsappInvio;
use App\Services\AutomationPlanner;
use App\Models\WhatsappTemplate;
use App\Models\Pratica;
use App\Models\WhatsappConversation;
use App\Models\WhatsappSession;
use App\Support\NumeroWhatsapp;
use App\Support\SinistriDelNumero;
use App\Support\TenantContext;
use App\Services\WhatsappCloudApiClient;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class WhatsappConversationController extends Controller
{
    /** Stesse convenzioni di nome campo usate nel resto dell'app (Automazioni, mockup wa.me). */
    private const NAME_KEYS = ['nome', 'cliente', 'contraente', 'assicurato', 'nominativo'];

    public function __construct(private WhatsappCloudApiClient $client) {}

    /**
     * Risolve (creando se necessario) la conversazione WhatsApp collegata al
     * numero di telefono della pratica, così la chat può essere mostrata
     * filtrata direttamente nella pagina della pratica.
     */
    public function forPratica(Pratica $pratica): JsonResponse
    {
        // Tenant del contesto (anche per il superadmin in assistenza), non quello dell'utente.
        // Tenant del contesto; il superadmin vede il sinistro aperto anche senza aver scelto l'agenzia.
        $tenantId = auth()->user()->role === 'superadmin' ? (int) $pratica->tenant_id : (int) TenantContext::id();
        abort_unless((int) $pratica->tenant_id === $tenantId, 403);

        $fields = $pratica->custom_fields ?? [];
        // Numero: prima un campo telefono del sinistro, poi il telefono del cliente
        // (le automazioni scrivono al cliente: prima qui risultava "nessun numero").
        $phoneNumber = SinistriDelNumero::numeroDelSinistro($pratica);

        $session = WhatsappSession::where('tenant_id', $tenantId)->first();
        $sessionConnected = $session?->status === 'active';

        if (! $phoneNumber) {
            return response()->json([
                'phoneNumber' => null,
                'sessionConnected' => $sessionConnected,
                'conversation' => null,
                'clienteId' => $pratica->cliente_id,
            ]);
        }

        $conversation = WhatsappConversation::firstOrCreate(
            ['tenant_id' => $tenantId, 'phone_number' => $phoneNumber],
            [
                'pratica_id' => $pratica->id,
                'contact_name' => $this->extractValue($fields, self::NAME_KEYS) ?? $pratica->cliente?->nome,
            ]
        );

        if ($conversation->pratica_id !== $pratica->id) {
            $conversation->update(['pratica_id' => $pratica->id]);
        }

        return response()->json([
            'phoneNumber' => $phoneNumber,
            'sessionConnected' => $sessionConnected,
            'conversation' => $this->conversationPayload($conversation),
            // Più sinistri sullo stesso numero: nel sinistro si vedono solo i messaggi suoi.
            'sinistri' => SinistriDelNumero::per($tenantId, $phoneNumber)->map(fn ($p) => CollegaSinistroController::sinistro($p))->values(),
        ]);
    }

    /** Utente dell'agenzia, o superadmin (che può aprire la chat di qualsiasi sinistro). */
    private static function puoVedere(WhatsappConversation $conversation): bool
    {
        return auth()->user()->role === 'superadmin' || (int) $conversation->tenant_id === (int) TenantContext::id();
    }

    private function extractValue(array $fields, array $keys): ?string
    {
        foreach ($fields as $key => $value) {
            $lower = strtolower((string) $key);
            foreach ($keys as $k) {
                if (str_contains($lower, $k) && trim((string) $value) !== '') {
                    return (string) $value;
                }
            }
        }

        return null;
    }

    public function index(): JsonResponse
    {
        $tenantId = TenantContext::id();
        // Gli esterni (periti, carrozzerie…) non vedono la rubrica: per loro solo i nomi dei clienti.
        $nomi = self::rubrica((int) $tenantId, auth()->user()->role !== 'external');

        $conversations = WhatsappConversation::where('tenant_id', $tenantId)
            ->orderByRaw('last_message_at IS NULL, last_message_at DESC')
            ->get()
            ->map(fn (WhatsappConversation $c) => $this->conversationPayload($c, $nomi[$c->phone_number] ?? null));

        return response()->json(['conversations' => $conversations]);
    }

    /**
     * Numeri salvati dell'agenzia → nome, come la rubrica di WhatsApp: prima i clienti, poi i contatti.
     *
     * @return array<string, string>
     */
    private static function rubrica(int $tenantId, bool $conContatti = true): array
    {
        $nomi = [];
        foreach (array_filter([$conContatti ? \App\Models\Contatto::class : null, \App\Models\Cliente::class]) as $modello) {
            $modello::acrossAllTenants()->where('tenant_id', $tenantId)->whereNotNull('telefono')->where('telefono', '!=', '')
                ->toBase()->select('nome', 'telefono')->orderBy('id')
                ->each(function ($r) use (&$nomi) {
                    if (($n = NumeroWhatsapp::normalizza($r->telefono)) && trim((string) $r->nome) !== '') {
                        $nomi[$n] = trim($r->nome);
                    }
                }, 2000);
        }

        return $nomi;
    }

    /** Ricerca per "Cerca o inizia una nuova chat": clienti e contatti con quel nome o numero. */
    public function cerca(Request $request): JsonResponse
    {
        // Rubrica e anagrafica clienti: non per gli esterni (stessa regola di ContattoController).
        abort_if($request->user()->role === 'external', 403);
        $tenantId = (int) TenantContext::id();
        $q = trim((string) $request->query('q', ''));
        if (mb_strlen($q) < 2) {
            return response()->json(['risultati' => []]);
        }
        $cifre = preg_replace('/\D/', '', $q);
        // Il numero si cerca senza prefisso: "3896542866" trova anche "+39 389 654 2866".
        $cifre = strlen($cifre) > 10 && str_starts_with($cifre, '39') ? substr($cifre, 2) : $cifre;

        $risultati = collect();
        foreach (['cliente' => \App\Models\Cliente::class, 'contatto' => \App\Models\Contatto::class] as $tipo => $modello) {
            $modello::acrossAllTenants()->where('tenant_id', $tenantId)->whereNotNull('telefono')->where('telefono', '!=', '')
                ->where(function ($w) use ($q, $cifre) {
                    $w->where('nome', 'like', '%'.addcslashes($q, '%_\\').'%');
                    // Si cerca nel numero da 2 cifre in su se si stanno scrivendo cifre (es. "38"), da 4 se il testo ha anche lettere.
                    if (strlen($cifre) >= 4 || (strlen($cifre) >= 2 && ! preg_match('/\pL/u', $q))) {
                        // Telefono salvato con spazi o trattini: confronto sulle sole cifre.
                        $w->orWhereRaw("REPLACE(REPLACE(REPLACE(REPLACE(telefono, ' ', ''), '-', ''), '.', ''), '/', '') LIKE ?", ['%'.$cifre.'%']);
                    }
                })
                ->orderBy('nome')->limit(15)->get(['id', 'nome', 'telefono'])
                ->each(function ($r) use ($tipo, &$risultati) {
                    if ($n = NumeroWhatsapp::normalizza($r->telefono)) {
                        $risultati->push(['tipo' => $tipo, 'nome' => $r->nome, 'telefono' => $n]);
                    }
                });
        }

        return response()->json(['risultati' => $risultati->unique('telefono')->take(20)->values()]);
    }

    /** Apre (o ritrova) la chat con un numero, anche mai scritto prima: come "Nuova chat" di WhatsApp. */
    public function apri(Request $request): JsonResponse
    {
        abort_if($request->user()->role === 'external', 403);
        $tenantId = (int) TenantContext::id();
        abort_unless($tenantId > 0, 403);
        $data = $request->validate(['telefono' => ['required', 'string', 'max:30'], 'nome' => ['nullable', 'string', 'max:255']]);
        $numero = NumeroWhatsapp::normalizza($data['telefono']);
        if (! $numero || strlen($numero) > 15) {
            return response()->json(['message' => 'Numero non valido: scrivilo con il prefisso, es. 389 654 2866 o +41 79 123 4567.'], 422);
        }

        $nome = trim((string) ($data['nome'] ?? '')) ?: (self::rubrica($tenantId)[$numero] ?? null);
        $conversation = WhatsappConversation::firstOrCreate(
            ['tenant_id' => $tenantId, 'phone_number' => $numero],
            ['contact_name' => $nome],
        );

        return response()->json(['conversation' => $this->conversationPayload($conversation, $nome)]);
    }

    public function messages(Request $request, WhatsappConversation $conversation): JsonResponse
    {
        abort_unless(self::puoVedere($conversation), 403);

        $conversation->update(['unread_count' => 0]);

        $messages = $conversation->messages()
            ->with('user:id,name')
            // Ora vera del messaggio: quelli importati dallo storico hanno created_at = giorno dell'import.
            ->orderByRaw('COALESCE(wa_timestamp, created_at)')
            ->orderBy('id')
            ->get()
            ->map(fn ($m) => $this->messagePayload($m));

        $sinistri = SinistriDelNumero::per((int) $conversation->tenant_id, $conversation->phone_number);
        $scelta = $request->filled('pratica_id') ? $sinistri->firstWhere('id', $request->integer('pratica_id')) : null;

        return response()->json([
            'messages' => $messages,
            'sinistri' => $sinistri->map(fn ($p) => CollegaSinistroController::sinistro($p))->values(),
        ] + $this->perScrivere($conversation, $sinistri, $scelta));
    }

    /** Sinistro "ovvio" della chat: quello scelto, l'unico del numero, o (numero senza sinistri) quello ricordato. */
    private static function sinistroPredefinito(WhatsappConversation $conversation, $sinistri, ?Pratica $scelta): ?Pratica
    {
        if ($scelta) {
            return $scelta;
        }
        if ($sinistri->count() === 1) {
            return $sinistri->first();
        }

        return $sinistri->isEmpty() && $conversation->pratica_id ? Pratica::find($conversation->pratica_id) : null;
    }

    /** Finestra di 24 ore e template approvati (già compilati coi dati del sinistro, se la chat ne ha uno). */
    private function perScrivere(WhatsappConversation $conversation, $sinistri, ?Pratica $scelta): array
    {
        $pratica = self::sinistroPredefinito($conversation, $sinistri, $scelta);
        $planner = app(AutomationPlanner::class);
        $compila = fn (WhatsappTemplate $t, ?Pratica $p) => array_map(
            fn ($codice) => $p && $codice !== '' ? trim($planner->compilePratica($codice, $p, $p->cliente?->nome)) : '',
            $t->parametri(),
        );

        return [
            'finestraAperta' => WhatsappInvio::finestraAperta($conversation),
            'templates' => WhatsappTemplate::where('tenant_id', $conversation->tenant_id)->approvati()->orderBy('name')->get()
                ->map(fn (WhatsappTemplate $t) => [
                    'id' => $t->id,
                    'name' => $t->name,
                    'body' => $t->body,
                    'variableCount' => $t->variable_count,
                    'valori' => $compila($t, $pratica),
                    // Il template usa dati del sinistro (nome, numero…): con più sinistri va scelto quale.
                    'usaSinistro' => collect($t->parametri())->contains(fn ($c) => $c !== ''),
                    // Numero con più sinistri: valori già pronti per ognuno, si cambia scegliendo il sinistro.
                    'valoriPerSinistro' => $sinistri->count() > 1
                        ? $sinistri->mapWithKeys(fn (Pratica $p) => [$p->id => $compila($t, $p)])->all()
                        : (object) [],
                ])->values(),
        ];
    }

    public function store(Request $request, WhatsappConversation $conversation): JsonResponse
    {
        $authed = auth()->user();
        abort_unless($conversation->tenant_id === $authed->tenant_id, 403);

        $data = $request->validate([
            'body' => ['required_without:template_id', 'nullable', 'string', 'max:4096'],
            'template_id' => ['nullable', 'integer'],
            'params' => ['nullable', 'array', 'max:20'],
            'params.*' => ['nullable', 'string', 'max:500'],
            'pratica_id' => ['nullable', 'integer'],
        ]);

        $session = WhatsappSession::where('tenant_id', $authed->tenant_id)->where('status', 'active')->first();
        abort_unless($session, 409, 'Nessun numero WhatsApp collegato per questo tenant.');

        $template = null;
        if (! empty($data['template_id'])) {
            $template = WhatsappTemplate::where('tenant_id', $authed->tenant_id)->approvati()->find($data['template_id']);
            abort_unless($template, 422, 'Template non trovato o non ancora approvato da Meta.');
            $params = array_slice(array_pad($data['params'] ?? [], $template->variable_count, ''), 0, $template->variable_count);
            foreach ($params as $i => $v) {
                abort_if(trim((string) $v) === '', 422, 'Compila {{'.($i + 1).'}}: WhatsApp non accetta variabili vuote.');
            }
        }

        // A quale sinistro va il messaggio: quello scelto (deve usare questo numero), altrimenti quello ovvio.
        $sinistri = SinistriDelNumero::per((int) $authed->tenant_id, $conversation->phone_number);
        if (! empty($data['pratica_id'])) {
            $pratica = $sinistri->firstWhere('id', (int) $data['pratica_id'])
                ?? Pratica::where('tenant_id', $authed->tenant_id)->find((int) $data['pratica_id']);
            abort_unless($pratica, 422, 'Sinistro non trovato.');
        } else {
            $pratica = self::sinistroPredefinito($conversation, $sinistri, null);
            if (! $pratica && $sinistri->count() > 1 && $template && collect($template->parametri())->contains(fn ($c) => $c !== '')) {
                return response()->json(['message' => 'Questo numero ha più sinistri: scegli per quale sinistro è il messaggio.'], 422);
            }
        }
        if ($pratica && $conversation->pratica_id !== $pratica->id) {
            $conversation->update(['pratica_id' => $pratica->id]);
        }

        $esito = app(WhatsappInvio::class)->invia(
            $authed->tenant_id, $conversation->phone_number, (string) ($data['body'] ?? ''), $template, $params ?? [], $pratica?->id, $authed->id,
        );

        return response()->json([
            'message' => $this->messagePayload($esito['messaggio']->load('user:id,name')),
            'errore' => $esito['ok'] ? null : $esito['errore'],
        ]);
    }

    private function conversationPayload(WhatsappConversation $c, ?string $nomeRubrica = null): array
    {
        return [
            'id' => $c->id,
            'phoneNumber' => $c->phone_number,
            // Nome salvato in SinistroPro (cliente/contatto) prima del nome profilo WhatsApp, come sul telefono.
            'contactName' => $nomeRubrica ?? $c->contact_name,
            'lastMessagePreview' => $c->last_message_preview,
            'lastMessageAt' => $c->last_message_at?->toIso8601String(),
            'unreadCount' => $c->unread_count,
        ];
    }

    private function messagePayload($m): array
    {
        return [
            'id' => $m->id,
            'direction' => $m->direction,
            'source' => $m->source,
            'body' => $m->body,
            'mediaType' => $m->media_type,
            'mediaUrl' => $m->mediaUrl(),
                'mediaMime' => $m->media_mime_type,
                'mediaFilename' => $m->media_filename,
            'status' => $m->status,
            'praticaId' => $m->pratica_id,
            'userName' => $m->user?->name,
            'createdAt' => ($m->wa_timestamp ?? $m->created_at)?->toIso8601String(),
        ];
    }
}
