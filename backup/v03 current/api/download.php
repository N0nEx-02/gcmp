<?php
declare(strict_types=1);
require_once __DIR__ . '/../includes/bootstrap.php';

if (gc_current_user() === null) {
    http_response_code(401);
    exit('Please sign in to download games.');
}

$id = filter_var($_GET['id'] ?? null, FILTER_VALIDATE_INT);
if ($id === false || $id === null || $id < 1) {
    http_response_code(400);
    exit('Invalid game ID.');
}

require_once __DIR__ . '/db.php';
$pdo = gc_db();
$statement = $pdo->prepare(
    "SELECT download_path FROM games WHERE id = ? AND status = 'published'"
);
$statement->execute([$id]);
$game = $statement->fetch();

if (!$game || ($game['download_path'] ?? '') === '') {
    http_response_code(404);
    exit('Download not available.');
}

$relativePath = (string) $game['download_path'];
if (str_contains($relativePath, '\\') || str_contains($relativePath, "\0") || str_contains($relativePath, '?') || str_contains($relativePath, '#')) {
    http_response_code(400);
    exit('Invalid download path.');
}
$candidate = realpath(dirname(__DIR__) . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, ltrim($relativePath, '/')));
$root = realpath(dirname(__DIR__) . DIRECTORY_SEPARATOR . 'uploads');
if ($candidate === false || $root === false || !str_starts_with($candidate, rtrim($root, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR) || !is_file($candidate)) {
    http_response_code(404);
    exit('Download file not found.');
}

$filename = basename($candidate);
header('X-Content-Type-Options: nosniff');
header('Content-Type: application/octet-stream');
header('Content-Disposition: attachment; filename="' . rawurlencode($filename) . '"');
header('Content-Length: ' . (string) filesize($candidate));
readfile($candidate);
