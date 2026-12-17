
<?php
session_start();

require_once __DIR__ . '/config/db.php';

// Only logged-in users can submit pets
if (!isset($_SESSION['user_id'])) {
    header("Location: login.php");
    exit;
}

// Admins should use the existing Add Pet page
$userRole = $_SESSION['user_role'] ?? 'adopter';

if ($userRole === 'admin') {
    header("Location: add-pet.php");
    exit;
}

$userId = (int) $_SESSION['user_id'];

function h($value) {
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

// CSRF token
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

$errors = [];

$petName = '';
$animalType = '';
$breed = '';
$age = '';
$gender = '';
$description = '';
$location = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    // Check CSRF token
    if (
        !isset($_POST['csrf_token']) ||
        !hash_equals($_SESSION['csrf_token'], $_POST['csrf_token'])
    ) {
        $errors[] = "Invalid form submission. Please try again.";
    }

    // Get form values
    $petName = trim($_POST['pet_name'] ?? '');
    $animalType = trim($_POST['animal_type'] ?? '');
    $breed = trim($_POST['breed'] ?? '');
    $age = trim($_POST['age'] ?? '');
    $gender = trim($_POST['gender'] ?? '');
    $description = trim($_POST['description'] ?? '');
    $location = trim($_POST['location'] ?? '');

    // Validate required fields
    if ($petName === '') {
        $errors[] = "Please enter the pet name.";
    }

    if (!in_array($animalType, ['Dog', 'Cat', 'Bird', 'Other'], true)) {
        $errors[] = "Please select a valid animal type.";
    }

    if ($breed === '') {
        $errors[] = "Please enter the breed.";
    }

    if ($age === '') {
        $errors[] = "Please enter the pet age.";
    }

    if (!in_array($gender, ['Male', 'Female', 'Unknown'], true)) {
        $errors[] = "Please select a valid gender.";
    }

    if ($description === '') {
        $errors[] = "Please enter a description.";
    }

    if ($location === '') {
        $errors[] = "Please enter the location.";
    }

    // Validate image upload
    if (
        !isset($_FILES['pet_image']) ||
        $_FILES['pet_image']['error'] === UPLOAD_ERR_NO_FILE
    ) {
        $errors[] = "Please upload a pet photo.";
    } elseif ($_FILES['pet_image']['error'] !== UPLOAD_ERR_OK) {
        $errors[] = "There was an error uploading the photo.";
    } else {

        $image = $_FILES['pet_image'];

        if ($image['size'] > 5 * 1024 * 1024) {
            $errors[] = "Image size must be less than 5MB.";
        }

        $imageInfo = @getimagesize($image['tmp_name']);

        $allowedMimeTypes = [
            'image/jpeg' => 'jpg',
            'image/png'  => 'png',
            'image/webp' => 'webp'
        ];

        if (
            !$imageInfo ||
            !isset($allowedMimeTypes[$imageInfo['mime']])
        ) {
            $errors[] = "Only JPG, PNG and WEBP images are allowed.";
        }
    }

    // Save pet details if there are no errors
    if (empty($errors)) {

        $uploadDirectory = __DIR__ . '/assets/images/pets/';

        // Create folder if it does not exist
        if (!is_dir($uploadDirectory)) {
            mkdir($uploadDirectory, 0755, true);
        }

        $extension = $allowedMimeTypes[$imageInfo['mime']];
        $imageName = bin2hex(random_bytes(16)) . '.' . $extension;

        $imagePath = $uploadDirectory . $imageName;

        if (move_uploaded_file($image['tmp_name'], $imagePath)) {

            $relativeImagePath = 'assets/images/pets/' . $imageName;

            $status = 'available';
            $approvalStatus = 'pending';

            $sql = "INSERT INTO pets
                    (
                        pet_name,
                        animal_type,
                        breed,
                        age,
                        gender,
                        description,
                        location,
                        image,
                        status,
                        added_by,
                        approval_status
                    )
                    VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)";

            $stmt = $conn->prepare($sql);

            if ($stmt) {

                $stmt->bind_param(
                    "sssssssssis",
                    $petName,
                    $animalType,
                    $breed,
                    $age,
                    $gender,
                    $description,
                    $location,
                    $relativeImagePath,
                    $status,
                    $userId,
                    $approvalStatus
                );

                if ($stmt->execute()) {

                    $stmt->close();

                    // New CSRF token after successful submission
                    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));

                    header("Location: dashboard.php?pet_submitted=1");
                    exit;

                } else {

                    $errors[] = "Unable to save pet details. Please try again.";

                    $stmt->close();

                    if (file_exists($imagePath)) {
                        unlink($imagePath);
                    }
                }

            } else {

                $errors[] = "Database error. Please try again.";

                if (file_exists($imagePath)) {
                    unlink($imagePath);
                }
            }

        } else {
            $errors[] = "Unable to upload the pet photo. Please try again.";
        }
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Submit a Pet | PetCare Connect</title>

    <link rel="stylesheet" href="assets/css/style.css">

    <link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700;800&family=Nunito:wght@400;600;700;800;900&display=swap" rel="stylesheet">

    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">

    <style>

        /* PAGE BACKGROUND */

        body {
            background: #f4f7f4;
            font-family: 'DM Sans', sans-serif;
            margin: 0;
        }

        /* NAVBAR */

        .submit-navbar {
            background: #ffffff;
            min-height: 64px;
            padding: 0 7%;
            display: flex;
            align-items: center;
            justify-content: space-between;
            box-shadow: 0 2px 12px rgba(0,0,0,0.04);
        }

        .submit-navbar .logo {
            text-decoration: none;
            color: #174c43;
            font-size: 21px;
            font-weight: 900;
        }

        .submit-navbar .logo i {
            color: #dba45d;
            margin-right: 6px;
        }

        .submit-nav-links {
            display: flex;
            align-items: center;
            gap: 25px;
        }

        .submit-nav-links a {
            color: #68736f;
            text-decoration: none;
            font-size: 13px;
            font-weight: 600;
            transition: 0.3s;
        }

        .submit-nav-links a:hover {
            color: #267765;
        }

        .submit-nav-buttons {
            display: flex;
            align-items: center;
            gap: 12px;
        }

        .submit-dashboard-btn,
        .submit-logout-btn {
            text-decoration: none;
            padding: 10px 16px;
            border-radius: 8px;
            font-size: 12px;
            font-weight: 700;
        }

        .submit-dashboard-btn {
            color: #315c50;
        }

        .submit-logout-btn {
            background: #174c43;
            color: #ffffff;
        }

        .submit-logout-btn:hover {
            background: #267765;
        }

        /* PAGE TITLE */

        .submit-page-banner {
            background: linear-gradient(110deg, #174f48, #388477);
            padding: 39px 20px;
            text-align: center;
            color: #ffffff;
        }

        .submit-page-banner h1 {
            margin: 0 0 10px;
            font-size: 28px;
            font-weight: 900;
            color: #ffffff;
        }

        .submit-page-banner h1 span {
            color: #f4bd7d;
        }

        .submit-page-banner p {
            margin: 0;
            font-size: 13px;
            color: #e4f0eb;
        }

        /* FORM SECTION */

        .submit-pet-section {
            padding: 35px 20px 65px;
            min-height: 70vh;
            background: #f4f7f4;
        }

        .submit-pet-container {
            max-width: 685px;
            margin: auto;
            background: #ffffff;
            padding: 30px;
            border-radius: 17px;
            box-shadow: 0 8px 28px rgba(28, 75, 62, 0.08);
        }

        .submit-pet-heading {
            margin-bottom: 22px;
        }

        .submit-pet-heading h2 {
            margin: 0 0 7px;
            color: #174c43;
            font-size: 20px;
            font-weight: 900;
        }

        .submit-pet-heading h2 i {
            margin-right: 5px;
        }

        .submit-pet-heading p {
            margin: 0;
            color: #87918c;
            font-size: 12px;
        }

        /* APPROVAL NOTE */

        .approval-note {
            background: #fff8ed;
            border-left: 4px solid #e5a34c;
            padding: 12px 14px;
            margin-bottom: 22px;
            border-radius: 5px;
            color: #75552b;
            font-size: 12px;
            line-height: 1.6;
        }

        .approval-note i {
            margin-right: 5px;
        }

        /* ERROR MESSAGE */

        .pet-error {
            background: #fff0f0;
            color: #b42318;
            padding: 13px 16px;
            border-radius: 8px;
            margin-bottom: 20px;
            font-size: 13px;
        }

        .pet-error ul {
            margin: 8px 0 0 20px;
        }

        /* FORM FIELDS */

        .pet-form-group {
            margin-bottom: 20px;
            min-width: 0;
        }

        .pet-form-group label {
            display: block;
            margin-bottom: 8px;
            font-size: 12px;
            font-weight: 800;
            color: #38574f;
        }

        .pet-form-group input,
        .pet-form-group select,
        .pet-form-group textarea {
            width: 100%;
            padding: 12px 13px;
            border: 1px solid #dce4df;
            border-radius: 9px;
            font-family: 'DM Sans', sans-serif;
            font-size: 12px;
            color: #45564f;
            outline: none;
            background: #fcfdfc;
            box-sizing: border-box;
            transition: 0.25s;
        }

        .pet-form-group input,
        .pet-form-group select {
            height: 42px;
        }

        .pet-form-group input:focus,
        .pet-form-group select:focus,
        .pet-form-group textarea:focus {
            border-color: #39816c;
            box-shadow: 0 0 0 3px rgba(57,129,108,0.09);
            background: #ffffff;
        }

        .pet-form-group textarea {
            min-height: 95px;
            resize: vertical;
        }

        .pet-form-row {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 17px;
        }

        .pet-form-group input[type="file"] {
            height: auto;
            padding: 11px;
            background: #fcfdfc;
        }

        .pet-form-note {
            font-size: 11px;
            color: #929b96;
            margin-top: 7px;
        }

        /* SUBMIT BUTTON */

        .pet-submit-btn {
            width: 100%;
            border: none;
            padding: 14px;
            border-radius: 8px;
            background: linear-gradient(110deg, #287567, #398d7c);
            color: white;
            font-size: 14px;
            font-weight: 800;
            cursor: pointer;
            font-family: 'DM Sans', sans-serif;
            transition: 0.3s;
        }

        .pet-submit-btn:hover {
            background: linear-gradient(110deg, #1d5e53, #287567);
            transform: translateY(-2px);
            box-shadow: 0 6px 15px rgba(39,117,103,0.2);
        }

        .pet-submit-btn i {
            margin-right: 8px;
        }

        /* RESPONSIVE */

        @media (max-width: 750px) {

            .submit-navbar {
                padding: 14px 5%;
                flex-wrap: wrap;
                gap: 12px;
            }

            .submit-nav-links {
                order: 3;
                width: 100%;
                justify-content: center;
                gap: 18px;
            }

            .submit-nav-buttons {
                gap: 5px;
            }

            .submit-dashboard-btn,
            .submit-logout-btn {
                padding: 8px 10px;
                font-size: 11px;
            }

            .submit-page-banner {
                padding: 30px 15px;
            }

            .submit-page-banner h1 {
                font-size: 24px;
            }
        }

        @media (max-width: 550px) {

            .submit-pet-container {
                padding: 23px 18px;
            }

            .pet-form-row {
                grid-template-columns: 1fr;
                gap: 0;
            }

            .submit-nav-links {
                gap: 12px;
            }

            .submit-nav-links a {
                font-size: 11px;
            }

            .submit-navbar .logo {
                font-size: 18px;
            }

            .submit-page-banner h1 {
                font-size: 22px;
            }
        }

    </style>
</head>

<body>

<!-- NAVBAR -->

<header class="submit-navbar">

    <a href="index.php" class="logo">
        <i class="fa-solid fa-paw"></i>
        PetCare Connect
    </a>

    <nav class="submit-nav-links">
        <a href="dashboard.php">Dashboard</a>
        <a href="index.php">Home</a>
        <a href="pets.php">Find Pets</a>
    </nav>

    <div class="submit-nav-buttons">

        <a href="logout.php" class="submit-logout-btn">
            <i class="fa-solid fa-right-from-bracket"></i>
            Logout
        </a>

    </div>

</header>


<!-- PAGE TITLE -->

<section class="submit-page-banner">

    <h1>
        Submit a New <span>Pet</span>
        <i class="fa-solid fa-paw"></i>
    </h1>

    <p>
        Share a lovely animal with PetCare Connect and help them find a caring forever home.
    </p>

</section>


<!-- SUBMIT PET FORM -->

<section class="submit-pet-section">

    <div class="submit-pet-container">

        <div class="submit-pet-heading">

            <h2>
                <i class="fa-solid fa-paw"></i>
                Pet Information
            </h2>

            <p>
                Enter the details below to submit a pet for approval.
            </p>

        </div>

        <div class="approval-note">
            <i class="fa-solid fa-circle-info"></i>
            Your pet submission will be reviewed by an admin.
            It will appear on the website after approval.
        </div>

        <?php if (!empty($errors)): ?>

            <div class="pet-error">
                <strong>Please check the following:</strong>

                <ul>
                    <?php foreach ($errors as $error): ?>
                        <li><?php echo h($error); ?></li>
                    <?php endforeach; ?>
                </ul>
            </div>

        <?php endif; ?>


        <form method="POST" enctype="multipart/form-data">

            <input
                type="hidden"
                name="csrf_token"
                value="<?php echo h($_SESSION['csrf_token']); ?>"
            >

            <div class="pet-form-group">
                <label for="pet_name">Pet Name *</label>

                <input
                    type="text"
                    id="pet_name"
                    name="pet_name"
                    placeholder="Enter pet name"
                    value="<?php echo h($petName); ?>"
                    required
                >
            </div>


            <div class="pet-form-row">

                <div class="pet-form-group">
                    <label for="animal_type">Animal Type *</label>

                    <select id="animal_type" name="animal_type" required>
                        <option value="">Select animal type</option>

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


                <div class="pet-form-group">
                    <label for="breed">Breed *</label>

                    <input
                        type="text"
                        id="breed"
                        name="breed"
                        placeholder="Example: Golden Retriever"
                        value="<?php echo h($breed); ?>"
                        required
                    >
                </div>

            </div>


            <div class="pet-form-row">

                <div class="pet-form-group">
                    <label for="age">Age *</label>

                    <input
                        type="text"
                        id="age"
                        name="age"
                        placeholder="Example: 2 Years"
                        value="<?php echo h($age); ?>"
                        required
                    >
                </div>


                <div class="pet-form-group">
                    <label for="gender">Gender *</label>

                    <select id="gender" name="gender" required>
                        <option value="">Select gender</option>

                        <option value="Male" <?php echo $gender === 'Male' ? 'selected' : ''; ?>>
                            Male
                        </option>

                        <option value="Female" <?php echo $gender === 'Female' ? 'selected' : ''; ?>>
                            Female
                        </option>

                        <option value="Unknown" <?php echo $gender === 'Unknown' ? 'selected' : ''; ?>>
                            Unknown
                        </option>
                    </select>
                </div>

            </div>


            <div class="pet-form-row">

                <div class="pet-form-group">
                    <label for="location">Location *</label>

                    <input
                        type="text"
                        id="location"
                        name="location"
                        placeholder="Example: Colombo"
                        value="<?php echo h($location); ?>"
                        required
                    >
                </div>

                <div class="pet-form-group">
                    <label for="pet_image">Upload Pet Photo *</label>

                    <input
                        type="file"
                        id="pet_image"
                        name="pet_image"
                        accept="image/jpeg,image/png,image/webp"
                        required
                    >

                    <p class="pet-form-note">
                        JPG, PNG, WEBP. Maximum 5MB.
                    </p>
                </div>

            </div>


            <div class="pet-form-group">
                <label for="description">Pet Description *</label>

                <textarea
                    id="description"
                    name="description"
                    placeholder="Write a few details about this pet..."
                    required
                ><?php echo h($description); ?></textarea>
            </div>


            <button type="submit" class="pet-submit-btn">
                <i class="fa-solid fa-paper-plane"></i>
                Submit Pet for Approval
            </button>

        </form>

    </div>

</section>


<script src="assets/js/script.js"></script>

</body>
</html>
