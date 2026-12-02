<?php

namespace App\Support;

use App\Models\Automation;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;

/** File e foto nelle email: limiti in comune tra email scritte a mano e automazioni, foto dentro il testo. */
class AllegatiEmail
{
    public const MAX_FILE = 10 * 1024 * 1024;

    /** Oltre, molte caselle (es. Gmail, 25 MB codificati) rifiutano l'email. */
    public const MAX_TOTALE = 18 * 1024 * 1024;

    public const MAX_NUMERO = 10;

    /** Formati che tutti i programmi di posta mostrano dentro il testo. */
    private const FOTO = ['image/jpeg', 'image/png', 'image/gif'];

    /**
     * File allegati alla richiesta, controllati. L'errore è sempre JSON: le pagine email usano axios.
     *
     * @return array<int, UploadedFile>
     */
    public static function daRichiesta(Request $request, string $campo = 'attachments'): array
    {
        $files = array_values(array_filter(is_array($f = $request->file($campo, [])) ? $f : [$f], fn ($x) => $x instanceof UploadedFile));
        if (count($files) > self::MAX_NUMERO) {
            self::rifiuta('Si possono allegare al massimo '.self::MAX_NUMERO.' file.');
        }
        foreach ($files as $file) {
            if (! $file->isValid() || $file->getSize() > self::MAX_FILE) {
                self::rifiuta('«'.$file->getClientOriginalName().'» non si può allegare: ogni file può pesare al massimo 10 MB.');
            }
        }
        if (array_sum(array_map(fn ($x) => $x->getSize(), $files)) > self::MAX_TOTALE) {
            self::rifiuta('Gli allegati insieme superano 18 MB: togline qualcuno.');
        }

        return $files;
    }

    public static function rifiuta(string $messaggio): never
    {
        throw new HttpResponseException(response()->json(['message' => $messaggio], 422));
    }

    public static function eFoto(?string $mime): bool
    {
        return in_array(strtolower((string) $mime), self::FOTO, true);
    }

    /** Foto dentro il testo dell'email. */
    public static function img(string $src, string $nome): string
    {
        return '<br><img src="'.e($src).'" alt="'.e($nome).'" style="max-width:600px;width:auto;height:auto;border:0;margin-top:8px">';
    }

    // ── Automazioni ──────────────────────────────────────────────────────────

    /** Carica un file per un'automazione dell'agenzia (non ancora collegato: succede al salvataggio). */
    public static function caricaPerAutomazione(UploadedFile $file, int $tenantId): array
    {
        $estensione = preg_replace('/[^a-z0-9]/', '', strtolower($file->getClientOriginalExtension()));
        $key = self::cartella($tenantId).Str::uuid().($estensione ? '.'.mb_substr($estensione, 0, 10) : '');
        $mime = $file->getMimeType() ?: 'application/octet-stream';
        if (! Storage::disk('s3')->put($key, $file->getContent(), 'private')) {
            self::rifiuta('Caricamento non riuscito, riprova.');
        }

        return [
            'nome' => mb_substr($file->getClientOriginalName(), 0, 200),
            'key' => $key,
            'mime' => $mime,
            'size' => $file->getSize(),
            'nel_testo' => self::eFoto($mime),
        ];
    }

    /** I file di un'automazione stanno solo qui: un'agenzia non può puntare a file di altri. */
    public static function cartella(int $tenantId): string
    {
        return "tenant_{$tenantId}/automazioni/";
    }

    public static function regolaChiave(int $tenantId): string
    {
        return '/^'.preg_quote(self::cartella($tenantId), '/').'[0-9a-f-]{36}(\.[a-z0-9]{1,10})?$/D';
    }

    /**
     * Contenuto dei file dell'automazione, pronto per l'email. Se un file manca l'email non parte:
     * meglio un errore che un messaggio senza l'allegato promesso.
     *
     * @return array<int, array{nome: string, mime: string, dati: string, cid: ?string}>
     */
    public static function contenuti(Automation $automation): array
    {
        return collect($automation->allegati ?? [])->map(function (array $a) use ($automation) {
            $dati = preg_match(self::regolaChiave((int) $automation->tenant_id), $a['key']) ? Storage::disk('s3')->get($a['key']) : null;
            if ($dati === null) {
                throw new RuntimeException("Allegato «{$a['nome']}» non trovato: ricaricalo nell'automazione.");
            }

            return [
                'nome' => $a['nome'],
                'mime' => $a['mime'],
                'dati' => $dati,
                'cid' => ! empty($a['nel_testo']) && self::eFoto($a['mime']) ? 'foto-'.md5($a['key']).'@sinistropro' : null,
            ];
        })->values()->all();
    }

    public static function elimina(array $allegati, int $tenantId): void
    {
        foreach ($allegati as $a) {
            if (preg_match(self::regolaChiave($tenantId), (string) ($a['key'] ?? ''))) {
                rescue(fn () => Storage::disk('s3')->delete($a['key']), report: false);
            }
        }
    }
}
