<?php

namespace App\Http\Controllers;

use App\Models\Contatto;
use App\Models\Pratica;
use App\Services\PdfUnicoService;
use App\Support\Formato;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\Response;

class PdfExportController extends Controller
{
    /**
     * GET /pratiche/{pratica}/export-pdf
     *
     * Genera e scarica il "Pacchetto" della pratica in formato PDF A4: il PDF unico
     * (indice + scheda + tutti gli allegati in ordine). Se il PDF unico non riesce,
     * si scarica la sola scheda come prima e l'errore va nel log.
     * Il TenantScope sul route model binding impedisce l'accesso cross-tenant.
     */
    public function __invoke(Pratica $pratica): Response
    {
        // Unica query con tutti i dati necessari: zero N+1.
        $pratica->loadMissing([
            'tenant',
            'cliente:id,nome',
            'utenteCreatore:id,name,email',
            'currentStatus:id,name,color,is_closed',
            'note.user:id,name',
            'allegati',
        ]);

        // Nel nome file il numero sinistro dell'agenzia (se impostato), altrimenti l'id.
        $numero = preg_replace('/[^A-Za-z0-9._-]+/', '-', ltrim($pratica->numero, '#'));
        $filename = sprintf('sinistro-%s-%s.pdf', trim($numero, '-') ?: $pratica->id, now()->format('Y-m-d'));

        $svc = app(PdfUnicoService::class);
        $dir = PdfUnicoService::nuovaCartella();
        $out = tempnam(sys_get_temp_dir(), 'pacchetto_');
        try {
            $svc->genera($pratica, $svc->scaricaAllegati($pratica, $dir), $out);

            return response()->download($out, $filename, ['Content-Type' => 'application/pdf'])->deleteFileAfterSend();
        } catch (\Throwable $e) {
            @unlink($out);
            Log::error('Pacchetto PDF: PDF unico non generato, scarico la sola scheda', ['pratica_id' => $pratica->id, 'errore' => $e->getMessage()]);
        } finally {
            PdfUnicoService::pulisciCartella($dir);
        }

        return self::schedaPdf($pratica)->download($filename);
    }

    /** Scheda del sinistro (A4): usata qui e come prima parte del "PDF unico" (PdfUnicoService). */
    public static function schedaPdf(Pratica $pratica): \Barryvdh\DomPDF\PDF
    {
        return Pdf::loadView('pdf.pratica', self::datiVista($pratica))
            ->setPaper('a4', 'portrait')
            ->setOptions([
                'defaultFont' => 'DejaVu Sans',
                'isRemoteEnabled' => false,
                'isHtml5ParserEnabled' => true,
                'dpi' => 150,
            ]);
    }

    /** Dati per la vista; la riga del liquidatore solo per le agenzie che l'hanno chiesta (config/agenzie.php). */
    public static function datiVista(Pratica $pratica): array
    {
        $mostra = (bool) config('agenzie.'.$pratica->tenant_id.'.pdf_liquidatore');
        $id = $pratica->contatti['liquidatore'] ?? null;

        return [
            'pratica' => $pratica,
            'dataSinistro' => self::dataSinistro($pratica),
            'persona' => self::persona($pratica),
            'mostraLiquidatore' => $mostra,
            'liquidatore' => $mostra && $id
                ? Contatto::withoutGlobalScopes()->where('tenant_id', $pratica->tenant_id)->find($id)
                : null,
        ];
    }

    /**
     * Nome e cognome della persona a cui si riferisce il sinistro, per le agenzie che lo scrivono
     * nelle etichette (cliente = carrozzeria). null = riga non mostrata.
     */
    private static function persona(Pratica $pratica): ?string
    {
        if (! config('agenzie.'.$pratica->tenant_id.'.pdf_persona_da_etichette')) {
            return null;
        }

        $nomi = collect($pratica->tags ?? [])->map(fn ($t) => trim((string) $t))->filter()->unique();

        return $nomi->isNotEmpty() ? $nomi->implode(', ') : null;
    }

    /**
     * Data del sinistro (data dell'evento, non di apertura) per le agenzie che la vogliono nel PDF.
     * null = riga non mostrata; '' = riga mostrata ma campo vuoto.
     */
    private static function dataSinistro(Pratica $pratica): ?string
    {
        $nome = config('agenzie.'.$pratica->tenant_id.'.pdf_data_sinistro');
        if (! $nome) {
            return null;
        }

        $date = collect($pratica->tenant?->getCustomFieldsSchema() ?? [])->where('type', 'date');
        $campo = $date->firstWhere('name', $nome)
            ?? $date->first(fn ($c) => str_contains(mb_strtolower((string) ($c['label'] ?? '')), 'sinistro'));
        $valore = $campo ? trim((string) ($pratica->custom_fields[$campo['name']] ?? '')) : '';

        return $valore !== '' ? Formato::valore($valore) : '';
    }
}
