<?php
require __DIR__ . '/common.php';
if (!$admin) go('login.php');
initRequests($db);
define('GATHER_REQUEST_PAGE', true);
require __DIR__ . '/payment-requests.php';

function decideRequest(PDO $db, int $id, string $action, string $actor)
{
    // Serialize publication across different requests for the same event.
    // The named lock is per connection, not per PHP session.
    $locked = false;
    try {
        if ($action === 'approve') {
            $locked = (int)$db->query("SELECT GET_LOCK('gather_local.request_publish',5)")->fetchColumn() === 1;
            if (!$locked) return ['alert', 'Another publication is in progress. Try again.'];
        }
        $db->beginTransaction();
        $find = $db->prepare('SELECT * FROM event_requests WHERE id=? FOR UPDATE');
        $find->execute([$id]);
        $r = $find->fetch(PDO::FETCH_ASSOC);
        if (!$r || $r['status'] !== 'Pending') {
            $db->rollBack();
            return ['alert', 'This request is no longer pending. No changes were made.'];
        }
        $eventId = null;
        $status = 'Rejected';
        if ($action === 'approve') {
            $match = $db->prepare('SELECT id FROM events WHERE starts=? AND title=? AND location=? LIMIT 1 FOR UPDATE');
            $match->execute([$r['starts'], $r['title'], $r['location']]);
            if ($match->fetchColumn() !== false) {
                $db->rollBack();
                return ['alert', 'An event with this name, start time and venue already exists. The request remains pending. Review the existing event before rejecting a duplicate.'];
            }
            $db->prepare('INSERT INTO events(title,description,starts,location) VALUES (?,?,?,?)')
                ->execute([$r['title'], $r['description'], $r['starts'], $r['location']]);
            $eventId = (int)$db->lastInsertId();
            $db->prepare('INSERT INTO gather_event_info(event_id,category,organizer,end_time) VALUES (?,?,?,?)')
                ->execute([$eventId, $r['category'], $r['requester'], $r['end_time']]);
            $status = 'Approved';
        }
        $update = $db->prepare("UPDATE event_requests SET status=?,event_id=?,decided_at=?,decided_by=? WHERE id=? AND status='Pending'");
        $update->execute([$status, $eventId, date('Y-m-d H:i:s'), $actor, $id]);
        if ($update->rowCount() !== 1) throw new RuntimeException('Decision conflict');
        $db->commit();
        return ['status', $eventId ? 'Request approved and event published.' : 'Request rejected. No event was published.'];
    } catch (Throwable $e) {
        if ($db->inTransaction()) $db->rollBack();
        error_log('Request decision failed: ' . $e->getCode());
        return ['alert', 'The decision could not be saved. Check the request status before retrying.'];
    } finally {
        if ($locked) $db->query("SELECT RELEASE_LOCK('gather_local.request_publish')");
    }
}
$id = filter_var($_GET['id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
if ($post) {
    if (isset($_POST['funds'])) {
        if (!$id) {
            http_response_code(400);
            exit('Invalid request.');
        }
        try {
            $message = fundsUpdate($db, $id, field('funds'));
            $_SESSION['request_result'][$id] = ['status', $message];
        } catch (Throwable $e) {
            $_SESSION['request_result'][$id] = ['alert', $e instanceof DomainException ? $e->getMessage() : 'Could not update the payment request.'];
        }
        go('event-requests.php?id=' . $id . '&funds=1#payments');
    }
    $action = field('decision');
    if (!$id || !in_array($action, ['approve', 'reject'], true)) {
        http_response_code(400);
        exit('Invalid decision or request ID.');
    }
    $_SESSION['request_result'][$id] = decideRequest($db, $id, $action, $config['admin']);
    go('event-requests.php?id=' . $id);
}
if (isset($_GET['id'])) {
    $stmt = $db->prepare('SELECT * FROM event_requests WHERE id=?');
    $stmt->execute([$id ?: 0]);
    $r = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$r) http_response_code(404);
    page('Request details');
?>
    <div class="requests">
        <div class="row"><a href="event-requests.php">← All requests</a></div>
        <?php if (!$r): ?><div class="empty">Request not found.</div>
        <?php else: ?>
            <article class="review">
                <div class="heading"><small>REQUEST #<?= $id ?></small><span class="state <?= $r['status'] ?>"><?= $r['status'] ?></span></div>
                <h1><?= esc($r['title']) ?></h1>
                <?php if (isset($_SESSION['request_result'][$id]) && !isset($_GET['funds'])):
                    [$role, $message] = $_SESSION['request_result'][$id];
                    unset($_SESSION['request_result'][$id]); ?>
                    <p role="<?= $role ?>"><?= esc($message) ?></p>
                <?php endif; ?>
                <dl>
                    <?php $info = [
                        'Requester name' => $r['requester'],
                        'Email address' => $r['email'],
                        'Contact number' => $r['phone'],
                        'Event category' => $r['category'],
                        'Proposed date and time' => requestWhen($r),
                        'Venue' => $r['location'],
                        'Submitted' => date('j M Y · g:i A', strtotime($r['submitted_at']))
                    ];
                    if ($r['decided_at']) $info['Reviewed by'] = $r['decided_by'] . ' · ' . date('j M Y, g:i A', strtotime($r['decided_at']));
                    foreach ($info as $label => $value): ?>
                        <div>
                            <dt><?= $label ?></dt>
                            <dd><?= esc($value) ?></dd>
                        </div>
                    <?php endforeach; ?>
                </dl>
                <h3>Event description</h3>
                <p><?= esc($r['description']) ?></p>
                <h3>Additional information</h3>
                <p><?= esc($r['notes'] !== '' && $r['notes'] !== null ? $r['notes'] : 'None provided') ?></p>
                <?php if ($r['status'] === 'Pending'): ?>
                    <div class="decision">
                        <p>Approval publishes the event with the requester as organizer. Decisions are final.</p>
                        <form class="actions" method="post" action="event-requests.php?id=<?= $id ?>">
                            <?php token(); ?>
                            <button name="decision" value="approve">Approve and publish</button>
                            <button class="reject" name="decision" value="reject">Reject request</button>
                        </form>
                    </div>
                <?php elseif ($r['event_id']): ?>
                    <div class="actions"><a class="btn" href="events-listing.php?event=event-<?= (int)$r['event_id'] ?>">View published event →</a></div>
                <?php endif; ?>
                <?php fundsAdmin($db, $id, $r['status']); ?>
            </article>
        <?php endif; ?>
    </div>
<?php finish();
    return;
}
$q = is_string($_GET['q'] ?? null) ? trim($_GET['q']) : '';
if (!preg_match('/^.{0,200}$/usD', $q)) {
    http_response_code(400);
    exit('Enter a shorter search.');
}
$states = ['Pending', 'Approved', 'Rejected'];
$status = in_array($_GET['status'] ?? '', $states, true) ? $_GET['status'] : '';
$where = [];
$args = [];
if ($status !== '') {
    $where[] = 'status=?';
    $args[] = $status;
}
if ($q !== '') {
    $where[] = "(id = ? OR LOCATE(?, CONCAT_WS(' ',title,requester,email,category,location,description)) > 0)";
    $number = ltrim($q, '#');
    $args[] = preg_match('/^[0-9]{1,10}$/D', $number) ? (int)$number : 0;
    $args[] = $q;
}
$money = is_string($_GET['financial'] ?? null) ? $_GET['financial'] : '';
$rules = [
    'support' => "support_status='Pending'",
    'accepted' => "support_status='Accepted'",
    'denied' => "support_status='Rejected'",
    'charge' => "charge_status='Requested'",
    'agreed' => "charge_status='Agreed'",
    'declined' => "charge_status='Declined'"
];
if (isset($rules[$money])) $where[] = "id IN (SELECT request_id FROM gather_request_funds WHERE " . $rules[$money] . ")";
$condition = $where ? ' WHERE ' . implode(' AND ', $where) : '';
$stmt = $db->prepare('SELECT COUNT(*) FROM event_requests' . $condition);
$stmt->execute($args);
$total = (int)$stmt->fetchColumn();
$pages = max(1, (int)ceil($total / 15));
$number = min($pages, max(1, (int)filter_var($_GET['page'] ?? 1, FILTER_VALIDATE_INT)));
$offset = ($number - 1) * 15;
$stmt = $db->prepare("SELECT * FROM event_requests $condition ORDER BY submitted_at DESC,id DESC LIMIT 15 OFFSET $offset");
$stmt->execute($args);
$rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
$base = 'event-requests.php?' . http_build_query(['q' => $q, 'status' => $status, 'financial' => $money]) . '&page=';
page('Event Requests');
?>
<div class="requests">
    <div class="row">
        <h1>Event Requests</h1><a href="dashboard.php">Dashboard →</a>
    </div>
    <form method="get" class="tools" role="search">
        <input type="search" name="q" maxlength="200" value="<?= esc($q) ?>" aria-label="Search requests" placeholder="Search by ID, event, requester, email or venue">
        <select name="status" aria-label="Filter by status">
            <option value="">All statuses</option>
            <?php foreach ($states as $state): ?><option <?= $status === $state ? 'selected' : '' ?>><?= $state ?></option><?php endforeach; ?>
        </select>
        <select name="financial" aria-label="Financial requests">
            <option value="">All payment statuses</option>
            <?php foreach (['support' => 'Pending support', 'accepted' => 'Accepted support', 'denied' => 'Rejected support', 'charge' => 'Payment requested', 'agreed' => 'Payment agreed', 'declined' => 'Payment declined'] as $key => $text): ?>
                <option value="<?= $key ?>" <?= $money === $key ? 'selected' : '' ?>><?= $text ?></option>
            <?php endforeach; ?>
        </select>
        <button>Search</button><a href="event-requests.php">Clear</a>
    </form>
    <p class="result-count"><?= $total ?> request<?= $total === 1 ? '' : 's' ?></p>
    <?php requestTable($rows); ?>
    <?php if ($pages > 1): ?><div class="actions">
            <?php if ($number > 1): ?><a href="<?= esc($base . ($number - 1)) ?>">← Previous</a><?php endif; ?>
            Page <?= $number ?> of <?= $pages ?>
            <?php if ($number < $pages): ?><a href="<?= esc($base . ($number + 1)) ?>">Next →</a><?php endif; ?>
        </div><?php endif; ?>
</div>
<?php finish(); ?>