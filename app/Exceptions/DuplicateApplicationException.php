<?php

namespace App\Exceptions;

use RuntimeException;

class DuplicateApplicationException extends RuntimeException
{
    public function __construct()
    {
        parent::__construct('لقد قدّمت طلباً لهذه الوظيفة من قبل.');
    }
}
