<?php
// Shared by request-event.php and event-requests.php, after common.php and initRequests().
if (!defined('GATHER_REQUEST_PAGE')) {
    http_response_code(404);
    exit;
}
try {
    $db->exec(<<<'SQL'
CREATE TABLE IF NOT EXISTS gather_request_funds (
    request_id INT PRIMARY KEY,
    access_hash CHAR(64) CHARACTER SET ascii NOT NULL UNIQUE,
    support_status ENUM('None','Pending','Accepted','Rejected') NOT NULL DEFAULT 'None',
    original_amount DECIMAL(12,2) NULL,
    support_amount DECIMAL(12,2) NULL,
    support_reason VARCHAR(500) NOT NULL DEFAULT '',
    review_note VARCHAR(500) NOT NULL DEFAULT '',
    charge_status ENUM('None','Requested','Agreed','Declined','Withdrawn') NOT NULL DEFAULT 'None',
    charge_amount DECIMAL(12,2) NULL,
    charge_note VARCHAR(500) NOT NULL DEFAULT '',
    revision INT UNSIGNED NOT NULL DEFAULT 1,
    changed_at DATETIME NOT NULL,
    FOREIGN KEY (request_id) REFERENCES event_requests(id) ON DELETE CASCADE,
    INDEX (support_status), INDEX (charge_status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
SQL);
} catch (PDOException $e) {
    error_log('Request funds setup: ' . $e->getCode());
    http_response_code(503);
    exit('Check the database table creation permissions.');
}
// Keep money as decimal strings throughout. Never round an invalid input.
function fundsAmount($input)
{
    $input = trim($input);
    if (
        !preg_match('/^[0-9]{1,10}(?:\.[0-9]{1,2})?$/D', $input) ||
        !preg_match('/[1-9]/', $input)
    ) {
        throw new DomainException('Enter a positive INR amount with up to 10 whole digits and two decimal places.');
    }
    return $input;
}
function fundsNote($key)
{
    $value = trim(field($key));
    if (!preg_match('/^.{0,500}$/usD', $value)) throw new DomainException('Use up to 500 characters for each payment note.');
    return $value;
}
function fundsMoney($amount)
{
    if ($amount === null) return 'Amount to be discussed';
    [$whole, $part] = explode('.', (string)$amount);
    if (strlen($whole) > 3) {
        $whole = preg_replace('/\B(?=(\d{2})+(?!\d))/', ',', substr($whole, 0, -3)) . ',' . substr($whole, -3);
    }
    return '₹' . $whole . '.' . $part;
}
function fundsCreate(PDO $db, $id, $support = false, $amount = null, $reason = '')
{
    $secret = bin2hex(random_bytes(16));
    $db->prepare('INSERT INTO gather_request_funds
        (request_id,access_hash,support_status,original_amount,support_amount,support_reason,changed_at)
        VALUES (?,?,?,?,?,?,?)')->execute([
        $id,
        hash('sha256', $secret),
        $support ? 'Pending' : 'None',
        $amount,
        $amount,
        $reason,
        date('Y-m-d H:i:s')
    ]);
    return $secret;
}
function fundsRead(PDO $db, $id)
{
    $stmt = $db->prepare('SELECT * FROM gather_request_funds WHERE request_id=?');
    $stmt->execute([$id]);
    return $stmt->fetch(PDO::FETCH_ASSOC);
}
function fundsVersion($row)
{
    token();
    echo '<input type="hidden" name="revision" value="' . (int)($row['revision'] ?? 0) . '">';
}
function fundsUpdate(PDO $db, int $id, string $op, ?string $trackingHash = null)
{
    global $admin;
    $db->beginTransaction();
    try {
        $q = $db->prepare('SELECT status FROM event_requests WHERE id=? FOR UPDATE');
        $q->execute([$id]);
        $state = $q->fetchColumn();
        if (!$state || $state === 'Rejected') throw new DomainException('This event request is closed.');
        $f = fundsRead($db, $id);
        if (field('revision') !== (string)($f['revision'] ?? 0)) throw new DomainException('The request changed. Review the latest amounts and try again.');
        $stamp = date('Y-m-d H:i:s');
        $code = null;
        if ($trackingHash !== null) {
            if (
                !$f || !hash_equals($f['access_hash'], $trackingHash) || $f['charge_status'] !== 'Requested'
                || !in_array($op, ['agree', 'decline'], true)
            ) throw new DomainException('This payment request cannot be answered.');
            $set = 'charge_status=?';
            $args = [$op === 'agree' ? 'Agreed' : 'Declined'];
            $message = 'Your response was saved. No money has moved.';
        } elseif (!$admin) {
            throw new DomainException('Admin login required.');
        } elseif (in_array($op, ['revise', 'accept', 'deny'], true)) {
            if (!$f || $f['support_status'] === 'None') throw new DomainException('No support request exists.');
            $amount = $f['support_amount'];
            if ($op !== 'deny') $amount = fundsAmount(field('support_amount'));
            $status = ['revise' => 'Pending', 'accept' => 'Accepted', 'deny' => 'Rejected'][$op];
            $set = 'support_status=?,support_amount=?,review_note=?';
            $args = [$status, $amount, fundsNote('review_note')];
            $message = 'Support decision saved. No money has moved.';
        } elseif ($op === 'send') {
            $amount = fundsAmount(field('charge_amount'));
            $note = fundsNote('charge_note');
            if (!$f) $code = fundsCreate($db, $id);
            if (
                $f && in_array($f['charge_status'], ['Agreed', 'Declined'], true)
                && $f['charge_amount'] === fundsDecimal($amount) && $note === $f['charge_note']
            ) {
                throw new DomainException('The requester already responded to these terms.');
            }
            $set = "charge_status='Requested',charge_amount=?,charge_note=?";
            $args = [$amount, $note];
            $message = 'Payment request saved to the private status page. No email was sent.';
        } elseif ($op === 'withdraw' && $f && in_array($f['charge_status'], ['Requested', 'Agreed'], true)) {
            $set = "charge_status='Withdrawn'";
            $args = [];
            $message = 'Payment request withdrawn.';
        } elseif ($op === 'replace_code') {
            if (!$f) throw new DomainException('Create a payment request first.');
            $code = bin2hex(random_bytes(16));
            $set = 'access_hash=?';
            $args = [hash('sha256', $code)];
            $message = 'New private code generated. The previous code no longer works.';
        } else throw new DomainException('Unknown payment action.');
        $db->prepare("UPDATE gather_request_funds SET $set,revision=revision+1,changed_at=? WHERE request_id=?")
            ->execute(array_merge($args, [$stamp, $id]));
        $db->commit();
        if ($code !== null) $_SESSION['funds_code'][$id] = $code;
        return $message;
    } catch (Throwable $e) {
        if ($db->inTransaction()) $db->rollBack();
        throw $e;
    }
}
function fundsDecimal($amount)
{
    [$whole, $part] = array_pad(explode('.', $amount), 2, '');
    return (ltrim($whole, "0") === "" ? "0" : ltrim($whole, "0")) . '.' . str_pad($part, 2, '0');
}
function fundsSummary($f)
{
?>
    <dl>
        <div>
            <dt>Financial support</dt>
            <dd><?= $f['support_status'] === 'None' ? 'Not requested' : esc($f['support_status']) ?></dd>
        </div>
        <?php if ($f['support_status'] !== 'None'): ?>
            <div>
                <dt>Originally requested</dt>
                <dd><?= fundsMoney($f['original_amount']) ?></dd>
            </div>
            <div>
                <dt><?= $f['support_status'] === 'Accepted' ? 'Accepted amount' : 'Proposed amount' ?></dt>
                <dd><?= fundsMoney($f['support_amount']) ?></dd>
            </div>
            <?php if ($f['support_reason'] !== ''): ?><div>
                    <dt>Purpose</dt>
                    <dd><?= esc($f['support_reason']) ?></dd>
                </div><?php endif; ?>
            <?php if ($f['review_note'] !== ''): ?><div>
                    <dt>Review note</dt>
                    <dd><?= esc($f['review_note']) ?></dd>
                </div><?php endif; ?>
        <?php endif; ?>
        <div>
            <dt>Payment from requester</dt>
            <dd><?= $f['charge_status'] === 'None' ? 'Not requested' : esc($f['charge_status']) ?></dd>
        </div>
        <?php if ($f['charge_amount'] !== null): ?>
            <div>
                <dt>Admin’s requested amount</dt>
                <dd><?= fundsMoney($f['charge_amount']) ?></dd>
            </div>
            <?php if ($f['charge_note'] !== ''): ?><div>
                    <dt>Payment reason</dt>
                    <dd><?= esc($f['charge_note']) ?></dd>
                </div><?php endif; ?>
        <?php endif; ?>
    </dl>
<?php
}
function fundsAdmin($db, $id, $eventStatus)
{
    $f = fundsRead($db, $id);
?>
    <section class="decision" id="payments">
        <small>PAYMENT REQUESTS</small>
        <?php if (isset($_SESSION['request_result'][$id])):
            [$role, $message] = $_SESSION['request_result'][$id];
            unset($_SESSION['request_result'][$id]); ?>
            <p role="<?= $role ?>"><?= esc($message) ?></p>
        <?php endif; ?>
        <p>Optional and separate from event approval and ticket sales. No money is transferred.</p>
        <?php if (isset($_SESSION['funds_code'][$id])): ?>
            <p role="status">Share this private tracking code directly with the verified requester. It is shown once.</p>
            <code><?= esc($_SESSION['funds_code'][$id]) ?></code>
        <?php unset($_SESSION['funds_code'][$id]);
        endif; ?>
        <?php if ($f) fundsSummary($f); ?>
        <?php if ($eventStatus === 'Rejected'): ?>
            <p>This event was rejected. Any payment proposals are closed.</p>
        <?php else: ?>
            <?php if ($f && $f['support_status'] !== 'None'): ?>
                <form method="post">
                    <?php fundsVersion($f); ?>
                    <h3>Review financial support</h3>
                    <label>Support amount (₹)<input name="support_amount" type="number" min="0.01" max="9999999999.99" step="0.01" value="<?= esc($f['support_amount'] ?? '') ?>"></label>
                    <label>Note to requester (optional)<textarea name="review_note" maxlength="500" rows="2"><?= esc($f['review_note']) ?></textarea></label>
                    <div class="actions">
                        <button name="funds" value="accept">Accept amount</button>
                        <button class="dark" name="funds" value="revise">Save as pending</button>
                        <button class="reject" formnovalidate name="funds" value="deny">Reject support</button>
                    </div>
                </form>
            <?php endif; ?>
            <form method="post" class="decision">
                <?php fundsVersion($f); ?>
                <h3>Request payment from organizer</h3>
                <p>The requester can agree or decline on their private status page. A revised request needs a new response.</p>
                <label>Amount (₹)<input name="charge_amount" type="number" min="0.01" max="9999999999.99" step="0.01" required value="<?= esc($f['charge_amount'] ?? '') ?>"></label>
                <label>Reason (optional)<textarea name="charge_note" maxlength="500" rows="2"><?= esc($f['charge_note'] ?? '') ?></textarea></label>
                <div class="actions"><button name="funds" value="send"><?= isset($f['charge_amount']) ? 'Update payment request' : 'Request payment' ?></button>
                    <?php if (in_array($f['charge_status'] ?? '', ['Requested', 'Agreed'], true)): ?>
                        <button formnovalidate name="funds" class="reject" value="withdraw">Withdraw request</button>
                    <?php endif; ?>
                </div>
            </form>
            <?php if ($f): ?>
                <details class="decision">
                    <summary>Replace lost tracking code</summary>
                    <p>Verify the requester first. This invalidates the old code immediately.</p>
                    <form class="actions" method="post"><?php fundsVersion($f); ?><button name="funds" class="dark" value="replace_code">Generate replacement code</button></form>
                </details>
            <?php endif; ?>
        <?php endif; ?>
    </section>
<?php
}
function fundsTracker(PDO $db)
{
    global $post;
    if ($post) {
        try {
            if (field('track') === 'lookup') {
                unset($_SESSION['track_funds']);
                $code = strtolower(trim(field('access_code')));
                if (!preg_match('/^[0-9a-f]{32}$/D', $code)) throw new DomainException('Invalid private code.');
                $_SESSION['track_funds'] = hash('sha256', $code);
            } elseif (field('track') === 'close') {
                unset($_SESSION['track_funds']);
            } elseif (isset($_SESSION['track_funds']) && in_array(field('track'), ['agree', 'decline'], true)) {
                $msg = fundsUpdate($db, (int)field('request_id'), field('track'), $_SESSION['track_funds']);
                $_SESSION['track_result'] = ['status', $msg];
            } else throw new DomainException('Enter your tracking code again.');
        } catch (Throwable $e) {
            $_SESSION['track_result'] = ['alert', $e instanceof DomainException ? $e->getMessage() : 'Unable to save. Please try again.'];
        }
        go('request-event.php?track=1');
    }
    $f = null;
    if (isset($_SESSION['track_funds'])) {
        $q = $db->prepare('SELECT f.*, r.title,r.status FROM gather_request_funds f JOIN event_requests r ON r.id=f.request_id WHERE access_hash=?');
        $q->execute([$_SESSION['track_funds']]);
        $f = $q->fetch(PDO::FETCH_ASSOC);
        if (!$f) {
            unset($_SESSION['track_funds']);
            $_SESSION['track_result'] = ['alert', 'Invalid private code.'];
        }
    }
    page('Track event request');
?>
    <div class="requests">
        <div class="row"><a href="request-event.php">← Request an event</a></div>
        <article class="review">
            <small>PRIVATE REQUEST STATUS</small>
            <?php if (isset($_SESSION['track_result'])):
                [$role, $msg] = $_SESSION['track_result'];
                unset($_SESSION['track_result']); ?>
                <p role="<?= $role ?>"><?= esc($msg) ?></p>
            <?php endif; ?>
            <?php if (!$f): ?>
                <h1>Track your request</h1>
                <form method="post"><?php token(); ?>
                    <label>Private tracking code<input name="access_code" type="password" autocomplete="off" required maxlength="64"></label>
                    <div class="actions"><button name="track" value="lookup">Check status</button></div>
                </form>
            <?php else: ?>
                <h1><?= esc($f['title']) ?></h1>
                <p>Request #<?= $f['request_id'] ?> · Event status <b><?= $f['status'] ?></b></p>
                <?php fundsSummary($f); ?>
                <?php if ($f['status'] === 'Rejected'): ?>
                    <p>The event was rejected. Payment proposals are closed.</p>
                <?php else: ?>
                    <p>This page records requests and decisions only. No money is collected or sent.</p>
                    <?php if ($f['charge_status'] === 'Requested'): ?>
                        <h3>Admin requests <?= fundsMoney($f['charge_amount']) ?> from you</h3>
                        <form class="actions" method="post"><?php fundsVersion($f); ?>
                            <input type="hidden" name="request_id" value="<?= $f['request_id'] ?>">
                            <button name="track" value="agree">Agree to amount</button>
                            <button class="reject" name="track" value="decline">Decline</button>
                        </form>
                    <?php endif; ?>
                <?php endif; ?>
                <form class="actions" method="post"><?php token(); ?><button class="dark" name="track" value="close">Close private view</button></form>
            <?php endif; ?>
        </article>
    </div>
<?php finish();
}
