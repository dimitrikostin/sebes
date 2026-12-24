<?php

namespace Tests\Feature;

use App\Livewire\ActivityLog;
use App\Livewire\Board;
use App\Livewire\Trash;
use App\Models\Account;
use App\Models\LogEntry;
use App\Services\Ledger;
use Livewire\Livewire;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class LedgerTest extends TestCase
{
    private function ledger(): Ledger
    {
        return app(Ledger::class);
    }

    private function lastLog(): array
    {
        return LogEntry::query()->orderByDesc('seq')->first()->data();
    }

    public function test_calculate_previews_and_save_all_persists(): void
    {
        $a = $this->ledger()->create('Альфа', 'in', '4');
        $b = $this->ledger()->create('Бета', 'out', '2');
        $logs = LogEntry::query()->count();

        $board = Livewire::test(Board::class)
            ->set('costIn', '10')->assertViewHas('sections', fn ($s) => $s[0]['rows'][0]['result'] === '2')
            ->call('calculate')->assertViewHas('sections', fn ($s) => $s[0]['rows'][0]['result'] === '7');
        $this->assertSame('0', $this->ledger()->costs()['in']);
        $this->assertSame($logs, LogEntry::query()->count());

        $board->set("rates.{$b->id}", '6')->call('saveAll')->assertHasNoErrors()->assertDispatched('log-updated');
        $this->assertSame(['in' => '10', 'out' => '0'], $this->ledger()->costs());
        $this->assertSame('6', Account::find($b->id)->rate());

        Livewire::test(ActivityLog::class)->assertSeeText(
            'сменил себес in 0 → 10, повлияло на счета: Альфа 2 → 7, Бета 1 → 3 (ставка 2 → 6)'
        );
    }

    public function test_row_save_touches_one_account_and_not_costs(): void
    {
        $a = $this->ledger()->create('Альфа', 'in', '4');
        $b = $this->ledger()->create('Бета', 'in', '4');
        Livewire::test(Board::class)
            ->set('costIn', '10')->set("rates.{$a->id}", '8')->set("rates.{$b->id}", '9')
            ->call('save', $a->id)
            ->assertSet("rates.{$b->id}", '9')->assertSet('costIn', '10');

        $this->assertSame('8', Account::find($a->id)->rate());
        $this->assertSame('4', Account::find($b->id)->rate());
        $this->assertSame('0', $this->ledger()->costs()['in']);
        Livewire::test(ActivityLog::class)->assertSeeText('сменил ставку, счёт Альфа 2 → 4 (ставка 4 → 8)');
    }

    public function test_save_without_changes_writes_no_log(): void
    {
        $a = $this->ledger()->create('Альфа', 'in', '4');
        $count = LogEntry::query()->count();
        Livewire::test(Board::class)->call('save', $a->id)->call('saveAll');
        $this->assertSame($count, LogEntry::query()->count());
    }

    public function test_save_all_keeps_concurrent_changes(): void
    {
        $a = $this->ledger()->create('Альфа', 'in', '4');
        $b = $this->ledger()->create('Бета', 'in', '4');
        $board = Livewire::test(Board::class);
        $this->ledger()->saveRate($a->id, '100');
        $this->ledger()->saveAll(['out' => '3'], []);
        $board->set("rates.{$b->id}", '5')->call('saveAll');

        $this->assertSame('100', Account::find($a->id)->rate());
        $this->assertSame('5', Account::find($b->id)->rate());
        $this->assertSame('3', $this->ledger()->costs()['out']);
        $board->assertSet("rates.{$a->id}", '100')->assertSet('costOut', '3');
    }

    public function test_invalid_rate_blocks_everything(): void
    {
        $a = $this->ledger()->create('Альфа', 'in', '4');
        Livewire::test(Board::class)->set('costIn', '9')->set("rates.{$a->id}", 'abc')
            ->call('saveAll')->assertHasErrors("rates.{$a->id}");
        $this->assertSame('0', $this->ledger()->costs()['in']);
    }

    public function test_only_owner_or_admin_manages_account(): void
    {
        $foreign = $this->ledger()->create('Админский', 'in', '1');
        [, $key] = $this->makeUser();
        $this->as($key);
        $own = $this->ledger()->create('Свой', 'in', '1');

        $this->ledger()->edit($own->id, 'Мой', 'out');
        $this->ledger()->saveRate($foreign->id, '2');
        $this->ledger()->delete($own->id);
        foreach ([fn () => $this->ledger()->edit($foreign->id, 'x', 'in'), fn () => $this->ledger()->delete($foreign->id),
            fn () => $this->ledger()->restore($own->id), fn () => $this->ledger()->trash()] as $forbidden) {
            try {
                $forbidden();
                $this->fail('Действие разрешено');
            } catch (HttpException $e) {
                $this->assertSame(403, $e->getStatusCode());
            }
        }

        // Удалённое видит только админ: восстанавливает и удаляет окончательно.
        $this->as($this->adminKey);
        Livewire::test(Trash::class)->assertSee('Мой')->call('restore', $own->id);
        $this->assertNotNull(Account::find($own->id));
        $this->ledger()->delete($own->id);
        Livewire::test(Trash::class)->call('purge', $own->id);
        $this->assertNull(Account::withTrashed()->find($own->id));
    }

    public function test_hidden_accounts_do_not_leak(): void
    {
        $open = $this->ledger()->create('Открытый', 'in', '1');
        $hidden = $this->ledger()->create('Скрытый', 'in', '1');
        [, $key] = $this->makeUser(data: ['all_accounts' => false, 'account_ids' => [$open->id]]);
        $this->ledger()->saveAll(['in' => '5'], []);
        $this->ledger()->saveRate($hidden->id, '3');

        $this->as($key);
        Livewire::test(Board::class)->assertSee('Открытый')->assertDontSee('Скрытый')
            ->set("rates.{$hidden->id}", '77')->call('saveAll');
        Livewire::test(ActivityLog::class)->assertSee('Открытый')->assertDontSee('Скрытый')->assertDontSee('Оператор');
        $this->assertSame('3', Account::find($hidden->id)->rate());

        $this->expectException(HttpException::class);
        $this->ledger()->saveRate($hidden->id, '9');
    }

    public function test_log_can_be_hidden(): void
    {
        [, $key] = $this->makeUser(data: ['see_log' => false]);
        $this->as($key);
        Livewire::test(Board::class)->assertDontSee('Журнал');
        Livewire::test(ActivityLog::class)->assertForbidden();
    }

    public function test_log_is_paginated_by_fifty(): void
    {
        $a = $this->ledger()->create('Альфа', 'in', '0');
        for ($i = 1; $i <= 55; $i++) {
            $this->ledger()->saveRate($a->id, (string) $i);
        }
        Livewire::test(ActivityLog::class)
            ->assertViewHas('entries', fn ($e) => $e->count() === 50 && $e->lastPage() === 2)
            ->call('nextPage')->assertSee('добавил счёт')
            ->dispatch('log-updated')->assertDontSee('добавил счёт');
    }
}
