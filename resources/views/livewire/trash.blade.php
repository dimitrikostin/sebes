<div>
    <h1>Корзина</h1>
    @if (count($accounts))
        <table class="sheet">
            <thead><tr><th>Счёт</th><th>Удалён</th><th><span class="sr">Действия</span></th></tr></thead>
            <tbody>
                @foreach ($accounts as $account)
                    <tr wire:key="{{ $account->id }}">
                        <th scope="row"><span class="tag {{ $account->direction() }}">{{ $account->direction() }}</span> <span class="title">{{ $account->name() }}</span></th>
                        <td data-label="Удалён">{{ $account->deleted_at->format('d.m.Y H:i') }}</td>
                        <td class="actions">
                            <button type="button" class="button" wire:click="restore('{{ $account->id }}')">Восстановить</button>
                            <button type="button" class="link danger" wire:click="purge('{{ $account->id }}')"
                                    wire:confirm="Удалить счёт «{{ $account->name() }}» навсегда? Вернуть его будет нельзя.">Удалить навсегда</button>
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    @else
        <p class="empty">Корзина пуста. Сюда попадают удалённые счета.</p>
    @endif
</div>
