<?php

namespace App\Security;

use RuntimeException;
use SensitiveParameter;

/**
 * XChaCha20-Poly1305 (libsodium): шифрование с проверкой подлинности.
 *
 * $context привязывает шифротекст к месту хранения (таблица, id, столбец),
 * поэтому его нельзя незаметно переставить в другую строку базы.
 */
final class Cipher
{
    private const VERSION = 'v1.';

    private const PAD_BLOCK = 64;

    public static function randomKey(): string
    {
        return random_bytes(SODIUM_CRYPTO_AEAD_XCHACHA20POLY1305_IETF_KEYBYTES);
    }

    public static function seal(#[SensitiveParameter] string $plain, #[SensitiveParameter] string $key, string $context): string
    {
        $nonce = random_bytes(SODIUM_CRYPTO_AEAD_XCHACHA20POLY1305_IETF_NPUBBYTES);
        // Дополнение до кратной длины скрывает точный размер значения.
        $padded = sodium_pad($plain, self::PAD_BLOCK);

        return self::VERSION.base64_encode(
            $nonce.sodium_crypto_aead_xchacha20poly1305_ietf_encrypt($padded, self::VERSION.$context, $nonce, $key)
        );
    }

    public static function open(string $sealed, #[SensitiveParameter] string $key, string $context): string
    {
        $raw = str_starts_with($sealed, self::VERSION)
            ? base64_decode(substr($sealed, strlen(self::VERSION)), true)
            : false;
        $size = SODIUM_CRYPTO_AEAD_XCHACHA20POLY1305_IETF_NPUBBYTES;

        $plain = $raw === false || strlen($raw) <= $size
            ? false
            : sodium_crypto_aead_xchacha20poly1305_ietf_decrypt(
                substr($raw, $size), self::VERSION.$context, substr($raw, 0, $size), $key
            );

        if ($plain === false) {
            throw new RuntimeException('Не удалось расшифровать данные: неверный ключ или запись изменена.');
        }

        return sodium_unpad($plain, self::PAD_BLOCK);
    }
}
