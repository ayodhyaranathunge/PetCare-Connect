<?php
session_start();
require_once "config/db.php";

$errors = [];
$success = "";

$full_name = "";
$email = "";
$phone = "";
$address = "";

if ($_SERVER["REQUEST_METHOD"] === "POST") {

    $full_name = trim($_POST["full_name"] ?? "");
    $email = trim($_POST["email"] ?? "");
    $phone = trim($_POST["phone"] ?? "");
    $address = trim($_POST["address"] ?? "");
    $password = $_POST["password"] ?? "";
    $confirm_password = $_POST["confirm_password"] ?? "";

    // Validate user details
    if ($full_name === "") {
        $errors[] = "Please enter your full name.";
    }

    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $errors[] = "Please enter a valid email address.";
    }

    if (strlen($password) < 8) {
        $errors[] = "Password must contain at least 8 characters.";
    }

    if ($password !== $confirm_password) {
        $errors[] = "Passwords do not match.";
    }

    // Check whether email already exists
    if (empty($errors)) {

        $check = $conn->prepare(
            "SELECT id FROM users WHERE email = ?"
        );

        $check->bind_param("s", $email);
        $check->execute();
        $check->store_result();

        if ($check->num_rows > 0) {

            $errors[] = "This email is already registered.";

        } else {

            // Secure password hashing
            $hashed_password = password_hash(
                $password,
                PASSWORD_DEFAULT
            );

            // Insert user into database
            $stmt = $conn->prepare(
                "INSERT INTO users
                (full_name, email, password, phone, address)
                VALUES (?, ?, ?, ?, ?)"
            );

            $stmt->bind_param(
                "sssss",
                $full_name,
                $email,
                $hashed_password,
                $phone,
                $address
            );

            if ($stmt->execute()) {

                $success = "Registration successful! You can now log in.";

                $full_name = "";
                $email = "";
                $phone = "";
                $address = "";

            } else {

                $errors[] = "Registration failed. Please try again.";

            }

            $stmt->close();
        }

        $check->close();
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
<?php if ($success): ?>
    <meta http-equiv="refresh" content="2;url=index.php">
<?php endif; ?>
    <title>Create Account | PetCare Connect</title>

    <link rel="stylesheet" href="assets/css/style.css">

    <link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700;800&family=Nunito:wght@400;600;700;800;900&display=swap" rel="stylesheet">

    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
</head>

<body class="auth-body">

<header class="navbar">
    <a href="index.php" class="logo">
        <i class="fa-solid fa-paw"></i>
        PetCare<span>Connect</span>
    </a>

    <a href="index.php" class="login-btn">
        <i class="fa-solid fa-arrow-left"></i> Back to Home
    </a>
</header>

<main class="auth-container">

    <div class="auth-image">
        <img
        src="https://images.unsplash.com/photo-1450778869180-41d0601e046e?w=900"
        alt="Happy pets">

        <div class="auth-image-text">
            <h2>Give Love.<br>Find Friendship.</h2>
            <p>Every animal deserves a loving home.</p>
        </div>
    </div>

    <div class="auth-form-container">

        <div class="auth-heading">
            <span>JOIN OUR COMMUNITY</span>
            <h1>Create Your Account</h1>
            <p>Join PetCare Connect and make a difference.</p>
        </div>

        <?php if (!empty($errors)): ?>
            <div class="auth-alert error">
                <?php foreach ($errors as $error): ?>
                    <p>
                        <i class="fa-solid fa-circle-exclamation"></i>
                        <?= htmlspecialchars($error) ?>
                    </p>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>

       <?php if ($success): ?>
    <div class="auth-alert success">
        <p>
            <i class="fa-solid fa-circle-check"></i>
            Registration successful! Redirecting to Home Page...
        </p>
        <a href="index.php">Go to Home</a>
    </div>
<?php endif; ?>

        <form method="POST" action="register.php">

            <div class="form-group">
                <label>Full Name</label>
                <input
                    type="text"
                    name="full_name"
                    placeholder="Enter your full name"
                    value="<?= htmlspecialchars($full_name) ?>"
                    maxlength="100"
                    autocomplete="name"
                    required>
            </div>

            <div class="form-group">
                <label>Email Address</label>
                <input
                    type="email"
                    name="email"
                    placeholder="example@email.com"
                    value="<?= htmlspecialchars($email) ?>"
                    maxlength="150"
                    autocomplete="email"
                    required>
            </div>

            <div class="form-group">
                <label>Phone Number</label>
                <input
                    type="tel"
                    name="phone"
                    placeholder="Enter your phone number"
                    value="<?= htmlspecialchars($phone) ?>"
                    maxlength="20"
                    autocomplete="tel">
            </div>

            <div class="form-group">
                <label>Address</label>
                <textarea
                    name="address"
                    placeholder="Enter your address"
                    rows="2"><?= htmlspecialchars($address) ?></textarea>
            </div>

            <div class="form-group">
                <label>Password</label>
                <input
                    type="password"
                    name="password"
                    placeholder="Minimum 8 characters"
                    minlength="8"
                    autocomplete="new-password"
                    required>
            </div>

            <div class="form-group">
                <label>Confirm Password</label>
                <input
                    type="password"
                    name="confirm_password"
                    placeholder="Re-enter your password"
                    minlength="8"
                    autocomplete="new-password"
                    required>
            </div>

            <button type="submit" class="auth-submit">
                Create Account
                <i class="fa-solid fa-arrow-right"></i>
            </button>

        </form>

        <p class="auth-switch">
            Already have an account?
            <a href="login.php">Log In</a>
        </p>

    </div>

</main>

<footer class="auth-footer">
    © 2026 PetCare Connect. Made with
    <i class="fa-solid fa-heart"></i> for animals.
</footer>

</body>
</html>