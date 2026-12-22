<?php

namespace App\Services\Sop;

use Phar;
use PharData;
use RuntimeException;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Throwable;
use XMLWriter;

final class SopCatalogExport
{
    public function download(iterable $documents): BinaryFileResponse
    {
        $sheetPath = tempnam(sys_get_temp_dir(), 'sop-export-');
        abort_if($sheetPath === false, 500);
        $archivePath = $sheetPath.'.zip';
        try {
            $sheet = new XMLWriter;
            $sheet->openUri($sheetPath);
            $sheet->startDocument('1.0', 'UTF-8');
            $sheet->startElementNs(null, 'worksheet', 'http://schemas.openxmlformats.org/spreadsheetml/2006/main');
            $sheet->startElement('sheetData');
            $this->writeRow($sheet, [__('Judul'), __('Nomor'), __('Organisasi'), __('Revisi'), __('Status'), __('Tanggal efektif'), __('Tanggal peninjauan')]);
            foreach ($documents as $document) {
                $organization = $document->organization_code ?? $document->organization_id;
                $this->writeRow($sheet, [$document->title, $document->number, ($document->organization_name ?? null) ?: (SopQueries::organizationNames()[$organization] ?? $organization), $document->revision, __($document->document_status), $document->effective_date, $document->review_date]);
            }
            $sheet->endElement();
            $sheet->endElement();
            $sheet->endDocument();
            $sheet->flush();
            unset($sheet);

            $archive = new PharData($archivePath, format: Phar::ZIP);
            $archive['[Content_Types].xml'] = '<?xml version="1.0" encoding="UTF-8"?><Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"><Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/><Default Extension="xml" ContentType="application/xml"/><Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/><Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/></Types>';
            $archive['_rels/.rels'] = '<?xml version="1.0" encoding="UTF-8"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/></Relationships>';
            $archive['xl/workbook.xml'] = '<?xml version="1.0" encoding="UTF-8"?><workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"><sheets><sheet name="SOP" sheetId="1" r:id="rId1"/></sheets></workbook>';
            $archive['xl/_rels/workbook.xml.rels'] = '<?xml version="1.0" encoding="UTF-8"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/></Relationships>';
            $archive->addFile($sheetPath, 'xl/worksheets/sheet1.xml');
            unset($archive);
            $this->normalizeZipVersions($archivePath);

            return response()->download($archivePath, 'laporan-sop-'.today()->toDateString().'.xlsx', [
                'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', 'Cache-Control' => 'private, no-store',
            ])->deleteFileAfterSend();
        } catch (Throwable $error) {
            unset($archive);
            if (is_file($archivePath)) {
                unlink($archivePath);
            }
            throw $error;
        } finally {
            unset($sheet);
            unlink($sheetPath);
        }
    }

    private function normalizeZipVersions(string $path): void
    {
        $archive = fopen($path, 'r+b');
        if ($archive === false) {
            throw new RuntimeException('Could not open the Excel archive.');
        }

        try {
            // PharData can write zero ZIP version fields, which Microsoft Excel rejects.
            // Read the end-of-central-directory record of the generated, comment-free ZIP.
            fseek($archive, -22, SEEK_END);
            $footer = fread($archive, 22);
            if (strlen($footer) !== 22 || substr($footer, 0, 4) !== "PK\x05\x06") {
                throw new RuntimeException('Invalid Excel archive directory.');
            }
            $directory = unpack('ventries/Vsize/Voffset', substr($footer, 10, 10));
            $offset = $directory['offset'];

            for ($entry = 0; $entry < $directory['entries']; $entry++) {
                fseek($archive, $offset);
                $header = fread($archive, 46);
                if (strlen($header) !== 46 || substr($header, 0, 4) !== "PK\x01\x02") {
                    throw new RuntimeException('Invalid Excel archive entry.');
                }

                $versions = unpack('vmadeBy/vrequired', substr($header, 4, 4));
                $lengths = unpack('vname/vextra/vcomment', substr($header, 28, 6));
                $localOffset = unpack('Voffset', substr($header, 42, 4))['offset'];

                fseek($archive, $localOffset);
                $localHeader = fread($archive, 6);
                if (strlen($localHeader) !== 6 || substr($localHeader, 0, 4) !== "PK\x03\x04") {
                    throw new RuntimeException('Invalid Excel archive local entry.');
                }
                $localVersion = unpack('vversion', substr($localHeader, 4, 2))['version'];
                $required = max(20, $versions['required'], $localVersion);
                $madeBy = ($versions['madeBy'] & 0xFF00) | max(20, $versions['madeBy'] & 0xFF);

                fseek($archive, $localOffset + 4);
                if (fwrite($archive, pack('v', $required)) !== 2) {
                    throw new RuntimeException('Could not write the Excel archive version.');
                }
                fseek($archive, $offset + 4);
                if (fwrite($archive, pack('vv', $madeBy, $required)) !== 4) {
                    throw new RuntimeException('Could not write the Excel archive directory version.');
                }
                $offset += 46 + $lengths['name'] + $lengths['extra'] + $lengths['comment'];
            }
            if ($offset !== $directory['offset'] + $directory['size']) {
                throw new RuntimeException('Invalid Excel archive directory size.');
            }
        } finally {
            fclose($archive);
        }
    }

    /** @param list<string|int|null> $values */
    private function writeRow(XMLWriter $sheet, array $values): void
    {
        $sheet->startElement('row');
        foreach ($values as $value) {
            $sheet->startElement('c');
            // Inline strings preserve document numbers and prevent formula execution.
            $sheet->writeAttribute('t', 'inlineStr');
            $sheet->startElement('is');
            $sheet->startElement('t');
            $sheet->writeAttribute('xml:space', 'preserve');
            $sheet->text(preg_replace('/[^\x{9}\x{A}\x{D}\x{20}-\x{D7FF}\x{E000}-\x{FFFD}\x{10000}-\x{10FFFF}]/u', '', (string) $value) ?? '');
            $sheet->endElement();
            $sheet->endElement();
            $sheet->endElement();
        }
        $sheet->endElement();
    }
}
