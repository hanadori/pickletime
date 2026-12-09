<?php

session_start();
require_once '../includes/auth.php';

destroy_session();
redirect('/index.php', 'You have been logged out.');
?>
