<?php

namespace App\Security;

use App\Models\User;
use Illuminate\Contracts\Session\Session;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Facades\Log;
use RuntimeException;
use SensitiveParameter;
use Throwable;

/**
 * Хранилище, открытое на время одного запроса.
 *
 *   DEK — ключ данных: им зашифровано всё содержимое. Есть у каждого пользователя.
 *   AMK — ключ админов: им зашифрованы ключи доступа. Есть только у админов.
 *
 * В базе оба лежат только завёрнутыми в личный ключ каждого пользователя.
 * Между запросами они хранятся в сессии на сервере, зашифрованные секретом
 * из cookie браузера: ни база, ни файлы сессий, ни cookie поодиночке их не открывают.
 */
final class Vault
{
    public const COOKIE = 'sebes_unlock';

    private const SESSION = 'vault';

    private ?User $user = null;

    private ?string $dek = null;

    private ?string $amk = null;

    // --- состояние ---------------------------------------------------------

    public function isOpen(): bool
    {
        return $this->user !== null && $this->dek !== null;
    }

    public function user(): User
    {
        return $this->user ?? throw new RuntimeException('Хранилище закрыто.');
    }

    /** Права админа следуют из владения ключом AMK, а не из флага в базе. */
    public function isAdmin(): bool
    {
        return $this->isOpen() && $this->amk !== null && $this->user->wrapped_amk !== null;
    }

    public function requireOpen(): void
    {
        abort_unless($this->isOpen(), 403);
    }

    public function requireAdmin(): void
    {
        abort_unless($this->isAdmin(), 403);
    }

    // --- данные ------------------------------------------------------------

    public function seal(array $data, string $context): string
    {
        return Cipher::seal(json_encode($data, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE), $this->dek(), $context);
    }

    public function open(string $sealed, string $context): array
    {
        return json_decode(Cipher::open($sealed, $this->dek(), $context), true, 32, JSON_THROW_ON_ERROR);
    }

    /** Записать пользователю ключ доступа и завернуть в него ключи хранилища. */
    public function bindKey(User $user, AccessKey $key, bool $admin): void
    {
        $user->lookup = $key->lookup();
        $user->wrapped_dek = Cipher::seal($this->dek(), $key->encryptionKey(), "users:{$user->id}:dek");
        $user->wrapped_amk = $admin
            ? Cipher::seal($this->amk(), $key->encryptionKey(), "users:{$user->id}:amk")
            : null;
        $user->sealed_key = Cipher::seal($key->reveal(), $this->amk(), "users:{$user->id}:key");
    }

    public function keyOf(User $user): AccessKey
    {
        return AccessKey::parse(Cipher::open($user->sealed_key, $this->amk(), "users:{$user->id}:key"))
            ?? throw new RuntimeException('Ключ пользователя повреждён.');
    }

    // --- жизненный цикл ----------------------------------------------------

    /** Создать новые ключи хранилища. Только при первом запуске. */
    public function initialize(): void
    {
        if (User::query()->exists()) {
            throw new RuntimeException('Хранилище уже создано.');
        }

        $this->dek = Cipher::randomKey();
        $this->amk = Cipher::randomKey();
    }

    /** @throws AccessDenied */
    public function login(#[SensitiveParameter] string $input, Request $request): void
    {
        $this->forget();
        $key = AccessKey::parse($input);
        $user = $key ? User::query()->where('lookup', $key->lookup())->first() : null;

        if (! $user) {
            $this->audit('отказ: неизвестный ключ', $request);
            throw new AccessDenied('Ключ не подошёл. Проверьте, что он скопирован целиком.', 'key');
        }

        try {
            $this->dek = Cipher::open($user->wrapped_dek, $key->encryptionKey(), "users:{$user->id}:dek");
            $this->amk = $user->wrapped_amk === null
                ? null
                : Cipher::open($user->wrapped_amk, $key->encryptionKey(), "users:{$user->id}:amk");
            $ips = $this->open($user->payload, $user->sealContext())['ips'];
        } catch (Throwable) {
            $this->forget();
            $this->audit('отказ: запись пользователя повреждена', $request, $user);
            throw new AccessDenied('Запись пользователя повреждена. Обратитесь к администратору.', 'corrupt');
        }

        if (! IpList::allows($ips, $request->ip())) {
            $this->forget();
            $this->audit('отказ: IP не разрешён', $request, $user);
            throw new AccessDenied("Нет доступа с IP {$request->ip()}. Обратитесь к администратору.", 'ip');
        }

        $this->user = $user;
        $this->remember();
        $this->audit('вход', $request, $user);
    }

    /** Открыть хранилище по сессии. Пользователь и его IP проверяются на каждом запросе. */
    public function resume(Request $request): void
    {
        $this->forget();
        $session = $this->session();
        $stored = $session->get(self::SESSION);

        if (! is_array($stored)) {
            return;
        }

        try {
            $secret = base64_decode((string) $request->cookie(self::COOKIE), true);
            $user = User::query()->find($stored['user']);
            $expired = now()->timestamp - $stored['since'] > config('sebes.session_hours') * 3600;

            if (! $user || $expired || ! $secret || strlen($secret) !== 32 || ! hash_equals($user->lookup, $stored['lookup'])) {
                $this->close();

                return;
            }

            $keys = json_decode(Cipher::open($stored['box'], $secret, "session:{$user->id}"), true, 4, JSON_THROW_ON_ERROR);
            $this->dek = base64_decode($keys['dek']);
            $this->amk = $keys['amk'] === null ? null : base64_decode($keys['amk']);
            $this->user = $user;
            $ips = $user->data()['ips'];
        } catch (Throwable) {
            $this->close();

            return;
        }

        if (! IpList::allows($ips, $request->ip())) {
            $this->audit('сессия закрыта: IP не разрешён', $request, $user);
            $this->close();
            // Не flash: Livewire сам проходит по перенаправлению, и сообщение пропало бы до показа.
            $session->put('denied', "Нет доступа с IP {$request->ip()}. Обратитесь к администратору.");
        }
    }

    public function close(): void
    {
        $this->forget();
        $this->session()->invalidate();
        $this->session()->regenerateToken();
        Cookie::queue(Cookie::forget(self::COOKIE));
    }

    /** Продолжить текущую сессию после перевыпуска собственного ключа. */
    public function refreshSession(User $user): void
    {
        $this->user = $user;
        $this->remember();
    }

    private function remember(): void
    {
        $secret = random_bytes(32);
        $session = $this->session();
        $session->regenerate(true);
        $session->put(self::SESSION, [
            'user' => $this->user->id,
            'lookup' => $this->user->lookup,
            'since' => now()->timestamp,
            'box' => Cipher::seal(json_encode([
                'dek' => base64_encode($this->dek),
                'amk' => $this->amk === null ? null : base64_encode($this->amk),
            ]), $secret, "session:{$this->user->id}"),
        ]);

        // Cookie живёт до закрытия браузера и недоступна из JavaScript.
        Cookie::queue(Cookie::make(self::COOKIE, base64_encode($secret), 0, httpOnly: true, sameSite: 'strict'));
    }

    private function session(): Session
    {
        return app('session.store');
    }

    private function forget(): void
    {
        $this->user = $this->dek = $this->amk = null;
    }

    private function dek(): string
    {
        return $this->dek ?? throw new RuntimeException('Хранилище закрыто.');
    }

    private function amk(): string
    {
        return $this->amk ?? throw new RuntimeException('Нужны права администратора.');
    }

    /** Имя сюда не попадает: файл журнала не зашифрован. */
    private function audit(string $event, Request $request, ?User $user = null): void
    {
        Log::channel('security')->info($event, ['ip' => $request->ip(), 'user' => $user?->id]);
    }
}
