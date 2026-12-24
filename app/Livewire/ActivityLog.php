<?php

namespace App\Livewire;

use App\Security\Vault;
use App\Services\Journal;
use App\Services\Ledger;
use Livewire\Attributes\On;
use Livewire\Component;
use Livewire\WithPagination;

class ActivityLog extends Component
{
    use WithPagination;

    public function boot(Vault $vault): void
    {
        $vault->requireOpen();
    }

    #[On('log-updated')]
    public function refresh(): void
    {
        $this->resetPage();
    }

    public function render(Journal $journal, Ledger $ledger)
    {
        return view('livewire.activity-log', ['entries' => $journal->page($ledger)]);
    }
}
