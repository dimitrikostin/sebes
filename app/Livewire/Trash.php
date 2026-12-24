<?php

namespace App\Livewire;

use App\Security\Vault;
use App\Services\Ledger;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Title('Корзина')]
class Trash extends Component
{
    private Ledger $ledger;

    public function boot(Vault $vault, Ledger $ledger): void
    {
        $vault->requireAdmin();
        $this->ledger = $ledger;
    }

    public function restore(string $id): void
    {
        $this->ledger->restore($id);
        $this->dispatch('toast', text: 'Счёт восстановлен');
    }

    public function purge(string $id): void
    {
        $this->ledger->purge($id);
        $this->dispatch('toast', text: 'Счёт удалён навсегда');
    }

    public function render()
    {
        return view('livewire.trash', ['accounts' => $this->ledger->trash()]);
    }
}
