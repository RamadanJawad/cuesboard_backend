<?php

namespace App\Support\Notifications;

final class NotificationUuid
{
    private const NAMESPACE = '6ba7b810-9dad-11d1-80b4-00c04fd430c8';

    public static function forEvent(string $event, string $transitionKey, int|string $recipientId): string
    {
        $namespace = hex2bin(str_replace('-', '', self::NAMESPACE));
        $name = $event.'|'.$transitionKey.'|'.$recipientId;
        $hash = sha1($namespace.$name, true);
        $hash[6] = chr((ord($hash[6]) & 0x0f) | 0x50);
        $hash[8] = chr((ord($hash[8]) & 0x3f) | 0x80);
        $hex = bin2hex(substr($hash, 0, 16));

        return sprintf('%s-%s-%s-%s-%s', substr($hex, 0, 8), substr($hex, 8, 4), substr($hex, 12, 4), substr($hex, 16, 4), substr($hex, 20, 12));
    }
}
