<?php
declare(strict_types=1);
require_once __DIR__ . '/includes/bootstrap.php';
gc_page_start('Log in');
?>
<section class="panel form-panel">
  <h1>Welcome back</h1>
  <p>Sign in to manage your games and pick up where you left off.</p>
  <form class="form-grid" data-api-form="login" data-redirect="dashboard.php">
    <label class="field"><span>Email</span><input name="email" type="email" autocomplete="email" maxlength="254" required></label>
    <label class="field"><span>Password</span><input name="password" type="password" autocomplete="current-password" maxlength="72" required></label>
    <div class="form-actions"><button class="primary-button" type="submit">Log in</button></div>
    <p class="form-message" role="status" aria-live="polite"></p>
  </form>
  <p>New here? <a class="text-link" href="<?= GC_REGISTER_URL ?>" target="_blank" rel="noopener noreferrer">Create an account</a></p>
</section>
<?php gc_page_end(); ?>
