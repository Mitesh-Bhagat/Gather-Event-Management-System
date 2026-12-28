<?php
require __DIR__ . '/common.php';
if (!$admin) go('login.php');
if ($post) {
    $new = field('new');
    $db->prepare('DELETE FROM failures WHERE stamp <= ?')->execute([time() - 300]);
    if ($db->query('SELECT COUNT(*) FROM failures')->fetchColumn() >= 5) {
        http_response_code(429);
        $error = 'Too many attempts. Try again in five minutes.';
    } elseif (!password_verify(field('current'), $account['password_hash'])) {
        $db->prepare('INSERT INTO failures VALUES (?)')->execute([time()]);
        $error = 'The current password is incorrect.';
    } elseif (!preg_match('/^.{15,128}$/usD', $new) || trim($new) === '') {
        $error = 'Use 15 to 128 characters. The password cannot be all spaces.';
    } elseif ($new !== field('confirm')) {
        $error = 'The new passwords do not match.';
    } elseif ($new === field('current')) {
        $error = 'Choose a password different from your current one.';
    } else {
        $hash = password_hash($new, PASSWORD_ARGON2ID);
        $update = $db->prepare('UPDATE admin_credentials SET password_hash=?, revision=revision+1
                               WHERE id=1 AND revision=?');
        $update->execute([$hash, $account['revision']]);
        $changed = $update->rowCount() === 1;
        session_regenerate_id(true);
        $_SESSION = ['changed' => $changed];
        go('login.php');
    }
}
page('Change password');
?>
<form class="panel" method="post">
    <?php token(); ?>
    <small>ADMIN ACCOUNT</small>
    <h2>Change password</h2>
    <p>Use 15 to 128 characters. Saving signs you out on all devices.</p>
    <?php if (isset($error)): ?><p role="alert"><?= esc($error) ?></p><?php endif; ?>
    <input type="hidden" name="username" autocomplete="username" value="<?= esc($config['admin']) ?>">
    <label>Current password<input type="password" name="current" autocomplete="current-password" required></label>
    <label>New password<input type="password" name="new" minlength="15" maxlength="128" autocomplete="new-password" required></label>
    <label>Confirm new password<input type="password" name="confirm" minlength="15" maxlength="128" autocomplete="new-password" required></label>
    <button>Save password</button>
</form>
<?php finish(); ?>