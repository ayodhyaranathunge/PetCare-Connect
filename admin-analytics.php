
<?php
session_start();

require_once __DIR__ . '/config/db.php';

/* ==========================================
   ADMIN ACCESS PROTECTION
========================================== */

if (!isset($_SESSION['user_id'])) {
    header("Location: login.php");
    exit;
}

if (($_SESSION['user_role'] ?? '') !== 'admin') {
    http_response_code(403);
    exit("Access Denied! Admins only.");
}

$userName = $_SESSION['user_name'] ?? 'Admin';

function h($value) {
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

/* ==========================================
   DATABASE COUNT HELPER
========================================== */

function getCount($conn, $sql) {
    $result = $conn->query($sql);

    if ($result) {
        $row = $result->fetch_assoc();
        return (int)($row['total'] ?? 0);
    }

    return 0;
}

/* ==========================================
   MAIN STATISTICS
========================================== */

$totalUsers = getCount($conn, "SELECT COUNT(*) AS total FROM users");

$totalPets = getCount($conn, "SELECT COUNT(*) AS total FROM pets");

$totalAdoptionRequests = getCount(
    $conn,
    "SELECT COUNT(*) AS total FROM adoption_requests"
);

$totalRescueReports = getCount(
    $conn,
    "SELECT COUNT(*) AS total FROM rescue_reports"
);

$totalSavedPets = getCount(
    $conn,
    "SELECT COUNT(*) AS total FROM saved_pets"
);

$availablePets = getCount(
    $conn,
    "SELECT COUNT(*) AS total FROM pets
     WHERE status = 'available'
     AND approval_status = 'approved'"
);

$adoptedPets = getCount(
    $conn,
    "SELECT COUNT(*) AS total FROM pets
     WHERE status = 'adopted'"
);

$pendingPetApprovals = getCount(
    $conn,
    "SELECT COUNT(*) AS total FROM pets
     WHERE approval_status = 'pending'"
);

$pendingAdoptions = getCount(
    $conn,
    "SELECT COUNT(*) AS total FROM adoption_requests
     WHERE status = 'pending'"
);

$pendingRescues = getCount(
    $conn,
    "SELECT COUNT(*) AS total FROM rescue_reports
     WHERE status = 'pending'"
);

/* ==========================================
   PETS BY ANIMAL TYPE
========================================== */

$animalLabels = [];
$animalValues = [];

$animalResult = $conn->query(
    "SELECT animal_type, COUNT(*) AS total
     FROM pets
     GROUP BY animal_type
     ORDER BY total DESC"
);

if ($animalResult) {
    while ($row = $animalResult->fetch_assoc()) {
        $animalLabels[] = $row['animal_type'] ?: 'Other';
        $animalValues[] = (int)$row['total'];
    }
}

/* ==========================================
   ADOPTION REQUEST STATUS
========================================== */

$adoptionStatusLabels = [];
$adoptionStatusValues = [];

$statusResult = $conn->query(
    "SELECT status, COUNT(*) AS total
     FROM adoption_requests
     GROUP BY status"
);

if ($statusResult) {
    while ($row = $statusResult->fetch_assoc()) {
        $adoptionStatusLabels[] = ucfirst($row['status']);
        $adoptionStatusValues[] = (int)$row['total'];
    }
}

/* ==========================================
   MONTHLY ADOPTION REQUESTS - LAST 6 MONTHS
========================================== */

$monthLabels = [];
$monthValues = [];

for ($i = 5; $i >= 0; $i--) {
    $monthLabels[] = date('M Y', strtotime("-$i months"));
    $monthValues[date('Y-m', strtotime("-$i months"))] = 0;
}

$monthlyResult = $conn->query(
    "SELECT
        DATE_FORMAT(request_date, '%Y-%m') AS month_key,
        COUNT(*) AS total
     FROM adoption_requests
     WHERE request_date >= DATE_FORMAT(
         DATE_SUB(CURDATE(), INTERVAL 5 MONTH), '%Y-%m-01'
     )
     GROUP BY DATE_FORMAT(request_date, '%Y-%m')
     ORDER BY month_key"
);

if ($monthlyResult) {
    while ($row = $monthlyResult->fetch_assoc()) {
        if (isset($monthValues[$row['month_key']])) {
            $monthValues[$row['month_key']] = (int)$row['total'];
        }
    }
}

$monthValues = array_values($monthValues);

/* ==========================================
   RECENT ACTIVITIES
========================================== */

$recentActivities = [];

$activityResult = $conn->query(
    "SELECT * FROM (
        SELECT
            'Pet Submission' AS activity_type,
            pet_name AS description,
            created_at AS activity_date,
            approval_status AS activity_status
        FROM pets

        UNION ALL

        SELECT
            'Adoption Request' AS activity_type,
            CONCAT('Adoption request for ', p.pet_name) AS description,
            ar.request_date AS activity_date,
            ar.status AS activity_status
        FROM adoption_requests ar
        LEFT JOIN pets p ON ar.pet_id = p.id

        UNION ALL

        SELECT
            'Rescue Report' AS activity_type,
            CONCAT('Rescue report - ', animal_type) AS description,
            reported_at AS activity_date,
            status AS activity_status
        FROM rescue_reports
    ) AS activities
    ORDER BY activity_date DESC
    LIMIT 8"
);

if ($activityResult) {
    while ($row = $activityResult->fetch_assoc()) {
        $recentActivities[] = $row;
    }
}

?>

<!DOCTYPE html>
<html lang="en">
<head>

<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">

<title>PetCare Connect | Admin Reports & Analytics</title>

<link rel="stylesheet"
href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">

<link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;500;600;700;800&display=swap" rel="stylesheet">

<script src="https://cdn.jsdelivr.net/npm/chart.js"></script>

<style>

* {
    margin: 0;
    padding: 0;
    box-sizing: border-box;
    font-family: 'Poppins', sans-serif;
}

body {
    background: #f5f7f6;
    color: #263b39;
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
    margin-top: 55px;
}

/* MAIN CONTENT */

.main-content {
    flex: 1;
    min-width: 0;
    padding: 30px 35px;
}

.topbar {
    display: flex;
    justify-content: space-between;
    align-items: center;
    margin-bottom: 30px;
    gap: 15px;
}

.topbar h2 {
    font-size: 23px;
    font-weight: 700;
}

.topbar p {
    font-size: 12px;
    color: #899694;
    margin-top: 5px;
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
    font-size: 18px;
}

.profile-info strong {
    font-size: 13px;
}

.profile-info span {
    display: block;
    font-size: 11px;
    color: #87938e;
}

/* PAGE HEADING */

.page-heading {
    margin-bottom: 23px;
}

.page-heading h1 {
    font-size: 21px;
    font-weight: 700;
    margin-bottom: 5px;
}

.page-heading p {
    color: #8a9692;
    font-size: 12px;
}

/* STAT CARDS */

.stats-grid {
    display: grid;
    grid-template-columns: repeat(4, minmax(0, 1fr));
    gap: 20px;
    margin-bottom: 27px;
}

.stat-card {
    background: #fff;
    padding: 22px;
    border-radius: 17px;
    box-shadow: 0 5px 20px rgba(30, 60, 50, 0.06);
    border: 1px solid #edf1ee;
    transition: 0.3s;
}

.stat-card:hover {
    transform: translateY(-4px);
    box-shadow: 0 10px 25px rgba(30, 60, 50, 0.11);
}

.stat-top {
    display: flex;
    justify-content: space-between;
    align-items: center;
    margin-bottom: 17px;
}

.stat-icon {
    width: 46px;
    height: 46px;
    border-radius: 13px;
    display: grid;
    place-items: center;
    font-size: 19px;
}

.stat-card h3 {
    font-size: 26px;
    font-weight: 700;
    margin-bottom: 4px;
}

.stat-card p {
    color: #8b9692;
    font-size: 12px;
}

.stat-note {
    font-size: 10px;
    margin-top: 12px;
    color: #71817c;
}

.green .stat-icon {
    background: #e1f4e9;
    color: #26965b;
}

.orange .stat-icon {
    background: #fff0df;
    color: #ed9638;
}

.pink .stat-icon {
    background: #ffe8ef;
    color: #e45b85;
}

.blue .stat-icon {
    background: #e6efff;
    color: #5485dc;
}

.purple .stat-icon {
    background: #f0eaff;
    color: #8763d5;
}

.teal .stat-icon {
    background: #e0f5f1;
    color: #249b8b;
}

/* CHART GRID */

.chart-grid {
    display: grid;
    grid-template-columns: 1.55fr 1fr;
    gap: 22px;
    margin-bottom: 25px;
}

.chart-card {
    background: #fff;
    border-radius: 18px;
    padding: 23px;
    box-shadow: 0 5px 20px rgba(30, 60, 50, 0.06);
    border: 1px solid #edf1ee;
    min-width: 0;
}

.card-heading {
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 10px;
    margin-bottom: 22px;
}

.card-heading h3 {
    font-size: 15px;
    font-weight: 600;
}

.card-heading p {
    color: #929d99;
    font-size: 10px;
    margin-top: 4px;
}

.chart-area {
    position: relative;
    height: 280px;
}

/* OVERVIEW */

.overview-grid {
    display: grid;
    grid-template-columns: repeat(3, minmax(0, 1fr));
    gap: 18px;
    margin-bottom: 25px;
}

.overview-card {
    background: #fff;
    border-radius: 16px;
    padding: 20px;
    box-shadow: 0 5px 18px rgba(30, 60, 50, 0.05);
    border: 1px solid #edf1ee;
}

.overview-card .overview-icon {
    font-size: 18px;
    margin-bottom: 12px;
}

.overview-card h4 {
    font-size: 12px;
    color: #82908b;
    font-weight: 500;
}

.overview-card strong {
    display: block;
    font-size: 23px;
    margin-top: 5px;
}

.overview-card small {
    color: #9aa49f;
    font-size: 10px;
}

/* RECENT ACTIVITY */

.activity-card {
    background: #fff;
    border-radius: 18px;
    padding: 23px;
    box-shadow: 0 5px 20px rgba(30, 60, 50, 0.06);
    border: 1px solid #edf1ee;
    margin-bottom: 25px;
}

.activity-card h3 {
    font-size: 15px;
    margin-bottom: 20px;
}

.table-wrap {
    width: 100%;
    overflow-x: auto;
}

table {
    width: 100%;
    border-collapse: collapse;
    min-width: 650px;
}

th {
    text-align: left;
    color: #899690;
    font-size: 10px;
    font-weight: 600;
    padding: 13px 12px;
    background: #f8faf9;
}

td {
    padding: 15px 12px;
    border-bottom: 1px solid #f0f2f0;
    font-size: 11px;
    color: #53635e;
}

td strong {
    color: #314a43;
}

.status {
    display: inline-block;
    padding: 5px 10px;
    border-radius: 20px;
    font-size: 9px;
    font-weight: 600;
    background: #edf1ef;
    color: #63716c;
}

.status.pending {
    background: #fff1dc;
    color: #c17a20;
}

.status.approved,
.status.adopted,
.status.resolved {
    background: #e2f5e9;
    color: #23834d;
}

.status.rejected {
    background: #ffe7e7;
    color: #d04c4c;
}

.status.available {
    background: #e4f2ff;
    color: #387ab5;
}

.empty-state {
    text-align: center;
    padding: 30px;
    color: #98a39e;
    font-size: 12px;
}

/* QUICK LINKS */

.quick-links {
    display: flex;
    flex-wrap: wrap;
    gap: 12px;
    margin-bottom: 25px;
}

.quick-links a {
    display: inline-flex;
    align-items: center;
    gap: 9px;
    background: #fff;
    padding: 12px 17px;
    border-radius: 10px;
    font-size: 11px;
    font-weight: 600;
    color: #315b50;
    border: 1px solid #e8efeb;
    transition: 0.3s;
}

.quick-links a:hover {
    background: #173e3c;
    color: #fff;
}

/* FOOTER */

.footer {
    text-align: center;
    color: #9aa49f;
    font-size: 10px;
    padding: 18px 0 5px;
}

/* RESPONSIVE */

@media(max-width: 1150px) {
    .stats-grid {
        grid-template-columns: repeat(2, minmax(0, 1fr));
    }

    .chart-grid {
        grid-template-columns: 1fr;
    }
}

@media(max-width: 850px) {
    .sidebar {
        width: 210px;
    }

    .main-content {
        padding: 25px 20px;
    }

    .overview-grid {
        grid-template-columns: repeat(2, minmax(0, 1fr));
    }
}

@media(max-width: 650px) {
    .dashboard {
        display: block;
    }

    .sidebar {
        width: 100%;
        padding: 18px;
    }

    .logo {
        margin-bottom: 18px;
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
        padding: 9px 11px;
        font-size: 11px;
    }

    .sidebar-bottom {
        margin-top: 15px;
    }

    .main-content {
        padding: 22px 15px;
    }

    .topbar {
        align-items: flex-start;
    }

    .topbar h2 {
        font-size: 18px;
    }

    .stats-grid {
        gap: 12px;
    }

    .stat-card {
        padding: 16px;
    }

    .stat-card h3 {
        font-size: 22px;
    }

    .overview-grid {
        grid-template-columns: 1fr;
    }

    .chart-area {
        height: 240px;
    }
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

            <li>
                <a href="dashboard.php">
                    <i class="fa-solid fa-gauge-high"></i>
                    Dashboard
                </a>
            </li>

            <li class="active">
                <a href="admin-analytics.php">
                    <i class="fa-solid fa-chart-line"></i>
                    Reports & Analytics
                </a>
            </li>

            <li>
                <a href="dashboard.php#manage-pets">
                    <i class="fa-solid fa-paw"></i>
                    Manage Pets
                </a>
            </li>

            <li>
                <a href="dashboard.php#pending-pets">
                    <i class="fa-solid fa-clipboard-check"></i>
                    Pet Approvals
                </a>
            </li>

            <li>
                <a href="dashboard.php#adoption-requests">
                    <i class="fa-solid fa-file-circle-check"></i>
                    Adoption Requests
                </a>
            </li>

            <li>
                <a href="dashboard.php#manage-rescue-reports">
                    <i class="fa-solid fa-triangle-exclamation"></i>
                    Rescue Reports
                </a>
            </li>

        </ul>

        <div class="sidebar-bottom">

            <p class="menu-label">ACCOUNT</p>

            <ul>
                <li>
                    <a href="index.php">
                        <i class="fa-solid fa-house"></i>
                        Visit Website
                    </a>
                </li>

                <li>
                    <a href="logout.php">
                        <i class="fa-solid fa-right-from-bracket"></i>
                        Logout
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
                <h2>Admin Reports & Analytics</h2>
                <p>Monitor your PetCare Connect website performance</p>
            </div>

            <div class="profile">

                <div class="profile-icon">
                    <i class="fa-solid fa-user-shield"></i>
                </div>

                <div class="profile-info">
                    <strong><?php echo h($userName); ?></strong>
                    <span>Administrator</span>
                </div>

            </div>

        </div>


        <!-- PAGE HEADING -->

        <div class="page-heading">

            <h1>Analytics Overview</h1>

            <p>
                Here is an overview of your pet adoption and animal rescue platform.
            </p>

        </div>


        <!-- STATISTICS CARDS -->

        <section class="stats-grid">

            <div class="stat-card green">

                <div class="stat-top">
                    <div class="stat-icon">
                        <i class="fa-solid fa-users"></i>
                    </div>
                    <i class="fa-solid fa-arrow-up-right-from-square" style="color:#c4d7ce;font-size:13px;"></i>
                </div>

                <h3><?php echo number_format($totalUsers); ?></h3>
                <p>Total Users</p>
                <div class="stat-note">Registered website users</div>

            </div>


            <div class="stat-card orange">

                <div class="stat-top">
                    <div class="stat-icon">
                        <i class="fa-solid fa-paw"></i>
                    </div>
                    <i class="fa-solid fa-arrow-up-right-from-square" style="color:#c4d7ce;font-size:13px;"></i>
                </div>

                <h3><?php echo number_format($totalPets); ?></h3>
                <p>Total Pets</p>
                <div class="stat-note">All pets added to the platform</div>

            </div>


            <div class="stat-card pink">

                <div class="stat-top">
                    <div class="stat-icon">
                        <i class="fa-solid fa-file-circle-check"></i>
                    </div>
                    <i class="fa-solid fa-arrow-up-right-from-square" style="color:#c4d7ce;font-size:13px;"></i>
                </div>

                <h3><?php echo number_format($totalAdoptionRequests); ?></h3>
                <p>Adoption Requests</p>
                <div class="stat-note">Total adoption applications</div>

            </div>


            <div class="stat-card blue">

                <div class="stat-top">
                    <div class="stat-icon">
                        <i class="fa-solid fa-triangle-exclamation"></i>
                    </div>
                    <i class="fa-solid fa-arrow-up-right-from-square" style="color:#c4d7ce;font-size:13px;"></i>
                </div>

                <h3><?php echo number_format($totalRescueReports); ?></h3>
                <p>Rescue Reports</p>
                <div class="stat-note">Total animal rescue reports</div>

            </div>

        </section>


        <!-- CHARTS -->

        <section class="chart-grid">

            <!-- MONTHLY ADOPTIONS -->

            <div class="chart-card">

                <div class="card-heading">
                    <div>
                        <h3>Adoption Requests Overview</h3>
                        <p>Monthly adoption requests during the last 6 months</p>
                    </div>

                    <i class="fa-solid fa-chart-line" style="color:#36776b;"></i>
                </div>

                <div class="chart-area">
                    <canvas id="adoptionChart"></canvas>
                </div>

            </div>


            <!-- PET CATEGORIES -->

            <div class="chart-card">

                <div class="card-heading">
                    <div>
                        <h3>Pets by Animal Type</h3>
                        <p>Distribution of pets on the platform</p>
                    </div>

                    <i class="fa-solid fa-chart-pie" style="color:#36776b;"></i>
                </div>

                <div class="chart-area">
                    <canvas id="petChart"></canvas>
                </div>

            </div>

        </section>


        <!-- ADOPTION STATUS CHART -->

        <section class="chart-grid">

            <div class="chart-card">

                <div class="card-heading">
                    <div>
                        <h3>Adoption Request Status</h3>
                        <p>Overview of submitted adoption applications</p>
                    </div>

                    <i class="fa-solid fa-chart-doughnut" style="color:#36776b;"></i>
                </div>

                <div class="chart-area">
                    <canvas id="statusChart"></canvas>
                </div>

            </div>


            <!-- PLATFORM OVERVIEW -->

            <div class="chart-card">

                <div class="card-heading">
                    <div>
                        <h3>Platform Overview</h3>
                        <p>Current website activity summary</p>
                    </div>

                    <i class="fa-solid fa-chart-column" style="color:#36776b;"></i>
                </div>

                <div class="overview-grid" style="grid-template-columns:repeat(2,minmax(0,1fr));">

                    <div class="overview-card">
                        <div class="overview-icon" style="color:#26965b;">
                            <i class="fa-solid fa-check-circle"></i>
                        </div>
                        <h4>Available Pets</h4>
                        <strong><?php echo number_format($availablePets); ?></strong>
                        <small>Approved and available</small>
                    </div>

                    <div class="overview-card">
                        <div class="overview-icon" style="color:#5485dc;">
                            <i class="fa-solid fa-heart"></i>
                        </div>
                        <h4>Adopted Pets</h4>
                        <strong><?php echo number_format($adoptedPets); ?></strong>
                        <small>Successfully adopted</small>
                    </div>

                    <div class="overview-card">
                        <div class="overview-icon" style="color:#ed9638;">
                            <i class="fa-solid fa-clock"></i>
                        </div>
                        <h4>Pending Adoptions</h4>
                        <strong><?php echo number_format($pendingAdoptions); ?></strong>
                        <small>Awaiting admin review</small>
                    </div>

                    <div class="overview-card">
                        <div class="overview-icon" style="color:#8763d5;">
                            <i class="fa-solid fa-bookmark"></i>
                        </div>
                        <h4>Saved Pets</h4>
                        <strong><?php echo number_format($totalSavedPets); ?></strong>
                        <small>Total saved pet records</small>
                    </div>

                </div>

            </div>

        </section>


        <!-- PENDING SUMMARY -->

        <div class="page-heading">
            <h1>Pending Activities</h1>
            <p>Items that may need administrator attention.</p>
        </div>

        <section class="overview-grid">

            <div class="overview-card">
                <div class="overview-icon" style="color:#ed9638;">
                    <i class="fa-solid fa-paw"></i>
                </div>
                <h4>Pending Pet Approvals</h4>
                <strong><?php echo number_format($pendingPetApprovals); ?></strong>
                <small>Pet submissions waiting for approval</small>
            </div>

            <div class="overview-card">
                <div class="overview-icon" style="color:#e45b85;">
                    <i class="fa-solid fa-file-circle-question"></i>
                </div>
                <h4>Pending Adoption Requests</h4>
                <strong><?php echo number_format($pendingAdoptions); ?></strong>
                <small>Applications waiting for review</small>
            </div>

            <div class="overview-card">
                <div class="overview-icon" style="color:#5485dc;">
                    <i class="fa-solid fa-triangle-exclamation"></i>
                </div>
                <h4>Pending Rescue Reports</h4>
                <strong><?php echo number_format($pendingRescues); ?></strong>
                <small>Rescue reports awaiting action</small>
            </div>

        </section>


        <!-- RECENT ACTIVITIES -->

        <section class="activity-card">

            <h3>
                <i class="fa-solid fa-clock-rotate-left" style="color:#36776b;margin-right:8px;"></i>
                Recent Activities
            </h3>

            <div class="table-wrap">

                <table>

                    <thead>
                        <tr>
                            <th>ACTIVITY</th>
                            <th>DESCRIPTION</th>
                            <th>DATE</th>
                            <th>STATUS</th>
                        </tr>
                    </thead>

                    <tbody>

                    <?php if (!empty($recentActivities)): ?>

                        <?php foreach ($recentActivities as $activity): ?>

                            <?php
                            $statusClass = strtolower(
                                preg_replace('/[^a-z]/', '', $activity['activity_status'] ?? '')
                            );
                            ?>

                            <tr>

                                <td>
                                    <strong>
                                        <?php echo h($activity['activity_type']); ?>
                                    </strong>
                                </td>

                                <td>
                                    <?php echo h($activity['description']); ?>
                                </td>

                                <td>
                                    <?php
                                    echo !empty($activity['activity_date'])
                                        ? h(date('d M Y', strtotime($activity['activity_date'])))
                                        : 'N/A';
                                    ?>
                                </td>

                                <td>
                                    <span class="status <?php echo h($statusClass); ?>">
                                        <?php echo h(ucfirst($activity['activity_status'] ?? 'N/A')); ?>
                                    </span>
                                </td>

                            </tr>

                        <?php endforeach; ?>

                    <?php else: ?>

                        <tr>
                            <td colspan="4" class="empty-state">
                                No recent activities found.
                            </td>
                        </tr>

                    <?php endif; ?>

                    </tbody>

                </table>

            </div>

        </section>


        <!-- QUICK LINKS -->

        <div class="page-heading">
            <h1>Quick Access</h1>
            <p>Go directly to important admin sections.</p>
        </div>

        <div class="quick-links">

            <a href="dashboard.php#manage-pets">
                <i class="fa-solid fa-paw"></i>
                Manage Pets
            </a>

            <a href="dashboard.php#pending-pets">
                <i class="fa-solid fa-clipboard-check"></i>
                Pet Approvals
            </a>

            <a href="dashboard.php#adoption-requests">
                <i class="fa-solid fa-file-circle-check"></i>
                Adoption Requests
            </a>

            <a href="dashboard.php#manage-rescue-reports">
                <i class="fa-solid fa-triangle-exclamation"></i>
                Rescue Reports
            </a>

        </div>


        <div class="footer">
            © <?php echo date('Y'); ?> PetCare Connect. All Rights Reserved.
        </div>

    </main>

</div>


<!-- CHART.JS -->

<script>

const chartFont = {
    family: 'Poppins',
    size: 11
};

const adoptionLabels = <?php echo json_encode($monthLabels); ?>;
const adoptionValues = <?php echo json_encode($monthValues); ?>;

const animalLabels = <?php echo json_encode($animalLabels); ?>;
const animalValues = <?php echo json_encode($animalValues); ?>;

const statusLabels = <?php echo json_encode($adoptionStatusLabels); ?>;
const statusValues = <?php echo json_encode($adoptionStatusValues); ?>;


/* MONTHLY ADOPTION CHART */

new Chart(document.getElementById('adoptionChart'), {

    type: 'line',

    data: {
        labels: adoptionLabels,

        datasets: [{
            label: 'Adoption Requests',
            data: adoptionValues,

            borderColor: '#36776b',
            backgroundColor: 'rgba(54,119,107,0.12)',

            borderWidth: 3,
            fill: true,
            tension: 0.4,

            pointRadius: 5,
            pointHoverRadius: 7,
            pointBackgroundColor: '#36776b'
        }]
    },

    options: {
        responsive: true,
        maintainAspectRatio: false,

        plugins: {
            legend: {
                display: false
            }
        },

        scales: {
            y: {
                beginAtZero: true,
                ticks: {
                    precision: 0,
                    font: chartFont
                },
                grid: {
                    color: '#edf1ee'
                }
            },

            x: {
                ticks: {
                    font: chartFont
                },
                grid: {
                    display: false
                }
            }
        }
    }

});


/* PET CATEGORY CHART */

new Chart(document.getElementById('petChart'), {

    type: 'doughnut',

    data: {
        labels: animalLabels,

        datasets: [{
            data: animalValues,

            backgroundColor: [
                '#36776b',
                '#f6b879',
                '#e77c9b',
                '#7198df',
                '#9677d7',
                '#54b8a7'
            ],

            borderWidth: 3,
            borderColor: '#ffffff',
            hoverOffset: 8
        }]
    },

    options: {
        responsive: true,
        maintainAspectRatio: false,

        plugins: {
            legend: {
                position: 'bottom',
                labels: {
                    padding: 18,
                    usePointStyle: true,
                    font: chartFont
                }
            }
        },

        cutout: '65%'
    }

});


/* ADOPTION STATUS CHART */

new Chart(document.getElementById('statusChart'), {

    type: 'bar',

    data: {
        labels: statusLabels,

        datasets: [{
            label: 'Requests',
            data: statusValues,

            backgroundColor: [
                '#f6b879',
                '#36776b',
                '#e77c9b',
                '#7198df'
            ],

            borderRadius: 8,
            borderSkipped: false
        }]
    },

    options: {
        responsive: true,
        maintainAspectRatio: false,

        plugins: {
            legend: {
                display: false
            }
        },

        scales: {
            y: {
                beginAtZero: true,
                ticks: {
                    precision: 0,
                    font: chartFont
                },
                grid: {
                    color: '#edf1ee'
                }
            },

            x: {
                ticks: {
                    font: chartFont
                },
                grid: {
                    display: false
                }
            }
        }
    }

});

</script>

</body>
</html>
