<?php

session_start();
require_once '../../includes/auth.php';
require_once '../../includes/functions.php';

require_role('admin');
run_housekeeping($pdo);

$page_title = 'Waiting Lists';


if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $wait_id = (int) ($_POST['wait_id'] ?? 0);

    try {
        if (isset($_POST['assign'])) {
            $court_id = (int) ($_POST['court_id'] ?? 0);

            $stmt = $pdo->prepare("SELECT * FROM waiting_list WHERE id = ? AND status = 'waiting'");
            $stmt->execute([$wait_id]);
            $wait = $stmt->fetch();

            if (!$wait) {
                redirect('waiting.php', 'That waiting list entry is no longer waiting.', 'error');
            }
            if (!empty($wait['court_id']) && $wait['court_id'] != $court_id) {
                redirect('waiting.php', 'This customer asked for a different court.', 'error');
            }
            $errors = validate_schedule($wait['preferred_date'], $wait['preferred_time']);
            if (!empty($errors)) {
                redirect('waiting.php', 'Cannot assign: ' . reset($errors), 'error');
            }

           
            $result = create_reservation($pdo, $wait['user_id'], $court_id, $wait['preferred_date'], $wait['preferred_time'], false);
            if (!$result['ok']) {
                redirect('waiting.php', 'Cannot assign: ' . $result['message'], 'error');
            }
            $stmt = $pdo->prepare("UPDATE waiting_list SET status = 'assigned' WHERE id = ?");
            $stmt->execute([$wait_id]);
            redirect('waiting.php', 'Assigned. Booking ' . reservation_code($result['id']) . ' was created and the customer has ' . PAYMENT_HOLD_MINUTES . ' minutes to pay.');
        }

        if (isset($_POST['cancel_wait'])) {
            $stmt = $pdo->prepare("UPDATE waiting_list SET status = 'cancelled' WHERE id = ? AND status = 'waiting'");
            $stmt->execute([$wait_id]);
            redirect('waiting.php', 'Waiting list entry cancelled.');
        }
    } catch (PDOException $e) {
        log_error("Admin waiting list error: " . $e->getMessage());
        redirect('waiting.php', 'An error occurred.', 'error');
    }
}


$waiting = [];
$history = [];
try {
    $stmt = $pdo->query("SELECT w.*, u.username, c.name AS court_name
                         FROM waiting_list w
                         JOIN users u ON w.user_id = u.id
                         LEFT JOIN courts c ON w.court_id = c.id
                         WHERE w.status = 'waiting'
                         ORDER BY w.preferred_date, w.preferred_time, w.created_at");
    $waiting = $stmt->fetchAll();

    
    foreach ($waiting as $i => $w) {
        $free = get_free_courts($pdo, $w['preferred_date'], $w['preferred_time']);
        if (!empty($w['court_id'])) {
            $free = array_values(array_filter($free, function ($c) use ($w) {
                return $c['id'] == $w['court_id'];
            }));
        }
        $waiting[$i]['free_courts'] = $free;
    }

    $stmt = $pdo->query("SELECT w.*, u.username, c.name AS court_name
                         FROM waiting_list w
                         JOIN users u ON w.user_id = u.id
                         LEFT JOIN courts c ON w.court_id = c.id
                         WHERE w.status <> 'waiting'
                         ORDER BY w.created_at DESC, w.id DESC
                         LIMIT 15");
    $history = $stmt->fetchAll();
} catch (PDOException $e) {
    log_error("Waiting list error: " . $e->getMessage());
    $_SESSION['message'] = 'Unable to load the waiting list. Please try again.';
    $_SESSION['message_type'] = 'error';
}

include '../../includes/header.php';
?>

<h2>Waiting Lists</h2>
<p>
    Customers join the waiting list for an hour that is fully booked. When someone cancels, the hour is offered
    automatically to the person who has waited longest. You can also assign a free court by hand.
</p>

<h3 class="section-title">Waiting now</h3>
<?php if (empty($waiting)): ?>
    <p>No one is currently waiting.</p>
<?php else: ?>
    <div class="table-scroll">
    <table>
        <tr><th>Customer</th><th>Wants</th><th>Date</th><th>Time</th><th>Joined</th><th>Actions</th></tr>
        <?php foreach ($waiting as $w): ?>
            <tr>
                <td><?php echo htmlspecialchars($w['username']); ?></td>
                <td><?php echo $w['court_name'] ? htmlspecialchars($w['court_name']) : 'Any court'; ?></td>
                <td><?php echo htmlspecialchars(format_date($w['preferred_date'])); ?></td>
                <td><strong><?php echo htmlspecialchars(format_slot($w['preferred_time'])); ?></strong></td>
                <td><?php echo date('d M Y, g:i A', strtotime($w['created_at'])); ?></td>
                <td>
                    <?php if (!empty($w['free_courts'])): ?>
                        <form method="POST">
                            <input type="hidden" name="wait_id" value="<?php echo $w['id']; ?>">
                            <select name="court_id">
                                <?php foreach ($w['free_courts'] as $c): ?>
                                    <option value="<?php echo $c['id']; ?>"><?php echo htmlspecialchars($c['name']); ?></option>
                                <?php endforeach; ?>
                            </select>
                            <button type="submit" name="assign" value="1">Assign court</button>
                        </form>
                    <?php else: ?>
                        <small>No court is free at this time yet.</small>
                    <?php endif; ?>
                    <form method="POST" onsubmit="return confirm('Remove this customer from the waiting list?');">
                        <input type="hidden" name="wait_id" value="<?php echo $w['id']; ?>">
                        <button type="submit" name="cancel_wait" value="1" class="btn-danger">Remove</button>
                    </form>
                </td>
            </tr>
        <?php endforeach; ?>
    </table>
    </div>
<?php endif; ?>

<h3 class="section-title">Recent history</h3>
<?php if (empty($history)): ?>
    <p>Nothing here yet.</p>
<?php else: ?>
    <div class="table-scroll">
    <table>
        <tr><th>Customer</th><th>Wanted</th><th>Date</th><th>Time</th><th>Joined</th><th>Result</th></tr>
        <?php foreach ($history as $h): ?>
            <tr>
                <td><?php echo htmlspecialchars($h['username']); ?></td>
                <td><?php echo $h['court_name'] ? htmlspecialchars($h['court_name']) : 'Any court'; ?></td>
                <td><?php echo htmlspecialchars(format_date($h['preferred_date'])); ?></td>
                <td><?php echo htmlspecialchars(format_slot($h['preferred_time'])); ?></td>
                <td><?php echo date('d M Y, g:i A', strtotime($h['created_at'])); ?></td>
                <td><?php echo status_badge($h['status']); ?></td>
            </tr>
        <?php endforeach; ?>
    </table>
    </div>
<?php endif; ?>

<?php include '../../includes/footer.php'; ?>
