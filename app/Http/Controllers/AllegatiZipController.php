<?php

namespace App\Http\Controllers;

use App\Models\Pratica;
use App\Support\TenantContext;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use ZipArchive;

class AllegatiZipController extends Controller
{
    /**
     * GET /pratiche/{pratica}/allegati/zip
     *
     * Tutti gli allegati del sinistro in un unico ZIP, una cartella per categoria.
     * Il TenantScope sul route model binding impedisce l'accesso cross-tenant.
     */
    public function __invoke(Pratica $pratica): BinaryFileResponse
    {
        abort_unless($pratica->tenant_id === TenantContext::id(), 403);

        $allegati = $pratica->allegati()->with('category:id,name')->orderBy('id')->get();
        abort_if($allegati->isEmpty(), 404, 'Nessun allegato in questo sinistro.');

        set_time_limit(300);
        $tmp = tempnam(sys_get_temp_dir(), 'allegati_');
        $zip = new ZipArchive;
        abort_unless($zip->open($tmp, ZipArchive::OVERWRITE) === true, 500, 'Non riesco a preparare lo ZIP.');

        $usati = [];
        $mancanti = [];
        foreach ($allegati as $allegato) {
            try {
                $contenuto = Storage::disk('s3')->get($allegato->s3_key);
            } catch (\Throwable) {
                $contenuto = null;
            }
            if ($contenuto === null) {
                $mancanti[] = $allegato->nome_file;

                continue;
            }
            $cartella = self::pulisci($allegato->category?->name ?? 'Altri documenti');
            $nome = self::pulisci($allegato->nome_file ?: 'allegato-'.$allegato->id);
            $percorso = self::libero("{$cartella}/{$nome}", $usati);
            $zip->addFromString($percorso, $contenuto);
        }
        if ($mancanti) {
            $zip->addFromString('LEGGIMI - file non trovati.txt', "Questi allegati non sono stati trovati nell'archivio:\n- ".implode("\n- ", $mancanti)."\n");
        }
        $zip->close();

        $numero = Str::slug((string) ($pratica->numeroCompagnia() ?? $pratica->id)) ?: $pratica->id;

        return response()->download($tmp, "allegati-sinistro-{$numero}.zip", ['Content-Type' => 'application/zip'])
            ->deleteFileAfterSend();
    }

    /** Niente barre o caratteri che rompono i percorsi dentro lo ZIP. */
    private static function pulisci(string $nome): string
    {
        $nome = trim(preg_replace('/[\\\\\/:*?"<>|\x00-\x1F]+/u', '_', $nome), " .");

        return $nome === '' ? 'file' : mb_substr($nome, 0, 150);
    }

    /** Due file con lo stesso nome nella stessa cartella: "foto.jpg", "foto (2).jpg"… */
    private static function libero(string $percorso, array &$usati): string
    {
        $chiave = mb_strtolower($percorso);
        if (! isset($usati[$chiave])) {
            $usati[$chiave] = 1;

            return $percorso;
        }
        $info = pathinfo($percorso);
        $estensione = isset($info['extension']) ? '.'.$info['extension'] : '';
        do {
            $usati[$chiave]++;
            $nuovo = $info['dirname'].'/'.$info['filename'].' ('.$usati[$chiave].')'.$estensione;
        } while (isset($usati[mb_strtolower($nuovo)]));
        $usati[mb_strtolower($nuovo)] = 1;

        return $nuovo;
    }
}
