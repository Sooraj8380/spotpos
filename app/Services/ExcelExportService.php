<?php

namespace App\Services;

use Illuminate\Support\Collection;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;
use ZipArchive;

class ExcelExportService
{
    public function streamCsv(string $filename, array $headers, Collection $rows): StreamedResponse
    {
        return response()->streamDownload(function () use ($headers, $rows): void {
            $handle = fopen('php://output', 'w');
            // UTF-8 BOM for clean Excel compatibility
            fwrite($handle, "\xEF\xBB\xBF");
            fputcsv($handle, array_map([$this, 'sanitizeSpreadsheetCell'], $headers));
            foreach ($rows as $row) {
                fputcsv($handle, array_map([$this, 'sanitizeSpreadsheetCell'], $row));
            }
            fclose($handle);
        }, $filename, [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
    }

    /**
     * Generate a genuine .xlsx OOXML workbook using PHP ZipArchive.
     */
    public function downloadXlsx(string $filename, array $headers, Collection $rows): BinaryFileResponse
    {
        return $this->downloadWorkbook($filename, [
            [
                'name' => 'Sales Report',
                'headers' => $headers,
                'rows' => $rows,
            ],
        ]);
    }

    /**
     * Generate a styled multi-sheet .xlsx OOXML workbook with optional title banners,
     * auto-fitted uniform column widths, wrapped text, and totals rows.
     *
     * @param  array<int, array{
     *     name: string,
     *     title?: string,
     *     subtitle_lines?: array<int, string>,
     *     headers: array<int, string>,
     *     rows: Collection|array<int, array<int, mixed>>,
     *     totals_row?: array<int, mixed>|null,
     *     column_widths?: array<int, float|int>,
     *     decimal_columns?: array<int, int>,
     *     integer_columns?: array<int, int>
     * }>  $sheets
     */
    public function downloadWorkbook(string $filename, array $sheets): BinaryFileResponse
    {
        $tmpFile = tempnam(sys_get_temp_dir(), 'spotpos_xlsx_');
        $xlsxPath = $tmpFile . '.xlsx';
        @unlink($tmpFile);

        $normalizedSheets = $this->normalizeSheets($sheets);

        $zip = new ZipArchive();
        $zip->open($xlsxPath, ZipArchive::CREATE | ZipArchive::OVERWRITE);

        $zip->addFromString('[Content_Types].xml', $this->contentTypesXml(count($normalizedSheets)));
        $zip->addFromString('_rels/.rels', $this->rootRelsXml());
        $zip->addFromString('xl/workbook.xml', $this->workbookXml($normalizedSheets));
        $zip->addFromString('xl/_rels/workbook.xml.rels', $this->workbookRelsXml(count($normalizedSheets)));
        $zip->addFromString('xl/styles.xml', $this->stylesXml());

        foreach ($normalizedSheets as $index => $sheet) {
            $sheetNumber = $index + 1;
            $zip->addFromString("xl/worksheets/sheet{$sheetNumber}.xml", $this->sheetXml($sheet));
        }

        $zip->close();

        return response()->download($xlsxPath, $filename, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ])->deleteFileAfterSend(true);
    }

    private function normalizeSheets(array $sheets): array
    {
        $usedNames = [];
        $normalized = [];

        foreach ($sheets as $index => $sheet) {
            $rawName = (string) ($sheet['name'] ?? ('Sheet ' . ($index + 1)));
            $cleanName = preg_replace('/[\\\\\/\?\*\[\]:]/', '', $rawName) ?: ('Sheet ' . ($index + 1));
            $cleanName = mb_substr($cleanName, 0, 31);

            $candidate = $cleanName;
            $suffix = 2;
            while (in_array(mb_strtolower($candidate), $usedNames, true)) {
                $tail = ' ' . $suffix++;
                $candidate = mb_substr($cleanName, 0, 31 - mb_strlen($tail)) . $tail;
            }
            $usedNames[] = mb_strtolower($candidate);

            $rows = $sheet['rows'] instanceof Collection
                ? $sheet['rows']->values()->all()
                : array_values($sheet['rows'] ?? []);

            $sheet['name'] = $candidate;
            $sheet['rows'] = $rows;
            $normalized[] = $sheet;
        }

        return $normalized;
    }

    private function sheetXml(array $sheet): string
    {
        $headers = array_values($sheet['headers'] ?? []);
        $rows = $sheet['rows'] ?? [];
        $totalsRow = isset($sheet['totals_row']) && is_array($sheet['totals_row']) ? array_values($sheet['totals_row']) : null;
        $title = isset($sheet['title']) ? trim((string) $sheet['title']) : '';
        $subtitleLines = array_values(array_filter(array_map('strval', $sheet['subtitle_lines'] ?? []), fn (string $line) => trim($line) !== ''));
        $decimalCols = $sheet['decimal_columns'] ?? [];
        $integerCols = $sheet['integer_columns'] ?? [];

        $colCount = max(1, count($headers));
        $lastColLetter = $this->columnLetter($colCount - 1);
        $colWidths = $this->resolveColumnWidths($headers, $rows, $totalsRow, $sheet['column_widths'] ?? []);

        $xml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>';
        $xml .= '<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">';
        $xml .= '<sheetViews><sheetView workbookViewId="0"/></sheetViews>';

        // Explicit column widths so every column renders at consistent, non-truncated widths
        $xml .= '<cols>';
        foreach ($colWidths as $i => $width) {
            $colNum = $i + 1;
            $xml .= '<col min="' . $colNum . '" max="' . $colNum . '" width="' . number_format((float) $width, 2, '.', '') . '" customWidth="1"/>';
        }
        $xml .= '</cols>';

        $xml .= '<sheetData>';

        $rowNum = 1;
        $mergedRanges = [];

        if ($title !== '') {
            $xml .= $this->buildBannerRowXml($rowNum, $colCount, $title, 2, 24);
            if ($colCount > 1) {
                $mergedRanges[] = "A{$rowNum}:{$lastColLetter}{$rowNum}";
            }
            $rowNum++;
        }

        foreach ($subtitleLines as $line) {
            $xml .= $this->buildBannerRowXml($rowNum, $colCount, $line, 3, 19);
            if ($colCount > 1) {
                $mergedRanges[] = "A{$rowNum}:{$lastColLetter}{$rowNum}";
            }
            $rowNum++;
        }

        if ($title !== '' || $subtitleLines !== []) {
            $xml .= '<row r="' . $rowNum . '" ht="8" customHeight="1"/>';
            $rowNum++;
        }

        if ($headers !== []) {
            $xml .= $this->buildRowXml($rowNum++, $headers, 'header', $colWidths, $decimalCols, $integerCols);
        }

        foreach ($rows as $row) {
            $xml .= $this->buildRowXml($rowNum++, array_values($row), 'data', $colWidths, $decimalCols, $integerCols);
        }

        if ($totalsRow !== null) {
            $xml .= $this->buildRowXml($rowNum++, $totalsRow, 'totals', $colWidths, $decimalCols, $integerCols);
        }

        $xml .= '</sheetData>';

        if ($mergedRanges !== []) {
            $xml .= '<mergeCells count="' . count($mergedRanges) . '">';
            foreach ($mergedRanges as $ref) {
                $xml .= '<mergeCell ref="' . $ref . '"/>';
            }
            $xml .= '</mergeCells>';
        }

        $xml .= '<pageSetup orientation="landscape" paperSize="9" fitToWidth="1" fitToHeight="0"/>';
        $xml .= '</worksheet>';

        return $xml;
    }

    private function buildBannerRowXml(int $rowNum, int $colCount, string $text, int $styleIndex, int $height): string
    {
        $xml = '<row r="' . $rowNum . '" ht="' . $height . '" customHeight="1">';
        $safeText = $this->sanitizeSpreadsheetCell($text);
        $escaped = htmlspecialchars((string) $safeText, ENT_XML1 | ENT_COMPAT, 'UTF-8');

        for ($colIndex = 0; $colIndex < $colCount; $colIndex++) {
            $colRef = $this->columnLetter($colIndex) . $rowNum;
            if ($colIndex === 0) {
                $xml .= '<c r="' . $colRef . '" t="inlineStr" s="' . $styleIndex . '"><is><t>' . $escaped . '</t></is></c>';
            } else {
                $xml .= '<c r="' . $colRef . '" s="' . $styleIndex . '"/>';
            }
        }

        $xml .= '</row>';

        return $xml;
    }

    private function buildRowXml(
        int $rowNum,
        array $cells,
        string $rowType,
        array $colWidths,
        array $decimalCols,
        array $integerCols
    ): string {
        $maxLines = 1;
        foreach ($cells as $colIndex => $value) {
            if (is_int($value) || is_float($value) || $value === null) {
                continue;
            }
            $text = (string) $value;
            $colWidth = max(8.0, (float) ($colWidths[$colIndex] ?? 16));
            $explicitLines = explode("\n", $text);
            $linesForCell = 0;
            foreach ($explicitLines as $segment) {
                $len = mb_strlen($segment);
                $linesForCell += max(1, (int) ceil($len / max(1, floor($colWidth - 2))));
            }
            if ($linesForCell > $maxLines) {
                $maxLines = $linesForCell;
            }
        }

        $rowHeightAttr = '';
        if ($rowType === 'header') {
            $rowHeightAttr = ' ht="22" customHeight="1"';
        } elseif ($rowType === 'totals') {
            $rowHeightAttr = ' ht="21" customHeight="1"';
        } elseif ($maxLines > 1) {
            $calcHeight = min(140, 15 * $maxLines + 4);
            $rowHeightAttr = ' ht="' . $calcHeight . '" customHeight="1"';
        }

        $xml = '<row r="' . $rowNum . '"' . $rowHeightAttr . '>';

        foreach ($cells as $colIndex => $value) {
            $colRef = $this->columnLetter($colIndex) . $rowNum;
            $isDecimalCol = in_array($colIndex, $decimalCols, true);
            $isIntegerCol = in_array($colIndex, $integerCols, true);

            if ($rowType === 'header') {
                $style = ' s="1"';
            } elseif ($rowType === 'totals') {
                if (is_int($value) || is_float($value)) {
                    $style = $isIntegerCol ? ' s="9"' : ' s="8"';
                } else {
                    $style = ' s="7"';
                }
            } else {
                if (is_int($value) || is_float($value)) {
                    $style = $isIntegerCol ? ' s="6"' : ($isDecimalCol ? ' s="5"' : ' s="5"');
                } else {
                    $style = ' s="4"';
                }
            }

            if (is_int($value) || is_float($value)) {
                $xml .= '<c r="' . $colRef . '"' . $style . '><v>' . $value . '</v></c>';
            } else {
                $safeText = $this->sanitizeSpreadsheetCell($value);
                $escaped = htmlspecialchars((string) $safeText, ENT_XML1 | ENT_COMPAT, 'UTF-8');
                $xml .= '<c r="' . $colRef . '" t="inlineStr"' . $style . '><is><t xml:space="preserve">' . $escaped . '</t></is></c>';
            }
        }

        $xml .= '</row>';

        return $xml;
    }

    private function resolveColumnWidths(array $headers, array $rows, ?array $totalsRow, array $explicitWidths): array
    {
        $colCount = max(1, count($headers));
        $widths = [];

        for ($i = 0; $i < $colCount; $i++) {
            if (isset($explicitWidths[$i]) && is_numeric($explicitWidths[$i]) && (float) $explicitWidths[$i] > 0) {
                $widths[$i] = (float) $explicitWidths[$i];
                continue;
            }

            $maxLen = mb_strlen((string) ($headers[$i] ?? ''));
            foreach ($rows as $row) {
                $val = $row[$i] ?? '';
                if (is_int($val) || is_float($val)) {
                    $len = strlen(number_format((float) $val, 2));
                } else {
                    $parts = explode("\n", (string) $val);
                    $len = max(array_map('mb_strlen', $parts));
                }
                if ($len > $maxLen) {
                    $maxLen = $len;
                }
            }

            if ($totalsRow !== null && isset($totalsRow[$i])) {
                $totVal = $totalsRow[$i];
                $totLen = (is_int($totVal) || is_float($totVal))
                    ? strlen(number_format((float) $totVal, 2))
                    : mb_strlen((string) $totVal);
                if ($totLen > $maxLen) {
                    $maxLen = $totLen;
                }
            }

            $widths[$i] = max(8.0, min(42.0, $maxLen + 3.5));
        }

        return $widths;
    }

    private function columnLetter(int $index): string
    {
        $letter = '';
        while ($index >= 0) {
            $letter = chr(($index % 26) + 65) . $letter;
            $index = intdiv($index, 26) - 1;
        }

        return $letter;
    }

    private function contentTypesXml(int $sheetCount): string
    {
        $overrides = '';
        for ($i = 1; $i <= $sheetCount; $i++) {
            $overrides .= '<Override PartName="/xl/worksheets/sheet' . $i . '.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>';
        }

        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
            . '<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
            . '<Default Extension="xml" ContentType="application/xml"/>'
            . '<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>'
            . $overrides
            . '<Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>'
            . '</Types>';
    }

    private function rootRelsXml(): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            . '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/>'
            . '</Relationships>';
    }

    private function workbookXml(array $sheets): string
    {
        $sheetNodes = '';
        foreach ($sheets as $index => $sheet) {
            $sheetNumber = $index + 1;
            $escapedName = htmlspecialchars((string) $sheet['name'], ENT_XML1 | ENT_COMPAT, 'UTF-8');
            $sheetNodes .= '<sheet name="' . $escapedName . '" sheetId="' . $sheetNumber . '" r:id="rId' . $sheetNumber . '"/>';
        }

        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
            . '<sheets>' . $sheetNodes . '</sheets>'
            . '</workbook>';
    }

    private function workbookRelsXml(int $sheetCount): string
    {
        $rels = '';
        for ($i = 1; $i <= $sheetCount; $i++) {
            $rels .= '<Relationship Id="rId' . $i . '" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet' . $i . '.xml"/>';
        }
        $stylesId = $sheetCount + 1;

        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            . $rels
            . '<Relationship Id="rId' . $stylesId . '" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/>'
            . '</Relationships>';
    }

    private function stylesXml(): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
            . '<numFmts count="2">'
            . '<numFmt numFmtId="164" formatCode="#,##0.00"/>'
            . '<numFmt numFmtId="165" formatCode="#,##0"/>'
            . '</numFmts>'
            . '<fonts count="5">'
            . '<font><sz val="10"/><name val="Calibri"/><color rgb="FF0F172A"/></font>'
            . '<font><b/><sz val="10"/><name val="Calibri"/><color rgb="FFFFFFFF"/></font>'
            . '<font><b/><sz val="13"/><name val="Calibri"/><color rgb="FF1E1B4B"/></font>'
            . '<font><b/><sz val="10"/><name val="Calibri"/><color rgb="FF334155"/></font>'
            . '<font><b/><sz val="10"/><name val="Calibri"/><color rgb="FF0F172A"/></font>'
            . '</fonts>'
            . '<fills count="6">'
            . '<fill><patternFill patternType="none"/></fill>'
            . '<fill><patternFill patternType="gray125"/></fill>'
            . '<fill><patternFill patternType="solid"><fgColor rgb="FF1E293B"/></patternFill></fill>'
            . '<fill><patternFill patternType="solid"><fgColor rgb="FFEEF2FF"/></patternFill></fill>'
            . '<fill><patternFill patternType="solid"><fgColor rgb="FFF8FAFC"/></patternFill></fill>'
            . '<fill><patternFill patternType="solid"><fgColor rgb="FFF1F5F9"/></patternFill></fill>'
            . '</fills>'
            . '<borders count="3">'
            . '<border><left/><right/><top/><bottom/><diagonal/></border>'
            . '<border>'
            . '<left style="thin"><color rgb="FFE2E8F0"/></left>'
            . '<right style="thin"><color rgb="FFE2E8F0"/></right>'
            . '<top style="thin"><color rgb="FFE2E8F0"/></top>'
            . '<bottom style="thin"><color rgb="FFE2E8F0"/></bottom>'
            . '<diagonal/>'
            . '</border>'
            . '<border>'
            . '<left style="thin"><color rgb="FFCBD5E1"/></left>'
            . '<right style="thin"><color rgb="FFCBD5E1"/></right>'
            . '<top style="medium"><color rgb="FF94A3B8"/></top>'
            . '<bottom style="double"><color rgb="FF94A3B8"/></bottom>'
            . '<diagonal/>'
            . '</border>'
            . '</borders>'
            . '<cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs>'
            . '<cellXfs count="10">'
            // 0: default
            . '<xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/>'
            // 1: table header
            . '<xf numFmtId="0" fontId="1" fillId="2" borderId="1" xfId="0" applyFont="1" applyFill="1" applyBorder="1" applyAlignment="1"><alignment horizontal="left" vertical="center" wrapText="1"/></xf>'
            // 2: title banner
            . '<xf numFmtId="0" fontId="2" fillId="3" borderId="1" xfId="0" applyFont="1" applyFill="1" applyBorder="1" applyAlignment="1"><alignment horizontal="left" vertical="center"/></xf>'
            // 3: subtitle banner (event / date range)
            . '<xf numFmtId="0" fontId="3" fillId="4" borderId="1" xfId="0" applyFont="1" applyFill="1" applyBorder="1" applyAlignment="1"><alignment horizontal="left" vertical="center"/></xf>'
            // 4: data text
            . '<xf numFmtId="0" fontId="0" fillId="0" borderId="1" xfId="0" applyFont="1" applyBorder="1" applyAlignment="1"><alignment horizontal="left" vertical="top" wrapText="1"/></xf>'
            // 5: data decimal
            . '<xf numFmtId="164" fontId="0" fillId="0" borderId="1" xfId="0" applyNumberFormat="1" applyFont="1" applyBorder="1" applyAlignment="1"><alignment horizontal="right" vertical="top"/></xf>'
            // 6: data integer
            . '<xf numFmtId="165" fontId="0" fillId="0" borderId="1" xfId="0" applyNumberFormat="1" applyFont="1" applyBorder="1" applyAlignment="1"><alignment horizontal="right" vertical="top"/></xf>'
            // 7: totals text
            . '<xf numFmtId="0" fontId="4" fillId="5" borderId="2" xfId="0" applyFont="1" applyFill="1" applyBorder="1" applyAlignment="1"><alignment horizontal="left" vertical="center"/></xf>'
            // 8: totals decimal
            . '<xf numFmtId="164" fontId="4" fillId="5" borderId="2" xfId="0" applyNumberFormat="1" applyFont="1" applyFill="1" applyBorder="1" applyAlignment="1"><alignment horizontal="right" vertical="center"/></xf>'
            // 9: totals integer
            . '<xf numFmtId="165" fontId="4" fillId="5" borderId="2" xfId="0" applyNumberFormat="1" applyFont="1" applyFill="1" applyBorder="1" applyAlignment="1"><alignment horizontal="right" vertical="center"/></xf>'
            . '</cellXfs>'
            . '</styleSheet>';
    }

    /**
     * Prevent CSV / Spreadsheet Formula Injection (DDE / Excel formula execution)
     * when opening exported reports containing untrusted customer text.
     */
    private function sanitizeSpreadsheetCell(mixed $value): mixed
    {
        if (is_int($value) || is_float($value) || $value === null) {
            return $value;
        }

        $text = (string) $value;
        if ($text !== '' && preg_match('/^[\s\x00-\x20]*[=+\-@]|^[\t\r\n]/', $text) === 1) {
            return "'" . $text;
        }

        return $text;
    }
}
