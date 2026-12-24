<?php

namespace Tests\Feature;

use App\Http\Controllers\ExportController;
use App\Livewire\ActivityLog;
use App\Livewire\Board;
use App\Models\Account;
use App\Models\Group;
use App\Models\LogEntry;
use App\Security\Vault;
use App\Services\Groups;
use App\Services\Ledger;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class GroupsTest extends TestCase
{
    private function add(string $account, string $group = '', string $new = ''): void
    {
        Livewire::test(Board::class)->call('startAdding')
            ->set('name', $account)->set('newRate', '1')->set('group', $group)->set('newGroup', $new)
            ->call('create')->assertHasNoErrors();
    }

    public function test_accounts_are_shown_under_their_groups(): void
    {
        $this->add('Первый');
        Livewire::test(Board::class)->assertDontSee('scope="rowgroup"', false);

        $this->add('Второй', Groups::NEW, 'Банки');
        $this->add('Третий', Groups::NEW, ' банки ');
        $this->assertSame(1, Group::query()->count());

        Livewire::test(Board::class)->assertSeeInOrder(['Банки', 'Второй', 'Третий', 'Без группы', 'Первый']);
        Livewire::test(ActivityLog::class)->assertSee('группа Банки');
        $this->assertStringNotContainsString('Банки', json_encode(DB::table('groups')->get(), JSON_UNESCAPED_UNICODE));
    }

    public function test_move_rename_and_delete_keep_accounts(): void
    {
        $this->add('Счёт', Groups::NEW, 'Старая');
        $account = Account::query()->first();
        $group = Group::query()->first();

        Livewire::test(Board::class)->call('editGroup', $group->id)->set('groupName', 'Новая')->call('renameGroup')->assertSee('Новая');
        Livewire::test(Board::class)->call('edit', $account->id)->assertSet('group', $group->id)
            ->set('group', '')->call('update')->assertHasNoErrors();
        $this->assertNull(Account::query()->first()->groupId());
        Livewire::test(ActivityLog::class)->assertSeeText('изменил счёт Счёт (in), группа Новая → без группы');

        Livewire::test(Board::class)->call('edit', $account->id)->set('group', $group->id)->call('update');
        Livewire::test(Board::class)->call('deleteGroup', $group->id)->assertSee('Счёт')->assertDontSee('scope="rowgroup"', false);
        $this->assertNotNull(Account::query()->first());
    }

    public function test_failed_account_leaves_no_group(): void
    {
        Livewire::test(Board::class)->call('startAdding')->set('name', '')->set('newRate', '1')
            ->set('group', Groups::NEW)->set('newGroup', 'Лишняя')->call('create')->assertHasErrors('name');
        $this->assertSame(0, Group::query()->count());
        Livewire::test(Board::class)->call('startAdding')->set('name', 'x')->set('newRate', '1')
            ->set('group', Groups::NEW)->call('create')->assertHasErrors('newGroup');
    }

    public function test_rights_and_visibility(): void
    {
        $this->add('Открытый', Groups::NEW, 'Общая');
        $this->add('Скрытый', Groups::NEW, 'Тайная');
        $open = Account::query()->orderBy('id')->first();
        [$common, $secret] = Group::query()->orderBy('id')->get()->all();
        [, $key] = $this->makeUser(data: ['all_accounts' => false, 'account_ids' => [$open->id]]);
        $this->as($key);

        Livewire::test(Board::class)->call('startAdding')->assertSee('Общая')->assertDontSee('Тайная')
            ->set('name', 'x')->set('newRate', '1')->set('group', $secret->id)->call('create')->assertHasErrors('group');

        foreach ([fn () => app(Groups::class)->rename($common->id, 'x'), fn () => app(Groups::class)->delete($common->id)] as $forbidden) {
            try {
                $forbidden();
                $this->fail('Действие разрешено');
            } catch (HttpException $e) {
                $this->assertSame(403, $e->getStatusCode());
            }
        }

        $html = $this->exportedHtml();
        $this->assertStringContainsString('Открытый', $html);
        $this->assertStringNotContainsString('Скрытый', $html);
        $this->assertStringNotContainsString('Тайная', $html);
    }

    public function test_accounts_created_before_groups_still_open(): void
    {
        $account = app(Ledger::class)->create('Старый', 'in', '1');
        $old = $account->data();
        unset($old['group']);
        DB::table('accounts')->update(['payload' => app(Vault::class)->seal($old, $account->sealContext())]);
        Livewire::test(Board::class)->assertSee('Старый')->call('edit', $account->id)->assertSet('group', '');
    }

    public function test_pdf_requires_login_and_uses_saved_values(): void
    {
        $this->add('Счёт <b>№1</b>', Groups::NEW, 'Банки');
        app(Ledger::class)->saveAll(['in' => '10'], []);
        $html = $this->exportedHtml();
        $this->assertStringContainsString('Счёт &lt;b&gt;№1&lt;/b&gt;', $html);
        $this->assertStringContainsString('5.5', $html);
        $this->assertSame('export', LogEntry::query()->orderByDesc('seq')->first()->data()['type']);

        app(Vault::class)->close();
        $this->get('/export.pdf')->assertRedirect('/login');
    }

    /** HTML, из которого собран PDF. */
    private function exportedHtml(): string
    {
        $html = '';
        view()->composer('pdf.accounts', function ($view) use (&$html) {
            $html = view()->file(resource_path('views/pdf/accounts.blade.php'), $view->getData());
        });
        $response = app()->call(ExportController::class);
        $this->assertStringStartsWith('%PDF', $response->getContent());
        $this->assertSame('application/pdf', $response->headers->get('Content-Type'));
        $this->assertStringContainsString('no-store', $response->headers->get('Cache-Control'));

        return $html->render();
    }
}
