<?php

session_start();
require_once '../includes/auth.php';
require_once '../includes/functions.php';

require_login();

$page_title = 'Dashboard';
include '../includes/header.php';


try {
    $stmt = $pdo->prepare("SELECT r.*, c.name as court_name FROM reservations r JOIN courts c ON r.court_id = c.id WHERE r.user_id = ? ORDER BY r.reservation_date DESC, r.time_slot DESC LIMIT 5");
    $stmt->execute([$_SESSION['user_id']]);
    $my_reservations = $stmt->fetchAll();
} catch (PDOException $e) {
    log_error("Dashboard error: " . $e->getMessage());
    $my_reservations = [];
}
?>

<h2>Dashboard</h2>
<p>Welcome back, <?php echo htmlspecialchars($_SESSION['username']); ?>! Your role: <?php echo htmlspecialchars($_SESSION['role']); ?></p>

<div class="card">
    <h3>Quick Actions</h3>
    <a href="courts.php" class="btn">Browse Courts</a>
    <a href="reserve.php" class="btn">Book a Court</a>
    <a href="my_reservations.php" class="btn">My Reservations</a>
    <?php if (has_role('admin')): ?>
        <a href="admin/courts.php" class="btn">Manage Courts</a>
        <a href="admin/reservations.php" class="btn">All Reservations</a>
        <a href="admin/waiting.php" class="btn">Waiting Lists</a>
    <?php endif; ?>
</div>

<div class="card">
    <h3>My Recent Reservations</h3>
    <?php if (empty($my_reservations)): ?>
        <p>No reservations yet.</p>
    <?php else: ?>
        <table>
            <tr><th>Ref</th><th>Court</th><th>Date</th><th>Time</th><th>Amount</th><th>Status</th></tr>
            <?php foreach ($my_reservations as $res): ?>
                <tr>
                    <td><?php echo reservation_code($res['id']); ?></td>
                    <td><?php echo htmlspecialchars($res['court_name']); ?></td>
                    <td><?php echo htmlspecialchars(format_date($res['reservation_date'])); ?></td>
                    <td><?php echo htmlspecialchars(format_slot($res['time_slot'])); ?></td>
                    <td><?php echo format_money($res['amount']); ?></td>
                    <td><?php echo status_badge($res['status']); ?></td>
                </tr>
            <?php endforeach; ?>
        </table>
    <?php endif; ?>
</div>

<?php include '../includes/footer.php'; ?>
