<?php
declare(strict_types=1);
require_once __DIR__ . '/includes/bootstrap.php';
gc_page_start('Create account');
?>
<section class="panel form-panel">
  <h1>Join GameCreators</h1>
  <p>Create an account to publish games, follow creators, and join the conversation.</p>
  <form class="form-grid" data-api-form="register" data-redirect="dashboard.php">
    <label class="field"><span>Username</span><input name="username" autocomplete="username" minlength="3" maxlength="32" pattern="[A-Za-z0-9_]{3,32}" required><span class="field-hint">3–32 letters, numbers, or underscores.</span></label>
    <label class="field"><span>Email</span><input name="email" type="email" autocomplete="email" maxlength="254" required></label>
    <label class="field"><span>Password</span><input name="password" type="password" autocomplete="new-password" minlength="12" maxlength="72" required><span class="field-hint">Use at least 12 characters.</span></label>
    <div class="form-actions"><button class="primary-button" type="submit">Create account</button></div>
    <p class="form-message" role="status" aria-live="polite"></p>
  </form>
  <p>Already have an account? <a class="text-link" href="<?= GC_LOGIN_URL ?>" target="_blank" rel="noopener noreferrer">Log in</a></p>
</section>
<?php gc_page_end(); ?>
