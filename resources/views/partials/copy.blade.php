<button type="button" class="icon" data-copy="{{ $value }}" title="Скопировать" aria-label="Скопировать {{ $label ?? '' }}" @disabled($value === null || $value === '')>
    <svg viewBox="0 0 24 24" aria-hidden="true"><rect x="8.5" y="8.5" width="12" height="12" rx="2"/><path d="M15.5 5.5v-1a1 1 0 0 0-1-1h-10a1 1 0 0 0-1 1v10a1 1 0 0 0 1 1h1"/></svg>
</button>
