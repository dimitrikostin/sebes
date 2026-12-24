<section class="log" aria-labelledby="log-title">
    <h2 id="log-title">Журнал</h2>
    @forelse ($entries as $entry)
        <p wire:key="log-{{ $entry['id'] }}">
            <time>{{ \Illuminate\Support\Carbon::createFromTimestamp($entry['at'], config('app.timezone'))->format('d.m.Y H:i') }}</time>
            <span>@include('partials.log-entry')</span>
        </p>
    @empty
        <div class="empty">Записи появятся после первого сохранения.</div>
    @endforelse
    {{ $entries->links('partials.pagination') }}
</section>
