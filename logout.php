<?php
require_once 'config.php';

// Clear all session data.
$_SESSION = [];

// Expire the session cookie so the browser forgets it too.
if (ini_get('session.use_cookies')) {
    $params = session_get_cookie_params();
    setcookie(
        session_name(),
        '',
        time() - 42000,
        $params['path'],
        $params['domain'],
        $params['secure'],
        $params['httponly']
    );
}

// Destroy the session entirely.
session_destroy();

// Return the user to the login page.
header('Location: ' . BASE_URL . 'login.php');
exit;
