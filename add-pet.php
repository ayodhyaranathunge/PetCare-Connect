
<?php
session_start();

require_once __DIR__ . '/config/db.php';

// Only admin can access this page
if (!isset($_SESSION['user_id'])) {
    header("Location: login.php");
    exit;
}

if (($_SESSION['user_role'] ?? '') !== 'admin') {
    http_response_code(403);
    die("Access Denied! Only administrators can add pets.");
}

// CSRF protection
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

$message = '';
$messageType = '';

$petName = '';
$animalType = '';
$breed = '';
$age = '';
$gender = 'Unknown';
$description = '';
$location = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $petName = trim($_POST['pet_name'] ?? '');
    $animalType = trim($_POST['animal_type'] ?? '');
    $breed = trim($_POST['breed'] ?? '');
    $age = trim($_POST['age'] ?? '');
    $gender = trim($_POST['gender'] ?? 'Unknown');
    $description = trim($_POST['description'] ?? '');
    $location = trim($_POST['location'] ?? '');

    $allowedTypes = ['Dog', 'Cat', 'Bird', 'Other'];
    $allowedGenders = ['Male', 'Female', 'Unknown'];

    if (!hash_equals($_SESSION['csrf_token'], $_POST['csrf_token'] ?? '')) {
        $message = "Invalid request. Please refresh the page and try again.";
        $messageType = 'error';

    } elseif ($petName === '' || !in_array($animalType, $allowedTypes, true)) {
        $message = "Please enter a pet name and select a valid animal type.";
        $messageType = 'error';

    } elseif (!in_array($gender, $allowedGenders, true)) {
        $message = "Please select a valid gender.";
        $messageType = 'error';

    } else {

        $imagePath = '';

        // Image upload
        if (isset($_FILES['pet_image']) &&
            $_FILES['pet_image']['error'] !== UPLOAD_ERR_NO_FILE) {

            if ($_FILES['pet_image']['error'] !== UPLOAD_ERR_OK) {
                $message = "Image upload failed. Please try again.";
                $messageType = 'error';

            } elseif ($_FILES['pet_image']['size'] > 5 * 1024 * 1024) {
                $message = "Image must be smaller than 5 MB.";
                $messageType = 'error';

            } else {

                $allowedMimeTypes = [
                    'image/jpeg' => 'jpg',
                    'image/png'  => 'png',
                    'image/webp' => 'webp'
                ];

                $fileInfo = new finfo(FILEINFO_MIME_TYPE);
                $mimeType = $fileInfo->file($_FILES['pet_image']['tmp_name']);

                if (!isset($allowedMimeTypes[$mimeType])) {
                    $message = "Only JPG, PNG and WEBP images are allowed.";
                    $messageType = 'error';

                } else {

                    $uploadDirectory = __DIR__ . '/assets/images/pets/';

                    if (!is_dir($uploadDirectory)) {
                        mkdir($uploadDirectory, 0755, true);
                    }

                    $fileName = bin2hex(random_bytes(16)) . '.' .
                                $allowedMimeTypes[$mimeType];

                    $destination = $uploadDirectory . $fileName;

                    if (move_uploaded_file($_FILES['pet_image']['tmp_name'], $destination)) {
                        $imagePath = 'assets/images/pets/' . $fileName;
                    } else {
                        $message = "Could not save the uploaded image.";
                        $messageType = 'error';
                    }
                }
            }
        }

        if ($messageType !== 'error') {

            $status = 'available';
            $addedBy = (int)$_SESSION['user_id'];

            $stmt = $conn->prepare(
                "INSERT INTO pets
                (pet_name, animal_type, breed, age, gender,
                 description, location, image, status, added_by)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)"
            );

            if ($stmt) {

                $stmt->bind_param(
                    "sssssssssi",
                    $petName,
                    $animalType,
                    $breed,
                    $age,
                    $gender,
                    $description,
                    $location,
                    $imagePath,
                    $status,
                    $addedBy
                );

                if ($stmt->execute()) {

                    $stmt->close();

                    header("Location: add-pet.php?success=1");
                    exit;

                } else {

                    if ($imagePath !== '' && file_exists(__DIR__ . '/' . $imagePath)) {
                        unlink(__DIR__ . '/' . $imagePath);
                    }

                    $message = "Could not add the pet. Please try again.";
                    $messageType = 'error';
                    $stmt->close();
                }

            } else {
                $message = "Database error. Please try again.";
                $messageType = 'error';
            }
        }
    }
}

if (isset($_GET['success'])) {
    $message = "Pet added successfully! You can view it on the Find Pets page.";
    $messageType = 'success';

    $petName = '';
    $animalType = '';
    $breed = '';
    $age = '';
    $gender = 'Unknown';
    $description = '';
    $location = '';
}

function e($value) {
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}
?>

<!DOCTYPE html>
<html lang="en">

<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">

<title>Add New Pet | PetCare Connect</title>

<link rel="stylesheet"
href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">

<link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;500;600;700;800&display=swap"
rel="stylesheet">

<style>
* {
    margin: 0;
    padding: 0;
    box-sizing: border-box;
    font-family: 'Poppins', sans-serif;
}

body {
    background: #f5f8f5;
    color: #253b3b;
}

a {
    text-decoration: none;
    color: inherit;
}

.navbar {
    background: white;
    padding: 18px 7%;
    display: flex;
    justify-content: space-between;
    align-items: center;
    box-shadow: 0 3px 15px rgba(0,0,0,0.05);
}

.logo {
    font-size: 22px;
    font-weight: 800;
    color: #173e3c;
}

.logo i {
    color: #e9a45f;
    margin-right: 7px;
}

.nav-links {
    display: flex;
    gap: 25px;
}

.nav-links a {
    font-size: 13px;
    color: #60746c;
}

.nav-links a:hover {
    color: #d99553;
}

.nav-btn {
    padding: 10px 17px;
    background: #173e3c;
    color: white;
    border-radius: 9px;
    font-size: 12px;
    font-weight: 600;
}

.hero {
    background: linear-gradient(110deg, #174c48, #36776b);
    color: white;
    text-align: center;
    padding: 45px 20px;
}

.hero span {
    color: #ffc58c;
}

.hero h1 {
    font-size: 30px;
    margin-bottom: 10px;
}

.hero p {
    font-size: 13px;
    color: #e0efeb;
    line-height: 1.8;
}

.container {
    max-width: 850px;
    margin: 40px auto;
    padding: 0 20px;
}

.form-card {
    background: white;
    padding: 35px;
    border-radius: 20px;
    box-shadow: 0 8px 28px rgba(23,62,60,0.08);
    border: 1px solid #e8eee9;
}

.form-heading {
    margin-bottom: 27px;
}

.form-heading h2 {
    color: #214b42;
    font-size: 21px;
    margin-bottom: 7px;
}

.form-heading p {
    font-size: 12px;
    color: #89958f;
}

.form-grid {
    display: grid;
    grid-template-columns: 1fr 1fr;
    gap: 20px;
}

.form-group {
    margin-bottom: 20px;
}

.form-group.full {
    grid-column: 1 / -1;
}

label {
    display: block;
    font-size: 12px;
    font-weight: 600;
    color: #405e55;
    margin-bottom: 9px;
}

.required {
    color: #d56c6c;
}

input, select, textarea {
    width: 100%;
    padding: 13px 14px;
    border: 1px solid #dce7df;
    border-radius: 10px;
    outline: none;
    background: #fbfdfb;
    color: #405e55;
    font-size: 12px;
}

input:focus, select:focus, textarea:focus {
    border-color: #36776b;
    box-shadow: 0 0 0 3px rgba(54,119,107,0.08);
}

textarea {
    min-height: 115px;
    resize: vertical;
}

input[type="file"] {
    background: #f6faf7;
    padding: 12px;
}

.help-text {
    font-size: 10px;
    color: #98a49d;
    margin-top: 7px;
}

.message {
    padding: 14px 17px;
    border-radius: 10px;
    margin-bottom: 22px;
    font-size: 12px;
    line-height: 1.7;
}

.message.success {
    background: #e4f4e9;
    color: #28714e;
    border: 1px solid #c8e8d2;
}

.message.error {
    background: #fff0ee;
    color: #bd4e4e;
    border: 1px solid #f4d2cd;
}

.form-actions {
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 12px;
    margin-top: 10px;
}

.cancel-btn {
    padding: 13px 22px;
    background: #f0f3f0;
    color: #60746c;
    border-radius: 10px;
    font-size: 12px;
    font-weight: 600;
}

.submit-btn {
    border: none;
    padding: 13px 25px;
    background: #173e3c;
    color: white;
    border-radius: 10px;
    cursor: pointer;
    font-size: 12px;
    font-weight: 700;
    transition: 0.3s;
}

.submit-btn:hover {
    background: #36776b;
    transform: translateY(-2px);
}

footer {
    background: #173e3c;
    color: #c5d8d1;
    text-align: center;
    padding: 22px;
    margin-top: 50px;
    font-size: 11px;
}

footer i {
    color: #f6b879;
}

@media(max-width: 650px) {
    .navbar {
        flex-wrap: wrap;
        gap: 15px;
    }

    .nav-links {
        order: 3;
        width: 100%;
        justify-content: center;
        flex-wrap: wrap;
    }

    .form-card {
        padding: 23px 18px;
    }

    .form-grid {
        grid-template-columns: 1fr;
        gap: 0;
    }

    .form-group.full {
        grid-column: auto;
    }

    .hero h1 {
        font-size: 24px;
    }
}
</style>
</head>

<body>

<header class="navbar">

    <a href="index.php" class="logo">
        <i class="fa-solid fa-paw"></i>
        PetCare Connect
    </a>

    <nav class="nav-links">
        <a href="dashboard.php">Dashboard</a>
        <a href="index.php">Home</a>
        <a href="pets.php">Find Pets</a>
    </nav>

    <a href="logout.php" class="nav-btn">
        <i class="fa-solid fa-right-from-bracket"></i>
        Logout
    </a>

</header>


<section class="hero">

    <h1>Add a New <span>Pet 🐾</span></h1>

    <p>
        Add a lovely animal to PetCare Connect
        and help them find a caring forever home.
    </p>

</section>


<main class="container">

    <div class="form-card">

        <div class="form-heading">
            <h2><i class="fa-solid fa-paw"></i> Pet Information</h2>
            <p>Enter the details below to add a pet to the adoption list.</p>
        </div>


        <?php if ($message !== ''): ?>

            <div class="message <?php echo e($messageType); ?>">
                <i class="fa-solid <?php echo $messageType === 'success' ? 'fa-circle-check' : 'fa-circle-exclamation'; ?>"></i>
                <?php echo e($message); ?>
            </div>

        <?php endif; ?>


        <form action="add-pet.php" method="POST" enctype="multipart/form-data">

            <input type="hidden" name="csrf_token"
            value="<?php echo e($_SESSION['csrf_token']); ?>">

            <div class="form-grid">

                <div class="form-group">
                    <label>Pet Name <span class="required">*</span></label>
                    <input
                        type="text"
                        name="pet_name"
                        placeholder="Enter pet name"
                        maxlength="100"
                        value="<?php echo e($petName); ?>"
                        required
                    >
                </div>


                <div class="form-group">
                    <label>Animal Type <span class="required">*</span></label>

                    <select name="animal_type" required>
                        <option value="">Select animal type</option>

                        <option value="Dog" <?php echo $animalType === 'Dog' ? 'selected' : ''; ?>>Dog</option>
                        <option value="Cat" <?php echo $animalType === 'Cat' ? 'selected' : ''; ?>>Cat</option>
                        <option value="Bird" <?php echo $animalType === 'Bird' ? 'selected' : ''; ?>>Bird</option>
                        <option value="Other" <?php echo $animalType === 'Other' ? 'selected' : ''; ?>>Other</option>
                    </select>
                </div>


                <div class="form-group">
                    <label>Breed</label>
                    <input
                        type="text"
                        name="breed"
                        placeholder="Example: Golden Retriever"
                        maxlength="100"
                        value="<?php echo e($breed); ?>"
                    >
                </div>


                <div class="form-group">
                    <label>Age</label>
                    <input
                        type="text"
                        name="age"
                        placeholder="Example: 2 Years"
                        maxlength="50"
                        value="<?php echo e($age); ?>"
                    >
                </div>


                <div class="form-group">
                    <label>Gender</label>

                    <select name="gender">
                        <option value="Unknown" <?php echo $gender === 'Unknown' ? 'selected' : ''; ?>>Unknown</option>
                        <option value="Male" <?php echo $gender === 'Male' ? 'selected' : ''; ?>>Male</option>
                        <option value="Female" <?php echo $gender === 'Female' ? 'selected' : ''; ?>>Female</option>
                    </select>
                </div>


                <div class="form-group">
                    <label>Location</label>
                    <input
                        type="text"
                        name="location"
                        placeholder="Example: Colombo"
                        maxlength="150"
                        value="<?php echo e($location); ?>"
                    >
                </div>


                <div class="form-group full">
                    <label>Pet Description</label>

                    <textarea
                        name="description"
                        placeholder="Write a few details about this pet..."
                    ><?php echo e($description); ?></textarea>
                </div>


                <div class="form-group full">
                    <label>Pet Image</label>

                    <input
                        type="file"
                        name="pet_image"
                        accept=".jpg,.jpeg,.png,.webp,image/jpeg,image/png,image/webp"
                    >

                    <p class="help-text">
                        Accepted formats: JPG, PNG, WEBP. Maximum size: 5 MB.
                    </p>
                </div>

            </div>


            <div class="form-actions">

                <a href="dashboard.php" class="cancel-btn">
                    <i class="fa-solid fa-arrow-left"></i>
                    Back to Dashboard
                </a>

                <button type="submit" class="submit-btn">
                    <i class="fa-solid fa-plus"></i>
                    Add Pet
                </button>

            </div>

        </form>

    </div>

</main>


<footer>
    © 2026 PetCare Connect. Made with
    <i class="fa-solid fa-heart"></i> for animals.
</footer>

</body>
</html>
