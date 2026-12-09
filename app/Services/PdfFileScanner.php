<?php

namespace App\Services;

use App\Contracts\FileScannerInterface;
use Illuminate\Http\UploadedFile;

class PdfFileScanner implements FileScannerInterface
{
    private const PDF_MAGIC = '%PDF';

    private const EXECUTABLE_SIGNATURES = [
        "MZ",
        "\x7fELF",
        "#!/bin/sh",
        "#!/bin/bash",
        "<?php",
    ];

    public function scan(UploadedFile $file): bool
    {
        $handle = fopen($file->getRealPath(), 'rb');
        if ($handle === false) {
            return false;
        }

        $header = fread($handle, 1024);
        fclose($handle);

        if ($header === false || ! str_contains($header, self::PDF_MAGIC)) {
            return false;
        }

        foreach (self::EXECUTABLE_SIGNATURES as $signature) {
            if (str_starts_with($header, $signature)) {
                return false;
            }
        }

        $finfo = new \finfo(FILEINFO_MIME_TYPE);
        $mime  = $finfo->file($file->getRealPath());

        return $mime === 'application/pdf';
    }
}
