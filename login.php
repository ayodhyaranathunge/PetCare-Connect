
<?php
// Secure session configuration
require_once __DIR__ . "/config/session.php";

require_once __DIR__ . "/config/db.php";

// Redirect logged-in users
if (isset($_SESSION["user_id"])) {
    header("Location: index.php");
    exit;
}

$error = "";
$email = "";

// Generate CSRF token
if (empty($_SESSION["csrf_token"])) {
    $_SESSION["csrf_token"] = bin2hex(random_bytes(32));
}

if ($_SERVER["REQUEST_METHOD"] === "POST") {

    // Verify CSRF token
    $submittedToken = $_POST["csrf_token"] ?? "";

    if (
        !is_string($submittedToken) ||
        !hash_equals($_SESSION["csrf_token"], $submittedToken)
    ) {
        $error = "Invalid or expired request. Please refresh the page and try again.";
    } else {

        $email = trim($_POST["email"] ?? "");
        $password = $_POST["password"] ?? "";

        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $error = "Please enter a valid email address.";
        } elseif ($password === "") {
            $error = "Please enter your password.";
        } else {

            try {

                $stmt = $conn->prepare(
                    "SELECT id, full_name, email, password, role
                     FROM users
                     WHERE email = ?
                     LIMIT 1"
                );

                $stmt->bind_param("s", $email);
                $stmt->execute();

                $result = $stmt->get_result();

                if ($result->num_rows === 1) {

                    $user = $result->fetch_assoc();

                    if (password_verify($password, $user["password"])) {

                        // Regenerate session ID after login
                        session_regenerate_id(true);

                        // Store user session details
                        $_SESSION["user_id"] = $user["id"];
                        $_SESSION["user_name"] = $user["full_name"];
                        $_SESSION["user_email"] = $user["email"];
                        $_SESSION["user_role"] = $user["role"];

                        // Reset session creation timestamp
                        $_SESSION["created_at"] = time();

                        // Regenerate CSRF token
                        $_SESSION["csrf_token"] = bin2hex(random_bytes(32));

                        header("Location: dashboard.php");
                        exit;

                    } else {
                        $error = "Incorrect email or password.";
                    }

                } else {
                    $error = "Incorrect email or password.";
                }

                $stmt->close();

            } catch (mysqli_sql_exception $e) {

                error_log("Login database error: " . $e->getMessage());

                $error = "Unable to process your login at the moment. Please try again later.";
            }
        }
    }
}
?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">

    <meta name="viewport"
          content="width=device-width, initial-scale=1.0">

    <title>Login | PetCare Connect</title>

    <link rel="stylesheet" href="assets/css/style.css">

    <link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700;800&family=Nunito:wght@400;600;700;800;900&display=swap" rel="stylesheet">

    <link rel="stylesheet"
          href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">

    <style>
        .auth-divider {
            display: flex;
            align-items: center;
            gap: 15px;
            margin: 22px 0;
            color: #888;
            font-size: 13px;
        }

        .auth-divider::before,
        .auth-divider::after {
            content: "";
            flex: 1;
            height: 1px;
            background: #ddd;
        }

        .google-login-btn {
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 12px;
            width: 100%;
            padding: 13px;
            border: 1px solid #ddd;
            border-radius: 8px;
            background: #fff;
            color: #333;
            text-decoration: none;
            font-weight: 700;
            font-size: 15px;
            transition: 0.3s;
        }

        .google-login-btn:hover {
            background: #f7f7f7;
            border-color: #aaa;
        }

        .google-login-btn i {
            color: #4285F4;
            font-size: 18px;
        }
    </style>
</head>

<body class="auth-body">

<header class="navbar">

    <a href="index.php" class="logo">
        <i class="fa-solid fa-paw"></i>
        PetCare<span>Connect</span>
    </a>

    <a href="index.php" class="login-btn">
        <i class="fa-solid fa-arrow-left"></i>
        Back to Home
    </a>

</header>

<main class="auth-container">

    <div class="auth-image">

        <img
          src="https://images.unsplash.com/photo-1516734212186-a967f81ad0d7?w=900"
          alt="Cute dog">

        <div class="auth-image-text">
            <h2>Welcome<br>Back!</h2>
            <p>Every paw deserves love and care.</p>
        </div>

    </div>

    <div class="auth-form-container">

        <div class="auth-heading">
            <span>WELCOME BACK</span>
            <h1>Login to Your Account</h1>
            <p>Continue your journey with PetCare Connect.</p>
        </div>

        <?php if ($error): ?>

            <div class="auth-alert error">
                <p>
                    <i class="fa-solid fa-circle-exclamation"></i>
                    <?= htmlspecialchars($error, ENT_QUOTES, 'UTF-8') ?>
                </p>
            </div>

        <?php endif; ?>

        <form method="POST" action="login.php">

            <!-- CSRF Security Token -->
            <input
                type="hidden"
                name="csrf_token"
                value="<?= htmlspecialchars($_SESSION["csrf_token"], ENT_QUOTES, 'UTF-8') ?>">

            <div class="form-group">

                <label>Email Address</label>

                <input
                    type="email"
                    name="email"
                    placeholder="Enter your email"
                    value="<?= htmlspecialchars($email, ENT_QUOTES, 'UTF-8') ?>"
                    autocomplete="email"
                    maxlength="254"
                    required>

            </div>

            <div class="form-group">

                <label>Password</label>

                <input
                    type="password"
                    name="password"
                    placeholder="Enter your password"
                    autocomplete="current-password"
                    required>

            </div>

            <button type="submit" class="auth-submit">
                Login
                <i class="fa-solid fa-arrow-right"></i>
            </button>

        </form>

        <div class="auth-divider">
            OR
        </div>

        <a href="google-login.php" class="google-login-btn">
            <i class="fa-brands fa-google"></i>
            Continue with Google
        </a>

        <p class="auth-switch">
            Don't have an account?
            <a href="register.php">Create Account</a>
        </p>

    </div>

</main>

<footer class="auth-footer">
    © 2026 PetCare Connect.
    Made with <i class="fa-solid fa-heart"></i> for animals.
</footer>

</body>
</html>
