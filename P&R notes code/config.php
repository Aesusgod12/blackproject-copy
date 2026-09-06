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

// ------------------------------------------------------------------
// Self-healing schema guarantees (idempotent, safe to run every request)
// ------------------------------------------------------------------
// The email-verification flow needs users.is_verified AND an
// email_verifications table. Older databases created from an earlier
// schema lack them, so ensure they exist here instead of requiring the
// user to hunt down migrations. MariaDB's "ADD COLUMN IF NOT EXISTS"
// is supported on XAMPP's bundled version.
$hasVerified = $conn->query("SHOW COLUMNS FROM users LIKE 'is_verified'");
if (!$hasVerified || $hasVerified->num_rows === 0) {
    $conn->query("ALTER TABLE users ADD COLUMN is_verified TINYINT(1) NOT NULL DEFAULT 0 AFTER email");
}
$conn->query("CREATE TABLE IF NOT EXISTS email_verifications (
    id INT AUTO_INCREMENT PRIMARY KEY,
    email VARCHAR(150) NOT NULL,
    token_hash CHAR(64) NOT NULL,
    expires_at DATETIME NOT NULL,
    used TINYINT(1) NOT NULL DEFAULT 0,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_token (token_hash),
    INDEX idx_email (email)
) ENGINE=InnoDB");

// Compatibility for databases created before numeric email codes were added.
foreach ([
    'verification_code_hash' => "ALTER TABLE users ADD COLUMN verification_code_hash VARCHAR(255) NULL",
    'verification_expires_at' => "ALTER TABLE users ADD COLUMN verification_expires_at DATETIME NULL"
] as $column => $alterSql) {
    $hasColumn = $conn->query("SHOW COLUMNS FROM users LIKE '" . $column . "'");
    if (!$hasColumn || $hasColumn->num_rows === 0) {
        $conn->query($alterSql);
    }
}

// Deletion requests table for admin approval workflow
$conn->query("CREATE TABLE IF NOT EXISTS deletion_requests (
    id INT AUTO_INCREMENT PRIMARY KEY,
    note_id INT NOT NULL,
    user_id INT NOT NULL,
    reason VARCHAR(255) NOT NULL,
    status ENUM('pending','approved','rejected') NOT NULL DEFAULT 'pending',
    admin_id INT NULL,
    admin_comment TEXT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY unique_pending_request (note_id, user_id, status),
    FOREIGN KEY (note_id) REFERENCES notes(id) ON DELETE CASCADE,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    FOREIGN KEY (admin_id) REFERENCES users(id) ON DELETE SET NULL,
    INDEX idx_status (status)
) ENGINE=InnoDB");

// Compatibility for existing databases: account blocking and rejection feedback.
$hasBlocked = $conn->query("SHOW COLUMNS FROM users LIKE 'is_blocked'");
if (!$hasBlocked || $hasBlocked->num_rows === 0) {
    $conn->query("ALTER TABLE users ADD COLUMN is_blocked TINYINT(1) NOT NULL DEFAULT 0 AFTER is_admin");
}
$hasFeedback = $conn->query("SHOW COLUMNS FROM notes LIKE 'rejection_feedback'");
if (!$hasFeedback || $hasFeedback->num_rows === 0) {
    $conn->query("ALTER TABLE notes ADD COLUMN rejection_feedback TEXT NULL AFTER status");
}

define('BASE_URL', '/blackproject-copy-main/'); // app lives in the blackproject-copy-main folder under htdocs
define('UPLOAD_DIR', __DIR__ . '/uploads/');
define('UPLOAD_URL', BASE_URL . 'uploads/');

// Optional: set this to your public domain, e.g. https://yourdomain.com/blackproject/
// If left empty, the app auto-detects scheme + host from the current request.
// Used to build absolute links inside emails (verification/reset) so they work
// when clicked from an email client (which has no page origin).
define('APP_URL', '');

/**
 * Return the absolute base URL (scheme + host + path) for building links
 * that must work outside the browser, e.g. inside emails.
 */
function absolute_base_url() {
    if (defined('APP_URL') && APP_URL !== '') {
        return rtrim(APP_URL, '/') . '/';
    }
    $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
    $host   = !empty($_SERVER['HTTP_HOST']) ? $_SERVER['HTTP_HOST'] : 'localhost';
    return $scheme . '://' . $host . BASE_URL;
}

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

    global $conn;
    $stmt = $conn->prepare("SELECT is_blocked FROM users WHERE id = ?");
    $stmt->bind_param('i', $_SESSION['user_id']);
    $stmt->execute();
    $user = $stmt->get_result()->fetch_assoc();
    if (!$user || (int)$user['is_blocked'] === 1) {
        $_SESSION = [];
        session_destroy();
        header('Location: login.php?blocked=1');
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
 * Send an admin email-verification LINK (clickable) to the admin's email.
 * Stores a one-time token in the email_verifications table and emails a link.
 * Returns [bool, string] where string is a user-facing message.
 */
function send_admin_verification_link($email, $fullName) {
    global $conn;

    // Self-healing: ensure the token table exists (idempotent).
    $conn->query("CREATE TABLE IF NOT EXISTS email_verifications (
        id INT AUTO_INCREMENT PRIMARY KEY,
        email VARCHAR(150) NOT NULL,
        token_hash CHAR(64) NOT NULL,
        expires_at DATETIME NOT NULL,
        used TINYINT(1) NOT NULL DEFAULT 0,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        INDEX idx_token (token_hash),
        INDEX idx_email (email)
    ) ENGINE=InnoDB");

    $token     = bin2hex(random_bytes(32));
    $tokenHash = hash('sha256', $token);
    $expiresAt = date('Y-m-d H:i:s', time() + 24 * 3600); // 24 hours

    // Invalidate any older unused tokens for this email so only the newest works.
    $old = $conn->prepare("UPDATE email_verifications SET used = 1 WHERE email = ? AND used = 0");
    $old->bind_param('s', $email);
    $old->execute();
    $old->close();

    $ins = $conn->prepare("INSERT INTO email_verifications (email, token_hash, expires_at) VALUES (?,?,?)");
    $ins->bind_param('sss', $email, $tokenHash, $expiresAt);
    $ins->execute();
    $ins->close();

$link = absolute_base_url() . 'admin/verify_email.php?token=' . $token;
    $subject = 'P&R Notes Admin — Verify Your Email';
    $plain   = "Hello " . $fullName . ",\n\n"
             . "Welcome to the P&R Notes Admin Panel! Please verify your email address "
             . "by clicking the link below:\n\n"
             . "   " . $link . "\n\n"
             . "This link expires in 24 hours.\n\n"
             . "If you did not create this admin account, you can safely ignore this email.\n\n"
             . "— P&R Notes Admin Team";
    $html = "<p>Hello " . htmlspecialchars($fullName, ENT_QUOTES, 'UTF-8') . ",</p>"
          . "<p>Welcome to the P&R Notes Admin Panel! Please verify your email address by clicking the button below:</p>"
          . "<p style='margin:24px 0;'><a href='" . htmlspecialchars($link, ENT_QUOTES, 'UTF-8') . "' "
          . "style='background:#e0332f;color:#fff;padding:12px 22px;border-radius:8px;text-decoration:none;font-weight:bold;'>Verify My Email</a></p>"
          . "<p>Or copy this link into your browser:<br>" . htmlspecialchars($link, ENT_QUOTES, 'UTF-8') . "</p>"
          . "<p>This link expires in 24 hours.</p>"
          . "<p>If you did not create this admin account, you can safely ignore this email.</p>";

    // 1) Real delivery: vendored PHPMailer via SMTP (Gmail etc.).
    if (send_smtp_email($email, $fullName, $subject, $html, $plain)) {
        return [true, 'A verification link has been sent to your email. Please check your inbox (and spam folder).'];
    }

    // 2) Fallback: PHP mail() (works if a real mail server is configured).
    $headers  = "From: P&R Notes Admin <" . MAIL_FROM . ">\r\n";
    $headers .= "Reply-To: " . MAIL_FROM . "\r\n";
    $headers .= "MIME-Version: 1.0\r\n";
    $headers .= "Content-Type: text/plain; charset=UTF-8\r\n";
    if (@mail($email, $subject, $plain, $headers)) {
        return [true, 'A verification link has been sent to your email. Please check your inbox (and spam folder).'];
    }

    // 3) Nothing delivered — surface the plain message (no on-screen code).
    return [false, 'Email delivery is not available on this machine. Please check the SMTP configuration.'];
}

/**
 * Send a 6-digit admin password reset code via SMTP (real delivery).
 * Returns the plaintext code so the caller can store it hashed.
 */
function send_admin_reset_code($email, $fullName) {
    $code = generate_numeric_code(6);

    $subject = 'P&R Notes Admin — Password Reset Code';
    $plain   = "Hello " . $fullName . ",\n\n"
             . "You requested a password reset for your admin account. Use the code below:\n\n"
             . "   Your reset code: " . $code . "\n\n"
             . "This code expires in 1 minute.\n\n"
             . "If you did not request this, you can safely ignore this email.\n\n"
             . "— P&R Notes Admin Team";
    $html = "<p>Hello " . htmlspecialchars($fullName, ENT_QUOTES, 'UTF-8') . ",</p>"
          . "<p>You requested a password reset for your admin account. Use the code below:</p>"
          . "<p style='font-size:28px;font-weight:bold;letter-spacing:4px;'>" . $code . "</p>"
          . "<p>This code expires in 1 minute.</p>"
          . "<p>If you did not request this, you can safely ignore this email.</p>";

    // 1) Real delivery: vendored PHPMailer via SMTP (Gmail etc.).
    if (send_smtp_email($email, $fullName, $subject, $html, $plain)) {
        return $code;
    }

    // 2) Fallback: PHP mail().
    $headers  = "From: P&R Notes Admin <" . MAIL_FROM . ">\r\n";
    $headers .= "Reply-To: " . MAIL_FROM . "\r\n";
    $headers .= "MIME-Version: 1.0\r\n";
    $headers .= "Content-Type: text/plain; charset=UTF-8\r\n";
    @mail($email, $subject, $plain, $headers);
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
define('MAIL_FROM', getenv('PR_NOTES_MAIL_FROM') ?: 'timalsinaprasun2@gmail.com');
define('RESET_CODE_TTL', 60);               // 1 minute in seconds

// ------------------------------------------------------------------
// SMTP email delivery (vendored PHPMailer — no Composer needed)
// ------------------------------------------------------------------
// XAMPP's built-in mail() points at SMTP=localhost:25, where no mail
// server runs, so it silently drops every message. Fill in the SMTP
// credentials below to make verification / password-reset emails reach
// real inboxes. Gmail example: host smtp.gmail.com, port 587, TLS, and
// an App Password (16 chars) generated with 2-Step Verification on.
define('MAIL_SMTP_HOST', getenv('PR_NOTES_SMTP_HOST') ?: 'smtp.gmail.com');
define('MAIL_SMTP_PORT', (int)(getenv('PR_NOTES_SMTP_PORT') ?: 587));
define('MAIL_SMTP_SECURE', getenv('PR_NOTES_SMTP_SECURE') ?: 'tls');
define('MAIL_SMTP_USER', getenv('PR_NOTES_SMTP_USER') ?: 'timalsinaprasun2@gmail.com');
define('MAIL_SMTP_PASS', getenv('PR_NOTES_SMTP_PASS') ?: '');

/**
 * Whether real SMTP credentials have been configured.
 */
function mailer_configured() {
    return MAIL_SMTP_USER !== '' && MAIL_SMTP_PASS !== '';
}

/**
 * Send an email over SMTP using the vendored PHPMailer.
 * Returns true on success; false when SMTP is unconfigured or fails,
 * so callers can fall back to mail() or on-screen demo mode.
 */
function send_smtp_email($toEmail, $toName, $subject, $htmlBody, $altBody = '') {
    if (!mailer_configured()) {
        return false;
    }
    $exception = __DIR__ . '/vendor/phpmailer/phpmailer/Exception.php';
    $smtpFile  = __DIR__ . '/vendor/phpmailer/phpmailer/SMTP.php';
    $mailer    = __DIR__ . '/vendor/phpmailer/phpmailer/PHPMailer.php';
    if (!file_exists($exception) || !file_exists($smtpFile) || !file_exists($mailer)) {
        return send_native_smtp_email($toEmail, $toName, $subject, $htmlBody, $altBody);
    }
    require_once $exception;
    require_once $smtpFile;
    require_once $mailer;

    try {
        $mailerClass = '\\PHPMailer\\PHPMailer\\PHPMailer';
        $mail = new $mailerClass(true);
        $mail->isSMTP();
        $mail->Host       = MAIL_SMTP_HOST;
        $mail->SMTPAuth   = true;
        $mail->Username   = MAIL_SMTP_USER;
        $mail->Password   = MAIL_SMTP_PASS;
        $mail->SMTPSecure = MAIL_SMTP_SECURE;
        $mail->Port       = MAIL_SMTP_PORT;
        $mail->CharSet    = 'UTF-8';
        // Local XAMPP has no trusted dev cert; this keeps TLS handshakes working.
        $mail->SMTPOptions = ['ssl' => ['verify_peer' => false, 'verify_peer_name' => false, 'allow_self_signed' => true]];
        $mail->setFrom(MAIL_FROM, 'P&R Notes');
        $mail->addAddress($toEmail, $toName);
        $mail->isHTML(true);
        $mail->Subject = $subject;
        $mail->Body    = $htmlBody;
        $mail->AltBody = $altBody !== '' ? $altBody : strip_tags($htmlBody);
        $mail->send();
        return true;
    } catch (\Throwable $e) {
        return send_native_smtp_email($toEmail, $toName, $subject, $htmlBody, $altBody);
    }
}

/** Minimal authenticated SMTP fallback for installs without PHPMailer. */
function send_native_smtp_email($toEmail, $toName, $subject, $htmlBody, $altBody = '') {
    $transport = MAIL_SMTP_SECURE === 'ssl' ? 'ssl://' : 'tcp://';
    $socket = @stream_socket_client($transport . MAIL_SMTP_HOST . ':' . MAIL_SMTP_PORT, $errno, $errstr, 15);
    if (!$socket) return false;
    stream_set_timeout($socket, 15);

    $read = function () use ($socket) {
        $response = '';
        while (($line = fgets($socket, 1024)) !== false) {
            $response .= $line;
            if (strlen($line) < 4 || $line[3] !== '-') break;
        }
        return $response;
    };
    $send = function ($command) use ($socket, $read) {
        fwrite($socket, $command . "\r\n");
        $response = $read();
        return preg_match('/^2|^3/m', $response) === 1;
    };

    $greeting = $read();
    $ok = preg_match('/^220/m', $greeting) === 1 && $send('EHLO localhost');
    if ($ok && MAIL_SMTP_SECURE === 'tls') {
        $ok = $send('STARTTLS');
    }
    if ($ok && MAIL_SMTP_SECURE === 'tls') {
        $ok = @stream_socket_enable_crypto($socket, true, STREAM_CRYPTO_METHOD_TLS_CLIENT) === true
            && $send('EHLO localhost');
    }
    $ok = $ok && $send('AUTH LOGIN')
        && $send(base64_encode(MAIL_SMTP_USER))
        && $send(base64_encode(MAIL_SMTP_PASS))
        && $send('MAIL FROM:<' . MAIL_FROM . '>')
        && $send('RCPT TO:<' . $toEmail . '>')
        && $send('DATA');
    if ($ok) {
        $body = $altBody !== '' ? $altBody . "\r\n\r\n" . $htmlBody : $htmlBody;
        $headers = 'From: P&R Notes <' . MAIL_FROM . ">\r\n"
                 . 'To: ' . $toName . ' <' . $toEmail . ">\r\n"
                 . 'Subject: ' . $subject . "\r\n"
                 . "MIME-Version: 1.0\r\nContent-Type: text/html; charset=UTF-8\r\n\r\n";
        $ok = $send($headers . $body . "\r\n.");
    }
    fwrite($socket, "QUIT\r\n");
    fclose($socket);
    return $ok;
}

/**
 * Generate a random numeric reset code (6 digits).
 */
function generate_reset_code() {
    return str_pad((string)random_int(0, 999999), 6, '0', STR_PAD_LEFT);
}

/**
 * Send a 6-digit password reset code to the user's email and return
 * everything the forgot-password page needs in one call.
 *
 * Returns an array:
 *   [0] bool         true when mail() accepted the send
 *   [1] string       user-facing message
 *   [2] string       the plaintext code (always returned so the app can
 *                    show it on screen in demo/dev mode when mail() cannot
 *                    deliver on a local machine)
 */
function send_reset_code($toEmail, $fullName) {
    $code = generate_reset_code();

    $subject = 'P&R Notes — Password Reset Code';
    $plain   = "Hello " . $fullName . ",\n\n"
             . "You requested a password reset. Use the code below to "
             . "restore your password:\n\n"
             . "   Your reset code: " . $code . "\n\n"
             . "This code expires in " . (int)(RESET_CODE_TTL / 60) . " minutes.\n\n"
             . "If you did not request this, you can safely ignore this email.\n\n"
             . "— P&R Notes Team";
    $html = "<p>Hello " . htmlspecialchars($fullName, ENT_QUOTES, 'UTF-8') . ",</p>"
          . "<p>You requested a password reset. Use the code below to restore your password:</p>"
          . "<p style='font-size:28px;font-weight:bold;letter-spacing:4px;'>" . $code . "</p>"
          . "<p>This code expires in " . (int)(RESET_CODE_TTL / 60) . " minutes.</p>"
          . "<p>If you did not request this, you can safely ignore this email.</p>"
          . "<p>— P&R Notes Team</p>";

    // 1) Real delivery: vendored PHPMailer via SMTP (Gmail etc.).
    if (send_smtp_email($toEmail, $fullName, $subject, $html, $plain)) {
        return [true, 'A password reset code has been sent to your email. Please check your inbox (and spam folder).', $code];
    }

    // 2) Fallback: PHP mail() (works if a real mail server is configured).
    $headers  = "From: P&R Notes <" . MAIL_FROM . ">\r\n";
    $headers .= "Reply-To: " . MAIL_FROM . "\r\n";
    $headers .= "MIME-Version: 1.0\r\n";
    $headers .= "Content-Type: text/plain; charset=UTF-8\r\n";
    if (@mail($toEmail, $subject, $plain, $headers)) {
        return [true, 'A password reset code has been sent to your email. Please check your inbox (and spam folder).', $code];
    }

    // 3) Local dev fallback: surface the code on screen so testing is not blocked.
    return [false, 'Email delivery is not available on this local machine. Use the reset code shown below.', $code];
}

/**
 * Create an email-verification token for a user, store it (hashed) in the
 * email_verifications table, and email them a verification link.
 *
 * Returns an array:
 *   [0] bool         true when the token was stored (mail may still fail)
 *   [1] string       user-facing message
 *   [2] string|null  optional on-screen "dev link" when mail() cannot deliver
 */
function send_verification_email($email, $fullName, $userId = 0) {
    global $conn;

    // Self-healing: ensure the token table exists (idempotent, safe to run
    // on every call even if the DB was never migrated).
    $conn->query("CREATE TABLE IF NOT EXISTS email_verifications (
        id INT AUTO_INCREMENT PRIMARY KEY,
        email VARCHAR(150) NOT NULL,
        token_hash CHAR(64) NOT NULL,
        expires_at DATETIME NOT NULL,
        used TINYINT(1) NOT NULL DEFAULT 0,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        INDEX idx_token (token_hash),
        INDEX idx_email (email)
    ) ENGINE=InnoDB");

    // Generate a fresh token; invalidate any older unused tokens for this email.
    $token     = bin2hex(random_bytes(32));
    $tokenHash = hash('sha256', $token);
    $expiresAt = date('Y-m-d H:i:s', time() + 24 * 3600); // 24 hours
    $code = generate_numeric_code(6);
    if ($userId > 0) {
        store_verification_code($userId, $code, 900);
    }

    $old = $conn->prepare("UPDATE email_verifications SET used = 1 WHERE email = ? AND used = 0");
    $old->bind_param('s', $email);
    $old->execute();
    $old->close();

    $ins = $conn->prepare("INSERT INTO email_verifications (email, token_hash, expires_at) VALUES (?,?,?)");
    $ins->bind_param('sss', $email, $tokenHash, $expiresAt);
    $ins->execute();
    $ins->close();

$link = absolute_base_url() . 'verify_email.php?token=' . $token;
    $subject = 'P&R Notes — Verify Your Email';
    $plain   = "Hello " . $fullName . ",\n\n"
             . "Welcome to P&R Notes! Your email verification code is: " . $code . "\n\n"
             . "You can also verify by clicking the link below:\n\n"
             . "   " . $link . "\n\n"
             . "This link expires in 24 hours.\n\n"
             . "If you did not create an account, you can safely ignore this email.\n\n"
             . "— P&R Notes Team";
    $html = "<p>Hello " . htmlspecialchars($fullName, ENT_QUOTES, 'UTF-8') . ",</p>"
          . "<p>Welcome to P&R Notes! Your email verification code is:</p>"
          . "<p style='font-size:28px;font-weight:bold;letter-spacing:4px;'>" . $code . "</p>"
          . "<p>Or verify by clicking the button below:</p>"
          . "<p style='margin:24px 0;'><a href='" . htmlspecialchars($link, ENT_QUOTES, 'UTF-8') . "' "
          . "style='background:#e0332f;color:#fff;padding:12px 22px;border-radius:8px;text-decoration:none;font-weight:bold;'>Verify My Email</a></p>"
          . "<p>Or copy this link into your browser:<br>" . htmlspecialchars($link, ENT_QUOTES, 'UTF-8') . "</p>"
          . "<p>This link expires in 24 hours.</p>"
          . "<p>If you did not create an account, you can safely ignore this email.</p>"
          . "<p>— P&R Notes Team</p>";

    // 1) Real delivery: vendored PHPMailer via SMTP (Gmail etc.).
    if (send_smtp_email($email, $fullName, $subject, $html, $plain)) {
        return [true, 'A verification link has been sent to your email. Please check your inbox (and spam folder).'];
    }

    // 2) Fallback: PHP mail() (works if a real mail server is configured).
    $headers  = "From: P&R Notes <" . MAIL_FROM . ">\r\n";
    $headers .= "Reply-To: " . MAIL_FROM . "\r\n";
    $headers .= "MIME-Version: 1.0\r\n";
    $headers .= "Content-Type: text/plain; charset=UTF-8\r\n";
    if (@mail($email, $subject, $plain, $headers)) {
        return [true, 'A verification link has been sent to your email. Please check your inbox (and spam folder).'];
    }

    // 3) Local dev fallback: mail() often cannot deliver on XAMPP, so surface
    //    the link on screen instead of blocking the user.
    return [true, 'Email delivery is not available on this local machine. Use the development link below to verify your email.', $link];
}
