<?php

namespace App\Support;

final class CompetitionPlayerName
{
    public static function normalize(mixed $name): ?string
    {
        if (! is_string($name) || preg_match('/[\p{Cc}]/u', $name) === 1) {
            return null;
        }

        $normalized = preg_replace('/[\p{Z}\s]+/u', ' ', $name);
        if (! is_string($normalized)) {
            return null;
        }

        return trim($normalized);
    }
}
