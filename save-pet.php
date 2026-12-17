
<?php
session_start();

header('Content-Type: application/json; charset=utf-8');

function sendResponse($success, $message, $saved = null, $statusCode = 200) {
    http_response_code($statusCode);

    $response = [
        'success' => $success,
        'message' => $message
    ];

    if ($saved !== null) {
        $response['saved'] = $saved;
    }

    echo json_encode($response);
    exit;
}

try {

    mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

    require_once __DIR__ . '/config/db.php';

    // Login check
    if (!isset($_SESSION['user_id'])) {
        sendResponse(false, 'Please login first.', null, 401);
    }

    $userId = (int) $_SESSION['user_id'];

    // POST request check
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        sendResponse(false, 'Invalid request method.', null, 405);
    }

    // CSRF validation
    if (
        !isset($_POST['csrf_token'], $_SESSION['csrf_token']) ||
        !hash_equals($_SESSION['csrf_token'], $_POST['csrf_token'])
    ) {
        sendResponse(false, 'Invalid security token. Please refresh the page.', null, 403);
    }

    $petId = filter_var(
        $_POST['pet_id'] ?? '',
        FILTER_VALIDATE_INT
    );

$action = $_POST['pet_action'] ?? '';
    if (!$petId || !in_array($action, ['save', 'remove'], true)) {
        sendResponse(false, 'Invalid pet or action.', null, 400);
    }

    if ($action === 'save') {

        // Check pet availability
        $checkSql = "SELECT id FROM pets
                     WHERE id = ?
                     AND status = 'available'
                     AND approval_status = 'approved'";

        $checkStmt = $conn->prepare($checkSql);
        $checkStmt->bind_param("i", $petId);
        $checkStmt->execute();

        $petResult = $checkStmt->get_result();

        if ($petResult->num_rows === 0) {
            $checkStmt->close();

            sendResponse(false, 'This pet is no longer available.', null, 404);
        }

        $checkStmt->close();

        // Save pet
        $insertSql = "INSERT IGNORE INTO saved_pets (user_id, pet_id)
                      VALUES (?, ?)";

        $insertStmt = $conn->prepare($insertSql);
        $insertStmt->bind_param("ii", $userId, $petId);
        $insertStmt->execute();
        $insertStmt->close();

        sendResponse(true, 'Pet saved successfully.', true);

    } else {

        // Remove pet
        $deleteSql = "DELETE FROM saved_pets
                      WHERE user_id = ? AND pet_id = ?";

        $deleteStmt = $conn->prepare($deleteSql);
        $deleteStmt->bind_param("ii", $userId, $petId);
        $deleteStmt->execute();
        $deleteStmt->close();

        sendResponse(true, 'Pet removed from saved pets.', false);
    }

} catch (Throwable $e) {

    error_log('Save Pet Error: ' . $e->getMessage());

    sendResponse(
        false,
        'Database operation failed. Please check the database configuration and saved_pets table.',
        null,
        500
    );
}
