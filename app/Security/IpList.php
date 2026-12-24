<?php

namespace App\Security;

use Symfony\Component\HttpFoundation\IpUtils;

final class IpList
{
    /** @return list<string> */
    public static function parse(string $text): array
    {
        $lines = array_map('trim', preg_split('/\R/', $text) ?: []);

        return array_values(array_unique(array_filter($lines, fn ($line) => $line !== '')));
    }

    /** Точный IPv4/IPv6 или подсеть в виде 10.0.0.0/24. */
    public static function isValid(string $entry): bool
    {
        [$ip, $mask] = array_pad(explode('/', $entry, 2), 2, null);

        if (filter_var($ip, FILTER_VALIDATE_IP) === false) {
            return false;
        }

        $max = str_contains($ip, ':') ? 128 : 32;

        return $mask === null || (ctype_digit($mask) && (int) $mask >= 1 && (int) $mask <= $max);
    }

    /** Пустой список означает «с любого IP». */
    public static function allows(array $list, ?string $ip): bool
    {
        if ($list === []) {
            return true;
        }

        // Сервер, слушающий IPv6, отдаёт IPv4-клиентов как ::ffff:1.2.3.4
        $ip = preg_replace('/^::ffff:(?=\d+\.)/i', '', (string) $ip);

        return $ip !== '' && IpUtils::checkIp($ip, $list);
    }
}
