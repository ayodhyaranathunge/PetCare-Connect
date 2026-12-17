
<?php
session_start();

require_once __DIR__ . '/config/db.php';

// Only logged-in users can send messages
if (!isset($_SESSION['user_id'])) {
    header("Location: login.php");
    exit;
}

// Only POST requests
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header("Location: pets.php");
    exit;
}

// Validate CSRF token
$token = $_POST['csrf_token'] ?? '';

if (
    empty($_SESSION['contact_csrf_token']) ||
    !hash_equals($_SESSION['contact_csrf_token'], $token)
) {
    die("Invalid security token. Please go back and try again.");
}

// Get submitted values
$petId = filter_input(INPUT_POST, 'pet_id', FILTER_VALIDATE_INT);

$senderId = (int)$_SESSION['user_id'];

$subject = trim($_POST['subject'] ?? '');
$message = trim($_POST['message'] ?? '');
$contactNumber = trim($_POST['contact_number'] ?? '');

// Redirect if validation fails
function redirectWithError($petId) {
    if (!$petId || $petId <= 0) {
        header("Location: pets.php");
        exit;
    }

    header(
        "Location: pet-details.php?id=" .
        (int)$petId .
        "&contact=error#contact-owner"
    );
    exit;
}

// Validate input
if (
    !$petId ||
    $petId <= 0 ||
    $subject === '' ||
    $message === '' ||
    strlen($subject) > 255 ||
    strlen($message) > 5000 ||
    strlen($contactNumber) > 20
) {
    redirectWithError($petId);
}

// Get actual pet owner from database
$stmt = $conn->prepare(
    "SELECT id, added_by
     FROM pets
     WHERE id = ? AND status = 'available'
     LIMIT 1"
);

$stmt->bind_param("i", $petId);
$stmt->execute();

$result = $stmt->get_result();
$pet = $result->fetch_assoc();

$stmt->close();

// Check pet availability and owner
if (!$pet || empty($pet['added_by'])) {
    redirectWithError($petId);
}

$ownerId = (int)$pet['added_by'];

// Prevent users from messaging themselves
if ($senderId === $ownerId) {
    redirectWithError($petId);
}

// Save message to database
$stmt = $conn->prepare(
    "INSERT INTO pet_owner_messages
    (pet_id, sender_id, owner_id, subject, message, contact_number)
    VALUES (?, ?, ?, ?, ?, ?)"
);

$stmt->bind_param(
    "iiisss",
    $petId,
    $senderId,
    $ownerId,
    $subject,
    $message,
    $contactNumber
);

if ($stmt->execute()) {

    $stmt->close();

    header(
        "Location: pet-details.php?id=" .
        $petId .
        "&contact=success#contact-owner"
    );
    exit;
}

$stmt->close();

redirectWithError($petId);
