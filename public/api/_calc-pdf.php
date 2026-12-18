<?php
// Small PDF maker for the calculator "Email me this result" button. No libraries needed.
// Letter size page, Helvetica, company logo at the top, disclaimer at the bottom.

final class CalcPdf {
  private const W = 612; private const H = 792; private const M = 50;
  private const HW = [278,278,355,556,556,889,667,191,333,333,389,584,278,333,278,278,556,556,556,556,556,556,556,556,556,556,278,278,584,584,584,556,1015,667,667,722,722,667,611,778,722,278,500,667,556,833,722,778,667,778,722,667,611,722,667,944,667,667,611,278,278,278,469,556,333,556,556,500,556,556,278,556,556,222,222,500,222,833,556,556,556,556,333,500,278,556,500,722,500,500,500,334,260,334,584];
  private array $pages = [];
  private string $cur = '';
  private float $y = 0;
  private ?string $logo = null; private int $logoW = 0; private int $logoH = 0;

  public function __construct(?string $logoJpegPath) {
    if ($logoJpegPath && is_file($logoJpegPath)) {
      $info = @getimagesize($logoJpegPath);
      if ($info && ($info[2] ?? 0) === IMAGETYPE_JPEG) { $this->logo = (string) file_get_contents($logoJpegPath); $this->logoW = $info[0]; $this->logoH = $info[1]; }
    }
  }

  public static function enc(string $s): string {
    $s = str_replace(['−', '–', '—', '≤', '≥', '…', '’', '‘', '“', '”', ' '], ['-', '-', '-', '<=', '>=', '...', "'", "'", '"', '"', ' '], $s);
    $out = @iconv('UTF-8', 'Windows-1252//TRANSLIT//IGNORE', $s);
    return $out === false ? preg_replace('/[^\x20-\x7E]/', '?', $s) : $out;
  }
  private static function esc(string $s): string { return str_replace(['\\', '(', ')', "\r", "\n"], ['\\\\', '\\(', '\\)', '', ' '], $s); }
  public static function width(string $encoded, float $size, bool $bold = false): float {
    $w = 0;
    for ($i = 0, $n = strlen($encoded); $i < $n; $i++) { $c = ord($encoded[$i]); $w += ($c >= 32 && $c <= 126) ? self::HW[$c - 32] : 556; }
    return $w * $size / 1000 * ($bold ? 1.07 : 1);
  }
  private function wrap(string $encoded, float $size, float $maxW, bool $bold = false): array {
    $words = preg_split('/ +/', trim($encoded)); $lines = []; $line = '';
    foreach ($words as $word) {
      $try = $line === '' ? $word : $line . ' ' . $word;
      if (self::width($try, $size, $bold) <= $maxW || $line === '') { $line = $try; }
      else { $lines[] = $line; $line = $word; }
    }
    if ($line !== '') $lines[] = $line;
    return $lines ?: [''];
  }
  private function text(float $x, float $y, string $encoded, float $size, bool $bold = false, string $rgb = '0.09 0.10 0.11'): void {
    $this->cur .= sprintf("BT %s rg /%s %.1F Tf %.2F %.2F Td (%s) Tj ET\n", $rgb, $bold ? 'F2' : 'F1', $size, $x, $y, self::esc($encoded));
  }
  private function rect(float $x, float $y, float $w, float $h, string $rgb): void { $this->cur .= sprintf("%s rg %.2F %.2F %.2F %.2F re f\n", $rgb, $x, $y, $w, $h); }
  private function line(float $x1, float $y1, float $x2, float $y2, string $rgb = '0.85 0.88 0.92'): void { $this->cur .= sprintf("%s RG 0.6 w %.2F %.2F m %.2F %.2F l S\n", $rgb, $x1, $y1, $x2, $y2); }

  private function newPage(): void {
    if ($this->cur !== '') $this->pages[] = $this->cur;
    $this->cur = '';
    $this->y = self::H - self::M;
  }
  private function need(float $h): void { if ($this->y - $h < self::M + 58) { $this->newPage(); $this->y -= 10; } }

  /** $r = ['title'=>, 'subtitle'=>, 'date'=>, 'inputs'=>[[l,v]], 'results'=>[[l,v]], 'notes'=>[..], 'disclaimer'=>, 'contact'=>] */
  public function build(array $r): string {
    $this->newPage();
    $L = self::M; $R = self::W - self::M; $CW = $R - $L;
    // Header: logo, company name, contact line, coloured bar
    $logoH = 0;
    if ($this->logo) { $lw = 130; $logoH = $lw * $this->logoH / max(1, $this->logoW); $this->cur .= sprintf("q %.2F 0 0 %.2F %.2F %.2F cm /Im1 Do Q\n", $lw, $logoH, $L, $this->y - $logoH); }
    $tx = $this->logo ? $L + 146 : $L;
    $this->text($tx, $this->y - 22, self::enc('Fateh Plumbing & Electric'), 18, true, '0.004 0.18 0.40');
    $this->text($tx, $this->y - 40, self::enc($r['contact'] ?? ''), 9.5, false, '0.38 0.43 0.47');
    $this->y -= max($logoH, 50) + 12;
    $this->rect($L, $this->y, $CW / 2, 3, '0.0 0.45 0.81');
    $this->rect($L + $CW / 2, $this->y, $CW / 2, 3, '0.94 0.02 0.07');
    $this->y -= 30;
    foreach ($this->wrap(self::enc($r['title']), 17, $CW, true) as $ln) { $this->text($L, $this->y, $ln, 17, true); $this->y -= 21; }
    $this->text($L, $this->y, self::enc($r['subtitle'] ?? ''), 10, false, '0.38 0.43 0.47'); $this->y -= 26;

    $section = function (string $heading, array $rows) use ($L, $R, $CW) {
      if (!$rows) return;
      $this->need(62);
      $this->text($L, $this->y, self::enc($heading), 12, true, '0.004 0.18 0.40'); $this->y -= 8;
      $this->line($L, $this->y, $R, $this->y, '0.0 0.45 0.81'); $this->y -= 15;
      foreach ($rows as [$label, $value]) {
        $lab = $this->wrap(self::enc((string) $label), 10, $CW * 0.58);
        $val = $this->wrap(self::enc((string) $value), 10, $CW * 0.38, true);
        $h = max(count($lab), count($val)) * 13 + 6;
        $this->need($h);
        $yy = $this->y;
        foreach ($lab as $i => $ln) $this->text($L, $yy - $i * 13, $ln, 10, false, '0.30 0.34 0.38');
        foreach ($val as $i => $ln) $this->text($R - self::width($ln, 10, true), $yy - $i * 13, $ln, 10, true);
        $this->y -= $h - 6;
        $this->line($L, $this->y - 2, $R, $this->y - 2);
        $this->y -= 13;
      }
      $this->y -= 10;
    };
    $section('Result', $r['results'] ?? []);
    $section('What you entered', $r['inputs'] ?? []);
    if (!empty($r['notes'])) {
      $this->need(36 + count($this->wrap(self::enc((string) $r['notes'][0]), 9.5, $CW - 14)) * 12.5);
      $this->text($L, $this->y, self::enc('Notes'), 12, true, '0.004 0.18 0.40'); $this->y -= 8;
      $this->line($L, $this->y, $R, $this->y, '0.0 0.45 0.81'); $this->y -= 15;
      foreach ($r['notes'] as $n) {
        $lines = $this->wrap(self::enc((string) $n), 9.5, $CW - 14);
        $this->need(count($lines) * 12.5 + 4);
        $this->text($L, $this->y, self::enc('•'), 9.5, true, '0.0 0.45 0.81');
        foreach ($lines as $ln) { $this->text($L + 12, $this->y, $ln, 9.5, false, '0.30 0.34 0.38'); $this->y -= 12.5; }
        $this->y -= 4;
      }
    }
    $this->pages[] = $this->cur; $this->cur = '';

    // Footer with the disclaimer on every page
    $total = count($this->pages);
    $disc = $this->wrap(self::enc($r['disclaimer'] ?? ''), 7.8, $CW);
    foreach ($this->pages as $i => &$p) {
      $fy = self::M + 10 + count($disc) * 10;
      $f = sprintf("0.85 0.88 0.92 RG 0.6 w %.2F %.2F m %.2F %.2F l S\n", $L, $fy + 8, $R, $fy + 8);
      foreach ($disc as $k => $ln) $f .= sprintf("BT 0.38 0.43 0.47 rg /F1 7.8 Tf %.2F %.2F Td (%s) Tj ET\n", $L, $fy - $k * 10, self::esc($ln));
      $pg = self::enc('Page ' . ($i + 1) . ' of ' . $total . '  ·  fatehplumelec.com');
      $f .= sprintf("BT 0.38 0.43 0.47 rg /F1 7.8 Tf %.2F %.2F Td (%s) Tj ET\n", $R - self::width($pg, 7.8), self::M - 8, self::esc($pg));
      $p .= $f;
    }
    unset($p);
    return $this->assemble();
  }

  private function assemble(): string {
    $objs = [];
    $objs[1] = '<< /Type /Catalog /Pages 2 0 R >>';
    $objs[3] = '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica /Encoding /WinAnsiEncoding >>';
    $objs[4] = '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica-Bold /Encoding /WinAnsiEncoding >>';
    $next = 5; $xobj = '';
    if ($this->logo) {
      $objs[5] = ['<< /Type /XObject /Subtype /Image /Width ' . $this->logoW . ' /Height ' . $this->logoH . ' /ColorSpace /DeviceRGB /BitsPerComponent 8 /Filter /DCTDecode /Length ' . strlen($this->logo) . ' >>', $this->logo];
      $xobj = ' /XObject << /Im1 5 0 R >>'; $next = 6;
    }
    $kids = [];
    foreach ($this->pages as $content) {
      $data = gzcompress($content);
      $c = $next++; $p = $next++;
      $objs[$c] = ['<< /Length ' . strlen($data) . ' /Filter /FlateDecode >>', $data];
      $objs[$p] = '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 ' . self::W . ' ' . self::H . '] /Resources << /Font << /F1 3 0 R /F2 4 0 R >>' . $xobj . ' >> /Contents ' . $c . ' 0 R >>';
      $kids[] = $p . ' 0 R';
    }
    $objs[2] = '<< /Type /Pages /Kids [' . implode(' ', $kids) . '] /Count ' . count($kids) . ' >>';
    $info = $next;
    $objs[$info] = '<< /Producer (fatehplumelec.com) /Title (' . self::esc(self::enc('Calculator result - Fateh Plumbing & Electric')) . ') >>';
    ksort($objs);
    $pdf = "%PDF-1.4\n%\xE2\xE3\xCF\xD3\n"; $offsets = [];
    foreach ($objs as $n => $o) {
      $offsets[$n] = strlen($pdf);
      if (is_array($o)) $pdf .= "$n 0 obj\n{$o[0]}\nstream\n{$o[1]}\nendstream\nendobj\n";
      else $pdf .= "$n 0 obj\n$o\nendobj\n";
    }
    $max = max(array_keys($objs));
    $xref = strlen($pdf);
    $pdf .= "xref\n0 " . ($max + 1) . "\n0000000000 65535 f \n";
    for ($i = 1; $i <= $max; $i++) $pdf .= isset($offsets[$i]) ? sprintf("%010d 00000 n \n", $offsets[$i]) : "0000000000 65535 f \n";
    $pdf .= "trailer\n<< /Size " . ($max + 1) . " /Root 1 0 R /Info $info 0 R >>\nstartxref\n$xref\n%%EOF";
    return $pdf;
  }
}
