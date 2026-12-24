<?php

// Only the page folder differs from the package's defaults: this app keeps its pages in resources/js/pages (lower case).
// The package looks in resources/js/Pages. A case-insensitive file system (macOS) hides the difference; Linux (GitHub's
// runners) does not, and every assertInertia() call then fails with "Inertia page component file ... does not exist".
// The package merges its own config/inertia.php one level deep, so the whole 'testing' block is given here, not only its path.

return [
    'page_paths' => [
        resource_path('js/pages'),
    ],

    'testing' => [
        'ensure_pages_exist' => true,
        'page_paths' => [
            resource_path('js/pages'),
            // Pages held out of the build (their folder is not served and not bundled): see held/holiday-lights/README.md.
            base_path('held/holiday-lights/js/pages'),
        ],
        'page_extensions' => ['js', 'jsx', 'svelte', 'ts', 'tsx', 'vue'],
    ],
];
