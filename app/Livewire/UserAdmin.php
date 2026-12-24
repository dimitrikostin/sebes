<?php

namespace App\Livewire;

use App\Security\IpList;
use App\Security\Vault;
use App\Services\Ledger;
use App\Services\Users;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Title('Пользователи')]
class UserAdmin extends Component
{
    public bool $open = false;

    #[Locked]
    public ?string $editing = null;

    public string $name = '';

    public bool $admin = false;

    public bool $allAccounts = true;

    /** @var list<string> */
    public array $accountIds = [];

    public bool $seeLog = true;

    public string $ips = '';

    /** Показанный ключ: id, name, key */
    #[Locked]
    public ?array $revealed = null;

    private Vault $vault;

    private Users $users;

    public function boot(Vault $vault, Users $users): void
    {
        $vault->requireAdmin();
        $this->vault = $vault;
        $this->users = $users;
    }

    public function add(): void
    {
        $this->close();
        $this->open = true;
    }

    public function edit(string $id): void
    {
        $this->close();
        $user = $this->users->find($id);
        $data = $user->data();

        $this->open = true;
        $this->editing = $id;
        $this->name = $data['name'];
        $this->admin = $user->hasAdminKey();
        $this->allAccounts = $data['all_accounts'];
        $this->accountIds = $data['account_ids'];
        $this->seeLog = $data['see_log'];
        $this->ips = implode("\n", $data['ips']);
    }

    public function save(): void
    {
        $this->resetValidation();
        $data = [
            'name' => $this->name,
            'ips' => IpList::parse($this->ips),
            'all_accounts' => $this->allAccounts,
            'account_ids' => $this->accountIds,
            'see_log' => $this->seeLog,
        ];

        if ($this->editing !== null) {
            $this->users->update($this->editing, $data, $this->admin, request()->ip());
            $this->close();
            $this->dispatch('toast', text: 'Пользователь сохранён');

            return;
        }

        [$user, $key] = $this->users->create($data, $this->admin);
        $this->close();
        $this->show($user, $key->reveal());
    }

    public function reveal(string $id): void
    {
        $this->close();
        $this->show($this->users->find($id), $this->users->revealKey($id)->reveal());
    }

    public function reissue(string $id): void
    {
        $this->close();
        [$user, $key] = $this->users->reissueKey($id);

        if ($id === $this->vault->user()->id) {
            $this->vault->refreshSession($user);
        }
        $this->show($user, $key->reveal());
    }

    public function delete(string $id): void
    {
        $this->users->delete($id);
        $this->close();
        $this->dispatch('toast', text: 'Пользователь удалён');
    }

    public function close(): void
    {
        $this->reset('open', 'editing', 'name', 'admin', 'allAccounts', 'accountIds', 'seeLog', 'ips', 'revealed');
        $this->resetValidation();
    }

    public function render(Ledger $ledger)
    {
        return view('livewire.user-admin', [
            'list' => $this->users->all(),
            'accounts' => $this->open ? $ledger->accounts() : collect(),
            'me' => $this->vault->user()->id,
        ]);
    }

    private function show($user, string $key): void
    {
        $this->revealed = ['id' => $user->id, 'name' => $user->name(), 'key' => $key];
    }
}
