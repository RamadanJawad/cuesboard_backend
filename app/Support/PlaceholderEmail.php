<?php

namespace App\Support;

final class PlaceholderEmail
{
    public const DOMAIN = 'placeholder.cuearena.invalid';

    public static function isReserved(mixed $email): bool
    {
        return is_string($email)
            && str_ends_with(mb_strtolower(trim($email)), '@'.self::DOMAIN);
    }
}
