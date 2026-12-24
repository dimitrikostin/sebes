<?php

namespace App\Security;

use SensitiveParameter;

/**
 * Личный ключ доступа: 256 случайных бит в виде строки «sebes_…».
 * Из него выводятся два независимых значения: метка для поиска пользователя и ключ шифрования.
 */
final class AccessKey
{
    private const PREFIX = 'sebes_';

    private function __construct(#[SensitiveParameter] private readonly string $secret) {}

    public static function generate(): self
    {
        return new self(random_bytes(32));
    }

    /**
     * Ключ на базе начального. К нему подмешиваются 32 случайных байта, поэтому
     * начальный ключ, оставшийся в истории команд, сам по себе ничего не открывает.
     */
    public static function fromSeed(#[SensitiveParameter] string $seed): self
    {
        return new self(hash_hkdf('sha256', $seed.random_bytes(32), 32, 'sebes/v1/first-admin'));
    }

    public static function parse(#[SensitiveParameter] string $input): ?self
    {
        $input = preg_replace('/\s+/', '', $input) ?? '';

        if (! preg_match('/^'.self::PREFIX.'([A-Za-z0-9_-]{43})$/', $input, $m)) {
            return null;
        }

        $secret = base64_decode(strtr($m[1], '-_', '+/').'=', true);

        return $secret !== false && strlen($secret) === 32 ? new self($secret) : null;
    }

    public function reveal(): string
    {
        return self::PREFIX.rtrim(strtr(base64_encode($this->secret), '+/', '-_'), '=');
    }

    /** Хранится в базе. Восстановить по ней ключ нельзя. */
    public function lookup(): string
    {
        return bin2hex(hash_hkdf('sha256', $this->secret, 32, 'sebes/v1/lookup'));
    }

    public function encryptionKey(): string
    {
        return hash_hkdf('sha256', $this->secret, 32, 'sebes/v1/wrap');
    }

    public function __debugInfo(): array
    {
        return ['secret' => '***'];
    }
}
