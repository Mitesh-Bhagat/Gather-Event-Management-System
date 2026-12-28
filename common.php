<?php

declare(strict_types=1);
ini_set('display_errors', '0');
if (
    !in_array($_SERVER['REMOTE_ADDR'] ?? '', ['127.0.0.1', '::1'], true)
    || !preg_match('/^(localhost|127\.0\.0\.1)(:[0-9]+)?$/iD', $_SERVER['HTTP_HOST'] ?? '')
) {
    http_response_code(403);
    exit('This installation is for localhost only.');
}
header("Content-Security-Policy: default-src 'self'; frame-ancestors 'none'; base-uri 'none'; form-action 'self'");
header('X-Content-Type-Options: nosniff');
header('Cache-Control: no-store');
$config = require __DIR__ . '/config.php';
date_default_timezone_set($config['timezone']);
// Match the actual URL including case and any nested XAMPP directories.
$folder = str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME']));
$path = rtrim($folder, '/') . '/';
if (!preg_match('~^/[a-zA-Z0-9._% /+-]*$~D', $path)) {
    http_response_code(400);
    exit('Use a simple project folder name, such as EventManagement.');
}
session_name('GatherPortal' . substr(hash('sha256', $path), 0, 12));
if (!session_start([
    'use_strict_mode' => 1,
    'use_only_cookies' => 1,
    'cookie_httponly' => 1,
    'cookie_samesite' => 'Lax',
    'cookie_path' => $path,
    'gc_maxlifetime' => 1800
])) {
    http_response_code(503);
    exit('PHP could not start the session. Check the XAMPP session.save_path directory and permissions.');
}
if (isset($_SESSION['admin']) && time() - $_SESSION['active'] >= 1800) {
    $_SESSION = [];
    session_regenerate_id(true);
}
$admin = !empty($_SESSION['admin']);
$_SESSION['active'] = time();
$_SESSION['csrf'] ??= bin2hex(random_bytes(32));
function field($name)
{
    return is_string($_POST[$name] ?? null) ? $_POST[$name] : '';
}
function esc($value)
{
    return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}
function token()
{
    echo '<input type="hidden" name="csrf" value="' . $_SESSION['csrf'] . '">';
}
function go($path)
{
    header('Location: ' . $path, true, 303);
    exit;
}
$post = $_SERVER['REQUEST_METHOD'] === 'POST';
if ($post && !hash_equals($_SESSION['csrf'], field('csrf'))) {
    // Discard the POST. Never replay a password change or an event submission.
    $target = basename($_SERVER['SCRIPT_NAME']);
    if ($target === 'request-event.php') go('request-event.php?retry=1');
    if (!$admin || !in_array($target, ['password.php', 'add.php', 'event-requests.php'], true)) {
        $target = $admin ? 'events.php' : 'login.php';
    }
    go($target . '?retry=1');
}
try {
    $db = new PDO(
        "mysql:host={$config['host']};port={$config['port']};charset=utf8mb4",
        $config['user'],
        $config['password'],
        [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_EMULATE_PREPARES => false]
    );
    $db->exec('CREATE DATABASE IF NOT EXISTS gather_local CHARACTER SET utf8mb4');
    $db->exec('USE gather_local');
    $db->exec('CREATE TABLE IF NOT EXISTS events (
        id INT AUTO_INCREMENT PRIMARY KEY, title VARCHAR(120) NOT NULL,
        description TEXT NOT NULL, starts DATETIME NOT NULL, location VARCHAR(200) NOT NULL,
        INDEX (starts))');
    $db->exec('CREATE TABLE IF NOT EXISTS failures (stamp BIGINT NOT NULL)');
    $db->exec('CREATE TABLE IF NOT EXISTS admin_credentials (
        id TINYINT PRIMARY KEY, password_hash VARBINARY(255) NOT NULL,
        revision INT UNSIGNED NOT NULL DEFAULT 1)');
    // Import the existing local installation's hash only on first setup.
    $account = $db->query('SELECT * FROM admin_credentials WHERE id=1')->fetch(PDO::FETCH_ASSOC);
    if (!$account) {
        $db->prepare('INSERT INTO admin_credentials (id,password_hash) VALUES (1,?)
            ON DUPLICATE KEY UPDATE id=1')->execute([$config['hash']]);
        $account = $db->query('SELECT * FROM admin_credentials WHERE id=1')->fetch(PDO::FETCH_ASSOC);
    }
} catch (Throwable $e) {
    http_response_code(503);
    exit('Database unavailable. Start MySQL in XAMPP and check config.php, PDO MySQL and database creation permissions.');
}
if ($admin && ($_SESSION['revision'] ?? null) !== (int)$account['revision']) {
    $_SESSION = ['csrf' => bin2hex(random_bytes(32))];
    session_regenerate_id(true);
    $admin = false;
}
function page($title, $home = false)
{
    global $admin;
?>
    <!doctype html>
    <html lang="en">

    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width,initial-scale=1">
        <title><?= esc($title) ?> · Gather</title>
        <link rel="stylesheet" href="static/style.css">
        <link rel="stylesheet" href="requests.css">
    </head>

    <body>
        <header>
            <nav class="gather-nav"><a class="brand" href="./"><b>✳</b> Gather</a>
                <a href="events-listing.php">View events</a>
                <?php if ($admin): ?>
                    <a href="dashboard.php">Dashboard</a>
                    <a href="event-requests.php">Event Requests</a>
                    <a href="add.php">Add event</a>
                    <a href="password.php">Change password</a>
                    <form method="post" action="logout.php"><?php token(); ?><button>Log out</button></form>
                <?php else: ?><a href="request-event.php">Request an event</a><a class="btn dark" href="login.php">Login ↗</a><?php endif; ?>
            </nav>
            <?php if ($home): ?>
                <section class="hero">
                    <div><small>COMMUNITY EVENTS</small>
                        <h1>Welcome to<br>Gather<span>.</span></h1>
                        <p>Find out what’s happening in your community.</p>
                        <a class="btn" href="events-listing.php">Explore events &nbsp; →</a>
                    </div>
                    <img src="static/ticket.svg" alt="">
                </section>
            <?php endif; ?>
        </header>
        <main>
            <?php if (isset($_GET['retry'])): ?>
                <p role="alert">The previous form expired. Nothing was submitted.
                    <?= ($admin || basename($_SERVER['SCRIPT_NAME']) === 'request-event.php') ? 'Please try again.' : 'Please log in again. If this repeats, allow cookies for localhost.' ?></p>
            <?php endif;
        }
        function finish()
        {
            echo '</main></body></html>';
        }


        // Only the three request workflow pages need this schema.
        function initRequests(PDO $db)
        {
            try {
                $db->exec(
                    <<<'SQL'
CREATE TABLE IF NOT EXISTS gather_event_info (
    event_id INT PRIMARY KEY,
    category VARCHAR(60) NOT NULL,
    organizer VARCHAR(200) NOT NULL,
    end_time TIME NOT NULL,
    FOREIGN KEY (event_id) REFERENCES events(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
SQL
                );
                $db->exec(
                    <<<'SQL'
CREATE TABLE IF NOT EXISTS event_requests (
    id INT AUTO_INCREMENT PRIMARY KEY,
    requester VARCHAR(120) NOT NULL,
    email VARCHAR(254) NOT NULL,
    phone VARCHAR(30) NOT NULL,
    title VARCHAR(120) NOT NULL,
    category VARCHAR(60) NOT NULL,
    starts DATETIME NOT NULL,
    end_time TIME NOT NULL,
    location VARCHAR(200) NOT NULL,
    description TEXT NOT NULL,
    notes TEXT NULL,
    submitted_at DATETIME NOT NULL,
    status ENUM('Pending','Approved','Rejected') NOT NULL DEFAULT 'Pending',
    decided_at DATETIME NULL,
    decided_by VARCHAR(120) NULL,
    event_id INT NULL UNIQUE,
    FOREIGN KEY (event_id) REFERENCES events(id) ON DELETE SET NULL,
    INDEX (status, submitted_at),
    INDEX (submitted_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
SQL
                );
            } catch (PDOException $e) {
                error_log('Request schema error: ' . $e->getCode());
                http_response_code(503);
                exit('Event requests unavailable. Check the MySQL table permissions and InnoDB support.');
            }
        }
        function requestWhen(array $r)
        {
            return date('j M Y · g:i A', strtotime($r['starts'])) . ' – ' . date('g:i A', strtotime($r['end_time']));
        }
        function requestTable(array $rows)
        {
            if (!$rows) {
                echo '<div class="empty"><h3>No requests found</h3></div>';
                return;
            }
            ?>
            <div class="queue">
                <div class="queue-head"><span>Event</span><span>Requester</span><span>Submitted</span><span>Status</span><span></span></div>
                <?php foreach ($rows as $r): ?>
                    <div class="queue-item">
                        <div><b>#<?= $r['id'] ?> · <?= esc($r['title']) ?></b><span><?= esc($r['category']) ?> · <?= esc($r['location']) ?></span>
                            <span><?= requestWhen($r) ?></span>
                        </div>
                        <div><?= esc($r['requester']) ?><span><?= esc($r['email']) ?></span></div>
                        <div><span class="mobile-label">Submitted </span><?= date('j M Y', strtotime($r['submitted_at'])) ?></div>
                        <div><span class="state <?= $r['status'] ?>"><?= $r['status'] ?></span></div>
                        <a href="event-requests.php?id=<?= $r['id'] ?>" aria-label="View details for request <?= $r['id'] ?>">Details →</a>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php
        }
