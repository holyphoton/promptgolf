<?php

declare(strict_types=1);

function app_base_url(): string
{
    static $base = null;
    if (is_string($base)) {
        return $base;
    }

    $configured = rtrim((string) cfg('app_url', ''), '/');
    if ($configured !== '') {
        $base = $configured;
        return $base;
    }

    $https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || ((string) ($_SERVER['SERVER_PORT'] ?? '') === '443')
        || ((string) ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
    $scheme = $https ? 'https' : 'http';
    $host = (string) ($_SERVER['SERVER_NAME'] ?? 'localhost');
    if (!preg_match('/^[A-Za-z0-9.\-]+$/', $host)) {
        $host = 'localhost';
    }
    $port = (int) ($_SERVER['SERVER_PORT'] ?? 0);
    $defaultPort = ($https && $port === 443) || (!$https && $port === 80);
    if ($port > 0 && !$defaultPort) {
        $host .= ':' . $port;
    }

    $script = str_replace('\\', '/', (string) ($_SERVER['SCRIPT_NAME'] ?? '/index.php'));
    $dir = rtrim(str_replace('\\', '/', dirname($script)), '/');
    if ($dir === '/' || $dir === '.' || $dir === '') {
        $dir = '';
    }

    $base = $scheme . '://' . $host . $dir;
    return $base;
}

function layout_head(string $title, string $extraHead = '', string $description = ''): void
{
    $siteName = 'Prompt Golf';
    $fullTitle = ($title === $siteName || $title === 'Lobby')
        ? $siteName . ' — Prompt Engineering As A Sport'
        : $title . ' · ' . $siteName;

    $desc = $description !== ''
        ? $description
        : 'Prompt Golf: Prompt Engineering As A Sport. Prompt in least strokes to get the AI to respond with the correct answer. Lowest score wins.';

    $base = app_base_url();
    $scriptBase = basename((string) ($_SERVER['SCRIPT_NAME'] ?? 'index.php'));
    $canonical = $scriptBase === 'index.php'
        ? $base . '/'
        : $base . '/' . $scriptBase;

    $shareImage = $base . '/assets/img/share.png';
    $favicon = 'assets/img/favicon.svg';
    $repoUrl = 'https://github.com/holyphoton/promptgolf';

    $fullTitleEsc = h($fullTitle);
    $descEsc = h($desc);
    $canonicalEsc = h($canonical);
    $shareEsc = h($shareImage);
    $repoEsc = h($repoUrl);
    $siteEsc = h($siteName);
    $csrfEsc = h(csrf_token());
    $gaId = trim((string) cfg('ga_measurement_id', ''));
    $analyticsHead = '';
    if (preg_match('/^G-[A-Z0-9]+$/i', $gaId)) {
        $analyticsHead = '<meta name="ga-measurement-id" content="' . h($gaId) . '">'
            . '<script src="assets/js/analytics.js" defer></script>';
    }

    echo <<<HTML
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
  <meta name="theme-color" content="#0a0a0a">
  <meta name="color-scheme" content="dark">
  <meta name="csrf-token" content="{$csrfEsc}">
  {$analyticsHead}
  <title>{$fullTitleEsc}</title>
  <meta name="description" content="{$descEsc}">
  <meta name="author" content="Jugal Mistry">
  <meta name="keywords" content="Prompt Golf, prompt engineering, AI game, live event, GPT, Azure OpenAI, leaderboard">
  <meta name="robots" content="index, follow">
  <link rel="canonical" href="{$canonicalEsc}">

  <!-- Open Graph -->
  <meta property="og:type" content="website">
  <meta property="og:site_name" content="{$siteEsc}">
  <meta property="og:title" content="{$fullTitleEsc}">
  <meta property="og:description" content="{$descEsc}">
  <meta property="og:url" content="{$canonicalEsc}">
  <meta property="og:image" content="{$shareEsc}">
  <meta property="og:image:secure_url" content="{$shareEsc}">
  <meta property="og:image:type" content="image/png">
  <meta property="og:image:width" content="1500">
  <meta property="og:image:height" content="604">
  <meta property="og:image:alt" content="Prompt Golf — Prompt Engineering As A Sport">
  <meta property="og:locale" content="en_US">

  <!-- Twitter / X -->
  <meta name="twitter:card" content="summary_large_image">
  <meta name="twitter:site" content="@holy_photon">
  <meta name="twitter:creator" content="@holy_photon">
  <meta name="twitter:title" content="{$fullTitleEsc}">
  <meta name="twitter:description" content="{$descEsc}">
  <meta name="twitter:image" content="{$shareEsc}">
  <meta name="twitter:image:alt" content="Prompt Golf — Prompt Engineering As A Sport">

  <meta name="application-name" content="{$siteEsc}">
  <link rel="image_src" href="{$shareEsc}">
  <link rel="icon" href="{$favicon}" type="image/svg+xml">
  <link rel="apple-touch-icon" href="{$shareEsc}">
  <link rel="alternate" type="text/plain" title="GitHub Repository" href="{$repoEsc}">

  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=IBM+Plex+Mono:wght@400;500;600;700&family=Press+Start+2P&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="lib/animate.min.css">
  <link rel="stylesheet" href="assets/css/style.css">
  {$extraHead}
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
        echo '<form class="logout-form" action="logout.php" method="post">';
        echo '<input type="hidden" name="csrf_token" value="' . h(csrf_token()) . '">';
        echo '<button type="submit" class="logout-btn">Log out</button>';
        echo '</form>';
    }
    echo '</header>';
}

function layout_foot(string $extraJs = ''): void
{
    echo <<<HTML
  <footer class="site-foot">
    <span>MADE BY <a href="https://jugalmistry.com" target="_blank" rel="noopener">JUGAL MISTRY</a></span>
    <span class="sep">/</span>
    <span>CONNECT ON <a href="https://www.x.com/holy_photon" target="_blank" rel="noopener">X</a></span>
  </footer>
  {$extraJs}
</body>
</html>
HTML;
}
