
<?php
session_start();

require_once __DIR__ . '/vendor/autoload.php';
require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/config/google_config.php';

// Create Google Client
$client = new Google\Client();

$client->setClientId(GOOGLE_CLIENT_ID);
$client->setClientSecret(GOOGLE_CLIENT_SECRET);
$client->setRedirectUri(GOOGLE_REDIRECT_URI);

// Check authorization code
if (!isset($_GET['code'])) {
    die("Google Login Failed. Authorization code not received.");
}

// Get access token
$token = $client->fetchAccessTokenWithAuthCode($_GET['code']);

if (isset($token['error'])) {
    die(
        "Google Login Failed: " .
        htmlspecialchars($token['error_description'] ?? $token['error'])
    );
}

$client->setAccessToken($token);

// Get Google user information
$googleService = new Google\Service\Oauth2($client);
$googleUser = $googleService->userinfo->get();

$name = $googleUser->name;
$email = $googleUser->email;

// Verify Google email
if (!$googleUser->verifiedEmail) {
    die("Please verify your Google email address.");
}

// Find existing user
$stmt = $conn->prepare(
    "SELECT id, full_name, email, role
     FROM users
     WHERE email = ?
     LIMIT 1"
);

if (!$stmt) {
    die("Database query failed.");
}

$stmt->bind_param("s", $email);
$stmt->execute();

$result = $stmt->get_result();
$user = $result->fetch_assoc();

$stmt->close();

// Existing user
if ($user) {

    $userId = $user['id'];
    $userName = $user['full_name'];
    $userEmail = $user['email'];
    $userRole = $user['role'];

} else {

    // Create new Google user
    $randomPassword = password_hash(
        bin2hex(random_bytes(32)),
        PASSWORD_DEFAULT
    );

    $role = "adopter";

    $insert = $conn->prepare(
        "INSERT INTO users (full_name, email, password, role)
         VALUES (?, ?, ?, ?)"
    );

    if (!$insert) {
        die("Database insert failed.");
    }

    $insert->bind_param(
        "ssss",
        $name,
        $email,
        $randomPassword,
        $role
    );

    if (!$insert->execute()) {
        die("Could not create user account.");
    }

    $userId = $insert->insert_id;
    $userName = $name;
    $userEmail = $email;
    $userRole = $role;

    $insert->close();
}

// Create login session
session_regenerate_id(true);

$_SESSION['user_id'] = $userId;
$_SESSION['user_name'] = $userName;
$_SESSION['user_email'] = $userEmail;
$_SESSION['user_role'] = $userRole;

// Redirect to homepage
header("Location: index.php");
exit;
?>
