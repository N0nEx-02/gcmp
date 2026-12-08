<?php
declare(strict_types=1);
require_once __DIR__ . '/includes/bootstrap.php';
if (gc_current_user() === null) {
    header('Location: ' . GC_LOGIN_URL);
    exit;
}
gc_page_start('Your studio');
?>
<section data-dashboard aria-live="polite"><p class="empty-state">Loading your studio…</p></section>
<?php gc_page_end(); ?>
