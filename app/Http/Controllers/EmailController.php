<?php

namespace App\Http\Controllers;

use App\Jobs\SyncTenantMailboxJob;
use App\Mail\OutboundEmailMessage;
use App\Models\Contatto;
use App\Models\EmailAttachment;
use App\Models\EmailLog;
use App\Models\EmailMessage;
use App\Models\EmailFirma;
use App\Models\EmailThread;
use App\Models\Pratica;
use App\Models\Tenant;
use App\Services\TenantMailerResolver;
use App\Support\AllegatiEmail;
use App\Support\TenantContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;

class EmailController extends Controller
{
    private const PRESIGNED_TTL = '+5 minutes';

    public function __construct(private readonly TenantMailerResolver $mailer)
    {
    }

    public function index(): InertiaResponse
    {
        $settings = auth()->user()->tenant->mailSettings;

        return Inertia::render('Email/Index', [
            'emailConfigured' => (bool) ($settings && $settings->is_active && $settings->imap_host),
            'puoCollegare' => ImpostazioniEmailController::puoCollegare(),
            'daRicollegare' => (bool) $settings?->oauth_revocato_at,
            'firme' => FirmaEmailController::elenco(),
        ]);
    }

    public function threads(): JsonResponse
    {
        $tenantId = auth()->user()->tenant_id;

        $threads = EmailThread::where('tenant_id', $tenantId)
            ->orderByRaw('last_message_at IS NULL, last_message_at DESC')
            ->get()
            ->map(fn (EmailThread $t) => $this->threadPayload($t));

        return response()->json(['threads' => $threads]);
    }

    /**
     * Sync IMAP immediato su richiesta dell'utente — non sostituisce il
     * poller schedulato ogni 2 minuti, gira in aggiunta per chi non vuole
     * aspettare.
     */
    public function sync(): JsonResponse
    {
        $tenantId = auth()->user()->tenant_id;

        SyncTenantMailboxJob::dispatchSync($tenantId);

        $threads = EmailThread::where('tenant_id', $tenantId)
            ->orderByRaw('last_message_at IS NULL, last_message_at DESC')
            ->get()
            ->map(fn (EmailThread $t) => $this->threadPayload($t));

        return response()->json(['threads' => $threads]);
    }

    public function messages(EmailThread $thread): JsonResponse
    {
        abort_unless(self::dellAgenzia($thread->tenant_id), 403);

        $thread->update(['unread_count' => 0]);

        $messages = $thread->messages()
            ->with(['attachments', 'pratica.cliente:id,nome', 'pratica.currentStatus:id,is_closed'])
            ->orderBy('email_timestamp')
            ->get()
            ->map(fn (EmailMessage $m) => $this->messagePayload($m));

        return response()->json(['messages' => $messages]);
    }

    public function reply(Request $request, EmailThread $thread): JsonResponse
    {
        $authed = auth()->user();
        abort_unless($thread->tenant_id === $authed->tenant_id, 403);

        $files = AllegatiEmail::daRichiesta($request);
        $data = $request->validate([
            'body' => ['required', 'string'],
            'firma_id' => ['nullable', 'integer'],
            'foto_nel_testo' => ['nullable', 'boolean'],
        ]);

        $lastMessage = $thread->messages()->orderByDesc('email_timestamp')->first();
        $subject = $this->replySubject($lastMessage?->subject ?? $thread->subject);

        $message = $this->sendAndStore(
            tenant: $authed->tenant,
            thread: $thread,
            to: $thread->counterpart_email,
            subject: $subject,
            praticaId: $lastMessage?->pratica_id,
            bodyHtml: nl2br(e($data['body'])),
            firma: $this->firma($data['firma_id'] ?? null),
            inReplyTo: $lastMessage?->message_id,
            files: $files,
            fotoNelTesto: $request->boolean('foto_nel_testo'),
            userId: $authed->id,
        );

        return response()->json(['message' => $message]);
    }

    public function compose(Request $request): JsonResponse
    {
        $authed = auth()->user();

        $files = AllegatiEmail::daRichiesta($request);
        $data = $request->validate([
            'to' => ['required', 'email'],
            'subject' => ['required', 'string', 'max:255'],
            'pratica_id' => ['nullable', 'integer'],
            'body' => ['required', 'string'],
            'firma_id' => ['nullable', 'integer'],
            'foto_nel_testo' => ['nullable', 'boolean'],
        ]);

        $thread = EmailThread::firstOrCreate(
            ['tenant_id' => $authed->tenant_id, 'counterpart_email' => $data['to']],
            ['subject' => $data['subject']]
        );

        $message = $this->sendAndStore(
            tenant: $authed->tenant,
            thread: $thread,
            to: $data['to'],
            subject: $data['subject'],
            praticaId: $this->praticaDelTenant($data['pratica_id'] ?? null),
            bodyHtml: nl2br(e($data['body'])),
            firma: $this->firma($data['firma_id'] ?? null),
            inReplyTo: null,
            files: $files,
            fotoNelTesto: $request->boolean('foto_nel_testo'),
            userId: $authed->id,
        );

        return response()->json(['thread' => $this->threadPayload($thread->fresh()), 'message' => $message]);
    }

    /**
     * Corrispondenza del sinistro: le email scritte dal sinistro e le loro risposte, quelle con il cliente
     * e quelle che citano il numero del sinistro nell'oggetto.
     */
    public function perPratica(Pratica $pratica): JsonResponse
    {
        $pratica->loadMissing('cliente');
        $indirizzi = self::indirizziCliente($pratica);
        $messaggi = $this->queryPerPratica($pratica)
            ->with('attachments')
            ->orderByDesc('email_timestamp')
            ->limit(200)
            ->get();

        $settings = $pratica->tenant?->mailSettings;
        $ispezione = $pratica->ispezioni()->latest()->with(['peritoContatto', 'carrozzeriaContatto'])->first();
        $destinatari = self::destinatari($pratica, $indirizzi, $ispezione);

        // Email partite dalle automazioni (benvenuto, avvisi…): prima si vedevano solo nel Registro email.
        $automatiche = EmailLog::acrossAllTenants()->where('tenant_id', $pratica->tenant_id)->where('pratica_id', $pratica->id)->with('automation:id,name')->latest('id')->limit(100)->get()
            ->map(fn (EmailLog $l) => [
                'id' => -$l->id, // negativo: non si confonde con le email della casella
                'direction' => 'outbound',
                'fromAddress' => '',
                'fromName' => null,
                'toAddresses' => array_values(array_filter([$l->to_address])),
                'ccAddresses' => $l->cc_addresses,
                'subject' => $l->subject,
                'bodyHtml' => $l->body_html,
                'bodyText' => $l->body_html ? null : match ($l->status) {
                    'skipped' => 'Non inviata: '.($l->error ?: 'motivo non indicato').'.',
                    'failed'  => 'Invio non riuscito: '.($l->error ?: 'errore sconosciuto').'.',
                    default   => 'Email inviata in automatico. Il testo delle email partite prima del 20/11/2026 non è stato salvato.',
                },
                'status' => $l->status,
                'automatica' => $l->automation?->name ?? 'Email automatica',
                'createdAt' => $l->created_at?->toIso8601String(),
                'attachments' => [],
            ]);

        $tutte = $messaggi->map(fn (EmailMessage $m) => $this->messagePayload($m))
            ->concat($automatiche)
            ->sortByDesc('createdAt')
            ->values();

        return response()->json([
            'messages' => $tutte,
            'destinatari' => $destinatari['scelti'],
            'rubrica' => auth()->user()->role === 'external' ? [] : $destinatari['rubrica'],
            'oggetto' => 'Sinistro '.ltrim($pratica->numero, '#').($pratica->cliente?->nome ? ' — '.$pratica->cliente->nome : ''),
            'emailConfigured' => (bool) ($settings && $settings->is_active && $settings->host),
        ]);
    }

    /**
     * Indirizzi email del cliente (nella scheda possono essercene più d'uno), esclusa la casella
     * dell'agenzia: se è stata messa lì, porterebbe nel sinistro tutta la posta.
     *
     * @return array<int, string>
     */
    /**
     * Chi si può scegliere come destinatario scrivendo dal sinistro: il cliente, chi è scelto nel sinistro
     * dalla rubrica (studio peritale, amministratore…), perito e carrozzeria della perizia. In "rubrica"
     * tutti gli altri contatti con email, da cercare nel campo.
     *
     * @return array{scelti: \Illuminate\Support\Collection, rubrica: \Illuminate\Support\Collection}
     */
    private static function destinatari(Pratica $pratica, array $indirizziCliente, $ispezione): array
    {
        $contatti = Contatto::acrossAllTenants()->where('tenant_id', $pratica->tenant_id)->where('is_active', true)
            ->whereNotNull('email')->where('email', '!=', '')->orderBy('nome')->get(['id', 'nome', 'email', 'tags']);

        $scelti = collect($indirizziCliente)->map(fn ($e) => ['label' => 'Cliente', 'nome' => $pratica->cliente?->nome, 'email' => $e]);
        foreach ($pratica->contatti ?? [] as $categoria => $id) {
            if ($c = $contatti->firstWhere('id', (int) $id)) {
                $scelti->push(['label' => Str::ucfirst((string) $categoria), 'nome' => $c->nome, 'email' => $c->email]);
            }
        }
        foreach (['Perito' => $ispezione?->peritoContatto, 'Carrozzeria' => $ispezione?->carrozzeriaContatto] as $label => $c) {
            if (filled($c?->email)) {
                $scelti->push(['label' => $label, 'nome' => $c->nome, 'email' => $c->email]);
            }
        }
        $scelti = $scelti->map(fn ($d) => [...$d, 'email' => trim((string) $d['email'])])
            ->filter(fn ($d) => filter_var($d['email'], FILTER_VALIDATE_EMAIL))
            ->unique(fn ($d) => mb_strtolower($d['email']))->values();

        $giaScelti = $scelti->pluck('email')->map(fn ($e) => mb_strtolower($e))->all();
        $rubrica = $contatti->map(fn (Contatto $c) => [
            'label' => Str::ucfirst((string) collect($c->tags ?? [])->first()) ?: 'Rubrica', 'nome' => $c->nome, 'email' => trim($c->email),
        ])->filter(fn ($d) => filter_var($d['email'], FILTER_VALIDATE_EMAIL) && ! in_array(mb_strtolower($d['email']), $giaScelti, true))->values();

        return ['scelti' => $scelti, 'rubrica' => $rubrica];
    }

    /** Id delle email che oggi si vedono nel sinistro (per proporre solo le altre in "Aggiungi email"). */
    public function idsPerPratica(Pratica $pratica): array
    {
        return $this->queryPerPratica($pratica)->limit(1000)->pluck('email_messages.id')->all();
    }

    /** Indirizzi del cliente del sinistro (senza la casella dell'agenzia). */
    public static function indirizziDelCliente(Pratica $pratica): array
    {
        return self::indirizziCliente($pratica->loadMissing('cliente'));
    }

    /**
     * Email del sinistro: scritte dal sinistro o collegate (con le risposte), quelle con il cliente,
     * quelle col numero nell'oggetto; mai quelle legate a un altro sinistro o tolte a mano da questo.
     */
    private function queryPerPratica(Pratica $pratica): \Illuminate\Database\Eloquent\Builder
    {
        $pratica->loadMissing('cliente');
        $indirizzi = self::indirizziCliente($pratica);
        $numeri = collect([$pratica->numeroCompagnia()])->filter(fn ($n) => mb_strlen((string) $n) >= 5)->values();
        // Indirizzo usato anche da altri clienti o in rubrica (es. l'amministratore di più condomini):
        // da lì si prendono solo le email che citano questo sinistro (numero o nome del cliente).
        $condivisi = self::indirizziCondivisi($pratica, $indirizzi);
        $riferimenti = self::riferimentiSinistro($pratica, $numeri);

        return EmailMessage::query()
            // Sempre e solo l'agenzia del sinistro (anche per il superadmin senza agenzia scelta).
            ->where('email_messages.tenant_id', $pratica->tenant_id)
            ->where(function ($q) use ($pratica, $indirizzi, $numeri, $condivisi, $riferimenti) {
                $q->where('pratica_id', $pratica->id);
                // Il cliente può essere mittente, uno qualsiasi dei destinatari o in copia.
                foreach ($indirizzi as $indirizzo) {
                    $like = '%"'.self::escapeLike($indirizzo).'"%';
                    $delCliente = fn ($w) => $w->whereHas('thread', fn ($t) => $t->whereRaw('lower(counterpart_email) = ?', [$indirizzo]))
                        ->orWhereRaw('lower(email_messages.from_address) = ?', [$indirizzo])
                        ->orWhereRaw("lower(cast(email_messages.to_addresses as char)) like ? escape '!'", [$like])
                        ->orWhereRaw("lower(cast(email_messages.cc_addresses as char)) like ? escape '!'", [$like]);
                    if (! in_array($indirizzo, $condivisi, true)) {
                        $q->orWhere($delCliente);
                    } elseif ($riferimenti['oggetto'] || $riferimenti['testo']) {
                        $q->orWhere(fn ($w) => $w->where($delCliente)->where(function ($r) use ($riferimenti) {
                            foreach ($riferimenti['oggetto'] as $t) {
                                $r->orWhereRaw("lower(email_messages.subject) like ? escape '!'", ['%'.self::escapeLike($t).'%']);
                            }
                            foreach ($riferimenti['testo'] as $t) {
                                $r->orWhereRaw("lower(email_messages.body_text) like ? escape '!'", ['%'.self::escapeLike($t).'%'])
                                    ->orWhereRaw("lower(email_messages.body_html) like ? escape '!'", ['%'.self::escapeLike($t).'%']);
                            }
                        }));
                    }
                }
                foreach ($numeri as $n) {
                    $q->orWhere('subject', 'like', '%'.$n.'%');
                }
            })
            // Le email già legate a un altro sinistro restano lì.
            ->where(fn ($q) => $q->whereNull('pratica_id')->orWhere('pratica_id', $pratica->id))
            // Tolte a mano da questo sinistro: non ricompaiono.
            ->whereNotExists(fn ($e) => $e->select(DB::raw(1))->from('email_messaggi_esclusi')
                ->whereColumn('email_messaggi_esclusi.email_message_id', 'email_messages.id')
                ->where('email_messaggi_esclusi.pratica_id', $pratica->id));

    }

    /**
     * Indirizzi del cliente che compaiono anche nella scheda di un altro cliente o in rubrica:
     * di solito l'amministratore di condominio, che scrive per tutti i suoi condomini.
     *
     * @return array<int, string>
     */
    private static function indirizziCondivisi(Pratica $pratica, array $indirizzi): array
    {
        return collect($indirizzi)->filter(function ($indirizzo) use ($pratica) {
            $like = '%'.self::escapeLike($indirizzo).'%';
            $altroCliente = \App\Models\Cliente::acrossAllTenants()->where('tenant_id', $pratica->tenant_id)
                ->where('id', '!=', $pratica->cliente_id)->whereRaw("lower(email) like ? escape '!'", [$like])->exists();

            return $altroCliente || Contatto::acrossAllTenants()->where('tenant_id', $pratica->tenant_id)
                ->whereRaw("lower(email) like ? escape '!'", [$like])->exists();
        })->values()->all();
    }

    /**
     * Come un'email può citare il sinistro: numero della compagnia (intero o l'ultima parte, es. 000595)
     * nell'oggetto o nel testo, nome del cliente (anche senza "Condominio") nell'oggetto.
     *
     * @return array{oggetto: array<int, string>, testo: array<int, string>}
     */
    private static function riferimentiSinistro(Pratica $pratica, $numeri): array
    {
        $codici = collect($numeri)->flatMap(fn ($n) => [mb_strtolower($n), mb_strtolower((string) Str::afterLast($n, '/'))])
            ->filter(fn ($n) => mb_strlen($n) >= 5)->unique()->values();

        $nome = mb_strtolower(trim(preg_replace('/\s+/', ' ', (string) $pratica->cliente?->nome)));
        $senzaPrefisso = trim(preg_replace('/^(condominio|cond\.?|supercondominio)\s+/u', '', $nome));
        $nomi = collect([$nome, $senzaPrefisso])->filter(fn ($n) => mb_strlen($n) >= 5)->unique()->values();

        return ['oggetto' => $codici->concat($nomi)->unique()->values()->all(), 'testo' => $codici->all()];
    }

    private static function escapeLike(string $testo): string
    {
        return str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $testo);
    }

    private static function indirizziCliente(Pratica $pratica): array
    {
        $settings = $pratica->tenant?->mailSettings;

        return collect(preg_split('/[\s;,<>]+/', mb_strtolower((string) $pratica->cliente?->email)))
            ->filter(fn ($e) => filter_var($e, FILTER_VALIDATE_EMAIL))
            ->reject(fn ($e) => in_array($e, [mb_strtolower((string) $settings?->from_address), mb_strtolower((string) $settings?->username)], true))
            ->unique()->values()->all();
    }

    /** Dati dell'agenzia in cui si lavora; il superadmin può solo leggere quelli di tutte. */
    private static function dellAgenzia(?int $tenantId): bool
    {
        return auth()->user()->role === 'superadmin' || (int) $tenantId === (int) TenantContext::id();
    }

    private function praticaDelTenant(?int $id): ?int
    {
        if (! $id) {
            return null;
        }
        abort_unless(Pratica::whereKey($id)->exists(), 404);

        return $id;
    }

    /** Firma scelta (solo tra quelle dell'utente o dell'agenzia). */
    private function firma(?int $id): ?EmailFirma
    {
        if (! $id) {
            return null;
        }
        $firma = EmailFirma::disponibiliPer(auth()->user())->find($id);
        abort_unless($firma, 422, 'La firma scelta non esiste più: scegline un\'altra.');

        return $firma;
    }

    public function downloadAttachment(EmailAttachment $attachment): JsonResponse
    {
        abort_unless(self::dellAgenzia($attachment->tenant_id), 403);

        $s3Client = Storage::disk('s3')->getClient();
        $command = $s3Client->getCommand('GetObject', [
            'Bucket' => config('filesystems.disks.s3.bucket'),
            'Key' => $attachment->s3_key,
            // Il file arriva da un mittente esterno: sempre scaricato, mai aperto come pagina (HTML/SVG).
            'ResponseContentDisposition' => \App\Services\AllegatoService::disposizioneDownload((string) $attachment->filename),
            'ResponseContentType' => 'application/octet-stream',
        ]);

        $url = (string) $s3Client->createPresignedRequest($command, self::PRESIGNED_TTL)->getUri();

        return response()->json(['url' => $url]);
    }

    /**
     * Anteprima nella pagina (immagini e PDF, anche le immagini dentro il testo delle email):
     * rimanda a un link S3 temporaneo che il browser mostra invece di scaricare.
     */
    public function viewAttachment(EmailAttachment $attachment): RedirectResponse
    {
        abort_unless($attachment->tenant_id === TenantContext::id(), 404);
        $tipo = $attachment->tipoAnteprima();
        abort_unless($tipo, 404);

        $s3Client = Storage::disk('s3')->getClient();
        $command = $s3Client->getCommand('GetObject', [
            'Bucket' => config('filesystems.disks.s3.bucket'),
            'Key' => $attachment->s3_key,
            'ResponseContentType' => strtolower($attachment->mime_type),
            'ResponseContentDisposition' => 'inline; filename="'.Str::ascii(str_replace('"', '', $attachment->filename)).'"',
            'ResponseCacheControl' => 'private, max-age=300',
        ]);

        return redirect()->away((string) $s3Client->createPresignedRequest($command, self::PRESIGNED_TTL)->getUri());
    }

    private function replySubject(?string $originalSubject): string
    {
        $originalSubject = $originalSubject ?: '(nessun oggetto)';

        return str_starts_with(strtolower($originalSubject), 're:')
            ? $originalSubject
            : "Re: {$originalSubject}";
    }

    /**
     * @param  array<int, UploadedFile>  $files
     */
    private function sendAndStore(
        Tenant $tenant,
        EmailThread $thread,
        string $to,
        string $subject,
        string $bodyHtml,
        ?string $inReplyTo,
        array $files,
        int $userId,
        ?int $praticaId = null,
        ?EmailFirma $firma = null,
        bool $fotoNelTesto = false,
    ): array {
        $host = parse_url(config('app.url'), PHP_URL_HOST) ?: 'localhost';
        $messageIdValue = Str::uuid()."@{$host}";

        // Foto mostrate dentro il testo: nell'email incorporate (cid), nella copia salvata dal nostro indirizzo.
        $foto = $fotoNelTesto ? array_values(array_filter($files, fn ($f) => AllegatiEmail::eFoto($f->getMimeType()))) : [];
        $cid = fn (int $i) => "foto-{$i}-{$messageIdValue}";
        $inline = [];
        $htmlFoto = '';
        foreach ($foto as $i => $f) {
            $inline[] = ['cid' => $cid($i), 'data' => $f->getContent(), 'mime' => $f->getMimeType(), 'nome' => $f->getClientOriginalName()];
            $htmlFoto .= AllegatiEmail::img('cid:'.$cid($i), $f->getClientOriginalName());
        }
        $daAllegare = array_values(array_filter($files, fn ($f) => ! in_array($f, $foto, true)));

        // Nell'email l'immagine della firma è incorporata; nella copia salvata punta a SinistroPro.
        $htmlEmail = $bodyHtml.$htmlFoto.($firma?->html(true) ?? '');
        $mailable = new OutboundEmailMessage($subject, $htmlEmail, $messageIdValue, $inReplyTo, $daAllegare, [...$inline, ...($firma?->immagine ? [[
            'cid' => $firma->cid(), 'data' => $firma->contenutoImmagine(), 'mime' => $firma->immagine_mime ?: 'image/png', 'nome' => 'firma.png',
        ]] : [])]);
        $testo = $bodyHtml;
        $bodyHtml .= $firma?->html(false) ?? '';

        $status = 'sent';
        try {
            $this->mailer->send($tenant, $to, $mailable);
        } catch (\Throwable $e) {
            Log::error('EmailController: invio email fallito', [
                'tenant_id' => $tenant->id,
                'to' => $to,
                'error' => $e->getMessage(),
            ]);
            $status = 'failed';
        }

        $settings = $tenant->mailSettings;
        $now = now();

        $emailMessage = EmailMessage::create([
            'tenant_id' => $tenant->id,
            'email_thread_id' => $thread->id,
            'pratica_id' => $praticaId,
            'user_id' => $userId,
            'direction' => 'outbound',
            'folder' => 'sent',
            'from_address' => $settings?->from_address ?? '',
            'from_name' => $settings?->from_name,
            'to_addresses' => [$to],
            'subject' => $subject,
            'body_html' => $bodyHtml,
            'body_text' => trim(strip_tags($bodyHtml)),
            'message_id' => $messageIdValue,
            'in_reply_to' => $inReplyTo,
            'status' => $status,
            'email_timestamp' => $now,
        ]);

        foreach ($daAllegare as $file) {
            $this->storeAttachment($file, $emailMessage);
        }
        if ($foto) {
            $copia = '';
            foreach ($foto as $i => $file) {
                $allegato = $this->storeAttachment($file, $emailMessage, $cid($i));
                $copia .= AllegatiEmail::img(route('email.attachments.view', $allegato, false), $file->getClientOriginalName());
            }
            $bodyHtml = $testo.$copia.($firma?->html(false) ?? '');
            $emailMessage->update(['body_html' => $bodyHtml]);
        }

        $thread->update([
            'last_message_at' => $now,
            'last_message_preview' => Str::limit(strip_tags($bodyHtml), 200),
            'subject' => $subject,
        ]);

        return $this->messagePayload($emailMessage->load('attachments'));
    }

    private function storeAttachment(UploadedFile $file, EmailMessage $message, ?string $cid = null): EmailAttachment
    {
        $extension = $file->getClientOriginalExtension();
        $s3Key = sprintf(
            'tenant_%d/email/%s%s',
            $message->tenant_id,
            (string) Str::uuid(),
            $extension ? '.'.$extension : ''
        );

        Storage::disk('s3')->put($s3Key, $file->getContent(), 'private');

        return EmailAttachment::create([
            'tenant_id' => $message->tenant_id,
            'email_message_id' => $message->id,
            'filename' => $file->getClientOriginalName(),
            'mime_type' => $cid ? $file->getMimeType() : $file->getClientMimeType(),
            'size' => $file->getSize(),
            's3_key' => $s3Key,
            'content_id' => $cid,
            'is_inline' => $cid !== null,
        ]);
    }

    private function threadPayload(EmailThread $t): array
    {
        return [
            'id' => $t->id,
            'counterpartEmail' => $t->counterpart_email,
            'counterpartName' => $t->counterpart_name,
            'subject' => $t->subject,
            'lastMessagePreview' => $t->last_message_preview,
            'lastMessageAt' => $t->last_message_at?->toIso8601String(),
            'unreadCount' => $t->unread_count,
        ];
    }

    private function messagePayload(EmailMessage $m): array
    {
        return [
            'id' => $m->id,
            'direction' => $m->direction,
            'fromAddress' => $m->from_address,
            'fromName' => $m->from_name,
            'toAddresses' => $m->to_addresses,
            'subject' => $m->subject,
            'ccAddresses' => $m->cc_addresses,
            'bodyHtml' => $m->body_html,
            // Email solo testo: prima non si vedeva nulla.
            'bodyText' => $m->body_html ? null : $m->body_text,
            'status' => $m->status,
            'praticaId' => $m->pratica_id,
            // Nella Posta: a quale sinistro è collegata (solo se caricato, per non fare una query per email).
            'sinistro' => $m->relationLoaded('pratica') && $m->pratica ? CollegaSinistroController::sinistro($m->pratica) : null,
            'createdAt' => $m->email_timestamp?->toIso8601String(),
            'attachments' => $m->attachments->map(fn (EmailAttachment $a) => $a->toPayload()),
        ];
    }
}
