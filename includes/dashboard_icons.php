<?php
declare(strict_types=1);

function bk_dashboard_icon(string $name): string
{
    $paths = [
        'mark' => '<path d="M3 4h6a3 3 0 0 1 3 3v13a5 5 0 0 0-4-2H3zM21 4h-6a3 3 0 0 0-3 3v13a5 5 0 0 1 4-2h5z"/>',
        'grid' => '<rect x="3" y="3" width="7" height="7" rx="1"/><rect x="14" y="3" width="7" height="7" rx="1"/><rect x="3" y="14" width="7" height="7" rx="1"/><rect x="14" y="14" width="7" height="7" rx="1"/>',
        'catalog' => '<path d="M4 20h16M5 4h4v12H5zM13 4h3l4 11-3 1z"/>',
        'book' => '<path d="M6 4h13v16H6a2 2 0 0 1 0-4h13M6 4a2 2 0 0 0-2 2v12M9 8h6"/>',
        'people' => '<circle cx="9" cy="8" r="3"/><path d="M3 20v-2a4 4 0 0 1 4-4h4a4 4 0 0 1 4 4v2M16 5a3 3 0 0 1 0 6m2 3a4 4 0 0 1 3 4v2"/>',
        'branch' => '<path d="M4 21V8l8-5 8 5v13H4zm6 0v-5h4v5M8 10h1m3 0h1m3 0h1"/>',
        'loan' => '<path d="M3 8h17l-4-4m5 12H4l4 4m12-12-4 4M4 16l4-4"/>',
        'shield' => '<path d="M12 22s7-4 7-10V5l-7-3-7 3v7c0 6 7 10 7 10zm-3-10 2 2 4-4"/>',
        'profile' => '<circle cx="12" cy="8" r="3"/><path d="M5 20v-2a4 4 0 0 1 4-4h6a4 4 0 0 1 4 4v2"/>',
        'logout' => '<path d="M10 4H5v16h5m4-12 4 4-4 4m4-4H9"/>',
        'arrow' => '<path d="M5 12h13m-5-5 5 5-5 5"/>',
        'plus' => '<path d="M12 5v14m-7-7h14"/>',
        'menu' => '<path d="M4 6h16M4 12h16M4 18h16"/>',
        'alert' => '<circle cx="12" cy="12" r="8"/><path d="M12 8v5m0 3h.01"/>',
    ];

    return isset($paths[$name])
        ? '<svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="1.65" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' . $paths[$name] . '</svg>'
        : '';
}
