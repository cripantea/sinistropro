<?php

namespace App\Http\Controllers;

use App\Models\EmailMessage;
use App\Models\Pratica;
use App\Models\WhatsappMessage;
use App\Services\AuditLogger;
use App\Support\TenantContext;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * L'agenzia decide a mano a quale sinistro appartiene un'email o un messaggio WhatsApp:
 * utile quando lo stesso indirizzo/numero scrive per più sinistri (es. l'amministratore di più condomini).
 * Sempre e solo dati dell'agenzia in cui si lavora (404 se di un'altra).
 */
class CollegaSinistroController extends Controller
{
    /** Ricerca sinistro per numero, nome del cliente o targa (massimo 10 risultati). */
    public function cerca(Request $request): JsonResponse
    {
        $q = trim((string) $request->query('q', ''));
        if (mb_strlen($q) < 2) {
            return response()->json(['sinistri' => []]);
        }
        $term = '%'.str_replace(['%', '_'], ['\%', '\_'], ltrim($q, '#')).'%';
        $targa = '%'.str_replace([' ', '-'], '', mb_strtoupper($q)).'%';

        $sinistri = Pratica::query()->where('tenant_id', TenantContext::id())
            ->where(fn (Builder $w) => $w->where('id', ltrim($q, '#'))
                ->orWhereRaw('CAST(custom_fields AS CHAR) LIKE ?', [$term])
                ->orWhereHas('cliente', fn (Builder $c) => $c->where('nome', 'like', $term))
                ->orWhereHas('veicolo', fn (Builder $v) => $v->whereRaw("REPLACE(REPLACE(UPPER(targa), ' ', ''), '-', '') LIKE ?", [$targa])))
            ->with(['cliente:id,nome', 'currentStatus:id,name,is_closed'])
            ->latest('id')->limit(10)->get();

        return response()->json(['sinistri' => $sinistri->map(fn (Pratica $p) => self::sinistro($p))->values()]);
    }

    /** Collega un'email (e le risposte già arrivate) a un sinistro; se è in un altro sinistro serve "sposta". */
    public function collegaEmail(Request $request, int $id): JsonResponse
    {
        $messaggio = $this->email($id);
        $pratica = $this->pratica((int) $request->input('pratica_id'));

        if ($messaggio->pratica_id && $messaggio->pratica_id !== $pratica->id && ! $request->boolean('sposta')) {
            $altra = Pratica::withoutGlobalScopes()->with('cliente:id,nome')->find($messaggio->pratica_id);

            return response()->json([
                'message' => 'Questa email è già nel sinistro '.($altra ? self::sinistro($altra)['etichetta'] : '#'.$messaggio->pratica_id).'.',
                'giaCollegata' => $altra ? self::sinistro($altra) : null,
            ], 409);
        }

        $vecchia = $messaggio->pratica_id;
        $ids = DB::transaction(function () use ($messaggio, $pratica) {
            $ids = $this->conRisposte($messaggio);
            EmailMessage::acrossAllTenants()->whereIn('id', $ids)
                ->where(fn ($q) => $q->whereNull('pratica_id')->orWhere('pratica_id', $messaggio->pratica_id))
                ->update(['pratica_id' => $pratica->id]);
            DB::table('email_messaggi_esclusi')->where('pratica_id', $pratica->id)->whereIn('email_message_id', $ids)->delete();

            return $ids;
        });

        app(AuditLogger::class)->log('email_collegata', $pratica, $vecchia ? ['pratica_id' => $vecchia] : null, [
            'email' => $messaggio->subject, 'da' => $messaggio->from_address, 'email_ids' => $ids,
        ]);

        return response()->json(['ok' => true, 'sinistro' => self::sinistro($pratica->load('cliente:id,nome')), 'collegate' => count($ids)]);
    }

    /** Toglie l'email dal sinistro: non ricompare lì neanche se cita il numero o è del cliente. */
    public function scollegaEmail(Request $request, int $id): JsonResponse
    {
        $messaggio = $this->email($id);
        $pratica = $this->pratica((int) $request->input('pratica_id'));

        if ($messaggio->pratica_id === $pratica->id) {
            $messaggio->update(['pratica_id' => null]);
        }
        DB::table('email_messaggi_esclusi')->updateOrInsert(
            ['pratica_id' => $pratica->id, 'email_message_id' => $messaggio->id],
            ['tenant_id' => $pratica->tenant_id, 'user_id' => auth()->id(), 'updated_at' => now(), 'created_at' => now()],
        );
        app(AuditLogger::class)->log('email_tolta', $pratica, null, ['email' => $messaggio->subject, 'da' => $messaggio->from_address]);

        return response()->json(['ok' => true]);
    }

    /**
     * Email da aggiungere al sinistro: senza ricerca quelle degli indirizzi del cliente non ancora nel sinistro
     * (ultimi 120 giorni); con la ricerca tutta la casella per mittente, destinatario o oggetto.
     */
    public function emailDaAggiungere(Request $request, Pratica $pratica): JsonResponse
    {
        abort_unless((int) $pratica->tenant_id === (int) TenantContext::id(), 404);
        $q = trim((string) $request->query('q', ''));
        $giaNelSinistro = collect(app(EmailController::class)->idsPerPratica($pratica));

        $query = EmailMessage::acrossAllTenants()->where('email_messages.tenant_id', $pratica->tenant_id)
            ->whereNotIn('email_messages.id', $giaNelSinistro->all() ?: [0])
            ->with(['pratica.cliente:id,nome', 'attachments:id,email_message_id,is_inline']);

        if (mb_strlen($q) >= 2) {
            $like = '%'.str_replace(['!', '%', '_'], ['!!', '!%', '!_'], mb_strtolower($q)).'%';
            $query->where(fn ($w) => $w->whereRaw("lower(email_messages.subject) like ? escape '!'", [$like])
                ->orWhereRaw("lower(email_messages.from_address) like ? escape '!'", [$like])
                ->orWhereRaw("lower(coalesce(email_messages.from_name, '')) like ? escape '!'", [$like])
                ->orWhereRaw("lower(cast(email_messages.to_addresses as char)) like ? escape '!'", [$like]))
                ->where('email_timestamp', '>=', now()->subYear());
        } else {
            $indirizzi = EmailController::indirizziDelCliente($pratica);
            if (! $indirizzi) {
                return response()->json(['email' => [], 'indirizzi' => []]);
            }
            $query->where('email_timestamp', '>=', now()->subDays(120))
                ->where(function ($w) use ($indirizzi) {
                    foreach ($indirizzi as $indirizzo) {
                        $like = '%"'.str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $indirizzo).'"%';
                        $w->orWhereRaw('lower(email_messages.from_address) = ?', [$indirizzo])
                            ->orWhereRaw("lower(cast(email_messages.to_addresses as char)) like ? escape '!'", [$like])
                            ->orWhereRaw("lower(cast(email_messages.cc_addresses as char)) like ? escape '!'", [$like]);
                    }
                });
        }

        $email = $query->orderByDesc('email_timestamp')->limit(40)->get()->map(fn (EmailMessage $m) => [
            'id' => $m->id,
            'direction' => $m->direction,
            'da' => $m->direction === 'outbound' ? 'A '.implode(', ', (array) $m->to_addresses) : ($m->from_name ?: $m->from_address),
            'oggetto' => $m->subject,
            'anteprima' => \Illuminate\Support\Str::limit(trim(preg_replace('/\s+/', ' ', strip_tags((string) ($m->body_text ?: $m->body_html)))), 140),
            'data' => $m->email_timestamp?->toIso8601String(),
            'allegati' => $m->attachments->where('is_inline', false)->count(),
            'sinistro' => $m->pratica ? self::sinistro($m->pratica) : null,
        ]);

        return response()->json(['email' => $email, 'indirizzi' => $q === '' ? EmailController::indirizziDelCliente($pratica) : []]);
    }

    /** Sposta un messaggio WhatsApp in un sinistro (o lo toglie con pratica_id vuoto). */
    public function collegaWhatsapp(Request $request, int $id): JsonResponse
    {
        $messaggio = WhatsappMessage::acrossAllTenants()->findOrFail($id);
        abort_unless((int) $messaggio->tenant_id === (int) TenantContext::id(), 404);
        $pratica = $request->filled('pratica_id') ? $this->pratica((int) $request->input('pratica_id')) : null;

        $vecchia = $messaggio->pratica_id;
        $messaggio->update(['pratica_id' => $pratica?->id]);
        if ($pratica || $vecchia) {
            $doveRegistrare = $pratica ?? Pratica::withoutGlobalScopes()->find($vecchia);
            if ($doveRegistrare) {
                app(AuditLogger::class)->log($pratica ? 'whatsapp_collegato' : 'whatsapp_tolto', $doveRegistrare, $vecchia ? ['pratica_id' => $vecchia] : null, ['messaggio' => \Illuminate\Support\Str::limit((string) $messaggio->body, 80)]);
            }
        }

        return response()->json(['ok' => true, 'sinistro' => $pratica ? self::sinistro($pratica->load('cliente:id,nome')) : null]);
    }

    /** @return array{id: int, numero: string, cliente: ?string, etichetta: string, chiuso: bool} */
    public static function sinistro(Pratica $p): array
    {
        $numero = $p->numero;
        $cliente = $p->cliente?->nome;

        return [
            'id' => $p->id,
            'numero' => $numero,
            'cliente' => $cliente,
            'etichetta' => $numero.($cliente ? ' · '.$cliente : ''),
            'chiuso' => (bool) $p->currentStatus?->is_closed,
        ];
    }

    /** L'email e le risposte arrivate dopo (catena In-Reply-To), della stessa agenzia. */
    private function conRisposte(EmailMessage $messaggio): array
    {
        $ids = [$messaggio->id];
        $daSeguire = array_filter([$messaggio->message_id]);
        for ($giro = 0; $daSeguire && $giro < 10; $giro++) {
            $varianti = collect($daSeguire)->flatMap(fn ($id) => [trim($id, '<> '), '<'.trim($id, '<> ').'>'])->unique()->values()->all();
            $risposte = EmailMessage::acrossAllTenants()->where('tenant_id', $messaggio->tenant_id)
                ->whereIn('in_reply_to', $varianti)->whereNotIn('id', $ids)->get(['id', 'message_id']);
            $ids = array_merge($ids, $risposte->pluck('id')->all());
            $daSeguire = $risposte->pluck('message_id')->filter()->all();
        }

        return $ids;
    }

    private function email(int $id): EmailMessage
    {
        $messaggio = EmailMessage::acrossAllTenants()->findOrFail($id);
        abort_unless((int) $messaggio->tenant_id === (int) TenantContext::id(), 404);

        return $messaggio;
    }

    private function pratica(int $id): Pratica
    {
        $pratica = Pratica::withoutGlobalScopes()->with('cliente:id,nome')->find($id);
        abort_unless($pratica && (int) $pratica->tenant_id === (int) TenantContext::id(), 422, 'Sinistro non trovato.');

        return $pratica;
    }
}
