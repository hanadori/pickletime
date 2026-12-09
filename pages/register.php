<?php

session_start();
require_once '../includes/auth.php';
require_once '../includes/functions.php';

$page_title = 'Register';
$errors = [];
$username = $email = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $username = sanitize_input($_POST['username'] ?? '');
    $email = sanitize_input($_POST['email'] ?? '');
    $password = $_POST['password'] ?? '';
    $confirm_password = $_POST['confirm_password'] ?? '';

   
    if (empty($username) || strlen($username) < 3) {
        $errors['username'] = 'Username must be at least 3 characters.';
    }
    if (!validate_email($email)) {
        $errors['email'] = 'Valid email is required.';
    }
    if (strlen($password) < 6) {
        $errors['password'] = 'Password must be at least 6 characters.';
    }
    if ($password !== $confirm_password) {
        $errors['confirm_password'] = 'Passwords do not match.';
    }

    if (empty($errors)) {
        try {
            // Check if username or email exists
            $stmt = $pdo->prepare("SELECT id FROM users WHERE username = ? OR email = ?");
            $stmt->execute([$username, $email]);
            if ($stmt->fetch()) {
                $errors['general'] = 'Username or email already exists.';
            } else {
                $hashed = password_hash($password, PASSWORD_DEFAULT);
                $stmt = $pdo->prepare("INSERT INTO users (username, email, password, role) VALUES (?, ?, ?, 'customer')");
                $stmt->execute([$username, $email, $hashed]);
                redirect('/pages/login.php', 'Registration successful! Please log in.');
            }
        } catch (PDOException $e) {
            log_error("Registration error: " . $e->getMessage());
            $errors['general'] = 'An error occurred. Please try again.';
        }
    }
}

include '../includes/header.php';
?>

<h2>Register</h2>

<?php if (!empty($errors['general'])): ?>
    <div class="alert error"><?php echo htmlspecialchars($errors['general']); ?></div>
<?php endif; ?>

<form method="POST" action="">
    <label for="username">Username</label>
    <input type="text" id="username" name="username" value="<?php echo htmlspecialchars($username); ?>" required>
    <?php if (isset($errors['username'])): ?><span class="error"><?php echo $errors['username']; ?></span><?php endif; ?>

    <label for="email">Email</label>
    <input type="email" id="email" name="email" value="<?php echo htmlspecialchars($email); ?>" required>
    <?php if (isset($errors['email'])): ?><span class="error"><?php echo $errors['email']; ?></span><?php endif; ?>

    <label for="password">Password</label>
    <input type="password" id="password" name="password" required>
    <?php if (isset($errors['password'])): ?><span class="error"><?php echo $errors['password']; ?></span><?php endif; ?>

    <label for="confirm_password">Confirm Password</label>
    <input type="password" id="confirm_password" name="confirm_password" required>
    <?php if (isset($errors['confirm_password'])): ?><span class="error"><?php echo $errors['confirm_password']; ?></span><?php endif; ?>

    <button type="submit">Register</button>
</form>

<p>Already have an account? <a href="login.php">Login</a></p>

<?php include '../includes/footer.php'; ?>
