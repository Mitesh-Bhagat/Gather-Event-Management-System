<?php
require __DIR__ . '/common.php';
if (!$admin) go('login.php');
initRequests($db);
$counts = $db->query('SELECT status, COUNT(*) FROM event_requests GROUP BY status')->fetchAll(PDO::FETCH_KEY_PAIR);
$total = (int)$db->query('SELECT COUNT(*) FROM events')->fetchColumn();
$recent = $db->query('SELECT * FROM event_requests ORDER BY submitted_at DESC,id DESC LIMIT 5')->fetchAll(PDO::FETCH_ASSOC);
page('Dashboard');
?>
<div class="requests">
    <div class="welcome">
        <div><small>ADMIN DASHBOARD</small>
            <h1>Welcome, <?= esc($config['admin']) ?>.</h1>
        </div>
        <a class="btn" href="add.php">+ Add event</a>
    </div>
    <div class="row">
        <h2>Tickets &amp; attendance</h2><a href="tickets.php?manage=1">Manage passes →</a>
    </div>
    <div class="counts">
        <a href="events-listing.php">Total events<strong><?= $total ?></strong></a>
        <?php foreach (['Pending', 'Approved', 'Rejected'] as $state): ?>
            <a href="event-requests.php?status=<?= $state ?>"><?= $state ?> requests<strong><?= $counts[$state] ?? 0 ?></strong></a>
        <?php endforeach; ?>
    </div>
    <div class="row">
        <h2>Recent event requests</h2><a href="event-requests.php">View all →</a>
    </div>
    <?php requestTable($recent); ?>
</div>
<?php finish(); ?>