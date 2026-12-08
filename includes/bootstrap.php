<?php
declare(strict_types=1);

const GC_LOGIN_URL = 'https://vmt.tail7e5fd1.ts.net/gcmp/login.php';
const GC_REGISTER_URL = 'https://vmt.tail7e5fd1.ts.net/gcmp/register.php';

$isHttps = isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off';
ini_set('session.use_strict_mode', '1');
session_name('gamecreators_session');
session_set_cookie_params([
    'lifetime' => 0,
    'path' => '/',
    'secure' => $isHttps,
    'httponly' => true,
    'samesite' => 'Lax',
]);
if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}

function gc_current_user(): ?array
{
    if (!isset($_SESSION['gc_user_id'], $_SESSION['gc_username'], $_SESSION['gc_role'])) {
        return null;
    }

    return [
        'id' => (int) $_SESSION['gc_user_id'],
        'username' => (string) $_SESSION['gc_username'],
        'role' => (string) $_SESSION['gc_role'],
    ];
}

function gc_csrf_token(): string
{
    if (!isset($_SESSION['gc_csrf'])) {
        $_SESSION['gc_csrf'] = bin2hex(random_bytes(32));
    }

    return (string) $_SESSION['gc_csrf'];
}

function gc_h(string $value): string
{
    return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function gc_page_start(string $title): void
{
    $user = gc_current_user();
    $safeTitle = gc_h($title);
    $username = $user === null ? '' : gc_h($user['username']);
    $navAccount = $user === null
        ? '<a href="' . GC_LOGIN_URL . '" target="_blank" rel="noopener noreferrer">Log in</a><a class="button" href="' . GC_REGISTER_URL . '" target="_blank" rel="noopener noreferrer">Join</a>'
        : '<a href="creator.php?username=' . rawurlencode($user['username']) . '">Profile</a><a href="dashboard.php">' . $username . '\'s studio</a>' .
          ($user['role'] === 'admin' ? '<a href="admin.php">Moderation</a>' : '') .
          '<form class="nav-logout" method="post" data-api-form="logout" data-redirect="index.html"><button type="submit">Log out</button></form>';
    $csrf = gc_h(gc_csrf_token());

    echo '<!doctype html><html lang="en"><head><meta charset="utf-8">';
    echo '<meta name="viewport" content="width=device-width, initial-scale=1">';
    echo '<meta name="csrf-token" content="' . $csrf . '">';
    echo '<title>' . $safeTitle . ' — GameCreators</title>';
    echo '<link rel="stylesheet" href="assets/app.css"></head><body>';
    echo '<header class="app-header"><a class="app-brand" href="index.html"><span>✳</span> GameCreators</a>';
    echo '<nav aria-label="Main navigation"><a href="games.php">Discover</a><a href="community.php">Community</a><a href="games.php?category=Adventure">Categories</a>';
    echo '<a href="submit.php">Submit a game</a>' . $navAccount . '</nav></header>';
    echo '<main class="app-main">';
}

function gc_page_end(): void
{
    $appScriptVersion = (string) filemtime(__DIR__ . '/../assets/app.js');
    echo '</main><footer class="app-footer"><a href="index.html">GameCreators</a><span>Made for people who make games.</span>';
    echo '<a href="community.php">Community forum</a></footer><script src="assets/app.js?v=' . $appScriptVersion . '" defer></script></body></html>';
}
