<?php

namespace App\Http\Controllers;

use App\Models\Contatto;
use App\Models\Pratica;
use App\Support\Formato;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Response;

class PdfExportController extends Controller
{
    /**
     * GET /pratiche/{pratica}/export-pdf
     *
     * Genera e scarica il "Pacchetto" della pratica in formato PDF A4.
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

        $pdf = self::schedaPdf($pratica);

        // Nel nome file il numero sinistro dell'agenzia (se impostato), altrimenti l'id.
        $numero = preg_replace('/[^A-Za-z0-9._-]+/', '-', ltrim($pratica->numero, '#'));
        $filename = sprintf('sinistro-%s-%s.pdf', trim($numero, '-') ?: $pratica->id, now()->format('Y-m-d'));

        return $pdf->download($filename);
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
