<?php
declare(strict_types=1);
require_once __DIR__ . '/includes/bootstrap.php';
$user = gc_current_user();
if ($user === null) {
    header('Location: ' . GC_LOGIN_URL);
    exit;
}
if ($user['role'] !== 'admin') {
    http_response_code(403);
}
gc_page_start('Moderation');
?>
<section class="page-heading">
  <h1>Moderation dashboard</h1>
  <p>Review new listings, resolve reports, and manage community content visibility.</p>
</section>
<section data-admin aria-live="polite"><p class="empty-state">Loading moderation queue…</p></section>
<?php gc_page_end(); ?>
