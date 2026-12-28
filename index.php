<?php
require __DIR__ . '/common.php';

// Only published events are stored in events. Requests are kept separately.
$categories = [
    'workshops' => ['Workshops', ['workshop', 'workshops'], 'M3 5h18v13H3z M3 9h18 M7 13h4m-2-2v4m5-2h4 M8 21h8'],
    'seminars' => ['Seminars', ['seminar', 'seminars'], 'M3 4h18v12H3z M12 16v5m-4 0 4-5 4 5 M7 12l4-4 3 3 3-3'],
    'technical' => ['Technical Events', ['technical', 'technical event', 'technical events'], 'M7 7l-5 5 5 5m10-10 5 5-5 5M14 4l-4 16'],
    'networking' => ['Networking Events', ['networking', 'networking event', 'networking events'], 'M15 6a3 3 0 1 1-6 0 3 3 0 1 1 6 0 M8 18a3 3 0 1 1-6 0 3 3 0 1 1 6 0 M22 18a3 3 0 1 1-6 0 3 3 0 1 1 6 0 M10 9l-4 6m8-6 4 6M8 18h8']
];
$selected = is_string($_GET['category'] ?? null) ? $_GET['category'] : '';
if (!isset($categories[$selected])) $selected = '';
$hasInfo = $db->query("SELECT 1 FROM information_schema.tables
    WHERE table_schema=DATABASE() AND table_name='gather_event_info'")->fetchColumn();
$extra = $hasInfo ? 'i.category, i.end_time' : 'NULL AS category, NULL AS end_time';
$join = $hasInfo ? 'LEFT JOIN gather_event_info i ON i.event_id=e.id' : '';
$args = [date('Y-m-d H:i:00')];
$filter = '';
if ($selected !== '') {
    if ($hasInfo) {
        $aliases = $categories[$selected][1];
        $filter = ' AND LOWER(TRIM(i.category)) IN (' . implode(',', array_fill(0, count($aliases), '?')) . ')';
        $args = array_merge($args, $aliases);
    } else $filter = ' AND 1=0';
}
$stmt = $db->prepare("SELECT e.id,e.title,e.starts,e.location,LEFT(e.description,121) AS summary,$extra
    FROM events e $join WHERE e.starts>=? $filter ORDER BY e.starts,e.id LIMIT 3");
$stmt->execute($args);
$upcoming = $stmt->fetchAll(PDO::FETCH_ASSOC);
?>
<!doctype html>
<html lang="en">

<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width,initial-scale=1">
    <title>Gather · Campus events</title>
    <link rel="stylesheet" href="static/style.css">
    <link rel="stylesheet" href="events.css">
    <link rel="stylesheet" href="home.css">
</head>

<body id="top">
    <header>
        <nav aria-label="Main navigation">
            <a class="brand" href="./"><b aria-hidden="true">✳︎</b> Gather</a>
            <div class="links">
                <a href="./" aria-current="page">Home</a>
                <a href="events-listing.php">Events</a>
                <a href="#about">About Us</a>
                <a href="#contact">Contact</a>
            </div>
            <?php if ($admin): ?>
                <a class="btn dark" href="dashboard.php">Dashboard</a>
                <form method="post" action="logout.php"><?php token(); ?><button>Log out</button></form>
            <?php else: ?><a class="btn dark" href="login.php">Login <span aria-hidden="true">→</span></a><?php endif; ?>
        </nav>
    </header>
    <main>
        <section class="hero">
            <div><small>COMMUNITY EVENTS</small>
                <h1>Find your next<br>campus event<span>.</span></h1>
                <p>Join a workshop, hear from guest speakers or catch up with alumni.</p>
                <a class="btn" href="events-listing.php">Explore Events &nbsp; →</a>
            </div>
            <img src="static/ticket.svg" alt="">
        </section>
        <section id="upcoming" aria-labelledby="upcoming-heading">
            <div class="row">
                <h2 id="upcoming-heading">Upcoming Events</h2><a href="events-listing.php">View all →</a>
            </div>
            <?php if ($selected): ?><div class="active-filter"><?= esc($categories[$selected][0]) ?> <a href="./#upcoming">Clear filter ×</a></div><?php endif; ?>
            <?php if ($upcoming): ?>
                <div class="event-grid">
                    <?php foreach ($upcoming as $event):
                        $date = new DateTimeImmutable($event['starts']);
                        $summary = preg_replace('/^(.{120}).+$/us', '$1…', $event['summary']);
                        $hours = $date->format('g:i A');
                        if ($event['end_time']) $hours .= ' – ' . date('g:i A', strtotime($event['end_time']));
                    ?>
                        <article class="event-card">
                            <div class="card-top">
                                <time datetime="<?= $date->format('Y-m-d\TH:i') ?>"><?= $date->format('j M Y') ?></time>
                                <small><?= esc($event['category'] ?: 'General') ?></small>
                            </div>
                            <h3><?= esc($event['title']) ?></h3>
                            <div class="venue"><svg width="16" height="16" viewBox="0 0 24 24" aria-hidden="true">
                                    <circle cx="12" cy="12" r="9" />
                                    <path d="M12 7v5l4 2" />
                                </svg><?= esc($hours) ?></div>
                            <div class="venue"><svg width="16" height="16" viewBox="0 0 24 24" aria-hidden="true">
                                    <path d="M20 10c0 5-8 12-8 12S4 15 4 10a8 8 0 1 1 16 0Z" />
                                    <circle cx="12" cy="10" r="3" />
                                </svg><span><?= esc($event['location']) ?></span></div>
                            <p><?= esc($summary) ?></p>
                            <a href="events-listing.php?event=event-<?= (int)$event['id'] ?>" aria-label="View details for <?= esc($event['title']) ?>">View Details <span aria-hidden="true">→</span></a>
                        </article>
                    <?php endforeach; ?>
                </div>
            <?php else: ?>
                <div class="empty">
                    <h3><?= $selected ? 'No upcoming events in this category' : 'No upcoming events yet' ?></h3>
                    <p><?= $selected ? 'Choose another category below or clear the filter.' : 'Have an idea for a campus event? You can submit it for review.' ?></p>
                </div>
            <?php endif; ?>
        </section>
        <section aria-labelledby="category-heading">
            <div class="row">
                <h2 id="category-heading">Browse by category</h2>
            </div>
            <div class="categories">
                <?php foreach ($categories as $key => [$label, $aliases, $icon]): ?>
                    <a href="?category=<?= $key ?>#upcoming" <?= $selected === $key ? 'aria-current="true"' : '' ?>>
                        <svg viewBox="0 0 24 24" aria-hidden="true">
                            <path d="<?= $icon ?>" />
                        </svg>
                        <?= $label ?><span aria-hidden="true">→</span></a>
                <?php endforeach; ?>
            </div>
        </section>
        <section class="organise">
            <div>
                <h2>Want to Organise an Event?</h2>
                <p>Share your idea, venue and proposed date with the admin team for review.</p>
            </div>
            <a class="btn" href="request-event.php">Request an Event &nbsp; →</a>
        </section>
        <div class="info">
            <section id="about">
                <h2>About Us</h2>
                <p>Gather brings students, alumni and faculty together through campus events. Find the next seminar, meet people in your field or organise a workshop of your own.</p>
            </section>
            <section id="contact">
                <h2>Contact</h2>
                <p>Planning an event? Use the additional information field to send questions or special requirements to the admin team.</p>
                <a href="request-event.php">Open the request form →</a>
            </section>
        </div>
    </main>
    <footer>
        <a class="brand" href="./"><b aria-hidden="true">✳︎</b> Gather</a>
        <span>© <?= date('Y') ?> Gather</span>
        <a href="events-listing.php">Events</a><a href="#about">About Us</a><a href="#contact">Contact</a><a href="#top">Back to top ↑</a>
    </footer>
</body>

</html>