<?php

return [
    'component_layout' => 'layouts.app',
    'class_namespace' => 'App\\Livewire',
    'class_path' => app_path('Livewire'),
    'view_path' => resource_path('views/livewire'),
    'inject_assets' => true,

    // Сборка Livewire без eval, чтобы работала строгая политика CSP.
    'csp_safe' => true,

    'pagination_theme' => 'tailwind',
    'payload' => [
        'max_size' => 1024 * 1024,
        'max_nesting_depth' => 10,
        'max_calls' => 50,
        'max_components' => 20,
    ],
];
