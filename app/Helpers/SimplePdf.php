<?php
declare(strict_types=1);

namespace App\Helpers;

/**
 * Gerador PDF 1.4 puro em PHP (zero dependências externas / não exige Composer no servidor).
 * Suporta múltiplas páginas A4, textos com quebra automática de linha, tabelas e rodapé paginado.
 */
final class SimplePdf
{
    private const PAGE_WIDTH = 595.28;  // A4 pt
    private const PAGE_HEIGHT = 841.89; // A4 pt
    private const MARGIN_LEFT = 42.0;
    private const MARGIN_RIGHT = 42.0;
    private const MARGIN_TOP = 48.0;
    private const MARGIN_BOTTOM = 48.0;

    /** @var array<int, array<int, string>> */
    private array $pages = [];
    private int $currentPage = -1;
    private float $y = 0.0;
    private string $docTitle = 'CredX Documento';

    public function __construct(string $title = 'CredX Documento')
    {
        $this->docTitle = $title;
        $this->addPage();
    }

    public function addPage(): void
    {
        $this->pages[] = [];
        $this->currentPage = count($this->pages) - 1;
        $this->y = self::PAGE_HEIGHT - self::MARGIN_TOP;
    }

    private function ensureSpace(float $neededHeight): void
    {
        if ($this->y - $neededHeight < self::MARGIN_BOTTOM) {
            $this->addPage();
        }
    }

    public function addHeaderBanner(string $brand, string $subtitle): void
    {
        $this->ensureSpace(46);
        $topY = $this->y;
        // Barra azul institucional (#1E3A8A)
        $this->pages[$this->currentPage][] = sprintf(
            "0.118 0.227 0.541 rg %.2F %.2F %.2F 34 re f",
            self::MARGIN_LEFT,
            $topY - 30,
            self::PAGE_WIDTH - self::MARGIN_LEFT - self::MARGIN_RIGHT
        );
        $this->pages[$this->currentPage][] = sprintf(
            "BT /F2 13 Tf 1 1 1 rg %.2F %.2F Td (%s) Tj ET",
            self::MARGIN_LEFT + 12,
            $topY - 14,
            $this->escape($brand)
        );
        $this->pages[$this->currentPage][] = sprintf(
            "BT /F1 9 Tf 0.85 0.90 1 rg %.2F %.2F Td (%s) Tj ET",
            self::MARGIN_LEFT + 12,
            $topY - 25,
            $this->escape($subtitle)
        );
        $this->pages[$this->currentPage][] = "0 0 0 rg";
        $this->y = $topY - 44;
    }

    public function addTitle(string $text, float $size = 13.0): void
    {
        $this->ensureSpace($size + 12);
        $this->pages[$this->currentPage][] = sprintf(
            "BT /F2 %.2F Tf 0.118 0.161 0.231 rg %.2F %.2F Td (%s) Tj ET",
            $size,
            self::MARGIN_LEFT,
            $this->y - $size,
            $this->escape($text)
        );
        $this->y -= ($size + 8);
    }

    public function addSectionHeading(string $text): void
    {
        $this->ensureSpace(22);
        $this->y -= 4;
        $this->pages[$this->currentPage][] = sprintf(
            "BT /F2 10.5 Tf 0.145 0.388 0.922 rg %.2F %.2F Td (%s) Tj ET",
            self::MARGIN_LEFT,
            $this->y - 10,
            $this->escape($text)
        );
        $this->y -= 15;
        $this->pages[$this->currentPage][] = sprintf(
            "0.886 0.910 0.941 RG 0.7 w %.2F %.2F m %.2F %.2F l S",
            self::MARGIN_LEFT,
            $this->y,
            self::PAGE_WIDTH - self::MARGIN_RIGHT,
            $this->y
        );
        $this->y -= 8;
    }

    public function addParagraph(string $text, float $size = 9.5, bool $bold = false, float $lineHeight = 13.5): void
    {
        $maxWidth = self::PAGE_WIDTH - self::MARGIN_LEFT - self::MARGIN_RIGHT;
        $approxCharsPerLine = max(35, (int) floor($maxWidth / ($size * 0.50)));
        $paragraphs = explode("\n", $text);

        $font = $bold ? '/F2' : '/F1';
        foreach ($paragraphs as $para) {
            $lines = $this->wrapText(trim($para), $approxCharsPerLine);
            if ($lines === []) {
                $this->y -= 6;
                continue;
            }
            foreach ($lines as $line) {
                $this->ensureSpace($lineHeight + 2);
                $this->pages[$this->currentPage][] = sprintf(
                    "BT %s %.2F Tf 0.118 0.161 0.231 rg %.2F %.2F Td (%s) Tj ET",
                    $font,
                    $size,
                    self::MARGIN_LEFT,
                    $this->y - $size,
                    $this->escape($line)
                );
                $this->y -= $lineHeight;
            }
            $this->y -= 3;
        }
    }

    /**
     * @param array<int, string> $headers
     * @param array<int, array<int, string>> $rows
     * @param array<int, float> $colWidths Soma recomendada ~ 511pt
     */
    public function addTable(array $headers, array $rows, array $colWidths, float $fontSize = 8.2): void
    {
        $rowHeight = 16.0;
        $totalWidth = array_sum($colWidths);

        $drawHeader = function () use ($headers, $colWidths, $totalWidth, $rowHeight, $fontSize): void {
            $this->ensureSpace($rowHeight * 2);
            $topY = $this->y;
            $this->pages[$this->currentPage][] = sprintf(
                "0.945 0.961 0.976 rg %.2F %.2F %.2F %.2F re f",
                self::MARGIN_LEFT,
                $topY - $rowHeight,
                $totalWidth,
                $rowHeight
            );
            $x = self::MARGIN_LEFT + 4;
            foreach ($headers as $idx => $h) {
                $w = $colWidths[$idx] ?? 70.0;
                $maxChars = max(4, (int) floor(($w - 6) / ($fontSize * 0.52)));
                $label = mb_substr($h, 0, $maxChars, 'UTF-8');
                $this->pages[$this->currentPage][] = sprintf(
                    "BT /F2 %.2F Tf 0.118 0.161 0.231 rg %.2F %.2F Td (%s) Tj ET",
                    $fontSize,
                    $x,
                    $topY - 11.5,
                    $this->escape($label)
                );
                $x += $w;
            }
            $this->y = $topY - $rowHeight;
        };

        $drawHeader();

        foreach ($rows as $rowIndex => $row) {
            if ($this->y - $rowHeight < self::MARGIN_BOTTOM) {
                $this->addPage();
                $drawHeader();
            }
            $topY = $this->y;
            if ($rowIndex % 2 === 1) {
                $this->pages[$this->currentPage][] = sprintf(
                    "0.984 0.988 0.996 rg %.2F %.2F %.2F %.2F re f",
                    self::MARGIN_LEFT,
                    $topY - $rowHeight,
                    $totalWidth,
                    $rowHeight
                );
            }
            $x = self::MARGIN_LEFT + 4;
            foreach ($colWidths as $idx => $w) {
                $val = (string) ($row[$idx] ?? '');
                $maxChars = max(4, (int) floor(($w - 6) / ($fontSize * 0.50)));
                if (mb_strlen($val, 'UTF-8') > $maxChars) {
                    $val = mb_substr($val, 0, max(1, $maxChars - 1), 'UTF-8') . '…';
                }
                $this->pages[$this->currentPage][] = sprintf(
                    "BT /F1 %.2F Tf 0.200 0.255 0.333 rg %.2F %.2F Td (%s) Tj ET",
                    $fontSize,
                    $x,
                    $topY - 11.5,
                    $this->escape($val)
                );
                $x += $w;
            }
            $this->pages[$this->currentPage][] = sprintf(
                "0.910 0.925 0.945 RG 0.4 w %.2F %.2F m %.2F %.2F l S",
                self::MARGIN_LEFT,
                $topY - $rowHeight,
                self::MARGIN_LEFT + $totalWidth,
                $topY - $rowHeight
            );
            $this->y = $topY - $rowHeight;
        }
        $this->y -= 8;
    }

    public function addSpacer(float $points = 10.0): void
    {
        $this->y -= $points;
    }

    public function output(): string
    {
        $totalPages = count($this->pages);
        $objects = [];

        // 1: Catalog, 2: Pages
        $pageObjectIds = [];
        $contentObjectIds = [];
        $nextId = 5; // 3 = Font Regular, 4 = Font Bold

        for ($i = 0; $i < $totalPages; $i++) {
            $pageObjectIds[$i] = $nextId++;
            $contentObjectIds[$i] = $nextId++;
        }

        $kidsStr = implode(' ', array_map(fn(int $id): string => $id . ' 0 R', $pageObjectIds));

        $objects[1] = "<< /Type /Catalog /Pages 2 0 R >>";
        $objects[2] = "<< /Type /Pages /Kids [ $kidsStr ] /Count $totalPages >>";
        $objects[3] = "<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica /Encoding /WinAnsiEncoding >>";
        $objects[4] = "<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica-Bold /Encoding /WinAnsiEncoding >>";

        for ($i = 0; $i < $totalPages; $i++) {
            $footer = sprintf(
                "BT /F1 8 Tf 0.392 0.455 0.545 rg %.2F 24 Td (%s - Pagina %d de %d) Tj ET",
                self::MARGIN_LEFT,
                $this->escape($this->docTitle . ' | Gerado em ' . date('d/m/Y H:i')),
                $i + 1,
                $totalPages
            );
            $stream = implode("\n", $this->pages[$i]) . "\n" . $footer;
            $len = strlen($stream);

            $objects[$pageObjectIds[$i]] = sprintf(
                "<< /Type /Page /Parent 2 0 R /MediaBox [0 0 %.2F %.2F] /Resources << /Font << /F1 3 0 R /F2 4 0 R >> >> /Contents %d 0 R >>",
                self::PAGE_WIDTH,
                self::PAGE_HEIGHT,
                $contentObjectIds[$i]
            );
            $objects[$contentObjectIds[$i]] = "<< /Length $len >>\nstream\n$stream\nendstream";
        }

        ksort($objects);
        $pdf = "%PDF-1.4\n%\xE2\xE3\xCF\xD3\n";
        $offsets = [0];

        foreach ($objects as $id => $body) {
            $offsets[$id] = strlen($pdf);
            $pdf .= $id . " 0 obj\n" . $body . "\nendobj\n";
        }

        $xrefPos = strlen($pdf);
        $count = count($objects) + 1;
        $pdf .= "xref\n0 $count\n0000000000 65535 f \n";
        for ($id = 1; $id < $count; $id++) {
            $pdf .= sprintf("%010d 00000 n \n", $offsets[$id]);
        }
        $pdf .= "trailer\n<< /Size $count /Root 1 0 R >>\nstartxref\n$xrefPos\n%%EOF";

        return $pdf;
    }

    /**
     * @return array<int, string>
     */
    private function wrapText(string $text, int $maxChars): array
    {
        if ($text === '') {
            return [];
        }
        $words = preg_split('/\s+/', $text) ?: [];
        $lines = [];
        $current = '';

        foreach ($words as $word) {
            $candidate = $current === '' ? $word : $current . ' ' . $word;
            if (mb_strlen($candidate, 'UTF-8') <= $maxChars) {
                $current = $candidate;
            } else {
                if ($current !== '') {
                    $lines[] = $current;
                }
                while (mb_strlen($word, 'UTF-8') > $maxChars) {
                    $lines[] = mb_substr($word, 0, $maxChars, 'UTF-8');
                    $word = mb_substr($word, $maxChars, null, 'UTF-8');
                }
                $current = $word;
            }
        }
        if ($current !== '') {
            $lines[] = $current;
        }
        return $lines;
    }

    private function escape(string $utf8): string
    {
        $converted = @iconv('UTF-8', 'Windows-1252//TRANSLIT//IGNORE', $utf8);
        if ($converted === false) {
            $converted = preg_replace('/[^\x20-\x7E]/', '?', $utf8) ?? $utf8;
        }
        return str_replace(['\\', '(', ')', "\r", "\n"], ['\\\\', '\\(', '\\)', ' ', ' '], $converted);
    }
}
