<?php

namespace App\Services;

use App\Models\Account;
use App\Models\Group;
use App\Models\Setting;
use App\Security\Vault;
use App\Support\Amount;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Себесы и счета. Все проверки прав находятся здесь, а не в интерфейсе. */
final class Ledger
{
    public const DIRECTIONS = ['in', 'out'];

    public function __construct(private readonly Vault $vault, private readonly Journal $journal) {}

    // --- права -------------------------------------------------------------

    public function seesEverything(): bool
    {
        return $this->vault->isAdmin() || $this->vault->user()->data()['all_accounts'];
    }

    public function canSee(Account $account): bool
    {
        return $this->seesEverything()
            || $account->owner() === $this->vault->user()->id
            || in_array($account->id, $this->vault->user()->data()['account_ids'], true);
    }

    public function canManage(Account $account): bool
    {
        return $this->vault->isAdmin() || $account->owner() === $this->vault->user()->id;
    }

    // --- чтение ------------------------------------------------------------

    /** @return array{in: string, out: string} */
    public function costs(bool $lock = false): array
    {
        return $this->costsRow($lock)->data();
    }

    /** @return Collection<int, Account> */
    public function accounts(bool $lock = false): Collection
    {
        return Account::query()->orderBy('id')
            ->when($lock, fn ($q) => $q->lockForUpdate())
            ->get()
            ->filter(fn (Account $a) => $this->canSee($a))
            ->values();
    }

    /** @return Collection<int, Account> */
    public function trash(): Collection
    {
        $this->vault->requireAdmin();

        return Account::onlyTrashed()->orderByDesc('deleted_at')->get();
    }

    // --- изменения ---------------------------------------------------------

    public function create(string $name, string $direction, string $rate, ?Group $group = null): Account
    {
        $this->vault->requireOpen();
        $data = $this->validIdentity($name, $direction) + ['rate' => $this->validRate($rate, 'newRate')];

        return DB::transaction(function () use ($data, $group) {
            $account = new Account;
            $account->id = $account->newUniqueId();
            $account->put([...$data, 'owner' => $this->vault->user()->id, 'group' => $group?->id])->save();
            $this->journal->write('account.created', ['accounts' => [[
                ...$this->ref($account), 'rate' => ['to' => $data['rate']], 'group' => ['to' => $group?->name()],
            ]]], [$account->id]);

            return $account;
        });
    }

    public function edit(string $id, string $name, string $direction, ?Group $group = null): void
    {
        $data = $this->validIdentity($name, $direction) + ['group' => $group?->id];

        DB::transaction(function () use ($id, $data, $group) {
            $costs = $this->costs(lock: true);
            $account = $this->manageable($id);
            $before = [...$this->ref($account), 'result' => $account->result($costs)];

            // Счёт из удалённой группы — это счёт без группы.
            $oldGroup = $account->groupId() ? Group::query()->find($account->groupId()) : null;

            if ($before['name'] === $data['name'] && $before['direction'] === $data['direction'] && $oldGroup?->id === $group?->id) {
                return;
            }

            $account->put($data)->save();
            $this->journal->write('account.edited', ['accounts' => [[
                ...$this->ref($account),
                'was' => ['name' => $before['name'], 'direction' => $before['direction']],
                'result' => ['from' => $before['result'], 'to' => $account->result($costs)],
                'group' => $oldGroup?->id === $group?->id ? null : ['from' => $oldGroup?->name(), 'to' => $group?->name()],
            ]]], [$id]);
        });
    }

    public function delete(string $id): void
    {
        DB::transaction(function () use ($id) {
            $account = $this->manageable($id);
            $account->delete();
            $this->journal->write('account.deleted', ['accounts' => [$this->ref($account)]], [$id]);
        });
    }

    public function restore(string $id): void
    {
        $this->vault->requireAdmin();
        DB::transaction(function () use ($id) {
            $account = Account::onlyTrashed()->lockForUpdate()->findOrFail($id);
            $account->restore();
            $this->journal->write('account.restored', ['accounts' => [$this->ref($account)]], [$id]);
        });
    }

    public function purge(string $id): void
    {
        $this->vault->requireAdmin();
        DB::transaction(function () use ($id) {
            $account = Account::onlyTrashed()->lockForUpdate()->findOrFail($id);
            $ref = $this->ref($account);
            $account->forceDelete();
            $this->journal->write('account.purged', ['accounts' => [$ref]], [$id]);
        });
    }

    /** Сохранить ставку одного счёта. Себес при этом не меняется. */
    public function saveRate(string $id, string $rate): bool
    {
        $rate = $this->validRate($rate, "rates.$id");

        return DB::transaction(function () use ($id, $rate) {
            $costs = $this->costs(lock: true);
            $account = Account::query()->lockForUpdate()->findOrFail($id);
            abort_unless($this->canSee($account), 404);
            $change = $this->change($account, $costs, $costs, $rate);

            if ($change === null) {
                return false;
            }

            $this->journal->write('rate', ['accounts' => [$change]], [$id]);

            return true;
        });
    }

    /**
     * Сохранить всё разом. Передаются только изменённые значения, чтобы не затереть
     * то, что успел сохранить кто-то другой.
     *
     * @param  array<string, string>  $costs  in и/или out
     * @param  array<string, string>  $rates  id счёта => ставка
     */
    public function saveAll(array $costs, array $rates): bool
    {
        $this->vault->requireOpen();
        $errors = [];
        $newCosts = [];

        foreach (array_intersect_key($costs, array_flip(self::DIRECTIONS)) as $direction => $value) {
            $newCosts[$direction] = Amount::parse($value) ?? '';
            if ($newCosts[$direction] === '') {
                $errors['cost'.ucfirst($direction)] = 'Введите число, до 4 знаков после запятой.';
            }
        }
        foreach ($rates as $id => $value) {
            $rates[$id] = Amount::parse($value) ?? '';
            if ($rates[$id] === '') {
                $errors["rates.$id"] = 'Введите число.';
            }
        }
        if ($errors) {
            throw ValidationException::withMessages($errors);
        }

        return DB::transaction(function () use ($newCosts, $rates) {
            $row = $this->costsRow(lock: true);
            $before = $row->data();
            $after = [...$before, ...$newCosts];
            $costChanges = [];

            foreach (self::DIRECTIONS as $direction) {
                if ($before[$direction] !== $after[$direction]) {
                    $costChanges[$direction] = ['from' => $before[$direction], 'to' => $after[$direction]];
                }
            }
            if ($costChanges) {
                $row->put($after)->save();
            }

            // Себес общий, поэтому пересчёт затрагивает все счета, в том числе невидимые автору.
            $changes = [];
            foreach (Account::query()->orderBy('id')->lockForUpdate()->get() as $account) {
                $rate = isset($rates[$account->id]) && $this->canSee($account) ? $rates[$account->id] : $account->rate();
                if ($change = $this->change($account, $before, $after, $rate)) {
                    $changes[] = $change;
                }
            }

            if (! $costChanges && ! $changes) {
                return false;
            }

            $this->journal->write(
                $costChanges ? 'costs' : 'rates',
                ['costs' => $costChanges, 'accounts' => $changes],
                array_column($changes, 'id'),
                global: (bool) $costChanges,
            );

            return true;
        });
    }

    // --- внутреннее --------------------------------------------------------

    /** Записать ставку и описать, что изменилось; null — если ничего. */
    private function change(Account $account, array $costsBefore, array $costsAfter, string $rate): ?array
    {
        $oldRate = $account->rate();
        $oldResult = $account->result($costsBefore);

        if ($oldRate !== $rate) {
            $account->put(['rate' => $rate])->save();
        }

        $result = $account->result($costsAfter);

        if ($oldRate === $rate && $oldResult === $result) {
            return null;
        }

        return [
            ...$this->ref($account),
            'rate' => $oldRate === $rate ? null : ['from' => $oldRate, 'to' => $rate],
            'result' => ['from' => $oldResult, 'to' => $result],
        ];
    }

    private function costsRow(bool $lock = false): Setting
    {
        $this->vault->requireOpen();

        return Setting::query()->when($lock, fn ($q) => $q->lockForUpdate())->findOrFail('costs');
    }

    private function manageable(string $id): Account
    {
        $account = Account::query()->lockForUpdate()->findOrFail($id);
        abort_unless($this->canManage($account), 403);

        return $account;
    }

    private function ref(Account $account): array
    {
        return ['id' => $account->id, 'name' => $account->name(), 'direction' => $account->direction()];
    }

    private function validRate(string $rate, string $field): string
    {
        return Amount::parse($rate)
            ?? throw ValidationException::withMessages([$field => 'Введите число, до 4 знаков после запятой.']);
    }

    private function validIdentity(string $name, string $direction): array
    {
        $name = trim($name);

        if ($name === '' || mb_strlen($name) > 120) {
            throw ValidationException::withMessages(['name' => 'Введите название, до 120 символов.']);
        }
        if (! in_array($direction, self::DIRECTIONS, true)) {
            throw ValidationException::withMessages(['direction' => 'Выберите in или out.']);
        }

        return ['name' => $name, 'direction' => $direction];
    }
}
