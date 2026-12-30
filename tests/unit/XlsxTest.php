<?php
use PHPUnit\Framework\TestCase;
use WorkforceOne\Support\Xlsx;

final class XlsxTest extends TestCase
{
    public function testWrittenWorkbookReadsBack(): void
    {
        if (!Xlsx::available()) $this->markTestSkipped('ZipArchive');
        $data = Xlsx::write([['Managers', ['Employee ID', 'Name', 'Manager ID'], [[1, 'أحمد سمير', ''], [22, '=HYPERLINK("x")', 1]]], ['Help', ['How'], [['Line']]]]);
        $f = tempnam(sys_get_temp_dir(), 'x');
        file_put_contents($f, $data);
        $rows = Xlsx::read($f);
        @unlink($f);
        $this->assertSame([['Employee ID', 'Name', 'Manager ID'], ['1', 'أحمد سمير', ''], ['22', '=HYPERLINK("x")', '1']], $rows);
    }

    public function testCsvWithSemicolonsAndBom(): void
    {
        $f = tempnam(sys_get_temp_dir(), 'c');
        file_put_contents($f, "\xEF\xBB\xBFDomain name;Manager domain name\r\nnour;'=mona\r\n");
        $this->assertSame([['Domain name', 'Manager domain name'], ['nour', '=mona']], Xlsx::read($f));
        @unlink($f);
    }

    public function testCsvWithBomBeforeAQuotedFirstHeader(): void
    {
        $f = tempnam(sys_get_temp_dir(), 'c');
        file_put_contents($f, "\xEF\xBB\xBF\"Employee ID\",\"Job title\"\r\n\"employee6\",\"Operations Coordinator\"\r\n");
        $this->assertSame([['Employee ID', 'Job title'], ['employee6', 'Operations Coordinator']], Xlsx::read($f));
        file_put_contents($f, "\"Employee ID\",\"Job title\"\r\n\"employee6\",\"Operations Coordinator\"\r\n");
        $this->assertSame([['Employee ID', 'Job title'], ['employee6', 'Operations Coordinator']], Xlsx::read($f), 'the same file without the mark');
        @unlink($f);
    }

    public function testWorkbookWithPrefixedElements(): void
    {
        if (!Xlsx::available()) $this->markTestSkipped('ZipArchive');
        $f = tempnam(sys_get_temp_dir(), 'x');
        $zip = new ZipArchive();
        $zip->open($f, ZipArchive::OVERWRITE);
        $main = 'http://schemas.openxmlformats.org/spreadsheetml/2006/main';
        $zip->addFromString('xl/workbook.xml', '<?xml version="1.0"?><x:workbook xmlns:x="' . $main . '" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"><x:sheets><x:sheet name="S" sheetId="1" r:id="rId1"/></x:sheets></x:workbook>');
        $zip->addFromString('xl/_rels/workbook.xml.rels', '<?xml version="1.0"?><pr:Relationships xmlns:pr="http://schemas.openxmlformats.org/package/2006/relationships"><pr:Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/data.xml"/></pr:Relationships>');
        $zip->addFromString('xl/sharedStrings.xml', '<?xml version="1.0"?><x:sst xmlns:x="' . $main . '"><x:si><x:t>Employee ID</x:t></x:si><x:si><x:t>Job title</x:t></x:si></x:sst>');
        $zip->addFromString('xl/worksheets/data.xml', '<?xml version="1.0"?><x:worksheet xmlns:x="' . $main . '"><x:sheetData><x:row r="1"><x:c r="A1" t="s"><x:v>0</x:v></x:c><x:c r="B1" t="s"><x:v>1</x:v></x:c></x:row><x:row r="2"><x:c r="A2" t="inlineStr"><x:is><x:t>employee6</x:t></x:is></x:c><x:c r="B2" t="inlineStr"><x:is><x:t>Coordinator</x:t></x:is></x:c></x:row></x:sheetData></x:worksheet>');
        $zip->close();
        $rows = Xlsx::read($f);
        @unlink($f);
        $this->assertSame([['Employee ID', 'Job title'], ['employee6', 'Coordinator']], $rows);
    }

    public function testColumns(): void
    {
        $this->assertSame('A', Xlsx::col(1));
        $this->assertSame('Z', Xlsx::col(26));
        $this->assertSame('AA', Xlsx::col(27));
    }

    public function testNotAWorkbook(): void
    {
        if (!Xlsx::available()) $this->markTestSkipped('ZipArchive');
        $f = tempnam(sys_get_temp_dir(), 'z');
        file_put_contents($f, "PK\x03\x04broken");
        $this->assertNull(Xlsx::read($f));
        @unlink($f);
    }

    /** @param array<string,string> $parts */
    private function book(array $parts): string
    {
        $f = (string) tempnam(sys_get_temp_dir(), 'b');
        file_put_contents($f, Xlsx::write([['S', ['A', 'B'], [['x', 'y']]]]));
        $zip = new ZipArchive();
        $zip->open($f);
        foreach ($parts as $name => $xml) $zip->addFromString($name, $xml);
        $zip->close();
        return $f;
    }

    public function testCellsFarAwayDoNotFillTheMemory(): void
    {
        if (!Xlsx::available()) $this->markTestSkipped('ZipArchive');
        $sheet = static function (string $rows): string { return '<?xml version="1.0"?><worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><sheetData>' . $rows . '</sheetData></worksheet>'; };
        $cell = static function (string $ref, string $t): string { return '<c r="' . $ref . '" t="inlineStr"><is><t>' . $t . '</t></is></c>'; };
        $f = $this->book(['xl/worksheets/sheet1.xml' => $sheet('<row r="1">' . $cell('A1', 'Name') . $cell('XFD1', 'far') . '</row><row r="3">' . $cell('A3', 'Ali') . '</row><row r="1048576"><c r="A1048576" s="1"/></row>')]);
        $this->assertSame([['Name'], [], ['Ali']], Xlsx::read($f), 'a format kept down to the last row is no row');
        @unlink($f);
        $f = $this->book(['xl/worksheets/sheet1.xml' => $sheet('<row r="1">' . $cell('A1', 'Name') . '</row><row r="1048576">' . $cell('A1048576', 'Ali') . '</row>')]);
        $this->assertGreaterThan(5000, count((array) Xlsx::read($f)), 'a value far below: every import says too many rows');
        @unlink($f);
    }

    public function testAPartThatUnzipsToTooMuch(): void
    {
        if (!Xlsx::available()) $this->markTestSkipped('ZipArchive');
        $f = $this->book(['xl/sharedStrings.xml' => str_repeat(' ', 2000)]);
        $this->assertNull(Xlsx::read($f, '', 1000));
        @unlink($f);
        $f = $this->book(['xl/workbook.xml' => str_repeat(' ', 6 * 1024 * 1024)]);
        $this->assertNull(Xlsx::read($f));
        @unlink($f);
    }

    public function testASheetToFillIn(): void
    {
        if (!Xlsx::available()) $this->markTestSkipped('ZipArchive');
        $part = static function (string $book, string $name): string {
            $f = (string) tempnam(sys_get_temp_dir(), 'p');
            file_put_contents($f, $book);
            $zip = new ZipArchive();
            $zip->open($f);
            $out = (string) $zip->getFromName($name);
            $zip->close();
            @unlink($f);
            return $out;
        };
        $plain = Xlsx::write([['S', ['A', 'B'], [['x', 1]], [10, 20]]]);
        $this->assertStringContainsString('<col min="1" max="1" width="10" customWidth="1"/>', $part($plain, 'xl/worksheets/sheet1.xml'));
        $this->assertStringContainsString('</sheetData></worksheet>', $part($plain, 'xl/worksheets/sheet1.xml'));
        $this->assertStringContainsString('<cellXfs count="2">', $part($plain, 'xl/styles.xml'), 'without a sheet to fill in, the file is as before');
        $fill = Xlsx::write([['S', ['A', 'B'], [], [10, 20], ['text' => true, 'lists' => [1 => 'Lists!$A$2:$A$3'], 'rows' => 50]], ['Lists', ['L'], [['x'], ['y']]]]);
        $sheet = $part($fill, 'xl/worksheets/sheet1.xml');
        $this->assertStringContainsString('width="10" style="2" customWidth="1"', $sheet);
        $this->assertStringContainsString('<dataValidations count="1"><dataValidation type="list" allowBlank="1" sqref="B2:B51"><formula1>Lists!$A$2:$A$3</formula1></dataValidation></dataValidations></worksheet>', $sheet);
        $this->assertStringNotContainsString('style="2"', $part($fill, 'xl/worksheets/sheet2.xml'));
        $this->assertStringContainsString('<cellXfs count="3">', $part($fill, 'xl/styles.xml'));
    }

    public function testACsvFileFromArabicWindows(): void
    {
        if (!function_exists('iconv')) $this->markTestSkipped('iconv');
        $f = (string) tempnam(sys_get_temp_dir(), 'c');
        file_put_contents($f, iconv('UTF-8', 'WINDOWS-1256', "الاسم;البريد\nأحمد سمير;a@x.test\n"));
        $this->assertSame([['الاسم', 'البريد'], ['أحمد سمير', 'a@x.test']], Xlsx::read($f));
        @unlink($f);
    }
}
