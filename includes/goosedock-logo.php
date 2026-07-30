<?php
/**
 * GooseDock — Reusable logo functions
 * Brand: Forest #335E52 · Terracotta #c0654a · Fern #6BAE91 · Cream #FCFAF6
 *
 * gdLogoMark($size, $variant)
 *   variant: 'color' (default) | 'mono-dark' | 'mono-light'
 *
 * gdLogoLockup($markSize, $textSize, $variant)
 *   Full mark + GOOSEDOCK wordmark
 *
 * gdWordmark($size, $variant)
 *   Text only
 */

if (!function_exists('gdLogoMark')) {
    function gdLogoMark(int $size = 40, string $variant = 'color'): string
    {
        $src = match($variant) {
            'mono-dark'  => '/assets/branding/logo/goosedock-logo-3d-mono-dark.svg',
            'mono-light' => '/assets/branding/logo/goosedock-logo-3d-mono-light.svg',
            default      => '/assets/img/logo.png',
        };
        $appUrl = defined('APP_URL') ? APP_URL : '';
        return '<img src="' . $appUrl . $src . '" width="' . $size . '" height="' . $size . '" alt="GooseDock" style="display:block;flex-shrink:0">';
    }
}

if (!function_exists('gdLogoLockup')) {
    function gdLogoLockup(int $markSize = 38, float $textSize = 1.2, string $variant = 'color'): string
    {
        $gooseColor = match($variant) {
            'mono-light' => '#FCFAF6',
            default      => '#335E52',
        };
        $dockColor = match($variant) {
            'mono-light' => 'rgba(252,250,246,0.8)',
            'mono-dark'  => '#335E52',
            default      => '#c0654a',
        };

        return '<span style="display:inline-flex;align-items:center;gap:11px;text-decoration:none">'
             . gdLogoMark($markSize, $variant)
             . '<span style="display:inline-flex;flex-direction:column;line-height:1;gap:1px">'
             .   '<span style="font-family:\'Plus Jakarta Sans\',sans-serif;font-weight:900;font-size:' . $textSize . 'rem;'
             .          'letter-spacing:.16em;text-transform:uppercase;line-height:1">'
             .     '<span style="color:' . $gooseColor . '">GOOSE</span>'
             .     '<span style="color:' . $dockColor . ';margin-left:.04em">DOCK</span>'
             .   '</span>'
             . '</span>'
             . '</span>';
    }
}

if (!function_exists('gdWordmark')) {
    function gdWordmark(float $size = 1.5, string $variant = 'color'): string
    {
        $gooseColor = ($variant === 'mono-light') ? '#FCFAF6' : '#335E52';
        $dockColor  = ($variant === 'mono-light') ? 'rgba(252,250,246,0.75)' : '#c0654a';
        return '<span style="font-family:\'Plus Jakarta Sans\',sans-serif;font-weight:900;font-size:' . $size . 'rem;'
             . 'letter-spacing:.16em;text-transform:uppercase;line-height:1">'
             . '<span style="color:' . $gooseColor . '">GOOSE</span>'
             . '<span style="color:' . $dockColor . ';margin-left:.04em">DOCK</span>'
             . '</span>';
    }
}
