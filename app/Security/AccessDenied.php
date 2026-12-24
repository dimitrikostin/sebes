<?php

namespace App\Security;

use Exception;

/** Отказ во входе. Текст исключения показывается человеку на форме. */
final class AccessDenied extends Exception
{
    public function __construct(string $message, public readonly string $reason)
    {
        parent::__construct($message);
    }
}
