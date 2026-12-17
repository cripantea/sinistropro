<?php

namespace App\Http\Controllers;

use App\Models\Pratica;
use App\Services\PdfUnicoService;
use App\Support\TenantContext;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class PdfUnicoController extends Controller
{
    /**
     * GET /pratiche/{pratica}/pdf-unico
     *
     * Solo il PDF unico: indice, scheda del sinistro e tutti gli allegati in ordine.
     * Il TenantScope sul route model binding impedisce l'accesso cross-tenant.
     */
    public function __invoke(Pratica $pratica, PdfUnicoService $svc): BinaryFileResponse
    {
        abort_unless($pratica->tenant_id === TenantContext::id(), 403);

        $dir = PdfUnicoService::nuovaCartella();
        $out = tempnam(sys_get_temp_dir(), 'pdfunico_');
        try {
            $svc->genera($pratica, $svc->scaricaAllegati($pratica, $dir), $out);
        } catch (\Throwable $e) {
            @unlink($out);
            report($e);
            abort(500, 'Non riesco a generare il PDF unico. Scarica gli allegati con lo ZIP.');
        } finally {
            PdfUnicoService::pulisciCartella($dir);
        }

        $numero = trim(preg_replace('/[^A-Za-z0-9._-]+/', '-', ltrim($pratica->numero, '#')), '-') ?: $pratica->id;

        return response()->download($out, "sinistro-{$numero}-pdf-unico-".now()->format('Y-m-d').'.pdf', ['Content-Type' => 'application/pdf'])
            ->deleteFileAfterSend();
    }
}
