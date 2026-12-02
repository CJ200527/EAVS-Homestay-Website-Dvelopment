<?php
// config/pdf.php — minimal, dependency-free PDF writer for the reports.
// A4 portrait/landscape, Helvetica (built-in), striped tables, JPEG logo.
// Helvetica cannot render "₱": callers use money_plain() ("PHP 3,000.00").
class SimplePdf {
    public $w = 595.28, $h = 841.89, $margin = 36, $cursor = 36;
    private $pages = [], $cur = 0, $images = [], $logo = null;

    function __construct($landscape = false, $logo = null) {
        if ($landscape) { $this->w = 841.89; $this->h = 595.28; }
        $this->logo = $logo;
        $this->addPage();
    }
    function addPage() { $this->pages[] = ''; $this->cur = count($this->pages) - 1; $this->cursor = $this->margin; }
    private function out($s) { $this->pages[$this->cur] .= $s . "\n"; }
    private function fy($top) { return $this->h - $top; }
    private function rgb($hex) {
        $hex = ltrim($hex, '#');
        if (strlen($hex) !== 6) $hex = '1a2a3a';
        return [hexdec(substr($hex, 0, 2)) / 255, hexdec(substr($hex, 2, 2)) / 255, hexdec(substr($hex, 4, 2)) / 255];
    }
    private function enc($s) {
        $s = str_replace(['₱', '–', '—', '’', '‘', '“', '”', '…', '·'], ['PHP ', '-', '-', "'", "'", '"', '"', '...', '-'], (string)$s);
        $c = @iconv('UTF-8', 'Windows-1252//TRANSLIT//IGNORE', $s);
        return $c === false ? preg_replace('/[^\x20-\x7E]/', '?', $s) : $c;
    }
    private function esc($s) { return str_replace(['\\', '(', ')'], ['\\\\', '\\(', '\\)'], $this->enc($s)); }

    private function cw($c, $bold) {
        if ($c === ' ') return 278;
        if ($c >= '0' && $c <= '9') return 556;
        if (strpos('.,:;!|\'`', $c) !== false) return 278;
        if (strpos('-', $c) !== false) return 333;
        if ($c >= 'A' && $c <= 'Z') return in_array($c, ['I', 'J', 'L'], true) ? 278 : (in_array($c, ['M', 'W'], true) ? 833 : 667);
        if ($c >= 'a' && $c <= 'z') return 500;
        return 556;
    }
    function width($s, $size, $bold = false) {
        $s = $this->enc($s); $w = 0;
        for ($i = 0, $n = strlen($s); $i < $n; $i++) $w += $this->cw($s[$i], $bold);
        return $w * $size / 1000;
    }
    private function clip($s, $maxW, $size, $bold = false) {
        if ($this->width($s, $size, $bold) <= $maxW) return $s;
        while ($s !== '' && $this->width($s . '...', $size, $bold) > $maxW) $s = substr($s, 0, -1);
        return $s . '...';
    }
    private function fill($hex) { list($r, $g, $b) = $this->rgb($hex); $this->out(sprintf("%.3F %.3F %.3F rg", $r, $g, $b)); }
    private function stroke($hex, $lw = 0.6) { list($r, $g, $b) = $this->rgb($hex); $this->out(sprintf("%.3F %.3F %.3F RG %.2F w", $r, $g, $b, $lw)); }

    function rect($x, $top, $w, $h, $fillHex, $strokeHex = null) {
        $this->fill($fillHex);
        if ($strokeHex) $this->stroke($strokeHex);
        $this->out(sprintf("%.2F %.2F %.2F %.2F re %s", $x, $this->fy($top + $h), $w, $h, $strokeHex ? 'B' : 'f'));
    }
    function line($x1, $t1, $x2, $t2, $hex = '#cfe0ea', $lw = 0.6) {
        $this->stroke($hex, $lw);
        $this->out(sprintf("%.2F %.2F m %.2F %.2F l S", $x1, $this->fy($t1), $x2, $this->fy($t2)));
    }
    function text($x, $top, $size, $str, $bold = false, $hex = '#1a2a3a', $align = 'left', $boxW = 0) {
        $str = (string)$str;
        if ($align === 'right') $x += $boxW - $this->width($str, $size, $bold);
        elseif ($align === 'center') $x += ($boxW - $this->width($str, $size, $bold)) / 2;
        $this->fill($hex);
        $this->out(sprintf("BT /%s %.2F Tf 1 0 0 1 %.2F %.2F Tm (%s) Tj ET", $bold ? 'F2' : 'F1', $size, $x, $this->fy($top), $this->esc($str)));
    }

    private function jpegInfo($data) {
        $len = strlen($data); $i = 2;
        while ($i + 9 < $len) {
            if (ord($data[$i]) !== 0xFF) { $i++; continue; }
            $m = ord($data[$i + 1]);
            if ($m === 0xD8) { $i += 2; continue; }
            if ($m === 0xD9) break;
            $seg = (ord($data[$i + 2]) << 8) | ord($data[$i + 3]);
            if ($m >= 0xC0 && $m <= 0xC3) return [(ord($data[$i + 7]) << 8) | ord($data[$i + 8]), (ord($data[$i + 5]) << 8) | ord($data[$i + 6])];
            $i += 2 + $seg;
        }
        return null;
    }
    function image($file, $x, $top, $w, $h) {
        $data = @file_get_contents($file);
        if (!$data) return false;
        $info = $this->jpegInfo($data);
        if (!$info) return false;
        $name = 'Im' . (count($this->images) + 1);
        $this->images[$name] = ['data' => $data, 'w' => $info[0], 'h' => $info[1]];
        $this->out(sprintf("q %.2F 0 0 %.2F %.2F %.2F cm /%s Do Q", $w, $h, $x, $this->fy($top + $h), $name));
        return true;
    }

    function header($title, $meta = []) {
        $tx = $this->margin;
        if ($this->logo && $this->image($this->logo, $this->margin, $this->margin - 2, 34, 34)) $tx += 44;
        $this->text($tx, $this->margin + 12, 17, $title, true, '#0A4A7A');
        $y = $this->margin + 26;
        foreach ($meta as $m) { $this->text($tx, $y, 8.2, $m, false, '#5b6b7a'); $y += 10.5; }
        $yy = max($y, $this->margin + 36) + 5;
        $this->line($this->margin, $yy, $this->w - $this->margin, $yy, '#cfe0ea', 0.8);
        $this->cursor = $yy + 12;
    }

    function summary($items) {
        $n = max(1, count($items));
        $gap = 6;
        $bw = ($this->w - 2 * $this->margin - ($n - 1) * $gap) / $n;
        $x = $this->margin; $y = $this->cursor; $bh = 34;
        foreach ($items as $it) {
            $this->rect($x, $y, $bw, $bh, '#f2f8fc', '#d9eaf3');
            $this->text($x + 7, $y + 12, 6.6, strtoupper((string)$it[0]), true, '#6b7a8d');
            $this->text($x + 7, $y + 26, 10.6, (string)$it[1], true, '#0A4A7A');
            $x += $bw + $gap;
        }
        $this->cursor = $y + $bh + 10;
    }

    function table($headers, $widths, $rows, $opts = []) {
        $x0 = $this->margin; $tw = array_sum($widths);
        $hh = 18; $rh = $opts['row_h'] ?? 15.5; $size = $opts['size'] ?? 8.1;
        $right = $opts['right'] ?? [];
        $head = function ($y) use ($headers, $widths, $x0, $tw, $hh, $size) {
            $this->rect($x0, $y, $tw, $hh, '#0A4A7A');
            $x = $x0;
            foreach ($headers as $ci => $h) {
                $this->text($x + 4, $y + 12, $size, $h, true, '#ffffff');
                $x += $widths[$ci];
            }
            return $y + $hh;
        };
        $y = $head($this->cursor);
        if (!$rows) {
            $this->rect($x0, $y, $tw, 22, '#f7fafc', '#e2edf4');
            $this->text($x0 + 6, $y + 14, 8.5, 'No records for this range.', false, '#6b7a8d');
            $this->cursor = $y + 32; return;
        }
        foreach ($rows as $ri => $row) {
            if ($y + $rh > $this->h - 42) {
                $this->addPage();
                if (!empty($opts['repeat_title'])) {
                    $this->text($this->margin, $this->margin + 11, 11, $opts['repeat_title'] . ' (continued)', true, '#0A4A7A');
                    $this->cursor = $this->margin + 18;
                }
                $y = $head($this->cursor);
            }
            if ($ri % 2 === 0) $this->rect($x0, $y, $tw, $rh, '#f5fafd');
            $x = $x0;
            foreach ($headers as $ci => $h) {
                $cw = $widths[$ci];
                $v = $this->clip((string)($row[$ci] ?? ''), $cw - 8, $size, false);
                $align = in_array($ci, $right, true) ? 'right' : 'left';
                $this->text($x + 4, $y + 11, $size, $v, false, '#1a2a3a', $align, $cw - 8);
                $x += $cw;
            }
            $this->line($x0, $y + $rh, $x0 + $tw, $y + $rh, '#e2edf4', 0.4);
            $y += $rh;
        }
        $this->cursor = $y + 8;
    }

    function output() {
        $n = count($this->pages);
        $saved = $this->cur;
        for ($i = 0; $i < $n; $i++) {
            $this->cur = $i;
            $this->line($this->margin, $this->h - 30, $this->w - $this->margin, $this->h - 30, '#e2edf4', 0.5);
            $this->text($this->margin, $this->h - 20, 7.2, "EAV's Homestay · Catohugan, Mahinog, Camiguin", false, '#8a9aa8');
            $pn = 'Page ' . ($i + 1) . ' of ' . $n;
            $this->text($this->w - $this->margin - $this->width($pn, 7.2), $this->h - 20, 7.2, $pn, false, '#8a9aa8');
        }
        $this->cur = $saved;

        $next = 5; $font1 = 3; $font2 = 4;
        $imgIds = [];
        foreach ($this->images as $name => $im) $imgIds[$name] = $next++;
        $contentIds = []; foreach ($this->pages as $i => $c) $contentIds[$i] = $next++;
        $pageIds = []; foreach ($this->pages as $i => $c) $pageIds[$i] = $next++;
        $kids = implode(' ', array_map(fn($id) => $id . ' 0 R', $pageIds));

        $objs = [];
        $objs[1] = '<< /Type /Catalog /Pages 2 0 R >>';
        $objs[2] = '<< /Type /Pages /Kids [ ' . $kids . ' ] /Count ' . $n . ' >>';
        $objs[3] = '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica /Encoding /WinAnsiEncoding >>';
        $objs[4] = '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica-Bold /Encoding /WinAnsiEncoding >>';
        $xo = [];
        foreach ($this->images as $name => $im) {
            $id = $imgIds[$name]; $data = $im['data'];
            $objs[$id] = '<< /Type /XObject /Subtype /Image /Width ' . $im['w'] . ' /Height ' . $im['h'] . ' /ColorSpace /DeviceRGB /BitsPerComponent 8 /Filter /DCTDecode /Length ' . strlen($data) . " >>\nstream\n" . $data . "\nendstream";
            $xo[] = '/' . $name . ' ' . $id . ' 0 R';
        }
        foreach ($this->pages as $i => $c) $objs[$contentIds[$i]] = '<< /Length ' . strlen($c) . " >>\nstream\n" . $c . "\nendstream";
        $xobj = $xo ? ' /XObject << ' . implode(' ', $xo) . ' >>' : '';
        foreach ($this->pages as $i => $c) {
            $objs[$pageIds[$i]] = '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 ' . $this->w . ' ' . $this->h . '] /Resources << /Font << /F1 ' . $font1 . ' 0 R /F2 ' . $font2 . ' 0 R >>' . $xobj . ' >> /Contents ' . $contentIds[$i] . ' 0 R >>';
        }

        $out = "%PDF-1.4\n%\xE2\xE3\xCF\xD3\n";
        $offsets = [];
        for ($i = 1; $i < $next; $i++) { $offsets[$i] = strlen($out); $out .= $i . " 0 obj\n" . $objs[$i] . "\nendobj\n"; }
        $xref = strlen($out);
        $out .= "xref\n0 " . $next . "\n0000000000 65535 f \n";
        for ($i = 1; $i < $next; $i++) $out .= sprintf("%010d 00000 n \n", $offsets[$i]);
        $out .= "trailer\n<< /Size " . $next . " /Root 1 0 R >>\nstartxref\n" . $xref . "\n%%EOF\n";
        return $out;
    }
}
