<div>
    <form class="costs" wire:submit="calculate" @if ($costsDirty) data-dirty @endif>
        @foreach (['in' => 'costIn', 'out' => 'costOut'] as $type => $field)
            <div class="field">
                <label for="{{ $field }}">Себес {{ $type }}</label>
                <span class="percent">
                    <input id="{{ $field }}" class="num" inputmode="decimal" autocomplete="off" wire:model="{{ $field }}"
                           @error($field) aria-invalid="true" @enderror>
                </span>
                @error($field) <p class="error">{{ $message }}</p> @enderror
            </div>
        @endforeach
        <button class="button">Рассчитать</button>
        @if ($stale)
            <p class="note">Строки посчитаны по прежнему себесу.</p>
        @elseif ($costsDirty)
            <p class="note">Новый себес ещё не сохранён. Он сохраняется кнопкой «Сохранить всё».</p>
        @endif
    </form>

    @if (count($rows))
        <table class="sheet">
            <thead>
                <tr><th>Счёт</th><th>Ставка</th><th>Результат</th><th><span class="sr">Действия</span></th></tr>
            </thead>
            <tbody>
                @foreach ($rows as $row)
                    @if ($editing === $row['id'])
                        <tr wire:key="edit-{{ $row['id'] }}">
                            <td colspan="4">
                                <form class="inline" wire:submit="update">
                                    @include('partials.account-fields')
                                    <button class="button">Сохранить</button>
                                    <button type="button" class="link" wire:click="cancel">Отмена</button>
                                </form>
                            </td>
                        </tr>
                    @else
                        <tr wire:key="row-{{ $row['id'] }}" @if ($row['dirty']) data-dirty @endif>
                            <th scope="row"><span class="tag {{ $row['direction'] }}">{{ $row['direction'] }}</span> <span class="title">{{ $row['name'] }}</span></th>
                            <td data-label="Ставка">
                                <input class="num" inputmode="decimal" autocomplete="off" aria-label="Ставка, {{ $row['name'] }}"
                                       wire:model.live.debounce.400ms="rates.{{ $row['id'] }}"
                                       @error('rates.'.$row['id']) aria-invalid="true" @enderror>
                                @error('rates.'.$row['id']) <p class="error">{{ $message }}</p> @enderror
                            </td>
                            <td data-label="Результат">
                                <span class="result">
                                    <output class="num">{{ $row['result'] ?? '—' }}</output>
                                    @include('partials.copy', ['value' => $row['result'], 'label' => 'результат, '.$row['name']])
                                </span>
                            </td>
                            <td class="actions">
                                <button type="button" class="button" wire:click="save('{{ $row['id'] }}')">Сохранить</button>
                                @if ($row['manage'])
                                    <button type="button" class="link" wire:click="edit('{{ $row['id'] }}')">Изменить</button>
                                    <button type="button" class="link danger" wire:click="delete('{{ $row['id'] }}')"
                                            wire:confirm="Переместить счёт «{{ $row['name'] }}» в корзину?">Удалить</button>
                                @endif
                            </td>
                        </tr>
                    @endif
                @endforeach
            </tbody>
        </table>
    @else
        <p class="empty">Счетов пока нет. Добавьте первый кнопкой «+».</p>
    @endif

    <div class="foot">
        <button type="button" class="button plus" wire:click="startAdding" title="Добавить счёт" aria-label="Добавить счёт">+</button>
        <button type="button" class="button" wire:click="saveAll">Сохранить всё</button>
    </div>

    @if ($adding)
        {{-- Открывает app.js; wire:ignore.self сохраняет окно открытым при обновлении формы --}}
        <dialog class="modal" data-modal wire:key="add-account" wire:ignore.self wire:cancel.prevent="cancel" aria-labelledby="add-title">
            <form class="form" wire:submit="create">
                <h2 id="add-title">Новый счёт</h2>
                @include('partials.account-fields')
                <div class="field">
                    <label for="newRate">Ставка</label>
                    <input id="newRate" class="num" inputmode="decimal" autocomplete="off" wire:model="newRate" @error('newRate') aria-invalid="true" @enderror>
                    @error('newRate') <p class="error">{{ $message }}</p> @enderror
                </div>
                <div class="foot">
                    <button class="button">Добавить</button>
                    <button type="button" class="link" wire:click="cancel">Отмена</button>
                </div>
            </form>
        </dialog>
    @endif

    @if ($showLog)
        <livewire:activity-log />
    @endif
</div>
