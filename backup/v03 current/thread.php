<?php
declare(strict_types=1);
require_once __DIR__ . '/includes/bootstrap.php';
gc_page_start('Discussion');
?>
<p><a class="text-link" href="community.php">← Back to community</a></p>
<section data-forum-thread aria-live="polite"><p class="empty-state">Loading discussion…</p></section>
<?php gc_page_end(); ?>
