<?php

namespace App\Http\Controllers;

use App\Models\Pratica;
use App\Services\PdfUnicoService;
use App\Support\TenantContext;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use ZipArchive;

class AllegatiZipController extends Controller
{
    /**
     * GET /pratiche/{pratica}/allegati/zip
     *
     * Tutti gli allegati del sinistro in un unico ZIP, una cartella per categoria,
     * più "00 - PDF unico ….pdf": indice + scheda + tutti gli allegati in un solo PDF.
     * Il TenantScope sul route model binding impedisce l'accesso cross-tenant.
     */
    public function __invoke(Pratica $pratica): BinaryFileResponse
    {
        abort_unless($pratica->tenant_id === TenantContext::id(), 403);

        $allegati = $pratica->allegati()->exists();
        abort_if(! $allegati, 404, 'Nessun allegato in questo sinistro.');

        set_time_limit(600);
        $dir = PdfUnicoService::nuovaCartella();
        $tmp = tempnam(sys_get_temp_dir(), 'allegati_');
        $zip = new ZipArchive;
        abort_unless($zip->open($tmp, ZipArchive::OVERWRITE) === true, 500, 'Non riesco a preparare lo ZIP.');

        $numero = Str::slug((string) ($pratica->numeroCompagnia() ?? $pratica->id)) ?: $pratica->id;

        try {
            // Ogni file si scarica una volta sola su disco: serve sia allo ZIP sia al PDF unico.
            $svc = app(PdfUnicoService::class);
            $voci = $svc->scaricaAllegati($pratica, $dir);

            $usati = [];
            $mancanti = [];
            foreach ($voci as $v) {
                if ($v['path'] === null) {
                    $mancanti[] = $v['allegato']->nome_file;

                    continue;
                }
                $percorso = self::libero(self::pulisci($v['categoria']).'/'.self::pulisci($v['nome']), $usati);
                $zip->addFile($v['path'], $percorso);
            }
            if ($mancanti) {
                $zip->addFromString('LEGGIMI - file non trovati.txt', "Questi allegati non sono stati trovati nell'archivio:\n- ".implode("\n- ", $mancanti)."\n");
            }

            // Il PDF unico (indice + scheda + allegati in ordine). Se qualcosa va storto lo ZIP esce lo stesso.
            try {
                $unico = $dir.'/pdf-unico.pdf';
                $svc->genera($pratica, $voci, $unico);
                $zip->addFile($unico, "00 - PDF unico sinistro {$numero}.pdf");
            } catch (\Throwable $e) {
                Log::error('PDF unico non generato nello ZIP', ['pratica_id' => $pratica->id, 'errore' => $e->getMessage()]);
                $zip->addFromString('LEGGIMI - PDF unico non generato.txt', "Il PDF unico non si è potuto generare: gli allegati sono comunque tutti qui come file separati.\n");
            }

            $zip->close(); // qui ZipArchive legge davvero i file: la cartella si cancella dopo
        } finally {
            PdfUnicoService::pulisciCartella($dir);
        }

        return response()->download($tmp, "allegati-sinistro-{$numero}.zip", ['Content-Type' => 'application/zip'])
            ->deleteFileAfterSend();
    }

    /** Niente barre o caratteri che rompono i percorsi dentro lo ZIP. */
    private static function pulisci(string $nome): string
    {
        $nome = trim(preg_replace('/[\\\\\/:*?"<>|\x00-\x1F]+/u', '_', $nome), ' .');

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
