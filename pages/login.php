<?php

session_start();
require_once '../includes/auth.php';
require_once '../includes/functions.php';

$page_title = 'Login';
$errors = [];
$username = get_remembered_username();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $username = sanitize_input($_POST['username'] ?? '');
    $password = $_POST['password'] ?? '';
    $remember = isset($_POST['remember']);

    if (empty($username) || empty($password)) {
        $errors['general'] = 'Username and password are required.';
    } else {
        try {
            $stmt = $pdo->prepare("SELECT id, username, password, role FROM users WHERE username = ?");
            $stmt->execute([$username]);
            $user = $stmt->fetch();

            if ($user && password_verify($password, $user['password'])) {
                regenerate_session();
                $_SESSION['user_id'] = $user['id'];
                $_SESSION['username'] = $user['username'];
                $_SESSION['role'] = $user['role'];

                if ($remember) {
                    set_remember_cookie($username);
                } else {
                    setcookie('remember_user', '', time() - 3600, "/");
                }

                redirect('/pages/dashboard.php', 'Login successful!');
            } else {
                $errors['general'] = 'Invalid username or password.';
            }
        } catch (PDOException $e) {
            log_error("Login error: " . $e->getMessage());
            $errors['general'] = 'An error occurred. Please try again.';
        }
    }
}

include '../includes/header.php';
?>

<h2>Login</h2>

<?php if (!empty($errors['general'])): ?>
    <div class="alert error"><?php echo htmlspecialchars($errors['general']); ?></div>
<?php endif; ?>

<form method="POST" action="">
    <label for="username">Username</label>
    <input type="text" id="username" name="username" value="<?php echo htmlspecialchars($username); ?>" required>

    <label for="password">Password</label>
    <input type="password" id="password" name="password" required>

    <label class="checkbox-label">
        <input type="checkbox" name="remember" <?php echo $username ? 'checked' : ''; ?>> Remember me
    </label>

    <button type="submit">Login</button>
</form>

<p>Don't have an account? <a href="register.php">Register</a></p>

<?php include '../includes/footer.php'; ?>
