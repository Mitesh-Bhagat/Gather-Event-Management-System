<?php
require __DIR__ . '/common.php';
initRequests($db);
define('GATHER_REQUEST_PAGE', true);
require __DIR__ . '/payment-requests.php';
if (isset($_GET['track'])) {
    fundsTracker($db);
    return;
}
$errors = [];
$limits = [
    'requester' => 120,
    'email' => 254,
    'phone' => 30,
    'title' => 120,
    'category' => 60,
    'location' => 200,
    'description' => 3000,
    'notes' => 2000
];
$data = [];
foreach ($limits as $key => $max) {
    $value = trim(field($key));
    $data[$key] = $value;
    if (
        $post && !($key === 'notes' && $value === '') &&
        (!preg_match('/^.{1,' . $max . '}$/usD', $value) || !preg_match('/\S/u', $value))
    ) {
        $errors['fields'] = 'Complete all required fields within the character limits.';
    }
}
if ($post) {
    $wantsSupport = field('support') === 'yes';
    $amount = null;
    $reason = '';
    try {
        $reason = fundsNote('support_reason');
        if (trim(field('requested_amount')) !== '') $amount = fundsAmount(field('requested_amount'));
        $wantsSupport = $wantsSupport || $amount !== null || $reason !== '';
    } catch (DomainException $e) {
        $errors[] = $e->getMessage();
    }
    if (!filter_var($data['email'], FILTER_VALIDATE_EMAIL)) $errors[] = 'Enter a valid email address.';
    $digits = preg_replace('/[ ()-]/', '', $data['phone']);
    if (!preg_match('/^\+?[0-9]{10,15}$/D', $digits) || !preg_match('/^\+?[0-9 ()-]+$/D', $data['phone'])) {
        $errors[] = 'Enter a contact number with 10 to 15 digits.';
    }
    $day = field('date');
    $start = field('time');
    $end = field('end_time');
    $clock = '/^(?:[01][0-9]|2[0-3]):[0-5][0-9]$/D';
    if (
        !preg_match('/^[1-9][0-9]{3}-[0-9]{2}-[0-9]{2}$/D', $day) ||
        !checkdate((int)substr($day, 5, 2), (int)substr($day, 8, 2), (int)substr($day, 0, 4)) ||
        $day . ' ' . $start <= date('Y-m-d H:i')
    ) $errors[] = 'Choose a future date and start time.';
    if (!preg_match($clock, $start) || !preg_match($clock, $end) || $end <= $start) {
        $errors[] = 'The end time must be later on the same day.';
    }
    if (!isset($_SESSION['request_form']) || !hash_equals($_SESSION['request_form'], field('form_id'))) {
        $errors[] = 'This form has already been used or has expired. Review the fields before submitting again.';
    }
    if (!$errors) {
        try {
            $db->beginTransaction();
            $stmt = $db->prepare('INSERT INTO event_requests
                (requester,email,phone,title,category,location,description,notes,starts,end_time,submitted_at)
                VALUES (:requester,:email,:phone,:title,:category,:location,:description,:notes,:starts,:end_time,:submitted_at)');
            $stmt->execute($data + ['starts' => $day . ' ' . $start, 'end_time' => $end, 'submitted_at' => date('Y-m-d H:i:s')]);
            $id = (int)$db->lastInsertId();
            $secret = fundsCreate($db, $id, $wantsSupport, $amount, $reason);
            $db->commit();
            $_SESSION['request_receipt'] = $id;
            $_SESSION['receipt_code'] = $secret;
            $_SESSION['track_funds'] = hash('sha256', $secret);
            unset($_SESSION['request_form']);
            go('request-event.php');
        } catch (PDOException $e) {
            if ($db->inTransaction()) $db->rollBack();
            error_log('Submission error: ' . $e->getCode());
            http_response_code(503);
            $errors[] = 'Unable to save your request. Please try again later.';
        }
    } else http_response_code(422);
}
$_SESSION['request_form'] ??= bin2hex(random_bytes(24));
page('Request to Organise an Event');
?>
<div class="requests">
    <?php if (isset($_SESSION['request_receipt'])): ?>
        <section class="panel receipt" role="status">
            <small>REQUEST #<?= (int)$_SESSION['request_receipt'] ?></small>
            <h2>Event request submitted</h2>
            <p>Your request is pending admin review. Keep this request number for reference.</p>
            <?php if (isset($_SESSION['receipt_code'])): ?>
                <label>Private tracking code<input readonly value="<?= esc($_SESSION['receipt_code']) ?>"></label>
                <p>Save this code now. Anyone with it can view and respond to payment requests. Check back here for updates. No email is sent.</p>
                <div class="actions"><a href="request-event.php?track=1">Track request and payments →</a></div>
            <?php unset($_SESSION['receipt_code']);
            endif; ?>
            <div class="actions"><a class="btn" href="events-listing.php">View events</a><a href="request-event.php">Submit another request</a></div>
        </section>
    <?php unset($_SESSION['request_receipt']);
    else: ?>
        <form class="panel proposal" method="post">
            <?php token(); ?><input type="hidden" name="form_id" value="<?= $_SESSION['request_form'] ?>">
            <small>COMMUNITY EVENTS</small>
            <h1>Request to Organise an Event</h1>
            <p>Already submitted? <a href="request-event.php?track=1">Track your request →</a></p>
            <?php foreach ($errors as $message): ?><p role="alert"><?= esc($message) ?></p><?php endforeach; ?>
            <h3>Contact details</h3>
            <p>If approved, your name will appear as the organizer. Your email and contact number stay private.</p>
            <label>Requester name<input name="requester" autocomplete="name" maxlength="120" value="<?= esc($data['requester']) ?>" required></label>
            <div class="pair">
                <label>Email address<input type="email" name="email" autocomplete="email" maxlength="254" value="<?= esc($data['email']) ?>" required></label>
                <label>Contact number<input type="tel" name="phone" autocomplete="tel" maxlength="30" minlength="10" placeholder="+91 98765 43210" value="<?= esc($data['phone']) ?>" required></label>
            </div>
            <h3>Event details</h3>
            <div class="pair">
                <label>Event name<input name="title" maxlength="120" value="<?= esc($data['title']) ?>" required></label>
                <label>Event category<input name="category" list="categories" maxlength="60" value="<?= esc($data['category']) ?>" required></label>
            </div>
            <datalist id="categories"><?php foreach (['Technical', 'Workshop', 'Networking', 'Cultural', 'Sports', 'Seminar', 'Other'] as $c): ?><option value="<?= $c ?>"></option><?php endforeach; ?></datalist>
            <label>Proposed event date<input name="date" type="date" min="<?= date('Y-m-d') ?>" value="<?= esc(field('date')) ?>" required></label>
            <div class="pair">
                <label>Event start time<input name="time" type="time" value="<?= esc(field('time')) ?>" required></label>
                <label>Event end time<input name="end_time" type="time" value="<?= esc(field('end_time')) ?>" required></label>
            </div>
            <label>Event venue<input name="location" maxlength="200" value="<?= esc($data['location']) ?>" required></label>
            <label>Event description<textarea name="description" rows="4" maxlength="3000" required><?= esc($data['description']) ?></textarea></label>
            <label>Additional information (optional)<textarea name="notes" rows="3" placeholder="For the admin only" maxlength="2000"><?= esc($data['notes']) ?></textarea></label>
            <h3>Financial support (optional)</h3>
            <p>Leave this section blank if you don’t need support. Enter an amount or a reason to request support, or select the option below if you’re unsure of the amount.</p>
            <label class="actions"><span><input name="support" type="checkbox" value="yes" <?= field('support') === 'yes' ? 'checked' : '' ?>></span> Request financial support
            </label>
            <label>Requested amount in ₹ (optional)<input name="requested_amount" type="number" step="0.01" min="0.01" max="9999999999.99" placeholder="e.g. 2500" value="<?= esc(field('requested_amount')) ?>"></label>
            <label>Reason for support (optional)<textarea name="support_reason" rows="2" maxlength="500" placeholder="Venue, equipment or other expenses"><?= esc(field('support_reason')) ?></textarea></label>
            <p>Support is reviewed separately from event approval. No money is transferred here.</p>
            <button>Submit Event Request</button>
        </form>
    <?php endif; ?>
</div>
<?php finish(); ?>