<?php

namespace Tests\Unit;

use App\Services\PdfFileScanner;
use Illuminate\Http\UploadedFile;
use Tests\TestCase;

class PdfFileScannerTest extends TestCase
{
    private PdfFileScanner $scanner;
    private string $validPdf;

    protected function setUp(): void
    {
        parent::setUp();
        $this->scanner  = new PdfFileScanner();
        $this->validPdf = "%PDF-1.4\n1 0 obj\n<< /Type /Catalog /Pages 2 0 R >>\nendobj\n%%EOF\n";
    }

    private function fileWithContent(string $content, string $name = 'test.pdf'): UploadedFile
    {
        return UploadedFile::fake()->createWithContent($name, $content);
    }

    public function test_valid_pdf_passes_scan(): void
    {
        $file = $this->fileWithContent($this->validPdf);
        $this->assertTrue($this->scanner->scan($file));
    }

    public function test_rejects_content_without_pdf_magic(): void
    {
        $file = $this->fileWithContent('This is plain text with no PDF header');
        $this->assertFalse($this->scanner->scan($file));
    }

    public function test_rejects_mz_pe_executable(): void
    {
        $file = $this->fileWithContent("MZ\x90\x00" . str_repeat('A', 200));
        $this->assertFalse($this->scanner->scan($file));
    }

    public function test_rejects_elf_executable(): void
    {
        $file = $this->fileWithContent("\x7fELF" . str_repeat('A', 200));
        $this->assertFalse($this->scanner->scan($file));
    }

    public function test_rejects_sh_shebang(): void
    {
        $file = $this->fileWithContent("#!/bin/sh\necho hello");
        $this->assertFalse($this->scanner->scan($file));
    }

    public function test_rejects_bash_shebang(): void
    {
        $file = $this->fileWithContent("#!/bin/bash\necho hello");
        $this->assertFalse($this->scanner->scan($file));
    }

    public function test_rejects_php_opening_tag(): void
    {
        $file = $this->fileWithContent("<?php\necho 'hello';");
        $this->assertFalse($this->scanner->scan($file));
    }

    public function test_empty_file_is_rejected(): void
    {
        $file = $this->fileWithContent('');
        $this->assertFalse($this->scanner->scan($file));
    }
}
