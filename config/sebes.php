<?php

return [
    // Через сколько часов после входа ключ придётся ввести заново, даже при активной работе.
    'session_hours' => (int) env('SEBES_SESSION_HOURS', 12),

    // Адреса обратного прокси через запятую. Пусто — заголовкам X-Forwarded-* не верим,
    // иначе разрешённый IP можно было бы подделать.
    'trusted_proxies' => array_values(array_filter(array_map('trim', explode(',', (string) env('TRUSTED_PROXIES', ''))))),
];
