<?php

define('BLOCKING_STATUSES', "'pending','confirmed','completed','no_show'");


function get_time_slots() {
    $slots = [];
    for ($hour = OPEN_HOUR; $hour < CLOSE_HOUR; $hour++) {
        $slots[] = sprintf('%02d:00-%02d:00', $hour, $hour + 1);
    }
    return $slots;
}


function format_slot($time_slot) {
    $parts = explode('-', $time_slot);
    if (count($parts) !== 2) {
        return $time_slot;
    }
    return date('g:i A', strtotime($parts[0])) . ' - ' . date('g:i A', strtotime($parts[1]));
}


function slot_start_timestamp($date, $time_slot) {
    return strtotime($date . ' ' . substr($time_slot, 0, 5));
}


function is_valid_date($date) {
    $parsed = DateTime::createFromFormat('Y-m-d', $date);
    return $parsed && $parsed->format('Y-m-d') === $date;
}


function validate_schedule($date, $time_slot) {
    $errors = [];

    if (!is_valid_date($date)) {
        $errors['date'] = 'Valid date is required.';
    } elseif ($date < date('Y-m-d')) {
        $errors['date'] = 'Date cannot be in the past.';
    } elseif ($date > date('Y-m-d', strtotime('+' . MAX_ADVANCE_DAYS . ' days'))) {
        $errors['date'] = 'You can only book up to ' . MAX_ADVANCE_DAYS . ' days ahead.';
    }

    if (!in_array($time_slot, get_time_slots(), true)) {
        $errors['time_slot'] = 'Please select a valid time slot.';
    } elseif (!isset($errors['date']) && slot_start_timestamp($date, $time_slot) <= time()) {
        $errors['time_slot'] = 'That time has already started.';
    }

    return $errors;
}


function get_all_courts($pdo) {
    return $pdo->query("SELECT id, name, status, hourly_rate, description FROM courts ORDER BY name")->fetchAll();
}


function is_court_available($pdo, $court_id) {
    $stmt = $pdo->prepare("SELECT id FROM courts WHERE id = ? AND status = 'available'");
    $stmt->execute([$court_id]);
    return (bool) $stmt->fetch();
}


function is_slot_taken($pdo, $court_id, $date, $time_slot) {
    $stmt = $pdo->prepare("SELECT id FROM reservations WHERE court_id = ? AND reservation_date = ? AND time_slot = ? AND status IN (" . BLOCKING_STATUSES . ")");
    $stmt->execute([$court_id, $date, $time_slot]);
    return (bool) $stmt->fetch();
}


function user_has_slot($pdo, $user_id, $date, $time_slot) {
    $stmt = $pdo->prepare("SELECT id FROM reservations WHERE user_id = ? AND reservation_date = ? AND time_slot = ? AND status IN (" . BLOCKING_STATUSES . ")");
    $stmt->execute([$user_id, $date, $time_slot]);
    return (bool) $stmt->fetch();
}


function count_user_hours($pdo, $user_id, $date) {
    $stmt = $pdo->prepare("SELECT COUNT(*) FROM reservations WHERE user_id = ? AND reservation_date = ? AND status IN (" . BLOCKING_STATUSES . ")");
    $stmt->execute([$user_id, $date]);
    return (int) $stmt->fetchColumn();
}


function get_slot_map($pdo, $date) {
    $stmt = $pdo->prepare("SELECT r.id, r.court_id, r.time_slot, r.user_id, r.status, u.username
                           FROM reservations r
                           JOIN users u ON r.user_id = u.id
                           WHERE r.reservation_date = ? AND r.status IN (" . BLOCKING_STATUSES . ")");
    $stmt->execute([$date]);
    $map = [];
    foreach ($stmt->fetchAll() as $row) {
        $map[$row['court_id']][$row['time_slot']] = $row;
    }
    return $map;
}


function get_free_courts($pdo, $date, $time_slot) {
    $stmt = $pdo->prepare("SELECT c.id, c.name FROM courts c
                           WHERE c.status = 'available'
                           AND NOT EXISTS (
                               SELECT 1 FROM reservations r
                               WHERE r.court_id = c.id AND r.reservation_date = ? AND r.time_slot = ?
                               AND r.status IN (" . BLOCKING_STATUSES . ")
                           )
                           ORDER BY c.name");
    $stmt->execute([$date, $time_slot]);
    return $stmt->fetchAll();
}


function create_reservation($pdo, $user_id, $court_id, $date, $time_slot, $check_limit = true) {
    try {
        $pdo->beginTransaction();

        
        $stmt = $pdo->prepare("SELECT hourly_rate, status FROM courts WHERE id = ? FOR UPDATE");
        $stmt->execute([$court_id]);
        $court = $stmt->fetch();

        $error = '';
        if (!$court || $court['status'] !== 'available') {
            $error = 'That court is not available.';
        } elseif (is_slot_taken($pdo, $court_id, $date, $time_slot)) {
            $error = 'That hour is already booked.';
        } elseif (user_has_slot($pdo, $user_id, $date, $time_slot)) {
            $error = 'You already have a booking at that hour.';
        } elseif ($check_limit && count_user_hours($pdo, $user_id, $date) >= MAX_HOURS_PER_DAY) {
            $error = 'You can book at most ' . MAX_HOURS_PER_DAY . ' hours per day.';
        }

        if ($error !== '') {
            $pdo->rollBack();
            return ['ok' => false, 'message' => $error];
        }

        $stmt = $pdo->prepare("INSERT INTO reservations (user_id, court_id, reservation_date, time_slot, status, amount, payment_status)
                               VALUES (?, ?, ?, ?, 'pending', ?, 'unpaid')");
        $stmt->execute([$user_id, $court_id, $date, $time_slot, $court['hourly_rate']]);
        $id = (int) $pdo->lastInsertId();
        $pdo->commit();

        log_activity("created booking " . reservation_code($id) . " (court $court_id, $date $time_slot)");
        return ['ok' => true, 'message' => 'Reservation created.', 'id' => $id];
    } catch (PDOException $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        log_error("create_reservation error: " . $e->getMessage());
        return ['ok' => false, 'message' => 'An error occurred. Please try again.'];
    }
}


function get_payment_methods($is_admin = false) {
    $methods = ['GCash', 'Maya', 'Card'];
    if ($is_admin) {
        $methods[] = 'Cash';
    }
    return $methods;
}


function mark_paid($pdo, $reservation_id, $method, $reference, $is_admin = false, $user_id = null) {
    if (!in_array($method, get_payment_methods($is_admin), true)) {
        return ['ok' => false, 'message' => 'Please choose a valid payment method.'];
    }
    if ($method !== 'Cash' && !preg_match('/^[A-Za-z0-9\-]{6,30}$/', $reference)) {
        return ['ok' => false, 'message' => 'Enter the payment reference number (6 to 30 letters or numbers).'];
    }
    if ($method === 'Cash') {
        $reference = null;
    }

    try {
        $sql = "SELECT id, reservation_date, time_slot FROM reservations WHERE id = ? AND status = 'pending' AND payment_status = 'unpaid'";
        $params = [$reservation_id];
        if (!$is_admin) {
            $sql .= " AND user_id = ?"; // customers can only pay their own bookings
            $params[] = $user_id;
        }
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        $res = $stmt->fetch();

        if (!$res) {
            return ['ok' => false, 'message' => 'This booking is no longer waiting for payment (it may have expired).'];
        }
        if (slot_start_timestamp($res['reservation_date'], $res['time_slot']) <= time()) {
            return ['ok' => false, 'message' => 'This hour has already started, so it can no longer be paid.'];
        }

        $stmt = $pdo->prepare("UPDATE reservations SET status = 'confirmed', payment_status = 'paid', payment_method = ?, payment_ref = ?, paid_at = NOW()
                               WHERE id = ? AND status = 'pending' AND payment_status = 'unpaid'");
        $stmt->execute([$method, $reference, $reservation_id]);
        if ($stmt->rowCount() === 0) {
            return ['ok' => false, 'message' => 'This booking is no longer waiting for payment.'];
        }

        log_activity("payment received for " . reservation_code($reservation_id) . " via $method");
        return ['ok' => true, 'message' => 'Payment received. Your booking ' . reservation_code($reservation_id) . ' is confirmed.'];
    } catch (PDOException $e) {
        log_error("mark_paid error: " . $e->getMessage());
        return ['ok' => false, 'message' => 'An error occurred. Please try again.'];
    }
}


function calculate_refund($amount, $date, $time_slot) {
    $hours_left = (slot_start_timestamp($date, $time_slot) - time()) / 3600;

    if ($hours_left >= REFUND_FULL_HOURS) {
        $percent = 100;
    } elseif ($hours_left >= REFUND_PARTIAL_HOURS) {
        $percent = REFUND_PARTIAL_PERCENT;
    } else {
        $percent = 0;
    }
    return [round($amount * $percent / 100, 2), $percent];
}


function cancel_reservation($pdo, $reservation_id, $reason, $by = 'customer', $user_id = null) {
    try {
        $sql = "SELECT * FROM reservations WHERE id = ? AND status IN ('pending', 'confirmed')";
        $params = [$reservation_id];
        if ($by === 'customer') {
            $sql .= " AND user_id = ?"; // customers can only cancel their own bookings
            $params[] = $user_id;
        }
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        $res = $stmt->fetch();

        if (!$res) {
            return ['ok' => false, 'message' => 'This reservation can no longer be cancelled.'];
        }
        if ($by === 'customer' && slot_start_timestamp($res['reservation_date'], $res['time_slot']) <= time()) {
            return ['ok' => false, 'message' => 'This hour has already started, so it can no longer be cancelled.'];
        }

        
        $refund = 0.00;
        $percent = 0;
        $payment_status = $res['payment_status'];
        if ($res['payment_status'] === 'paid') {
            if ($by === 'customer') {
                list($refund, $percent) = calculate_refund($res['amount'], $res['reservation_date'], $res['time_slot']);
            } else {
                $refund = (float) $res['amount'];
                $percent = 100;
            }
            $payment_status = ($refund > 0) ? 'refund_pending' : 'no_refund';
        }

        $stmt = $pdo->prepare("UPDATE reservations SET status = 'cancelled', payment_status = ?, refund_amount = ?, cancel_reason = ?, cancelled_at = NOW()
                               WHERE id = ? AND status IN ('pending', 'confirmed')");
        $stmt->execute([$payment_status, $refund, $reason, $reservation_id]);
        if ($stmt->rowCount() === 0) {
            return ['ok' => false, 'message' => 'This reservation can no longer be cancelled.'];
        }

        log_activity("cancelled " . reservation_code($reservation_id) . " ($reason), refund " . number_format($refund, 2), $by === 'system' ? 'system' : null);

        
        $promoted = promote_waiting_list($pdo, $res['court_id'], $res['reservation_date'], $res['time_slot']);

        $message = 'Reservation ' . reservation_code($reservation_id) . ' cancelled.';
        if ($res['payment_status'] === 'paid') {
            if ($refund > 0) {
                $message .= ' A refund of ' . format_money($refund) . " ($percent%) is being processed.";
            } else {
                $message .= ' No refund applies because it is less than ' . REFUND_PARTIAL_HOURS . ' hours before the start time.';
            }
        }
        return ['ok' => true, 'message' => $message, 'refund' => $refund, 'promoted' => $promoted];
    } catch (PDOException $e) {
        log_error("cancel_reservation error: " . $e->getMessage());
        return ['ok' => false, 'message' => 'An error occurred. Please try again.'];
    }
}


function mark_refunded($pdo, $reservation_id) {
    try {
        $stmt = $pdo->prepare("UPDATE reservations SET payment_status = 'refunded' WHERE id = ? AND payment_status = 'refund_pending'");
        $stmt->execute([$reservation_id]);
        if ($stmt->rowCount() === 0) {
            return ['ok' => false, 'message' => 'There is no pending refund for this booking.'];
        }
        log_activity("refund sent for " . reservation_code($reservation_id));
        return ['ok' => true, 'message' => 'Refund marked as sent for ' . reservation_code($reservation_id) . '.'];
    } catch (PDOException $e) {
        log_error("mark_refunded error: " . $e->getMessage());
        return ['ok' => false, 'message' => 'An error occurred. Please try again.'];
    }
}


function set_outcome($pdo, $reservation_id, $outcome) {
    if (!in_array($outcome, ['completed', 'no_show'], true)) {
        return ['ok' => false, 'message' => 'Invalid action.'];
    }
    try {
        $stmt = $pdo->prepare("SELECT reservation_date, time_slot FROM reservations WHERE id = ? AND status = 'confirmed'");
        $stmt->execute([$reservation_id]);
        $res = $stmt->fetch();
        if (!$res) {
            return ['ok' => false, 'message' => 'Only confirmed bookings can be closed.'];
        }
        if (slot_start_timestamp($res['reservation_date'], $res['time_slot']) > time()) {
            return ['ok' => false, 'message' => 'This booking has not started yet.'];
        }

        $stmt = $pdo->prepare("UPDATE reservations SET status = ? WHERE id = ? AND status = 'confirmed'");
        $stmt->execute([$outcome, $reservation_id]);
        log_activity("marked " . reservation_code($reservation_id) . " as $outcome");
        return ['ok' => true, 'message' => reservation_code($reservation_id) . ' marked as ' . str_replace('_', '-', $outcome) . '.'];
    } catch (PDOException $e) {
        log_error("set_outcome error: " . $e->getMessage());
        return ['ok' => false, 'message' => 'An error occurred. Please try again.'];
    }
}


function delete_reservation($pdo, $reservation_id) {
    try {
        $stmt = $pdo->prepare("DELETE FROM reservations WHERE id = ? AND status = 'cancelled' AND payment_status IN ('unpaid', 'refunded', 'no_refund')");
        $stmt->execute([$reservation_id]);
        if ($stmt->rowCount() === 0) {
            return ['ok' => false, 'message' => 'Only cancelled bookings with no money owed can be deleted.'];
        }
        log_activity("deleted record " . reservation_code($reservation_id));
        return ['ok' => true, 'message' => 'Record ' . reservation_code($reservation_id) . ' deleted.'];
    } catch (PDOException $e) {
        log_error("delete_reservation error: " . $e->getMessage());
        return ['ok' => false, 'message' => 'An error occurred. Please try again.'];
    }
}


function join_waiting_list($pdo, $user_id, $court_id, $date, $time_slot) {
    $errors = validate_schedule($date, $time_slot);
    if (!empty($errors)) {
        return ['ok' => false, 'message' => reset($errors)];
    }

    try {
        $open_courts = $pdo->query("SELECT id FROM courts WHERE status = 'available'")->fetchAll(PDO::FETCH_COLUMN);
        $open_courts = array_map('intval', $open_courts);

        if ($court_id !== null) {
            if (!in_array((int) $court_id, $open_courts, true)) {
                return ['ok' => false, 'message' => 'That court is not available.'];
            }
            if (!is_slot_taken($pdo, $court_id, $date, $time_slot)) {
                return ['ok' => false, 'message' => 'That court is free at that hour. Please book it directly.'];
            }
        } else {
            if (empty($open_courts)) {
                return ['ok' => false, 'message' => 'No courts are open right now.'];
            }
            foreach ($open_courts as $id) {
                if (!is_slot_taken($pdo, $id, $date, $time_slot)) {
                    return ['ok' => false, 'message' => 'A court is still free at that hour. Please book it directly.'];
                }
            }
        }

        if (user_has_slot($pdo, $user_id, $date, $time_slot)) {
            return ['ok' => false, 'message' => 'You already have a booking at that hour.'];
        }

        $stmt = $pdo->prepare("SELECT id FROM waiting_list WHERE user_id = ? AND preferred_date = ? AND preferred_time = ? AND status = 'waiting'");
        $stmt->execute([$user_id, $date, $time_slot]);
        if ($stmt->fetch()) {
            return ['ok' => false, 'message' => 'You are already on the waiting list for that hour.'];
        }

        $stmt = $pdo->prepare("INSERT INTO waiting_list (user_id, court_id, preferred_date, preferred_time, status) VALUES (?, ?, ?, ?, 'waiting')");
        $stmt->execute([$user_id, $court_id, $date, $time_slot]);

        log_activity("joined waiting list ($date $time_slot)");
        return ['ok' => true, 'message' => 'You are on the waiting list for ' . format_date($date) . ', ' . format_slot($time_slot) . '. If someone cancels, the hour is offered to you.'];
    } catch (PDOException $e) {
        log_error("join_waiting_list error: " . $e->getMessage());
        return ['ok' => false, 'message' => 'An error occurred. Please try again.'];
    }
}


function promote_waiting_list($pdo, $court_id, $date, $time_slot) {
    
    if (slot_start_timestamp($date, $time_slot) <= time()) {
        return null;
    }

    $stmt = $pdo->prepare("SELECT id, user_id FROM waiting_list
                           WHERE status = 'waiting' AND preferred_date = ? AND preferred_time = ?
                           AND (court_id = ? OR court_id IS NULL)
                           ORDER BY created_at, id");
    $stmt->execute([$date, $time_slot, $court_id]);

    foreach ($stmt->fetchAll() as $wait) {
        $result = create_reservation($pdo, $wait['user_id'], $court_id, $date, $time_slot);
        if ($result['ok']) {
            $update = $pdo->prepare("UPDATE waiting_list SET status = 'assigned' WHERE id = ?");
            $update->execute([$wait['id']]);
            log_activity("waiting list entry {$wait['id']} got booking " . reservation_code($result['id']), 'system');
            return ['wait_id' => (int) $wait['id'], 'reservation_id' => $result['id']];
        }
    }
    return null;
}


function run_housekeeping($pdo) {
    try {
        $stmt = $pdo->prepare("SELECT id FROM reservations
                               WHERE status = 'pending' AND payment_status = 'unpaid'
                               AND created_at < DATE_SUB(NOW(), INTERVAL ? MINUTE)");
        $stmt->execute([(int) PAYMENT_HOLD_MINUTES]);
        foreach ($stmt->fetchAll(PDO::FETCH_COLUMN) as $id) {
            cancel_reservation($pdo, $id, 'Payment not received in time', 'system');
        }

        
        $stmt = $pdo->prepare("UPDATE waiting_list SET status = 'expired'
                               WHERE status = 'waiting'
                               AND CONCAT(preferred_date, ' ', LEFT(preferred_time, 5), ':00') <= NOW()");
        $stmt->execute();
    } catch (PDOException $e) {
        log_error("run_housekeeping error: " . $e->getMessage());
    }
}


function read_reservation_filters() {
    $filters = [
        'search'    => mb_substr(sanitize_input($_GET['search'] ?? ''), 0, 50),
        'status'    => sanitize_input($_GET['status'] ?? ''),
        'payment'   => sanitize_input($_GET['payment'] ?? ''),
        'date_from' => sanitize_input($_GET['date_from'] ?? ''),
        'date_to'   => sanitize_input($_GET['date_to'] ?? ''),
    ];

    if (!in_array($filters['status'], ['pending', 'confirmed', 'completed', 'cancelled', 'no_show'], true)) {
        $filters['status'] = '';
    }
    if (!in_array($filters['payment'], ['unpaid', 'paid', 'refund_pending', 'refunded', 'no_refund'], true)) {
        $filters['payment'] = '';
    }
    foreach (['date_from', 'date_to'] as $key) {
        if ($filters[$key] !== '' && !is_valid_date($filters[$key])) {
            $filters[$key] = '';
        }
    }
    return $filters;
}


function get_reservations($pdo, $filters = []) {
    $sql = "SELECT r.*, u.username, c.name AS court_name
            FROM reservations r
            JOIN users u ON r.user_id = u.id
            JOIN courts c ON r.court_id = c.id
            WHERE 1=1";
    $params = [];

    if (!empty($filters['search'])) {
        $sql .= " AND (u.username LIKE ? OR c.name LIKE ?)";
        $params[] = '%' . $filters['search'] . '%';
        $params[] = '%' . $filters['search'] . '%';
    }
    if (!empty($filters['status'])) {
        $sql .= " AND r.status = ?";
        $params[] = $filters['status'];
    }
    if (!empty($filters['payment'])) {
        $sql .= " AND r.payment_status = ?";
        $params[] = $filters['payment'];
    }
    if (!empty($filters['date_from'])) {
        $sql .= " AND r.reservation_date >= ?";
        $params[] = $filters['date_from'];
    }
    if (!empty($filters['date_to'])) {
        $sql .= " AND r.reservation_date <= ?";
        $params[] = $filters['date_to'];
    }

    $sql .= " ORDER BY r.reservation_date DESC, r.time_slot DESC, r.id DESC";
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    return $stmt->fetchAll();
}


function summarize_reservations($rows) {
    $summary = ['count' => count($rows), 'collected' => 0.0, 'refunded' => 0.0, 'refund_pending' => 0.0, 'net' => 0.0];

    foreach ($rows as $row) {
        // Money was received when the booking was paid (or later refunded / refund pending / no refund)
        if (in_array($row['payment_status'], ['paid', 'refund_pending', 'refunded', 'no_refund'], true)) {
            $summary['collected'] += $row['amount'];
        }
        if ($row['payment_status'] === 'refunded') {
            $summary['refunded'] += $row['refund_amount'];
        }
        if ($row['payment_status'] === 'refund_pending') {
            $summary['refund_pending'] += $row['refund_amount'];
        }
    }
    $summary['net'] = $summary['collected'] - $summary['refunded'] - $summary['refund_pending'];
    return $summary;
}
?>
