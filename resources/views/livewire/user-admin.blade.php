<div>
    <div class="page-head">
        <h1>Пользователи</h1>
        @unless ($open)
            <button type="button" class="button" wire:click="add">+ Добавить</button>
        @endunless
    </div>

    @if ($revealed)
        <section class="panel reveal" aria-label="Ключ доступа">
            <p>Ключ доступа пользователя <b>{{ $revealed['name'] }}</b>. Передайте его лично или через защищённый канал.</p>
            <div class="key">
                <code>{{ $revealed['key'] }}</code>
                @include('partials.copy', ['value' => $revealed['key'], 'label' => 'ключ'])
            </div>
            <button type="button" class="link" wire:click="close">Скрыть</button>
        </section>
    @endif

    @if ($open)
        <form class="panel form" wire:submit="save">
            <div class="field">
                <label for="name">Имя</label>
                <input id="name" maxlength="80" autocomplete="off" wire:model="name" @error('name') aria-invalid="true" @enderror>
                @error('name') <p class="error">{{ $message }}</p> @enderror
            </div>

            <label class="check"><input type="checkbox" wire:model.live="admin"> Админ: видит всё, управляет пользователями и корзиной</label>
            @error('admin') <p class="error">{{ $message }}</p> @enderror

            @unless ($admin)
                <fieldset>
                    <legend>Что видит</legend>
                    <label class="check"><input type="checkbox" wire:model="seeLog"> Журнал изменений</label>
                    <label class="check"><input type="checkbox" wire:model.live="allAccounts"> Все счета, включая будущие</label>
                    @unless ($allAccounts)
                        <div class="picks">
                            @forelse ($accounts as $account)
                                <label class="check" wire:key="pick-{{ $account->id }}">
                                    <input type="checkbox" value="{{ $account->id }}" wire:model="accountIds">
                                    <span class="tag {{ $account->direction() }}">{{ $account->direction() }}</span> {{ $account->name() }}
                                </label>
                            @empty
                                <p class="note">Счетов пока нет.</p>
                            @endforelse
                        </div>
                        <p class="note">Счета, которые пользователь создаст сам, он видит всегда.</p>
                    @endunless
                </fieldset>
            @endunless

            <div class="field">
                <label for="ips">Разрешённые IP, по одному на строку</label>
                <textarea id="ips" rows="4" spellcheck="false" wire:model="ips" placeholder="203.0.113.10&#10;10.0.0.0/24" @error('ips') aria-invalid="true" @enderror></textarea>
                @error('ips') <p class="error">{{ $message }}</p> @enderror
                <p class="note">Пустой список разрешает вход с любого IP. Ваш IP сейчас: {{ request()->ip() }}</p>
            </div>

            <div class="foot">
                <button class="button">{{ $editing ? 'Сохранить' : 'Создать и показать ключ' }}</button>
                <button type="button" class="link" wire:click="close">Отмена</button>
            </div>
        </form>
    @endif

    <table class="sheet">
        <thead><tr><th>Имя</th><th>Видит</th><th>IP</th><th><span class="sr">Действия</span></th></tr></thead>
        <tbody>
            @foreach ($list as $user)
                @php($data = $user->data())
                <tr wire:key="{{ $user->id }}">
                    <th scope="row"><span class="title">{{ $data['name'] }}</span> @if ($user->id === $me) <span class="note">это вы</span> @endif</th>
                    <td data-label="Видит">
                        @if ($user->hasAdminKey()) всё, админ
                        @else {{ $data['all_accounts'] ? 'все счета' : 'выбранные счета: '.count($data['account_ids']) }}{{ $data['see_log'] ? ', журнал' : '' }}
                        @endif
                    </td>
                    <td data-label="IP" class="ips">{{ $data['ips'] ? implode(', ', $data['ips']) : 'любой' }}</td>
                    <td class="actions">
                        <button type="button" class="link" wire:click="reveal('{{ $user->id }}')">Показать ключ</button>
                        <button type="button" class="link" wire:click="edit('{{ $user->id }}')">Изменить</button>
                        <button type="button" class="link" wire:click="reissue('{{ $user->id }}')"
                                wire:confirm="Выпустить новый ключ для «{{ $data['name'] }}»? Старый сразу перестанет работать.">Новый ключ</button>
                        @if ($user->id !== $me)
                            <button type="button" class="link danger" wire:click="delete('{{ $user->id }}')"
                                    wire:confirm="Удалить пользователя «{{ $data['name'] }}»? Его счета останутся.">Удалить</button>
                        @endif
                    </td>
                </tr>
            @endforeach
        </tbody>
    </table>
</div>
