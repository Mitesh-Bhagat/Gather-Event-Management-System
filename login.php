<?php
require __DIR__ . '/common.php';
if ($admin) go('dashboard.php');
if ($post) {
    $db->prepare('DELETE FROM failures WHERE stamp <= ?')->execute([time() - 300]);
    if ($db->query('SELECT COUNT(*) FROM failures')->fetchColumn() >= 5) {
        http_response_code(429);
        $error = 'Too many attempts. Try again in five minutes.';
    } elseif (!in_array('argon2id', password_algos(), true)) {
        $error = 'Enable Argon2id support in PHP before logging in.';
    } elseif (password_verify(field('password'), $account['password_hash']) && field('username') === $config['admin']) {
        $db->exec('DELETE FROM failures');
        session_regenerate_id(true);
        $_SESSION = ['admin' => true, 'active' => time(), 'revision' => (int)$account['revision']];
        go('dashboard.php');
    } else {
        $db->prepare('INSERT INTO failures VALUES (?)')->execute([time()]);
        http_response_code(401);
        $error = 'Incorrect username or password.';
    }
}
page('Admin login');
?>
<form class="panel login" method="post"><?php token(); ?>
    <small>ADMINISTRATOR ACCESS</small>
    <h2>Admin login</h2>
    <?php if (isset($error)): ?><p role="alert"><?= $error ?></p><?php endif; ?>
    <?php if (!empty($_SESSION['changed'])): unset($_SESSION['changed']); ?>
        <p role="status">Password changed. Log in with your new password.</p>
    <?php endif; ?>
    <label>Username<input name="username" autocomplete="username" required></label>
    <label>Password<input name="password" type="password" autocomplete="current-password" required></label>
    <button>Log in &nbsp; →</button>
</form>
<?php finish(); ?>