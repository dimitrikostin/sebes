<?php

namespace App\Services;

use App\Models\Setting;
use App\Models\User;
use App\Security\AccessKey;
use App\Security\IpList;
use App\Security\Vault;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use SensitiveParameter;

final class Users
{
    public function __construct(private readonly Vault $vault, private readonly Journal $journal) {}

    /** Первый запуск: ключи хранилища, нулевые себесы и первый админ. */
    public function bootstrap(string $name, #[SensitiveParameter] string $seed, array $ips = []): AccessKey
    {
        $data = $this->valid(['name' => $name, 'ips' => $ips, 'all_accounts' => true, 'account_ids' => [], 'see_log' => true]);

        return DB::transaction(function () use ($data, $seed) {
            $this->vault->initialize();
            $key = AccessKey::fromSeed($seed);
            $this->store(new User, $data, $key, admin: true);

            $costs = new Setting;
            $costs->id = 'costs';
            $costs->put(['in' => '0', 'out' => '0'])->save();

            return $key;
        });
    }

    /** @return Collection<int, User> */
    public function all(): Collection
    {
        $this->vault->requireAdmin();

        return User::query()->orderBy('id')->get();
    }

    public function find(string $id): User
    {
        $this->vault->requireAdmin();

        return User::query()->findOrFail($id);
    }

    /** @return array{User, AccessKey} */
    public function create(array $data, bool $admin): array
    {
        $this->vault->requireAdmin();
        $data = $this->valid($data);

        return DB::transaction(function () use ($data, $admin) {
            $key = AccessKey::generate();
            $user = $this->store(new User, $data, $key, $admin);
            $this->journal->write('user.created', ['target' => $user->name(), 'admin' => $admin]);

            return [$user, $key];
        });
    }

    public function update(string $id, array $data, bool $admin, ?string $currentIp): void
    {
        $this->vault->requireAdmin();
        $data = $this->valid($data);

        if ($id === $this->vault->user()->id) {
            if (! $admin) {
                throw ValidationException::withMessages(['admin' => 'Нельзя снять права админа с самого себя.']);
            }
            if (! IpList::allows($data['ips'], $currentIp)) {
                throw ValidationException::withMessages(['ips' => "В списке нет вашего текущего IP $currentIp, вы потеряете доступ."]);
            }
        }

        DB::transaction(function () use ($id, $data, $admin) {
            $user = $this->locked($id);
            $wasAdmin = $user->hasAdminKey();

            if ($wasAdmin !== $admin) {
                // Ключ доступа остаётся прежним, меняется только набор завёрнутых в него ключей.
                $this->vault->bindKey($user, $this->vault->keyOf($user), $admin);
            }

            $old = $user->name();
            $user->put($data)->save();
            $this->journal->write('user.updated', [
                'target' => $user->name(),
                'was' => $old === $user->name() ? null : $old,
                'admin' => $wasAdmin === $admin ? null : $admin,
            ]);
        });
    }

    public function revealKey(string $id): AccessKey
    {
        $user = $this->find($id);
        $key = $this->vault->keyOf($user);
        $this->journal->write('user.key_viewed', ['target' => $user->name()]);

        return $key;
    }

    /** Старый ключ перестаёт работать сразу, открытые сессии закрываются. */
    public function reissueKey(string $id): array
    {
        $this->vault->requireAdmin();

        return DB::transaction(function () use ($id) {
            $user = $this->locked($id);
            $key = AccessKey::generate();
            $this->vault->bindKey($user, $key, $user->hasAdminKey());
            $user->save();
            $this->journal->write('user.key_reissued', ['target' => $user->name()]);

            return [$user, $key];
        });
    }

    public function delete(string $id): void
    {
        $this->vault->requireAdmin();
        abort_if($id === $this->vault->user()->id, 403);

        DB::transaction(function () use ($id) {
            $user = $this->locked($id);
            $name = $user->name();
            $user->delete();
            $this->journal->write('user.deleted', ['target' => $name]);
        });
    }

    /**
     * Блокируем всех пользователей и заново проверяем права автора: так два админа
     * не могут одновременно снять права друг с друга и оставить систему без админа.
     */
    private function locked(string $id): User
    {
        $users = User::query()->orderBy('id')->lockForUpdate()->get()->keyBy('id');
        abort_unless($users->get($this->vault->user()->id)?->hasAdminKey() ?? false, 403);

        return $users->get($id) ?? abort(404);
    }

    private function store(User $user, array $data, AccessKey $key, bool $admin): User
    {
        $user->id = $user->newUniqueId();
        $this->vault->bindKey($user, $key, $admin);
        $user->put($data)->save();

        return $user;
    }

    private function valid(array $data): array
    {
        $name = trim($data['name']);

        if ($name === '' || mb_strlen($name) > 80) {
            throw ValidationException::withMessages(['name' => 'Введите имя, до 80 символов.']);
        }
        foreach ($data['ips'] as $ip) {
            if (! IpList::isValid($ip)) {
                throw ValidationException::withMessages(['ips' => "«{$ip}» не похоже на IP-адрес или подсеть."]);
            }
        }

        return [
            'name' => $name,
            'ips' => array_values($data['ips']),
            'all_accounts' => (bool) $data['all_accounts'],
            'account_ids' => array_values(array_filter($data['account_ids'], 'is_string')),
            'see_log' => (bool) $data['see_log'],
        ];
    }
}
