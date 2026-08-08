<?php
// config.php - database connection + session bootstrap
session_start();

$DB_HOST = '127.0.0.1'; // use 127.0.0.1 (IPv4) so local XAMPP/MariaDB connects reliably
$DB_NAME = 'pr_notes';
$DB_USER = 'root';
$DB_PASS = '';

$conn = new mysqli($DB_HOST, $DB_USER, $DB_PASS, $DB_NAME);

if ($conn->connect_error) {
    die('Database connection failed: ' . $conn->connect_error);
}
$conn->set_charset('utf8mb4');

define('BASE_URL', '/blackproject/'); // app lives in the blackproject subfolder under htdocs
define('UPLOAD_DIR', __DIR__ . '/uploads/');
define('UPLOAD_URL', BASE_URL . 'uploads/');

// Optional one-time "Admin Code" quick login (see admin/login.php).
// Change this before deploying anywhere public.
define('ADMIN_ACCESS_CODE', 'PRNOTES-ADMIN-2026');

function is_logged_in() {
    return isset($_SESSION['user_id']);
}

function is_admin() {
    return is_logged_in() && !empty($_SESSION['is_admin']);
}

function require_login() {
    if (!is_logged_in()) {
        $target = basename($_SERVER['PHP_SELF']);
        if (!empty($_SERVER['QUERY_STRING'])) {
            $target .= '?' . $_SERVER['QUERY_STRING'];
        }
        header('Location: login.php?redirect=' . urlencode($target));
        exit;
    }
}

/**
 * Verify that an email mailbox actually exists by connecting to the
 * domain's mail (MX) server and issuing an SMTP RCPT-TO check.
 *
 * This performs a real "does this mailbox exist?" lookup. It returns:
 *   - true  if the mailbox is accepted by the mail server
 *   - false if the mailbox is rejected (550 / 551 / 553 / user unknown)
 *   - null  if the check is inconclusive (server refused the connection,
 *           timed out, or greylisting responses) — callers may treat
 *           null as "pass" to avoid blocking valid signups.
 *
 * Some providers block these checks, so an inconclusive result does NOT
 * necessarily mean the address is invalid.
 */
function smtp_verify_mailbox($email, $domain) {
    // Resolve the MX records for the domain.
    $mx = @dns_get_record($domain, DNS_MX);
    if (!$mx) {
        $mx = @dns_get_record($domain, DNS_A); // fall back to A record
    }
    if (!$mx) {
        return null; // no mail host found — inconclusive via SMTP
    }

    // Sort by priority (lower = higher priority) and try the first few.
    usort($mx, function ($a, $b) {
        $ap = $a['pri'] ?? 0;
        $bp = $b['pri'] ?? 0;
        return $ap <=> $bp;
    });

    $mxHost = $mx[0]['target'] ?? $mx[0]['ip'] ?? null;
    if (!$mxHost) {
        return null;
    }

    // Don't spend too long trying to talk to a mail server.
    $conn = @stream_socket_client(
        'tcp://' . $mxHost . ':25',
        $errno,
        $errstr,
        6 // 6 second timeout
    );
    if (!$conn) {
        return null; // couldn't connect — inconclusive
    }
    stream_set_timeout($conn, 6);

    $read = function () use ($conn) {
        $resp = @fgets($conn, 512);
        return $resp === false ? '' : trim($resp);
    };

    // Read the server greeting.
    $greeting = $read();
    // Expect "220 ..." — if not, server is not standard SMTP here.
    if (!preg_match('/^220/', $greeting)) {
        fclose($conn);
        return null;
    }

    $session = 'prnotes-' . random_int(100000, 999999);
    $commands = [
        "EHLO $session",
        "MAIL FROM:<verify@" . $domain . ">",
        "RCPT TO:<" . $email . ">",
        "QUIT",
    ];

    $rcptStatus = null;
    foreach ($commands as $cmd) {
        @fwrite($conn, $cmd . "\r\n");
        $resp = $read();
        if ($cmd === 'RCPT TO:<' . $email . '>') {
            // 250 / 251 / 252 = mailbox accepted
            if (preg_match('/^(250|251|252)/', $resp)) {
                $rcptStatus = true;
            }
            // 550 / 551 / 553 / 5xx = mailbox does not exist / rejected
            elseif (preg_match('/^(550|551|553|551|5\d\d)/', $resp)) {
                $rcptStatus = false;
            }
        }
    }

    fclose($conn);

    // If we got a clear answer, use it; otherwise inconclusive.
    return $rcptStatus;
}

/**
 * Validate that an email is (a) properly formatted, (b) points to a
 * real, existing domain (has DNS MX or A records), and (c) the mailbox
 * actually exists on that domain (via SMTP RCPT-TO check).
 *
 * Returns true only if the email is real. If the SMTP check is
 * inconclusive (null) — e.g. the mail server blocks the lookup — the
 * email is still accepted as long as the format and domain are valid,
 * so legitimate signups are not blocked.
 */
function is_real_email($email) {
    $email = strtolower(trim($email));
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        return false;
    }
    $domain = substr($email, strrpos($email, '@') + 1);
    if ($domain === '') {
        return false;
    }
    // Skip DNS check for localhost/dev domains used in local setups.
    if (in_array($domain, ['localhost', 'local', 'test'], true)) {
        return true;
    }

    // 1) Domain must resolve (has MX or A records).
    $hasDns = false;
    if (function_exists('checkdnsrr') || function_exists('dns_get_record')) {
        if (function_exists('dns_get_record')) {
            $mx = @dns_get_record($domain, DNS_MX);
            $a  = @dns_get_record($domain, DNS_A);
            if ($mx || $a) $hasDns = true;
        }
        if (!$hasDns && function_exists('checkdnsrr')) {
            if (@checkdnsrr($domain, 'MX') || @checkdnsrr($domain, 'A')) $hasDns = true;
        }
        if (!$hasDns) {
            return false; // domain doesn't exist → email cannot be real
        }
    }

    // 2) If the domain is real, try to verify the mailbox via SMTP.
    $smtp = smtp_verify_mailbox($email, $domain);
    if ($smtp === false) {
        return false; // mailbox definitively rejected by the mail server
    }

    // Format + domain valid, and SMTP either confirmed or was inconclusive.
    return true;
}

function require_admin() {
    require_login();
    if (!is_admin()) {
        header('Location: ../index.php');
        exit;
    }
}

// ------------------------------------------------------------------
// Admin authentication helpers
// ------------------------------------------------------------------

/**
 * Generate a random N-digit numeric code (default 6 digits).
 */
function generate_numeric_code($length = 6) {
    $min = (int)str_pad('1', $length, '0', STR_PAD_RIGHT);
    $max = (int)str_pad('9', $length, '9', STR_PAD_RIGHT);
    return str_pad((string)random_int($min, $max), $length, '0', STR_PAD_LEFT);
}

/**
 * Generate a random admin login CODE (e.g. "PR-4f7Kp2Q").
 * Letters + numbers, safe to type.
 */
function generate_admin_code($length = 10) {
    $chars = 'ABCDEFGHJKMNPQRSTUVWXYZabcdefghjkmnpqrstuvwxyz23456789';
    $out = 'PR-';
    for ($i = 0; $i < $length; $i++) {
        $out .= $chars[random_int(0, strlen($chars) - 1)];
    }
    return $out;
}

/**
 * Store a verification code (hashed) for a user with an expiry time.
 */
function store_verification_code($userId, $code, $ttlSeconds = 900) {
    global $conn;
    $hash = password_hash($code, PASSWORD_BCRYPT);
    $expiry = date('Y-m-d H:i:s', time() + $ttlSeconds);
    $stmt = $conn->prepare("UPDATE users SET verification_code_hash = ?, verification_expires_at = ? WHERE id = ?");
    $stmt->bind_param('ssi', $hash, $expiry, $userId);
    return $stmt->execute();
}

/**
 * Verify a submitted code against the stored hash and expiry.
 */
function verify_numeric_code($userId, $code) {
    global $conn;
    $stmt = $conn->prepare("SELECT verification_code_hash, verification_expires_at FROM users WHERE id = ?");
    $stmt->bind_param('i', $userId);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    if (!$row || empty($row['verification_code_hash'])) return false;
    if (strtotime($row['verification_expires_at']) < time()) return false;
    return password_verify($code, $row['verification_code_hash']);
}

/**
 * Send a 6-digit email verification code to the admin.
 * Returns the plaintext code for demo/dev display when mail() cannot send.
 */
function send_admin_verification_code($toEmail, $fullName) {
    $code = generate_numeric_code(6);
    $subject = 'P&R Notes Admin — Verify Your Email';
    $message = "Hello " . $fullName . ",\n\n"
             . "Your admin email verification code is:\n\n"
             . "   " . $code . "\n\n"
             . "Enter this code on the admin verification page to activate your account.\n\n"
             . "If you did not request this, please ignore this email.\n\n"
             . "— P&R Notes Admin Team";
    $headers  = "From: P&R Notes Admin <" . MAIL_FROM . ">\r\n";
    $headers .= "Reply-To: " . MAIL_FROM . "\r\n";
    $headers .= "MIME-Version: 1.0\r\n";
    $headers .= "Content-Type: text/plain; charset=UTF-8\r\n";
    @mail($toEmail, $subject, $message, $headers);
    return $code;
}

/**
 * Validate an admin password: must be at least 8 chars and contain
 * at least one uppercase, one lowercase, one number, and one symbol.
 */
function is_valid_admin_password($password) {
    if (strlen($password) < 8) return false;
    if (!preg_match('/[A-Z]/', $password)) return false;    // uppercase
    if (!preg_match('/[a-z]/', $password)) return false;    // lowercase
    if (!preg_match('/[0-9]/', $password)) return false;    // number
    if (!preg_match('/[^A-Za-z0-9]/', $password)) return false; // symbol
    return true;
}

function e($str) {
    return htmlspecialchars($str ?? '', ENT_QUOTES, 'UTF-8');
}

// ------------------------------------------------------------------
// Forgot Password / Email code restore
// ------------------------------------------------------------------
// Sender email address used for password-reset emails.
// For local testing with XAMPP/WAMP, mail() may not deliver; the code
// below also returns the code so the demo can show it on screen.
define('MAIL_FROM', 'noreply@prnotes.com'); // change to your real sender
define('RESET_CODE_TTL', 900);              // 15 minutes in seconds

/**
 * Generate a random numeric reset code (6 digits).
 */
function generate_reset_code() {
    return str_pad((string)random_int(0, 999999), 6, '0', STR_PAD_LEFT);
}

/**
 * Send a 6-digit password reset code to the user's email.
 * Returns the plaintext code so the app can show it in demo/dev mode
 * (mail() may not actually deliver on a local machine).
 */
function send_reset_code($toEmail, $fullName) {
    $code = generate_reset_code();

    $subject = 'P&R Notes — Password Reset Code';
    $message = "Hello " . $fullName . ",\n\n"
             . "You requested a password reset. Use the code below to "
             . "restore your password:\n\n"
             . "   Your reset code: " . $code . "\n\n"
             . "This code expires in 15 minutes.\n\n"
             . "If you did not request this, you can safely ignore this email.\n\n"
             . "— P&R Notes Team";

    $headers  = "From: P&R Notes <" . MAIL_FROM . ">\r\n";
    $headers .= "Reply-To: " . MAIL_FROM . "\r\n";
    $headers .= "MIME-Version: 1.0\r\n";
    $headers .= "Content-Type: text/plain; charset=UTF-8\r\n";

    @mail($toEmail, $subject, $message, $headers);

    return $code; // returned for demo/dev display
}
