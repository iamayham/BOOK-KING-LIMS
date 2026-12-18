<?php
// Start output buffering at the very beginning
ob_start();
require_once __DIR__ . '/helpers/session_bootstrap.php';
bk_session_start();

// Include the database connection
$pdo = require './database/db_connection.php';
require_once __DIR__ . '/helpers/otp_continuation.php';

// Check for error messages
$error = $_SESSION['error'] ?? '';
unset($_SESSION['error']);

// Debug login submission
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    error_log('POST request received on ./index.php');
    error_log('POST data: ' . print_r($_POST, true));
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['login'])) {
    error_log('Login form submitted');
    $username = $_POST['username'] ?? '';
    $password = $_POST['password'] ?? '';

    if (!empty($username) && !empty($password)) {
        try {
            // Check if the user exists in the database
            $stmt = $pdo->prepare('SELECT * FROM users WHERE username = :username');
            $stmt->execute(['username' => $username]);
            $rawUser = $stmt->fetch(PDO::FETCH_ASSOC);
            $user = $rawUser !== false ? bk_normalize_user_row($rawUser) : null;

            // Verify password using password_verify()
            if ($user && password_verify($password, $user['password'])) {
                $userId = (int) ($user['user_id'] ?? 0);
                if ($userId <= 0) {
                    $_SESSION['error'] = 'Account could not be loaded. Please contact support.';
                    bk_finish_redirect(bk_absolute_url('index.php'));
                }

                // Check if the user has verified their email
                $stmt = $pdo->prepare('SELECT * FROM otp WHERE user_id = :user_id ORDER BY created_at DESC LIMIT 1');
                $stmt->execute(['user_id' => $userId]);
                $otp = $stmt->fetch(PDO::FETCH_ASSOC);

                $stmtVerified = $pdo->prepare('SELECT 1 FROM otp WHERE user_id = :uid AND COALESCE(status, 0) > 0 LIMIT 1');
                $stmtVerified->execute(['uid' => $userId]);
                $emailVerified = (bool) $stmtVerified->fetchColumn();
                if (!$emailVerified && $otp !== false && $otp !== null) {
                    $emailVerified = ((int) ($otp['status'] ?? 0)) > 0;
                }

                if (!$emailVerified) {
                    // Store user data in session for OTP verification
                    $_SESSION['user_id'] = $userId;
                    $_SESSION['username'] = $user['username'];
                    $_SESSION['first_name'] = $user['FirstName'];
                    $_SESSION['last_name'] = $user['LastName'];
                    $_SESSION['error'] = 'Please verify your email first';
                    if ($otp && isset($otp['otp'])) {
                        $_SESSION['pending_user_id'] = $userId;
                        $_SESSION['pending_otp'] = $otp['otp'];
                    }

                    $otpTick = otp_continuation_issue($userId);
                    $otpAbs = bk_absolute_url($otpTick !== '' ? ('user/otp.php?t=' . rawurlencode($otpTick)) : 'user/otp.php');
                    bk_finish_redirect($otpAbs, 303);
                } else {
                    // Store user data in session
                    $_SESSION['user_id'] = $userId;
                    $_SESSION['username'] = $user['username'];
                    $_SESSION['first_name'] = $user['FirstName'];
                    $_SESSION['last_name'] = $user['LastName'];
                    $_SESSION['verified'] = true;

                    bk_finish_redirect(bk_absolute_url('user/user-dashboard.php'));
                }
            } else {
                // If the password doesn't verify with the hash, but matches directly,
                // it means we need to update this password
                if ($user && $password === $user['password']) {
                    $userId = (int) ($user['user_id'] ?? 0);
                    if ($userId <= 0) {
                        $_SESSION['error'] = 'Account could not be loaded. Please contact support.';
                        bk_finish_redirect(bk_absolute_url('index.php'));
                    }

                    // Update this user's password to a hash
                    $hashedPassword = password_hash($password, PASSWORD_DEFAULT);
                    $updateStmt = $pdo->prepare("UPDATE users SET password = ? WHERE user_id = ?");
                    $updateStmt->execute([$hashedPassword, $userId]);

                    $stmt = $pdo->prepare('SELECT * FROM otp WHERE user_id = :user_id ORDER BY created_at DESC LIMIT 1');
                    $stmt->execute(['user_id' => $userId]);
                    $otpRow = $stmt->fetch(PDO::FETCH_ASSOC);

                    $stmtVerified = $pdo->prepare('SELECT 1 FROM otp WHERE user_id = :uid AND COALESCE(status, 0) > 0 LIMIT 1');
                    $stmtVerified->execute(['uid' => $userId]);
                    $emailVerified = (bool) $stmtVerified->fetchColumn();
                    if (!$emailVerified && $otpRow !== false && $otpRow !== null) {
                        $emailVerified = ((int) ($otpRow['status'] ?? 0)) > 0;
                    }

                    if (!$emailVerified) {
                        $_SESSION['user_id'] = $userId;
                        $_SESSION['username'] = $user['username'];
                        $_SESSION['first_name'] = $user['FirstName'];
                        $_SESSION['last_name'] = $user['LastName'];
                        $_SESSION['error'] = 'Please verify your email first';
                        if ($otpRow && isset($otpRow['otp'])) {
                            $_SESSION['pending_user_id'] = $userId;
                            $_SESSION['pending_otp'] = $otpRow['otp'];
                        }

                        $otpTick = otp_continuation_issue($userId);
                        $otpAbs = bk_absolute_url($otpTick !== '' ? ('user/otp.php?t=' . rawurlencode($otpTick)) : 'user/otp.php');
                        bk_finish_redirect($otpAbs, 303);
                    }

                    $_SESSION['user_id'] = $userId;
                    $_SESSION['username'] = $user['username'];
                    $_SESSION['first_name'] = $user['FirstName'];
                    $_SESSION['last_name'] = $user['LastName'];
                    $_SESSION['verified'] = true;

                    bk_finish_redirect(bk_absolute_url('user/user-dashboard.php'));
                } else {
                    $_SESSION['error'] = 'Invalid Username or Password';
                    header('Location: index.php');
                    exit();
                }
            }
        } catch (PDOException $e) {
            $_SESSION['error'] = 'Database error: ' . $e->getMessage();
            header('Location: index.php');
            exit();
        }
    } else {
        $_SESSION['error'] = 'Username and password are required';
        header('Location: index.php');
        exit();
    }
}

// Initialize variables for error/success messages
$message = '';

// Do not redirect to dashboard without a user id (avoids bounce: dashboard → login → dashboard)
$sessionUid = (int) ($_SESSION['user_id'] ?? 0);
if (!empty($_SESSION['verified']) && $_SESSION['verified'] === true && $sessionUid > 0) {
    bk_finish_redirect(bk_absolute_url('user/user-dashboard.php'));
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['signup'])) {
    $firstName = $_POST['firstName'] ?? '';
    $lastName = $_POST['lastName'] ?? '';
    $username = $_POST['username'] ?? '';
    $password = $_POST['password'] ?? '';

    if (!empty($firstName) && !empty($lastName) && !empty($username) && !empty($password)) {
        try {
            $stmt = $pdo->prepare('INSERT INTO users (FirstName, LastName, username, password) VALUES (:firstName, :lastName, :username, :password)');
            $stmt->execute([
                'firstName' => $firstName,
                'lastName' => $lastName,
                'username' => $username,
                'password' => password_hash($password, PASSWORD_DEFAULT) // Note: Using password_hash()
            ]);
            $message = 'Account created successfully!';
        } catch (PDOException $e) {
            $message = 'Error creating account: ' . $e->getMessage();
        }
    } else {
        $message = 'Please fill in all fields.';
    }
}
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <?php $SITE_ICON_BASE = ''; require __DIR__ . '/includes/site_head_icons.php'; require __DIR__ . '/includes/dashboard_icons.php'; ?>
    <title>Member sign in · Bookking</title>
    <link rel="stylesheet" href="assets/css/dashboard-workspace.css?v=1">
</head>
<body class="desk-body bk-auth">
<main class="bk-auth-frame">
    <a href="index.php" class="desk-brand"><?= bk_dashboard_icon('mark') ?><span>Bookking</span></a>
    <div class="bk-auth-main">
        <section class="bk-auth-form" aria-labelledby="auth-title">
            <p class="desk-eyebrow">Member access</p>
            <h1 id="auth-title">Sign in to your library</h1>
            <p>Browse books and keep track of your loans.</p>
            <?php if (isset($_SESSION['success'])): ?>
                <p class="bk-auth-message" role="status"><?= htmlspecialchars($_SESSION['success'], ENT_QUOTES, 'UTF-8') ?></p>
                <?php unset($_SESSION['success']); ?>
            <?php endif; ?>
            <?php if (!empty($_SESSION['error']) || !empty($message)): ?>
                <p class="bk-auth-message bk-auth-error" role="alert"><?= htmlspecialchars($_SESSION['error'] ?? $message, ENT_QUOTES, 'UTF-8') ?></p>
                <?php unset($_SESSION['error']); ?>
            <?php endif; ?>
            <form method="post" action="index.php">
                <label for="username">Username</label>
                <input type="text" name="username" id="username" autocomplete="username" required>
                <label for="password">Password</label>
                <div class="bk-auth-password">
                    <input type="password" name="password" id="password" autocomplete="current-password" required>
                    <button id="password-visibility" type="button" aria-controls="password" aria-pressed="false">Show</button>
                </div>
                <a class="bk-auth-reset" href="user/forgot-password.php">Forgot password?</a>
                <button class="desk-primary" type="submit" name="login" value="1">Sign in</button>
            </form>
            <p class="bk-auth-switch">New to Bookking? <a href="user/signup.php">Create an account</a></p>
            <a class="bk-auth-switch" href="admin/admin-login.php">Staff sign in</a>
        </section>
        <aside class="bk-auth-aside" aria-label="About Bookking">
            <div class="bk-auth-art" aria-hidden="true"><span></span><span></span><span></span><span></span><span></span></div>
            <p>CATALOG · LOANS · RETURNS</p>
            <p>Everything for the library, in one place.</p>
        </aside>
    </div>
</main>
<script>
const passwordVisibility = document.getElementById('password-visibility');
passwordVisibility.addEventListener('click', () => {
    const field = document.getElementById('password');
    const shown = field.type === 'password';
    field.type = shown ? 'text' : 'password';
    passwordVisibility.setAttribute('aria-pressed', String(shown));
    passwordVisibility.textContent = shown ? 'Hide' : 'Show';
});
</script>
</body>
</html>
