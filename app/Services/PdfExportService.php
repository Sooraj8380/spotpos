<?php

namespace App\Services;

use Illuminate\Http\Response;

class PdfExportService
{
    private const PAGE_WIDTH = 841.89;   // A4 Landscape width in pt
    private const PAGE_HEIGHT = 595.28;  // A4 Landscape height in pt
    private const MARGIN_X = 20.0;
    private const MARGIN_TOP = 22.0;
    private const MARGIN_BOTTOM = 28.0;

    /**
     * Approximate glyph widths (per 1000 units) for Helvetica / Helvetica-Bold.
     * Used to wrap text cleanly inside fixed column widths without overflow.
     */
    private const CHAR_WIDTHS = [
        ' ' => 278, '!' => 278, '"' => 355, '#' => 556, '$' => 556, '%' => 889, '&' => 667, '\'' => 191,
        '(' => 333, ')' => 333, '*' => 389, '+' => 584, ',' => 278, '-' => 333, '.' => 278, '/' => 278,
        '0' => 556, '1' => 556, '2' => 556, '3' => 556, '4' => 556, '5' => 556, '6' => 556, '7' => 556,
        '8' => 556, '9' => 556, ':' => 278, ';' => 278, '<' => 584, '=' => 584, '>' => 584, '?' => 556,
        '@' => 1015, 'A' => 667, 'B' => 667, 'C' => 722, 'D' => 722, 'E' => 667, 'F' => 611, 'G' => 778,
        'H' => 722, 'I' => 278, 'J' => 500, 'K' => 667, 'L' => 556, 'M' => 833, 'N' => 722, 'O' => 778,
        'P' => 667, 'Q' => 778, 'R' => 722, 'S' => 667, 'T' => 611, 'U' => 722, 'V' => 667, 'W' => 944,
        'X' => 667, 'Y' => 667, 'Z' => 611, '[' => 278, '\\' => 278, ']' => 278, '^' => 469, '_' => 556,
        '`' => 333, 'a' => 556, 'b' => 556, 'c' => 500, 'd' => 556, 'e' => 556, 'f' => 278, 'g' => 556,
        'h' => 556, 'i' => 222, 'j' => 222, 'k' => 500, 'l' => 222, 'm' => 833, 'n' => 556, 'o' => 556,
        'p' => 556, 'q' => 556, 'r' => 333, 's' => 500, 't' => 278, 'u' => 556, 'v' => 500, 'w' => 722,
        'x' => 500, 'y' => 500, 'z' => 500, '{' => 334, '|' => 260, '}' => 334, '~' => 584,
    ];

    /**
     * Generate and return a downloadable landscape A4 PDF report with exact column widths.
     *
     * @param  array{
     *     title: string,
     *     event_heading: string,
     *     date_range: string,
     *     filter_summary?: string,
     *     generated_at: string,
     *     summary_items?: array<int, array{label: string, value: string}>,
     *     columns: array<int, array{label: string, width: float, align?: string}>,
     *     rows: array<int, array<int, string>>,
     *     totals_row?: array<int, string>|null,
     *     empty_message?: string
     * }  $report
     */
    public function downloadTableReport(string $filename, array $report): Response
    {
        $pdfBinary = $this->renderTableReport($report);

        return response($pdfBinary, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="' . $filename . '"',
            'Content-Length' => (string) strlen($pdfBinary),
            'Cache-Control' => 'private, max-age=0, must-revalidate',
        ]);
    }

    public function renderTableReport(array $report): string
    {
        $columns = $this->normalizeColumnWidths($report['columns'] ?? []);
        $rows = $report['rows'] ?? [];
        $totalsRow = $report['totals_row'] ?? null;
        $tableWidth = array_sum(array_column($columns, 'width'));

        $pages = [];
        $currentStream = '';
        $y = self::PAGE_HEIGHT - self::MARGIN_TOP;

        // Draw report title / event heading / date range / summary cards on page 1
        $y = $this->drawReportHeader($currentStream, $report, $tableWidth, $y);

        // Draw table header on page 1
        $y = $this->drawTableHeader($currentStream, $columns, $y);

        if ($rows === []) {
            $emptyMsg = $report['empty_message'] ?? 'No records found for the selected filters.';
            $rowH = 24.0;
            $rowBottom = $y - $rowH;
            $currentStream .= $this->rect(self::MARGIN_X, $rowBottom, $tableWidth, $rowH, [0.98, 0.99, 1.0], [0.80, 0.84, 0.88]);
            $currentStream .= $this->drawText(
                $emptyMsg,
                self::MARGIN_X + 10.0,
                $rowBottom + 8.5,
                8.5,
                false,
                [0.39, 0.45, 0.55]
            );
            $y = $rowBottom;
        } else {
            foreach ($rows as $rowIndex => $row) {
                $prepared = $this->prepareRowCells($row, $columns, 7.2, false);
                $rowH = $prepared['height'];

                if (($y - $rowH) < self::MARGIN_BOTTOM) {
                    $pages[] = $currentStream;
                    $currentStream = '';
                    $y = self::PAGE_HEIGHT - self::MARGIN_TOP;
                    $y = $this->drawContinuationBanner($currentStream, $report, $tableWidth, $y);
                    $y = $this->drawTableHeader($currentStream, $columns, $y);
                }

                $fill = ($rowIndex % 2 === 1) ? [0.973, 0.980, 0.988] : [1.0, 1.0, 1.0];
                $y = $this->drawTableRow($currentStream, $columns, $prepared, $y, $fill, false);
            }
        }

        if (is_array($totalsRow) && $totalsRow !== []) {
            $preparedTotals = $this->prepareRowCells($totalsRow, $columns, 7.6, true);
            $totalsH = $preparedTotals['height'];

            if (($y - $totalsH) < self::MARGIN_BOTTOM) {
                $pages[] = $currentStream;
                $currentStream = '';
                $y = self::PAGE_HEIGHT - self::MARGIN_TOP;
                $y = $this->drawContinuationBanner($currentStream, $report, $tableWidth, $y);
                $y = $this->drawTableHeader($currentStream, $columns, $y);
            }

            $this->drawTableRow($currentStream, $columns, $preparedTotals, $y, [0.945, 0.961, 0.976], true);
        }

        $pages[] = $currentStream;

        // Add footers to every page
        $totalPages = count($pages);
        $generatedAt = (string) ($report['generated_at'] ?? '');
        foreach ($pages as $idx => &$stream) {
            $pageNum = $idx + 1;
            $stream .= $this->line(self::MARGIN_X, 20.0, self::MARGIN_X + $tableWidth, 20.0, [0.85, 0.88, 0.92], 0.5);
            if ($generatedAt !== '') {
                $stream .= $this->drawText('Generated: ' . $generatedAt, self::MARGIN_X, 10.5, 7.0, false, [0.45, 0.51, 0.60]);
            }
            $pageLabel = "Page {$pageNum} of {$totalPages}";
            $labelW = $this->measureTextWidth($pageLabel, 7.0, false);
            $stream .= $this->drawText(
                $pageLabel,
                self::MARGIN_X + $tableWidth - $labelW,
                10.5,
                7.0,
                false,
                [0.45, 0.51, 0.60]
            );
        }
        unset($stream);

        return $this->compilePdf($pages);
    }

    private function normalizeColumnWidths(array $columns): array
    {
        $usableWidth = self::PAGE_WIDTH - (2 * self::MARGIN_X);
        $totalConfigured = array_sum(array_map(fn ($c) => (float) ($c['width'] ?? 50), $columns));
        $scale = $totalConfigured > 0 ? ($usableWidth / $totalConfigured) : 1.0;

        $normalized = [];
        $running = 0.0;
        $lastIdx = count($columns) - 1;

        foreach (array_values($columns) as $i => $col) {
            if ($i === $lastIdx) {
                $w = round($usableWidth - $running, 2);
            } else {
                $w = round(((float) ($col['width'] ?? 50)) * $scale, 2);
                $running += $w;
            }

            $normalized[] = [
                'label' => (string) ($col['label'] ?? ''),
                'width' => max(16.0, $w),
                'align' => strtoupper((string) ($col['align'] ?? 'L')),
            ];
        }

        return $normalized;
    }

    private function drawReportHeader(string &$stream, array $report, float $tableWidth, float $y): float
    {
        $title = (string) ($report['title'] ?? 'Orders Report');
        $eventHeading = (string) ($report['event_heading'] ?? 'Event: All Events');
        $dateRange = (string) ($report['date_range'] ?? 'Date Range: All Dates');
        $filterSummary = trim((string) ($report['filter_summary'] ?? ''));

        $headerH = $filterSummary !== '' ? 56.0 : 44.0;
        $headerBottom = $y - $headerH;

        // Header banner box
        $stream .= $this->rect(self::MARGIN_X, $headerBottom, $tableWidth, $headerH, [0.933, 0.949, 1.0], [0.78, 0.82, 0.95]);
        // Left accent stripe
        $stream .= $this->rect(self::MARGIN_X, $headerBottom, 4.0, $headerH, [0.310, 0.275, 0.898], null);

        $stream .= $this->drawText($title, self::MARGIN_X + 12.0, $y - 16.0, 12.5, true, [0.06, 0.09, 0.16]);
        $stream .= $this->drawText($eventHeading . '   |   ' . $dateRange, self::MARGIN_X + 12.0, $y - 31.5, 8.8, true, [0.20, 0.25, 0.35]);

        if ($filterSummary !== '') {
            $stream .= $this->drawText($filterSummary, self::MARGIN_X + 12.0, $y - 45.0, 7.6, false, [0.35, 0.41, 0.52]);
        }

        $y = $headerBottom - 8.0;

        $summaryItems = $report['summary_items'] ?? [];
        if ($summaryItems !== []) {
            $boxH = 26.0;
            $boxBottom = $y - $boxH;
            $count = count($summaryItems);
            $gap = 6.0;
            $itemW = ($tableWidth - ($gap * ($count - 1))) / $count;

            foreach (array_values($summaryItems) as $idx => $item) {
                $bx = self::MARGIN_X + ($idx * ($itemW + $gap));
                $stream .= $this->rect($bx, $boxBottom, $itemW, $boxH, [0.973, 0.980, 0.988], [0.85, 0.88, 0.92]);
                $stream .= $this->drawText((string) ($item['label'] ?? ''), $bx + 7.0, $y - 9.5, 6.6, true, [0.39, 0.45, 0.55]);
                $stream .= $this->drawText((string) ($item['value'] ?? ''), $bx + 7.0, $y - 20.5, 8.8, true, [0.06, 0.09, 0.16]);
            }

            $y = $boxBottom - 8.0;
        }

        return $y;
    }

    private function drawContinuationBanner(string &$stream, array $report, float $tableWidth, float $y): float
    {
        $title = (string) ($report['title'] ?? 'Orders Report');
        $eventHeading = (string) ($report['event_heading'] ?? '');
        $dateRange = (string) ($report['date_range'] ?? '');
        $text = trim($title . ' — ' . $eventHeading . ' (' . $dateRange . ')');

        $stream .= $this->drawText($text, self::MARGIN_X, $y - 9.0, 8.0, true, [0.25, 0.31, 0.42]);

        return $y - 16.0;
    }

    private function drawTableHeader(string &$stream, array $columns, float $y): float
    {
        $headerH = 22.0;
        $rowBottom = $y - $headerH;
        $x = self::MARGIN_X;

        foreach ($columns as $col) {
            $w = $col['width'];
            $stream .= $this->rect($x, $rowBottom, $w, $headerH, [0.118, 0.161, 0.231], [0.20, 0.25, 0.33]);
            $label = $col['label'];
            $fontSize = 7.3;
            $textW = $this->measureTextWidth($label, $fontSize, true);
            $pad = 4.0;
            $tx = match ($col['align']) {
                'R' => max($x + $pad, $x + $w - $pad - $textW),
                'C' => max($x + $pad, $x + (($w - $textW) / 2.0)),
                default => $x + $pad,
            };
            $stream .= $this->drawText($label, $tx, $rowBottom + 8.0, $fontSize, true, [1.0, 1.0, 1.0]);
            $x += $w;
        }

        return $rowBottom;
    }

    private function prepareRowCells(array $row, array $columns, float $fontSize, bool $isBold): array
    {
        $padX = 4.0;
        $padY = 4.5;
        $lineH = $fontSize + 2.4;
        $wrappedCells = [];
        $maxLines = 1;

        foreach ($columns as $i => $col) {
            $raw = (string) ($row[$i] ?? '');
            $usableW = max(8.0, $col['width'] - (2 * $padX));
            $lines = $this->wrapText($raw, $usableW, $fontSize, $isBold);
            $wrappedCells[$i] = $lines;
            if (count($lines) > $maxLines) {
                $maxLines = count($lines);
            }
        }

        $height = max(18.0, ($maxLines * $lineH) + (2 * $padY));

        return [
            'cells' => $wrappedCells,
            'height' => $height,
            'fontSize' => $fontSize,
            'lineH' => $lineH,
            'padX' => $padX,
            'padY' => $padY,
        ];
    }

    private function drawTableRow(
        string &$stream,
        array $columns,
        array $prepared,
        float $y,
        array $fillRgb,
        bool $isBold
    ): float {
        $rowH = $prepared['height'];
        $rowBottom = $y - $rowH;
        $fontSize = $prepared['fontSize'];
        $lineH = $prepared['lineH'];
        $padX = $prepared['padX'];
        $padY = $prepared['padY'];
        $borderRgb = $isBold ? [0.58, 0.64, 0.72] : [0.84, 0.87, 0.91];
        $textRgb = [0.06, 0.09, 0.16];

        $x = self::MARGIN_X;
        foreach ($columns as $i => $col) {
            $w = $col['width'];
            $stream .= $this->rect($x, $rowBottom, $w, $rowH, $fillRgb, $borderRgb);

            $lines = $prepared['cells'][$i] ?? [''];
            foreach ($lines as $lineIdx => $lineText) {
                $baselineY = $y - $padY - $fontSize - ($lineIdx * $lineH) + 1.2;
                $textW = $this->measureTextWidth($lineText, $fontSize, $isBold);
                $tx = match ($col['align']) {
                    'R' => max($x + $padX, $x + $w - $padX - $textW),
                    'C' => max($x + $padX, $x + (($w - $textW) / 2.0)),
                    default => $x + $padX,
                };
                $stream .= $this->drawText($lineText, $tx, $baselineY, $fontSize, $isBold, $textRgb);
            }

            $x += $w;
        }

        return $rowBottom;
    }

    private function wrapText(string $text, float $maxWidth, float $fontSize, bool $isBold): array
    {
        $clean = $this->normalizeToWinAnsi($text);
        if ($clean === '') {
            return [''];
        }

        $paragraphs = explode("\n", $clean);
        $allLines = [];

        foreach ($paragraphs as $paragraph) {
            $paragraph = trim($paragraph);
            if ($paragraph === '') {
                $allLines[] = '';
                continue;
            }

            $words = preg_split('/\s+/', $paragraph) ?: [$paragraph];
            $currentLine = '';

            foreach ($words as $word) {
                $candidate = $currentLine === '' ? $word : ($currentLine . ' ' . $word);
                if ($this->measureTextWidth($candidate, $fontSize, $isBold) <= $maxWidth) {
                    $currentLine = $candidate;
                    continue;
                }

                if ($currentLine !== '') {
                    $allLines[] = $currentLine;
                    $currentLine = '';
                }

                if ($this->measureTextWidth($word, $fontSize, $isBold) <= $maxWidth) {
                    $currentLine = $word;
                } else {
                    // Hard-split oversized tokens (like long IDs) cleanly at column edge
                    $chunk = '';
                    $len = strlen($word);
                    for ($c = 0; $c < $len; $c++) {
                        $next = $chunk . $word[$c];
                        if ($this->measureTextWidth($next, $fontSize, $isBold) > $maxWidth && $chunk !== '') {
                            $allLines[] = $chunk;
                            $chunk = $word[$c];
                        } else {
                            $chunk = $next;
                        }
                    }
                    $currentLine = $chunk;
                }
            }

            if ($currentLine !== '') {
                $allLines[] = $currentLine;
            }
        }

        return $allLines !== [] ? $allLines : [''];
    }

    private function measureTextWidth(string $text, float $fontSize, bool $isBold): float
    {
        $normalized = $this->normalizeToWinAnsi($text);
        $total = 0.0;
        $len = strlen($normalized);

        for ($i = 0; $i < $len; $i++) {
            $ch = $normalized[$i];
            $total += self::CHAR_WIDTHS[$ch] ?? 556;
        }

        $boldFactor = $isBold ? 1.05 : 1.0;

        return ($total / 1000.0) * $fontSize * $boldFactor;
    }

    private function normalizeToWinAnsi(string $text): string
    {
        $replaced = str_replace(
            ['₹', '—', '–', '•', "\r\n", "\r"],
            ['Rs. ', '-', '-', '|', "\n", "\n"],
            $text
        );

        $converted = @iconv('UTF-8', 'Windows-1252//TRANSLIT//IGNORE', $replaced);
        if ($converted === false) {
            $converted = preg_replace('/[^\x20-\x7E\n]/', '', $replaced) ?? '';
        }

        // Remove non-printable control chars except newline
        return preg_replace('/[\x00-\x09\x0B-\x1F\x7F]/', '', $converted) ?? '';
    }

    private function escapePdfLiteral(string $text): string
    {
        $clean = str_replace("\n", ' ', $this->normalizeToWinAnsi($text));

        return str_replace(['\\', '(', ')'], ['\\\\', '\\(', '\\)'], $clean);
    }

    private function drawText(string $text, float $x, float $y, float $fontSize, bool $isBold, array $rgb): string
    {
        $font = $isBold ? '/F2' : '/F1';
        $r = number_format($rgb[0], 3, '.', '');
        $g = number_format($rgb[1], 3, '.', '');
        $b = number_format($rgb[2], 3, '.', '');
        $tx = number_format($x, 2, '.', '');
        $ty = number_format($y, 2, '.', '');
        $fs = number_format($fontSize, 2, '.', '');
        $escaped = $this->escapePdfLiteral($text);

        return "BT {$font} {$fs} Tf {$r} {$g} {$b} rg {$tx} {$ty} Td ({$escaped}) Tj ET\n";
    }

    private function rect(float $x, float $y, float $w, float $h, ?array $fillRgb, ?array $strokeRgb): string
    {
        $cmd = '';
        $rx = number_format($x, 2, '.', '');
        $ry = number_format($y, 2, '.', '');
        $rw = number_format($w, 2, '.', '');
        $rh = number_format($h, 2, '.', '');

        if ($fillRgb !== null) {
            $cmd .= sprintf("%.3f %.3f %.3f rg ", $fillRgb[0], $fillRgb[1], $fillRgb[2]);
        }
        if ($strokeRgb !== null) {
            $cmd .= sprintf("0.45 w %.3f %.3f %.3f RG ", $strokeRgb[0], $strokeRgb[1], $strokeRgb[2]);
        }

        $op = match (true) {
            $fillRgb !== null && $strokeRgb !== null => 'B',
            $fillRgb !== null => 'f',
            $strokeRgb !== null => 'S',
            default => 'n',
        };

        return $cmd . "{$rx} {$ry} {$rw} {$rh} re {$op}\n";
    }

    private function line(float $x1, float $y1, float $x2, float $y2, array $rgb, float $width = 0.5): string
    {
        return sprintf(
            "%.2f w %.3f %.3f %.3f RG %.2f %.2f m %.2f %.2f l S\n",
            $width,
            $rgb[0],
            $rgb[1],
            $rgb[2],
            $x1,
            $y1,
            $x2,
            $y2
        );
    }

    private function compilePdf(array $pageStreams): string
    {
        $objects = [];
        $pageCount = count($pageStreams);

        // 1: Catalog, 2: Pages, 3: Helvetica, 4: Helvetica-Bold
        $objects[1] = "<< /Type /Catalog /Pages 2 0 R >>";
        $objects[3] = "<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica /Encoding /WinAnsiEncoding >>";
        $objects[4] = "<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica-Bold /Encoding /WinAnsiEncoding >>";

        $kidsRefs = [];
        $nextId = 5;

        foreach ($pageStreams as $streamContent) {
            $compressed = gzcompress($streamContent, 6);
            $streamObjId = $nextId++;
            $pageObjId = $nextId++;

            if ($compressed !== false) {
                $objects[$streamObjId] = "<< /Length " . strlen($compressed) . " /Filter /FlateDecode >>\nstream\n" . $compressed . "\nendstream";
            } else {
                $objects[$streamObjId] = "<< /Length " . strlen($streamContent) . " >>\nstream\n" . $streamContent . "\nendstream";
            }

            $objects[$pageObjId] = "<< /Type /Page /Parent 2 0 R /MediaBox [0 0 "
                . number_format(self::PAGE_WIDTH, 2, '.', '') . ' '
                . number_format(self::PAGE_HEIGHT, 2, '.', '')
                . "] /Resources << /Font << /F1 3 0 R /F2 4 0 R >> >> /Contents {$streamObjId} 0 R >>";

            $kidsRefs[] = "{$pageObjId} 0 R";
        }

        $objects[2] = "<< /Type /Pages /Kids [ " . implode(' ', $kidsRefs) . " ] /Count {$pageCount} >>";
        ksort($objects);

        $pdf = "%PDF-1.4\n%\xE2\xE3\xCF\xD3\n";
        $offsets = [0 => 0];

        foreach ($objects as $id => $body) {
            $offsets[$id] = strlen($pdf);
            $pdf .= "{$id} 0 obj\n{$body}\nendobj\n";
        }

        $xrefOffset = strlen($pdf);
        $maxId = max(array_keys($objects));
        $pdf .= "xref\n0 " . ($maxId + 1) . "\n";
        $pdf .= "0000000000 65535 f \n";

        for ($i = 1; $i <= $maxId; $i++) {
            $pdf .= sprintf("%010d 00000 n \n", $offsets[$i] ?? 0);
        }

        $pdf .= "trailer\n<< /Size " . ($maxId + 1) . " /Root 1 0 R >>\n";
        $pdf .= "startxref\n{$xrefOffset}\n%%EOF\n";

        return $pdf;
    }
}
