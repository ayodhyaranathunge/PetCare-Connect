
<?php
session_start();

require_once __DIR__ . '/config/db.php';

// Check login
if (!isset($_SESSION['user_id'])) {
    header("Location: login.php");
    exit;
}

// Only admin can delete pets
if (($_SESSION['user_role'] ?? '') !== 'admin') {
    die("Access Denied! Only administrators can delete pets.");
}

// Only allow POST requests
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header("Location: dashboard.php");
    exit;
}

// Validate pet ID
$petId = filter_input(INPUT_POST, 'pet_id', FILTER_VALIDATE_INT);

if (!$petId) {
    header("Location: dashboard.php?error=invalid");
    exit;
}

try {
    // Get image path before deleting
    $stmt = $conn->prepare("SELECT image FROM pets WHERE id = ?");
    $stmt->bind_param("i", $petId);
    $stmt->execute();

    $result = $stmt->get_result();
    $pet = $result->fetch_assoc();
    $stmt->close();

    if (!$pet) {
        header("Location: dashboard.php?error=notfound");
        exit;
    }

    // Delete pet from database
    $delete = $conn->prepare("DELETE FROM pets WHERE id = ?");
    $delete->bind_param("i", $petId);
    $delete->execute();
    $delete->close();

    // Delete image file only if it is inside pets image folder
    if (!empty($pet['image'])) {
        $imagePath = __DIR__ . '/' . $pet['image'];
        $allowedFolder = realpath(__DIR__ . '/assets/images/pets');
        $realImagePath = realpath($imagePath);

        if (
            $allowedFolder &&
            $realImagePath &&
            strpos($realImagePath, $allowedFolder . DIRECTORY_SEPARATOR) === 0 &&
            is_file($realImagePath)
        ) {
            unlink($realImagePath);
        }
    }

    header("Location: dashboard.php?deleted=1#manage-pets");
    exit;

} catch (mysqli_sql_exception $e) {
    error_log("Pet deletion error: " . $e->getMessage());
    die("Unable to delete this pet. It may be linked to an adoption request.");
}
?>
