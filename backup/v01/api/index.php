<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/bootstrap.php';
require_once __DIR__ . '/db.php';

header('Content-Type: application/json; charset=utf-8');
header('X-Content-Type-Options: nosniff');
header('Cache-Control: no-store');

function api_respond(int $status, array $payload): never
{
    http_response_code($status);
    echo json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    exit;
}

set_exception_handler(static function (Throwable $error): void {
    error_log('GameCreators API error: ' . $error->getMessage());
    api_respond(500, ['error' => 'The request could not be completed. Check the server error log.']);
});

function api_body(): array
{
    $body = json_decode(file_get_contents('php://input'), true);
    if (!is_array($body)) {
        api_respond(400, ['error' => 'Request body must be valid JSON.']);
    }

    return $body;
}

function api_string(array $input, string $key, int $maxLength, bool $required = true): string
{
    $value = $input[$key] ?? '';
    if (!is_string($value)) {
        api_respond(422, ['error' => ucfirst(str_replace('_', ' ', $key)) . ' must be text.']);
    }

    $value = trim($value);
    if (($required && $value === '') || strlen($value) > $maxLength) {
        api_respond(422, ['error' => ucfirst(str_replace('_', ' ', $key)) . ' is required and must be at most ' . $maxLength . ' characters.']);
    }

    return $value;
}

function api_require_user(): array
{
    $user = gc_current_user();
    if ($user === null) {
        api_respond(401, ['error' => 'Please sign in to continue.']);
    }

    return $user;
}

function api_require_admin(): array
{
    $user = api_require_user();
    if ($user['role'] !== 'admin') {
        api_respond(403, ['error' => 'Administrator access is required.']);
    }

    return $user;
}

function api_check_csrf(): void
{
    $provided = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '';
    $expected = $_SESSION['gc_csrf'] ?? '';
    if (!is_string($provided) || !is_string($expected) || $expected === '' || !hash_equals($expected, $provided)) {
        api_respond(419, ['error' => 'Your session expired. Reload the page and try again.']);
    }
}

function api_local_file(string $url, array $extensions): bool
{
    if ($url === '' || str_starts_with($url, '//') || str_contains($url, '\\') || str_contains($url, "\0")) {
        return false;
    }
    if (str_contains($url, '?') || str_contains($url, '#')) {
        return false;
    }

    $decoded = rawurldecode($url);
    if (str_contains($decoded, '\\') || str_contains($decoded, "\0")) {
        return false;
    }

    $documentRoot = realpath((string) ($_SERVER['DOCUMENT_ROOT'] ?? ''));
    if ($documentRoot === false) {
        return false;
    }

    if (str_starts_with($decoded, '/')) {
        $candidate = realpath($documentRoot . DIRECTORY_SEPARATOR . ltrim($decoded, '/'));
        $localUrl = true;
    } elseif (preg_match('/^https:\/\//i', $url) === 1) {
        $parts = parse_url($url);
        return is_array($parts)
            && isset($parts['host'])
            && !isset($parts['user'])
            && !isset($parts['pass'])
            && filter_var($url, FILTER_VALIDATE_URL) !== false;
    } else {
        $candidate = realpath(dirname(__DIR__) . DIRECTORY_SEPARATOR . $decoded);
        $localUrl = true;
    }

    if (!$localUrl || $candidate === false || !is_file($candidate)) {
        return false;
    }

    $rootPrefix = rtrim($documentRoot, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR;
    if (!str_starts_with($candidate, $rootPrefix)) {
        return false;
    }

    return in_array(strtolower(pathinfo($candidate, PATHINFO_EXTENSION)), $extensions, true);
}

function api_validate_game_url(string $url): string
{
    if (preg_match('/^https:\/\//i', $url) === 1) {
        $parts = parse_url($url);
        if (!is_array($parts) || !isset($parts['host']) || isset($parts['user']) || isset($parts['pass']) || filter_var($url, FILTER_VALIDATE_URL) === false) {
            api_respond(422, ['error' => 'Enter a valid HTTPS game link without embedded credentials.']);
        }

        return $url;
    }

    if (!api_local_file($url, ['html', 'htm'])) {
        api_respond(422, ['error' => 'Local game links must point to an existing HTML page inside the web root.']);
    }

    return $url;
}

function api_validate_cover_url(string $url): string
{
    if ($url === '') {
        return '';
    }
    if (preg_match('/^https:\/\//i', $url) === 1) {
        $parts = parse_url($url);
        if (is_array($parts) && isset($parts['host']) && !isset($parts['user']) && !isset($parts['pass']) && filter_var($url, FILTER_VALIDATE_URL) !== false) {
            return $url;
        }
    } elseif (api_local_file($url, ['png', 'jpg', 'jpeg', 'webp', 'gif'])) {
        return $url;
    }

    api_respond(422, ['error' => 'Cover images must use HTTPS or point to an existing local image file.']);
}

function api_game_slug(string $title): string
{
    $slug = strtolower((string) preg_replace('/[^a-z0-9]+/i', '-', $title));
    $slug = trim($slug, '-');
    if ($slug === '') {
        $slug = 'game';
    }

    return substr($slug, 0, 120) . '-' . bin2hex(random_bytes(4));
}

function api_game_list(PDO $pdo, array $filters = []): array
{
    $sql = "SELECT g.id, g.title, g.slug, g.description, g.category, g.game_url, g.cover_url,
                   g.created_at, u.username AS creator_username,
                   stats.average_rating, COALESCE(stats.review_count, 0) AS review_count
            FROM games g
            JOIN users u ON u.id = g.creator_id
            LEFT JOIN (
                SELECT game_id, ROUND(AVG(rating), 1) AS average_rating, COUNT(*) AS review_count
                FROM reviews WHERE status = 'visible' GROUP BY game_id
            ) stats ON stats.game_id = g.id
            WHERE g.status = 'published'";
    $params = [];
    if (($filters['category'] ?? '') !== '') {
        $sql .= ' AND g.category = ?';
        $params[] = $filters['category'];
    }
    if (($filters['creator_id'] ?? '') !== '') {
        $sql .= ' AND g.creator_id = ?';
        $params[] = $filters['creator_id'];
    }
    if (($filters['query'] ?? '') !== '') {
        $sql .= ' AND (g.title LIKE ? OR g.description LIKE ? OR g.category LIKE ?)';
        $search = '%' . $filters['query'] . '%';
        array_push($params, $search, $search, $search);
    }
    $sql .= ' ORDER BY g.created_at DESC LIMIT 100';

    $statement = $pdo->prepare($sql);
    $statement->execute($params);
    return $statement->fetchAll();
}

try {
    $pdo = gc_db();
} catch (Throwable $error) {
    error_log('GameCreators database connection failed: ' . $error->getMessage());
    api_respond(503, ['error' => 'The database is unavailable. Check api/config.local.php, import api/schema.sql, and enable PHP pdo_mysql.']);
}

$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
$action = (string) ($_GET['action'] ?? '');
$user = gc_current_user();

if ($method === 'GET' && $action === 'me') {
    api_respond(200, ['user' => $user]);
}

if ($method === 'GET' && $action === 'forum-threads') {
    $category = trim((string) ($_GET['category'] ?? ''));
    $query = trim((string) ($_GET['q'] ?? ''));
    $categories = ['General', 'Showcase', 'Help', 'Feedback', 'Announcements'];
    if (($category !== '' && !in_array($category, $categories, true)) || strlen($query) > 100) {
        api_respond(422, ['error' => 'Invalid forum filters.']);
    }

    $conditions = [];
    $params = [];
    if ($user === null || $user['role'] !== 'admin') {
        $conditions[] = "t.status = 'visible'";
    }
    if ($category !== '') {
        $conditions[] = 't.category = ?';
        $params[] = $category;
    }
    if ($query !== '') {
        $conditions[] = '(t.title LIKE ? OR t.body LIKE ? OR u.username LIKE ?)';
        $search = '%' . $query . '%';
        array_push($params, $search, $search, $search);
    }
    $where = $conditions === [] ? '' : 'WHERE ' . implode(' AND ', $conditions);
    $statement = $pdo->prepare(
        "SELECT t.id, t.title, t.category, t.status, t.is_locked, t.created_at, t.updated_at,
                u.id AS author_id, u.username AS author,
                COALESCE(reply_stats.reply_count, 0) AS reply_count,
                reply_stats.latest_reply_at
         FROM forum_threads t
         JOIN users u ON u.id = t.user_id
         LEFT JOIN (
             SELECT thread_id, COUNT(*) AS reply_count, MAX(created_at) AS latest_reply_at
             FROM forum_replies WHERE status = 'visible' GROUP BY thread_id
         ) reply_stats ON reply_stats.thread_id = t.id
         {$where}
         ORDER BY COALESCE(reply_stats.latest_reply_at, t.created_at) DESC, t.created_at DESC
         LIMIT 100"
    );
    $statement->execute($params);
    api_respond(200, ['threads' => $statement->fetchAll(), 'viewer' => $user]);
}

if ($method === 'GET' && $action === 'forum-thread') {
    $threadId = filter_var($_GET['id'] ?? null, FILTER_VALIDATE_INT);
    if ($threadId === false || $threadId === null || $threadId < 1) {
        api_respond(422, ['error' => 'A valid discussion ID is required.']);
    }
    $isAdmin = $user !== null && $user['role'] === 'admin';
    $statement = $pdo->prepare(
        'SELECT t.id, t.user_id, t.title, t.category, t.body, t.status, t.is_locked, t.created_at,
                u.username AS author
         FROM forum_threads t JOIN users u ON u.id = t.user_id
         WHERE t.id = ?'
    );
    $statement->execute([$threadId]);
    $thread = $statement->fetch();
    if (!$thread || ($thread['status'] !== 'visible' && !$isAdmin)) {
        api_respond(404, ['error' => 'Discussion not found.']);
    }

    $replies = $pdo->prepare(
        'SELECT r.id, r.user_id, r.body, r.status, r.created_at, u.username AS author
         FROM forum_replies r JOIN users u ON u.id = r.user_id
         WHERE r.thread_id = ?' . ($isAdmin ? '' : " AND r.status = 'visible'") . '
         ORDER BY r.created_at ASC LIMIT 500'
    );
    $replies->execute([$threadId]);
    api_respond(200, ['thread' => $thread, 'replies' => $replies->fetchAll(), 'viewer' => $user]);
}

if ($method === 'GET' && $action === 'games') {
    $query = trim((string) ($_GET['q'] ?? ''));
    $category = trim((string) ($_GET['category'] ?? ''));
    if (strlen($query) > 100 || strlen($category) > 40) {
        api_respond(422, ['error' => 'Search filters are too long.']);
    }
    api_respond(200, ['games' => api_game_list($pdo, ['query' => $query, 'category' => $category])]);
}

if ($method === 'GET' && $action === 'game') {
    $id = filter_var($_GET['id'] ?? null, FILTER_VALIDATE_INT);
    if ($id === false || $id === null || $id < 1) {
        api_respond(422, ['error' => 'A valid game ID is required.']);
    }
    $statement = $pdo->prepare(
        "SELECT g.id, g.title, g.slug, g.description, g.category, g.game_url, g.cover_url,
                g.creator_id, u.username AS creator_username,
                stats.average_rating, COALESCE(stats.review_count, 0) AS review_count
         FROM games g JOIN users u ON u.id = g.creator_id
         LEFT JOIN (
             SELECT game_id, ROUND(AVG(rating), 1) AS average_rating, COUNT(*) AS review_count
             FROM reviews WHERE status = 'visible' GROUP BY game_id
         ) stats ON stats.game_id = g.id
         WHERE g.id = ? AND g.status = 'published'
         "
    );
    $statement->execute([$id]);
    $game = $statement->fetch();
    if (!$game) {
        api_respond(404, ['error' => 'Game not found.']);
    }

    $reviews = $pdo->prepare(
        "SELECT r.id, r.rating, r.body, r.created_at, u.username
         FROM reviews r JOIN users u ON u.id = r.user_id
         WHERE r.game_id = ? AND r.status = 'visible'
         ORDER BY r.created_at DESC LIMIT 100"
    );
    $reviews->execute([$id]);
    $comments = $pdo->prepare(
        "SELECT c.id, c.body, c.created_at, u.username
         FROM comments c JOIN users u ON u.id = c.user_id
         WHERE c.game_id = ? AND c.status = 'visible'
         ORDER BY c.created_at DESC LIMIT 100"
    );
    $comments->execute([$id]);
    $isFavorite = false;
    $isCreator = false;
    if ($user !== null) {
        $favorite = $pdo->prepare('SELECT 1 FROM favorites WHERE user_id = ? AND game_id = ?');
        $favorite->execute([$user['id'], $id]);
        $isFavorite = (bool) $favorite->fetchColumn();
        $isCreator = (int) $game['creator_id'] === $user['id'];
    }
    api_respond(200, [
        'game' => $game,
        'reviews' => $reviews->fetchAll(),
        'comments' => $comments->fetchAll(),
        'viewer' => $user,
        'is_favorite' => $isFavorite,
        'is_creator' => $isCreator,
    ]);
}

if ($method === 'GET' && $action === 'creator') {
    $username = trim((string) ($_GET['username'] ?? ''));
    $statement = $pdo->prepare('SELECT id, username, bio, created_at FROM users WHERE username = ?');
    $statement->execute([$username]);
    $creator = $statement->fetch();
    if (!$creator) {
        api_respond(404, ['error' => 'Creator not found.']);
    }
    $isFollowing = false;
    if ($user !== null && $user['id'] !== (int) $creator['id']) {
        $follow = $pdo->prepare('SELECT 1 FROM follows WHERE follower_id = ? AND creator_id = ?');
        $follow->execute([$user['id'], $creator['id']]);
        $isFollowing = (bool) $follow->fetchColumn();
    }
    api_respond(200, [
        'creator' => $creator,
        'games' => api_game_list($pdo, ['creator_id' => (int) $creator['id']]),
        'viewer' => $user,
        'is_following' => $isFollowing,
    ]);
}

if ($method === 'GET' && $action === 'dashboard') {
    $user = api_require_user();
    $profile = $pdo->prepare('SELECT id, username, bio, role FROM users WHERE id = ?');
    $profile->execute([$user['id']]);
    $games = $pdo->prepare(
        'SELECT id, title, category, status, moderation_note, updated_at FROM games WHERE creator_id = ? ORDER BY updated_at DESC'
    );
    $games->execute([$user['id']]);
    $favorites = $pdo->prepare(
        "SELECT g.id, g.title, g.slug, g.description, g.category, g.game_url, g.cover_url, g.created_at,
                u.username AS creator_username,
                stats.average_rating, COALESCE(stats.review_count, 0) AS review_count
         FROM favorites f JOIN games g ON g.id = f.game_id
         JOIN users u ON u.id = g.creator_id
         LEFT JOIN (
             SELECT game_id, ROUND(AVG(rating), 1) AS average_rating, COUNT(*) AS review_count
             FROM reviews WHERE status = 'visible' GROUP BY game_id
         ) stats ON stats.game_id = g.id
         WHERE f.user_id = ? AND g.status = 'published'
         ORDER BY f.created_at DESC"
    );
    $favorites->execute([$user['id']]);
    $follows = $pdo->prepare(
        'SELECT u.id, u.username, u.bio FROM follows f JOIN users u ON u.id = f.creator_id WHERE f.follower_id = ? ORDER BY f.created_at DESC'
    );
    $follows->execute([$user['id']]);
    api_respond(200, [
        'user' => $profile->fetch(),
        'games' => $games->fetchAll(),
        'favorites' => $favorites->fetchAll(),
        'follows' => $follows->fetchAll(),
    ]);
}

if ($method === 'GET' && $action === 'game-edit') {
    $user = api_require_user();
    $id = filter_var($_GET['id'] ?? null, FILTER_VALIDATE_INT);
    if ($id === false || $id === null || $id < 1) {
        api_respond(422, ['error' => 'A valid game ID is required.']);
    }
    $statement = $pdo->prepare(
        'SELECT id, title, description, category, game_url, cover_url FROM games WHERE id = ? AND creator_id = ?'
    );
    $statement->execute([$id, $user['id']]);
    $game = $statement->fetch();
    if (!$game) {
        api_respond(404, ['error' => 'That game listing was not found.']);
    }
    api_respond(200, ['game' => $game]);
}

if ($method === 'GET' && $action === 'admin') {
    api_require_admin();
    $games = $pdo->query(
        "SELECT g.id, g.title, g.description, g.category, g.game_url, g.status, g.created_at, u.username AS creator_username
         FROM games g JOIN users u ON u.id = g.creator_id
         WHERE g.status IN ('pending', 'hidden') ORDER BY g.created_at ASC LIMIT 100"
    );
    $reports = $pdo->query(
        "SELECT r.id, r.target_type, r.target_id, r.reason, r.created_at, u.username AS reporter_username
         FROM reports r JOIN users u ON u.id = r.reporter_id
         WHERE r.status = 'open' ORDER BY r.created_at ASC LIMIT 100"
    );
    $content = [];
    foreach (['comments', 'reviews'] as $table) {
        $ratingColumn = $table === 'reviews' ? ', rating' : '';
        $stmt = $pdo->query(
            "SELECT id, body, game_id, status, created_at{$ratingColumn} FROM {$table} ORDER BY created_at DESC LIMIT 100"
        );
        $content[$table] = $stmt->fetchAll();
    }
    api_respond(200, [
        'games' => $games->fetchAll(),
        'reports' => $reports->fetchAll(),
        'content' => $content,
    ]);
}

if (!in_array($method, ['POST'], true)) {
    api_respond(405, ['error' => 'This method is not supported.']);
}
api_check_csrf();
$input = api_body();

if ($action === 'forum-thread-create') {
    $author = api_require_user();
    $title = api_string($input, 'title', 120);
    $category = api_string($input, 'category', 20);
    $body = api_string($input, 'body', 10000);
    $categories = ['General', 'Showcase', 'Help', 'Feedback', 'Announcements'];
    if (!in_array($category, $categories, true)) {
        api_respond(422, ['error' => 'Choose a valid discussion category.']);
    }
    if ($category === 'Announcements' && $author['role'] !== 'admin') {
        api_respond(403, ['error' => 'Only administrators can post announcements.']);
    }
    $statement = $pdo->prepare(
        'INSERT INTO forum_threads (user_id, title, category, body) VALUES (?, ?, ?, ?)'
    );
    $statement->execute([$author['id'], $title, $category, $body]);
    api_respond(201, ['id' => (int) $pdo->lastInsertId(), 'message' => 'Discussion created.']);
}

if ($action === 'forum-reply') {
    $author = api_require_user();
    $threadId = filter_var($input['thread_id'] ?? null, FILTER_VALIDATE_INT);
    $body = api_string($input, 'body', 10000);
    if ($threadId === false || $threadId === null || $threadId < 1) {
        api_respond(422, ['error' => 'Choose a valid discussion.']);
    }
    $threadCheck = $pdo->prepare(
        "SELECT status, is_locked FROM forum_threads WHERE id = ?"
    );
    $threadCheck->execute([$threadId]);
    $thread = $threadCheck->fetch();
    if (!$thread || $thread['status'] !== 'visible') {
        api_respond(404, ['error' => 'Discussion not found.']);
    }
    if ((bool) $thread['is_locked'] && $author['role'] !== 'admin') {
        api_respond(403, ['error' => 'This discussion is locked.']);
    }
    $statement = $pdo->prepare(
        'INSERT INTO forum_replies (thread_id, user_id, body) VALUES (?, ?, ?)'
    );
    $statement->execute([$threadId, $author['id'], $body]);
    api_respond(201, ['message' => 'Reply posted.']);
}

if ($action === 'forum-moderate') {
    api_require_admin();
    $type = api_string($input, 'content_type', 10);
    $contentId = filter_var($input['content_id'] ?? null, FILTER_VALIDATE_INT);
    $status = $input['status'] ?? '';
    $tables = ['thread' => 'forum_threads', 'reply' => 'forum_replies'];
    if (!isset($tables[$type]) || $contentId === false || $contentId === null || $contentId < 1 || !in_array($status, ['visible', 'hidden'], true)) {
        api_respond(422, ['error' => 'Invalid forum moderation action.']);
    }
    $statement = $pdo->prepare("UPDATE {$tables[$type]} SET status = ? WHERE id = ?");
    $statement->execute([$status, $contentId]);
    if ($statement->rowCount() !== 1) {
        api_respond(404, ['error' => 'That forum post was not found.']);
    }
    api_respond(200, ['message' => 'Forum post visibility updated.']);
}

if ($action === 'forum-lock') {
    api_require_admin();
    $threadId = filter_var($input['thread_id'] ?? null, FILTER_VALIDATE_INT);
    $locked = $input['is_locked'] ?? null;
    if ($threadId === false || $threadId === null || $threadId < 1 || !in_array($locked, ['0', '1', 0, 1], true)) {
        api_respond(422, ['error' => 'Invalid discussion lock action.']);
    }
    $statement = $pdo->prepare('UPDATE forum_threads SET is_locked = ? WHERE id = ?');
    $statement->execute([(int) $locked, $threadId]);
    if ($statement->rowCount() !== 1) {
        api_respond(404, ['error' => 'Discussion not found.']);
    }
    api_respond(200, ['message' => (int) $locked === 1 ? 'Discussion locked.' : 'Discussion unlocked.']);
}

if ($action === 'register') {
    $username = api_string($input, 'username', 32);
    $email = strtolower(api_string($input, 'email', 254));
    $password = $input['password'] ?? null;
    if (preg_match('/^[A-Za-z0-9_]{3,32}$/', $username) !== 1) {
        api_respond(422, ['error' => 'Username must be 3–32 letters, numbers, or underscores.']);
    }
    if (filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
        api_respond(422, ['error' => 'Enter a valid email address.']);
    }
    if (!is_string($password) || strlen($password) < 12 || strlen($password) > 72) {
        api_respond(422, ['error' => 'Password must be at least 12 and no more than 72 bytes.']);
    }
    try {
        $statement = $pdo->prepare('INSERT INTO users (username, email, password_hash) VALUES (?, ?, ?)');
        $statement->execute([$username, $email, password_hash($password, PASSWORD_DEFAULT)]);
    } catch (PDOException $error) {
        if ($error->getCode() === '23000') {
            api_respond(409, ['error' => 'That username or email is already in use.']);
        }
        throw $error;
    }
    session_regenerate_id(true);
    $_SESSION['gc_user_id'] = (int) $pdo->lastInsertId();
    $_SESSION['gc_username'] = $username;
    $_SESSION['gc_role'] = 'user';
    $_SESSION['gc_csrf'] = bin2hex(random_bytes(32));
    api_respond(201, ['message' => 'Account created. Welcome to GameCreators.']);
}

if ($action === 'login') {
    $email = strtolower(api_string($input, 'email', 254));
    $password = $input['password'] ?? '';
    if (!is_string($password) || strlen($password) > 72) {
        api_respond(422, ['error' => 'Invalid sign-in details.']);
    }
    $statement = $pdo->prepare('SELECT id, username, password_hash, role FROM users WHERE email = ? LIMIT 1');
    $statement->execute([$email]);
    $account = $statement->fetch();
    if (!$account || !password_verify($password, $account['password_hash'])) {
        api_respond(401, ['error' => 'Email or password is incorrect.']);
    }
    session_regenerate_id(true);
    $_SESSION['gc_user_id'] = (int) $account['id'];
    $_SESSION['gc_username'] = $account['username'];
    $_SESSION['gc_role'] = $account['role'];
    $_SESSION['gc_csrf'] = bin2hex(random_bytes(32));
    api_respond(200, ['message' => 'You are signed in.']);
}

if ($action === 'logout') {
    $_SESSION = [];
    if (ini_get('session.use_cookies')) {
        $params = session_get_cookie_params();
        setcookie(session_name(), '', [
            'expires' => time() - 42000,
            'path' => $params['path'],
            'domain' => $params['domain'],
            'secure' => $params['secure'],
            'httponly' => $params['httponly'],
            'samesite' => $params['samesite'],
        ]);
    }
    session_destroy();
    api_respond(200, ['message' => 'You are signed out.']);
}

if ($action === 'game-save') {
    $user = api_require_user();
    $id = filter_var($input['game_id'] ?? null, FILTER_VALIDATE_INT);
    $title = api_string($input, 'title', 120);
    $description = api_string($input, 'description', 5000);
    $category = api_string($input, 'category', 40);
    $gameUrl = api_validate_game_url(api_string($input, 'game_url', 2048));
    $coverUrl = api_validate_cover_url(api_string($input, 'cover_url', 2048, false));
    $categories = ['Action', 'Adventure', 'Arcade', 'Creative', 'Puzzle', 'Roguelike', 'Platformer', 'Other'];
    if (!in_array($category, $categories, true)) {
        api_respond(422, ['error' => 'Choose a category from the list.']);
    }
    if ($id !== false && $id !== null) {
        if ($id < 1) {
            api_respond(422, ['error' => 'Invalid game ID.']);
        }
        $statement = $pdo->prepare(
            "UPDATE games SET title = ?, description = ?, category = ?, game_url = ?, cover_url = ?,
                              status = 'pending', moderation_note = '', moderated_by = NULL
             WHERE id = ? AND creator_id = ?"
        );
        $statement->execute([$title, $description, $category, $gameUrl, $coverUrl, $id, $user['id']]);
        if ($statement->rowCount() === 0) {
            $check = $pdo->prepare('SELECT 1 FROM games WHERE id = ? AND creator_id = ?');
            $check->execute([$id, $user['id']]);
            if (!$check->fetchColumn()) {
                api_respond(404, ['error' => 'That game listing was not found.']);
            }
        }
        api_respond(200, ['message' => 'Listing saved and sent for moderation.']);
    }
    $statement = $pdo->prepare(
        'INSERT INTO games (creator_id, title, slug, description, category, game_url, cover_url)
         VALUES (?, ?, ?, ?, ?, ?, ?)'
    );
    $statement->execute([$user['id'], $title, api_game_slug($title), $description, $category, $gameUrl, $coverUrl]);
    api_respond(201, ['message' => 'Game submitted. It will appear publicly after moderation.']);
}

if ($action === 'profile-save') {
    $user = api_require_user();
    $bio = api_string($input, 'bio', 1000, false);
    $statement = $pdo->prepare('UPDATE users SET bio = ? WHERE id = ?');
    $statement->execute([$bio, $user['id']]);
    api_respond(200, ['message' => 'Your profile has been updated.']);
}

if ($action === 'review') {
    $user = api_require_user();
    $gameId = filter_var($input['game_id'] ?? null, FILTER_VALIDATE_INT);
    $rating = filter_var($input['rating'] ?? null, FILTER_VALIDATE_INT);
    $body = api_string($input, 'body', 1000, false);
    if ($gameId === false || $gameId === null || $gameId < 1 || $rating === false || $rating < 1 || $rating > 5) {
        api_respond(422, ['error' => 'Choose a game and a rating from 1 to 5.']);
    }
    $allowed = $pdo->prepare("SELECT 1 FROM games WHERE id = ? AND status = 'published'");
    $allowed->execute([$gameId]);
    if (!$allowed->fetchColumn()) {
        api_respond(404, ['error' => 'Game not found.']);
    }
    $statement = $pdo->prepare(
        "INSERT INTO reviews (game_id, user_id, rating, body) VALUES (?, ?, ?, ?)
         ON DUPLICATE KEY UPDATE rating = VALUES(rating), body = VALUES(body), status = 'visible'"
    );
    $statement->execute([$gameId, $user['id'], $rating, $body]);
    api_respond(201, ['message' => 'Your review was saved.']);
}

if ($action === 'comment') {
    $user = api_require_user();
    $gameId = filter_var($input['game_id'] ?? null, FILTER_VALIDATE_INT);
    $body = api_string($input, 'body', 2000);
    if ($gameId === false || $gameId === null || $gameId < 1) {
        api_respond(422, ['error' => 'A valid game is required.']);
    }
    $allowed = $pdo->prepare("SELECT 1 FROM games WHERE id = ? AND status = 'published'");
    $allowed->execute([$gameId]);
    if (!$allowed->fetchColumn()) {
        api_respond(404, ['error' => 'Game not found.']);
    }
    $statement = $pdo->prepare('INSERT INTO comments (game_id, user_id, body) VALUES (?, ?, ?)');
    $statement->execute([$gameId, $user['id'], $body]);
    api_respond(201, ['message' => 'Your comment was posted.']);
}

if ($action === 'favorite') {
    $user = api_require_user();
    $gameId = filter_var($input['game_id'] ?? null, FILTER_VALIDATE_INT);
    if ($gameId === false || $gameId === null || $gameId < 1) {
        api_respond(422, ['error' => 'A valid game is required.']);
    }
    $check = $pdo->prepare("SELECT 1 FROM games WHERE id = ? AND status = 'published'");
    $check->execute([$gameId]);
    if (!$check->fetchColumn()) {
        api_respond(404, ['error' => 'Game not found.']);
    }
    $delete = $pdo->prepare('DELETE FROM favorites WHERE user_id = ? AND game_id = ?');
    $delete->execute([$user['id'], $gameId]);
    if ($delete->rowCount() === 0) {
        $insert = $pdo->prepare('INSERT INTO favorites (user_id, game_id) VALUES (?, ?)');
        $insert->execute([$user['id'], $gameId]);
        api_respond(201, ['message' => 'Added to favorites.']);
    }
    api_respond(200, ['message' => 'Removed from favorites.']);
}

if ($action === 'follow') {
    $user = api_require_user();
    $creatorId = filter_var($input['creator_id'] ?? null, FILTER_VALIDATE_INT);
    if ($creatorId === false || $creatorId === null || $creatorId < 1 || $creatorId === $user['id']) {
        api_respond(422, ['error' => 'Choose another creator to follow.']);
    }
    $check = $pdo->prepare('SELECT 1 FROM users WHERE id = ?');
    $check->execute([$creatorId]);
    if (!$check->fetchColumn()) {
        api_respond(404, ['error' => 'Creator not found.']);
    }
    $delete = $pdo->prepare('DELETE FROM follows WHERE follower_id = ? AND creator_id = ?');
    $delete->execute([$user['id'], $creatorId]);
    if ($delete->rowCount() === 0) {
        $insert = $pdo->prepare('INSERT INTO follows (follower_id, creator_id) VALUES (?, ?)');
        $insert->execute([$user['id'], $creatorId]);
        api_respond(201, ['message' => 'You are now following this creator.']);
    }
    api_respond(200, ['message' => 'You unfollowed this creator.']);
}

if ($action === 'report') {
    $user = api_require_user();
    $type = api_string($input, 'target_type', 10);
    $targetId = filter_var($input['target_id'] ?? null, FILTER_VALIDATE_INT);
    $reason = api_string($input, 'reason', 1000);
    $tables = ['game' => 'games', 'review' => 'reviews', 'comment' => 'comments'];
    if (!isset($tables[$type]) || $targetId === false || $targetId === null || $targetId < 1) {
        api_respond(422, ['error' => 'Choose valid content to report.']);
    }
    $table = $tables[$type];
    $target = $pdo->prepare("SELECT 1 FROM {$table} WHERE id = ?");
    $target->execute([$targetId]);
    if (!$target->fetchColumn()) {
        api_respond(404, ['error' => 'That content no longer exists.']);
    }
    $statement = $pdo->prepare('INSERT INTO reports (reporter_id, target_type, target_id, reason) VALUES (?, ?, ?, ?)');
    $statement->execute([$user['id'], $type, $targetId, $reason]);
    api_respond(201, ['message' => 'Your report was sent to the moderators.']);
}

if ($action === 'admin-game') {
    $admin = api_require_admin();
    $gameId = filter_var($input['game_id'] ?? null, FILTER_VALIDATE_INT);
    $status = $input['status'] ?? '';
    $note = api_string($input, 'moderation_note', 500, false);
    if ($gameId === false || $gameId === null || $gameId < 1 || !in_array($status, ['published', 'rejected', 'hidden'], true)) {
        api_respond(422, ['error' => 'Invalid moderation action.']);
    }
    $statement = $pdo->prepare(
        "UPDATE games SET status = ?, moderation_note = ?, moderated_by = ? WHERE id = ? AND status IN ('pending', 'published', 'hidden')"
    );
    $statement->execute([$status, $note, $admin['id'], $gameId]);
    if ($statement->rowCount() !== 1) {
        api_respond(404, ['error' => 'That pending game was not found.']);
    }
    api_respond(200, ['message' => 'Game listing moderated.']);
}

if ($action === 'admin-content') {
    api_require_admin();
    $type = api_string($input, 'content_type', 10);
    $contentId = filter_var($input['content_id'] ?? null, FILTER_VALIDATE_INT);
    $status = $input['status'] ?? '';
    $tables = ['review' => 'reviews', 'comment' => 'comments'];
    if (!isset($tables[$type]) || $contentId === false || $contentId === null || $contentId < 1 || !in_array($status, ['visible', 'hidden'], true)) {
        api_respond(422, ['error' => 'Invalid content moderation action.']);
    }
    $table = $tables[$type];
    $statement = $pdo->prepare("UPDATE {$table} SET status = ? WHERE id = ?");
    $statement->execute([$status, $contentId]);
    if ($statement->rowCount() !== 1) {
        api_respond(404, ['error' => 'That content item was not found.']);
    }
    api_respond(200, ['message' => 'Content visibility updated.']);
}

if ($action === 'admin-report') {
    $admin = api_require_admin();
    $reportId = filter_var($input['report_id'] ?? null, FILTER_VALIDATE_INT);
    $status = $input['status'] ?? '';
    if ($reportId === false || $reportId === null || $reportId < 1 || !in_array($status, ['resolved', 'dismissed'], true)) {
        api_respond(422, ['error' => 'Invalid report action.']);
    }
    $statement = $pdo->prepare(
        "UPDATE reports SET status = ?, reviewed_by = ?, reviewed_at = NOW() WHERE id = ? AND status = 'open'"
    );
    $statement->execute([$status, $admin['id'], $reportId]);
    if ($statement->rowCount() !== 1) {
        api_respond(404, ['error' => 'That open report was not found.']);
    }
    api_respond(200, ['message' => 'Report closed.']);
}

if ($method === 'POST' && !in_array($action, [
    'register', 'login', 'logout', 'game-save', 'review', 'comment', 'favorite',
    'profile-save', 'follow', 'report', 'admin-game', 'admin-content', 'admin-report',
    'forum-thread-create', 'forum-reply', 'forum-moderate', 'forum-lock',
], true)) {
    api_respond(404, ['error' => 'Unknown API action.']);
}

api_respond(404, ['error' => 'Unknown API action.']);
