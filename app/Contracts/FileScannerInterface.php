<?php

namespace App\Contracts;

use Illuminate\Http\UploadedFile;

interface FileScannerInterface
{
    public function scan(UploadedFile $file): bool;
}
