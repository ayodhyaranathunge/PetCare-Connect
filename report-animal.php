
<?php
session_start();

require_once __DIR__ . '/config/db.php';

// Check login
if (!isset($_SESSION['user_id'])) {
    header("Location: login.php");
    exit;
}

$userId = (int) $_SESSION['user_id'];
$userName = $_SESSION['user_name'] ?? 'User';

// Create CSRF token
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

function h($value) {
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

$error = '';
$success = '';

$animalType = '';
$description = '';
$location = '';
$contactNumber = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    // Validate CSRF
    $token = $_POST['csrf_token'] ?? '';

    if (!hash_equals($_SESSION['csrf_token'], $token)) {
        $error = "Invalid request. Please refresh the page and try again.";
    } else {

        $animalType = trim($_POST['animal_type'] ?? '');
        $description = trim($_POST['description'] ?? '');
        $location = trim($_POST['location'] ?? '');
        $contactNumber = trim($_POST['contact_number'] ?? '');

        $allowedTypes = ['Dog', 'Cat', 'Bird', 'Other'];

        // Validate fields
        if (
            $animalType === '' ||
            $description === '' ||
            $location === '' ||
            $contactNumber === ''
        ) {
            $error = "Please fill in all required fields.";

        } elseif (!in_array($animalType, $allowedTypes, true)) {
            $error = "Please select a valid animal type.";

        } elseif (strlen($description) < 10) {
            $error = "Please enter a description with at least 10 characters.";

        } elseif (strlen($location) > 255) {
            $error = "Location is too long.";

        } elseif (!preg_match('/^[0-9+\-\s()]{7,20}$/', $contactNumber)) {
            $error = "Please enter a valid contact number.";

        } elseif (
            !isset($_FILES['animal_image']) ||
            $_FILES['animal_image']['error'] !== UPLOAD_ERR_OK
        ) {
            $error = "Please upload an animal image.";

        } else {

            $file = $_FILES['animal_image'];

            // Maximum image size: 5MB
            if ($file['size'] > 5 * 1024 * 1024) {
                $error = "Image size must be less than 5MB.";
            } else {

                $imageInfo = @getimagesize($file['tmp_name']);

                $allowedMimeTypes = [
                    'image/jpeg' => 'jpg',
                    'image/png'  => 'png',
                    'image/webp' => 'webp'
                ];

                $mimeType = $imageInfo['mime'] ?? '';

                if (
                    $imageInfo === false ||
                    !isset($allowedMimeTypes[$mimeType])
                ) {
                    $error = "Only JPG, PNG and WEBP images are allowed.";
                } else {

                    // Create upload directory if it does not exist
                    $uploadDirectory = __DIR__ . '/assets/images/rescue/';

                    if (
                        !is_dir($uploadDirectory) &&
                        !mkdir($uploadDirectory, 0755, true)
                    ) {
                        $error = "Unable to create image upload folder.";
                    } else {

                        $extension = $allowedMimeTypes[$mimeType];

                        $imageName = bin2hex(random_bytes(16)) . '.' . $extension;

                        $destination = $uploadDirectory . $imageName;

                        $imagePath = 'assets/images/rescue/' . $imageName;

                        if (!move_uploaded_file($file['tmp_name'], $destination)) {

                            $error = "Image upload failed. Please try again.";

                        } else {

                            $status = 'pending';

                            try {

                                $stmt = $conn->prepare(
                                    "INSERT INTO rescue_reports
                                    (
                                        reporter_id,
                                        animal_type,
                                        description,
                                        location,
                                        contact_number,
                                        image,
                                        status
                                    )
                                    VALUES (?, ?, ?, ?, ?, ?, ?)"
                                );

                                $stmt->bind_param(
                                    "issssss",
                                    $userId,
                                    $animalType,
                                    $description,
                                    $location,
                                    $contactNumber,
                                    $imagePath,
                                    $status
                                );

                                $stmt->execute();
                                $stmt->close();

                                header("Location: report-animal.php?success=1");
                                exit;

                            } catch (Throwable $e) {

                                // Remove uploaded image if database insert fails
                                if (file_exists($destination)) {
                                    unlink($destination);
                                }

                                $error = "Unable to submit your report. Please try again.";
                            }
                        }
                    }
                }
            }
        }
    }
}

if (isset($_GET['success'])) {
    $success = "Your rescue report has been submitted successfully!";
}
?>

<!DOCTYPE html>
<html lang="en">

<head>

<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">

<title>Report a Rescue | PetCare Connect</title>

<link rel="stylesheet"
href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">

<link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;500;600;700;800&display=swap" rel="stylesheet">

<style>

* {
    margin: 0;
    padding: 0;
    box-sizing: border-box;
    font-family: 'Poppins', sans-serif;
}

body {
    background: #f7f8f5;
    color: #253b3b;
}

a {
    text-decoration: none;
}

.navbar {
    background: #173e3c;
    padding: 18px 7%;
    display: flex;
    justify-content: space-between;
    align-items: center;
}

.logo {
    color: white;
    font-size: 21px;
    font-weight: 700;
}

.logo i {
    color: #f6b879;
    margin-right: 8px;
}

.navbar a.back {
    color: white;
    font-size: 13px;
}

.navbar a.back:hover {
    color: #f6b879;
}

.container {
    max-width: 950px;
    margin: 45px auto;
    padding: 0 20px;
}

.page-heading {
    text-align: center;
    margin-bottom: 30px;
}

.page-heading .icon {
    width: 65px;
    height: 65px;
    margin: 0 auto 15px;
    display: grid;
    place-items: center;
    background: #e0f1e7;
    color: #33825d;
    border-radius: 18px;
    font-size: 27px;
}

.page-heading h1 {
    font-size: 27px;
    margin-bottom: 8px;
}

.page-heading p {
    color: #89958f;
    font-size: 13px;
}

.form-card {
    background: white;
    padding: 35px;
    border-radius: 20px;
    box-shadow: 0 8px 30px rgba(23,62,60,0.08);
    border: 1px solid #e6eee8;
}

.form-card h2 {
    font-size: 18px;
    margin-bottom: 8px;
    color: #244b43;
}

.form-description {
    color: #89958f;
    font-size: 12px;
    margin-bottom: 25px;
}

.form-grid {
    display: grid;
    grid-template-columns: 1fr 1fr;
    gap: 20px;
}

.form-group {
    margin-bottom: 20px;
}

.full-width {
    grid-column: 1 / -1;
}

label {
    display: block;
    font-size: 12px;
    font-weight: 600;
    color: #38574c;
    margin-bottom: 9px;
}

input,
select,
textarea {
    width: 100%;
    padding: 13px 14px;
    border: 1px solid #dce7df;
    border-radius: 10px;
    background: #fbfdfb;
    color: #344d43;
    outline: none;
    font-size: 12px;
}

input:focus,
select:focus,
textarea:focus {
    border-color: #39816c;
    box-shadow: 0 0 0 3px rgba(57,129,108,0.10);
}

textarea {
    resize: vertical;
    min-height: 125px;
}

input[type="file"] {
    padding: 12px;
    background: #f6faf7;
}

.help-text {
    font-size: 10px;
    color: #89958f;
    margin-top: 7px;
}

.submit-btn {
    width: 100%;
    padding: 14px;
    background: #28715a;
    color: white;
    border: none;
    border-radius: 10px;
    font-size: 13px;
    font-weight: 700;
    cursor: pointer;
    transition: 0.3s;
}

.submit-btn:hover {
    background: #174c48;
    transform: translateY(-2px);
}

.notice {
    padding: 14px 17px;
    border-radius: 10px;
    font-size: 12px;
    margin-bottom: 22px;
    line-height: 1.7;
}

.success {
    background: #e0f1e7;
    color: #28734f;
}

.error {
    background: #fde8e8;
    color: #bd4141;
}

.success a {
    color: #28734f;
    font-weight: 700;
    text-decoration: underline;
}

.footer-note {
    text-align: center;
    margin-top: 22px;
    color: #89958f;
    font-size: 11px;
}

@media(max-width: 650px) {
    .form-grid {
        grid-template-columns: 1fr;
    }

    .form-card {
        padding: 22px;
    }

    .page-heading h1 {
        font-size: 22px;
    }

    .navbar {
        padding: 16px 5%;
    }

    .logo {
        font-size: 17px;
    }
}

</style>

</head>

<body>

<nav class="navbar">

    <div class="logo">
        <i class="fa-solid fa-paw"></i>
        PetCare Connect
    </div>

    <a href="dashboard.php" class="back">
        <i class="fa-solid fa-arrow-left"></i>
        Back to Dashboard
    </a>

</nav>

<div class="container">

    <div class="page-heading">

        <div class="icon">
            <i class="fa-solid fa-hand-holding-heart"></i>
        </div>

        <h1>Report a Rescue</h1>

        <p>Help us protect animals that need care, safety and love.</p>

    </div>

    <div class="form-card">

        <h2>Animal Rescue Information</h2>

        <p class="form-description">
            Please provide accurate details so our team can respond.
        </p>

        <?php if ($success): ?>

            <div class="notice success">

                <i class="fa-solid fa-circle-check"></i>

                <?php echo h($success); ?>

                <br><br>

                <a href="dashboard.php">
                    Return to Dashboard
                </a>

            </div>

        <?php endif; ?>

        <?php if ($error): ?>

            <div class="notice error">
                <i class="fa-solid fa-circle-exclamation"></i>
                <?php echo h($error); ?>
            </div>

        <?php endif; ?>

        <form method="POST"
              action="report-animal.php"
              enctype="multipart/form-data">

            <input type="hidden"
                   name="csrf_token"
                   value="<?php echo h($_SESSION['csrf_token']); ?>">

            <div class="form-grid">

                <div class="form-group">

                    <label for="animal_type">
                        <i class="fa-solid fa-paw"></i>
                        Animal Type *
                    </label>

                    <select name="animal_type" id="animal_type" required>

                        <option value="">Select Animal Type</option>

                        <option value="Dog" <?php echo $animalType === 'Dog' ? 'selected' : ''; ?>>
                            Dog
                        </option>

                        <option value="Cat" <?php echo $animalType === 'Cat' ? 'selected' : ''; ?>>
                            Cat
                        </option>

                        <option value="Bird" <?php echo $animalType === 'Bird' ? 'selected' : ''; ?>>
                            Bird
                        </option>

                        <option value="Other" <?php echo $animalType === 'Other' ? 'selected' : ''; ?>>
                            Other
                        </option>

                    </select>

                </div>


                <div class="form-group">

                    <label for="contact_number">
                        <i class="fa-solid fa-phone"></i>
                        Contact Number *
                    </label>

                    <input
                        type="tel"
                        name="contact_number"
                        id="contact_number"
                        placeholder="Enter your phone number"
                        value="<?php echo h($contactNumber); ?>"
                        maxlength="20"
                        required>

                </div>


                <div class="form-group full-width">

                    <label for="location">
                        <i class="fa-solid fa-location-dot"></i>
                        Animal Location *
                    </label>

                    <input
                        type="text"
                        name="location"
                        id="location"
                        placeholder="Enter where the animal was found"
                        value="<?php echo h($location); ?>"
                        maxlength="255"
                        required>

                </div>


                <div class="form-group full-width">

                    <label for="description">
                        <i class="fa-solid fa-align-left"></i>
                        Rescue Description *
                    </label>

                    <textarea
                        name="description"
                        id="description"
                        placeholder="Describe the animal's condition, situation and any other important details..."
                        required><?php echo h($description); ?></textarea>

                </div>


                <div class="form-group full-width">

                    <label for="animal_image">
                        <i class="fa-solid fa-camera"></i>
                        Upload Animal Image *
                    </label>

                    <input
                        type="file"
                        name="animal_image"
                        id="animal_image"
                        accept="image/jpeg,image/png,image/webp"
                        required>

                    <p class="help-text">
                        Accepted formats: JPG, PNG, WEBP. Maximum size: 5MB.
                    </p>

                </div>

            </div>

            <button type="submit" class="submit-btn">
                <i class="fa-solid fa-paper-plane"></i>
                Submit Rescue Report
            </button>

        </form>

    </div>

    <div class="footer-note">
        Thank you for helping animals in need. Every report matters! 🐾
    </div>

</div>

</body>
</html>
