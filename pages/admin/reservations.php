<?php

session_start();
require_once '../../includes/auth.php';
require_once '../../includes/functions.php';

require_role('admin');
run_housekeeping($pdo);

$page_title = 'All Reservations';
$wide_page = true; // use the wider layout for this table-heavy page


if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['do'])) {
    $id = (int) ($_POST['id'] ?? 0);
    $action = $_POST['do'];

    if ($action === 'pay') {
        $method = sanitize_input($_POST['pay_method'] ?? '');
        $reference = sanitize_input($_POST['pay_ref'] ?? '');
        $result = mark_paid($pdo, $id, $method, $reference, true);
    } elseif ($action === 'cancel') {
        $reason = mb_substr(sanitize_input($_POST['reason'] ?? ''), 0, 200);
        $reason = $reason !== '' ? 'Cancelled by admin: ' . $reason : 'Cancelled by admin';
        $result = cancel_reservation($pdo, $id, $reason, 'admin');
    } elseif ($action === 'refund') {
        $result = mark_refunded($pdo, $id);
    } elseif ($action === 'completed' || $action === 'no_show') {
        $result = set_outcome($pdo, $id, $action);
    } elseif ($action === 'delete') {
        $result = delete_reservation($pdo, $id);
    } else {
        $result = ['ok' => false, 'message' => 'Unknown action.'];
    }
    redirect('reservations.php', $result['message'], $result['ok'] ? 'success' : 'error');
}


$filters = read_reservation_filters();
$reservations = [];
try {
    $reservations = get_reservations($pdo, $filters);
} catch (PDOException $e) {
    log_error("Admin reservations error: " . $e->getMessage());
    $_SESSION['message'] = 'Unable to load reservations. Please try again.';
    $_SESSION['message_type'] = 'error';
}
$summary = summarize_reservations($reservations);
$export_query = http_build_query(array_filter($filters));

include '../../includes/header.php';
?>

<h2>All Reservations</h2>

<form method="GET" class="filter-form">
    <div>
        <label for="search">Customer or court</label>
        <input type="text" id="search" name="search" value="<?php echo htmlspecialchars($filters['search']); ?>" placeholder="Search">
    </div>
    <div>
        <label for="status">Reservation status</label>
        <select id="status" name="status">
            <option value="">All</option>
            <?php foreach (['pending', 'confirmed', 'completed', 'cancelled', 'no_show'] as $s): ?>
                <option value="<?php echo $s; ?>" <?php echo $filters['status'] === $s ? 'selected' : ''; ?>><?php echo ucfirst(str_replace('_', '-', $s)); ?></option>
            <?php endforeach; ?>
        </select>
    </div>
    <div>
        <label for="payment">Payment</label>
        <select id="payment" name="payment">
            <option value="">All</option>
            <?php foreach (['unpaid', 'paid', 'refund_pending', 'refunded', 'no_refund'] as $p): ?>
                <option value="<?php echo $p; ?>" <?php echo $filters['payment'] === $p ? 'selected' : ''; ?>><?php echo ucfirst(str_replace('_', ' ', $p)); ?></option>
            <?php endforeach; ?>
        </select>
    </div>
    <div>
        <label for="date_from">From date</label>
        <input type="date" id="date_from" name="date_from" value="<?php echo htmlspecialchars($filters['date_from']); ?>">
    </div>
    <div>
        <label for="date_to">To date</label>
        <input type="date" id="date_to" name="date_to" value="<?php echo htmlspecialchars($filters['date_to']); ?>">
    </div>
    <div>
        <button type="submit">Submit</button>
        <a class="btn btn-secondary" href="reservations.php">Reset</a>
    </div>
</form>

<div class="summary-row">
    <div class="summary-box"><span><?php echo $summary['count']; ?></span>Reservations shown</div>
    <div class="summary-box"><span><?php echo format_money($summary['collected']); ?></span>Money collected</div>
    <div class="summary-box"><span><?php echo format_money($summary['refund_pending']); ?></span>Refunds to send</div>
    <div class="summary-box"><span><?php echo format_money($summary['refunded']); ?></span>Refunds sent</div>
    <div class="summary-box"><span><?php echo format_money($summary['net']); ?></span>Net revenue</div>
</div>

<?php $export_base = $export_query ? htmlspecialchars($export_query) . '&amp;' : ''; ?>
<p><a href="export.php?<?php echo $export_base; ?>format=xlsx" class="btn">Export report to Excel</a>
<a href="export.php?<?php echo $export_base; ?>format=csv" class="btn btn-secondary">Export CSV</a>
<small>The report uses the filters above.</small></p>

<?php if (empty($reservations)): ?>
    <p>No reservations found.</p>
<?php else: ?>
    <div class="table-scroll">
    <table>
        <tr><th>Ref</th><th>Customer</th><th>Court</th><th>Date</th><th>Time</th><th>Amount</th><th>Status</th><th>Payment</th><th>Actions</th></tr>
        <?php foreach ($reservations as $res): ?>
            <?php $started = slot_start_timestamp($res['reservation_date'], $res['time_slot']) <= time(); ?>
            <tr>
                <td><?php echo reservation_code($res['id']); ?></td>
                <td><?php echo htmlspecialchars($res['username']); ?></td>
                <td><?php echo htmlspecialchars($res['court_name']); ?></td>
                <td><?php echo htmlspecialchars(format_date($res['reservation_date'])); ?></td>
                <td><?php echo htmlspecialchars(format_slot($res['time_slot'])); ?></td>
                <td><?php echo format_money($res['amount']); ?></td>
                <td>
                    <?php echo status_badge($res['status']); ?>
                    <?php if ($res['cancel_reason']): ?><br><small><?php echo htmlspecialchars($res['cancel_reason']); ?></small><?php endif; ?>
                </td>
                <td>
                    <?php echo status_badge($res['payment_status']); ?>
                    <?php if ($res['payment_method']): ?>
                        <br><small>via <?php echo htmlspecialchars($res['payment_method']); ?><?php echo $res['payment_ref'] ? ' (' . htmlspecialchars($res['payment_ref']) . ')' : ''; ?></small>
                    <?php endif; ?>
                    <?php if ($res['refund_amount'] > 0): ?><br><small>Refund: <?php echo format_money($res['refund_amount']); ?></small><?php endif; ?>
                </td>
                <td>
                    <form method="POST">
                        <input type="hidden" name="id" value="<?php echo $res['id']; ?>">

                        <?php if ($res['status'] === 'pending' && !$started): ?>
                            <select name="pay_method">
                                <?php foreach (get_payment_methods(true) as $method): ?>
                                    <option value="<?php echo $method; ?>"><?php echo $method; ?></option>
                                <?php endforeach; ?>
                            </select>
                            <input type="text" name="pay_ref" placeholder="Reference (not for cash)" maxlength="30">
                            <button type="submit" name="do" value="pay">Record payment</button>
                        <?php endif; ?>

                        <?php if ($res['status'] === 'confirmed' && $started): ?>
                            <button type="submit" name="do" value="completed">Mark completed</button>
                            <button type="submit" name="do" value="no_show" class="btn-danger" onclick="return confirm('Mark as no-show? The customer gets no refund.');">No-show</button>
                        <?php endif; ?>

                        <?php if (in_array($res['status'], ['pending', 'confirmed'], true) && !$started): ?>
                            <input type="text" name="reason" placeholder="Cancel reason" maxlength="200">
                            <button type="submit" name="do" value="cancel" class="btn-danger" onclick="return confirm('Cancel this booking? A paid booking is refunded in full.');">Cancel booking</button>
                        <?php endif; ?>

                        <?php if ($res['payment_status'] === 'refund_pending'): ?>
                            <button type="submit" name="do" value="refund" onclick="return confirm('Confirm that you have sent <?php echo format_money($res['refund_amount']); ?> back to the customer?');">Mark refund sent</button>
                        <?php endif; ?>

                        <?php if ($res['status'] === 'cancelled' && in_array($res['payment_status'], ['unpaid', 'refunded', 'no_refund'], true)): ?>
                            <button type="submit" name="do" value="delete" class="btn-danger" onclick="return confirm('Delete this record permanently? This cannot be undone.');">Delete record</button>
                        <?php endif; ?>
                    </form>
                </td>
            </tr>
        <?php endforeach; ?>
    </table>
    </div>
<?php endif; ?>

<?php include '../../includes/footer.php'; ?>
