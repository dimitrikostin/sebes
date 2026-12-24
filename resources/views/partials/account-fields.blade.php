<div class="field grow">
    <label for="name">Название</label>
    <input id="name" maxlength="120" autocomplete="off" wire:model="name" autofocus @error('name') aria-invalid="true" @enderror>
    @error('name') <p class="error">{{ $message }}</p> @enderror
</div>
<fieldset class="switch">
    <legend>Тип</legend>
    @foreach (['in', 'out'] as $type)
        <label><input type="radio" value="{{ $type }}" wire:model="direction"><span>{{ $type }}</span></label>
    @endforeach
</fieldset>
<div class="field grow">
    <label for="group">Группа</label>
    <select id="group" wire:model.live="group" @error('group') aria-invalid="true" @enderror>
        <option value="">Без группы</option>
        @foreach ($groupOptions as $id => $title)
            <option value="{{ $id }}">{{ $title }}</option>
        @endforeach
        <option value="{{ \App\Services\Groups::NEW }}">Новая группа…</option>
    </select>
    @error('group') <p class="error">{{ $message }}</p> @enderror
</div>
@if ($group === \App\Services\Groups::NEW)
    <div class="field grow" wire:key="new-group">
        <label for="newGroup">Название новой группы</label>
        <input id="newGroup" maxlength="80" autocomplete="off" wire:model="newGroup" @error('newGroup') aria-invalid="true" @enderror>
        @error('newGroup') <p class="error">{{ $message }}</p> @enderror
    </div>
@endif
