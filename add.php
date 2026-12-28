<?php
require __DIR__ . '/common.php';
if (!$admin) go('login.php');

$errors = [];
$fields = [
    'title' => ['Event name', 120],
    'category' => ['Category', 60],
    'location' => ['Venue', 200],
    'organizer' => ['Organizer', 200],
    'description' => ['Description', 3000]
];
$values = [];
foreach ($fields as $key => [$label, $limit]) {
    $values[$key] = trim(field($key));
    if ($post && !preg_match('/^.{1,' . $limit . '}$/usD', $values[$key])) {
        $errors[] = "Enter a valid $label (up to $limit characters).";
    }
}
if ($post) {
    $day = field('date');
    $start = field('time');
    $end = field('end_time');
    if (
        !preg_match('/^[1-9][0-9]{3}-[0-9]{2}-[0-9]{2}$/D', $day)
        || !checkdate((int)substr($day, 5, 2), (int)substr($day, 8, 2), (int)substr($day, 0, 4))
    ) {
        $errors[] = 'Enter a valid event date.';
    }
    $clock = '/^(?:[01][0-9]|2[0-3]):[0-5][0-9]$/D';
    if (!preg_match($clock, $start) || !preg_match($clock, $end) || $end <= $start) {
        $errors[] = 'End time must be later than start time on the same day.';
    }
    if (!$errors) {
        try {
            // Store additional fields separately so older events and pages still work.
            $db->exec('CREATE TABLE IF NOT EXISTS gather_event_info (
                event_id INT PRIMARY KEY, category VARCHAR(60) NOT NULL,
                organizer VARCHAR(200) NOT NULL, end_time TIME NOT NULL,
                FOREIGN KEY (event_id) REFERENCES events(id) ON DELETE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');
            $db->beginTransaction();
            $db->prepare('INSERT INTO events (title,description,starts,location) VALUES (?,?,?,?)')
                ->execute([$values['title'], $values['description'], $day . ' ' . $start, $values['location']]);
            $id = (int)$db->lastInsertId();
            $db->prepare('INSERT INTO gather_event_info (event_id,category,organizer,end_time) VALUES (?,?,?,?)')
                ->execute([$id, $values['category'], $values['organizer'], $end]);
            $db->commit();
            $_SESSION['published'] = true;
            go('events-listing.php#event-' . $id);
        } catch (PDOException $e) {
            if ($db->inTransaction()) $db->rollBack();
            error_log('Event publish failed: ' . $e->getCode());
            $errors[] = 'Could not publish. Check the MySQL connection and table permissions.';
            http_response_code(500);
        }
    } else {
        http_response_code(400);
    }
}
page('Add event');
?>
<form class="panel" method="post">
    <?php token(); ?>
    <small>ADMIN PANEL</small>
    <h2>Add event</h2>
    <?php foreach ($errors as $message): ?><p role="alert"><?= esc($message) ?></p><?php endforeach; ?>
    <label>Event name<input name="title" maxlength="120" value="<?= esc($values['title']) ?>" placeholder="TechFest 2027" required></label>
    <div class="pair">
        <label>Category<input name="category" list="categories" maxlength="60" placeholder="Technical" value="<?= esc($values['category']) ?>" required></label>
        <datalist id="categories">
            <?php foreach (['Technical', 'Workshop', 'Networking', 'Cultural', 'Sports', 'Seminar', 'Other'] as $choice): ?>
                <option value="<?= $choice ?>"></option>
            <?php endforeach; ?>
        </datalist>
        <label>Date<input type="date" name="date" value="<?= esc(field('date')) ?>" required></label>
    </div>
    <div class="pair">
        <label>Start time<input type="time" name="time" value="<?= esc(field('time')) ?>" required></label>
        <label>End time<input type="time" name="end_time" value="<?= esc(field('end_time')) ?>" required></label>
    </div>
    <label>Venue<input name="location" maxlength="200" placeholder="Main Auditorium" value="<?= esc($values['location']) ?>" required></label>
    <label>Organizer<input name="organizer" maxlength="200" placeholder="Computer Engineering Department" value="<?= esc($values['organizer']) ?>" required></label>
    <label>Description<textarea name="description" rows="4" maxlength="3000" placeholder="Describe the event and its main activities." required><?= esc($values['description']) ?></textarea></label>
    <button>Save &amp; publish &nbsp; →</button>
</form>
<?php finish(); ?>