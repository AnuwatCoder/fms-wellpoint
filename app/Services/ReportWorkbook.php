<?php

namespace App\Services;

use RuntimeException;
use Symfony\Component\HttpFoundation\StreamedResponse;
use XMLWriter;
use ZipArchive;

final class ReportWorkbook
{
    private const SHEET_NS = 'http://schemas.openxmlformats.org/spreadsheetml/2006/main';

    private const REL_NS = 'http://schemas.openxmlformats.org/officeDocument/2006/relationships';

    /**
     * @param  array<string,string>  $columns
     * @param  iterable<\stdClass>  $rows
     */
    public function download(array $columns, iterable $rows, string $name): StreamedResponse
    {
        return response()->streamDownload(function () use ($columns, $rows): void {
            $sheet = tmpfile();
            $book = tmpfile();
            if (! $sheet || ! $book) {
                throw new RuntimeException('Cannot create report files.');
            }
            try {
                $path = stream_get_meta_data($sheet)['uri'] ?? throw new RuntimeException('Missing worksheet path.');
                $bookPath = stream_get_meta_data($book)['uri'] ?? throw new RuntimeException('Missing workbook path.');
                $xml = new XMLWriter;
                $xml->openUri($path);
                $xml->startDocument('1.0', 'UTF-8');
                $xml->startElementNS(null, 'worksheet', self::SHEET_NS);
                $xml->startElement('cols');
                $xml->startElement('col');
                $xml->writeAttribute('min', '1');
                $xml->writeAttribute('max', (string) count($columns));
                $xml->writeAttribute('width', '26');
                $xml->writeAttribute('customWidth', '1');
                $xml->endElement();
                $xml->endElement();
                $xml->startElement('sheetData');
                $this->row($xml, array_values($columns));
                foreach ($rows as $row) {
                    $cells = [];
                    foreach (array_keys($columns) as $key) {
                        $cells[] = in_array($key, ['member', 'department'], true) ? (string) $row->$key : (int) $row->$key;
                    }
                    $this->row($xml, $cells);
                }
                $xml->endDocument();
                $xml->flush();
                $zip = new ZipArchive;
                if ($zip->open($bookPath, ZipArchive::OVERWRITE) !== true) {
                    throw new RuntimeException('Cannot open workbook.');
                }
                $zip->addFromString('[Content_Types].xml', '<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">
                    <Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>
                    <Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>
                    <Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>
                    </Types>');
                $zip->addFromString('_rels/.rels', $this->relationship('officeDocument', 'xl/workbook.xml'));
                $zip->addFromString('xl/workbook.xml', '<workbook xmlns="'.self::SHEET_NS.'" xmlns:r="'.self::REL_NS.'"><sheets><sheet name="WellPoint" sheetId="1" r:id="rId1"/></sheets></workbook>');
                $zip->addFromString('xl/_rels/workbook.xml.rels', $this->relationship('worksheet', 'worksheets/sheet1.xml'));
                $zip->addFile($path, 'xl/worksheets/sheet1.xml');
                if (! $zip->close()) {
                    throw new RuntimeException('Cannot save workbook.');
                }
                readfile($bookPath);
            } finally {
                fclose($book);
                fclose($sheet);
            }
        }, $name, ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet']);
    }

    private function relationship(string $type, string $target): string
    {
        return '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="'.self::REL_NS.'/'.$type.'" Target="'.$target.'"/></Relationships>';
    }

    /** @param list<string|int> $values */
    private function row(XMLWriter $xml, array $values): void
    {
        $xml->startElement('row');
        foreach ($values as $value) {
            $xml->startElement('c');
            if (is_int($value)) {
                $xml->writeElement('v', (string) $value);
            } else {
                $xml->writeAttribute('t', 'inlineStr');
                $xml->startElement('is');
                $xml->writeElement('t', $value);
                $xml->endElement();
            }
            $xml->endElement();
        }
        $xml->endElement();
    }
}
