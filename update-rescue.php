
<?php
session_start();

require_once __DIR__ . '/config/db.php';

// Admin only
if (!isset($_SESSION['user_id']) || ($_SESSION['user_role'] ?? '') !== 'admin') {
    header("Location: login.php");
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header("Location: dashboard.php");
    exit;
}

// CSRF validation
if (
    !isset($_POST['csrf_token']) ||
    !hash_equals($_SESSION['csrf_token'] ?? '', $_POST['csrf_token'])
) {
    die("Invalid security token.");
}

$reportId = filter_input(INPUT_POST, 'report_id', FILTER_VALIDATE_INT);
$newStatus = $_POST['status'] ?? '';

$allowedStatuses = ['pending', 'in_progress', 'rescued', 'closed'];

if (!$reportId || !in_array($newStatus, $allowedStatuses, true)) {
    header("Location: dashboard.php?rescue_error=1");
    exit;
}

$stmt = $conn->prepare(
    "UPDATE rescue_reports SET status = ? WHERE id = ?"
);

$stmt->bind_param("si", $newStatus, $reportId);

if ($stmt->execute() && $stmt->affected_rows >= 0) {
    $stmt->close();
    header("Location: dashboard.php?rescue_updated=1#manage-rescue-reports");
    exit;
}

$stmt->close();
header("Location: dashboard.php?rescue_error=1#manage-rescue-reports");
exit;
