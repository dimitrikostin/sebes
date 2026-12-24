<form class="login" wire:submit="login">
    <div class="login-head">
        <h1>Вход</h1>
        @include('partials.theme')
    </div>

    @if ($insecure)
        <p class="note warn">Сайт открыт без HTTPS: ключ можно перехватить в сети.</p>
    @endif

    <label for="key">Ключ доступа</label>
    <input id="key" type="password" wire:model="key" autocomplete="off" spellcheck="false" autofocus required
           placeholder="sebes_…" @error('key') aria-invalid="true" aria-describedby="key-error" @enderror>
    @error('key')
        <p class="error" id="key-error" role="alert">{{ $message }}</p>
    @enderror

    <button class="button" wire:loading.attr="disabled">Войти</button>
</form>
