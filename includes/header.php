<?php
// includes/header.php
if (!isset($page_title)) {
    $page_title = 'Pickletime';
}
require_once __DIR__ . '/../config/config.php';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo htmlspecialchars($page_title); ?> - Pickletime</title>
    <link rel="stylesheet" href="<?php echo BASE_URL; ?>/assets/css/style.css?v=<?php echo filemtime(__DIR__ . '/../assets/css/style.css'); ?>">
    <!-- Google Fonts loaded via CSS @import -->
</head>
<body>
    <header>
        <div class="container">
            <h1><a href="<?php echo BASE_URL; ?>/index.php">Pickletime</a></h1>
            <nav>
                <a href="<?php echo BASE_URL; ?>/index.php">Home</a>
                <?php if (is_logged_in()): ?>
                    <a href="<?php echo BASE_URL; ?>/pages/dashboard.php">Dashboard</a>
                    <a href="<?php echo BASE_URL; ?>/pages/courts.php">Courts</a>
                    <a href="<?php echo BASE_URL; ?>/pages/my_reservations.php">My Reservations</a>
                    <?php if (has_role('admin')): ?>
                        <a href="<?php echo BASE_URL; ?>/pages/admin/courts.php">Manage Courts</a>
                        <a href="<?php echo BASE_URL; ?>/pages/admin/reservations.php">All Reservations</a>
                        <a href="<?php echo BASE_URL; ?>/pages/admin/waiting.php">Waiting Lists</a>
                    <?php endif; ?>
                    <a href="<?php echo BASE_URL; ?>/pages/logout.php">Logout (<?php echo htmlspecialchars($_SESSION['username']); ?>)</a>
                <?php else: ?>
                    <a href="<?php echo BASE_URL; ?>/pages/login.php">Login</a>
                    <a href="<?php echo BASE_URL; ?>/pages/register.php" class="btn">Register</a>
                <?php endif; ?>
            </nav>
        </div>
    </header>
    <main class="container<?php echo !empty($wide_page) ? ' container-wide' : ''; ?>">
        <?php display_message(); ?>