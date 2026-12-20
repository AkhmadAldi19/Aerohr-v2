<?php

namespace App\Services;

use Illuminate\Http\UploadedFile;
use RuntimeException;

/**
 * Zero-dependency, security-hardened CSV & OpenXML XLSX parser/writer + upload validator
 * (Checkpoints 5.1, 5.16 & 5.18).
 *
 * Security controls:
 * - Rejects legacy XLS, macro-enabled XLSM, VBA projects, external workbook links, and XML DTD/XXE.
 * - Enforces ZIP decompression size & compression-ratio caps (anti-ZIP-bomb).
 * - Enforces sheet, row, column, and cell-length caps.
 * - Neutralizes spreadsheet formula injection (=, +, -, @, tab, CR, leading whitespace) on CSV & XLSX output.
 * - Preserves string identifiers with leading zeros using OpenXML inline strings.
 */
class SpreadsheetSecurityService
{
    public const MAX_FILE_BYTES = 10_485_760; // 10 MB

    public const MAX_UNCOMPRESSED_BYTES = 20_971_520; // 20 MB

    public const MAX_COMPRESSION_RATIO = 100.0;

    public const MAX_SHEETS = 5;

    public const MAX_ROWS = 10_000;

    public const MAX_COLS = 60;

    public const MAX_CELL_LENGTH = 2_000;

    public const MAX_ZIP_ENTRIES = 100;

    public const MAX_SHARED_STRINGS = 50_000;

    /**
     * Neutralize spreadsheet formula injection for untrusted text values.
     */
    public static function neutralizeCell(mixed $value, bool $allowNumeric = false): string
    {
        if ($value === null) {
            return '';
        }
        $str = (string) $value;
        if ($allowNumeric && is_numeric($str) && ! preg_match('/^0\d+/', $str)) {
            return $str;
        }
        // Strip NUL bytes and normalize dangerous leading characters (including after leading whitespace/control chars)
        $str = str_replace("\0", '', $str);
        $trimmedLeft = ltrim($str, " \t\r\n\x0B\x0C");
        if ($str !== '' && (
            in_array($str[0], ['=', '+', '-', '@', "\t", "\r"], true)
            || ($trimmedLeft !== '' && in_array($trimmedLeft[0], ['=', '+', '-', '@'], true))
        )) {
            return "'".$str;
        }

        return $str;
    }

    /**
     * Format one CSV row with RFC 4180 quoting and formula-injection neutralization.
     *
     * @param  list<mixed>  $row
     * @param  list<int>  $numericIndexes
     */
    public static function formatCsvRow(array $row, array $numericIndexes = []): string
    {
        $cells = [];
        foreach (array_values($row) as $i => $val) {
            $safe = self::neutralizeCell($val, in_array($i, $numericIndexes, true));
            $escaped = str_replace('"', '""', $safe);
            $cells[] = '"'.$escaped.'"';
        }

        return implode(',', $cells);
    }

    /**
     * Generate a complete UTF-8 CSV string with formula neutralization.
     *
     * @param  list<string>  $headers
     * @param  list<list<mixed>>  $rows
     * @param  list<int>  $numericIndexes
     */
    public static function generateCsv(array $headers, array $rows, array $numericIndexes = []): string
    {
        $lines = [self::formatCsvRow($headers)];
        foreach ($rows as $row) {
            $lines[] = self::formatCsvRow($row, $numericIndexes);
        }

        return "\xEF\xBB\xBF".implode("\r\n", $lines)."\r\n";
    }

    /**
     * Generate a standards-compliant OpenXML XLSX binary (pure PHP, zero external dependencies).
     * Supports multiple worksheets (e.g., Data + Instructions) and stores string cells as inlineStr
     * so leading zeros are never stripped by spreadsheet applications.
     *
     * @param  array<string, array{headers: list<string>, rows: list<list<mixed>>, numericIndexes?: list<int>}>  $sheets
     */
    public static function generateXlsx(array $sheets): string
    {
        $sheetNames = array_keys($sheets);
        $files = [];

        $sheetOverrides = '';
        $workbookSheets = '';
        $workbookRels = '';
        $idx = 1;
        foreach ($sheetNames as $name) {
            $safeSheetName = htmlspecialchars(mb_substr(preg_replace('/[:\\\\\/?*\[\]]/', '', $name) ?: "Sheet{$idx}", 0, 31), ENT_XML1 | ENT_QUOTES, 'UTF-8');
            $sheetOverrides .= '<Override PartName="/xl/worksheets/sheet'.$idx.'.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>';
            $workbookSheets .= '<sheet name="'.$safeSheetName.'" sheetId="'.$idx.'" r:id="rId'.$idx.'"/>';
            $workbookRels .= '<Relationship Id="rId'.$idx.'" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet'.$idx.'.xml"/>';

            $def = $sheets[$name];
            $files["xl/worksheets/sheet{$idx}.xml"] = self::buildWorksheetXml(
                $def['headers'],
                $def['rows'],
                $def['numericIndexes'] ?? []
            );
            $idx++;
        }

        $files['[Content_Types].xml'] = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
            .'<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
            .'<Default Extension="xml" ContentType="application/xml"/>'
            .'<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>'
            .$sheetOverrides
            .'</Types>';

        $files['_rels/.rels'] = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            .'<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/>'
            .'</Relationships>';

        $files['xl/workbook.xml'] = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
            .'<sheets>'.$workbookSheets.'</sheets>'
            .'</workbook>';

        $files['xl/_rels/workbook.xml.rels'] = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            .$workbookRels
            .'</Relationships>';

        return self::packZip($files);
    }

    /**
     * Parse CSV or XLSX content safely with strict resource and security guards.
     *
     * @return array{headers: list<string>, rows: list<array<string, string>>, total_rows: int}
     */
    public static function parseSpreadsheet(string $binary, string $format): array
    {
        if (strlen($binary) > self::MAX_FILE_BYTES) {
            throw new RuntimeException('Ukuran file melebihi batas maksimum 10 MB.');
        }

        $fmt = strtolower($format);
        if (! in_array($fmt, ['csv', 'xlsx'], true)) {
            throw new RuntimeException('Format file tidak didukung. Hanya CSV dan XLSX yang diizinkan (XLS/XLSM ditolak).');
        }

        $matrix = $fmt === 'csv'
            ? self::parseCsvBinary($binary)
            : self::parseXlsxBinary($binary);

        if ($matrix === []) {
            throw new RuntimeException('File spreadsheet kosong atau tidak memiliki header.');
        }

        $rawHeaders = array_shift($matrix);
        if (count($rawHeaders) > self::MAX_COLS) {
            throw new RuntimeException('Jumlah kolom melebihi batas maksimum ('.self::MAX_COLS.').');
        }

        $headers = array_map(
            static fn ($h): string => strtolower(trim(preg_replace('/^\xEF\xBB\xBF/', '', (string) $h) ?? '')),
            $rawHeaders
        );
        $headers = array_values(array_filter($headers, static fn ($h) => $h !== ''));
        if ($headers === []) {
            throw new RuntimeException('Header kolom spreadsheet tidak valid.');
        }
        if (count($headers) !== count(array_unique($headers))) {
            throw new RuntimeException('File spreadsheet mengandung nama header kolom duplikat.');
        }

        if (count($matrix) > self::MAX_ROWS) {
            throw new RuntimeException('Jumlah baris melebihi batas maksimum ('.self::MAX_ROWS.').');
        }

        $rows = [];
        foreach ($matrix as $rawRow) {
            $nonEmpty = false;
            $assoc = [];
            foreach ($headers as $colIdx => $colName) {
                $val = isset($rawRow[$colIdx]) ? trim((string) $rawRow[$colIdx]) : '';
                if (mb_strlen($val) > self::MAX_CELL_LENGTH) {
                    throw new RuntimeException("Panjang nilai sel pada kolom {$colName} melebihi batas maksimum.");
                }
                if ($val !== '') {
                    $nonEmpty = true;
                }
                $assoc[$colName] = $val;
            }
            if ($nonEmpty) {
                $rows[] = $assoc;
            }
        }

        return [
            'headers' => $headers,
            'rows' => $rows,
            'total_rows' => count($rows),
        ];
    }

    /**
     * Sanitize an uploaded filename and reject path traversal / unsafe extensions.
     *
     * @param  list<string>  $allowedExtensions
     * @param  list<string>  $allowedMimes
     * @return array{safe_name: string, extension: string, mime: string, size: int, checksum: string}
     */
    public static function validateUploadedFile(
        UploadedFile $file,
        array $allowedExtensions,
        array $allowedMimes,
        int $maxBytes = self::MAX_FILE_BYTES
    ): array {
        $orig = (string) $file->getClientOriginalName();
        if (str_contains($orig, '..') || str_contains($orig, '/') || str_contains($orig, '\\') || str_contains($orig, "\0")) {
            throw new RuntimeException('Nama file mengandung karakter path traversal tidak valid.');
        }

        $ext = strtolower($file->getClientOriginalExtension());
        if (! in_array($ext, $allowedExtensions, true)) {
            throw new RuntimeException("Ekstensi file .{$ext} tidak diizinkan.");
        }

        $size = (int) $file->getSize();
        if ($size <= 0 || $size > $maxBytes) {
            throw new RuntimeException('Ukuran file tidak valid atau melebihi batas maksimum.');
        }

        $realPath = $file->getRealPath();
        $binary = $realPath ? (file_get_contents($realPath) ?: '') : '';
        $finfo = new \finfo(FILEINFO_MIME_TYPE);
        $detectedMime = (string) ($realPath ? $finfo->file($realPath) : $file->getMimeType());

        // Magic-byte verification for binary formats
        if ($ext === 'xlsx' && ! str_starts_with($binary, "PK\x03\x04")) {
            throw new RuntimeException('Signature biner XLSX tidak valid.');
        }
        if ($ext === 'pdf' && ! str_starts_with($binary, '%PDF-')) {
            throw new RuntimeException('Signature biner PDF tidak valid.');
        }
        if ($ext === 'png' && ! str_starts_with($binary, "\x89PNG\r\n\x1A\n")) {
            throw new RuntimeException('Signature biner PNG tidak valid.');
        }
        if (in_array($ext, ['jpg', 'jpeg'], true) && ! str_starts_with($binary, "\xFF\xD8\xFF")) {
            throw new RuntimeException('Signature biner JPEG tidak valid.');
        }
        if ($ext === 'csv' && (str_contains($binary, "\0") || str_starts_with($binary, '<?php'))) {
            throw new RuntimeException('Konten file CSV tidak valid.');
        }

        if ($allowedMimes !== [] && ! in_array($detectedMime, $allowedMimes, true)) {
            throw new RuntimeException("Tipe MIME terdeteksi ({$detectedMime}) tidak sesuai dengan ekstensi .{$ext}.");
        }

        $safeBase = preg_replace('/[^A-Za-z0-9._-]/', '_', pathinfo($orig, PATHINFO_FILENAME)) ?: 'upload';
        $safeName = mb_substr($safeBase, 0, 120).'.'.$ext;

        return [
            'safe_name' => $safeName,
            'extension' => $ext,
            'mime' => $detectedMime,
            'size' => $size,
            'checksum' => hash('sha256', $binary),
        ];
    }

    /**
     * @return list<list<string>>
     */
    private static function parseCsvBinary(string $binary): array
    {
        $binary = preg_replace('/^\xEF\xBB\xBF/', '', $binary) ?? $binary;
        $stream = fopen('php://temp', 'r+b');
        if (! $stream) {
            throw new RuntimeException('Gagal membuka stream CSV sementara.');
        }
        fwrite($stream, $binary);
        rewind($stream);

        $rows = [];
        while (($row = fgetcsv($stream, 0, ',', '"', '')) !== false) {
            if (count($rows) > self::MAX_ROWS + 1) {
                fclose($stream);
                throw new RuntimeException('Jumlah baris CSV melebihi batas maksimum ('.self::MAX_ROWS.').');
            }
            $rows[] = array_map(static fn ($c) => (string) $c, $row);
        }
        fclose($stream);

        return $rows;
    }

    /**
     * Safe pure-PHP OpenXML XLSX reader with ZIP bomb, macro, external-link, and XXE rejection.
     *
     * @return list<list<string>>
     */
    private static function parseXlsxBinary(string $binary): array
    {
        $entries = self::unpackZipSafely($binary);

        $sheetFiles = [];
        foreach (array_keys($entries) as $name) {
            $lower = strtolower($name);
            if (str_contains($lower, 'vbaproject') || str_ends_with($lower, '.bin')) {
                throw new RuntimeException('File spreadsheet mengandung macro/VBA yang dilarang.');
            }
            if (str_contains($lower, 'externallinks')) {
                throw new RuntimeException('File spreadsheet mengandung tautan eksternal yang dilarang.');
            }
            if (preg_match('#^xl/worksheets/sheet\d+\.xml$#i', $name)) {
                $sheetFiles[] = $name;
            }
        }

        if (count($sheetFiles) > self::MAX_SHEETS) {
            throw new RuntimeException('Jumlah worksheet melebihi batas maksimum ('.self::MAX_SHEETS.').');
        }
        if ($sheetFiles === []) {
            throw new RuntimeException('File XLSX tidak memiliki worksheet yang valid.');
        }

        // Guard every XML part against DTD/XXE attacks
        foreach ($entries as $name => $content) {
            if (str_ends_with(strtolower($name), '.xml') || str_ends_with(strtolower($name), '.rels')) {
                if (preg_match('/<!\s*(DOCTYPE|ENTITY)/i', $content)) {
                    throw new RuntimeException('File XML XLSX mengandung deklarasi DTD/XXE yang dilarang.');
                }
            }
        }

        $sharedStrings = [];
        if (isset($entries['xl/sharedStrings.xml'])) {
            $ssXml = simplexml_load_string($entries['xl/sharedStrings.xml'], 'SimpleXMLElement', LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);
            if ($ssXml) {
                foreach ($ssXml->si as $si) {
                    if (count($sharedStrings) >= self::MAX_SHARED_STRINGS) {
                        throw new RuntimeException('Jumlah shared strings XLSX melebihi batas keamanan ('.self::MAX_SHARED_STRINGS.').');
                    }
                    $text = '';
                    if (isset($si->t)) {
                        $text = (string) $si->t;
                    } elseif (isset($si->r)) {
                        foreach ($si->r as $run) {
                            $text .= (string) $run->t;
                        }
                    }
                    $sharedStrings[] = $text;
                }
            }
        }

        sort($sheetFiles, SORT_NATURAL);
        $sheetXml = simplexml_load_string($entries[$sheetFiles[0]], 'SimpleXMLElement', LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);
        if (! $sheetXml || ! isset($sheetXml->sheetData)) {
            throw new RuntimeException('Struktur worksheet XLSX tidak valid.');
        }

        $rows = [];
        foreach ($sheetXml->sheetData->row as $rowNode) {
            if (count($rows) > self::MAX_ROWS + 1) {
                throw new RuntimeException('Jumlah baris XLSX melebihi batas maksimum ('.self::MAX_ROWS.').');
            }
            $rowVals = [];
            foreach ($rowNode->c as $cell) {
                if (isset($cell->f)) {
                    throw new RuntimeException('Sel mengandung formula spreadsheet yang tidak diizinkan pada file impor.');
                }
                $ref = (string) ($cell['r'] ?? '');
                $colIndex = self::columnLettersToIndex(preg_replace('/\d+/', '', $ref) ?: '');
                if ($colIndex >= self::MAX_COLS) {
                    throw new RuntimeException('Jumlah kolom XLSX melebihi batas maksimum ('.self::MAX_COLS.').');
                }
                $type = (string) ($cell['t'] ?? '');
                $val = match ($type) {
                    's' => $sharedStrings[(int) ((string) $cell->v)] ?? '',
                    'inlineStr' => (string) ($cell->is->t ?? ''),
                    'b' => ((string) $cell->v) === '1' ? '1' : '0',
                    default => (string) ($cell->v ?? ''),
                };
                while (count($rowVals) < $colIndex) {
                    $rowVals[] = '';
                }
                $rowVals[$colIndex] = $val;
            }
            $rows[] = $rowVals;
        }

        return $rows;
    }

    /**
     * @param  list<string>  $headers
     * @param  list<list<mixed>>  $rows
     * @param  list<int>  $numericIndexes
     */
    private static function buildWorksheetXml(array $headers, array $rows, array $numericIndexes): string
    {
        $xml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><sheetData>';

        $allRows = array_merge([$headers], $rows);
        foreach ($allRows as $rIdx => $row) {
            $rNum = $rIdx + 1;
            $xml .= '<row r="'.$rNum.'">';
            foreach (array_values($row) as $cIdx => $val) {
                $colRef = self::indexToColumnLetters($cIdx).$rNum;
                $isNum = $rIdx > 0 && in_array($cIdx, $numericIndexes, true) && is_numeric($val) && ! preg_match('/^0\d+/', (string) $val);
                if ($isNum) {
                    $xml .= '<c r="'.$colRef.'"><v>'.((string) $val).'</v></c>';
                } else {
                    $safe = htmlspecialchars(self::neutralizeCell($val, false), ENT_XML1 | ENT_QUOTES, 'UTF-8');
                    $xml .= '<c r="'.$colRef.'" t="inlineStr"><is><t>'.$safe.'</t></is></c>';
                }
            }
            $xml .= '</row>';
        }

        return $xml.'</sheetData></worksheet>';
    }

    /**
     * Minimal RFC 1951 ZIP packer (zero ext-zip dependency).
     *
     * @param  array<string, string>  $files
     */
    private static function packZip(array $files): string
    {
        $body = '';
        $centralDir = '';
        $offset = 0;
        $count = 0;

        foreach ($files as $name => $content) {
            $crc = crc32($content);
            $uncompLen = strlen($content);
            $compressed = gzdeflate($content, 6);
            if ($compressed === false) {
                throw new RuntimeException('Gagal mengompresi worksheet XLSX.');
            }
            $compLen = strlen($compressed);
            $nameLen = strlen($name);

            $localHeader = "\x50\x4b\x03\x04".pack('vvvvvVVVvv', 20, 0, 8, 0, 0, $crc, $compLen, $uncompLen, $nameLen, 0).$name;
            $body .= $localHeader.$compressed;

            $centralDir .= "\x50\x4b\x01\x02".pack('vvvvvvVVVvvvvvVV', 20, 20, 0, 8, 0, 0, $crc, $compLen, $uncompLen, $nameLen, 0, 0, 0, 0, 0, $offset).$name;
            $offset += strlen($localHeader) + $compLen;
            $count++;
        }

        $eocd = "\x50\x4b\x05\x06".pack('vvvvVVv', 0, 0, $count, $count, strlen($centralDir), $offset, 0);

        return $body.$centralDir.$eocd;
    }

    /**
     * Safe ZIP unpacker with strict uncompressed size & compression-ratio anti-bomb checks.
     *
     * @return array<string, string>
     */
    private static function unpackZipSafely(string $binary): array
    {
        if (! str_starts_with($binary, "PK\x03\x04")) {
            throw new RuntimeException('Header ZIP XLSX tidak valid.');
        }

        $eocdPos = strrpos($binary, "\x50\x4b\x05\x06");
        if ($eocdPos === false || strlen($binary) - $eocdPos < 22) {
            throw new RuntimeException('Struktur arsip XLSX rusak (EOCD tidak ditemukan).');
        }

        $eocd = unpack('vtotal/VcdSize/VcdOffset', substr($binary, $eocdPos + 10, 10));
        if (! $eocd) {
            throw new RuntimeException('Header direktori pusat XLSX tidak valid.');
        }

        $pos = (int) $eocd['cdOffset'];
        $end = $pos + (int) $eocd['cdSize'];
        $entries = [];
        $totalUncompressed = 0;

        while ($pos < $end && substr($binary, $pos, 4) === "\x50\x4b\x01\x02") {
            $hdr = unpack('vmethod/x4/Vcrc/Vcomp/Vuncomp/vnameLen/vextraLen/vcommentLen/x8/VlocalOffset', substr($binary, $pos + 10, 36));
            if (! $hdr) {
                break;
            }
            $name = substr($binary, $pos + 46, (int) $hdr['nameLen']);
            $pos += 46 + (int) $hdr['nameLen'] + (int) $hdr['extraLen'] + (int) $hdr['commentLen'];

            if (count($entries) >= self::MAX_ZIP_ENTRIES) {
                throw new RuntimeException('Jumlah entri ZIP XLSX melebihi batas keamanan ('.self::MAX_ZIP_ENTRIES.').');
            }
            if (array_key_exists($name, $entries)) {
                throw new RuntimeException("Arsip XLSX mengandung entri duplikat: {$name}");
            }
            if (str_contains($name, '..') || str_starts_with($name, '/')) {
                throw new RuntimeException('Path traversal terdeteksi di dalam arsip XLSX.');
            }

            $compSize = (int) $hdr['comp'];
            $uncompSize = (int) $hdr['uncomp'];
            $totalUncompressed += $uncompSize;
            if ($totalUncompressed > self::MAX_UNCOMPRESSED_BYTES) {
                throw new RuntimeException('Ukuran hasil dekompresi XLSX melebihi batas keamanan (20 MB).');
            }
            if ($compSize > 0 && ($uncompSize / $compSize) > self::MAX_COMPRESSION_RATIO) {
                throw new RuntimeException('Rasio kompresi XLSX tidak wajar (indikasi ZIP bomb).');
            }

            $locOffset = (int) $hdr['localOffset'];
            $loc = unpack('vnameLen/vextraLen', substr($binary, $locOffset + 26, 4));
            if (! $loc) {
                continue;
            }
            $dataOffset = $locOffset + 30 + (int) $loc['nameLen'] + (int) $loc['extraLen'];
            $rawData = substr($binary, $dataOffset, $compSize);

            if ((int) $hdr['method'] === 0) {
                $content = $rawData;
            } elseif ((int) $hdr['method'] === 8) {
                $content = @gzinflate($rawData);
                if ($content === false) {
                    throw new RuntimeException("Gagal mendekompresi komponen XLSX: {$name}");
                }
            } else {
                throw new RuntimeException('Metode kompresi XLSX tidak didukung.');
            }

            if (strlen($content) > self::MAX_UNCOMPRESSED_BYTES) {
                throw new RuntimeException('Ukuran komponen XLSX melebihi batas keamanan.');
            }

            $entries[$name] = $content;
        }

        return $entries;
    }

    private static function indexToColumnLetters(int $idx): string
    {
        $letters = '';
        $n = $idx;
        while ($n >= 0) {
            $letters = chr(65 + ($n % 26)).$letters;
            $n = intdiv($n, 26) - 1;
        }

        return $letters;
    }

    private static function columnLettersToIndex(string $letters): int
    {
        $letters = strtoupper($letters);
        $index = 0;
        for ($i = 0; $i < strlen($letters); $i++) {
            $index = $index * 26 + (ord($letters[$i]) - 64);
        }

        return max(0, $index - 1);
    }
}
