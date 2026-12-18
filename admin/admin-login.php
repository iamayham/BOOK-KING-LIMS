<?php
// Start the session
session_start();

// Enable error reporting
error_reporting(E_ALL);
ini_set('display_errors', 1);

// Handle logout
if (isset($_GET['logout'])) {
    // Destroy the session
    session_destroy();
    // Redirect to login page
    header('Location: admin-login.php');
    exit();
}

// Initialize variables for error messages
$error = '';

try {
    // Include the database connection
    $pdo = require '../database/db_connection.php';
} catch (Exception $e) {
    error_log("Database connection error: " . $e->getMessage());
    $error = "Database connection error. Please check your configuration.";
}

// Add this function after session_start()
function getClientIP() {
    $ipaddress = '';
    if (isset($_SERVER['HTTP_CLIENT_IP']))
        $ipaddress = $_SERVER['HTTP_CLIENT_IP'];
    else if(isset($_SERVER['HTTP_X_FORWARDED_FOR']))
        $ipaddress = $_SERVER['HTTP_X_FORWARDED_FOR'];
    else if(isset($_SERVER['HTTP_X_FORWARDED']))
        $ipaddress = $_SERVER['HTTP_X_FORWARDED'];
    else if(isset($_SERVER['HTTP_FORWARDED_FOR']))
        $ipaddress = $_SERVER['HTTP_FORWARDED_FOR'];
    else if(isset($_SERVER['HTTP_FORWARDED']))
        $ipaddress = $_SERVER['HTTP_FORWARDED'];
    else if(isset($_SERVER['REMOTE_ADDR']))
        $ipaddress = $_SERVER['REMOTE_ADDR'];
    else
        $ipaddress = 'UNKNOWN';
    return $ipaddress;
}

// Function to get location info
function getLocationInfo($ip) {
    try {
        $url = "http://ip-api.com/json/" . $ip;
        $response = @file_get_contents($url);
        
        if ($response) {
            $data = json_decode($response, true);
            if ($data && $data['status'] === 'success') {
                return [
                    'city' => $data['city'] ?? 'Unknown City',
                    'region' => $data['regionName'] ?? 'Unknown Region',
                    'country' => $data['country'] ?? 'Unknown Country',
                    'ip' => $ip
                ];
            }
        }
    } catch (Exception $e) {
        error_log("Error fetching location data: " . $e->getMessage());
    }
    
    return [
        'city' => 'Local',
        'region' => 'Network',
        'country' => '',
        'ip' => $ip
    ];
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // Get the username and password from the form
    $username = trim($_POST['username'] ?? '');
    $password = trim($_POST['password'] ?? '');

    // Debug login attempt
    error_log("Login attempt - Username: " . $username);

    // Check if username and password are provided
    if (!empty($username) && !empty($password)) {
        try {
            if (!isset($pdo)) {
                throw new Exception("Database connection is not available");
            }
            
            // Change the query to check the admin table
            $stmt = $pdo->prepare('SELECT * FROM admin WHERE username = ? AND password = ? AND Status = ?');
            $stmt->execute([$username, $password, 'active']);
            $admin = $stmt->fetch();

            if ($admin) {
                // Debug successful login
                error_log("Login successful for username: " . $username);
                
                // Get location information
                $ip = getClientIP();
                $locationInfo = getLocationInfo($ip);
                
                // Add login success log
                error_log("Admin login successful: " . $username . " from " . $ip);
                
                // Format location string
                $location = trim(implode(', ', array_filter([
                    $locationInfo['city'],
                    $locationInfo['region'],
                    $locationInfo['country']
                ])));
                
                // Add IP address if not local
                if ($locationInfo['city'] !== 'Local') {
                    $location .= " ({$locationInfo['ip']})";
                }

                // Update last login time and location
                $updateStmt = $pdo->prepare("
                    UPDATE admin 
                    SET last_login = NOW(),
                        login_location = ?
                    WHERE admin_id = ?
                ");
                $updateStmt->execute([$location, $admin['admin_id']]);

                // Set session variables
                $_SESSION['admin_logged_in'] = true;
                $_SESSION['admin_first_name'] = $admin['FirstName'];
                $_SESSION['admin_id'] = $admin['admin_id'];
                $_SESSION['admin_status'] = $admin['Status'];

                // Debug session data
                error_log("Session data after login: " . print_r($_SESSION, true));

                // Redirect to the admin dashboard
                header('Location: admin-dashboard.php');
                exit();
            } else {
                error_log("Login failed - Invalid credentials for username: " . $username);
                $error = 'Invalid username or password.';
            }
        } catch (Exception $e) {
            error_log("Login error: " . $e->getMessage());
            $error = 'A system error occurred. Please try again later.';
        }
    } else {
        $error = 'Please fill in both fields.';
    }
}
?>

<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <?php $SITE_ICON_BASE = '../'; require dirname(__DIR__) . '/includes/site_head_icons.php'; require dirname(__DIR__) . '/includes/dashboard_icons.php'; ?>
    <title>Staff sign in · Bookking</title>
    <link rel="stylesheet" href="../assets/css/dashboard-workspace.css?v=1">
</head>
<body class="desk-body bk-auth">
<main class="bk-auth-frame">
    <a href="../index.php" class="desk-brand"><?= bk_dashboard_icon('mark') ?><span>Bookking</span></a>
    <div class="bk-auth-main">
        <section class="bk-auth-form" aria-labelledby="auth-title">
            <p class="desk-eyebrow">Staff access</p>
            <h1 id="auth-title">Staff sign in</h1>
            <p>Manage the catalog, branches, members, and loans.</p>
            <?php if (!empty($error)): ?><p class="bk-auth-message bk-auth-error" role="alert"><?= htmlspecialchars($error, ENT_QUOTES, 'UTF-8') ?></p><?php endif; ?>
            <form method="post" action="admin-login.php">
                <label for="username">Username</label>
                <input type="text" name="username" id="username" autocomplete="username" required>
                <label for="password">Password</label>
                <div class="bk-auth-password">
                    <input type="password" name="password" id="password" autocomplete="current-password" required>
                    <button id="password-visibility" type="button" aria-controls="password" aria-pressed="false">Show</button>
                </div>
                <button class="desk-primary" type="submit">Sign in</button>
            </form>
            <a class="bk-auth-switch" href="../index.php">Member sign in</a>
            <?php if (($_SESSION['admin_logged_in'] ?? false) === true): ?>
                <div class="bk-auth-links"><a href="admin-dashboard.php">Dashboard</a><a href="admin-manage.php">Manage administrators</a></div>
            <?php endif; ?>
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
