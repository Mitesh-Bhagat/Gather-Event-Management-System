<?php
require __DIR__ . '/common.php';
// Development only. The payment buttons simulate outcomes. They never contact a bank.
$manage = isset($_GET['manage']);
if ($manage && !$admin) go('login.php');
$id = (int)filter_var($_GET['event'] ?? 0, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
$action = field('action');
$base = 'tickets.php' . ($manage ? '?manage=1' : '');
$url = $base . ($id ? ($manage ? '&' : '?') . 'event=' . $id : '');
$now = date('Y-m-d H:i:s');
function notice($text, $type = 'status')
{
    $_SESSION['ticket_message'] = [$type, $text];
}
function loadShow(PDO $db, int $id, bool $lock = false)
{
    $q = $db->prepare('SELECT e.*,o.capacity,o.price,o.is_open,o.demo_key
        FROM events e LEFT JOIN gather_box_office o ON o.event_id=e.id WHERE e.id=?' . ($lock ? ' FOR UPDATE' : ''));
    $q->execute([$id]);
    $show = $q->fetch(PDO::FETCH_ASSOC);
    if (!$show) return null;
    $q = $db->prepare('SELECT COUNT(*) FROM gather_registrations WHERE event_id=?');
    $q->execute([$id]);
    $show['booked'] = (int)$q->fetchColumn();
    return $show;
}
function demoEvents(PDO $db)
{
    $db->beginTransaction();
    foreach ([['free', 'Campus Photo Walk', 'Networking', 0, 7], ['paid', 'Web Design Workshop', 'Workshop', 100, 14]] as [$key, $title, $cat, $fee, $days]) {
        $exists = $db->prepare('SELECT event_id FROM gather_box_office WHERE demo_key=?');
        $exists->execute([$key]);
        if ($exists->fetchColumn()) continue;
        $day = (new DateTimeImmutable("+$days days"))->format('Y-m-d');
        $db->prepare('INSERT INTO events(title,description,starts,location) VALUES (?,?,?,?)')
            ->execute([$title . ' (Demo)', $fee ? 'Practise building a responsive web page. This event uses a simulated ₹100 payment. No money is collected.' : 'Bring a phone or camera and join a guided photo walk around campus. Free demo event.', $day . ' 10:00:00', $fee ? 'Computer Lab 2' : 'Campus Main Gate']);
        $event = (int)$db->lastInsertId();
        $db->prepare('INSERT INTO gather_event_info(event_id,category,organizer,end_time) VALUES (?,?,?,?)')
            ->execute([$event, $cat, 'Gather Demo Team', '12:00:00']);
        $db->prepare('INSERT INTO gather_box_office(event_id,price,capacity,is_open,demo_key) VALUES (?,?,25,1,?)')->execute([$event, $fee, $key]);
    }
    $db->commit();
}
try {
    $db->exec("CREATE TABLE IF NOT EXISTS gather_box_office (
        event_id INT PRIMARY KEY, price INT UNSIGNED NOT NULL, capacity INT UNSIGNED NOT NULL,
        is_open TINYINT NOT NULL DEFAULT 0, demo_key VARCHAR(12) UNIQUE,
        FOREIGN KEY(event_id) REFERENCES events(id) ON DELETE CASCADE
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    $db->exec("CREATE TABLE IF NOT EXISTS gather_registrations (
        id INT AUTO_INCREMENT PRIMARY KEY,event_id INT NOT NULL,attendee VARCHAR(120) NOT NULL,
        email VARCHAR(254) CHARACTER SET ascii COLLATE ascii_general_ci NOT NULL,
        pass_hash CHAR(64) CHARACTER SET ascii NOT NULL UNIQUE, fee INT UNSIGNED NOT NULL,
        method ENUM('Free','Simulated') NOT NULL, registered_at DATETIME NOT NULL,
        checked_at DATETIME NULL, checked_by VARCHAR(120) NULL,
        UNIQUE KEY one_registration(event_id,email),
        FOREIGN KEY(event_id) REFERENCES gather_box_office(event_id) ON DELETE CASCADE
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    if ($post && $manage && !$id && $action === 'demo') {
        initRequests($db);
        demoEvents($db);
        notice('Demo events ready. Existing demo events were kept.');
        go($base);
    }
    $show = $id ? loadShow($db, $id) : null;
    if (($id || !$manage) && !$show) {
        http_response_code(404);
        page('Event not found');
        echo '<p>Event not found. <a href="events-listing.php">View events</a></p>';
        finish();
        exit;
    }
    if ($post && !$id) throw new DomainException('Choose an event.');
    if ($post && $manage) {
        if ($action === 'settings') {
            $capacity = filter_var(field('capacity'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 10000]]);
            if (!$capacity || !in_array(field('price'), ['0', '100'], true)) throw new DomainException('Choose a valid price and capacity.');
            $price = (int)field('price');
            $db->beginTransaction();
            $show = loadShow($db, $id, true);
            if ($capacity < $show['booked']) throw new DomainException('Capacity cannot be below the number of issued passes.');
            if ($show['booked'] && $price !== (int)$show['price']) throw new DomainException('The fee is locked after the first registration.');
            $db->prepare('INSERT INTO gather_box_office(event_id,price,capacity,is_open) VALUES (?,?,?,?)
                ON DUPLICATE KEY UPDATE price=?,capacity=?,is_open=?')
                ->execute([$id, $price, $capacity, (int)(field('open') === '1'), $price, $capacity, (int)(field('open') === '1')]);
            $db->commit();
            notice('Booking settings saved.');
        } elseif ($action === 'check') {
            $code = strtoupper(trim(field('code')));
            if (!preg_match('/^GT-[A-F0-9]{32}$/D', $code)) throw new DomainException('Invalid pass format.');
            $hash = hash('sha256', $code);
            $q = $db->prepare('UPDATE gather_registrations SET checked_at=?,checked_by=? WHERE event_id=? AND pass_hash=? AND checked_at IS NULL');
            $q->execute([$now, $config['admin'], $id, $hash]);
            $used = $q->rowCount() === 1;
            $read = $db->prepare('SELECT attendee,checked_at FROM gather_registrations WHERE event_id=? AND pass_hash=?');
            $read->execute([$id, $hash]);
            $entry = $read->fetch(PDO::FETCH_ASSOC);
            if (!$entry) throw new DomainException('Invalid pass for this event.');
            if (!$used) throw new DomainException('Already checked in at ' . $entry['checked_at'] . '. Entry denied.');
            notice('Checked in: ' . $entry['attendee'] . '.');
        } else throw new DomainException('Unknown action.');
        go($url);
    }
    if ($post && !$manage) {
        if ($action === 'cancel') {
            unset($_SESSION['checkout'][$id]);
            go($url);
        }
        if (!in_array($action, ['start', 'success', 'fail'], true)) throw new DomainException('Invalid booking action.');
        if ($action === 'start') {
            $name = trim(field('attendee'));
            $email = strtolower(trim(field('email')));
            if (
                !preg_match('/^.{1,120}$/uD', $name) || !preg_match('/\S/u', $name) ||
                strlen($email) > 254 || !filter_var($email, FILTER_VALIDATE_EMAIL)
            ) throw new DomainException('Enter a name and a valid email address.');
        } else {
            $order = $_SESSION['checkout'][$id] ?? null;
            if (!$order || $order['until'] < time() || !hash_equals($order['nonce'], field('order'))) throw new DomainException('Checkout expired. Start again.');
            if ($action === 'fail') {
                notice('Simulated payment failed. No pass was issued or seat taken. You can retry.', 'alert');
                go($url);
            }
            $name = $order['name'];
            $email = $order['email'];
        }
        // Lock the event before counting seats. A pending checkout does not reserve a seat.
        $db->beginTransaction();
        $show = loadShow($db, $id, true);
        if (!$show || !$show['is_open'] || $show['starts'] <= date('Y-m-d H:i:s')) throw new DomainException('Registration is closed.');
        if ($show['booked'] >= (int)$show['capacity']) throw new DomainException('This event is full.');
        $existing = $db->prepare('SELECT id FROM gather_registrations WHERE event_id=? AND email=?');
        $existing->execute([$id, $email]);
        if ($existing->fetchColumn()) throw new DomainException('This email is already registered for this event.');
        $price = (int)$show['price'];
        if ($action === 'start' && field('quote') !== (string)$price) throw new DomainException('The event fee changed. Review it before registering.');
        if ($action === 'start' && $price === 100) {
            $db->commit();
            $_SESSION['checkout'][$id] = ['name' => $name, 'email' => $email, 'until' => time() + 600, 'nonce' => bin2hex(random_bytes(20))];
            go($url);
        }
        if (($price !== 0 || $action !== 'start') && !($price === 100 && $action === 'success')) throw new DomainException('Price changed. Start registration again.');
        $code = 'GT-' . strtoupper(bin2hex(random_bytes(16)));
        $db->prepare('INSERT INTO gather_registrations(event_id,attendee,email,pass_hash,fee,method,registered_at) VALUES (?,?,?,?,?,?,?)')
            ->execute([$id, $name, $email, hash('sha256', $code), $price, $price ? 'Simulated' : 'Free', $now]);
        $db->commit();
        unset($_SESSION['checkout'][$id]);
        $_SESSION['passes'][$id] = $code;
        go($url);
    }
} catch (Throwable $e) {
    if ($db->inTransaction()) $db->rollBack();
    if ($e instanceof DomainException) {
        notice($e->getMessage(), 'alert');
        go($url);
    }
    error_log('Gather tickets: ' . $e->getCode());
    http_response_code(503);
    exit('Tickets are unavailable. Check MySQL and table permissions.');
}
page($manage ? 'Tickets and attendance' : 'Event pass');
?>
<link rel="stylesheet" href="tickets.css">
<div class="tix">
    <a class="back" href="<?= $manage ? ($id ? 'tickets.php?manage=1' : 'dashboard.php') : 'events-listing.php?event=event-' . $id ?>">← <?= $manage ? ($id ? 'All ticket settings' : 'Dashboard') : 'Event details' ?></a>
    <?php if (isset($_SESSION['ticket_message'])):
        [$role, $msg] = $_SESSION['ticket_message'];
        unset($_SESSION['ticket_message']); ?>
        <p role="<?= $role ?>"><?= esc($msg) ?></p>
    <?php endif;
    if ($manage && !$id): ?>
        <div class="line">
            <h1>Tickets &amp; attendance</h1>
            <form method="post"><?php token(); ?><button name="action" value="demo">Create two demo events</button></form>
        </div>
        <p class="strip">Local test only. The demo creates one free event and one ₹100 event with 25 seats each. No actual payments are collected.</p>
        <?php $events = $db->query('SELECT e.*,o.price,o.is_open,o.capacity, (SELECT COUNT(*) FROM gather_registrations r WHERE r.event_id=e.id) AS booked FROM events e LEFT JOIN gather_box_office o ON o.event_id=e.id ORDER BY o.demo_key IS NULL,e.starts DESC');
        foreach ($events as $event): ?>
            <div class="line entry">
                <div>
                    <h3><?= esc($event['title']) ?></h3>
                    <p><?= date('j M Y · g:i A', strtotime($event['starts'])) ?> · <?= $event['capacity'] ? ($event['price'] ? '₹100 demo' : 'Free') . ' · ' . $event['booked'] . '/' . $event['capacity'] . ' booked' : 'Not configured' ?> · <?= $event['is_open'] && $event['starts'] > $now ? 'Open' : 'Closed' ?></p>
                </div>
                <a href="tickets.php?manage=1&amp;event=<?= (int)$event['id'] ?>">Manage &amp; check in →</a>
            </div>
        <?php endforeach;
    else:
        $price = (int)$show['price'];
        $fee = $price ? '₹100 · simulation' : 'Free';
        $left = max(0, (int)$show['capacity'] - $show['booked']);
        $open = $show['is_open'] && $show['starts'] > $now;
        $when = date('D, j M Y · g:i A', strtotime($show['starts']));
        if ($manage):
            $q = $db->prepare('SELECT id,attendee,email,checked_at FROM gather_registrations WHERE event_id=? ORDER BY id DESC');
            $q->execute([$id]);
            $people = $q->fetchAll(PDO::FETCH_ASSOC);
        ?>
            <h1><?= esc($show['title']) ?></h1>
            <div class="line">
                <p><?= $when ?> · <?= esc($show['location']) ?></p><a href="events-listing.php?event=event-<?= $id ?>">View event →</a>
            </div>
            <div class="strip"><b><?= $show['booked'] ?> registered · <?= count(array_filter(array_column($people, 'checked_at'))) ?> checked in</b> · <?= $open ? 'Bookings open' : 'Bookings closed' ?></div>
            <?php if ($show['capacity']): ?>
                <form class="panel" method="post"><?php token(); ?>
                    <small>ENTRY DESK</small>
                    <h2>Check in a guest</h2>
                    <p>Scan a pass or enter its code. Test check-in is available before the event.</p>
                    <div class="tools"><button type="button" id="camera" class="subtle">Scan with camera</button><button type="button" class="subtle" id="pick">Choose QR image</button></div>
                    <input hidden type="file" id="qr-file" accept="image/png,image/jpeg,image/webp">
                    <video id="preview" muted playsinline hidden></video>
                    <p id="scan-note" aria-live="polite"></p>
                    <label>Pass code<input name="code" id="code" placeholder="GT-…" maxlength="35" autocomplete="off" required></label>
                    <button name="action" value="check">Check in</button>
                </form>
            <?php endif; ?>
            <form method="post" class="panel"><?php token(); ?>
                <h2>Booking settings</h2>
                <div class="pair">
                    <label>Pass type<select name="price">
                            <option value="0">Free</option>
                            <option value="100" <?= $price ? 'selected' : '' ?>>₹100 · simulation</option>
                        </select></label>
                    <label>Capacity<input name="capacity" type="number" min="<?= max(1, $show['booked']) ?>" max="10000" required value="<?= (int)($show['capacity'] ?? 25) ?>"></label>
                </div>
                <label>Registration<select name="open">
                        <option value="0">Closed</option>
                        <option value="1" <?= $show['is_open'] ? 'selected' : '' ?>>Open</option>
                    </select></label>
                <p class="muted">One pass per email. The price locks after the first booking. Registration ends at the start time.</p>
                <button name="action" value="settings">Save settings</button>
            </form>
            <h2>Guest list</h2>
            <?php if (!$people): ?><p>No registrations yet.</p><?php endif; ?>
            <?php foreach ($people as $person): ?>
                <div class="line entry">
                    <div><b>#<?= $person['id'] ?> · <?= esc($person['attendee']) ?></b>
                        <p><?= esc($person['email']) ?></p>
                    </div>
                    <span><?= $person['checked_at'] ? 'Checked in · ' . $person['checked_at'] : 'Not checked in' ?></span>
                </div>
            <?php endforeach;
        else:
            $pass = null;
            $code = $_SESSION['passes'][$id] ?? '';
            if ($code) {
                $stmt = $db->prepare('SELECT * FROM gather_registrations WHERE event_id=? AND pass_hash=?');
                $stmt->execute([$id, hash('sha256', $code)]);
                $pass = $stmt->fetch(PDO::FETCH_ASSOC);
            }
            $order = $_SESSION['checkout'][$id] ?? null;
            if ($order && $order['until'] < time()) {
                unset($_SESSION['checkout'][$id]);
                $order = null;
            }
            if ($pass): ?>
                <article class="panel pass">
                    <small>GATHER · DEMO PASS #<?= $pass['id'] ?></small>
                    <h2><?= esc($show['title']) ?></h2>
                    <p><?= $when ?><br><?= esc($show['location']) ?></p>
                    <h3><?= esc($pass['attendee']) ?></h3>
                    <p><?= $pass['fee'] ? '₹100 simulated · no money charged' : 'Free entry' ?> · <?= $pass['checked_at'] ? 'Checked in' : 'Admit one' ?></p>
                    <canvas id="pass-qr" data-value="<?= esc($code) ?>" data-number="<?= $pass['id'] ?>" aria-label="QR entry pass"></canvas>
                    <code><?= esc($code) ?></code>
                    <p class="muted no-print">Save this pass now. It is available only in this browser session. Keep the code private.</p>
                    <button id="print-pass">Print / Save as PDF</button><button class="subtle" id="save-code">Save QR image</button>
                </article>
            <?php elseif (!$open || !$left): ?>
                <div class="panel">
                    <h2><?= $open ? 'Sold out' : 'Registration closed' ?></h2>
                    <p><?= esc($show['title']) ?></p>
                </div>
            <?php elseif ($order && $price): ?>
                <form method="post" class="panel"><?php token(); ?>
                    <input type="hidden" name="order" value="<?= esc($order['nonce']) ?>">
                    <small>LOCAL PAYMENT SIMULATOR</small>
                    <h1>Test checkout</h1>
                    <h3><?= esc($show['title']) ?></h3>
                    <p><?= esc($order['name']) ?> · <?= esc($order['email']) ?></p>
                    <div class="strip line"><b>1 pass</b><b class="fee">₹100</b></div>
                    <p>No real money is charged. Choose a result to test the booking. A seat is assigned only on success.</p>
                    <button name="action" value="success">Simulate ₹100 success</button>
                    <button class="subtle" name="action" value="fail">Simulate failure</button>
                    <button class="dark" name="action" value="cancel">Cancel checkout</button>
                </form>
            <?php else: ?>
                <form class="panel" method="post"><?php token(); ?>
                    <input type="hidden" name="quote" value="<?= $price ?>">
                    <small>EVENT REGISTRATION</small>
                    <h1><?= esc($show['title']) ?></h1>
                    <p><?= $when ?> · <?= esc($show['location']) ?></p>
                    <div class="strip line"><b><?= $fee ?></b><span><?= $left ?> seats left</span></div>
                    <label>Attendee name<input name="attendee" required maxlength="120" autocomplete="name"></label>
                    <label>Email address<input type="email" name="email" required maxlength="254" autocomplete="email"></label>
                    <p class="muted">One pass per email. Save your pass after booking. No email will be sent.</p>
                    <button name="action" value="start"><?= $price ? 'Continue to ₹100 simulator' : 'Get free pass' ?> →</button>
                </form>
    <?php endif;
        endif;
    endif; ?>
</div>
<script defer src="tickets.js"></script>
<?php finish(); ?>