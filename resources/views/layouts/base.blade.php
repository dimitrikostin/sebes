<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <title>{{ $title ?? 'Себес' }}</title>
    <link rel="icon" href="/favicon.svg" type="image/svg+xml">
    <link rel="stylesheet" href="/css/app.css?v={{ filemtime(public_path('css/app.css')) }}">
    <script src="/js/app.js?v={{ filemtime(public_path('js/app.js')) }}"></script>
</head>
<body>
    @yield('body')
    <div id="toast" role="status" aria-live="polite"></div>
</body>
</html>
