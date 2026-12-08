<?php
declare(strict_types=1);
require_once __DIR__ . '/includes/bootstrap.php';
$user = gc_current_user();
gc_page_start('Community');
?>
<section class="page-heading">
  <h1>Community</h1>
  <p>Talk about games, share what you’re making, ask for help, and meet other creators.</p>
</section>

<?php if ($user === null): ?>
  <section class="panel stack">
    <h2 class="section-title">Join the conversation</h2>
    <p>Sign in with your GameCreators account to start a discussion or reply.</p>
    <div class="form-actions"><a class="primary-button" href="<?= GC_LOGIN_URL ?>" target="_blank" rel="noopener noreferrer">Log in</a><a class="text-link" href="<?= GC_REGISTER_URL ?>" target="_blank" rel="noopener noreferrer">Create an account</a></div>
  </section>
<?php else: ?>
  <form class="panel form-grid" data-api-form="forum-thread-create" data-refresh="true">
    <h2 class="section-title">Start a discussion</h2>
    <label class="field">Title
      <input name="title" maxlength="120" required>
    </label>
    <label class="field">Category
      <select name="category" required>
        <option>General</option>
        <option>Showcase</option>
        <option>Help</option>
        <option>Feedback</option>
        <?php if ($user['role'] === 'admin'): ?><option>Announcements</option><?php endif; ?>
      </select>
    </label>
    <label class="field">Message
      <textarea name="body" maxlength="10000" required></textarea>
    </label>
    <div class="form-actions"><button class="primary-button" type="submit">Post discussion</button><p class="form-message" aria-live="polite"></p></div>
  </form>
<?php endif; ?>

<section class="forum-section" aria-labelledby="discussion-heading">
  <div class="section-heading">
    <h2 class="section-title" id="discussion-heading">Recent discussions</h2>
  </div>
  <div class="toolbar">
    <label class="field">Search discussions
      <input class="search-input" type="search" data-forum-search placeholder="Search titles, posts, or creators">
    </label>
    <label class="field">Category
      <select data-forum-category>
        <option value="">All categories</option>
        <option>General</option>
        <option>Showcase</option>
        <option>Help</option>
        <option>Feedback</option>
        <option>Announcements</option>
      </select>
    </label>
  </div>
  <div class="stack" data-forum-list aria-live="polite"><p class="empty-state">Loading discussions…</p></div>
</section>
<?php gc_page_end(); ?>
