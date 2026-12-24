<?php

namespace App\Livewire;

use App\Models\Account;
use App\Security\Vault;
use App\Services\Journal;
use App\Services\Ledger;
use App\Support\Amount;
use Illuminate\Database\Eloquent\Collection;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Title('Расчёт')]
class Board extends Component
{
    /** Значения в полях */
    public string $costIn = '';

    public string $costOut = '';

    /** @var array<string, string> */
    public array $rates = [];

    /** Себесы, по которым сейчас посчитаны строки: меняются кнопкой «Рассчитать» */
    #[Locked]
    public array $calc = [];

    /** Последние известные значения из базы: по ним видно, что человек изменил сам */
    #[Locked]
    public array $savedCosts = [];

    #[Locked]
    public array $savedRates = [];

    /** Форма добавления и изменения */
    public bool $adding = false;

    #[Locked]
    public ?string $editing = null;

    public string $name = '';

    public string $direction = 'in';

    public string $newRate = '';

    private Ledger $ledger;

    public function boot(Vault $vault, Ledger $ledger): void
    {
        $vault->requireOpen();
        $this->ledger = $ledger;
    }

    public function mount(): void
    {
        $this->savedCosts = $this->calc = $this->ledger->costs();
        $this->costIn = $this->savedCosts['in'];
        $this->costOut = $this->savedCosts['out'];
    }

    public function calculate(): void
    {
        $this->resetValidation(['costIn', 'costOut']);

        foreach (['in' => 'costIn', 'out' => 'costOut'] as $direction => $field) {
            $value = Amount::parse($this->{$field});
            if ($value === null) {
                $this->addError($field, 'Введите число, до 4 знаков после запятой.');
            } else {
                $this->calc[$direction] = $value;
            }
        }
    }

    public function save(string $id): void
    {
        $this->resetValidation("rates.$id");

        if ($this->ledger->saveRate($id, $this->rateOf($id))) {
            $this->markSaved($id);
            $this->saved('Ставка сохранена');
        } else {
            $this->markSaved($id);
            $this->dispatch('toast', text: 'Изменений нет');
        }
    }

    public function saveAll(): void
    {
        $this->resetValidation();
        $costs = array_filter(
            ['in' => $this->costIn, 'out' => $this->costOut],
            fn ($value, $direction) => $this->differs($value, $this->savedCosts[$direction]),
            ARRAY_FILTER_USE_BOTH
        );
        $rates = [];
        foreach (array_keys($this->savedRates) as $id) {
            if ($this->rateChanged($id)) {
                $rates[$id] = $this->rateOf($id);
            }
        }

        $changed = $this->ledger->saveAll($costs, $rates);

        $this->mount();
        foreach (array_keys($rates) as $id) {
            $this->markSaved($id);
        }
        $changed ? $this->saved('Всё сохранено') : $this->dispatch('toast', text: 'Изменений нет');
    }

    public function startAdding(): void
    {
        $this->cancel();
        $this->adding = true;
    }

    public function create(): void
    {
        $this->resetValidation();
        $this->ledger->create($this->name, $this->direction, $this->newRate);
        $this->cancel();
        $this->saved('Счёт добавлен');
    }

    public function edit(string $id): void
    {
        $account = $this->ledger->accounts()->find($id);
        abort_unless($account && $this->ledger->canManage($account), 403);

        $this->cancel();
        $this->editing = $id;
        $this->name = $account->name();
        $this->direction = $account->direction();
    }

    public function update(): void
    {
        abort_if($this->editing === null, 404);
        $this->resetValidation();
        $this->ledger->edit($this->editing, $this->name, $this->direction);
        $this->cancel();
        $this->saved('Счёт изменён');
    }

    public function delete(string $id): void
    {
        $this->ledger->delete($id);
        $this->cancel();
        $this->saved('Счёт перемещён в корзину');
    }

    public function cancel(): void
    {
        $this->reset('adding', 'editing', 'name', 'direction', 'newRate');
        $this->resetValidation(['name', 'direction', 'newRate']);
    }

    public function render(Journal $journal)
    {
        $accounts = $this->ledger->accounts();
        $this->sync($accounts);

        return view('livewire.board', [
            'rows' => $accounts->map(fn (Account $a) => [
                'id' => $a->id,
                'name' => $a->name(),
                'direction' => $a->direction(),
                'result' => Amount::result($this->calc[$a->direction()], $this->rates[$a->id] ?? ''),
                'dirty' => $this->rateChanged($a->id),
                'manage' => $this->ledger->canManage($a),
            ]),
            'costsDirty' => $this->differs($this->costIn, $this->savedCosts['in']) || $this->differs($this->costOut, $this->savedCosts['out']),
            'stale' => $this->differs($this->costIn, $this->calc['in']) || $this->differs($this->costOut, $this->calc['out']),
            'showLog' => $journal->canSee(),
        ]);
    }

    /** Подтянуть чужие изменения, не трогая то, что человек ещё не сохранил. */
    private function sync(Collection $accounts): void
    {
        $rates = $saved = [];
        foreach ($accounts as $account) {
            $id = $account->id;
            $keep = isset($this->savedRates[$id]) && $this->rateChanged($id);
            $rates[$id] = $keep ? $this->rateOf($id) : $account->rate();
            $saved[$id] = $account->rate();
        }
        $this->rates = $rates;
        $this->savedRates = $saved;

        $costs = $this->ledger->costs();
        foreach (['in' => 'costIn', 'out' => 'costOut'] as $direction => $field) {
            if ($costs[$direction] === $this->savedCosts[$direction]) {
                continue;
            }
            if (! $this->differs($this->{$field}, $this->savedCosts[$direction])) {
                $this->{$field} = $this->calc[$direction] = $costs[$direction];
            }
            $this->savedCosts[$direction] = $costs[$direction];
        }
    }

    private function rateOf(string $id): string
    {
        return is_scalar($this->rates[$id] ?? null) ? (string) $this->rates[$id] : '';
    }

    private function rateChanged(string $id): bool
    {
        return $this->differs($this->rateOf($id), $this->savedRates[$id] ?? '');
    }

    private function differs(string $input, string $saved): bool
    {
        return (Amount::parse($input) ?? $input) !== $saved;
    }

    /** Считать введённую ставку сохранённой, чтобы sync() взял значение из базы. */
    private function markSaved(string $id): void
    {
        $this->rates[$id] = $this->savedRates[$id] = Amount::parse($this->rateOf($id)) ?? '';
    }

    private function saved(string $text): void
    {
        $this->dispatch('log-updated');
        $this->dispatch('toast', text: $text);
    }
}
