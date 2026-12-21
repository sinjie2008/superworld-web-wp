<?php
declare(strict_types=1);

namespace Superworld\Core\Forms;

/** Small, streaming OOXML writer. Only application-owned integers become numeric cells. */
final class Workbook
{
    private const MAIN = 'http://schemas.openxmlformats.org/spreadsheetml/2006/main';
    private const REL = 'http://schemas.openxmlformats.org/officeDocument/2006/relationships';
    private const PACKAGE = 'http://schemas.openxmlformats.org/package/2006/relationships';
    private const MIME = 'application/vnd.openxmlformats-officedocument.spreadsheetml.';

    /** @param array<string, array{array, iterable}> $sheets */
    public function write(array $sheets): mixed
    {
        if (!class_exists(\ZipArchive::class)) throw new \RuntimeException('ZIP extension unavailable.');
        $zip = new \ZipArchive();
        $paths = [];
        $open = false;
        try {
            $archive = $paths[] = self::temporary();
            $open = $zip->open($archive, \ZipArchive::OVERWRITE) === true;
            if (!$open) throw new \RuntimeException('Workbook unavailable.');
            $types = '<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
                . '<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
                . '<Default Extension="xml" ContentType="application/xml"/>'
                . '<Override PartName="/xl/workbook.xml" ContentType="' . self::MIME . 'sheet.main+xml"/>'
                . '<Override PartName="/xl/styles.xml" ContentType="' . self::MIME . 'styles+xml"/>';
            $book = '<workbook xmlns="' . self::MAIN . '" xmlns:r="' . self::REL . '"><sheets>';
            $rels = '<Relationships xmlns="' . self::PACKAGE . '">';
            $this->add($zip, '_rels/.rels', $rels . '<Relationship Id="rId1" Type="' . self::REL . '/officeDocument" Target="xl/workbook.xml"/></Relationships>');
            $i = 0;
            foreach ($sheets as $title => [$headers, $rows]) {
                $i++;
                $name = "worksheets/sheet$i.xml";
                $path = $paths[] = self::temporary();
                self::sheet($path, $headers, $rows);
                if (!$zip->addFile($path, 'xl/' . $name)) throw new \RuntimeException('Sheet unavailable.');
                $types .= '<Override PartName="/xl/' . $name . '" ContentType="' . self::MIME . 'worksheet+xml"/>';
                $book .= '<sheet name="' . self::xml($title) . '" sheetId="' . $i . '" r:id="rId' . $i . '"/>';
                $rels .= '<Relationship Id="rId' . $i . '" Type="' . self::REL . '/worksheet" Target="' . $name . '"/>';
            }
            $rels .= '<Relationship Id="styles" Type="' . self::REL . '/styles" Target="styles.xml"/>';
            $this->add($zip, '[Content_Types].xml', $types . '</Types>');
            $this->add($zip, 'xl/_rels/workbook.xml.rels', $rels . '</Relationships>');
            $this->add($zip, 'xl/workbook.xml', $book . '</sheets></workbook>');
            $this->add($zip, 'xl/styles.xml', '<styleSheet xmlns="' . self::MAIN . '">
                <fonts count="2"><font><sz val="11"/><name val="Calibri"/></font><font><b/><color rgb="FFFFFFFF"/><sz val="11"/><name val="Calibri"/></font></fonts>
                <fills count="3"><fill><patternFill patternType="none"/></fill><fill><patternFill patternType="gray125"/></fill><fill><patternFill patternType="solid"><fgColor rgb="FF135E96"/><bgColor indexed="64"/></patternFill></fill></fills>
                <borders count="1"><border><left/><right/><top/><bottom/><diagonal/></border></borders>
                <cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs>
                <cellXfs count="3">
                    <xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/>
                    <xf numFmtId="0" fontId="1" fillId="2" borderId="0" xfId="0" applyFill="1" applyFont="1" applyAlignment="1"><alignment vertical="center" wrapText="1"/></xf>
                    <xf numFmtId="49" fontId="0" fillId="0" borderId="0" xfId="0" applyNumberFormat="1" applyAlignment="1"><alignment vertical="top" wrapText="1"/></xf>
                </cellXfs>
                <cellStyles count="1"><cellStyle name="Normal" xfId="0" builtinId="0"/></cellStyles>
            </styleSheet>');
            $open = false;
            if (!$zip->close()) throw new \RuntimeException('Workbook finalization failed.');
            $out = tmpfile();
            $file = fopen($archive, 'rb');
            if (!$out || !$file || stream_copy_to_stream($file, $out) !== filesize($archive)) {
                throw new \RuntimeException('Workbook read failed.');
            }
            fclose($file);
            rewind($out);
            return $out;
        } finally {
            if ($open) $zip->close();
            foreach ($paths as $path) if (is_file($path)) unlink($path);
        }
    }

    private static function temporary(): string
    {
        $path = tempnam(sys_get_temp_dir(), 'swf');
        if (!$path) throw new \RuntimeException('Temporary file unavailable.');
        return $path;
    }

    private function add(\ZipArchive $zip, string $name, string $xml): void
    {
        if (!$zip->addFromString($name, $xml)) throw new \RuntimeException('Workbook write failed.');
    }

    private static function xml(string $value): string
    {
        $value = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x{FFFE}\x{FFFF}]/u', '', $value);
        $value = preg_replace('/_(?=x[0-9a-f]{4}_)/i', '_x005F_', $value);
        $escaped = htmlspecialchars($value, ENT_XML1 | ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        return str_replace("\r", '&#13;', $escaped);
    }

    private static function column(int $index): string
    {
        $letters = '';
        while ($index > 0) {
            $index--;
            $letters = chr(65 + $index % 26) . $letters;
            $index = intdiv($index, 26);
        }
        return $letters;
    }

    private static function sheet(string $path, array $headers, iterable $rows): void
    {
        if (count($headers) > 16384) throw new \RuntimeException('Excel column limit exceeded.');
        $stream = fopen($path, 'wb');
        if (!$stream) throw new \RuntimeException('Sheet stream unavailable.');
        $write = static function (string $xml) use ($stream): void {
            if (fwrite($stream, $xml) !== strlen($xml)) throw new \RuntimeException('Sheet write failed.');
        };
        try {
            $write('<worksheet xmlns="' . self::MAIN . '"><sheetViews><sheetView workbookViewId="0">'
                . '<pane ySplit="1" topLeftCell="A2" activePane="bottomLeft" state="frozen"/></sheetView></sheetViews><cols>');
            foreach ($headers as $i => $header) {
                $width = preg_match('/remarks|details|information|history|description|request|category|attachments/i', $header)
                    ? 46 : max(18, min(36, mb_strlen($header) + 6));
                $write('<col min="' . ($i + 1) . '" max="' . ($i + 1) . '" width="' . $width . '" customWidth="1"/>');
            }
            $write('</cols><sheetData>');
            $write(self::row(1, $headers));
            $number = 1;
            foreach ($rows as $row) {
                if (++$number > 1048576) throw new \RuntimeException('Excel row limit exceeded.');
                $write(self::row($number, array_values($row)));
            }
            $write('</sheetData><autoFilter ref="A1:' . self::column(count($headers)) . $number . '"/></worksheet>');
        } finally {
            fclose($stream);
        }
    }

    private static function row(int $number, array $cells): string
    {
        $xml = '<row r="' . $number . '"' . ($number === 1 ? ' ht="32" customHeight="1"' : '') . '>';
        foreach ($cells as $i => $value) {
            if ($value === '') continue;
            $xml .= '<c r="' . self::column($i + 1) . $number . '"';
            $xml .= is_int($value) ? ' t="n"><v>' . $value . '</v></c>'
                : ' s="' . ($number === 1 ? 1 : 2) . '" t="inlineStr"><is><t xml:space="preserve">'
                    . self::xml((string) $value) . '</t></is></c>';
        }
        return $xml . '</row>';
    }
}
