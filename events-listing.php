<?php
require __DIR__ . '/common.php';

// Before the first new publication, older installations only have the events table.
$program = [];
$hasInfo = $db->query("SELECT 1 FROM information_schema.tables
    WHERE table_schema=DATABASE() AND table_name='gather_event_info'")->fetchColumn();
$extra = $hasInfo ? 'i.category, i.organizer, i.end_time' :
    'NULL AS category, NULL AS organizer, NULL AS end_time';
$join = $hasInfo ? 'LEFT JOIN gather_event_info i ON i.event_id=e.id' : '';
$rows = $db->query("SELECT e.id,e.title AS name,e.location AS venue,e.starts,
                    e.description AS details,$extra FROM events e $join ORDER BY e.starts,e.id");
while ($row = $rows->fetch(PDO::FETCH_ASSOC)) {
    $row['category'] ??= 'General';
    $row['organizer'] ??= '';
    $row['summary'] = preg_replace('/^(.{145}).+$/us', '$1…', $row['details']);
    $row['hours'] = (new DateTimeImmutable($row['starts']))->format('g:i A');
    if ($row['end_time']) {
        $row['hours'] .= ' – ' . (new DateTimeImmutable($row['end_time']))->format('g:i A');
    }
    $program['event-' . (int)$row['id']] = $row;
}
function listingParam($key)
{
    return is_string($_GET[$key] ?? null) ? trim($_GET[$key]) : '';
}
$q = listingParam('q');
$categories = array_unique(array_column($program, 'category'));
$category = listingParam('category');
if (!in_array($category, $categories, true)) $category = '';
$filters = http_build_query(array_filter(['q' => $q, 'category' => $category], 'strlen'));
$id = listingParam('event');
$detail = $program[$id] ?? null;
if ($id !== '' && !$detail) http_response_code(404);
page($detail['name'] ?? 'Events');
?>
<link rel="stylesheet" href="events.css">
<link rel="stylesheet" href="events-listing.css">
<div class="listing">
    <?php if ($admin && !empty($_SESSION['published'])): unset($_SESSION['published']); ?>
        <p role="status">Event published successfully.</p>
    <?php endif; ?>
    <?php if ($id !== ''): ?>
        <div class="row"><a href="events-listing.php<?= $filters ? '?' . esc($filters) : '' ?><?= $detail ? '#' . $id : '' ?>">← Back to events</a></div>
        <?php if ($detail): $date = new DateTimeImmutable($detail['starts']); ?>
            <article class="event-full">
                <small><?= esc(strtoupper($detail['category'])) ?></small>
                <h1><?= esc($detail['name']) ?></h1>
                <dl>
                    <div>
                        <dt>Date</dt>
                        <dd><?= $date->format('l, j F Y') ?></dd>
                    </div>
                    <div>
                        <dt>Time</dt>
                        <dd><?= esc($detail['hours']) ?></dd>
                    </div>
                    <div>
                        <dt>Venue</dt>
                        <dd><?= esc($detail['venue']) ?></dd>
                    </div>
                </dl>
                <h2>About this event</h2>
                <p><?= esc($detail['details']) ?></p>
                <p class="by"><?php if ($detail['organizer'] !== ''): ?>Organized by <b><?= esc($detail['organizer']) ?></b><?php else: ?>Organizer not listed<?php endif; ?></p>
                <?php
                $hasOffice = $db->query("SELECT 1 FROM information_schema.tables WHERE table_schema=DATABASE() AND table_name='gather_box_office'")->fetchColumn();
                $office = false;
                if ($hasOffice) {
                    $lookup = $db->prepare('SELECT price FROM gather_box_office WHERE event_id=? AND is_open=1');
                    $lookup->execute([$detail['id']]);
                    $office = $lookup->fetch(PDO::FETCH_ASSOC);
                }
                if ($office && $date > new DateTimeImmutable()): ?>
                    <div class="actions"><br><a class="btn" href="tickets.php?event=<?= (int)$detail['id'] ?>"><?= $office['price'] ? 'Book a pass · ₹' . (int)$office['price'] : 'Register free' ?></a></div>
                <?php endif; ?>
            </article>
        <?php else: ?><div class="empty">
                <h2>Event not found</h2>
            </div><?php endif; ?>
    <?php else: ?>
        <div class="row">
            <h1>Events<span>.</span></h1>
            <form method="get" class="filters" role="search">
                <div class="query">
                    <svg viewBox="0 0 24 24" aria-hidden="true">
                        <circle cx="10" cy="10" r="7" />
                        <path d="m15 15 6 6" />
                    </svg>
                    <input type="search" name="q" placeholder="Search events" aria-label="Search events" value="<?= esc($q) ?>">
                </div>
                <select name="category" aria-label="Event category">
                    <option value="">All categories</option>
                    <?php foreach ($categories as $c): ?><option <?= $c === $category ? 'selected' : '' ?>><?= esc($c) ?></option><?php endforeach; ?>
                </select>
                <noscript><button>Search</button></noscript>
            </form>
        </div>
        <?php $count = 0;
        ob_start(); ?>
        <div class="event-grid">
            <?php foreach ($program as $key => $item):
                $date = new DateTimeImmutable($item['starts']);
                $searchText = implode(' ', $item) . ' ' . $date->format('D, j M Y l F g:i A');
                $visible = ($category === '' || $category === $item['category']) && stripos($searchText, $q) !== false;
                if ($visible) $count++;
            ?>
                <article id="<?= $key ?>" class="event-card" data-category="<?= esc($item['category']) ?>" data-search="<?= esc($searchText) ?>" <?= $visible ? '' : 'hidden' ?>>
                    <div class="banner">
                        <?php $type = strtolower($item['category']);
                        if (!in_array($type, ['technical', 'workshop', 'cultural'], true)): ?>
                            <img src="static/ticket.svg" alt="">
                        <?php elseif ($type !== 'cultural'): ?>
                            <svg viewBox="0 0 320 180" aria-hidden="true">
                                <rect x="-1000" width="2320" height="180" fill="#ffe6a4" />
                                <g transform="rotate(-8 160 90)" stroke="#1b1931" stroke-width="2.6" stroke-linejoin="round">
                                    <rect x="77" y="34" width="166" height="108" rx="10" fill="#fffdf6" />
                                    <rect x="86" y="43" width="148" height="90" rx="4" fill="#6542dd" />
                                    <path d="M55 141h210l-10 12H65z" fill="#fffdf6" />
                                    <path d="M133 141h54l-4 5h-46z" fill="#bcaaff" />
                                    <path d="M160 51q16 12 34 12 0 46-34 62-34-16-34-62 18 0 34-12Z" fill="#ffdc64" />
                                    <path d="m146 85 10 11 20-22" fill="none" stroke-linecap="round" stroke-width="6" />
                                    <path d="M65 29q-2 21-21 23 19 2 21 23 2-21 21-23-19-2-21-23Z" fill="#ff947b" />
                                    <path d="M266 58v34m-17-17h34m-29-12 24 24m0-24-24 24" stroke-width="4" />
                                </g>
                            </svg>
                        <?php else: ?>
                            <svg viewBox="0 0 320 180" aria-hidden="true">
                                <rect x="-1000" width="2320" height="180" fill="#ffb6a4" />
                                <g stroke="#1b1931" stroke-width="2.6" stroke-linejoin="round">
                                    <circle cx="167" cy="90" r="73" fill="#1b1931" />
                                    <g fill="none" stroke="#56506f" stroke-width="1.4">
                                        <?php foreach ([65, 59, 53, 47, 41] as $r): ?>
                                            <circle cx="167" cy="90" r="<?= $r ?>" /><?php endforeach; ?>
                                    </g>
                                    <circle cx="167" cy="90" r="34" fill="#ffdc64" />
                                    <circle cx="167" cy="90" r="6" fill="#fffdf6" />
                                    <path d="M88 42v67a15 11-20 1 1-9-9V37l53-12v61a15 11-20 1 1-9-9V42l-35 8Z" fill="#967fff" />
                                    <path d="M231 90q-3 35-33 38 30 3 33 38 3-35 33-38-30-3-33-38Z" fill="#fffdf6" />
                                    <path d="M251 25v36m-18-18h36m-31-13 26 26m0-26-26 26" stroke-width="4" />
                                </g>
                            </svg>
                        <?php endif; ?>
                    </div>
                    <div class="copy">
                        <small><?= esc($item['category']) ?></small>
                        <h3><?= esc($item['name']) ?></h3>
                        <time datetime="<?= $date->format('Y-m-d\TH:i') ?>"><svg viewBox="0 0 24 24" aria-hidden="true">
                                <rect x="3" y="5" width="18" height="16" rx="3" />
                                <path d="M3 10h18M8 3v4m8-4v4" />
                            </svg><?= $date->format('D, j M Y') ?> · <?= esc($item['hours']) ?></time>
                        <div class="venue"><svg viewBox="0 0 24 24" aria-hidden="true">
                                <path d="M20 10c0 5-8 12-8 12S4 15 4 10a8 8 0 1 1 16 0Z" />
                                <circle cx="12" cy="10" r="3" />
                            </svg><?= esc($item['venue']) ?></div>
                        <p><?= esc($item['summary']) ?></p>
                        <div class="by"><?php if ($item['organizer'] !== ''): ?>Organized by <b><?= esc($item['organizer']) ?></b><?php else: ?>Organizer not listed<?php endif; ?></div>
                        <a class="btn" href="events-listing.php?event=<?= $key ?><?= $filters ? '&amp;' . esc($filters) : '' ?>" aria-label="View details for <?= esc($item['name']) ?>">View Details <span aria-hidden="true">→</span></a>
                    </div>
                </article>
            <?php endforeach; ?>
        </div>
        <?php $grid = ob_get_clean(); ?>
        <div class="results"><span aria-live="polite"><?= $count ?> event<?= $count === 1 ? '' : 's' ?></span>
            <a href="events-listing.php" <?= !$filters ? 'hidden' : '' ?>>Clear filters</a>
        </div>
        <?= $grid ?>
        <section class="empty" <?= $count ? 'hidden' : '' ?>><?php if ($program): ?><h2>No matching events</h2>
                <p>Try another name, venue or category.</p><?php else: ?><h2>No events published yet</h2>
                <p>Check back soon for new events.</p><?php endif; ?>
        </section>
        <script src="events-listing.js" defer></script>
    <?php endif; ?>
</div>
<?php finish(); ?>