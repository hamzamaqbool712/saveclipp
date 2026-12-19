<?php

namespace App\Services;

use Illuminate\Http\UploadedFile;
use RuntimeException;
use SimpleXMLElement;
use ZipArchive;

class PlatformSpreadsheetService
{
    /** @var list<string> */
    public const HEADERS = ['name', 'domain', 'website_url', 'category', 'extractor_key', 'domain_aliases', 'logo_asset', 'enabled', 'public_visible', 'featured', 'display_order', 'description'];

    /** @return array{headers: list<string>, rows: list<array<string, string>>} */
    public function read(UploadedFile $file): array
    {
        $extension = strtolower($file->getClientOriginalExtension());

        return match ($extension) {
            'csv', 'txt' => $this->readCsv($file->getRealPath()),
            'xlsx' => $this->readXlsx($file->getRealPath()),
            default => throw new RuntimeException('Only CSV and XLSX files are supported.'),
        };
    }

    /** @param iterable<array<string, mixed>> $rows */
    public function csv(iterable $rows): string
    {
        $handle = fopen('php://temp', 'w+');
        fputcsv($handle, self::HEADERS);
        foreach ($rows as $row) {
            fputcsv($handle, array_map(fn ($header) => $this->safeCell($row[$header] ?? ''), self::HEADERS));
        }
        rewind($handle);
        $contents = stream_get_contents($handle) ?: '';
        fclose($handle);

        return $contents;
    }

    /** @param iterable<array<string, mixed>> $rows */
    public function xlsx(iterable $rows): string
    {
        if (! class_exists(ZipArchive::class)) {
            throw new RuntimeException('XLSX export is not available on this server. Use CSV or enable PHP ZipArchive.');
        }
        $allRows = [self::HEADERS];
        foreach ($rows as $row) {
            $allRows[] = array_map(fn ($header) => $this->safeCell($row[$header] ?? ''), self::HEADERS);
        }
        $cells = '';
        foreach ($allRows as $rowNumber => $row) {
            $cells .= '<row r="'.($rowNumber + 1).'">';
            foreach (array_values($row) as $column => $value) {
                $reference = $this->excelColumn($column + 1).($rowNumber + 1);
                $escaped = htmlspecialchars((string) $value, ENT_XML1 | ENT_QUOTES, 'UTF-8');
                $cells .= '<c r="'.$reference.'" t="inlineStr"><is><t>'.$escaped.'</t></is></c>';
            }
            $cells .= '</row>';
        }
        $sheet = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><sheetData>'.$cells.'</sheetData></worksheet>';
        $workbook = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"><sheets><sheet name="Platforms" sheetId="1" r:id="rId1"/></sheets></workbook>';
        $contentTypes = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"><Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/><Default Extension="xml" ContentType="application/xml"/><Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/><Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/></Types>';
        $rootRelationships = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/></Relationships>';
        $workbookRelationships = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/></Relationships>';
        $path = tempnam(sys_get_temp_dir(), 'viddownloader-xlsx-');
        $zip = new ZipArchive;
        $zip->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE);
        $zip->addFromString('[Content_Types].xml', $contentTypes);
        $zip->addFromString('_rels/.rels', $rootRelationships);
        $zip->addFromString('xl/workbook.xml', $workbook);
        $zip->addFromString('xl/_rels/workbook.xml.rels', $workbookRelationships);
        $zip->addFromString('xl/worksheets/sheet1.xml', $sheet);
        $zip->close();
        $contents = file_get_contents($path) ?: '';
        unlink($path);

        return $contents;
    }

    private function readCsv(string $path): array
    {
        $handle = fopen($path, 'rb');
        if (! $handle) {
            throw new RuntimeException('The uploaded spreadsheet could not be read.');
        }
        $headers = array_map(fn ($value) => strtolower(trim((string) $value)), fgetcsv($handle) ?: []);
        $rows = [];
        while (($values = fgetcsv($handle)) !== false) {
            if (count(array_filter($values, fn ($value) => trim((string) $value) !== '')) === 0) {
                continue;
            }
            $rows[] = array_combine($headers, array_pad($values, count($headers), '')) ?: [];
        }
        fclose($handle);

        return ['headers' => $headers, 'rows' => $rows];
    }

    private function readXlsx(string $path): array
    {
        if (! class_exists(ZipArchive::class)) {
            throw new RuntimeException('XLSX support is not available on this server. Use CSV or enable PHP ZipArchive.');
        }
        $zip = new ZipArchive;
        if ($zip->open($path) !== true) {
            throw new RuntimeException('The uploaded XLSX file is invalid.');
        }
        $shared = [];
        if (($xml = $zip->getFromName('xl/sharedStrings.xml')) !== false) {
            $sharedXml = simplexml_load_string($xml, SimpleXMLElement::class, LIBXML_NONET | LIBXML_NOCDATA);
            foreach ($sharedXml?->si ?? [] as $item) {
                $shared[] = trim(implode('', array_map('strval', iterator_to_array($item->xpath('.//t') ?: []))));
            }
        }
        $sheet = $zip->getFromName('xl/worksheets/sheet1.xml');
        $zip->close();
        if ($sheet === false) {
            throw new RuntimeException('The XLSX file does not contain a readable first worksheet.');
        }
        $sheetXml = simplexml_load_string($sheet, SimpleXMLElement::class, LIBXML_NONET | LIBXML_NOCDATA);
        $rawRows = [];
        foreach ($sheetXml?->sheetData?->row ?? [] as $row) {
            $values = [];
            foreach ($row->c ?? [] as $cell) {
                if (isset($cell->f)) {
                    throw new RuntimeException('Formula cells are not accepted in imports. Export values only and try again.');
                }
                $reference = (string) ($cell['r'] ?? 'A1');
                preg_match('/^[A-Z]+/', $reference, $match);
                $column = $this->columnNumber($match[0] ?? 'A');
                $value = (string) ($cell->v ?? $cell->is->t ?? '');
                if ((string) ($cell['t'] ?? '') === 's') {
                    $value = $shared[(int) $value] ?? '';
                }
                $values[$column] = $value;
            }
            $rawRows[] = $values;
        }
        $headers = array_map(fn ($value) => strtolower(trim((string) $value)), $rawRows[0] ?? []);
        $rows = [];
        foreach (array_slice($rawRows, 1) as $values) {
            $rows[] = array_combine($headers, array_map(fn ($index) => $values[$index] ?? '', array_keys($headers))) ?: [];
        }

        return ['headers' => $headers, 'rows' => $rows];
    }

    private function columnNumber(string $letters): int
    {
        $number = 0;
        foreach (str_split($letters) as $letter) {
            $number = ($number * 26) + ord($letter) - 64;
        }

        return max(1, $number);
    }

    private function excelColumn(int $number): string
    {
        $letters = '';
        while ($number > 0) {
            $remainder = ($number - 1) % 26;
            $letters = chr(65 + $remainder).$letters;
            $number = intdiv($number - 1, 26);
        }

        return $letters;
    }

    private function safeCell(mixed $value): string
    {
        $value = (string) (is_array($value) ? implode('|', $value) : $value);

        return preg_match('/^[=+\-@]/', $value) ? "'".$value : $value;
    }
}
