<?php

// Only the page lookup is overridden: the pages live in `resources/js/pages`
// (lowercase), which a case-sensitive filesystem tells apart from the package's
// default `resources/js/Pages`.
return [

    'page_paths' => [
        resource_path('js/pages'),
    ],

    'testing' => [
        'ensure_pages_exist' => true,
        'page_paths' => [
            resource_path('js/pages'),
        ],
        'page_extensions' => ['js', 'jsx', 'svelte', 'ts', 'tsx', 'vue'],
    ],

];
