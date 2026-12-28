<?php
require __DIR__ . '/common.php';
$home = $home ?? false;
if (!$home && isset($_GET['id'])) {
    $id = filter_var($_GET['id'], FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    $event = false;
    if ($id !== false) {
        $stmt = $db->prepare('SELECT * FROM events WHERE id = ?');
        $stmt->execute([$id]);
        $event = $stmt->fetch(PDO::FETCH_ASSOC);
    }
    if (!$event) http_response_code(404);
    page($event ? $event['title'] : 'Event not found');
?>
    <link rel="stylesheet" href="events.css">
    <div class="row"><a href="events.php<?= $event ? '#event-' . $id : '' ?>">← Back to all events</a></div>
    <?php if (!$event): ?>
        <section class="empty">
            <h2>Event not found</h2>
            <p>This event is unavailable.</p>
        </section>
    <?php else: $when = new DateTimeImmutable($event['starts']); ?>
        <article class="event-full">
            <small>EVENT DETAILS</small>
            <h1><?= esc($event['title']) ?></h1>
            <dl>
                <div>
                    <dt>Date</dt>
                    <dd><?= $when->format('l, j F Y') ?></dd>
                </div>
                <div>
                    <dt>Time</dt>
                    <dd><?= $when->format('g:i A') ?></dd>
                </div>
                <div>
                    <dt>Location</dt>
                    <dd><?= esc($event['location']) ?></dd>
                </div>
            </dl>
            <h2>About this event</h2>
            <p><?= esc($event['description']) ?></p>
        </article>
<?php endif;
    finish();
    return;
}
$stmt = $db->prepare($home ? 'SELECT * FROM events WHERE starts >= ? ORDER BY starts,id LIMIT 3'
    : 'SELECT id,title,location,starts,LEFT(description,121) AS description FROM events ORDER BY starts,id');
$stmt->execute($home ? [date('Y-m-d H:i:00')] : []);
page($home ? 'Home' : 'All events', $home);
if (isset($_SESSION['published'])) {
    unset($_SESSION['published']);
    echo '<p role="status">Event published successfully.</p>';
}
?>
<?php if (!$home): ?>
    <link rel="stylesheet" href="events.css"><?php endif; ?>
<div class="row">
    <h2><?= $home ? 'Upcoming events' : 'All events' ?></h2>
    <?php if ($home): ?><a href="events.php">View all →</a><?php endif; ?>
</div>
<?php if (!$home): ?><div class="event-grid"><?php endif; ?>
    <?php $empty = true;
    while ($event = $stmt->fetch(PDO::FETCH_ASSOC)):
        $empty = false;
        $when = new DateTimeImmutable($event['starts']);
        if ($home): ?>
            <article>
                <aside><?= $when->format('M') ?><strong><?= $when->format('j') ?></strong><?= $when->format('Y') ?></aside>
                <div>
                    <h3><?= esc($event['title']) ?></h3><small><?= $when->format('l · h:i A') ?> &nbsp; / &nbsp; <?= esc($event['location']) ?></small>
                    <p><?= esc($event['description']) ?></p>
                </div>
            </article>
        <?php else:
            $id = (int)$event['id'];
            $preview = preg_replace('/^(.{120}).+$/us', '$1…', $event['description']);
        ?>
            <article class="event-card" id="event-<?= $id ?>">
                <time datetime="<?= $when->format('Y-m-d\TH:i') ?>"><?= $when->format('j M Y · g:i A') ?></time>
                <h3><?= esc($event['title']) ?></h3>
                <div class="venue"><svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
                        <path d="M20 10c0 5-8 12-8 12S4 15 4 10a8 8 0 1 1 16 0Z" />
                        <circle cx="12" cy="10" r="3" />
                    </svg><span><?= esc($event['location']) ?></span></div>
                <p><?= esc($preview) ?></p>
                <a href="events.php?id=<?= $id ?>" aria-label="Read more about <?= esc($event['title']) ?>">Read more <span aria-hidden="true">→</span></a>
            </article>
        <?php endif;
    endwhile;
    if (!$home): ?>
    </div><?php endif;
        if ($empty): ?>
    <section class="empty"><span>✳</span>
        <h3><?= $home ? 'No upcoming events' : 'No events published yet' ?></h3>
        <p>Check back soon for new dates and venues.</p>
    </section>
<?php endif;
        finish(); ?>