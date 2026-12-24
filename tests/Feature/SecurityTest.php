<?php

namespace Tests\Feature;

use App\Livewire\Board;
use App\Livewire\Login;
use App\Livewire\UserAdmin;
use App\Models\User;
use App\Security\AccessDenied;
use App\Security\AccessKey;
use App\Security\Cipher;
use App\Security\IpList;
use App\Security\Vault;
use App\Services\Ledger;
use App\Services\Users;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use RuntimeException;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class SecurityTest extends TestCase
{
    public function test_database_contains_no_readable_data(): void
    {
        [, $key] = $this->makeUser('Секретный Пётр', ['ips' => ['203.0.113.77']]);
        $ledger = app(Ledger::class);
        $account = $ledger->create('Тайный счёт', 'out', '123.4567');
        $ledger->saveAll(['in' => '987.6543'], [$account->id => '55.5555']);

        $dump = '';
        foreach (['users', 'settings', 'accounts', 'logs', 'log_accounts'] as $table) {
            $this->assertTrue(Schema::hasTable($table));
            $dump .= json_encode(DB::table($table)->get(), JSON_UNESCAPED_UNICODE);
        }

        foreach (['Секретный', 'Главный', 'Тайный', '203.0.113.77', '123.4567', '987.6543', '55.5555',
            $key->reveal(), $this->adminKey->reveal(), 'direction'] as $secret) {
            $this->assertStringNotContainsString($secret, $dump);
        }
    }

    public function test_ciphertext_is_bound_to_its_row(): void
    {
        $ledger = app(Ledger::class);
        $a = $ledger->create('A', 'in', '1');
        $b = $ledger->create('B', 'in', '2');
        DB::table('accounts')->where('id', $a->id)->update(['payload' => DB::table('accounts')->where('id', $b->id)->value('payload')]);

        $this->expectException(RuntimeException::class);
        $ledger->accounts()->first()->name();
    }

    public function test_wrong_key_and_context_fail(): void
    {
        $key = Cipher::randomKey();
        $box = Cipher::seal('x', $key, 'a');
        $this->assertSame('x', Cipher::open($box, $key, 'a'));
        foreach ([[Cipher::randomKey(), 'a'], [$key, 'b']] as [$k, $context]) {
            try {
                Cipher::open($box, $k, $context);
                $this->fail('Расшифровано чужим ключом');
            } catch (RuntimeException) {
                $this->addToAssertionCount(1);
            }
        }
    }

    public function test_first_key_depends_on_more_than_the_seed(): void
    {
        $seed = str_repeat('a', 40);
        $this->assertNotSame(AccessKey::fromSeed($seed)->reveal(), AccessKey::fromSeed($seed)->reveal());
    }

    public function test_pages_require_login(): void
    {
        foreach (['/', '/users', '/trash'] as $url) {
            $this->get($url)->assertRedirect('/login');
        }
        $this->get('/login')->assertOk()->assertDontSee('Забыли')->assertHeader('X-Frame-Options', 'DENY');
        $this->get('/register')->assertNotFound();
    }

    public function test_session_needs_both_server_data_and_cookie(): void
    {
        app(Vault::class)->close();
        Livewire::test(Login::class)->set('key', $this->adminKey->reveal())->call('login')->assertRedirect('/');
        $cookie = collect(app('cookie')->getQueuedCookies())->first(fn ($c) => $c->getName() === Vault::COOKIE && $c->getValue());
        $this->assertTrue($cookie->isHttpOnly());

        // В сессии нет ничего, что открывает данные без cookie.
        $session = app('session.store')->all();
        $this->assertStringNotContainsString($this->adminKey->reveal(), json_encode($session));

        $request = fn (array $cookies, string $ip = '127.0.0.1') => Request::create('/', cookies: $cookies, server: ['REMOTE_ADDR' => $ip]);
        $vault = app(Vault::class);
        $vault->resume($request([Vault::COOKIE => $cookie->getValue()]));
        $this->assertTrue($vault->isAdmin());

        $vault->resume($request([]));
        $this->assertFalse($vault->isOpen());
        $this->assertNull(session('vault'));
    }

    public function test_key_is_not_returned_to_the_browser(): void
    {
        app(Vault::class)->close();
        Livewire::test(Login::class)->set('key', 'sebes_wrong')->call('login')
            ->assertSet('key', '')->assertHasErrors('key');
    }

    public function test_login_is_throttled(): void
    {
        app(Vault::class)->close();
        $page = Livewire::test(Login::class);
        for ($i = 0; $i < 5; $i++) {
            $page->set('key', 'x')->call('login');
        }
        // Даже верный ключ не проходит, пока действует ограничение.
        $page->set('key', $this->adminKey->reveal())->call('login')->assertNoRedirect()->assertSee('Слишком много попыток');
    }

    public function test_ip_binding(): void
    {
        [, $key] = $this->makeUser(data: ['ips' => ['203.0.113.10', '10.1.0.0/16', '2001:db8::1']]);

        foreach (['203.0.113.10', '10.1.200.3', '::ffff:203.0.113.10', '2001:db8::1'] as $ip) {
            $this->assertTrue($this->as($key, $ip)->isOpen());
        }

        try {
            $this->as($key, '203.0.113.11');
            $this->fail('Вход с чужого IP разрешён');
        } catch (AccessDenied $e) {
            $this->assertSame('ip', $e->reason);
            $this->assertStringContainsString('Нет доступа', $e->getMessage());
            $this->assertFalse(app(Vault::class)->isOpen());
        }
    }

    public function test_ip_list_validation(): void
    {
        foreach (['1.2.3.4', '10.0.0.0/8', '::1', '2001:db8::/32'] as $ok) {
            $this->assertTrue(IpList::isValid($ok), $ok);
        }
        foreach (['1.2.3', '1.2.3.4/33', '1.2.3.4/0', '1.2.3.4/x', 'host', '1.2.3.4/'] as $bad) {
            $this->assertFalse(IpList::isValid($bad), $bad);
        }
    }

    public function test_forwarded_header_is_ignored_without_trusted_proxy(): void
    {
        $this->get('/login', ['X-Forwarded-For' => '6.6.6.6']);
        $this->assertSame('127.0.0.1', request()->ip());
    }

    public function test_regular_user_has_no_admin_powers(): void
    {
        [$user, $key] = $this->makeUser();
        $adminId = app(Vault::class)->user()->id;
        $vault = $this->as($key);
        $this->assertFalse($vault->isAdmin());

        // Подмена столбца в базе прав не даёт: нужен сам ключ админов.
        DB::table('users')->where('id', $user->id)->update(['wrapped_amk' => DB::table('users')->where('id', $adminId)->value('wrapped_amk')]);
        try {
            $this->as($key);
            $this->fail('Чужой ключ админа принят');
        } catch (AccessDenied $e) {
            $this->assertSame('corrupt', $e->reason);
        }
    }

    public function test_regular_user_cannot_use_admin_components(): void
    {
        [, $key] = $this->makeUser();
        $this->as($key);
        Livewire::test(UserAdmin::class)->assertForbidden();
        $this->expectException(HttpException::class);
        app(Users::class)->revealKey(User::query()->first()->id);
    }

    public function test_admin_can_reveal_reissue_promote_and_demote(): void
    {
        $users = app(Users::class);
        [$user, $key] = $this->makeUser();
        $this->assertSame($key->reveal(), $users->revealKey($user->id)->reveal());

        $data = $user->data();
        $users->update($user->id, $data, true, '127.0.0.1');
        $this->assertTrue($this->as($key)->isAdmin());

        $this->as($this->adminKey);
        $users->update($user->id, $data, false, '127.0.0.1');
        $this->assertFalse($this->as($key)->isAdmin());

        $this->as($this->adminKey);
        [, $new] = $users->reissueKey($user->id);
        $this->assertTrue($this->as($new)->isOpen());
        $this->expectException(AccessDenied::class);
        $this->as($key);
    }

    public function test_admin_cannot_lock_himself_out(): void
    {
        $users = app(Users::class);
        $me = app(Vault::class)->user();
        foreach ([[$me->data(), false], [[...$me->data(), 'ips' => ['8.8.8.8']], true]] as [$data, $admin]) {
            try {
                $users->update($me->id, $data, $admin, '127.0.0.1');
                $this->fail('Админ потерял доступ');
            } catch (ValidationException) {
                $this->addToAssertionCount(1);
            }
        }
        $this->expectException(HttpException::class);
        $users->delete($me->id);
    }

    public function test_deleted_user_loses_session(): void
    {
        [$user, $key] = $this->makeUser();
        $this->as($key);
        $cookie = collect(app('cookie')->getQueuedCookies())->last(fn ($c) => $c->getName() === Vault::COOKIE);
        DB::table('users')->where('id', $user->id)->delete();
        $request = Request::create('/', cookies: [Vault::COOKIE => $cookie->getValue()]);
        app(Vault::class)->resume($request);
        $this->assertFalse(app(Vault::class)->isOpen());
    }

    public function test_component_refuses_closed_vault(): void
    {
        app(Vault::class)->close();
        Livewire::test(Board::class)->assertForbidden();
    }
}
