<?php
// index.php
session_start();
require_once 'includes/auth.php';
require_once 'includes/functions.php';

$page_title = 'Home';
include 'includes/header.php';
?>

<div class="hero">
    <h2>Welcome to Pickletime</h2>
    <p>Book any free hour on any court, pay online, and join the waiting list when an hour is full.</p>
    
    <?php if (is_logged_in()): ?>
        <p>Hello, <?php echo htmlspecialchars($_SESSION['username']); ?>!</p>
        <a href="<?php echo BASE_URL; ?>/pages/dashboard.php" class="btn">Go to Dashboard</a>
    <?php else: ?>
        <a href="<?php echo BASE_URL; ?>/pages/login.php" class="btn">Login</a>
        <a href="<?php echo BASE_URL; ?>/pages/register.php" class="btn" style="background: var(--accent); color: var(--dark);">Register</a>
    <?php endif; ?>
</div>

<div class="card">
    <h3>How it works</h3>
    <ul>
        <li>Register and log in as a customer.</li>
        <li>Open the schedule and tick the free hours you want. Every hour of every court is booked separately.</li>
        <li>Pay to confirm your booking. Cancel later and get a refund based on how early you cancel.</li>
        <li>If an hour is full, join the waiting list. When someone cancels, the hour is offered to you.</li>
        <li>Admins manage courts, payments, refunds, waiting lists and reports.</li>
    </ul>
</div>

<div class="card text-center">
    <h3>Ready to play?</h3>
    <p>Find your perfect court and book your hour today.</p>
    <a href="<?php echo BASE_URL; ?>/pages/courts.php" class="btn">Browse Courts</a>
</div>

<?php include 'includes/footer.php'; ?>