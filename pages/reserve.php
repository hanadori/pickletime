<?php

session_start();
require_once '../includes/auth.php';
require_once '../includes/functions.php';

require_login();
run_housekeeping($pdo);

$page_title = 'Book a Court';
$wide_page = true; // use the wider layout for this table-heavy page
$today = date('Y-m-d');
$max_date = date('Y-m-d', strtotime('+' . MAX_ADVANCE_DAYS . ' days'));
$slots = get_time_slots();


try {
    $all_courts = get_all_courts($pdo);
} catch (PDOException $e) {
    log_error("Load courts error: " . $e->getMessage());
    $all_courts = [];
}
$court_names = [];
foreach ($all_courts as $c) {
    $court_names[$c['id']] = $c['name'];
}


if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $post_date = sanitize_input($_POST['date'] ?? '');
    $back = '/pages/reserve.php?date=' . urlencode(is_valid_date($post_date) ? $post_date : $today);

    if (isset($_POST['join_wait'])) {
        
        $parts = explode('|', (string) $_POST['join_wait']);
        $court_id = (count($parts) === 2 && (int) $parts[0] > 0) ? (int) $parts[0] : null;
        $slot = $parts[1] ?? '';

        $result = join_waiting_list($pdo, $_SESSION['user_id'], $court_id, $post_date, $slot);
        redirect($back, $result['message'], $result['ok'] ? 'success' : 'error');
    }

    if (isset($_POST['book'])) {
        $picked = $_POST['slots'] ?? [];
        if (!is_array($picked) || empty($picked)) {
            redirect($back, 'Please tick at least one free hour.', 'error');
        }

        $booked = 0;
        $problems = [];
        foreach ($picked as $item) {
            $parts = explode('|', (string) $item);
            if (count($parts) !== 2) {
                continue;
            }
            $court_id = (int) $parts[0];
            $slot = $parts[1];
            $label = ($court_names[$court_id] ?? 'Court') . ' ' . $slot;

            $errors = validate_schedule($post_date, $slot);
            if (!empty($errors)) {
                $problems[] = $label . ': ' . reset($errors);
                continue;
            }
            $result = create_reservation($pdo, $_SESSION['user_id'], $court_id, $post_date, $slot);
            if ($result['ok']) {
                $booked++;
            } else {
                $problems[] = $label . ': ' . $result['message'];
            }
        }

        if ($booked > 0) {
            $message = "$booked hour(s) reserved. Pay within " . PAYMENT_HOLD_MINUTES . " minutes to confirm, or the hours are released.";
            if (!empty($problems)) {
                $message .= ' Not booked: ' . implode(' ', $problems);
            }
            redirect('/pages/my_reservations.php', $message);
        }
        redirect($back, implode(' ', $problems) ?: 'Nothing was booked.', 'error');
    }
}


$date = sanitize_input($_GET['date'] ?? $today);
if (!is_valid_date($date) || $date < $today || $date > $max_date) {
    $date = $today;
}
$only_court = (int) ($_GET['court_id'] ?? 0);
$courts = array_values(array_filter($all_courts, function ($c) use ($only_court) {
    return $only_court === 0 || $c['id'] == $only_court;
}));
if (empty($courts)) {
    $courts = $all_courts;
    $only_court = 0;
}

$slot_map = [];
$my_waiting = [];
try {
    $slot_map = get_slot_map($pdo, $date);

    
    $stmt = $pdo->prepare("SELECT court_id, preferred_time FROM waiting_list WHERE user_id = ? AND preferred_date = ? AND status = 'waiting'");
    $stmt->execute([$_SESSION['user_id'], $date]);
    foreach ($stmt->fetchAll() as $w) {
        $my_waiting[$w['preferred_time']][] = (int) $w['court_id'];
    }
} catch (PDOException $e) {
    log_error("Timeline error: " . $e->getMessage());
    $_SESSION['message'] = 'Unable to load the schedule. Please try again.';
    $_SESSION['message_type'] = 'error';
}

$prev_date = date('Y-m-d', strtotime($date . ' -1 day'));
$next_date = date('Y-m-d', strtotime($date . ' +1 day'));
$court_query = $only_court ? '&court_id=' . $only_court : '';

include '../includes/header.php';
?>

<h2>Book a Court</h2>
<p>Pick any free hour. Each hour of each court is booked separately, so other players can use the same court at other times.</p>

<form method="GET" class="date-form">
    <?php if ($only_court): ?><input type="hidden" name="court_id" value="<?php echo $only_court; ?>"><?php endif; ?>
    <label for="date">Date</label>
    <div class="date-row">
        <?php if ($date > $today): ?>
            <a class="btn btn-secondary" href="?date=<?php echo $prev_date . $court_query; ?>">&larr; Previous day</a>
        <?php endif; ?>
        <input type="date" id="date" name="date" min="<?php echo $today; ?>" max="<?php echo $max_date; ?>" value="<?php echo htmlspecialchars($date); ?>">
        <button type="submit">Show</button>
        <?php if ($date < $max_date): ?>
            <a class="btn btn-secondary" href="?date=<?php echo $next_date . $court_query; ?>">Next day &rarr;</a>
        <?php endif; ?>
    </div>
    <?php if ($only_court): ?>
        <p class="note">Showing one court. <a href="?date=<?php echo htmlspecialchars($date); ?>">Show all courts</a></p>
    <?php endif; ?>
</form>

<h3><?php echo htmlspecialchars(format_date($date)); ?></h3>
<p class="legend">
    <span class="badge badge-available">Free: tick it to book</span>
    <span class="badge badge-confirmed">Yours</span>
    <span class="badge badge-cancelled">Booked by someone else</span>
    <span class="badge badge-maintenance">Closed</span>
</p>

<form method="POST" class="wide-form">
    <input type="hidden" name="date" value="<?php echo htmlspecialchars($date); ?>">

    <div class="table-scroll">
    <table class="timeline">
        <tr>
            <th>Time</th>
            <?php foreach ($courts as $c): ?>
                <th>
                    <?php echo htmlspecialchars($c['name']); ?><br>
                    <small><?php echo format_money($c['hourly_rate']); ?> / hour</small>
                </th>
            <?php endforeach; ?>
            <th>Any court</th>
        </tr>

        <?php foreach ($slots as $slot): ?>
            <?php
            $is_past = slot_start_timestamp($date, $slot) <= time();

            
            $open_total = 0;
            $open_taken = 0;
            foreach ($all_courts as $c) {
                if ($c['status'] === 'available') {
                    $open_total++;
                    if (isset($slot_map[$c['id']][$slot])) {
                        $open_taken++;
                    }
                }
            }
            $hour_full = $open_total > 0 && $open_taken === $open_total;
            ?>
            <tr>
                <td class="slot-time"><strong><?php echo htmlspecialchars(format_slot($slot)); ?></strong></td>

                <?php foreach ($courts as $c): ?>
                    <?php $booking = $slot_map[$c['id']][$slot] ?? null; ?>
                    <?php if ($is_past): ?>
                        <td class="slot slot-past">Passed</td>
                    <?php elseif ($c['status'] !== 'available'): ?>
                        <td class="slot slot-closed">Closed</td>
                    <?php elseif ($booking && $booking['user_id'] == $_SESSION['user_id']): ?>
                        <td class="slot slot-mine">Yours<br><?php echo status_badge($booking['status']); ?></td>
                    <?php elseif ($booking): ?>
                        <td class="slot slot-booked">
                            Booked
                            <?php if (has_role('admin')): ?><br><small><?php echo htmlspecialchars($booking['username']); ?></small><?php endif; ?>
                            <?php if (isset($my_waiting[$slot]) && (in_array($c['id'], $my_waiting[$slot]) || in_array(0, $my_waiting[$slot]))): ?>
                                <br><small>You are waiting</small>
                            <?php else: ?>
                                <br><button type="submit" name="join_wait" value="<?php echo $c['id'] . '|' . $slot; ?>" class="btn-small">Join waiting list</button>
                            <?php endif; ?>
                        </td>
                    <?php else: ?>
                        <td class="slot slot-free">
                            <label class="slot-check">
                                <input type="checkbox" name="slots[]" value="<?php echo $c['id'] . '|' . $slot; ?>" data-price="<?php echo $c['hourly_rate']; ?>">
                                Free
                            </label>
                        </td>
                    <?php endif; ?>
                <?php endforeach; ?>

                <td class="slot">
                    <?php if (!$is_past && $hour_full): ?>
                        <?php if (isset($my_waiting[$slot])): ?>
                            <small>You are waiting</small>
                        <?php else: ?>
                            <button type="submit" name="join_wait" value="0|<?php echo $slot; ?>" class="btn-small">Join waiting list</button>
                        <?php endif; ?>
                    <?php elseif (!$is_past): ?>
                        <small>A court is free</small>
                    <?php endif; ?>
                </td>
            </tr>
        <?php endforeach; ?>
    </table>
    </div>

    <div class="booking-bar">
        <span id="summary">0 hour(s) selected</span>
        <button type="submit" name="book" value="1">Reserve selected hours</button>
    </div>
    <p class="note">
        You can hold up to <?php echo MAX_HOURS_PER_DAY; ?> hours per day. After reserving, pay within
        <?php echo PAYMENT_HOLD_MINUTES; ?> minutes to confirm, or the hours are released to the waiting list.
    </p>
</form>

<script>

var boxes = document.querySelectorAll('input[name="slots[]"]');
function updateSummary() {
    var hours = 0, total = 0;
    boxes.forEach(function (box) {
        if (box.checked) { hours++; total += parseFloat(box.dataset.price); }
    });
    document.getElementById('summary').textContent = hours + ' hour(s) selected - Total: ₱' + total.toFixed(2);
}
boxes.forEach(function (box) { box.addEventListener('change', updateSummary); });
updateSummary();
</script>

<?php include '../includes/footer.php'; ?>
