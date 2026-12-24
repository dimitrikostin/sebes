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
