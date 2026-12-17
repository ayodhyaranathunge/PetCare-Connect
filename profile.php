
<?php
session_start();

require_once __DIR__ . '/config/db.php';

// Only logged-in users can access this page
if (!isset($_SESSION['user_id'])) {
    header("Location: login.php");
    exit;
}

$userId = (int)$_SESSION['user_id'];

function h($value) {
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

// Create CSRF token
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

$success = '';
$errors = [];

$newPassword = '';
$confirmPassword = '';

// Get current user details
$sql = "SELECT id, full_name, email, role, profile_image
        FROM users
        WHERE id = ?";

$stmt = $conn->prepare($sql);
$stmt->bind_param("i", $userId);
$stmt->execute();

$result = $stmt->get_result();
$user = $result->fetch_assoc();

$stmt->close();

if (!$user) {
    session_destroy();
    header("Location: login.php");
    exit;
}

$fullName = $user['full_name'];
$email = $user['email'];
$profileImage = $user['profile_image'] ?? '';

// Handle profile update
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    // CSRF validation
    if (
        !isset($_POST['csrf_token']) ||
        !hash_equals($_SESSION['csrf_token'], $_POST['csrf_token'])
    ) {
        $errors[] = "Invalid form submission. Please try again.";
    }

    $fullName = trim($_POST['full_name'] ?? '');
    $email = trim($_POST['email'] ?? '');
    $newPassword = $_POST['new_password'] ?? '';
    $confirmPassword = $_POST['confirm_password'] ?? '';

    // Validate name
    if ($fullName === '') {
        $errors[] = "Please enter your full name.";
    } elseif (mb_strlen($fullName) > 150) {
        $errors[] = "Full name is too long.";
    }

    // Validate email
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $errors[] = "Please enter a valid email address.";
    } elseif (strlen($email) > 190) {
        $errors[] = "Email address is too long.";
    }

    // Check duplicate email
    if (empty($errors)) {

        $checkSql = "SELECT id FROM users
                     WHERE email = ? AND id != ?";

        $checkStmt = $conn->prepare($checkSql);
        $checkStmt->bind_param("si", $email, $userId);
        $checkStmt->execute();

        $checkResult = $checkStmt->get_result();

        if ($checkResult->num_rows > 0) {
            $errors[] = "This email address is already registered.";
        }

        $checkStmt->close();
    }

    // Validate new password
    if ($newPassword !== '') {

        if (strlen($newPassword) < 8) {
            $errors[] = "Password must contain at least 8 characters.";
        }

        if ($newPassword !== $confirmPassword) {
            $errors[] = "Passwords do not match.";
        }

    } elseif ($confirmPassword !== '') {
        $errors[] = "Please enter a new password first.";
    }

    // Handle profile image upload
    $uploadedImagePath = '';

    if (
        isset($_FILES['profile_image']) &&
        $_FILES['profile_image']['error'] !== UPLOAD_ERR_NO_FILE
    ) {

        if ($_FILES['profile_image']['error'] !== UPLOAD_ERR_OK) {

            $errors[] = "Image upload failed. Please try again.";

        } elseif ($_FILES['profile_image']['size'] > 2 * 1024 * 1024) {

            $errors[] = "Image must be smaller than 2MB.";

        } else {

            $imageInfo = getimagesize($_FILES['profile_image']['tmp_name']);

            $allowedTypes = [
                IMAGETYPE_JPEG => 'jpg',
                IMAGETYPE_PNG  => 'png',
                IMAGETYPE_WEBP => 'webp'
            ];

            if (
                $imageInfo === false ||
                !isset($allowedTypes[$imageInfo[2]])
            ) {

                $errors[] = "Please upload a JPG, PNG or WEBP image.";

            } else {

                $extension = $allowedTypes[$imageInfo[2]];

                $uploadDir = __DIR__ . '/assets/images/profiles/';

                if (
                    !is_dir($uploadDir) &&
                    !mkdir($uploadDir, 0755, true)
                ) {
                    $errors[] = "Unable to create image upload folder.";

                } else {

                    $newFileName = 'profile_' . $userId . '_' .
                                   bin2hex(random_bytes(8)) . '.' . $extension;

                    $destination = $uploadDir . $newFileName;

                    if (
                        move_uploaded_file(
                            $_FILES['profile_image']['tmp_name'],
                            $destination
                        )
                    ) {
                        $uploadedImagePath =
                            'assets/images/profiles/' . $newFileName;

                        $profileImage = $uploadedImagePath;

                    } else {
                        $errors[] = "Unable to save the profile image.";
                    }
                }
            }
        }
    }

    // Save changes only if there are no errors
    if (empty($errors)) {

        if ($newPassword !== '') {

            $hashedPassword = password_hash(
                $newPassword,
                PASSWORD_DEFAULT
            );

            $updateSql = "UPDATE users
                          SET full_name = ?,
                              email = ?,
                              password = ?,
                              profile_image = ?
                          WHERE id = ?";

            $updateStmt = $conn->prepare($updateSql);

            $updateStmt->bind_param(
                "ssssi",
                $fullName,
                $email,
                $hashedPassword,
                $profileImage,
                $userId
            );

        } else {

            $updateSql = "UPDATE users
                          SET full_name = ?,
                              email = ?,
                              profile_image = ?
                          WHERE id = ?";

            $updateStmt = $conn->prepare($updateSql);

            $updateStmt->bind_param(
                "sssi",
                $fullName,
                $email,
                $profileImage,
                $userId
            );
        }

        if ($updateStmt->execute()) {

            // Update session details
            $_SESSION['user_name'] = $fullName;

            // Remove old profile image after successful update
            if (
                $uploadedImagePath !== '' &&
                !empty($user['profile_image'])
            ) {
                $oldImage = __DIR__ . '/' . $user['profile_image'];

                if (
                    is_file($oldImage) &&
                    strpos(
                        realpath($oldImage),
                        realpath(__DIR__ . '/assets/images/profiles/')
                    ) === 0
                ) {
                    unlink($oldImage);
                }
            }

            // Update current user data
            $user['full_name'] = $fullName;
            $user['email'] = $email;
            $user['profile_image'] = $profileImage;

            // Generate new CSRF token
            $_SESSION['csrf_token'] = bin2hex(random_bytes(32));

            $success = "Your profile has been updated successfully!";

            $newPassword = '';
            $confirmPassword = '';

        } else {

            // Delete newly uploaded image if database update fails
            if ($uploadedImagePath !== '') {
                $newImage = __DIR__ . '/' . $uploadedImagePath;

                if (is_file($newImage)) {
                    unlink($newImage);
                }
            }

            $errors[] = "Unable to update your profile. Please try again.";
        }

        $updateStmt->close();
    }
}
?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>My Profile | PetCare Connect</title>

    <link rel="stylesheet" href="assets/css/style.css">

    <link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700;800&family=Nunito:wght@400;600;700;800;900&display=swap"
          rel="stylesheet">

    <link rel="stylesheet"
          href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">

    <style>

        .profile-section {
            min-height: 85vh;
            padding: 55px 20px;
            background: #f5f8f5;
        }

        .profile-container {
            max-width: 750px;
            margin: auto;
            background: #fff;
            padding: 38px;
            border-radius: 18px;
            box-shadow: 0 10px 35px rgba(23, 62, 60, 0.09);
        }

        .profile-heading {
            text-align: center;
            margin-bottom: 30px;
        }

        .profile-avatar-wrapper {
            display: flex;
            justify-content: center;
            margin-bottom: 15px;
        }

        .profile-avatar {
    width: 105px;
    height: 105px;
    border-radius: 50%;
    background: #e4f0e8;
    color: #286653;
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 38px;
    position: relative;
    cursor: pointer;
    overflow: visible;
    border: 3px solid #d5e8dc;
}

.profile-avatar img {
    width: 100%;
    height: 100%;
    object-fit: cover;
    border-radius: 50%;
}

.camera-icon {
    position: absolute;
    right: -5px;
    bottom: -3px;
    width: 36px;
    height: 36px;
    background: #286653;
    color: #ffffff;
    border-radius: 50%;
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 15px;
    border: 3px solid #ffffff;
    box-shadow: 0 3px 8px rgba(0,0,0,0.2);
    z-index: 5;
    transition: 0.3s ease;
}

.profile-avatar:hover .camera-icon {
    background: #173e3c;
    transform: scale(1.1);
}

        .profile-avatar img {
            width: 100%;
            height: 100%;
            object-fit: cover;
            border-radius: 50%;
        }

        .camera-icon {
            position: absolute;
            right: 0;
            bottom: 0;
            width: 32px;
            height: 32px;
            background: #286653;
            color: white;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 13px;
            border: 3px solid white;
        }

        .profile-heading h1 {
            color: #173e3c;
            margin: 8px 0;
            font-size: 28px;
        }

        .profile-heading p {
            color: #777;
            font-size: 14px;
        }

        .profile-role {
            display: inline-block;
            margin-top: 8px;
            padding: 6px 15px;
            background: #edf5ef;
            color: #286653;
            border-radius: 20px;
            font-size: 12px;
            font-weight: 800;
            text-transform: capitalize;
        }

        .profile-form-group {
            margin-bottom: 21px;
        }

        .profile-form-group label {
            display: block;
            margin-bottom: 8px;
            color: #344b43;
            font-weight: 700;
        }

        .profile-form-group input {
            width: 100%;
            padding: 14px 15px;
            border: 1px solid #dce5df;
            border-radius: 9px;
            outline: none;
            font-family: inherit;
            font-size: 14px;
            box-sizing: border-box;
        }

        .profile-form-group input:focus {
            border-color: #39816c;
            box-shadow: 0 0 0 3px rgba(57,129,108,0.1);
        }

        .profile-form-group small {
            display: block;
            margin-top: 7px;
            color: #888;
            font-size: 12px;
        }

        .password-heading {
            margin: 30px 0 18px;
            padding-bottom: 12px;
            border-bottom: 1px solid #e8eee9;
            color: #173e3c;
            font-size: 18px;
        }

        .profile-success {
            padding: 14px;
            background: #eaf7ee;
            color: #267344;
            border-radius: 8px;
            margin-bottom: 20px;
        }

        .profile-error {
            padding: 14px;
            background: #fff0f0;
            color: #b42318;
            border-radius: 8px;
            margin-bottom: 20px;
        }

        .profile-error ul {
            margin: 8px 0 0 20px;
        }

        .profile-buttons {
            display: flex;
            gap: 12px;
            margin-top: 28px;
        }

        .save-profile-btn {
            flex: 1;
            border: none;
            padding: 15px;
            border-radius: 9px;
            background: #286653;
            color: #fff;
            font-size: 15px;
            font-weight: 800;
            cursor: pointer;
            font-family: inherit;
        }

        .save-profile-btn:hover {
            background: #1d5042;
        }

        .back-dashboard-btn {
            padding: 15px 20px;
            border-radius: 9px;
            background: #edf3ef;
            color: #286653;
            text-decoration: none;
            font-weight: 800;
            font-size: 14px;
        }

        .back-dashboard-btn:hover {
            background: #dcebe1;
        }

        @media(max-width: 600px) {

            .profile-container {
                padding: 25px 18px;
            }

            .profile-buttons {
                flex-direction: column;
            }

            .profile-heading h1 {
                font-size: 24px;
            }

        }

    </style>
</head>

<body>

<header class="navbar">

    <a href="index.php" class="logo">
        <i class="fa-solid fa-paw"></i>
        PetCare<span>Connect</span>
    </a>

    <nav class="nav-links">
        <a href="index.php">Home</a>
        <a href="pets.php">Adopt a Pet</a>
        <a href="dashboard.php">Dashboard</a>
    </nav>

    <div class="nav-buttons">
        <a href="logout.php" class="signup-btn">
            <i class="fa-solid fa-right-from-bracket"></i>
            Logout
        </a>
    </div>

</header>

<section class="profile-section">

    <div class="profile-container">

        <form method="POST"
              action="profile.php"
              enctype="multipart/form-data"
              id="profileForm">

            <div class="profile-heading">

                <!-- Profile image -->
                <div class="profile-avatar-wrapper">

                    <label for="profile_image" class="profile-avatar">

                        <?php if (
                            !empty($profileImage) &&
                            is_file(__DIR__ . '/' . $profileImage)
                        ): ?>

                            <img src="<?php echo h($profileImage); ?>"
                                 alt="Profile Picture"
                                 id="profilePreview">

                        <?php else: ?>

                            <i class="fa-solid fa-user"
                               id="defaultProfileIcon"></i>

                            <img src=""
                                 alt="Profile Picture"
                                 id="profilePreview"
                                 style="display:none;">

                        <?php endif; ?>

                        <span class="camera-icon">
                            <i class="fa-solid fa-camera"></i>
                        </span>

                    </label>

                    <input type="file"
                           name="profile_image"
                           id="profile_image"
                           accept="image/jpeg,image/png,image/webp"
                           hidden>

                </div>

                <h1>My Profile</h1>

                <p>Manage your personal account information.</p>

                <span class="profile-role">
                    <?php echo h($user['role']); ?>
                </span>

            </div>

            <?php if ($success !== ''): ?>

                <div class="profile-success">
                    <i class="fa-solid fa-circle-check"></i>
                    <?php echo h($success); ?>
                </div>

            <?php endif; ?>

            <?php if (!empty($errors)): ?>

                <div class="profile-error">

                    <strong>Please check the following:</strong>

                    <ul>
                        <?php foreach ($errors as $error): ?>
                            <li><?php echo h($error); ?></li>
                        <?php endforeach; ?>
                    </ul>

                </div>

            <?php endif; ?>

            <input type="hidden"
                   name="csrf_token"
                   value="<?php echo h($_SESSION['csrf_token']); ?>">

            <!-- Full Name -->
            <div class="profile-form-group">

                <label for="full_name">Full Name</label>

                <input type="text"
                       id="full_name"
                       name="full_name"
                       value="<?php echo h($fullName); ?>"
                       placeholder="Enter your full name"
                       maxlength="150"
                       required>

            </div>

            <!-- Email -->
            <div class="profile-form-group">

                <label for="email">Email Address</label>

                <input type="email"
                       id="email"
                       name="email"
                       value="<?php echo h($email); ?>"
                       placeholder="Enter your email address"
                       maxlength="190"
                       required>

            </div>

            <!-- Password -->
            <h3 class="password-heading">
                <i class="fa-solid fa-lock"></i>
                Change Password
            </h3>

            <div class="profile-form-group">

                <label for="new_password">New Password</label>

                <input type="password"
                       id="new_password"
                       name="new_password"
                       placeholder="Enter new password"
                       minlength="8"
                       autocomplete="new-password">

                <small>
                    Leave blank if you do not want to change your password.
                    Minimum 8 characters.
                </small>

            </div>

            <div class="profile-form-group">

                <label for="confirm_password">Confirm New Password</label>

                <input type="password"
                       id="confirm_password"
                       name="confirm_password"
                       placeholder="Re-enter new password"
                       autocomplete="new-password">

            </div>

            <!-- Buttons -->
            <div class="profile-buttons">

                <a href="dashboard.php" class="back-dashboard-btn">
                    <i class="fa-solid fa-arrow-left"></i>
                    Back to Dashboard
                </a>

                <button type="submit" class="save-profile-btn">
                    <i class="fa-solid fa-floppy-disk"></i>
                    Save Changes
                </button>

            </div>

        </form>

    </div>

</section>

<script>

document.addEventListener('DOMContentLoaded', function () {

    const imageInput = document.getElementById('profile_image');
    const preview = document.getElementById('profilePreview');
    const defaultIcon = document.getElementById('defaultProfileIcon');

    imageInput.addEventListener('change', function () {

        const file = this.files[0];

        if (!file) {
            return;
        }

        if (file.size > 2 * 1024 * 1024) {
            alert('Please select an image smaller than 2MB.');
            this.value = '';
            return;
        }

        if (!['image/jpeg', 'image/png', 'image/webp'].includes(file.type)) {
            alert('Please select a JPG, PNG or WEBP image.');
            this.value = '';
            return;
        }

        preview.src = URL.createObjectURL(file);
        preview.style.display = 'block';

        if (defaultIcon) {
            defaultIcon.style.display = 'none';
        }

    });

});

</script>

<script src="assets/js/script.js"></script>

</body>
</html>
