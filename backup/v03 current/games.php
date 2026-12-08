<?php
declare(strict_types=1);
require_once __DIR__ . '/includes/bootstrap.php';
gc_page_start('Discover games');
?>
<section class="page-heading">
  <h1>Find your next favorite</h1>
  <p>Browse independent games, follow creators, and discover something new to play.</p>
</section>
<div class="toolbar" role="search">
  <label class="field"><span>Search games</span><input class="search-input" type="search" name="q" placeholder="Try a title, genre, or idea" value="<?= gc_h((string) ($_GET['q'] ?? '')) ?>"></label>
  <label class="field"><span>Genre</span>
    <select name="category">
      <option value="">All genres</option>
      <?php foreach (['Action', 'Adventure', 'Arcade', 'Creative', 'Puzzle', 'Roguelike', 'Platformer', 'Other'] as $category): ?>
        <option value="<?= gc_h($category) ?>" <?= (($_GET['category'] ?? '') === $category) ? 'selected' : '' ?>><?= gc_h($category) ?></option>
      <?php endforeach; ?>
    </select>
  </label>
</div>
<p class="list-meta" data-list-status aria-live="polite">Loading games…</p>
<div class="game-grid" data-game-list aria-live="polite"></div>
<?php gc_page_end(); ?>
