<?php

namespace App\Services;

use App\Http\Controllers\PdfExportController;
use App\Models\Allegato;
use App\Models\Pratica;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use setasign\Fpdi\Fpdi;

/**
 * "PDF unico" del sinistro: un solo PDF con, in ordine,
 *   1. indice (n., allegato, pagina di inizio; i file che non entrano sono elencati come "non incluso nel PDF"),
 *   2. scheda del sinistro (la stessa del "Pacchetto PDF"),
 *   3. tutti gli allegati, nell'ordine in cui la pagina del sinistro li mostra (categoria per nome, poi ordine di caricamento).
 *
 * I PDF si uniscono così come sono (FPDI; se il parser gratuito non li legge, prima passano da Ghostscript in PDF 1.4).
 * Le immagini diventano una pagina A4 ciascuna, adattate alla pagina. Il resto (docx, msg, video…) resta solo come
 * file separato. Un allegato rotto o protetto da password si salta e si segna nell'indice: il PDF esce lo stesso.
 *
 * Uso: $voci = $svc->scaricaAllegati($pratica, $dir); $svc->genera($pratica, $voci, $out);
 * Tutti i file temporanei stanno in $dir: chi chiama la cancella con pulisciCartella() a fine richiesta.
 */
class PdfUnicoService
{
    /** Oltre questi limiti i file restano solo nel pacchetto: il PDF unico vive tutto in memoria mentre si scrive. */
    public const MAX_BYTE_INCLUSI = 200 * 1024 * 1024;

    public const MAX_PAGINE = 1500;

    /** Immagini più grandi (in pixel) non si aprono: GD userebbe troppa RAM. */
    private const MAX_PIXEL_IMMAGINE = 40_000_000;

    /** Lato lungo delle immagini nel PDF: basta per stampare A4 a ~170 dpi, il file resta leggero. */
    private const LATO_IMMAGINE = 2000;

    private const ESTENSIONI_IMMAGINE = ['jpg', 'jpeg', 'png', 'gif', 'webp', 'bmp', 'heic', 'heif'];

    private ?string $gs = null;

    private bool $gsCercato = false;

    /** Cartella temporanea nuova (sotto la temp di sistema). */
    public static function nuovaCartella(): string
    {
        $dir = sys_get_temp_dir().'/pdf-unico-'.bin2hex(random_bytes(8));
        mkdir($dir, 0700, true);

        return $dir;
    }

    public static function pulisciCartella(?string $dir): void
    {
        if (! $dir || ! is_dir($dir)) {
            return;
        }
        foreach (scandir($dir) ?: [] as $f) {
            if ($f !== '.' && $f !== '..') {
                @unlink($dir.'/'.$f);
            }
        }
        @rmdir($dir);
    }

    /** Allegati del sinistro nell'ordine della pagina: categorie per nome (senza categoria in fondo), poi per id. */
    public static function allegatiInOrdine(Pratica $pratica): Collection
    {
        return $pratica->allegati()->with('category:id,name')->orderBy('id')->get()
            ->sortBy(fn (Allegato $a) => [$a->category ? 0 : 1, mb_strtolower($a->category?->name ?? ''), $a->id])
            ->values();
    }

    /**
     * Scarica ogni allegato in $dir (in streaming, mai tutto in memoria).
     *
     * @return list<array{allegato: Allegato, nome: string, categoria: string, path: ?string}> path null = file non trovato
     */
    public function scaricaAllegati(Pratica $pratica, string $dir): array
    {
        $voci = [];
        foreach (self::allegatiInOrdine($pratica) as $i => $allegato) {
            $path = $dir.'/a'.$i;
            $ok = false;
            try {
                $in = Storage::disk('s3')->readStream($allegato->s3_key);
                if ($in) {
                    $out = fopen($path, 'wb');
                    stream_copy_to_stream($in, $out);
                    fclose($out);
                    fclose($in);
                    $ok = true;
                }
            } catch (\Throwable) {
                $ok = false;
            }
            if (! $ok) {
                @unlink($path);
            }
            $voci[] = [
                'allegato' => $allegato,
                'nome' => $allegato->nome_file ?: 'allegato-'.$allegato->id,
                'categoria' => $allegato->category?->name ?? 'Altri documenti',
                'path' => $ok ? $path : null,
            ];
        }

        return $voci;
    }

    /**
     * Scrive il PDF unico in $output. Restituisce le righe dell'indice (utile per i test e per i log).
     *
     * @param  list<array{nome: string, categoria: string, path: ?string}>  $voci
     * @return list<array{n: int, nome: string, categoria: string, pagina: ?int, pagine: int, motivo: ?string}>
     */
    public function genera(Pratica $pratica, array $voci, string $output): array
    {
        @set_time_limit(600);
        self::alzaMemoria('512M');
        $dir = dirname($output);

        // 1. Scheda del sinistro (stessa vista del Pacchetto PDF).
        $pratica->loadMissing(['tenant', 'cliente:id,nome', 'utenteCreatore:id,name,email', 'currentStatus:id,name,color,is_closed', 'note.user:id,name', 'allegati']);
        $schedaPath = $dir.'/scheda.pdf';
        file_put_contents($schedaPath, PdfExportController::schedaPdf($pratica)->output());
        $paginePerScheda = $this->provaPdf($schedaPath);
        if (! $paginePerScheda && ($c = $this->compat($schedaPath, $dir.'/scheda-14.pdf'))) {
            [$schedaPath, $paginePerScheda] = [$c, $this->provaPdf($c)];
        }
        $paginePerScheda = (int) $paginePerScheda;

        // 2. Primo giro: cosa entra, come e quante pagine (ogni file aperto e importato per prova, poi lasciato).
        $righe = [];
        $byte = 0;
        $pagineTot = $paginePerScheda;
        foreach (array_values($voci) as $i => $v) {
            $riga = ['n' => $i + 1, 'nome' => $v['nome'], 'categoria' => $v['categoria'], 'pagina' => null, 'pagine' => 0, 'motivo' => null, 'tipo' => null, 'file' => null];
            [$tipo, $file, $pagine, $motivo] = $this->prepara($v['path'], $v['nome'], $dir.'/p'.$i);
            $peso = $file && is_file($file) ? filesize($file) : 0;
            if ($tipo && ($byte + $peso > self::MAX_BYTE_INCLUSI || $pagineTot + $pagine > self::MAX_PAGINE)) {
                [$tipo, $motivo] = [null, 'superato il limite di dimensione del PDF unico'];
            }
            if ($tipo) {
                $byte += $peso;
                $pagineTot += $pagine;
                $riga = [...$riga, 'tipo' => $tipo, 'file' => $file, 'pagine' => $pagine];
            } else {
                $riga['motivo'] = $motivo;
            }
            $righe[] = $riga;
        }

        // 3. Pagine dell'indice e pagina di inizio di ogni allegato.
        $pagineIndice = count($this->impagina($righe));
        $pagina = $pagineIndice + 1;
        $inizioScheda = $paginePerScheda ? $pagina : null;
        $pagina += $paginePerScheda;
        foreach ($righe as &$r) {
            if ($r['tipo']) {
                $r['pagina'] = $pagina;
                $pagina += $r['pagine'];
            }
        }
        unset($r);

        // 4. Secondo giro: scrittura.
        $pdf = new Fpdi('P', 'mm', 'A4');
        $pdf->SetAutoPageBreak(false);
        $pdf->SetTitle(self::t('Sinistro '.$pratica->numero.' - PDF unico'));
        $pdf->SetCreator('SinistroPro');
        $link = [];
        foreach ($righe as $r) {
            if ($r['tipo']) {
                $link[$r['n']] = $pdf->AddLink();
            }
        }
        $linkScheda = $pdf->AddLink();

        $this->scriviIndice($pdf, $pratica, $righe, $inizioScheda, $linkScheda, $link);

        if ($paginePerScheda) {
            $pdf->SetLink($linkScheda, 0, $pdf->PageNo() + 1);
            $this->importaPdf($pdf, $schedaPath);
        }
        foreach ($righe as $r) {
            if (! $r['tipo']) {
                continue;
            }
            $pdf->SetLink($link[$r['n']], 0, $pdf->PageNo() + 1);
            $r['tipo'] === 'pdf'
                ? $this->importaPdf($pdf, $r['file'])
                : $this->paginaImmagine($pdf, $r['file'], $r['n'], $r['nome']);
        }

        $pdf->Output('F', $output);

        return array_map(fn ($r) => array_diff_key($r, ['tipo' => 1, 'file' => 1]), $righe);
    }

    /**
     * Decide come trattare un file.
     *
     * @return array{0: ?string, 1: ?string, 2: int, 3: ?string} [tipo 'pdf'|'img'|null, file da usare, pagine, motivo se escluso]
     */
    private function prepara(?string $path, string $nome, string $base): array
    {
        if ($path === null || ! is_file($path)) {
            return [null, null, 0, 'file non trovato nell\'archivio'];
        }
        if (filesize($path) === 0) {
            return [null, null, 0, 'file vuoto'];
        }

        $est = mb_strtolower(pathinfo($nome, PATHINFO_EXTENSION));
        $mime = (string) (@mime_content_type($path) ?: '');

        if ($est === 'pdf' || $mime === 'application/pdf') {
            if ($n = $this->provaPdf($path)) {
                return ['pdf', $path, $n, null];
            }
            $compat = $this->compat($path, $base.'.pdf');
            if ($compat && ($n = $this->provaPdf($compat))) {
                return ['pdf', $compat, $n, null];
            }

            return [null, null, 0, $this->cifrato($path) ? 'PDF protetto da password' : 'PDF danneggiato o non leggibile'];
        }

        if (in_array($est, self::ESTENSIONI_IMMAGINE, true) || str_starts_with($mime, 'image/')) {
            $jpg = $base.'.jpg';
            $motivo = $this->immagineInJpeg($path, $jpg, $est, $mime);

            return $motivo === null ? ['img', $jpg, 1, null] : [null, null, 0, $motivo];
        }

        return [null, null, 0, 'formato non convertibile'.($est ? ' (.'.$est.')' : '')];
    }

    /** Numero di pagine se FPDI riesce a importarle tutte, altrimenti null. */
    private function provaPdf(string $path): ?int
    {
        try {
            $prova = new Fpdi;
            $n = $prova->setSourceFile($path);
            for ($i = 1; $i <= $n; $i++) {
                $prova->importPage($i);
            }

            return $n > 0 ? $n : null;
        } catch (\Throwable) {
            return null;
        } finally {
            unset($prova);
        }
    }

    private function importaPdf(Fpdi $pdf, string $path): void
    {
        $n = $pdf->setSourceFile($path);
        for ($i = 1; $i <= $n; $i++) {
            $tpl = $pdf->importPage($i);
            $s = $pdf->getTemplateSize($tpl);
            $pdf->AddPage($s['orientation'], [$s['width'], $s['height']]);
            $pdf->useTemplate($tpl);
        }
    }

    /** Un'immagine per pagina A4 (verticale o orizzontale come l'immagine), centrata, margini 10 mm, nome in alto. */
    private function paginaImmagine(Fpdi $pdf, string $jpg, int $n, string $nome): void
    {
        [$w, $h] = getimagesize($jpg);
        $orizzontale = $w > $h;
        $pdf->AddPage($orizzontale ? 'L' : 'P', 'A4');
        [$pw, $ph] = $orizzontale ? [297, 210] : [210, 297];

        $pdf->SetFont('Helvetica', '', 8);
        $pdf->SetTextColor(120, 120, 120);
        $pdf->SetXY(10, 5);
        $pdf->Cell($pw - 20, 4, self::taglia($pdf, self::t($n.'. '.$nome), $pw - 20));

        $maxW = $pw - 20;
        $maxH = $ph - 22;
        $scala = min($maxW / $w, $maxH / $h);
        $iw = $w * $scala;
        $ih = $h * $scala;
        $pdf->Image($jpg, ($pw - $iw) / 2, 12 + ($maxH - $ih) / 2, $iw, $ih, 'JPG');
    }

    /** Converte in JPEG (orientamento EXIF corretto, lato lungo max 2000 px). null = ok, altrimenti il motivo. */
    private function immagineInJpeg(string $src, string $dest, string $est, string $mime): ?string
    {
        if (in_array($est, ['heic', 'heif'], true) || in_array($mime, ['image/heic', 'image/heif'], true)) {
            return $this->heicInJpeg($src, $dest) ? null : 'immagine HEIC non convertibile sul server';
        }

        $info = @getimagesize($src);
        if (! $info || ! $info[0] || ! $info[1]) {
            return 'immagine danneggiata o formato non supportato';
        }
        if ($info[0] * $info[1] > self::MAX_PIXEL_IMMAGINE) {
            return 'immagine troppo grande ('.$info[0].'x'.$info[1].' px)';
        }

        try {
            $img = @imagecreatefromstring((string) file_get_contents($src));
            if (! $img) {
                return 'immagine danneggiata o formato non supportato';
            }
            if ($info[2] === IMAGETYPE_JPEG && function_exists('exif_read_data')) {
                $orient = (int) (@exif_read_data($src)['Orientation'] ?? 1);
                $ruota = [3 => 180, 6 => -90, 8 => 90][$orient] ?? 0;
                if ($ruota && ($r = imagerotate($img, $ruota, 0))) {
                    imagedestroy($img);
                    $img = $r;
                }
            }
            $w = imagesx($img);
            $h = imagesy($img);
            if (max($w, $h) > self::LATO_IMMAGINE) {
                $k = self::LATO_IMMAGINE / max($w, $h);
                $s = imagescale($img, max(1, (int) round($w * $k)), max(1, (int) round($h * $k)), IMG_BICUBIC);
                if ($s) {
                    imagedestroy($img);
                    $img = $s;
                }
            }
            // Trasparenza (PNG/GIF/WEBP) su fondo bianco: il JPEG non ha canale alfa.
            $fondo = imagecreatetruecolor(imagesx($img), imagesy($img));
            imagefill($fondo, 0, 0, imagecolorallocate($fondo, 255, 255, 255));
            imagecopy($fondo, $img, 0, 0, 0, 0, imagesx($img), imagesy($img));
            imagedestroy($img);
            $ok = imagejpeg($fondo, $dest, 85);
            imagedestroy($fondo);

            return $ok ? null : 'conversione dell\'immagine non riuscita';
        } catch (\Throwable $e) {
            Log::warning('PdfUnico: immagine non convertita', ['errore' => $e->getMessage()]);

            return 'immagine danneggiata o formato non supportato';
        }
    }

    /** HEIC: con Imagick se c'è (e se ha il delegato HEIF), altrimenti resta fuori. */
    private function heicInJpeg(string $src, string $dest): bool
    {
        if (! class_exists(\Imagick::class)) {
            return false;
        }
        try {
            $im = new \Imagick($src);
            $im->autoOrient();
            $im->thumbnailImage(self::LATO_IMMAGINE, self::LATO_IMMAGINE, true);
            $im->setImageFormat('jpeg');
            $im->setImageCompressionQuality(85);
            $ok = $im->writeImage($dest);
            $im->clear();

            return $ok && is_file($dest);
        } catch (\Throwable) {
            return false;
        }
    }

    /** Riscrive il PDF in 1.4 con Ghostscript (il parser gratuito di FPDI non legge xref compressi). */
    private function compat(string $src, string $dest): ?string
    {
        if (! $gs = $this->gs()) {
            return null;
        }
        $cmd = sprintf('%s -dSAFER -dBATCH -dNOPAUSE -dQUIET -sDEVICE=pdfwrite -dCompatibilityLevel=1.4 -sOutputFile=%s %s 2>&1',
            escapeshellarg($gs), escapeshellarg($dest), escapeshellarg($src));
        exec($cmd, $out, $code);
        $msg = implode(' ', $out);

        // Con la password utente Ghostscript esce con 0 e una pagina bianca: va riconosciuto dal messaggio.
        if ($code !== 0 || preg_match('/password|Couldn.t initialise file|No pages will be processed/i', $msg)
            || ! is_file($dest) || filesize($dest) === 0) {
            @unlink($dest);

            return null;
        }

        return $dest;
    }

    private function gs(): ?string
    {
        if (! $this->gsCercato) {
            $this->gsCercato = true;
            $this->gs = collect(['/usr/bin/gs', '/usr/local/bin/gs', '/opt/homebrew/bin/gs'])->first(fn ($b) => is_executable($b));
            if (! $this->gs) {
                exec('command -v gs 2>/dev/null', $o, $c);
                $this->gs = $c === 0 && ! empty($o[0]) ? trim($o[0]) : null;
            }
            if (! $this->gs) {
                Log::warning('PdfUnico: Ghostscript non trovato, i PDF recenti (xref compressi) restano fuori dal PDF unico');
            }
        }

        return $this->gs;
    }

    /** C'è un dizionario /Encrypt? Letto a blocchi, senza caricare il file. */
    private function cifrato(string $path): bool
    {
        $fh = @fopen($path, 'rb');
        if (! $fh) {
            return false;
        }
        $coda = '';
        while (! feof($fh)) {
            $blocco = $coda.fread($fh, 1 << 20);
            if (str_contains($blocco, '/Encrypt')) {
                fclose($fh);

                return true;
            }
            $coda = substr($blocco, -16);
        }
        fclose($fh);

        return false;
    }

    // ---------------------------------------------------------------- indice

    private const INDICE_Y_PRIMA = 52;

    private const INDICE_Y_ALTRE = 24;

    private const INDICE_Y_FINE = 280;

    /** Righe dell'indice divise per pagina (stessa logica usata per contare e per disegnare). */
    private function impagina(array $righe): array
    {
        $pagine = [[]];
        $y = self::INDICE_Y_PRIMA + 7; // + riga della scheda
        foreach ($righe as $r) {
            $h = $r['tipo'] ? 6 : 10;
            if ($y + $h > self::INDICE_Y_FINE) {
                $pagine[] = [];
                $y = self::INDICE_Y_ALTRE;
            }
            $pagine[array_key_last($pagine)][] = $r;
            $y += $h;
        }

        return $pagine;
    }

    private function scriviIndice(Fpdi $pdf, Pratica $pratica, array $righe, ?int $inizioScheda, int $linkScheda, array $link): void
    {
        $pagine = $this->impagina($righe);
        $esclusi = count(array_filter($righe, fn ($r) => ! $r['tipo']));

        foreach ($pagine as $p => $righePagina) {
            $pdf->AddPage('P', 'A4');
            $pdf->SetTextColor(20, 20, 20);
            if ($p === 0) {
                $pdf->SetFont('Helvetica', 'B', 16);
                $pdf->SetXY(15, 15);
                $pdf->Cell(180, 8, self::t('Sinistro '.$pratica->numero.' - PDF unico'));
                $pdf->SetFont('Helvetica', '', 10);
                $pdf->SetXY(15, 25);
                $cliente = $pratica->cliente?->nome;
                $pdf->Cell(180, 5, self::t(($cliente ? 'Cliente: '.$cliente.'   ' : '').'Generato il '.now()->format('d/m/Y H:i')));
                $pdf->SetXY(15, 31);
                $pdf->SetTextColor(90, 90, 90);
                $pdf->SetFont('Helvetica', '', 9);
                $nota = count($righe).' allegati'.($esclusi ? ', '.$esclusi.' non inclusi nel PDF (restano come file separati nel pacchetto)' : ', tutti inclusi');
                $pdf->Cell(180, 5, self::t($nota));
                $y = self::INDICE_Y_PRIMA - 10;
            } else {
                $pdf->SetFont('Helvetica', 'B', 11);
                $pdf->SetXY(15, 12);
                $pdf->Cell(180, 6, self::t('Indice (segue)'));
                $y = self::INDICE_Y_ALTRE - 8;
            }

            // Intestazione colonne
            $pdf->SetFont('Helvetica', 'B', 9);
            $pdf->SetTextColor(20, 20, 20);
            $pdf->SetFillColor(235, 235, 240);
            $pdf->SetXY(15, $y);
            $pdf->Cell(12, 7, 'N.', 0, 0, 'L', true);
            $pdf->Cell(110, 7, 'Allegato', 0, 0, 'L', true);
            $pdf->Cell(33, 7, 'Categoria', 0, 0, 'L', true);
            $pdf->Cell(25, 7, 'Pagina', 0, 0, 'R', true);
            $y += 9;

            if ($p === 0) {
                $pdf->SetFont('Helvetica', 'B', 9);
                $pdf->SetXY(15, $y);
                $pdf->Cell(12, 6, '');
                $pdf->Cell(143, 6, self::t('Scheda del sinistro'), 0, 0, 'L', false, $inizioScheda ? $linkScheda : '');
                $pdf->Cell(25, 6, $inizioScheda ? (string) $inizioScheda : '-', 0, 0, 'R');
                $y += 7;
            }

            foreach ($righePagina as $r) {
                $pdf->SetXY(15, $y);
                $pdf->SetFont('Helvetica', '', 9);
                $pdf->SetTextColor(20, 20, 20);
                $pdf->Cell(12, 6, $r['n'].'.');
                // Nome (cliccabile se incluso), poi la categoria in piccolo, poi la pagina.
                $testo = self::taglia($pdf, self::t($r['nome']), 106);
                $pdf->SetXY(27, $y);
                $pdf->Cell(108, 6, $testo, 0, 0, 'L', false, $r['tipo'] ? $link[$r['n']] : '');
                $pdf->SetFont('Helvetica', '', 7.5);
                $pdf->SetTextColor(120, 120, 120);
                $pdf->SetXY(137, $y);
                $pdf->Cell(33, 6, self::taglia($pdf, self::t($r['categoria']), 32));
                $pdf->SetFont('Helvetica', $r['tipo'] ? '' : 'I', 9);
                $pdf->SetTextColor(20, 20, 20);
                $pdf->SetXY(170, $y);
                $pdf->Cell(25, 6, $r['tipo'] ? (string) $r['pagina'] : '-', 0, 0, 'R');
                if (! $r['tipo']) {
                    $pdf->SetXY(27, $y + 4.5);
                    $pdf->SetFont('Helvetica', 'I', 7.5);
                    $pdf->SetTextColor(170, 40, 40);
                    $pdf->Cell(168, 4, self::taglia($pdf, self::t('non incluso nel PDF: '.$r['motivo'].' - file separato nel pacchetto'), 168));
                }
                $y += $r['tipo'] ? 6 : 10;
            }
        }
    }

    // ---------------------------------------------------------------- utilità

    /** FPDF con i font base scrive in Windows-1252: accenti sì, il resto traslitterato. */
    private static function t(string $s): string
    {
        $s = preg_replace('/[\x00-\x1F\x7F]+/u', ' ', $s) ?? $s;
        $r = @iconv('UTF-8', 'windows-1252//TRANSLIT//IGNORE', $s);

        return $r === false ? preg_replace('/[^\x20-\x7E]/', '?', $s) : $r;
    }

    /** Taglia il testo (già in cp1252) con "..." perché stia in $larghezza mm col font corrente. */
    private static function taglia(Fpdi $pdf, string $s, float $larghezza): string
    {
        if ($pdf->GetStringWidth($s) <= $larghezza) {
            return $s;
        }
        while ($s !== '' && $pdf->GetStringWidth($s.'...') > $larghezza) {
            $s = substr($s, 0, -1);
        }

        return $s.'...';
    }

    private static function alzaMemoria(string $minimo): void
    {
        $attuale = ini_get('memory_limit');
        if ($attuale === '-1') {
            return;
        }
        $byte = fn (string $v) => (int) $v * (['g' => 1 << 30, 'm' => 1 << 20, 'k' => 1 << 10][strtolower(substr(trim($v), -1))] ?? 1);
        if ($byte($attuale) < $byte($minimo)) {
            @ini_set('memory_limit', $minimo);
        }
    }
}
