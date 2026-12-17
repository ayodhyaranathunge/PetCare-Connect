<?php
session_start();

require_once __DIR__ . '/config/db.php';

$currentPage = basename($_SERVER['PHP_SELF']);

if (!isset($_SESSION['user_id'])) {
    header("Location: login.php");
    exit;
}

$userId = (int)$_SESSION['user_id'];
$userName = $_SESSION['user_name'] ?? 'User';
$userRole = $_SESSION['user_role'] ?? 'adopter';

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

function h($value) {
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

/* ==========================================
   ADMIN: APPROVE / REJECT PET SUBMISSIONS
========================================== */

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['pet_approval_action'])) {

    if ($userRole !== 'admin') {
        http_response_code(403);
        exit('Access denied.');
    }

    $token = $_POST['csrf_token'] ?? '';
    $petId = filter_input(INPUT_POST, 'pet_id', FILTER_VALIDATE_INT);
    $action = $_POST['pet_approval_action'];

    if (
        !hash_equals($_SESSION['csrf_token'], $token) ||
        !$petId ||
        !in_array($action, ['approve', 'reject'], true)
    ) {
        header("Location: dashboard.php?pet_error=invalid#pending-pets");
        exit;
    }

    $newApprovalStatus = ($action === 'approve') ? 'approved' : 'rejected';

    $stmt = $conn->prepare(
        "UPDATE pets
         SET approval_status = ?
         WHERE id = ? AND approval_status = 'pending'"
    );

    $stmt->bind_param("si", $newApprovalStatus, $petId);
    $stmt->execute();

    if ($stmt->affected_rows > 0) {
        $stmt->close();

        header("Location: dashboard.php?pet_approval_success=" . $newApprovalStatus . "#pending-pets");
        exit;
    }

    $stmt->close();

    header("Location: dashboard.php?pet_error=failed#pending-pets");
    exit;
}


/* ==========================================
   ADMIN: APPROVE / REJECT ADOPTION REQUEST
========================================== */

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['adoption_action'])) {

    if ($userRole !== 'admin') {
        http_response_code(403);
        exit('Access denied.');
    }

    $token = $_POST['csrf_token'] ?? '';
    $requestId = filter_input(INPUT_POST, 'request_id', FILTER_VALIDATE_INT);
    $action = $_POST['adoption_action'];

    if (
        !hash_equals($_SESSION['csrf_token'], $token) ||
        !$requestId ||
        !in_array($action, ['approve', 'reject'], true)
    ) {
        header("Location: dashboard.php?request_error=invalid#adoption-requests");
        exit;
    }

    try {
        $conn->begin_transaction();

        $check = $conn->prepare(
            "SELECT pet_id, status FROM adoption_requests WHERE id = ? FOR UPDATE"
        );
        $check->bind_param("i", $requestId);
        $check->execute();
        $request = $check->get_result()->fetch_assoc();
        $check->close();

        if (!$request || $request['status'] !== 'pending') {
            throw new Exception("This request is no longer pending.");
        }

        if ($action === 'approve') {

            $petCheck = $conn->prepare(
                "SELECT status FROM pets WHERE id = ? FOR UPDATE"
            );
            $petCheck->bind_param("i", $request['pet_id']);
            $petCheck->execute();
            $pet = $petCheck->get_result()->fetch_assoc();
            $petCheck->close();

            if (!$pet || $pet['status'] !== 'available') {
                throw new Exception("This pet is no longer available.");
            }

            $updatePet = $conn->prepare(
                "UPDATE pets SET status = 'adopted' WHERE id = ?"
            );
            $updatePet->bind_param("i", $request['pet_id']);
            $updatePet->execute();
            $updatePet->close();

            $newStatus = 'approved';

        } else {
            $newStatus = 'rejected';
        }

        $updateRequest = $conn->prepare(
            "UPDATE adoption_requests SET status = ? WHERE id = ?"
        );
        $updateRequest->bind_param("si", $newStatus, $requestId);
        $updateRequest->execute();
        $updateRequest->close();

        $conn->commit();

        header("Location: dashboard.php?request_success=" . $newStatus . "#adoption-requests");
        exit;

    } catch (Throwable $e) {
        $conn->rollback();
        header("Location: dashboard.php?request_error=failed#adoption-requests");
        exit;
    }
}

/* ==========================================
   GET PETS FOR ADMIN
========================================== */

$petsResult = null;

if ($userRole === 'admin') {
    $petsResult = $conn->query(
        "SELECT id, pet_name, animal_type, breed, age, gender,
       description, location, image, status, approval_status
FROM pets ORDER BY id DESC"
    );
}

/* ==========================================
   GET PENDING PET SUBMISSIONS
========================================== */

$pendingPetsResult = null;

if ($userRole === 'admin') {

    $pendingPetsResult = $conn->query(
        "SELECT
            p.id,
            p.pet_name,
            p.animal_type,
            p.breed,
            p.age,
            p.gender,
            p.description,
            p.location,
            p.image,
            p.added_by,
            p.created_at,
            u.full_name AS submitter_name,
            u.email AS submitter_email
         FROM pets p
         LEFT JOIN users u ON p.added_by = u.id
         WHERE p.approval_status = 'pending'
         ORDER BY p.id DESC"
    );
}


/* ==========================================
   GET ADOPTION REQUESTS FOR ADMIN
========================================== */

$adoptionRequestsResult = null;

if ($userRole === 'admin') {
    $adoptionRequestsResult = $conn->query(
        "SELECT
            ar.id, ar.user_id, ar.pet_id, ar.reason, ar.status,
            ar.request_date, ar.applicant_name, ar.applicant_email,
            ar.phone, ar.address, ar.city, ar.occupation,
            ar.home_type, ar.previous_pet,
            p.pet_name, p.animal_type, p.breed, p.image AS pet_image
         FROM adoption_requests ar
         LEFT JOIN pets p ON ar.pet_id = p.id
         ORDER BY ar.id DESC"
    );
}

/* ==========================================
   GET RESCUE REPORTS FOR ADMIN
========================================== */

$rescueReportsResult = null;

if ($userRole === 'admin') {
    $rescueReportsResult = $conn->query(
        "SELECT * FROM rescue_reports ORDER BY id DESC"
    );
}

/* ==========================================
   GET MESSAGES RECEIVED BY PET OWNER
========================================== */

$messagesResult = null;

// Mark unread messages as read when owner opens dashboard
$markRead = $conn->prepare(
    "UPDATE pet_owner_messages
     SET status = 'read'
     WHERE owner_id = ? AND status = 'unread'"
);

$markRead->bind_param("i", $userId);
$markRead->execute();
$markRead->close();

// Get messages sent to this pet owner
$messageStmt = $conn->prepare(
    "SELECT
        m.id,
        m.pet_id,
        m.subject,
        m.message,
        m.contact_number,
        m.owner_reply,
        m.status,
        m.created_at,
        u.full_name AS sender_name,
        u.email AS sender_email,
        p.pet_name
     FROM pet_owner_messages m
     LEFT JOIN users u ON m.sender_id = u.id
     LEFT JOIN pets p ON m.pet_id = p.id
     WHERE m.owner_id = ?
     ORDER BY m.id DESC"
);

$messageStmt->bind_param("i", $userId);
$messageStmt->execute();

$messagesResult = $messageStmt->get_result();
/* ==========================================
   FEATURED PETS
========================================== */

$featuredPetsResult = $conn->query(
    "SELECT id, pet_name, animal_type, breed, age, image
     FROM pets
     WHERE status = 'available'
     AND approval_status = 'approved'
     ORDER BY id DESC
     LIMIT 3"
);

/* ==========================================
   DASHBOARD COUNTS
========================================== */

$availablePets = 0;
$myRequests = 0;
$rescueCount = 0;
$savedPets = 0;

$countResult = $conn->query(
    "SELECT COUNT(*) AS total
     FROM pets
     WHERE status = 'available'
     AND approval_status = 'approved'"
);

if ($countResult) {
    $availablePets = (int)$countResult->fetch_assoc()['total'];
}

$countRequests = $conn->prepare(
    "SELECT COUNT(*) AS total FROM adoption_requests WHERE user_id = ?"
);
$countRequests->bind_param("i", $userId);
$countRequests->execute();
$myRequests = (int)$countRequests->get_result()->fetch_assoc()['total'];
$countRequests->close();

// Saved Pets Count
$savedPets = 0;

$savedStmt = $conn->prepare(
    "SELECT COUNT(*) AS total FROM saved_pets WHERE user_id = ?"
);

$savedStmt->bind_param("i", $userId);
$savedStmt->execute();

$savedResult = $savedStmt->get_result();
$savedRow = $savedResult->fetch_assoc();

$savedPets = (int)$savedRow['total'];

$savedStmt->close();

/* Rescue reports count */

if ($userRole === 'admin') {

    $countRescue = $conn->query(
        "SELECT COUNT(*) AS total FROM rescue_reports"
    );

    if ($countRescue) {
        $rescueCount = (int)$countRescue->fetch_assoc()['total'];
    }

} else {

    $countRescue = $conn->prepare(
        "SELECT COUNT(*) AS total
         FROM rescue_reports
         WHERE reporter_id = ?"
    );

    $countRescue->bind_param("i", $userId);
    $countRescue->execute();

    $rescueCount = (int)$countRescue->get_result()->fetch_assoc()['total'];
    $countRescue->close();
}

/* ==========================================
   ADMIN DASHBOARD - GLOBAL COUNTS
========================================== */

$totalUsers = 0;
$totalPets = 0;
$totalAdoptionRequests = 0;
$totalSavedPets = 0;
$totalRescueReports = 0;
$pendingApprovals = 0;

if ($userRole === 'admin') {

    $result = $conn->query("SELECT COUNT(*) AS total FROM users");
    if ($result) {
        $totalUsers = (int)$result->fetch_assoc()['total'];
    }

    $result = $conn->query("SELECT COUNT(*) AS total FROM pets");
    if ($result) {
        $totalPets = (int)$result->fetch_assoc()['total'];
    }

    $result = $conn->query("SELECT COUNT(*) AS total FROM adoption_requests");
    if ($result) {
        $totalAdoptionRequests = (int)$result->fetch_assoc()['total'];
    }

    $result = $conn->query("SELECT COUNT(*) AS total FROM saved_pets");
    if ($result) {
        $totalSavedPets = (int)$result->fetch_assoc()['total'];
    }

    $result = $conn->query("SELECT COUNT(*) AS total FROM rescue_reports");
    if ($result) {
        $totalRescueReports = (int)$result->fetch_assoc()['total'];
    }

    $result = $conn->query(
        "SELECT COUNT(*) AS total
         FROM pets
         WHERE approval_status = 'pending'"
    );

    if ($result) {
        $pendingApprovals = (int)$result->fetch_assoc()['total'];
    }
}

?>

<!DOCTYPE html>
<html lang="en">
<head>

<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">

<title>PetCare Connect | Dashboard</title>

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
    color: inherit;
}

.dashboard {
    display: flex;
    min-height: 100vh;
}

/* SIDEBAR */

.sidebar {
    width: 255px;
    background: #173e3c;
    color: white;
    padding: 28px 18px;
    flex-shrink: 0;
}

.logo {
    font-size: 21px;
    font-weight: 700;
    margin: 0 8px 42px;
}

.logo i {
    color: #f6b879;
    margin-right: 8px;
}

.menu-label {
    color: #9eb9b4;
    font-size: 11px;
    letter-spacing: 1.5px;
    margin: 25px 12px 12px;
}

.sidebar ul {
    list-style: none;
}

.sidebar li {
    margin-bottom: 8px;
}

.sidebar li a {
    display: flex;
    align-items: center;
    gap: 13px;
    padding: 13px 14px;
    border-radius: 12px;
    color: #d6e5e1;
    font-size: 13px;
    transition: 0.3s;
}

.sidebar li a i {
    width: 20px;
    font-size: 16px;
}

.sidebar li a:hover,
.sidebar li.active a {
    background: #315e58;
    color: white;
}

.sidebar li.active a {
    border-left: 3px solid #f6b879;
}

.sidebar-bottom {
    margin-top: 60px;
}

/* MAIN */

.main-content {
    flex: 1;
    padding: 30px 35px;
    min-width: 0;
}

.topbar {
    display: flex;
    justify-content: space-between;
    align-items: center;
    margin-bottom: 28px;
}

.topbar h2 {
    font-size: 23px;
    font-weight: 700;
}

.topbar p {
    font-size: 12px;
    color: #899694;
    margin-top: 4px;
}

.profile {
    display: flex;
    align-items: center;
    gap: 12px;
}

.profile-icon {
    width: 45px;
    height: 45px;
    border-radius: 50%;
    background: #dcece5;
    display: grid;
    place-items: center;
    color: #245c50;
    font-size: 19px;
}

.profile-info strong {
    font-size: 13px;
}

.profile-info span {
    display: block;
    font-size: 11px;
    color: #87938e;
}


/* ADMIN ANALYTICS BUTTON */

.analytics-btn {
    display: inline-flex;
    align-items: center;
    gap: 9px;
    background: linear-gradient(135deg, #173e3c, #36776b);
    color: #ffffff;
    padding: 12px 18px;
    border-radius: 10px;
    font-size: 12px;
    font-weight: 600;
    box-shadow: 0 5px 14px rgba(23, 62, 60, 0.16);
    transition: 0.3s ease;
    white-space: nowrap;
}

.analytics-btn i {
    color: #f6b879;
    font-size: 15px;
}

.analytics-btn:hover {
    background: #245b53;
    transform: translateY(-2px);
    box-shadow: 0 8px 18px rgba(23, 62, 60, 0.22);
}

@media(max-width: 700px) {
    .topbar {
        flex-wrap: wrap;
        gap: 15px;
    }

    .analytics-btn {
        padding: 10px 13px;
        font-size: 11px;
    }
}

/* WELCOME */

.welcome {
    background: linear-gradient(110deg, #174c48, #36776b);
    border-radius: 22px;
    padding: 35px;
    min-height: 205px;
    display: flex;
    justify-content: space-between;
    align-items: center;
    color: white;
    margin-bottom: 30px;
    overflow: hidden;
}

.welcome-text {
    max-width: 500px;
}

.welcome .tag {
    display: inline-block;
    background: rgba(255,255,255,0.16);
    padding: 7px 13px;
    border-radius: 20px;
    font-size: 11px;
    margin-bottom: 14px;
}

.welcome h1 {
    font-size: 27px;
    margin-bottom: 10px;
}

.welcome p {
    font-size: 13px;
    line-height: 1.8;
    color: #e1efeb;
}

.welcome-image {
    width: 230px;
    height: 165px;
    object-fit: cover;
    border-radius: 18px;
    border: 4px solid rgba(255,255,255,0.2);
}

.primary-btn {
    display: inline-block;
    background: #f4b779;
    color: #253b3b;
    padding: 11px 19px;
    border-radius: 9px;
    font-size: 12px;
    font-weight: 700;
    margin-top: 18px;
    transition: 0.3s;
}

.primary-btn:hover {
    background: #ffd09d;
    transform: translateY(-2px);
}

/* SECTION HEADING */

.section-heading {
    display: flex;
    justify-content: space-between;
    align-items: center;
    margin-bottom: 17px;
    gap: 10px;
}

.section-heading h3 {
    font-size: 18px;
    font-weight: 700;
}

.section-heading a {
    font-size: 12px;
    color: #34766b;
    font-weight: 600;
}

/* STATS */

.stats {
    display: grid;
    grid-template-columns: repeat(4, 1fr);
    gap: 17px;
    margin-bottom: 32px;
}

/* ADMIN OVERVIEW: SIX CARDS */

.stats.admin-stats {
    grid-template-columns: repeat(3, minmax(0, 1fr));
}

.stat-card {
    position: relative;
    overflow: hidden;
    padding: 25px;
    border: 1px solid #dce8e1;
    border-radius: 19px;
    background: linear-gradient(145deg, #ffffff, #f5faf7);
    box-shadow: 0 7px 22px rgba(23, 62, 60, 0.09);
    transition: 0.3s;
}

/* SINGLE TOP COLOR STRIP */

.stat-card::before {
    content: "";
    position: absolute;
    top: 0;
    left: 0;
    width: 100%;
    height: 5px;
    background: #39816c;
}

/* NORMAL USER DASHBOARD COLORS */

.stat-card:nth-child(2)::before {
    background: #eda85d;
}

.stat-card:nth-child(3)::before {
    background: #e67d91;
}

.stat-card:nth-child(4)::before {
    background: #6597d5;
}

/* ADMIN CARD 1 - GREEN */

.stats.admin-stats .stat-card:nth-child(1)::before {
    background: #2E8B70;
}

.stats.admin-stats .stat-card:nth-child(1) .stat-icon {
    background: #DDF3E9;
    color: #2E8B70;
}

/* ADMIN CARD 2 - ORANGE */

.stats.admin-stats .stat-card:nth-child(2)::before {
    background: #F0A34A;
}

.stats.admin-stats .stat-card:nth-child(2) .stat-icon {
    background: #FFF0DB;
    color: #D88932;
}

/* ADMIN CARD 3 - PINK */

.stats.admin-stats .stat-card:nth-child(3)::before {
    background: #E87991;
}

.stats.admin-stats .stat-card:nth-child(3) .stat-icon {
    background: #FCE5EB;
    color: #D95F7A;
}

/* ADMIN CARD 4 - BLUE */

.stats.admin-stats .stat-card:nth-child(4)::before {
    background: #6098D5;
}

.stats.admin-stats .stat-card:nth-child(4) .stat-icon {
    background: #E3EEFC;
    color: #4C83C2;
}

/* ADMIN CARD 5 - PURPLE */

.stats.admin-stats .stat-card:nth-child(5)::before {
    background: #9B7BD3;
}

.stats.admin-stats .stat-card:nth-child(5) .stat-icon {
    background: #EEE7FA;
    color: #8764C2;
}

/* ADMIN CARD 6 - TEAL */

.stats.admin-stats .stat-card:nth-child(6)::before {
    background: #36A6A0;
}

.stats.admin-stats .stat-card:nth-child(6) .stat-icon {
    background: #DDF4F1;
    color: #29938D;
}

.stat-card:hover {
    transform: translateY(-6px);
}

.stat-top {
    display: flex;
    justify-content: space-between;
    align-items: center;
    margin-bottom: 20px;
}

.stat-icon {
    width: 45px;
    height: 45px;
    border-radius: 13px;
    display: grid;
    place-items: center;
    font-size: 18px;
}

.green {
    background: #e0f1e7;
    color: #33825d;
}

.orange {
    background: #fff0df;
    color: #d78a43;
}

.pink {
    background: #fde8e8;
    color: #dc7272;
}

.blue {
    background: #e5effc;
    color: #5486c5;
}

.stat-card h2 {
    font-size: 32px;
    color: #214f46;
    font-weight: 800;
    margin-bottom: 5px;
}

.stat-card p {
    font-size: 12px;
    font-weight: 600;
    color: #405e55;
    margin-bottom: 6px;
}

.stat-note {
    font-size: 10px;
    color: #9aa49f;
}

/* QUICK ACTIONS */

.actions {
    display: grid;
    grid-template-columns: repeat(3, 1fr);
    gap: 17px;
    margin-bottom: 32px;
}

.action-card {
    padding: 25px;
    border: 1px solid #dce8e1;
    border-radius: 20px;
    background: linear-gradient(145deg, #ffffff, #f3f9f5);
    box-shadow: 0 8px 25px rgba(23, 62, 60, 0.10);
    transition: 0.3s;
}

.action-card:nth-child(2) {
    background: linear-gradient(145deg, #ffffff, #fff7ee);
}

.action-card:nth-child(3) {
    background: linear-gradient(145deg, #ffffff, #fdf2f3);
}

.action-card:hover {
    transform: translateY(-6px);
}

.action-card i {
    width: 48px;
    height: 48px;
    display: grid;
    place-items: center;
    background: #dcefe5;
    border-radius: 14px;
    color: #28715a;
    margin-bottom: 17px;
    font-size: 25px;
}

.action-card:nth-child(2) i {
    background: #ffead6;
    color: #d58b43;
}

.action-card:nth-child(3) i {
    background: #fce2e5;
    color: #d56c7c;
}

.action-card h4 {
    font-size: 15px;
    color: #254a40;
    margin-bottom: 8px;
}

.action-card p {
    font-size: 11px;
    color: #89958f;
    line-height: 1.7;
}

.action-card a {
    display: inline-block;
    color: #34766b;
    font-size: 12px;
    font-weight: 700;
    margin-top: 14px;
}

/* TABLE WRAPPER */

.table-wrapper {
    background: white;
    padding: 20px;
    border-radius: 17px;
    border: 1px solid #e1eae4;
    box-shadow: 0 7px 22px rgba(23, 62, 60, 0.08);
    overflow-x: auto;
    margin-bottom: 35px;
}

.data-table {
    width: 100%;
    border-collapse: collapse;
    min-width: 750px;
}

.data-table th,
.data-table td {
    padding: 14px 12px;
    text-align: left;
    border-bottom: 1px solid #edf0eb;
    font-size: 12px;
}

.data-table th {
    color: #34766b;
    background: #f3f8f5;
    font-weight: 700;
}

.data-table td {
    color: #52645c;
    vertical-align: middle;
}

.data-table img {
    width: 55px;
    height: 48px;
    object-fit: cover;
    border-radius: 9px;
}

.no-data {
    padding: 30px;
    text-align: center;
    color: #89958f;
    font-size: 13px;
}

/* PET MANAGEMENT */

.manage-pets {
    margin-top: 35px;
    margin-bottom: 35px;
}

.edit-btn {
    display: inline-block;
    background: #e5effc;
    color: #3975b8;
    padding: 9px 13px;
    border-radius: 8px;
    font-size: 11px;
    font-weight: 700;
    margin-right: 5px;
    margin-bottom: 5px;
}

.delete-btn {
    border: none;
    background: #fde8e8;
    color: #cf4545;
    padding: 9px 13px;
    border-radius: 8px;
    font-size: 11px;
    font-weight: 700;
    cursor: pointer;
}

.status-label {
    display: inline-block;
    background: #e0f1e7;
    color: #33825d;
    padding: 5px 9px;
    border-radius: 20px;
    font-size: 10px;
}

/* ADOPTION REQUEST MANAGEMENT */

.adoption-section {
    margin-top: 35px;
    margin-bottom: 35px;
}

.request-pet {
    display: flex;
    align-items: center;
    gap: 10px;
    min-width: 150px;
}

.request-pet img {
    width: 48px;
    height: 45px;
    object-fit: cover;
    border-radius: 8px;
}

.request-pet strong {
    display: block;
    color: #254a40;
    font-size: 12px;
}

.request-pet span {
    display: block;
    color: #89958f;
    font-size: 10px;
}

.request-status {
    display: inline-block;
    padding: 6px 11px;
    border-radius: 20px;
    font-size: 10px;
    font-weight: 700;
    text-transform: capitalize;
}

.status-pending {
    background: #fff0df;
    color: #c17b31;
}

.status-approved {
    background: #e0f1e7;
    color: #33825d;
}

.status-rejected {
    background: #fde8e8;
    color: #cf4545;
}

.details-box {
    background: #f7faf7;
    border: 1px solid #e3ece5;
    border-radius: 10px;
    padding: 12px;
    margin: 5px 0;
    min-width: 240px;
}

.details-box p {
    font-size: 11px;
    color: #52645c;
    line-height: 1.9;
}

.details-box strong {
    color: #244b43;
}

.details-box summary {
    color: #34766b;
    font-weight: 700;
    font-size: 11px;
    cursor: pointer;
    margin-bottom: 5px;
}

.approve-btn,
.reject-btn {
    border: none;
    padding: 9px 12px;
    border-radius: 8px;
    font-size: 11px;
    font-weight: 700;
    cursor: pointer;
    margin: 3px 2px;
}

.approve-btn {
    background: #e0f1e7;
    color: #28734f;
}

.reject-btn {
    background: #fde8e8;
    color: #cf4545;
}

.approve-btn:hover {
    background: #cce8d7;
}

.reject-btn:hover {
    background: #f8d1d1;
}

.notice {
    padding: 14px 17px;
    border-radius: 10px;
    margin-bottom: 18px;
    font-size: 12px;
}

.notice-success {
    background: #e0f1e7;
    color: #28734f;
}

.notice-error {
    background: #fde8e8;
    color: #b83e3e;
}

/* RESCUE REPORT MANAGEMENT */

.rescue-section {
    margin-top: 35px;
    margin-bottom: 35px;
}

.rescue-image {
    width: 65px !important;
    height: 55px !important;
    object-fit: cover;
    border-radius: 9px;
}

.rescue-status {
    display: inline-block;
    padding: 6px 11px;
    border-radius: 20px;
    font-size: 10px;
    font-weight: 700;
    text-transform: capitalize;
}

.rescue-pending {
    background: #fff0df;
    color: #c17b31;
}

.rescue-in-progress {
    background: #e5effc;
    color: #3975b8;
}

.rescue-rescued {
    background: #e0f1e7;
    color: #33825d;
}

.rescue-closed {
    background: #fde8e8;
    color: #cf4545;
}

.rescue-update-form {
    display: flex;
    flex-direction: column;
    gap: 7px;
    min-width: 130px;
}

.rescue-update-form select {
    padding: 8px;
    border: 1px solid #dce8e1;
    border-radius: 7px;
    color: #254a40;
    font-size: 11px;
    outline: none;
}

.rescue-update-form button {
    padding: 8px 12px;
    background: #173e3c;
    color: white;
    border: none;
    border-radius: 7px;
    cursor: pointer;
    font-size: 11px;
    font-weight: 600;
}

.rescue-update-form button:hover {
    background: #315e58;
}

/* FEATURED PETS */

.pet-grid {
    display: grid;
    grid-template-columns: repeat(3, 1fr);
    gap: 20px;
    margin-bottom: 30px;
}

.pet-card {
    background: white;
    border-radius: 17px;
    overflow: hidden;
    border: 1px solid #edf0eb;
    box-shadow: 0 5px 18px rgba(30,60,50,0.04);
    transition: 0.3s;
}

.pet-card:hover {
    transform: translateY(-5px);
}

.pet-card img {
    width: 100%;
    height: 175px;
    object-fit: cover;
}

.pet-info {
    padding: 17px;
}

.pet-info h4 {
    font-size: 15px;
    margin-bottom: 5px;
}

.pet-info p {
    color: #89958f;
    font-size: 11px;
    margin-bottom: 12px;
}

.pet-info a {
    display: block;
    text-align: center;
    background: #e4f0e9;
    color: #28624f;
    padding: 10px;
    border-radius: 9px;
    font-size: 11px;
    font-weight: 700;
}

/* BOTTOM MESSAGE */

.bottom-message {
    background: #fff0df;
    border-radius: 15px;
    padding: 20px;
    display: flex;
    align-items: center;
    gap: 16px;
    margin-bottom: 20px;
}

.bottom-message i {
    color: #d78a43;
    font-size: 27px;
}

.bottom-message h4 {
    font-size: 13px;
    margin-bottom: 4px;
}

.bottom-message p {
    font-size: 11px;
    color: #897968;
}

/* RESPONSIVE */

@media(max-width: 1100px) {
    .stats {
        grid-template-columns: repeat(2, 1fr);
    }

    .stats.admin-stats {
        grid-template-columns: repeat(2, minmax(0, 1fr));
    }

    .pet-grid {
        grid-template-columns: repeat(2, 1fr);
    }

    .actions {
        grid-template-columns: repeat(2, 1fr);
    }
}

@media(max-width: 700px) {
    .dashboard {
        flex-direction: column;
    }

    .sidebar {
        width: 100%;
        padding: 18px;
    }

    .logo {
        margin-bottom: 18px;
    }

    .menu-label {
        display: none;
    }

    .sidebar ul {
        display: flex;
        flex-wrap: wrap;
        gap: 5px;
    }

    .sidebar li {
        margin: 0;
    }

    .sidebar li a {
        padding: 10px;
        font-size: 11px;
    }

    .sidebar-bottom {
        margin-top: 10px;
    }

    .main-content {
        padding: 20px 15px;
    }

    .welcome {
        padding: 24px;
    }

    .welcome-image {
        display: none;
    }

    .welcome h1 {
        font-size: 22px;
    }

    .stats,
    .actions,
    .pet-grid,
    .stats.admin-stats {
        grid-template-columns: 1fr;
    }

    .topbar h2 {
        font-size: 18px;
    }

    .profile-info strong {
        font-size: 10px;
    }
}
/* OWNER MESSAGES */

.message-card {
    background: #ffffff;
    border: 1px solid #e1eae4;
    border-radius: 15px;
    padding: 20px;
    margin-bottom: 15px;
    box-shadow: 0 5px 16px rgba(23, 62, 60, 0.06);
}

.message-card h4 {
    color: #254a40;
    font-size: 14px;
    margin-bottom: 10px;
}

.message-card p {
    color: #64756d;
    font-size: 12px;
    line-height: 1.8;
    margin-bottom: 7px;
}

.message-meta {
    font-size: 11px;
    color: #89958f;
    margin-bottom: 12px;
}

.message-status {
    display: inline-block;
    padding: 5px 10px;
    border-radius: 20px;
    background: #e5effc;
    color: #3975b8;
    font-size: 10px;
    font-weight: 700;
    text-transform: capitalize;
}

.owner-reply {
    background: #eaf5ee;
    border-left: 4px solid #39816c;
    padding: 12px;
    border-radius: 8px;
    margin-top: 12px;
}

.owner-reply strong {
    color: #28734f;
    font-size: 12px;
}

.owner-reply p {
    margin-top: 5px;
}

</style>

</head>

<body>

<div class="dashboard">

<!-- SIDEBAR -->

<aside class="sidebar">

    <div class="logo">
        <i class="fa-solid fa-paw"></i>
        PetCare Connect
    </div>

    <p class="menu-label">MAIN MENU</p>

    <ul>

        <li class="active">
            <a href="dashboard.php">
                <i class="fa-solid fa-gauge-high"></i> Dashboard
            </a>
        </li>

        <li>
            <a href="index.php">
                <i class="fa-solid fa-house"></i> Home
            </a>
        </li>

       <li>
    <a href="pets.php">
        <i class="fa-solid fa-paw"></i>
        Find Pets
    </a>
</li>

        <li>
            <a href="#my-requests">
                <i class="fa-solid fa-heart"></i> My Requests
            </a>
        </li>
        <li>
            <a href="saved-pets.php">
                <i class="fa-solid fa-bookmark"></i> Saved Pets
            </a>
        </li>

        <!-- UPDATED RESCUE LINK -->

        <li>
            <a href="rescue-reports.php">
                <i class="fa-solid fa-hand-holding-heart"></i> Rescue
            </a>
        </li>

    </ul>

    <?php if ($userRole === 'admin'): ?>

    <p class="menu-label">ADMINISTRATION</p>

    <ul>

        <li>
            <a href="add-pet.php">
                <i class="fa-solid fa-plus-circle"></i> Add New Pet
            </a>
        </li>

        <li>
            <a href="#manage-pets">
                <i class="fa-solid fa-list-check"></i> Manage Pets
            </a>
        </li>

        <li>
    <a href="#pending-pets">
        <i class="fa-solid fa-clock"></i> Pending Pet Submissions
    </a>
</li>

        <li>
            <a href="#adoption-requests">
                <i class="fa-solid fa-clipboard-list"></i> Adoption Requests
            </a>
        </li>

        <!-- NEW ADMIN RESCUE LINK -->

        <li>
            <a href="#manage-rescue-reports">
                <i class="fa-solid fa-hand-holding-heart"></i> Rescue Reports
            </a>
        </li>

    </ul>

    <?php endif; ?>

    <p class="menu-label">ACCOUNT</p>

    <ul>

        <li>
            <a href="profile.php">
                <i class="fa-solid fa-user"></i> My Profile
            </a>
        </li>

        <li>
            <a href="index.php">
                <i class="fa-solid fa-globe"></i> Visit Website
            </a>
        </li>

    </ul>

    <div class="sidebar-bottom">
        <ul>
            <li>
                <a href="logout.php">
                    <i class="fa-solid fa-right-from-bracket"></i> Logout
                </a>
            </li>
        </ul>
    </div>

</aside>


<!-- MAIN CONTENT -->

<main class="main-content">

    <!-- TOP BAR -->

    <div class="topbar">

        <div>
            <h2>Dashboard</h2>
            <p>Manage your PetCare Connect account</p>
        </div>


<?php if ($userRole === 'admin'): ?>

    <a href="admin-analytics.php" class="analytics-btn">
        <i class="fa-solid fa-chart-line"></i>
        Admin Reports & Analytics
    </a>

<?php endif; ?>



        <div class="profile">
            <div class="profile-icon">
                <i class="fa-solid fa-user"></i>
            </div>

            <div class="profile-info">
                <strong><?php echo h($userName); ?></strong>
                <span><?php echo h(ucfirst($userRole)); ?></span>
            </div>
        </div>

    </div>


    <!-- WELCOME BANNER -->

    <section class="welcome">

        <div class="welcome-text">

            <span class="tag">
                <i class="fa-solid fa-paw"></i>
                PET LOVERS COMMUNITY
            </span>

            <h1>
                Welcome back,<br>
                <?php echo h($userName); ?>! 🐾
            </h1>

            <p>
                Every little paw deserves a loving home.
                Discover pets, connect with them and make a difference today.
            </p>

            <a href="pets.php" class="primary-btn">
                Explore Pets <i class="fa-solid fa-arrow-right"></i>
            </a>

        </div>

        <img
            class="welcome-image"
            src="https://images.unsplash.com/photo-1543466835-00a7907e9de1?w=600"
            alt="Cute dog">

    </section>
<!-- STATISTICS -->

<div class="section-heading">
    <h3>Overview</h3>
</div>

<?php if ($userRole === 'admin'): ?>

<section class="stats admin-stats">

    <div class="stat-card">
        <div class="stat-top">
            <div class="stat-icon green"><i class="fa-solid fa-users"></i></div>
        </div>
        <h2><?php echo $totalUsers; ?></h2>
        <p>Total Users</p>
        <span class="stat-note">All registered users</span>
    </div>

    <div class="stat-card">
        <div class="stat-top">
            <div class="stat-icon orange"><i class="fa-solid fa-paw"></i></div>
        </div>
        <h2><?php echo $totalPets; ?></h2>
        <p>Total Pets</p>
        <span class="stat-note">All pets in the system</span>
    </div>

    <div class="stat-card">
        <div class="stat-top">
            <div class="stat-icon pink"><i class="fa-solid fa-heart"></i></div>
        </div>
        <h2><?php echo $totalAdoptionRequests; ?></h2>
        <p>Adoption Requests</p>
        <span class="stat-note">Requests from all users</span>
    </div>

    <div class="stat-card">
        <div class="stat-top">
            <div class="stat-icon blue"><i class="fa-solid fa-bookmark"></i></div>
        </div>
        <h2><?php echo $totalSavedPets; ?></h2>
        <p>Saved Pets</p>
        <span class="stat-note">Total saved pet records</span>
    </div>

    <div class="stat-card">
        <div class="stat-top">
            <div class="stat-icon green"><i class="fa-solid fa-hand-holding-heart"></i></div>
        </div>
        <h2><?php echo $totalRescueReports; ?></h2>
        <p>Rescue Reports</p>
        <span class="stat-note">Reports from all users</span>
    </div>

    <div class="stat-card">
        <div class="stat-top">
            <div class="stat-icon orange"><i class="fa-solid fa-clock"></i></div>
        </div>
        <h2><?php echo $pendingApprovals; ?></h2>
        <p>Pending Approvals</p>
        <span class="stat-note">Pets waiting for approval</span>
    </div>

</section>

<?php else: ?>

<!-- EXISTING USER DASHBOARD STATISTICS -->
<section class="stats">

    <a href="pets.php" class="stat-card">
        <div class="stat-top">
            <div class="stat-icon green"><i class="fa-solid fa-paw"></i></div>
        </div>
        <h2><?php echo $availablePets; ?></h2>
        <p>Available Pets</p>
        <span class="stat-note">Pets waiting for a loving home</span>
    </a>

    <div class="stat-card">
        <div class="stat-top">
            <div class="stat-icon orange"><i class="fa-solid fa-heart"></i></div>
        </div>
        <h2><?php echo $myRequests; ?></h2>
        <p>My Adoption Requests</p>
        <span class="stat-note">Your adoption applications</span>
    </div>

    <a href="saved-pets.php" class="stat-card">
        <div class="stat-top">
            <div class="stat-icon pink"><i class="fa-solid fa-bookmark"></i></div>
        </div>
        <h2><?php echo $savedPets; ?></h2>
        <p>Saved Pets</p>
        <span class="stat-note">Your favourite animals · View Saved Pets →</span>
    </a>

    <div class="stat-card">
        <div class="stat-top">
            <div class="stat-icon blue"><i class="fa-solid fa-hand-holding-heart"></i></div>
        </div>
        <h2><?php echo $rescueCount; ?></h2>
        <p>Rescue Reports</p>
        <span class="stat-note">Your submitted rescue reports</span>
    </div>

</section>

<?php endif; ?>


    <?php if ($userRole !== 'admin'): ?>

    <!-- QUICK ACTIONS -->

    <div class="section-heading">
        <h3>Quick Actions</h3>
    </div>

    <section class="actions">

        <div class="action-card">
            <i class="fa-solid fa-magnifying-glass"></i>
            <h4>Find a Pet</h4>
            <p>Discover adorable pets looking for a loving family.</p>
            <a href="pets.php">Explore Pets →</a>
        </div>

        <div class="action-card">
            <i class="fa-solid fa-heart"></i>
            <h4>Adopt a Pet</h4>
            <p>Give a homeless animal a safe and happy home.</p>
            <a href="pets.php">Start Adoption →</a>
        </div>

        <div class="action-card">
            <i class="fa-solid fa-hand-holding-heart"></i>
            <h4>Report a Rescue</h4>
            <p>Help injured, lost or abandoned animals in need.</p>
            <a href="report-animal.php">Report Now →</a>
        </div>

    </section>

    <?php endif; ?>


    <?php if ($userRole !== 'admin'): ?>

    <!-- MY ADOPTION REQUESTS -->

    <section id="my-requests" class="adoption-section">

        <div class="section-heading">
            <h3>
                <i class="fa-solid fa-heart"></i>
                My Adoption Requests
            </h3>
        </div>

        <?php
        $myRequestResult = $conn->prepare(
            "SELECT ar.id, ar.status, ar.request_date,
                    p.pet_name, p.animal_type, p.image
             FROM adoption_requests ar
             LEFT JOIN pets p ON ar.pet_id = p.id
             WHERE ar.user_id = ?
             ORDER BY ar.id DESC"
        );

        $myRequestResult->bind_param("i", $userId);
        $myRequestResult->execute();
        $myRequestsData = $myRequestResult->get_result();
        ?>

        <div class="table-wrapper">

            <?php if ($myRequestsData->num_rows > 0): ?>

            <table class="data-table">

                <thead>
                    <tr>
                        <th>Pet</th>
                        <th>Request Date</th>
                        <th>Status</th>
                    </tr>
                </thead>

                <tbody>

                <?php while ($myRequest = $myRequestsData->fetch_assoc()): ?>

                    <tr>
                        <td>
                            <strong><?php echo h($myRequest['pet_name'] ?? 'Pet'); ?></strong>
                            <br>
                            <small><?php echo h($myRequest['animal_type'] ?? ''); ?></small>
                        </td>

                        <td><?php echo h($myRequest['request_date']); ?></td>

                        <td>
                            <span class="request-status status-<?php echo h($myRequest['status']); ?>">
                                <?php echo h($myRequest['status']); ?>
                            </span>
                        </td>
                    </tr>

                <?php endwhile; ?>

                </tbody>
            </table>

            <?php else: ?>

                <div class="no-data">
                    <i class="fa-solid fa-heart"></i>
                    <p>You have not submitted any adoption requests yet.</p>
                    <br>
                    <a href="pets.php">Find a Pet →</a>
                </div>

            <?php endif; ?>

        </div>

        <?php $myRequestResult->close(); ?>

    </section>

    <?php endif; ?>


    <!-- ADMIN SECTIONS -->

    <!-- MESSAGES RECEIVED -->

<section class="adoption-section" id="received-messages">

    <div class="section-heading">
        <h3>
            <i class="fa-solid fa-envelope"></i>
            Messages Received
        </h3>
    </div>

    <div class="table-wrapper">

        <?php if ($messagesResult && $messagesResult->num_rows > 0): ?>

            <?php while ($msg = $messagesResult->fetch_assoc()): ?>

                <div class="message-card">

                    <h4>
                        <i class="fa-solid fa-paw"></i>
                        <?php echo h($msg['pet_name'] ?? 'Pet'); ?>
                        -
                        <?php echo h($msg['subject']); ?>
                    </h4>

                    <div class="message-meta">
                        <strong>From:</strong>
                        <?php echo h($msg['sender_name'] ?? 'Unknown User'); ?>

                        &nbsp; | &nbsp;

                        <strong>Email:</strong>
                        <?php echo h($msg['sender_email'] ?? ''); ?>

                        <br>

                        <strong>Date:</strong>
                        <?php echo h($msg['created_at']); ?>
                    </div>

                    <p>
                        <strong>Message:</strong><br>
                        <?php echo nl2br(h($msg['message'])); ?>
                    </p>

                    <p>
                        <strong>Contact Number:</strong>
                        <?php echo h($msg['contact_number'] ?? 'Not provided'); ?>
                    </p>

                    <span class="message-status">
                        <?php echo h($msg['status']); ?>
                    </span>

                    <?php if (!empty($msg['owner_reply'])): ?>

                        <div class="owner-reply">
                            <strong>
                                <i class="fa-solid fa-reply"></i>
                                Your Reply
                            </strong>

                            <p>
                                <?php echo nl2br(h($msg['owner_reply'])); ?>
                            </p>
                        </div>

                    <?php endif; ?>

                </div>

            <?php endwhile; ?>

        <?php else: ?>

            <div class="no-data">
                <i class="fa-solid fa-envelope-open"></i>
                <p>You haven't received any messages yet.</p>
            </div>

        <?php endif; ?>

    </div>

</section>

    <?php if ($userRole === 'admin'): ?>

    <!-- ADMIN PENDING PET SUBMISSIONS -->

<section class="manage-pets" id="pending-pets">

    <div class="section-heading">
        <h3>
            <i class="fa-solid fa-clock"></i>
            Pending Pet Submissions
        </h3>
    </div>

    <?php if (isset($_GET['pet_approval_success'])): ?>

        <div class="notice notice-success">
            <i class="fa-solid fa-circle-check"></i>

            <?php if ($_GET['pet_approval_success'] === 'approved'): ?>
                Pet submission approved successfully!
            <?php else: ?>
                Pet submission rejected successfully!
            <?php endif; ?>
        </div>

    <?php endif; ?>

    <?php if (isset($_GET['pet_error'])): ?>

        <div class="notice notice-error">
            <i class="fa-solid fa-circle-exclamation"></i>
            Unable to process this pet submission.
        </div>

    <?php endif; ?>

    <div class="table-wrapper">

        <?php if ($pendingPetsResult && $pendingPetsResult->num_rows > 0): ?>

        <table class="data-table">

            <thead>
                <tr>
                    <th>Image</th>
                    <th>Pet Details</th>
                    <th>Submitted By</th>
                    <th>Description</th>
                    <th>Location</th>
                    <th>Action</th>
                </tr>
            </thead>

            <tbody>

            <?php while ($pendingPet = $pendingPetsResult->fetch_assoc()): ?>

                <tr>

                    <td>
                        <?php if (!empty($pendingPet['image'])): ?>
                            <img
                                src="<?php echo h($pendingPet['image']); ?>"
                                alt="Pet">
                        <?php else: ?>
                            <i class="fa-solid fa-paw"></i>
                        <?php endif; ?>
                    </td>

                    <td>
                        <strong><?php echo h($pendingPet['pet_name']); ?></strong>
                        <br>
                        <small>
                            <?php echo h($pendingPet['animal_type']); ?>
                            ·
                            <?php echo h($pendingPet['breed'] ?? 'Unknown'); ?>
                        </small>
                        <br>
                        <small>
                            Age: <?php echo h($pendingPet['age'] ?? 'N/A'); ?>
                        </small>
                    </td>

                    <td>
                        <strong>
                            <?php echo h($pendingPet['submitter_name'] ?? 'Unknown User'); ?>
                        </strong>
                        <br>
                        <small>
                            <?php echo h($pendingPet['submitter_email'] ?? ''); ?>
                        </small>
                    </td>

                    <td>
                        <?php echo h($pendingPet['description']); ?>
                    </td>

                    <td>
                        <?php echo h($pendingPet['location']); ?>
                    </td>

                    <td style="min-width:160px;">

                        <form method="POST"
                              style="display:inline-block;"
                              onsubmit="return confirm('Approve this pet submission?');">

                            <input type="hidden"
                                   name="pet_id"
                                   value="<?php echo (int)$pendingPet['id']; ?>">

                            <input type="hidden"
                                   name="csrf_token"
                                   value="<?php echo h($_SESSION['csrf_token']); ?>">

                            <button type="submit"
                                    name="pet_approval_action"
                                    value="approve"
                                    class="approve-btn">

                                <i class="fa-solid fa-check"></i>
                                Approve

                            </button>

                        </form>

                        <form method="POST"
                              style="display:inline-block;"
                              onsubmit="return confirm('Reject this pet submission?');">

                            <input type="hidden"
                                   name="pet_id"
                                   value="<?php echo (int)$pendingPet['id']; ?>">

                            <input type="hidden"
                                   name="csrf_token"
                                   value="<?php echo h($_SESSION['csrf_token']); ?>">

                            <button type="submit"
                                    name="pet_approval_action"
                                    value="reject"
                                    class="reject-btn">

                                <i class="fa-solid fa-xmark"></i>
                                Reject

                            </button>

                        </form>

                    </td>

                </tr>

            <?php endwhile; ?>

            </tbody>

        </table>

        <?php else: ?>

            <div class="no-data">
                <i class="fa-solid fa-circle-check"></i>
                <p>No pending pet submissions.</p>
            </div>

        <?php endif; ?>

    </div>

</section>

    <!-- ADMIN MANAGE PETS -->

    <section class="manage-pets" id="manage-pets">

        <div class="section-heading">
            <h3>
                <i class="fa-solid fa-paw"></i>
                Manage Pets
            </h3>

            <a href="add-pet.php">
                <i class="fa-solid fa-plus"></i>
                Add New Pet
            </a>
        </div>

        <?php if (isset($_GET['deleted'])): ?>
            <div class="notice notice-success">
                <i class="fa-solid fa-circle-check"></i>
                Pet successfully deleted!
            </div>
        <?php endif; ?>

        <div class="table-wrapper">

            <?php if ($petsResult && $petsResult->num_rows > 0): ?>

            <table class="data-table">

                <thead>
                    <tr>
                        <th>Image</th>
                        <th>Pet Name</th>
                        <th>Animal Type</th>
                        <th>Breed</th>
                        <th>Age</th>
                        <th>Status</th>
                        <th>Action</th>
                    </tr>
                </thead>

                <tbody>

                <?php while ($pet = $petsResult->fetch_assoc()): ?>

                    <tr>
                        <td>
                            <?php if (!empty($pet['image'])): ?>
                                <img src="<?php echo h($pet['image']); ?>" alt="Pet">
                            <?php else: ?>
                                <i class="fa-solid fa-paw"></i>
                            <?php endif; ?>
                        </td>

                        <td><strong><?php echo h($pet['pet_name']); ?></strong></td>
                        <td><?php echo h($pet['animal_type']); ?></td>
                        <td><?php echo h($pet['breed'] ?? 'N/A'); ?></td>
                        <td><?php echo h($pet['age'] ?? 'N/A'); ?></td>

                        <td>
                            <span class="status-label">
                                <?php echo h($pet['status']); ?>
                            </span>
                        </td>

                        <td style="white-space:nowrap;">

                            <a href="edit-pet.php?id=<?php echo (int)$pet['id']; ?>"
                               class="edit-btn">
                                <i class="fa-solid fa-pen-to-square"></i>
                                Edit
                            </a>

                            <form action="delete-pet.php"
                                  method="POST"
                                  style="display:inline-block;"
                                  onsubmit="return confirm('Are you sure you want to delete this pet?');">

                                <input type="hidden" name="pet_id"
                                       value="<?php echo (int)$pet['id']; ?>">

                                <input type="hidden" name="csrf_token"
                                       value="<?php echo h($_SESSION['csrf_token']); ?>">

                                <button type="submit" class="delete-btn">
                                    <i class="fa-solid fa-trash"></i>
                                    Delete
                                </button>
                            </form>

                        </td>
                    </tr>

                <?php endwhile; ?>

                </tbody>
            </table>

            <?php else: ?>

                <div class="no-data">
                    <i class="fa-solid fa-paw"></i>
                    <p>No pets have been added yet.</p>
                </div>

            <?php endif; ?>

        </div>

    </section>


    <!-- ADMIN ADOPTION REQUEST MANAGEMENT -->

    <section class="adoption-section" id="adoption-requests">

        <div class="section-heading">
            <h3>
                <i class="fa-solid fa-clipboard-list"></i>
                Adoption Requests Management
            </h3>
        </div>

        <?php if (isset($_GET['request_success'])): ?>

            <div class="notice notice-success">
                <i class="fa-solid fa-circle-check"></i>

                <?php if ($_GET['request_success'] === 'approved'): ?>
                    Adoption request approved successfully!
                    The pet has been marked as adopted.
                <?php else: ?>
                    Adoption request rejected successfully.
                <?php endif; ?>
            </div>

        <?php endif; ?>

        <?php if (isset($_GET['request_error'])): ?>

            <div class="notice notice-error">
                <i class="fa-solid fa-circle-exclamation"></i>
                Unable to process this request. It may already have been processed or the pet is no longer available.
            </div>

        <?php endif; ?>

        <div class="table-wrapper">

            <?php if ($adoptionRequestsResult && $adoptionRequestsResult->num_rows > 0): ?>

            <table class="data-table">

                <thead>
                    <tr>
                        <th>Request ID</th>
                        <th>Applicant</th>
                        <th>Pet</th>
                        <th>Request Date</th>
                        <th>Details</th>
                        <th>Status</th>
                        <th>Action</th>
                    </tr>
                </thead>

                <tbody>

                <?php while ($request = $adoptionRequestsResult->fetch_assoc()): ?>

                    <tr>

                        <td>#<?php echo (int)$request['id']; ?></td>

                        <td>
                            <strong><?php echo h($request['applicant_name']); ?></strong>
                            <br>
                            <small><?php echo h($request['applicant_email']); ?></small>
                        </td>

                        <td>
                            <div class="request-pet">

                                <?php if (!empty($request['pet_image'])): ?>
                                    <img src="<?php echo h($request['pet_image']); ?>" alt="Pet">
                                <?php endif; ?>

                                <div>
                                    <strong><?php echo h($request['pet_name'] ?? 'Pet unavailable'); ?></strong>
                                    <span><?php echo h($request['animal_type'] ?? ''); ?></span>
                                </div>

                            </div>
                        </td>

                        <td><?php echo h($request['request_date']); ?></td>

                        <td>
                            <details class="details-box">

                                <summary>
                                    <i class="fa-solid fa-eye"></i>
                                    View Full Details
                                </summary>

                                <p><strong>Applicant:</strong> <?php echo h($request['applicant_name']); ?></p>
                                <p><strong>Email:</strong> <?php echo h($request['applicant_email']); ?></p>
                                <p><strong>Phone:</strong> <?php echo h($request['phone']); ?></p>
                                <p><strong>Address:</strong> <?php echo h($request['address']); ?></p>
                                <p><strong>City:</strong> <?php echo h($request['city']); ?></p>
                                <p><strong>Occupation:</strong> <?php echo h($request['occupation']); ?></p>
                                <p><strong>Home Type:</strong> <?php echo h($request['home_type']); ?></p>
                                <p><strong>Previous Pet Experience:</strong> <?php echo h($request['previous_pet']); ?></p>
                                <p>
                                    <strong>Adoption Reason:</strong><br>
                                    <?php echo nl2br(h($request['reason'])); ?>
                                </p>

                            </details>
                        </td>

                        <td>
                            <span class="request-status status-<?php echo h($request['status']); ?>">
                                <?php echo h($request['status']); ?>
                            </span>
                        </td>

                        <td style="min-width:140px;">

                            <?php if ($request['status'] === 'pending'): ?>

                                <form method="POST"
                                      style="display:inline-block;"
                                      onsubmit="return confirm('Are you sure you want to approve this adoption request?');">

                                    <input type="hidden" name="request_id"
                                           value="<?php echo (int)$request['id']; ?>">

                                    <input type="hidden" name="csrf_token"
                                           value="<?php echo h($_SESSION['csrf_token']); ?>">

                                    <button type="submit"
                                            name="adoption_action"
                                            value="approve"
                                            class="approve-btn">
                                        <i class="fa-solid fa-check"></i>
                                        Approve
                                    </button>
                                </form>

                                <form method="POST"
                                      style="display:inline-block;"
                                      onsubmit="return confirm('Are you sure you want to reject this request?');">

                                    <input type="hidden" name="request_id"
                                           value="<?php echo (int)$request['id']; ?>">

                                    <input type="hidden" name="csrf_token"
                                           value="<?php echo h($_SESSION['csrf_token']); ?>">

                                    <button type="submit"
                                            name="adoption_action"
                                            value="reject"
                                            class="reject-btn">
                                        <i class="fa-solid fa-xmark"></i>
                                        Reject
                                    </button>
                                </form>

                            <?php else: ?>
                                <small>Already processed</small>
                            <?php endif; ?>

                        </td>

                    </tr>

                <?php endwhile; ?>

                </tbody>
            </table>

            <?php else: ?>

                <div class="no-data">
                    <i class="fa-solid fa-clipboard-list"></i>
                    <p>No adoption requests have been submitted yet.</p>
                </div>

            <?php endif; ?>

        </div>

    </section>


    <!-- NEW: ADMIN RESCUE REPORT MANAGEMENT -->

    <section class="rescue-section" id="manage-rescue-reports">

        <div class="section-heading">
            <h3>
                <i class="fa-solid fa-hand-holding-heart"></i>
                Rescue Reports Management
            </h3>
        </div>

        <?php if (isset($_GET['rescue_updated'])): ?>
            <div class="notice notice-success">
                <i class="fa-solid fa-circle-check"></i>
                Rescue report status updated successfully!
            </div>
        <?php endif; ?>

        <?php if (isset($_GET['rescue_error'])): ?>
            <div class="notice notice-error">
                <i class="fa-solid fa-circle-exclamation"></i>
                Unable to update rescue report.
            </div>
        <?php endif; ?>

        <div class="table-wrapper">

            <?php if ($rescueReportsResult && $rescueReportsResult->num_rows > 0): ?>

            <table class="data-table">

                <thead>
                    <tr>
                        <th>Report ID</th>
                        <th>Image</th>
                        <th>Animal Type</th>
                        <th>Description</th>
                        <th>Location</th>
                        <th>Contact</th>
                        <th>Reported Date</th>
                        <th>Status</th>
                        <th>Manage</th>
                    </tr>
                </thead>

                <tbody>

                <?php while ($report = $rescueReportsResult->fetch_assoc()): ?>

                    <?php
                    $rescueImage = $report['image'] ?? '';
                    $currentRescueStatus = $report['status'] ?? 'pending';

                    $rescueStatusClass = [
                        'pending' => 'rescue-pending',
                        'in_progress' => 'rescue-in-progress',
                        'rescued' => 'rescue-rescued',
                        'closed' => 'rescue-closed'
                    ];

                    $statusClass = $rescueStatusClass[$currentRescueStatus]
                        ?? 'rescue-pending';
                    ?>

                    <tr>

                        <td>#<?php echo (int)$report['id']; ?></td>

                        <td>
                            <?php if (
                                !empty($rescueImage) &&
                                file_exists(__DIR__ . '/' . $rescueImage)
                            ): ?>
                                <img
                                    src="<?php echo h($rescueImage); ?>"
                                    class="rescue-image"
                                    alt="Rescue animal">
                            <?php else: ?>
                                <i class="fa-solid fa-paw"></i>
                            <?php endif; ?>
                        </td>

                        <td><strong><?php echo h($report['animal_type']); ?></strong></td>

                        <td><?php echo h($report['description']); ?></td>

                        <td><?php echo h($report['location']); ?></td>

                        <td><?php echo h($report['contact_number']); ?></td>

                        <td><?php echo h($report['reported_at']); ?></td>

                        <td>
                            <span class="rescue-status <?php echo h($statusClass); ?>">
                                <?php echo h(str_replace('_', ' ', $currentRescueStatus)); ?>
                            </span>
                        </td>

                        <td>

                            <form
                                method="POST"
                                action="update-rescue.php"
                                class="rescue-update-form"
                                onsubmit="return confirm('Are you sure you want to update this rescue report?');">

                                <input type="hidden"
                                       name="report_id"
                                       value="<?php echo (int)$report['id']; ?>">

                                <input type="hidden"
                                       name="csrf_token"
                                       value="<?php echo h($_SESSION['csrf_token']); ?>">

                                <select name="status" required>

                                    <option value="pending"
                                        <?php echo $currentRescueStatus === 'pending' ? 'selected' : ''; ?>>
                                        Pending
                                    </option>

                                    <option value="in_progress"
                                        <?php echo $currentRescueStatus === 'in_progress' ? 'selected' : ''; ?>>
                                        In Progress
                                    </option>

                                    <option value="rescued"
                                        <?php echo $currentRescueStatus === 'rescued' ? 'selected' : ''; ?>>
                                        Rescued
                                    </option>

                                    <option value="closed"
                                        <?php echo $currentRescueStatus === 'closed' ? 'selected' : ''; ?>>
                                        Closed
                                    </option>

                                </select>

                                <button type="submit">
                                    <i class="fa-solid fa-check"></i>
                                    Update
                                </button>

                            </form>

                        </td>

                    </tr>

                <?php endwhile; ?>

                </tbody>
            </table>

            <?php else: ?>

                <div class="no-data">
                    <i class="fa-solid fa-hand-holding-heart"></i>
                    <p>No rescue reports have been submitted yet.</p>
                </div>

            <?php endif; ?>

        </div>

    </section>

    <?php endif; ?>


    <!-- FEATURED PETS -->

    <div class="section-heading">
        <h3>Meet Our Lovely Pets 🐾</h3>
        <a href="pets.php">View All →</a>
    </div>

    <section class="pet-grid">

        <?php if ($featuredPetsResult && $featuredPetsResult->num_rows > 0): ?>

            <?php while ($pet = $featuredPetsResult->fetch_assoc()): ?>

                <div class="pet-card">

                    <?php if (!empty($pet['image'])): ?>

                        <img
                            src="<?php echo h($pet['image']); ?>"
                            alt="<?php echo h($pet['pet_name']); ?>">

                    <?php else: ?>

                        <div style="
                            height:175px;
                            background:#e0f1e7;
                            display:grid;
                            place-items:center;
                            color:#39816c;
                            font-size:45px;">
                            <i class="fa-solid fa-paw"></i>
                        </div>

                    <?php endif; ?>

                    <div class="pet-info">

                        <h4><?php echo h($pet['pet_name']); ?></h4>

                        <p>
                            <?php echo h($pet['animal_type']); ?>
                            ·
                            <?php echo h($pet['breed'] ?? 'Unknown Breed'); ?>
                            ·
                            <?php echo h($pet['age'] ?? 'Age unknown'); ?>
                        </p>
                        <a href="pet-details.php?id=<?php echo (int)$pet['id']; ?>">
    Meet <?php echo h($pet['pet_name']); ?>
</a>


                    </div>

                </div>

            <?php endwhile; ?>

        <?php else: ?>

            <div class="no-data">
                <i class="fa-solid fa-paw"></i>
                <p>No pets added yet. New pets will appear here!</p>
            </div>

        <?php endif; ?>

    </section>


    <!-- BOTTOM MESSAGE -->

    <div class="bottom-message">

        <i class="fa-solid fa-heart"></i>

        <div>
            <h4>Small acts of kindness make a big difference!</h4>
            <p>Thank you for being part of the PetCare Connect community.</p>
        </div>

    </div>

</main>
</div>

</body>
</html>