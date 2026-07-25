<?php

declare(strict_types=1);

function layout_head(string $title, string $extraCss = ''): void
{
    $full = h($title) . ' · Prompt Golf';
    echo <<<HTML
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
  <meta name="theme-color" content="#0a0a0a">
  <title>{$full}</title>
  <link rel="icon" href="assets/img/favicon.svg" type="image/svg+xml">
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=IBM+Plex+Mono:wght@400;500;600;700&family=Press+Start+2P&display=swap" rel="stylesheet"
        onerror="this.onerror=null;this.href='assets/css/fonts-fallback.css';document.documentElement.classList.add('fonts-fallback')">
  <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/animate.css/4.1.1/animate.min.css"
        onerror="this.onerror=null;this.href='lib/animate.min.css'">
  <link rel="stylesheet" href="assets/css/style.css">
  {$extraCss}
</head>
<body>
  <div class="scanlines" aria-hidden="true"></div>
  <div class="noise" aria-hidden="true"></div>
HTML;
}

function layout_nav(string $active = ''): void
{
    $player = function_exists('current_player') ? current_player() : null;
    $name = $player ? h((string) $player['name']) : '';

    $link = static function (string $href, string $label, string $key) use ($active): string {
        $cls = $active === $key ? 'nav-link is-active' : 'nav-link';
        return '<a class="' . $cls . '" href="' . h($href) . '">' . h($label) . '</a>';
    };

    echo '<header class="topbar">';
    echo '<a class="brand" href="index.php">';
    echo '<span class="brand-pixel" aria-hidden="true"></span>';
    echo '<span class="brand-text"><span class="brand-mark">PROMPT</span> GOLF</span>';
    echo '</a>';
    echo '<nav class="nav">';
    echo $link('index.php', 'Lobby', 'lobby');
    if ($player) {
        echo $link('game.php', 'Play', 'game');
    }
    echo $link('leaderboard.php', 'Leaderboard', 'board');
    echo '</nav>';
    if ($player) {
        echo '<div class="player-chip" title="Signed in"><span class="dot"></span>' . $name . '</div>';
    }
    echo '</header>';
}

function layout_foot(string $extraJs = ''): void
{
    echo <<<HTML
  <footer class="site-foot">
    <span>MADE BY <a href="https://jugalmistry.com" target="_blank">JUGAL MISTRY</a></span>
    <span class="sep">/</span>
    <span>CONNECT ON <a href="https://www.x.com/holy_photon" target="_blank">X</a></span>
  </footer>
  {$extraJs}
</body>
</html>
HTML;
}
