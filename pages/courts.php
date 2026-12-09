<?php

session_start();
require_once '../includes/auth.php';
require_once '../includes/functions.php';

$page_title = 'Courts';
$search = sanitize_input($_GET['search'] ?? '');
$status_filter = sanitize_input($_GET['status'] ?? '');
if (!in_array($status_filter, ['available', 'maintenance'], true)) {
    $status_filter = '';
}

try {
    $sql = "SELECT * FROM courts WHERE 1=1";
    $params = [];
    if ($search) {
        $sql .= " AND (name LIKE ? OR description LIKE ?)";
        $params[] = "%$search%";
        $params[] = "%$search%";
    }
    if ($status_filter) {
        $sql .= " AND status = ?";
        $params[] = $status_filter;
    }
    $sql .= " ORDER BY name";
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $courts = $stmt->fetchAll();
} catch (PDOException $e) {
    log_error("Courts list error: " . $e->getMessage());
    $courts = [];
    $error = 'Unable to load courts.';
}

include '../includes/header.php';
?>

<h2>Our Courts</h2>
<p>Every court can be booked hour by hour, from <?php echo date('g A', strtotime(OPEN_HOUR . ':00')); ?> to <?php echo date('g A', strtotime(CLOSE_HOUR . ':00')); ?>.</p>

<form method="GET" action="">
    <label for="search">Search</label>
    <input type="text" id="search" name="search" value="<?php echo htmlspecialchars($search); ?>" placeholder="Court name or description">

    <label for="status">Status</label>
    <select id="status" name="status">
        <option value="">All</option>
        <option value="available" <?php echo $status_filter === 'available' ? 'selected' : ''; ?>>Open for booking</option>
        <option value="maintenance" <?php echo $status_filter === 'maintenance' ? 'selected' : ''; ?>>Closed (maintenance)</option>
    </select>

    <button type="submit">Search</button>
</form>

<?php if (isset($error)): ?>
    <div class="alert error"><?php echo htmlspecialchars($error); ?></div>
<?php endif; ?>

<?php if (empty($courts)): ?>
    <p>No courts found.</p>
<?php else: ?>
    <div class="court-grid">
        <?php foreach ($courts as $court): ?>
            <div class="court-card card">
                <h3><?php echo htmlspecialchars($court['name']); ?></h3>
                <p><?php echo status_badge($court['status']); ?> <strong><?php echo format_money($court['hourly_rate']); ?></strong> per hour</p>
                <p><?php echo htmlspecialchars($court['description'] ?? ''); ?></p>
                <?php if (is_logged_in() && $court['status'] === 'available'): ?>
                    <a href="reserve.php?court_id=<?php echo $court['id']; ?>" class="btn">View schedule and book</a>
                <?php endif; ?>
            </div>
        <?php endforeach; ?>
    </div>
<?php endif; ?>

<?php if (is_logged_in()): ?>
    <p><a href="reserve.php" class="btn">See all courts on one schedule</a></p>
<?php else: ?>
    <p><a href="login.php">Log in</a> to book a court.</p>
<?php endif; ?>

<?php include '../includes/footer.php'; ?>
