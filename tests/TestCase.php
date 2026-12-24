<?php

namespace Tests;

use App\Models\User;
use App\Security\AccessKey;
use App\Security\Vault;
use App\Services\Users;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Http\Request;

abstract class TestCase extends BaseTestCase
{
    use RefreshDatabase;

    protected AccessKey $adminKey;

    protected function setUp(): void
    {
        parent::setUp();
        $this->adminKey = app(Users::class)->bootstrap('Главный', str_repeat('s', 40));
        $this->as($this->adminKey);
    }

    /** Войти ключом и открыть хранилище в текущем процессе. */
    protected function as(AccessKey $key, string $ip = '127.0.0.1'): Vault
    {
        $request = Request::create('/', server: ['REMOTE_ADDR' => $ip]);
        app(Vault::class)->login($key->reveal(), $request);

        return app(Vault::class);
    }

    /** @return array{User, AccessKey} */
    protected function makeUser(string $name = 'Оператор', array $data = [], bool $admin = false): array
    {
        return app(Users::class)->create([
            'name' => $name, 'ips' => [], 'all_accounts' => true, 'account_ids' => [], 'see_log' => true, ...$data,
        ], $admin);
    }
}
