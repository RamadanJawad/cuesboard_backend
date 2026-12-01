<?php


namespace App\Exceptions;

use Exception;
use Throwable;

class NotAcceptableException extends Exception
{
    public function __construct($message = "verify your account", $code = 406, Throwable $previous = null)
    {
        parent::__construct($message, $code, $previous);
    }
}
