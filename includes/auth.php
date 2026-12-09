<?php

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once __DIR__ . '/functions.php';


function require_login() {
    if (!is_logged_in()) {
        redirect('/pages/login.php', 'Please log in to continue.');
    }
}

function require_role($role) {
    require_login();
    if (!has_role($role)) {
        redirect('/pages/dashboard.php', 'Access denied. Insufficient permissions.');
    }
}


function regenerate_session() {
    session_regenerate_id(true);
}


function destroy_session() {
    $_SESSION = [];
    if (ini_get("session.use_cookies")) {
        $params = session_get_cookie_params();
        setcookie(session_name(), '', time() - 42000,
            $params["path"], $params["domain"],
            $params["secure"], $params["httponly"]
        );
    }
    session_destroy();
}


function set_remember_cookie($username) {
    setcookie('remember_user', $username, time() + (86400 * 30), "/"); // 30 days
}


function get_remembered_username() {
    return isset($_COOKIE['remember_user']) ? sanitize_input($_COOKIE['remember_user']) : '';
}
?>
