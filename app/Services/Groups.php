<?php

namespace App\Services;

use App\Models\Account;
use App\Models\Group;
use App\Security\Vault;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Группы счетов. Права те же, что у счетов: меняет и удаляет создатель или админ. */
final class Groups
{
    /** Значение списка «Группа», при котором создаётся новая */
    public const NEW = 'new';

    public function __construct(
        private readonly Vault $vault,
        private readonly Ledger $ledger,
        private readonly Journal $journal,
    ) {}

    public function canManage(Group $group): bool
    {
        return $this->vault->isAdmin() || $group->owner() === $this->vault->user()->id;
    }

    /**
     * Группы, о которых пользователь может знать: свои и те, где есть видимые ему счета.
     *
     * @return Collection<int, Group>
     */
    public function visible(): Collection
    {
        $this->vault->requireOpen();
        $groups = Group::query()->orderBy('id')->get()->toBase();

        if ($this->ledger->seesEverything()) {
            return $groups;
        }

        $used = $this->ledger->accounts()->map(fn (Account $a) => $a->groupId())->filter()->all();

        return $groups->filter(fn (Group $g) => $this->canManage($g) || in_array($g->id, $used, true))->values();
    }

    /**
     * Счета, разложенные по группам. Счета без группы идут последними.
     *
     * @return Collection<int, array{group: ?Group, accounts: Collection<int, Account>}>
     */
    public function sections(): Collection
    {
        $groups = $this->visible();
        $known = $groups->pluck('id')->flip();
        // Группа могла быть удалена: тогда счёт считается счётом без группы.
        $accounts = $this->ledger->accounts()->toBase()
            ->groupBy(fn (Account $a) => $known->has($a->groupId() ?? '') ? $a->groupId() : '');

        return $groups
            ->map(fn (Group $g) => ['group' => $g, 'accounts' => $accounts->get($g->id, collect())])
            ->when($accounts->has(''), fn ($s) => $s->push(['group' => null, 'accounts' => $accounts->get('')]));
    }

    /** Группа, выбранная в форме счёта: пусто, id или новая с указанным названием. */
    public function choose(string $choice, string $newName): ?Group
    {
        if ($choice === '') {
            return null;
        }

        $visible = $this->visible();

        if ($choice !== self::NEW) {
            return $visible->firstWhere('id', $choice)
                ?? throw ValidationException::withMessages(['group' => 'Этой группы уже нет. Выберите другую.']);
        }

        $name = $this->validName($newName, 'newGroup');

        return $visible->first(fn (Group $g) => mb_strtolower($g->name()) === mb_strtolower($name))
            ?? $this->create($name);
    }

    public function rename(string $id, string $name): void
    {
        $name = $this->validName($name, 'groupName');

        DB::transaction(function () use ($id, $name) {
            $group = $this->manageable($id);
            $was = $group->name();

            if ($was === $name) {
                return;
            }

            $group->put(['name' => $name])->save();
            $this->journal->write('group.renamed', ['target' => $name, 'was' => $was], $this->accountIds($id));
        });
    }

    /** Счета группы не удаляются, а остаются без группы. */
    public function delete(string $id): void
    {
        DB::transaction(function () use ($id) {
            $group = $this->manageable($id);
            $name = $group->name();
            $group->delete();
            $this->journal->write('group.deleted', ['target' => $name], $this->accountIds($id));
        });
    }

    private function create(string $name): Group
    {
        $group = new Group;
        $group->id = $group->newUniqueId();
        $group->put(['name' => $name, 'owner' => $this->vault->user()->id])->save();

        return $group;
    }

    private function manageable(string $id): Group
    {
        $this->vault->requireOpen();
        $group = Group::query()->lockForUpdate()->findOrFail($id);
        abort_unless($this->canManage($group), 403);

        return $group;
    }

    /** @return list<string> */
    private function accountIds(string $groupId): array
    {
        return Account::query()->get()->filter(fn (Account $a) => $a->groupId() === $groupId)->modelKeys();
    }

    private function validName(string $name, string $field): string
    {
        $name = trim($name);

        if ($name === '' || mb_strlen($name) > 80) {
            throw ValidationException::withMessages([$field => 'Введите название группы, до 80 символов.']);
        }

        return $name;
    }
}
