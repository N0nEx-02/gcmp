<?php
declare(strict_types=1);
require_once __DIR__ . '/includes/bootstrap.php';
if (gc_current_user() === null) {
    header('Location: ' . GC_LOGIN_URL);
    exit;
}
gc_page_start('Submit a game');
$editId = filter_var($_GET['id'] ?? null, FILTER_VALIDATE_INT);
if (isset($_GET['id']) && ($editId === false || $editId === null || $editId < 1)) {
    http_response_code(400);
    exit('Invalid game listing ID.');
}
?>
<section class="panel form-panel">
  <h1><?= $editId ? 'Edit your listing' : 'Share your game' ?></h1>
  <p>Tell players what makes it special. New and edited listings go to the moderators before appearing publicly.</p>
  <div class="status-banner">Upload a downloadable game package or provide an existing playable and download link.</div>
  <form class="form-grid" data-api-form="game-save" data-redirect="dashboard.php" data-game-form enctype="multipart/form-data">
    <input type="hidden" name="game_id" value="<?= $editId ? (int) $editId : '' ?>">
    <label class="field"><span>Game title</span><input name="title" maxlength="120" required></label>
    <label class="field"><span>Description</span><textarea name="description" maxlength="5000" required></textarea></label>
    <label class="field"><span>Category</span>
      <select name="category" required>
        <?php foreach (['Action', 'Adventure', 'Arcade', 'Creative', 'Puzzle', 'Roguelike', 'Platformer', 'Other'] as $category): ?>
          <option value="<?= gc_h($category) ?>"><?= gc_h($category) ?></option>
        <?php endforeach; ?>
      </select>
    </label>
    <label class="field"><span>Playable game URL</span><input name="game_url" type="text" maxlength="2048" placeholder="../your-game.html or https://example.com/game"><span class="field-hint">Required unless you upload an HTML game below.</span></label>
    <label class="field"><span>Upload a game file (optional)</span><input name="game_file" type="file" accept=".zip,.html,.htm"><span class="field-hint">ZIP packages are available for download. HTML/HTM files become playable and downloadable.</span></label>
    <label class="field"><span>External download URL (optional)</span><input name="download_url" type="url" maxlength="2048" placeholder="https://example.com/download/game.zip"><span class="field-hint">Only registered users see download options.</span></label>
    <label class="field"><span>Custom button text (optional)</span><input name="custom_label" maxlength="60" placeholder="e.g. Visit creator website"><span class="field-hint">This text appears on the button for your custom link. Leave blank to use “Visit link.”</span></label>
    <label class="field"><span>Custom link URL (optional)</span><input name="custom_url" type="url" maxlength="2048" placeholder="https://example.com"></label>
    <label class="field"><span>Cover image URL (optional)</span><input name="cover_url" type="text" maxlength="2048" placeholder="https://example.com/cover.jpg"></label>
    <div class="form-actions"><button class="primary-button" type="submit">Send for review</button><a href="dashboard.php">Cancel</a></div>
    <p class="form-message" role="status" aria-live="polite"></p>
  </form>
  <p data-game-edit-status class="form-message" role="status" aria-live="polite"></p>
</section>
<?php gc_page_end(); ?>
