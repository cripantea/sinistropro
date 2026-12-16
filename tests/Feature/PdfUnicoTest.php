<?php

use App\Http\Controllers\PdfExportController;
use App\Models\Allegato;
use App\Models\Cliente;
use App\Models\DocumentCategory;
use App\Models\Pratica;
use App\Models\Tenant;
use App\Models\TenantStatus;
use App\Models\User;
use App\Services\PdfUnicoService;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use setasign\Fpdi\Fpdi;

// "PDF unico": indice + scheda + allegati in ordine, dentro lo ZIP e con il suo pulsante.

function pdfFinto(int $pagine, string $testo): string
{
    $pdf = new FPDF;
    $pdf->SetFont('Helvetica', '', 20);
    for ($i = 1; $i <= $pagine; $i++) {
        $pdf->AddPage();
        $pdf->Cell(0, 20, "$testo pagina $i");
    }

    return $pdf->Output('S');
}

function immagineFinta(string $tipo, int $w, int $h): string
{
    $img = imagecreatetruecolor($w, $h);
    imagefill($img, 0, 0, imagecolorallocate($img, 200, 30, 30));
    ob_start();
    $tipo === 'png' ? imagepng($img) : imagejpeg($img);
    imagedestroy($img);

    return ob_get_clean();
}

function pagineDi(string $contenuto): int
{
    $f = tempnam(sys_get_temp_dir(), 't');
    file_put_contents($f, $contenuto);
    try {
        return (new Fpdi)->setSourceFile($f);
    } finally {
        unlink($f);
    }
}

// PDF con password utente (fatto con Ghostscript: -sUserPassword=segreta).
const PDF_PROTETTO = 'JVBERi0xLjcKJcfsj6IKJSVJbnZvY2F0aW9uOiBncyAtcSAtZEJBVENIIC1kTk9QQVVTRSAtc0RFVklDRT1wZGZ3cml0ZSAtc093bmVyUGFzc3dvcmQ9PyAtc1VzZXJQYXNzd29yZD0/IC1zT3V0cHV0RmlsZT0/ID8gPwo1IDAgb2JqCjw8L0xlbmd0aCA2IDAgUi9GaWx0ZXIgL0ZsYXRlRGVjb2RlPj4Kc3RyZWFtCtHM02igeZVsuDPXzQHTK3c1H12oZs0WNEOHuvDwr2bsYLkXnAdhDdN4Dbq/wdGLm6TIQ/6zs86xQbMQYS6r5aGVt0jitM2yfYexBpwMTLlWZW5kc3RyZWFtCmVuZG9iago0IDAgb2JqCjw8L1R5cGUvUGFnZS9NZWRpYUJveCBbMCAwIDYxMiA3OTJdCi9Sb3RhdGUgMC9QYXJlbnQgMyAwIFIKL1Jlc291cmNlczw8L1Byb2NTZXRbL1BERiAvVGV4dF0KL0ZvbnQgOSAwIFIKPj4KL0NvbnRlbnRzIDUgMCBSCj4+CmVuZG9iagozIDAgb2JqCjw8IC9UeXBlIC9QYWdlcyAvS2lkcyBbCjQgMCBSCl0gL0NvdW50IDEKPj4KZW5kb2JqCjEgMCBvYmoKPDwvVHlwZSAvQ2F0YWxvZyAvUGFnZXMgMyAwIFIKL01ldGFkYXRhIDExIDAgUgo+PgplbmRvYmoKMTAgMCBvYmoKPDwvRmlsdGVyL0ZsYXRlRGVjb2RlL0xlbmd0aCAxOTM+PnN0cmVhbQqTXR9PNeS5fk62K9RN8N8xiAzIcV/FIfnPwQEdrJ0pxpw+1N+eoTxia9CzjX3VITP+AGLA8lHLvQSXWEhenp0QDGPCiI6Eb7roaAPxMIDyFd2e8DeBcx0k30xUhZg90mU6cRGsdqZel8Jm/a3X+tzypvZhbPUO6jdqSk0yFRguTaMfSRjgMtrTuha8SBhdGGgkKHNeqoDP3OYxeBwRHZ+ZvjwsMlAhoQaH3VSrx0k+yrXFTZCE8cP6VO9rxfxuaHfwCmVuZHN0cmVhbQplbmRvYmoKMTEgMCBvYmoKPDwvVHlwZS9NZXRhZGF0YQovU3VidHlwZS9YTUwvTGVuZ3RoIDE0NTc+PnN0cmVhbQo8P3hwYWNrZXQgYmVnaW49J++7vycgaWQ9J1c1TTBNcENlaGlIenJlU3pOVGN6a2M5ZCc/Pgo8P2Fkb2JlLXhhcC1maWx0ZXJzIGVzYz0iQ1JMRiI/Pgo8eDp4bXBtZXRhIHhtbG5zOng9J2Fkb2JlOm5zOm1ldGEvJyB4OnhtcHRrPSdYTVAgdG9vbGtpdCAyLjkuMS0xMywgZnJhbWV3b3JrIDEuNic+CjxyZGY6UkRGIHhtbG5zOnJkZj0naHR0cDovL3d3dy53My5vcmcvMTk5OS8wMi8yMi1yZGYtc3ludGF4LW5zIycgeG1sbnM6aVg9J2h0dHA6Ly9ucy5hZG9iZS5jb20vaVgvMS4wLyc+CjxyZGY6RGVzY3JpcHRpb24gcmRmOmFib3V0PSIiIHhtbG5zOnBkZj0naHR0cDovL25zLmFkb2JlLmNvbS9wZGYvMS4zLycgcGRmOlByb2R1Y2VyPSdHUEwgR2hvc3RzY3JpcHQgMTAuMDguMCcvPgo8cmRmOkRlc2NyaXB0aW9uIHJkZjphYm91dD0iIiB4bWxuczp4bXA9J2h0dHA6Ly9ucy5hZG9iZS5jb20veGFwLzEuMC8nPjx4bXA6TW9kaWZ5RGF0ZT4yMDI2LTEyLTE3VDAwOjE4OjQ4KzAxOjAwPC94bXA6TW9kaWZ5RGF0ZT4KPHhtcDpDcmVhdGVEYXRlPjIwMjYtMTItMTdUMDA6MTg6NDgrMDE6MDA8L3htcDpDcmVhdGVEYXRlPgo8eG1wOk1ldGFkYXRhRGF0ZT4yMDI2LTEyLTE3VDAwOjE4OjQ4KzAxOjAwPC94bXA6TWV0YWRhdGFEYXRlPgo8eG1wOkNyZWF0b3JUb29sPidVbmtub3duQXBwbGljYXRpb24nPC94bXA6Q3JlYXRvclRvb2w+PC9yZGY6RGVzY3JpcHRpb24+CjxyZGY6RGVzY3JpcHRpb24gcmRmOmFib3V0PSIiIHhtbG5zOnhtcE1NPSdodHRwOi8vbnMuYWRvYmUuY29tL3hhcC8xLjAvbW0vJyB4bXBNTTpEb2N1bWVudElEPSd1dWlkOjk4ZDE4MTY3LTMxYzMtMTFmZC0wMDAwLTRjNWY4ZjVjZjllYicvPgo8cmRmOkRlc2NyaXB0aW9uIHJkZjphYm91dD0iIiB4bWxuczp4bXBNTT0naHR0cDovL25zLmFkb2JlLmNvbS94YXAvMS4wL21tLycgeG1wTU06UmVuZGl0aW9uQ2xhc3M9J2RlZmF1bHQnLz4KPHJkZjpEZXNjcmlwdGlvbiByZGY6YWJvdXQ9IiIgeG1sbnM6eG1wTU09J2h0dHA6Ly9ucy5hZG9iZS5jb20veGFwLzEuMC9tbS8nIHhtcE1NOlZlcnNpb25JRD0nMScvPgo8cmRmOkRlc2NyaXB0aW9uIHJkZjphYm91dD0iIiB4bWxuczpkYz0naHR0cDovL3B1cmwub3JnL2RjL2VsZW1lbnRzLzEuMS8nIGRjOmZvcm1hdD0nYXBwbGljYXRpb24vcGRmJz48ZGM6dGl0bGU+PHJkZjpBbHQ+PHJkZjpsaSB4bWw6bGFuZz0neC1kZWZhdWx0Jz4nVW50aXRsZWQnPC9yZGY6bGk+PC9yZGY6QWx0PjwvZGM6dGl0bGU+PC9yZGY6RGVzY3JpcHRpb24+CjwvcmRmOlJERj4KPC94OnhtcG1ldGE+CiAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgIAogICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAKPD94cGFja2V0IGVuZD0ndyc/PgplbmRzdHJlYW0KZW5kb2JqCjggMCBvYmoKPDwvRmlsdGVyL0ZsYXRlRGVjb2RlCi9UeXBlL09ialN0bQovTiA0Ci9GaXJzdCAxOC9MZW5ndGggMTY1Pj5zdHJlYW0KbTNhGKYHgS9hyLgSmdcUxEVk5U8+q4Tsl1K1jKwSORak50HOxAj+qw5B6NfEJKpvxOMue4woVzdeEsBYe0eGJGH7nHauQ+/5c+GJOQH80ohTmt/WRjqH9eRZk48wMN7pwyp/LPXhxxxptCw27zcdDm6oD+qeein+TDIYMTO8SJQTX7q1yAIxO9REddNGliZ16V3BMee1iWQA1ajpPJ5NJ4E7DbKwCmVuZHN0cmVhbQplbmRvYmoKMTIgMCBvYmoKPDwvRmlsdGVyIC9TdGFuZGFyZCAvViAxIC9MZW5ndGggNDAgL1IgMiAvUCAtNCAvTyAoAnSVJwmM6cgGVO1jb1qSJYG8OZ40kBXkSLO6QLtBaU8pCi9VICjOngndWgEhjIIXQPRvHwRrC6DTz4ST5R5WxpaG5zmZRCk+PgplbmRvYmoKMTMgMCBvYmoKPDwKL1R5cGUgL1hSZWYKL1NpemUgMTQKL1Jvb3QgMSAwIFIgL0luZm8gMiAwIFIKL0lEIFs8MEUxQjExQ0Y0NTNDNjQ4MjlFRUQ5OEE1MkUxQjc3RkE+PDBFMUIxMUNGNDUzQzY0ODI5RUVEOThBNTJFMUI3N0ZBPl0KL0VuY3J5cHQgMTIgMCBSIC9JbmRleCBbMCAxNCBdCi9XIFsxIDIgMl0KL0ZpbHRlciAvRmxhdGVEZWNvZGUvTGVuZ3RoIDYwCj4+CnN0cmVhbQp4nGNgYPj/n5HxNgMDEwMHAzMj4wIGBkZGYSDBUAsRAxNMjJzyEBYjI5MMUJZZEUhwKYOIDQwMAAk1BZUKZW5kc3RyZWFtCmVuZG9iagpzdGFydHhyZWYKMjczNgolJUVPRgo=';

beforeEach(function () {
    Storage::fake('s3');
    $this->tenant = Tenant::create(['name' => 'Agenzia']);
    $stato = TenantStatus::create(['tenant_id' => $this->tenant->id, 'name' => 'Aperto', 'color' => '#000', 'order' => 0, 'is_initial' => true]);
    $this->admin = User::factory()->create(['tenant_id' => $this->tenant->id, 'role' => 'tenant-admin']);
    $cliente = Cliente::create(['tenant_id' => $this->tenant->id, 'nome' => 'Anna Bianchi']);
    $this->pratica = Pratica::create(['tenant_id' => $this->tenant->id, 'utente_creatore_id' => $this->admin->id, 'cliente_id' => $cliente->id, 'current_status_id' => $stato->id]);

    $this->actingAs($this->admin);
    $this->allega = function (string $nome, string $contenuto, ?int $cat = null): void {
        $k = 'k'.uniqid();
        Storage::disk('s3')->put($k, $contenuto);
        Allegato::create(['tenant_id' => $this->tenant->id, 'pratica_id' => $this->pratica->id, 'nome_file' => $nome, 's3_key' => $k, 'document_category_id' => $cat]);
    };
});

test('allegati in ordine di pagina: PDF uniti, immagini una pagina ciascuna, il resto elencato come non incluso', function () {
    $perizia = DocumentCategory::create(['name' => 'Perizia']);
    $cai = DocumentCategory::create(['name' => 'CAI']);
    // Caricati in ordine sparso: nel PDF vanno per categoria (CAI, Perizia, poi senza categoria) e per caricamento.
    ($this->allega)('perizia.pdf', pdfFinto(3, 'PERIZIA'), $perizia->id);
    ($this->allega)('modulo-cai.pdf', pdfFinto(2, 'CAI'), $cai->id);
    ($this->allega)('foto-danno.jpg', immagineFinta('jpg', 1200, 800), $cai->id);
    ($this->allega)('verbale.docx', 'PK finto docx');
    ($this->allega)('foto-targa.png', immagineFinta('png', 400, 900));
    ($this->allega)('rotto.pdf', 'questo non è un pdf');
    ($this->allega)('protetto.pdf', base64_decode(PDF_PROTETTO));
    Allegato::create(['tenant_id' => $this->tenant->id, 'pratica_id' => $this->pratica->id, 'nome_file' => 'perso.pdf', 's3_key' => 'non-esiste']);

    $svc = app(PdfUnicoService::class);
    $dir = PdfUnicoService::nuovaCartella();
    $out = $dir.'/out.pdf';
    $righe = $svc->genera($this->pratica, $svc->scaricaAllegati($this->pratica, $dir), $out);

    expect(array_column($righe, 'nome'))->toBe(['modulo-cai.pdf', 'foto-danno.jpg', 'perizia.pdf', 'verbale.docx', 'foto-targa.png', 'rotto.pdf', 'protetto.pdf', 'perso.pdf']);

    // 1 pagina di indice + 1 di scheda, poi CAI (2) da p.3, foto (1) p.5, perizia (3) p.6, targa p.9.
    expect(array_column($righe, 'pagina'))->toBe([3, 5, 6, null, 9, null, null, null]);
    expect(collect($righe)->pluck('motivo', 'nome')->filter()->all())->toBe([
        'verbale.docx' => 'formato non convertibile (.docx)',
        'rotto.pdf' => 'PDF danneggiato o non leggibile',
        'protetto.pdf' => 'PDF protetto da password',
        'perso.pdf' => "file non trovato nell'archivio",
    ]);
    expect(pagineDi(file_get_contents($out)))->toBe(9);

    PdfUnicoService::pulisciCartella($dir);
    expect(is_dir($dir))->toBeFalse();
});

test('lo ZIP contiene anche il PDF unico; il pulsante separato scarica solo il PDF', function () {
    ($this->allega)('a.pdf', pdfFinto(2, 'A'));
    ($this->allega)('b.jpg', immagineFinta('jpg', 300, 300));

    $r = $this->actingAs($this->admin)->get("/pratiche/{$this->pratica->id}/allegati/zip")->assertOk();
    $zip = new ZipArchive;
    $zip->open($r->baseResponse->getFile()->getPathname());
    $nomePdf = "00 - PDF unico sinistro {$this->pratica->id}.pdf";
    expect($zip->getFromName('Altri documenti/a.pdf'))->not->toBeFalse()
        ->and($zip->getFromName('Altri documenti/b.jpg'))->not->toBeFalse()
        ->and(pagineDi($zip->getFromName($nomePdf)))->toBe(5); // indice + scheda + 2 + 1
    $zip->close();

    $r = $this->get("/pratiche/{$this->pratica->id}/pdf-unico")->assertOk();
    expect($r->headers->get('content-type'))->toBe('application/pdf')
        ->and(pagineDi(file_get_contents($r->baseResponse->getFile()->getPathname())))->toBe(5);

    // Un'altra agenzia non scarica.
    $estranea = Tenant::create(['name' => 'Estranea']);
    $this->actingAs(User::factory()->create(['tenant_id' => $estranea->id, 'role' => 'tenant-admin']))
        ->get("/pratiche/{$this->pratica->id}/pdf-unico")->assertNotFound();
});

test('con molti allegati l\'indice va su più pagine e i numeri di pagina restano giusti', function () {
    for ($i = 1; $i <= 45; $i++) {
        ($this->allega)("doc-$i.pdf", pdfFinto(1, "DOC $i"));
    }
    $svc = app(PdfUnicoService::class);
    $dir = PdfUnicoService::nuovaCartella();
    $righe = $svc->genera($this->pratica, $svc->scaricaAllegati($this->pratica, $dir), $dir.'/out.pdf');

    // 2 pagine di indice + la scheda (che con 45 allegati è più lunga), poi un allegato per pagina.
    $scheda = pagineDi(PdfExportController::schedaPdf($this->pratica->fresh())->output());
    expect($righe[0]['pagina'])->toBe(2 + $scheda + 1)
        ->and($righe[44]['pagina'])->toBe(2 + $scheda + 45)
        ->and(pagineDi(file_get_contents($dir.'/out.pdf')))->toBe(2 + $scheda + 45);
    PdfUnicoService::pulisciCartella($dir);
});

test('"Scarica Pacchetto PDF" dà il PDF unico; se fallisce, la sola scheda e l\'errore nel log', function () {
    ($this->allega)('a.pdf', pdfFinto(2, 'A'));
    ($this->allega)('b.jpg', immagineFinta('jpg', 300, 300));
    $nome = 'attachment; filename=sinistro-'.$this->pratica->id.'-'.now()->format('Y-m-d').'.pdf';

    $r = $this->get("/pratiche/{$this->pratica->id}/export-pdf")->assertOk()->assertHeader('content-disposition', $nome);
    expect(pagineDi(file_get_contents($r->baseResponse->getFile()->getPathname())))->toBe(5); // indice + scheda + 2 + 1

    // Il PDF unico si rompe: esce comunque la scheda.
    $this->mock(PdfUnicoService::class, fn ($m) => $m->shouldReceive('scaricaAllegati')->andThrow(new RuntimeException('S3 giù')));
    Log::spy();
    $r = $this->get("/pratiche/{$this->pratica->id}/export-pdf")->assertOk()->assertHeader('content-disposition', $nome);
    expect(pagineDi($r->getContent()))->toBe(1);
    Log::shouldHaveReceived('error')->withArgs(fn ($msg, $ctx) => str_contains($msg, 'PDF unico non generato') && $ctx['errore'] === 'S3 giù');
});
