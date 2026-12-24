<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="utf-8">
    <title>Себес, {{ $at }}</title>
    <style>
        @page { margin: 16mm 15mm 18mm; }
        body { font-family: "DejaVu Sans"; font-size: 10pt; line-height: 1.3; color: #1a2a12; margin: 0; }
        .meta { color: #586b4c; font-size: 8.5pt; margin: 0 0 12pt; }
        .costs { margin: 0 0 14pt; font-size: 15pt; font-weight: bold; }
        .costs span { font-size: 9pt; font-weight: normal; color: #586b4c; }
        table { width: 100%; border-collapse: collapse; }
        th, td { text-align: left; vertical-align: top; padding: 5pt 6pt; border-bottom: .5pt solid #d5e2ca; }
        thead th { background: #7cc93a; color: #10200a; font-size: 9pt; border: 0; }
        .group td { font-weight: bold; font-size: 11pt; padding-top: 13pt; border-bottom: 1pt solid #7cc93a; }
        .name { width: 52%; word-wrap: break-word; }
        .num { text-align: right; white-space: nowrap; }
        .result { font-weight: bold; }
    </style>
</head>
<body>
    <p class="costs"><span>Себес in</span> {{ $costs['in'] }}% &nbsp;&nbsp;&nbsp; <span>Себес out</span> {{ $costs['out'] }}%</p>
    <p class="meta">Сохранённые значения на {{ $at }}. Выгрузил: {{ $user }}</p>

    @if ($sections->isEmpty())
        <p>Счетов нет.</p>
    @else
        <table>
            <thead><tr><th class="name">Счёт</th><th>Тип</th><th class="num">Ставка</th><th class="num">Результат</th></tr></thead>
            <tbody>
                @foreach ($sections as $section)
                    @if ($section['group'] || count($sections) > 1)
                        <tr class="group"><td colspan="4">{{ $section['group']?->name() ?? 'Без группы' }}</td></tr>
                    @endif
                    @foreach ($section['accounts'] as $account)
                        <tr>
                            <td class="name">{{ $account->name() }}</td>
                            <td>{{ $account->direction() }}</td>
                            <td class="num">{{ $account->rate() }}</td>
                            <td class="num result">{{ $account->result($costs) }}</td>
                        </tr>
                    @endforeach
                @endforeach
            </tbody>
        </table>
    @endif
</body>
</html>
