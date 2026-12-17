
<?php
session_start();

require_once __DIR__ . '/config/db.php';

if (!isset($_SESSION['user_id'])) {
    header("Location: login.php");
    exit;
}

if (($_SESSION['user_role'] ?? '') !== 'admin') {
    die("Access Denied!");
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header("Location: dashboard.php");
    exit;
}

$petId = filter_input(INPUT_POST, 'pet_id', FILTER_VALIDATE_INT);

if (!$petId) {
    die("Invalid Pet ID");
}

$petName = trim($_POST['pet_name'] ?? '');
$animalType = trim($_POST['animal_type'] ?? '');
$breed = trim($_POST['breed'] ?? '');
$age = trim($_POST['age'] ?? '');
$gender = trim($_POST['gender'] ?? '');
$description = trim($_POST['description'] ?? '');
$location = trim($_POST['location'] ?? '');
$status = trim($_POST['status'] ?? '');

$allowedTypes = ['Dog', 'Cat', 'Other'];
$allowedGenders = ['Male', 'Female'];
$allowedStatuses = ['available', 'adopted'];

if (
    $petName === '' ||
    !in_array($animalType, $allowedTypes, true) ||
    !in_array($gender, $allowedGenders, true) ||
    !in_array($status, $allowedStatuses, true)
) {
    die("Please enter valid pet details.");
}

// Check existing pet
$stmt = $conn->prepare("SELECT image FROM pets WHERE id = ?");
$stmt->bind_param("i", $petId);
$stmt->execute();
$pet = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$pet) {
    die("Pet not found!");
}

$oldImage = $pet['image'];
$newImage = $oldImage;

// Upload new image if selected
if (isset($_FILES['image']) && $_FILES['image']['error'] !== UPLOAD_ERR_NO_FILE) {

    if ($_FILES['image']['error'] !== UPLOAD_ERR_OK) {
        die("Image upload failed.");
    }

    $allowedMimeTypes = [
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
        'image/webp' => 'webp'
    ];

    $fileInfo = new finfo(FILEINFO_MIME_TYPE);
    $mimeType = $fileInfo->file($_FILES['image']['tmp_name']);

    if (!isset($allowedMimeTypes[$mimeType])) {
        die("Only JPG, PNG and WEBP images are allowed.");
    }

    if ($_FILES['image']['size'] > 5 * 1024 * 1024) {
        die("Image must be smaller than 5MB.");
    }

    $uploadDir = __DIR__ . '/assets/images/pets/';

    if (!is_dir($uploadDir)) {
        mkdir($uploadDir, 0775, true);
    }

    $fileName = bin2hex(random_bytes(16)) . '.' . $allowedMimeTypes[$mimeType];

    if (!move_uploaded_file($_FILES['image']['tmp_name'], $uploadDir . $fileName)) {
        die("Unable to save uploaded image.");
    }

    $newImage = 'assets/images/pets/' . $fileName;
}

try {
    $stmt = $conn->prepare("
        UPDATE pets
        SET pet_name = ?, animal_type = ?, breed = ?, age = ?,
            gender = ?, description = ?, location = ?, image = ?, status = ?
        WHERE id = ?
    ");

    $stmt->bind_param(
        "sssssssssi",
        $petName,
        $animalType,
        $breed,
        $age,
        $gender,
        $description,
        $location,
        $newImage,
        $status,
        $petId
    );

    $stmt->execute();
    $stmt->close();

    // Remove old image only after successful update
    if ($newImage !== $oldImage && !empty($oldImage)) {
        $allowedFolder = realpath(__DIR__ . '/assets/images/pets');
        $oldPath = realpath(__DIR__ . '/' . $oldImage);

        if (
            $allowedFolder &&
            $oldPath &&
            strpos($oldPath, $allowedFolder . DIRECTORY_SEPARATOR) === 0 &&
            is_file($oldPath)
        ) {
            unlink($oldPath);
        }
    }

    header("Location: dashboard.php?updated=1#manage-pets");
    exit;

} catch (mysqli_sql_exception $e) {

    // Remove newly uploaded image if database update fails
    if ($newImage !== $oldImage) {
        $newPath = __DIR__ . '/' . $newImage;
        if (is_file($newPath)) {
            unlink($newPath);
        }
    }

    error_log("Pet update error: " . $e->getMessage());
    die("Unable to update pet. Please check the database and try again.");
}
?>
