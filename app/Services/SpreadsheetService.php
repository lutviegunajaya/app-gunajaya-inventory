<?php

namespace App\Services;

use Illuminate\Validation\ValidationException;
use SimpleXMLElement;

class SpreadsheetService
{
    /**
     * Parse CSV or XLSX file into header + data rows.
     * Auto-detects comma vs semicolon delimiter for CSV (PRD 5.2).
     *
     * @return array{headers: list<string>, rows: list<array<string, string>>}
     */
    public function parseFile(string $filePath, string $extension, int $maxRows = 2000): array
    {
        $ext = strtolower($extension);

        $rawRows = match ($ext) {
            'csv', 'txt' => $this->parseCsv($filePath),
            'xlsx' => $this->parseXlsx($filePath),
            default => throw ValidationException::withMessages([
                'file' => 'Format file harus .csv atau .xlsx.',
            ]),
        };

        if (count($rawRows) < 2) {
            throw ValidationException::withMessages([
                'file' => 'File tidak berisi data atau hanya berisi header.',
            ]);
        }

        $headerRow = array_map(
            static fn ($h) => strtolower(trim((string) preg_replace('/^\xEF\xBB\xBF/', '', (string) $h))),
            $rawRows[0]
        );

        $dataRows = array_slice($rawRows, 1);
        // Filter completely empty trailing rows
        $dataRows = array_values(array_filter($dataRows, static function (array $row): bool {
            foreach ($row as $cell) {
                if (trim((string) $cell) !== '') {
                    return true;
                }
            }

            return false;
        }));

        if (count($dataRows) === 0) {
            throw ValidationException::withMessages([
                'file' => 'File tidak memiliki baris data untuk diimpor.',
            ]);
        }

        if (count($dataRows) > $maxRows) {
            throw ValidationException::withMessages([
                'file' => "Jumlah baris melebihi batas maksimal {$maxRows} baris per unggahan.",
            ]);
        }

        $mapped = [];
        foreach ($dataRows as $row) {
            $assoc = [];
            foreach ($headerRow as $colIndex => $colName) {
                if ($colName === '') {
                    continue;
                }
                $assoc[$colName] = trim((string) ($row[$colIndex] ?? ''));
            }
            $mapped[] = $assoc;
        }

        return [
            'headers' => $headerRow,
            'rows' => $mapped,
        ];
    }

    /**
     * @return list<list<string>>
     */
    protected function parseCsv(string $filePath): array
    {
        $content = @file_get_contents($filePath);
        if ($content === false) {
            throw ValidationException::withMessages([
                'file' => 'File CSV tidak dapat dibaca.',
            ]);
        }

        $content = (string) preg_replace('/^\xEF\xBB\xBF/', '', $content);
        $lines = preg_split("/\r\n|\n|\r/", $content) ?: [];
        $firstNonEmpty = '';
        foreach ($lines as $line) {
            if (trim($line) !== '') {
                $firstNonEmpty = $line;
                break;
            }
        }

        if ($firstNonEmpty === '') {
            return [];
        }

        $commaCount = substr_count($firstNonEmpty, ',');
        $semicolonCount = substr_count($firstNonEmpty, ';');
        $delimiter = $semicolonCount > $commaCount ? ';' : ',';

        $rows = [];
        foreach ($lines as $line) {
            if (trim($line) === '') {
                continue;
            }
            $rows[] = array_map(
                static fn ($v) => (string) $v,
                str_getcsv($line, $delimiter)
            );
        }

        return $rows;
    }

    /**
     * Parse XLSX using ZipArchive when available or pure-PHP ZIP extractor fallback.
     *
     * @return list<list<string>>
     */
    protected function parseXlsx(string $filePath): array
    {
        $entries = $this->readZipEntries($filePath);

        $sheetXmlContent = $entries['xl/worksheets/sheet1.xml'] ?? null;
        if ($sheetXmlContent === null) {
            foreach ($entries as $name => $data) {
                if (preg_match('#^xl/worksheets/sheet\d+\.xml$#i', $name)) {
                    $sheetXmlContent = $data;
                    break;
                }
            }
        }

        if ($sheetXmlContent === null) {
            throw ValidationException::withMessages([
                'file' => 'File XLSX tidak valid atau worksheet tidak ditemukan.',
            ]);
        }

        $sharedStrings = [];
        if (isset($entries['xl/sharedStrings.xml'])) {
            $ssXml = @simplexml_load_string($entries['xl/sharedStrings.xml']);
            if ($ssXml instanceof SimpleXMLElement) {
                foreach ($ssXml->si as $si) {
                    if (isset($si->t)) {
                        $sharedStrings[] = (string) $si->t;
                    } else {
                        $text = '';
                        foreach ($si->r as $run) {
                            $text .= (string) $run->t;
                        }
                        $sharedStrings[] = $text;
                    }
                }
            }
        }

        $sheetXml = @simplexml_load_string($sheetXmlContent);
        if (! $sheetXml instanceof SimpleXMLElement) {
            throw ValidationException::withMessages([
                'file' => 'Isi worksheet XLSX tidak dapat dibaca.',
            ]);
        }

        $rows = [];
        if (! isset($sheetXml->sheetData->row)) {
            return [];
        }

        foreach ($sheetXml->sheetData->row as $rowNode) {
            $rowCells = [];
            $maxColIdx = 0;

            foreach ($rowNode->c as $cell) {
                $ref = (string) ($cell['r'] ?? '');
                $colLetters = preg_replace('/\d+/', '', $ref) ?: 'A';
                $colIdx = $this->columnLettersToIndex($colLetters);
                $maxColIdx = max($maxColIdx, $colIdx);

                $type = (string) ($cell['t'] ?? '');
                $value = '';

                if ($type === 's') {
                    $idx = (int) ((string) $cell->v);
                    $value = $sharedStrings[$idx] ?? '';
                } elseif ($type === 'inlineStr') {
                    $value = (string) ($cell->is->t ?? '');
                } else {
                    $value = (string) ($cell->v ?? '');
                }

                $rowCells[$colIdx] = $value;
            }

            $denseRow = [];
            for ($i = 0; $i <= $maxColIdx; $i++) {
                $denseRow[] = $rowCells[$i] ?? '';
            }
            $rows[] = $denseRow;
        }

        return $rows;
    }

    protected function columnLettersToIndex(string $letters): int
    {
        $letters = strtoupper($letters);
        $idx = 0;
        $len = strlen($letters);
        for ($i = 0; $i < $len; $i++) {
            $idx = ($idx * 26) + (ord($letters[$i]) - ord('A') + 1);
        }

        return max(0, $idx - 1);
    }

    protected function indexToColumnLetters(int $index): string
    {
        $letters = '';
        $num = $index + 1;
        while ($num > 0) {
            $mod = ($num - 1) % 26;
            $letters = chr(65 + $mod).$letters;
            $num = intdiv($num - 1, 26);
        }

        return $letters;
    }

    /**
     * @return array<string, string>
     */
    protected function readZipEntries(string $filePath): array
    {
        if (class_exists(\ZipArchive::class)) {
            $zip = new \ZipArchive();
            if ($zip->open($filePath) !== true) {
                throw ValidationException::withMessages([
                    'file' => 'File XLSX tidak dapat dibuka.',
                ]);
            }
            $entries = [];
            for ($i = 0; $i < $zip->numFiles; $i++) {
                $name = $zip->getNameIndex($i);
                if ($name !== false) {
                    $entries[$name] = (string) $zip->getFromIndex($i);
                }
            }
            $zip->close();

            return $entries;
        }

        // Pure-PHP ZIP parser (supports stored=0 and deflate=8)
        $binary = @file_get_contents($filePath);
        if ($binary === false || strlen($binary) < 22) {
            throw ValidationException::withMessages([
                'file' => 'File XLSX tidak dapat dibaca.',
            ]);
        }

        $eocdPos = strrpos($binary, "\x50\x4b\x05\x06");
        if ($eocdPos === false) {
            throw ValidationException::withMessages([
                'file' => 'Format file XLSX tidak valid.',
            ]);
        }

        $eocd = unpack('vtotalEntries/VcdSize/VcdOffset', substr($binary, $eocdPos + 10, 10));
        $offset = (int) $eocd['cdOffset'];
        $total = (int) $eocd['totalEntries'];
        $entries = [];

        for ($i = 0; $i < $total; $i++) {
            if (substr($binary, $offset, 4) !== "\x50\x4b\x01\x02") {
                break;
            }
            $cd = unpack(
                'vmethod/Vcrc/VcompSize/VuncompSize/vnameLen/vextraLen/vcommentLen/VlocalOffset',
                substr($binary, $offset + 10, 20)
            );
            // unpack offsets: 10..11=method, 16..19=crc, 20..23=compSize, 24..27=uncompSize, 28..29=nameLen, 30..31=extraLen, 32..33=commentLen, 42..45=localOffset
            $method = unpack('v', substr($binary, $offset + 10, 2))[1];
            $compSize = unpack('V', substr($binary, $offset + 20, 4))[1];
            $nameLen = unpack('v', substr($binary, $offset + 28, 2))[1];
            $extraLen = unpack('v', substr($binary, $offset + 30, 2))[1];
            $commentLen = unpack('v', substr($binary, $offset + 32, 2))[1];
            $localOffset = unpack('V', substr($binary, $offset + 42, 4))[1];

            $name = substr($binary, $offset + 46, $nameLen);
            $offset += 46 + $nameLen + $extraLen + $commentLen;

            if (substr($binary, $localOffset, 4) !== "\x50\x4b\x03\x04") {
                continue;
            }
            $lNameLen = unpack('v', substr($binary, $localOffset + 26, 2))[1];
            $lExtraLen = unpack('v', substr($binary, $localOffset + 28, 2))[1];
            $dataStart = $localOffset + 30 + $lNameLen + $lExtraLen;
            $rawData = substr($binary, $dataStart, $compSize);

            if ($method === 0) {
                $entries[$name] = $rawData;
            } elseif ($method === 8) {
                $decoded = @gzinflate($rawData);
                if ($decoded !== false) {
                    $entries[$name] = $decoded;
                }
            }
        }

        return $entries;
    }

    /**
     * Generate a UTF-8 CSV string with BOM.
     *
     * @param  list<string>  $headers
     * @param  list<list<string|int|float|null>>  $rows
     */
    public function generateCsv(array $headers, array $rows, string $delimiter = ','): string
    {
        $handle = fopen('php://temp', 'r+');
        fwrite($handle, "\xEF\xBB\xBF");
        fputcsv($handle, $headers, $delimiter);
        foreach ($rows as $row) {
            fputcsv($handle, $row, $delimiter);
        }
        rewind($handle);
        $csv = stream_get_contents($handle);
        fclose($handle);

        return $csv !== false ? $csv : '';
    }

    /**
     * Generate a minimal valid XLSX binary string (pure PHP, no ext-zip required).
     *
     * @param  list<string>  $headers
     * @param  list<list<string|int|float|null>>  $rows
     */
    public function generateXlsx(array $headers, array $rows): string
    {
        $allRows = array_merge([$headers], $rows);

        $sheetRowsXml = '';
        foreach ($allRows as $rIdx => $row) {
            $rowNum = $rIdx + 1;
            $cellsXml = '';
            foreach ($row as $cIdx => $val) {
                $col = $this->indexToColumnLetters($cIdx);
                $ref = "{$col}{$rowNum}";
                if (is_int($val) || is_float($val)) {
                    $cellsXml .= "<c r=\"{$ref}\"><v>{$val}</v></c>";
                } else {
                    $escaped = htmlspecialchars((string) ($val ?? ''), ENT_XML1 | ENT_QUOTES, 'UTF-8');
                    $cellsXml .= "<c r=\"{$ref}\" t=\"inlineStr\"><is><t>{$escaped}</t></is></c>";
                }
            }
            $sheetRowsXml .= "<row r=\"{$rowNum}\">{$cellsXml}</row>";
        }

        $files = [
            '[Content_Types].xml' => '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
                .'<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
                .'<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
                .'<Default Extension="xml" ContentType="application/xml"/>'
                .'<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>'
                .'<Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>'
                .'</Types>',
            '_rels/.rels' => '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
                .'<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
                .'<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/>'
                .'</Relationships>',
            'xl/_rels/workbook.xml.rels' => '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
                .'<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
                .'<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/>'
                .'</Relationships>',
            'xl/workbook.xml' => '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
                .'<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
                .'<sheets><sheet name="Template" sheetId="1" r:id="rId1"/></sheets>'
                .'</workbook>',
            'xl/worksheets/sheet1.xml' => '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
                .'<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
                ."<sheetData>{$sheetRowsXml}</sheetData>"
                .'</worksheet>',
        ];

        return $this->buildZipBinary($files);
    }

    /**
     * @param  array<string, string>  $files
     */
    protected function buildZipBinary(array $files): string
    {
        $data = '';
        $centralDir = '';
        $offset = 0;

        foreach ($files as $name => $content) {
            $crc = crc32($content);
            $len = strlen($content);
            $compressed = gzdeflate($content);
            $compLen = strlen($compressed);
            $nameLen = strlen($name);

            $localHeader = "\x50\x4b\x03\x04"
                .pack('vvvvvVVVvv', 20, 0, 8, 0, 0, $crc, $compLen, $len, $nameLen, 0)
                .$name;

            $data .= $localHeader.$compressed;

            $centralDir .= "\x50\x4b\x01\x02"
                .pack('vvvvvvVVVvvvvvVV', 0, 20, 0, 8, 0, 0, $crc, $compLen, $len, $nameLen, 0, 0, 0, 0, 0, $offset)
                .$name;

            $offset += strlen($localHeader) + $compLen;
        }

        $count = count($files);
        $cdSize = strlen($centralDir);
        $eocd = "\x50\x4b\x05\x06"
            .pack('vvvvVVv', 0, 0, $count, $count, $cdSize, $offset, 0);

        return $data.$centralDir.$eocd;
    }
}
