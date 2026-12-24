@php
    $accounts = $entry['accounts'] ?? [];
    $first = $accounts[0] ?? null;
    $arrow = fn (array $c) => ($c['from'] ?? '—').' → '.($c['to'] ?? '—');
    // Описание изменений по списку счетов: «Счёт 7 → 8 (ставка 4 → 6)»
    $list = collect($accounts)->map(fn ($a) => $a['name'].' '.$arrow($a['result'] ?? [])
        .(empty($a['rate']) ? '' : ' (ставка '.$arrow($a['rate']).')'))->implode(', ');
@endphp
Пользователь <b>{{ $entry['user'] }}</b>
@switch($entry['type'])
    @case('costs')
        сменил себес {{ collect($entry['costs'])->map(fn ($c, $type) => $type.' '.$arrow($c))->implode(' и ') }}@if ($accounts), повлияло на счета: {{ $list }}@endif
        @break
    @case('rates')
        сменил ставки, повлияло на счета: {{ $list }}
        @break
    @case('rate')
        сменил ставку, счёт {{ $list }}
        @break
    @case('account.created')
        добавил счёт {{ $first['name'] ?? '' }} ({{ $first['direction'] ?? '' }}), ставка {{ $first['rate']['to'] ?? '' }}{{ empty($first['group']['to']) ? '' : ', группа '.$first['group']['to'] }}
        @break
    @case('account.edited')
        изменил счёт {{ $first['was']['name'] }} ({{ $first['was']['direction'] }}){{ $first['was'] === ['name' => $first['name'], 'direction' => $first['direction']] ? '' : ' → '.$first['name'].' ('.$first['direction'].')' }}@if ($first['result']['from'] !== $first['result']['to']), результат {{ $arrow($first['result']) }}@endif{{ empty($first['group']) ? '' : ', группа '.($first['group']['from'] ?? 'без группы').' → '.($first['group']['to'] ?? 'без группы') }}
        @break
    @case('account.deleted')
        переместил в корзину счёт {{ $first['name'] ?? '' }}
        @break
    @case('account.restored')
        восстановил счёт {{ $first['name'] ?? '' }}
        @break
    @case('account.purged')
        удалил навсегда счёт {{ $first['name'] ?? '' }}
        @break
    @case('group.renamed')
        переименовал группу {{ $entry['was'] }} → {{ $entry['target'] }}
        @break
    @case('group.deleted')
        удалил группу {{ $entry['target'] }}
        @break
    @case('export')
        выгрузил счета в PDF
        @break
    @case('user.created')
        добавил пользователя {{ $entry['target'] }}{{ $entry['admin'] ? ' (админ)' : '' }}
        @break
    @case('user.updated')
        изменил пользователя {{ $entry['was'] ? $entry['was'].' → ' : '' }}{{ $entry['target'] }}{{ $entry['admin'] === null ? '' : ($entry['admin'] ? ', выдал права админа' : ', снял права админа') }}
        @break
    @case('user.key_viewed')
        посмотрел ключ пользователя {{ $entry['target'] }}
        @break
    @case('user.key_reissued')
        перевыпустил ключ пользователя {{ $entry['target'] }}
        @break
    @case('user.deleted')
        удалил пользователя {{ $entry['target'] }}
        @break
@endswitch
