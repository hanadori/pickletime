<?php


require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/database.php';


function sanitize_input($data) {
    $data = trim((string) $data);
    return preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F]/', '', $data);
}


function validate_email($email) {
    return filter_var($email, FILTER_VALIDATE_EMAIL) !== false;
}


function log_error($message) {
    $logFile = __DIR__ . '/../logs/error.log';
    $timestamp = date('Y-m-d H:i:s');
    error_log("[$timestamp] $message\n", 3, $logFile);
}


function log_activity($message, $who = null) {
    $who = $who ?? ($_SESSION['username'] ?? 'system');
    $line = '[' . date('Y-m-d H:i:s') . "] $who: $message\n";
    file_put_contents(__DIR__ . '/../logs/activity.log', $line, FILE_APPEND | LOCK_EX);
}


function is_logged_in() {
    return isset($_SESSION['user_id']);
}


function has_role($role) {
    return isset($_SESSION['role']) && $_SESSION['role'] === $role;
}


function get_user_by_id($pdo, $id) {
    try {
        $stmt = $pdo->prepare("SELECT id, username, email, role FROM users WHERE id = ?");
        $stmt->execute([$id]);
        return $stmt->fetch();
    } catch (PDOException $e) {
        log_error("get_user_by_id error: " . $e->getMessage());
        return false;
    }
}


function redirect($url, $message = '', $type = 'success') {
    if ($message) {
        $_SESSION['message'] = $message;
        $_SESSION['message_type'] = $type;
    }
    
    if (strpos($url, '/') === 0) {
        $url = BASE_URL . $url;
    }
    header("Location: $url");
    exit;
}


function display_message() {
    if (isset($_SESSION['message'])) {
        $class = (($_SESSION['message_type'] ?? 'success') === 'error') ? 'alert error' : 'alert';
        echo '<div class="' . $class . '">' . htmlspecialchars($_SESSION['message']) . '</div>';
        unset($_SESSION['message'], $_SESSION['message_type']);
    }
}


function format_money($amount) {
    return '₱' . number_format((float) $amount, 2);
}


function format_date($date) {
    return date('D, d M Y', strtotime($date));
}


function reservation_code($id) {
    return 'PT-' . str_pad((string) $id, 6, '0', STR_PAD_LEFT);
}


function status_badge($status) {
    $labels = [
        'pending' => 'Pending payment', 'confirmed' => 'Confirmed', 'completed' => 'Completed',
        'cancelled' => 'Cancelled', 'no_show' => 'No-show',
        'unpaid' => 'Unpaid', 'paid' => 'Paid', 'refund_pending' => 'Refund pending',
        'refunded' => 'Refunded', 'no_refund' => 'No refund',
        'waiting' => 'Waiting', 'assigned' => 'Assigned', 'expired' => 'Expired',
        'available' => 'Available', 'maintenance' => 'Maintenance',
    ];
    $label = $labels[$status] ?? ucfirst($status);
    return '<span class="badge badge-' . htmlspecialchars($status) . '">' . htmlspecialchars($label) . '</span>';
}


function validate_court_input($name, $rate, $status, $description) {
    $errors = [];
    if ($name === '' || strlen($name) < 2 || strlen($name) > 50) {
        $errors['name'] = 'Court name must be 2 to 50 characters.';
    }
    if (!is_numeric($rate) || $rate <= 0 || $rate > 10000) {
        $errors['hourly_rate'] = 'Hourly rate must be a number from 1 to 10000.';
    }
    if (!in_array($status, ['available', 'maintenance'], true)) {
        $errors['status'] = 'Please choose a valid status.';
    }
    if (strlen($description) > 255) {
        $errors['description'] = 'Description can be at most 255 characters.';
    }
    return $errors;
}


require_once __DIR__ . '/booking.php';
?>
