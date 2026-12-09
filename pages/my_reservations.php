<?php

session_start();
require_once '../includes/auth.php';
require_once '../includes/functions.php';

require_login();
run_housekeeping($pdo);

$page_title = 'My Reservations';
$wide_page = true; // use the wider layout for this table-heavy page
$user_id = $_SESSION['user_id'];


if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (isset($_POST['pay_id'])) {
        $method = sanitize_input($_POST['pay_method'] ?? '');
        $reference = sanitize_input($_POST['pay_ref'] ?? '');
        $result = mark_paid($pdo, (int) $_POST['pay_id'], $method, $reference, false, $user_id);
        redirect('my_reservations.php', $result['message'], $result['ok'] ? 'success' : 'error');
    }

    if (isset($_POST['cancel_id'])) {
        $result = cancel_reservation($pdo, (int) $_POST['cancel_id'], 'Cancelled by customer', 'customer', $user_id);
        redirect('my_reservations.php', $result['message'], $result['ok'] ? 'success' : 'error');
    }

    if (isset($_POST['cancel_wait'])) {
        try {
            $stmt = $pdo->prepare("UPDATE waiting_list SET status = 'cancelled' WHERE id = ? AND user_id = ? AND status = 'waiting'");
            $stmt->execute([(int) $_POST['cancel_wait'], $user_id]);
            if ($stmt->rowCount() > 0) {
                redirect('my_reservations.php', 'You left the waiting list.');
            }
            redirect('my_reservations.php', 'That waiting list entry could not be found.', 'error');
        } catch (PDOException $e) {
            log_error("Leave waiting list error: " . $e->getMessage());
            redirect('my_reservations.php', 'An error occurred.', 'error');
        }
    }
}


$reservations = [];
$waiting = [];
try {
    $stmt = $pdo->prepare("SELECT r.*, c.name AS court_name,
                                  DATE_ADD(r.created_at, INTERVAL " . (int) PAYMENT_HOLD_MINUTES . " MINUTE) AS pay_by
                           FROM reservations r
                           JOIN courts c ON r.court_id = c.id
                           WHERE r.user_id = ?
                           ORDER BY r.reservation_date DESC, r.time_slot DESC");
    $stmt->execute([$user_id]);
    $reservations = $stmt->fetchAll();

    $stmt = $pdo->prepare("SELECT w.*, c.name AS court_name
                           FROM waiting_list w
                           LEFT JOIN courts c ON w.court_id = c.id
                           WHERE w.user_id = ?
                           ORDER BY w.preferred_date DESC, w.preferred_time DESC");
    $stmt->execute([$user_id]);
    $waiting = $stmt->fetchAll();
} catch (PDOException $e) {
    log_error("My reservations error: " . $e->getMessage());
    $_SESSION['message'] = 'Unable to load your reservations. Please try again.';
    $_SESSION['message_type'] = 'error';
}

include '../includes/header.php';
?>

<h2>My Reservations</h2>

<div class="card policy">
    <h3>Payment and cancellation policy</h3>
    <ul>
        <li>A new booking is held for <strong><?php echo PAYMENT_HOLD_MINUTES; ?> minutes</strong>. Pay in that time to confirm it, or the hour is released.</li>
        <li>Cancel <strong><?php echo REFUND_FULL_HOURS; ?> hours or more</strong> before the start: <strong>100% refund</strong>.</li>
        <li>Cancel <strong><?php echo REFUND_PARTIAL_HOURS; ?> to <?php echo REFUND_FULL_HOURS; ?> hours</strong> before the start: <strong><?php echo REFUND_PARTIAL_PERCENT; ?>% refund</strong>.</li>
        <li>Cancel less than <?php echo REFUND_PARTIAL_HOURS; ?> hours before the start, or not showing up: <strong>no refund</strong>.</li>
        <li>If the court is closed by the admin, you get a full refund.</li>
    </ul>
</div>

<?php if (empty($reservations)): ?>
    <p>You have no reservations yet.</p>
<?php else: ?>
    <div class="table-scroll">
    <table>
        <tr><th>Ref</th><th>Court</th><th>Date</th><th>Time</th><th>Amount</th><th>Status</th><th>Payment</th><th>Action</th></tr>
        <?php foreach ($reservations as $res): ?>
            <?php $started = slot_start_timestamp($res['reservation_date'], $res['time_slot']) <= time(); ?>
            <tr>
                <td><?php echo reservation_code($res['id']); ?></td>
                <td><?php echo htmlspecialchars($res['court_name']); ?></td>
                <td><?php echo htmlspecialchars(format_date($res['reservation_date'])); ?></td>
                <td><?php echo htmlspecialchars(format_slot($res['time_slot'])); ?></td>
                <td><?php echo format_money($res['amount']); ?></td>
                <td><?php echo status_badge($res['status']); ?></td>
                <td>
                    <?php echo status_badge($res['payment_status']); ?>
                    <?php if ($res['payment_method']): ?>
                        <br><small>via <?php echo htmlspecialchars($res['payment_method']); ?><?php echo $res['payment_ref'] ? ' (' . htmlspecialchars($res['payment_ref']) . ')' : ''; ?></small>
                    <?php endif; ?>
                    <?php if ($res['refund_amount'] > 0): ?>
                        <br><small>Refund: <?php echo format_money($res['refund_amount']); ?></small>
                    <?php endif; ?>
                </td>
                <td>
                    <?php if ($res['status'] === 'pending' && !$started): ?>
                        <small>Pay by <strong><?php echo date('g:i A', strtotime($res['pay_by'])); ?></strong> or the hour is released.</small>
                        <form method="POST">
                            <input type="hidden" name="pay_id" value="<?php echo $res['id']; ?>">
                            <select name="pay_method" required>
                                <?php foreach (get_payment_methods(false) as $method): ?>
                                    <option value="<?php echo $method; ?>"><?php echo $method; ?></option>
                                <?php endforeach; ?>
                            </select>
                            <input type="text" name="pay_ref" placeholder="Reference no." maxlength="30" required>
                            <button type="submit">Pay <?php echo format_money($res['amount']); ?></button>
                        </form>
                    <?php endif; ?>

                    <?php if (in_array($res['status'], ['pending', 'confirmed'], true) && !$started): ?>
                        <?php
                        // Tell the customer what the refund will be before they confirm
                        if ($res['payment_status'] === 'paid') {
                            list($refund_now, $percent_now) = calculate_refund($res['amount'], $res['reservation_date'], $res['time_slot']);
                            $confirm_text = $refund_now > 0
                                ? 'Cancel this booking? You will get a refund of ' . format_money($refund_now) . " ($percent_now%)."
                                : 'Cancel this booking? It is too close to the start time, so there will be NO refund.';
                        } else {
                            $confirm_text = 'Cancel this booking?';
                        }
                        ?>
                        <form method="POST" onsubmit="return confirm(<?php echo htmlspecialchars(json_encode($confirm_text), ENT_QUOTES); ?>);">
                            <input type="hidden" name="cancel_id" value="<?php echo $res['id']; ?>">
                            <button type="submit" class="btn-danger">Cancel booking</button>
                        </form>
                    <?php endif; ?>

                    <?php if ($res['status'] === 'cancelled' && $res['cancel_reason']): ?>
                        <small><?php echo htmlspecialchars($res['cancel_reason']); ?></small>
                    <?php endif; ?>
                </td>
            </tr>
        <?php endforeach; ?>
    </table>
    </div>
<?php endif; ?>

<a href="reserve.php" class="btn">Book another hour</a>

<h3 class="section-title">My Waiting List</h3>
<?php if (empty($waiting)): ?>
    <p>You are not on any waiting list. When an hour is fully booked, use <em>Join waiting list</em> on the schedule.</p>
<?php else: ?>
    <div class="table-scroll">
    <table>
        <tr><th>Court</th><th>Date</th><th>Time</th><th>Joined</th><th>Status</th><th>Action</th></tr>
        <?php foreach ($waiting as $w): ?>
            <tr>
                <td><?php echo $w['court_name'] ? htmlspecialchars($w['court_name']) : 'Any court'; ?></td>
                <td><?php echo htmlspecialchars(format_date($w['preferred_date'])); ?></td>
                <td><?php echo htmlspecialchars(format_slot($w['preferred_time'])); ?></td>
                <td><?php echo date('d M Y, g:i A', strtotime($w['created_at'])); ?></td>
                <td>
                    <?php echo status_badge($w['status']); ?>
                    <?php if ($w['status'] === 'assigned'): ?><br><small>A court was offered to you. Pay in My Reservations above.</small><?php endif; ?>
                </td>
                <td>
                    <?php if ($w['status'] === 'waiting'): ?>
                        <form method="POST" onsubmit="return confirm('Leave this waiting list?');">
                            <input type="hidden" name="cancel_wait" value="<?php echo $w['id']; ?>">
                            <button type="submit" class="btn-danger">Leave list</button>
                        </form>
                    <?php endif; ?>
                </td>
            </tr>
        <?php endforeach; ?>
    </table>
    </div>
<?php endif; ?>

<?php include '../includes/footer.php'; ?>
