<?php

namespace App\Livewire;

use App\Security\AccessDenied;
use App\Security\Vault;
use Illuminate\Support\Facades\RateLimiter;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Layout('layouts.guest')]
#[Title('Вход')]
class Login extends Component
{
    private const ATTEMPTS_PER_MINUTE = 5;

    public string $key = '';

    public function mount(Vault $vault): void
    {
        if ($vault->isOpen()) {
            $this->redirectRoute('board');
        } elseif ($denied = session('denied')) {
            $this->addError('key', $denied);
        }
    }

    public function login(Vault $vault): void
    {
        // Ключ не должен вернуться в браузер вместе с состоянием компонента.
        $input = $this->pull('key');
        $this->resetValidation();
        session()->forget('denied');
        $limiter = 'login:'.request()->ip();

        if (RateLimiter::tooManyAttempts($limiter, self::ATTEMPTS_PER_MINUTE)) {
            $this->addError('key', 'Слишком много попыток. Повторите через '.RateLimiter::availableIn($limiter).' с.');

            return;
        }

        RateLimiter::hit($limiter);

        try {
            $vault->login($input, request());
        } catch (AccessDenied $e) {
            $this->addError('key', $e->getMessage());

            return;
        }

        RateLimiter::clear($limiter);
        $this->redirectRoute('board');
    }

    public function render()
    {
        return view('livewire.login', [
            'insecure' => ! request()->isSecure() && ! in_array(request()->ip(), ['127.0.0.1', '::1'], true),
        ]);
    }
}
