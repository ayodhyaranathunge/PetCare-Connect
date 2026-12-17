
<?php
session_start();

require_once __DIR__ . '/config/db.php';

// Search and filter values
$search = trim($_GET['search'] ?? '');
$category = trim($_GET['category'] ?? 'All');
$location = trim($_GET['location'] ?? 'All');
$gender = trim($_GET['gender'] ?? 'All');
$age = trim($_GET['age'] ?? 'All');

// Validate category
$allowedCategories = ['All', 'Dog', 'Cat', 'Bird', 'Other'];

if (!in_array($category, $allowedCategories, true)) {
    $category = 'All';
}

// Validate gender
$allowedGenders = ['All', 'Male', 'Female'];

if (!in_array($gender, $allowedGenders, true)) {
    $gender = 'All';
}

// Get available locations
$locationOptions = [];

$locationQuery = $conn->query("
    SELECT DISTINCT location
    FROM pets
    WHERE status = 'available'
    AND approval_status = 'approved'
    AND location IS NOT NULL
    AND location != ''
    ORDER BY location ASC
");

if ($locationQuery) {
    while ($row = $locationQuery->fetch_assoc()) {
        $locationOptions[] = $row['location'];
    }
}

// Get available ages
$ageOptions = [];

$ageQuery = $conn->query("
    SELECT DISTINCT age
    FROM pets
    WHERE status = 'available'
    AND approval_status = 'approved'
    AND age IS NOT NULL
    AND age != ''
    ORDER BY age ASC
");

if ($ageQuery) {
    while ($row = $ageQuery->fetch_assoc()) {
        $ageOptions[] = $row['age'];
    }
}

// Validate location and age
if ($location !== 'All' && !in_array($location, $locationOptions, true)) {
    $location = 'All';
}

if ($age !== 'All' && !in_array($age, $ageOptions, true)) {
    $age = 'All';
}

// Build secure database query
$sql = "SELECT id, pet_name, animal_type, breed, age,
               gender, description, location, image, status
        FROM pets
        WHERE status = 'available'
        AND approval_status = 'approved'";

$params = [];
$types = "";

// Category filter
if ($category !== 'All') {
    $sql .= " AND animal_type = ?";
    $params[] = $category;
    $types .= "s";
}

// Search filter
if ($search !== '') {
    $sql .= " AND (
        pet_name LIKE ?
        OR breed LIKE ?
        OR animal_type LIKE ?
        OR location LIKE ?
    )";

    $searchTerm = "%$search%";

    $params[] = $searchTerm;
    $params[] = $searchTerm;
    $params[] = $searchTerm;
    $params[] = $searchTerm;

    $types .= "ssss";
}

// Location filter
if ($location !== 'All') {
    $sql .= " AND location = ?";
    $params[] = $location;
    $types .= "s";
}

// Gender filter
if ($gender !== 'All') {
    $sql .= " AND gender = ?";
    $params[] = $gender;
    $types .= "s";
}

// Age filter
if ($age !== 'All') {
    $sql .= " AND age = ?";
    $params[] = $age;
    $types .= "s";
}

$sql .= " ORDER BY created_at DESC";

$stmt = $conn->prepare($sql);

if (!$stmt) {
    die("Unable to load pets. Please try again later.");
}

if (!empty($params)) {
    $bindValues = [];
    $bindValues[] = $types;

    foreach ($params as $key => $value) {
        $bindValues[] = &$params[$key];
    }

    call_user_func_array(
        [$stmt, 'bind_param'],
        $bindValues
    );
}

$stmt->execute();
$result = $stmt->get_result();

if (!$result) {
    die("Unable to load pets. Please try again later.");
}

$totalPets = $result->num_rows;

$isLoggedIn = isset($_SESSION['user_id']);

// Create CSRF token
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

// Get saved pets of current user
$savedPetIds = [];

if ($isLoggedIn) {

    $userId = (int)$_SESSION['user_id'];

    $savedSql = "SELECT pet_id FROM saved_pets WHERE user_id = ?";

    $savedStmt = $conn->prepare($savedSql);
    $savedStmt->bind_param("i", $userId);
    $savedStmt->execute();

    $savedResult = $savedStmt->get_result();

    while ($savedRow = $savedResult->fetch_assoc()) {
        $savedPetIds[] = (int)$savedRow['pet_id'];
    }

    $savedStmt->close();
}
?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Find Pets | PetCare Connect</title>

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
        background: #f7f8f5;
        color: #253b3b;
    }

    a {
        text-decoration: none;
        color: inherit;
    }

    /* NAVBAR */

    .navbar {
        background: white;
        padding: 17px 7%;
        display: flex;
        justify-content: space-between;
        align-items: center;
        box-shadow: 0 3px 15px rgba(0,0,0,0.05);
        position: sticky;
        top: 0;
        z-index: 100;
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

    .logo span {
        color: #d99553;
    }

    .nav-links {
        display: flex;
        align-items: center;
        gap: 28px;
    }

    .nav-links a {
        font-size: 13px;
        font-weight: 500;
        color: #536763;
        transition: 0.3s;
    }

    .nav-links a:hover,
    .nav-links a.active {
        color: #d99553;
    }

    .nav-buttons {
        display: flex;
        gap: 10px;
    }

    .nav-btn {
        padding: 10px 17px;
        border-radius: 9px;
        font-size: 12px;
        font-weight: 600;
        background: #173e3c;
        color: white;
        transition: 0.3s;
    }

    .nav-btn:hover {
        background: #36776b;
    }

    .outline-btn {
        background: #fff0df;
        color: #8d592d;
    }

    .outline-btn:hover {
        background: #ffe1c1;
    }

    /* PAGE HERO */

    .page-hero {
        background: linear-gradient(110deg, #174c48, #36776b);
        padding: 65px 7%;
        text-align: center;
        color: white;
    }

    .page-hero span {
        display: inline-block;
        background: rgba(255,255,255,0.15);
        padding: 8px 16px;
        border-radius: 25px;
        font-size: 11px;
        margin-bottom: 15px;
        letter-spacing: 1px;
    }

    .page-hero h1 {
        font-size: 36px;
        margin-bottom: 12px;
    }

    .page-hero h1 span {
        color: #ffc58c;
        background: none;
        padding: 0;
        font-size: inherit;
        letter-spacing: normal;
        margin: 0;
    }

    .page-hero p {
        color: #e0efeb;
        font-size: 14px;
        line-height: 1.8;
    }

    /* MAIN CONTAINER */

    .container {
        max-width: 1250px;
        margin: auto;
        padding: 45px 25px;
    }

    .section-heading {
        margin-bottom: 25px;
    }

    .section-heading h2 {
        font-size: 25px;
        color: #214b42;
        margin-bottom: 7px;
    }

    .section-heading p {
        font-size: 13px;
        color: #89958f;
    }

    /* SEARCH */

    .search-box {
        background: white;
        padding: 22px;
        border-radius: 17px;
        box-shadow: 0 6px 20px rgba(23,62,60,0.06);
        margin-bottom: 28px;
    }

    .search-form {
        display: flex;
        gap: 12px;
    }

    .search-input {
        flex: 1;
        position: relative;
    }

    .search-input i {
        position: absolute;
        left: 16px;
        top: 50%;
        transform: translateY(-50%);
        color: #8b9b94;
    }

    .search-input input {
        width: 100%;
        padding: 14px 15px 14px 45px;
        border: 1px solid #e0e9e3;
        border-radius: 10px;
        outline: none;
        font-size: 13px;
    }

    .search-input input:focus {
        border-color: #36776b;
    }

    .search-btn {
        border: none;
        background: #173e3c;
        color: white;
        padding: 0 27px;
        border-radius: 10px;
        cursor: pointer;
        font-size: 13px;
        font-weight: 600;
        transition: 0.3s;
    }

    .search-btn:hover {
        background: #36776b;
    }

    /* ADVANCED FILTERS */

    .advanced-filters {
        display: grid;
        grid-template-columns: repeat(3, 1fr);
        gap: 15px;
        margin-top: 20px;
        padding-top: 20px;
        border-top: 1px solid #edf1ed;
    }

    .filter-group {
        display: flex;
        flex-direction: column;
        gap: 8px;
    }

    .filter-group label {
        font-size: 12px;
        font-weight: 700;
        color: #405e55;
    }

    .filter-select {
        width: 100%;
        padding: 12px 13px;
        border: 1px solid #e0e9e3;
        border-radius: 10px;
        background: #fff;
        color: #536763;
        font-size: 12px;
        outline: none;
        cursor: pointer;
    }

    .filter-select:focus {
        border-color: #36776b;
    }

    .filter-actions {
        display: flex;
        align-items: flex-end;
        gap: 10px;
        margin-top: 18px;
    }

    .apply-filter-btn {
        border: none;
        background: #36776b;
        color: white;
        padding: 12px 22px;
        border-radius: 9px;
        font-size: 12px;
        font-weight: 600;
        cursor: pointer;
        transition: 0.3s;
    }

    .apply-filter-btn:hover {
        background: #173e3c;
    }

    .clear-filter-btn {
        display: inline-block;
        background: #fff0df;
        color: #9b6838;
        padding: 12px 20px;
        border-radius: 9px;
        font-size: 12px;
        font-weight: 600;
    }

    .clear-filter-btn:hover {
        background: #ffe1c1;
    }

    /* CATEGORY FILTERS */

    .filter-heading {
        font-size: 13px;
        font-weight: 700;
        color: #405e55;
        margin-bottom: 13px;
    }

    .categories {
        display: flex;
        flex-wrap: wrap;
        gap: 10px;
        margin-bottom: 35px;
    }

    .category-btn {
        padding: 10px 20px;
        border-radius: 25px;
        background: white;
        border: 1px solid #e0e9e3;
        color: #60746c;
        font-size: 12px;
        font-weight: 600;
        transition: 0.3s;
    }

    .category-btn:hover,
    .category-btn.active {
        background: #173e3c;
        color: white;
        border-color: #173e3c;
    }

    /* RESULTS */

    .results-heading {
        display: flex;
        justify-content: space-between;
        align-items: center;
        margin-bottom: 22px;
    }

    .results-heading h2 {
        font-size: 20px;
        color: #214b42;
    }

    .results-count {
        font-size: 12px;
        color: #89958f;
    }

    /* PET GRID */

    .pet-grid {
        display: grid;
        grid-template-columns: repeat(3, 1fr);
        gap: 25px;
    }

    .pet-card {
        background: white;
        border-radius: 18px;
        overflow: hidden;
        border: 1px solid #e8eee9;
        box-shadow: 0 6px 20px rgba(23,62,60,0.06);
        transition: 0.3s;
    }

    .pet-card:hover {
        transform: translateY(-7px);
        box-shadow: 0 14px 30px rgba(23,62,60,0.13);
    }

    .pet-image {
        height: 225px;
        position: relative;
        overflow: hidden;
        background: #e9f0eb;
    }

    .pet-image img {
        width: 100%;
        height: 100%;
        object-fit: cover;
        transition: 0.4s;
    }

    .pet-card:hover .pet-image img {
        transform: scale(1.05);
    }

    .available-badge {
        position: absolute;
        top: 14px;
        left: 14px;
        background: #e0f1e7;
        color: #28715a;
        padding: 7px 13px;
        border-radius: 20px;
        font-size: 10px;
        font-weight: 700;
    }

    /* SAVE PET BUTTON */

    .save-pet-form {
        position: absolute;
        top: 13px;
        right: 14px;
        z-index: 5;
    }

    .save-pet-btn {
        width: 42px;
        height: 42px;
        border: none;
        border-radius: 50%;
        background: rgba(255,255,255,0.95);
        color: #89958f;
        font-size: 19px;
        cursor: pointer;
        display: flex;
        align-items: center;
        justify-content: center;
        box-shadow: 0 3px 12px rgba(0,0,0,0.15);
        transition: 0.3s ease;
    }

    .save-pet-btn:hover {
        transform: scale(1.12);
        color: #e74c64;
    }

    .save-pet-btn.saved {
        color: #e74c64;
        background: white;
    }

    .save-pet-btn.saved:hover {
        background: #fff0f2;
    }

    .pet-info {
        padding: 20px;
    }

    .pet-title {
        display: flex;
        justify-content: space-between;
        align-items: center;
        margin-bottom: 6px;
    }

    .pet-title h3 {
        font-size: 18px;
        color: #214b42;
    }

    .pet-type {
        background: #fff0df;
        color: #a56c36;
        padding: 5px 10px;
        border-radius: 15px;
        font-size: 10px;
        font-weight: 600;
    }

    .breed {
        font-size: 12px;
        color: #89958f;
        margin-bottom: 15px;
    }

    .pet-details {
        display: flex;
        flex-wrap: wrap;
        gap: 13px;
        padding: 13px 0;
        border-top: 1px solid #edf1ed;
        border-bottom: 1px solid #edf1ed;
    }

    .pet-details span {
        font-size: 10px;
        color: #718078;
    }

    .pet-details i {
        color: #d99553;
        margin-right: 4px;
    }

    .pet-description {
        font-size: 11px;
        color: #84918a;
        line-height: 1.7;
        margin: 13px 0;
    }

    .view-btn {
        display: block;
        width: 100%;
        text-align: center;
        padding: 12px;
        border-radius: 9px;
        background: #e4f0e9;
        color: #28624f;
        font-size: 12px;
        font-weight: 700;
        transition: 0.3s;
    }

    .view-btn:hover {
        background: #173e3c;
        color: white;
    }

    /* EMPTY STATE */

    .empty-state {
        grid-column: 1 / -1;
        background: white;
        text-align: center;
        padding: 65px 20px;
        border-radius: 18px;
        border: 1px solid #e8eee9;
    }

    .empty-state i {
        font-size: 50px;
        color: #d5e5dc;
        margin-bottom: 18px;
    }

    .empty-state h3 {
        font-size: 20px;
        color: #214b42;
        margin-bottom: 10px;
    }

    .empty-state p {
        font-size: 12px;
        color: #89958f;
        line-height: 1.8;
    }

    .reset-btn {
        display: inline-block;
        margin-top: 20px;
        background: #173e3c;
        color: white;
        padding: 11px 22px;
        border-radius: 9px;
        font-size: 12px;
    }

    /* FOOTER */

    footer {
        background: #173e3c;
        color: white;
        padding: 30px 7%;
        text-align: center;
        margin-top: 40px;
    }

    footer p {
        font-size: 12px;
        color: #c5d8d1;
    }

    footer i {
        color: #f6b879;
    }

    /* RESPONSIVE */

    @media(max-width: 950px) {
        .pet-grid {
            grid-template-columns: repeat(2, 1fr);
        }

        .nav-links {
            gap: 13px;
        }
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

        .nav-buttons {
            margin-left: auto;
        }

        .page-hero {
            padding: 45px 20px;
        }

        .page-hero h1 {
            font-size: 27px;
        }

        .search-form {
            flex-direction: column;
        }

        .search-btn {
            padding: 13px;
        }

        .advanced-filters {
            grid-template-columns: 1fr;
        }

        .filter-actions {
            flex-direction: column;
            align-items: stretch;
        }

        .apply-filter-btn,
        .clear-filter-btn {
            text-align: center;
        }

        .pet-grid {
            grid-template-columns: 1fr;
        }

        .results-heading {
            align-items: flex-start;
            flex-direction: column;
            gap: 8px;
        }
    }

    </style>
</head>

<body>

<!-- NAVBAR -->

<header class="navbar">

    <a href="index.php" class="logo">
        <i class="fa-solid fa-paw"></i>
        PetCare<span>Connect</span>
    </a>

    <nav class="nav-links">
        <a href="index.php">Home</a>
        <a href="pets.php" class="active">Find Pets</a>
        <a href="index.php#rescue">Rescue</a>
        <a href="index.php#about">About Us</a>
    </nav>

    <div class="nav-buttons">

        <?php if ($isLoggedIn): ?>

            <a href="dashboard.php" class="nav-btn">
                <i class="fa-solid fa-gauge-high"></i>
                Dashboard
            </a>

            <a href="logout.php" class="nav-btn outline-btn">
                Logout
            </a>

        <?php else: ?>

            <a href="login.php" class="nav-btn">
                Log In
            </a>

            <a href="register.php" class="nav-btn outline-btn">
                Sign Up
            </a>

        <?php endif; ?>

    </div>

</header>

<!-- HERO SECTION -->

<section class="page-hero">

    <span>
        <i class="fa-solid fa-heart"></i>
        FIND YOUR NEW BEST FRIEND
    </span>

    <h1>
        Meet Your <span>Perfect Companion</span>
    </h1>

    <p>
        Every pet deserves a loving home.
        Discover adorable animals waiting for someone like you.
    </p>

</section>

<!-- MAIN CONTENT -->

<main class="container">

    <div class="section-heading">

        <h2>Find Your New Friend 🐾</h2>

        <p>
            Browse our lovely pets and find your perfect companion.
        </p>

    </div>

    <!-- SEARCH AND ADVANCED FILTERS -->

    <div class="search-box">

        <form action="pets.php" method="GET" class="search-form">

            <input type="hidden" name="category"
                   value="<?php echo htmlspecialchars($category); ?>">

            <input type="hidden" name="location"
                   value="<?php echo htmlspecialchars($location); ?>">

            <input type="hidden" name="gender"
                   value="<?php echo htmlspecialchars($gender); ?>">

            <input type="hidden" name="age"
                   value="<?php echo htmlspecialchars($age); ?>">

            <div class="search-input">

                <i class="fa-solid fa-magnifying-glass"></i>

                <input
                    type="text"
                    name="search"
                    placeholder="Search by pet name, breed or location..."
                    value="<?php echo htmlspecialchars($search); ?>"
                >

            </div>

            <button type="submit" class="search-btn">
                <i class="fa-solid fa-search"></i>
                Search
            </button>

        </form>

        <!-- ADVANCED FILTER FORM -->

        <form action="pets.php" method="GET" id="advancedFilterForm">

            <input type="hidden" name="search"
                   value="<?php echo htmlspecialchars($search); ?>">

            <input type="hidden" name="category"
                   value="<?php echo htmlspecialchars($category); ?>">

            <div class="advanced-filters">

                <!-- LOCATION -->

                <div class="filter-group">

                    <label>
                        <i class="fa-solid fa-location-dot"></i>
                        Location
                    </label>

                    <select name="location" class="filter-select">

                        <option value="All">All Locations</option>

                        <?php foreach ($locationOptions as $loc): ?>

                            <option
                                value="<?php echo htmlspecialchars($loc); ?>"
                                <?php echo ($location === $loc) ? 'selected' : ''; ?>
                            >
                                <?php echo htmlspecialchars($loc); ?>
                            </option>

                        <?php endforeach; ?>

                    </select>

                </div>

                <!-- GENDER -->

                <div class="filter-group">

                    <label>
                        <i class="fa-solid fa-venus-mars"></i>
                        Gender
                    </label>

                    <select name="gender" class="filter-select">

                        <option value="All">All Genders</option>

                        <option value="Male"
                            <?php echo ($gender === 'Male') ? 'selected' : ''; ?>>
                            Male
                        </option>

                        <option value="Female"
                            <?php echo ($gender === 'Female') ? 'selected' : ''; ?>>
                            Female
                        </option>

                    </select>

                </div>

                <!-- AGE -->

                <div class="filter-group">

                    <label>
                        <i class="fa-solid fa-cake-candles"></i>
                        Age
                    </label>

                    <select name="age" class="filter-select">

                        <option value="All">All Ages</option>

                        <?php foreach ($ageOptions as $petAge): ?>

                            <option
                                value="<?php echo htmlspecialchars($petAge); ?>"
                                <?php echo ($age === $petAge) ? 'selected' : ''; ?>
                            >
                                <?php echo htmlspecialchars($petAge); ?>
                            </option>

                        <?php endforeach; ?>

                    </select>

                </div>

            </div>

            <div class="filter-actions">

                <button type="submit" class="apply-filter-btn">
                    <i class="fa-solid fa-filter"></i>
                    Apply Filters
                </button>

                <a href="pets.php" class="clear-filter-btn">
                    <i class="fa-solid fa-rotate-left"></i>
                    Reset Filters
                </a>

            </div>

        </form>

    </div>

    <!-- CATEGORY FILTERS -->

    <p class="filter-heading">Browse by Category</p>

    <div class="categories">

        <?php
        $categories = [
            'All' => 'fa-paw',
            'Dog' => 'fa-dog',
            'Cat' => 'fa-cat',
            'Bird' => 'fa-dove',
            'Other' => 'fa-heart'
        ];

        foreach ($categories as $name => $icon):
        ?>

            <a
                href="pets.php?category=<?php echo urlencode($name); ?>&search=<?php echo urlencode($search); ?>&location=<?php echo urlencode($location); ?>&gender=<?php echo urlencode($gender); ?>&age=<?php echo urlencode($age); ?>"
                class="category-btn <?php echo ($category === $name) ? 'active' : ''; ?>"
            >
                <i class="fa-solid <?php echo $icon; ?>"></i>
                <?php echo htmlspecialchars($name === 'All' ? 'All Pets' : $name . 's'); ?>
            </a>

        <?php endforeach; ?>

    </div>

    <!-- RESULTS -->

    <div class="results-heading">

        <h2>Available Pets</h2>

        <span class="results-count">
            <?php echo $totalPets; ?>
            <?php echo ($totalPets === 1) ? 'Pet Found' : 'Pets Found'; ?>
        </span>

    </div>

    <!-- PET CARDS -->

    <section class="pet-grid">

        <?php if ($totalPets > 0): ?>

            <?php while ($pet = $result->fetch_assoc()): ?>

                <div class="pet-card">

                    <div class="pet-image">

                        <?php
                        $imagePath = trim($pet['image'] ?? '');

                        if ($imagePath === '') {
                            $imagePath = 'https://placehold.co/600x400/e4f0e9/28624f?text=PetCare+Connect';
                        }
                        ?>

                        <img
                            src="<?php echo htmlspecialchars($imagePath); ?>"
                            alt="<?php echo htmlspecialchars($pet['pet_name']); ?>"
                            onerror="this.onerror=null;this.src='https://placehold.co/600x400/e4f0e9/28624f?text=Pet+Image';"
                        >

                        <span class="available-badge">
                            <i class="fa-solid fa-check-circle"></i>
                            Available
                        </span>

                        <?php
                        $isSaved = in_array(
                            (int)$pet['id'],
                            $savedPetIds,
                            true
                        );
                        ?>

                        <form action="save-pet.php"
                              method="POST"
                              class="save-pet-form">

                            <input type="hidden"
                                   name="csrf_token"
                                   value="<?php echo htmlspecialchars($_SESSION['csrf_token']); ?>">

                            <input type="hidden"
                                   name="pet_id"
                                   value="<?php echo (int)$pet['id']; ?>">

                            <input type="hidden"
                                   name="pet_action"
                                   value="<?php echo $isSaved ? 'remove' : 'save'; ?>">

                            <button type="submit"
                                    class="save-pet-btn <?php echo $isSaved ? 'saved' : ''; ?>"
                                    aria-label="<?php echo $isSaved ? 'Remove from saved pets' : 'Save pet'; ?>"
                                    title="<?php echo $isSaved ? 'Remove from Saved Pets' : 'Save this pet'; ?>">

                                <i class="<?php echo $isSaved ? 'fa-solid' : 'fa-regular'; ?> fa-heart"></i>

                            </button>

                        </form>

                    </div>

                    <div class="pet-info">

                        <div class="pet-title">

                            <h3>
                                <?php echo htmlspecialchars($pet['pet_name']); ?>
                            </h3>

                            <span class="pet-type">
                                <?php echo htmlspecialchars($pet['animal_type']); ?>
                            </span>

                        </div>

                        <p class="breed">
                            <?php echo htmlspecialchars($pet['breed'] ?? 'Breed not specified'); ?>
                        </p>

                        <div class="pet-details">

                            <span>
                                <i class="fa-solid fa-cake-candles"></i>
                                <?php echo htmlspecialchars($pet['age'] ?? 'Unknown'); ?>
                            </span>

                            <span>
                                <i class="fa-solid fa-venus-mars"></i>
                                <?php echo htmlspecialchars($pet['gender'] ?? 'Unknown'); ?>
                            </span>

                            <span>
                                <i class="fa-solid fa-location-dot"></i>
                                <?php echo htmlspecialchars($pet['location'] ?? 'Not specified'); ?>
                            </span>

                        </div>

                        <p class="pet-description">

                            <?php
                            $description = $pet['description'] ?? '';

                            if ($description === '') {
                                echo 'A lovely pet waiting for a caring home.';
                            } else {
                                echo htmlspecialchars(
                                    strlen($description) > 110
                                    ? substr($description, 0, 110) . '...'
                                    : $description
                                );
                            }
                            ?>

                        </p>

                        <a
                            href="pet-details.php?id=<?php echo (int)$pet['id']; ?>"
                            class="view-btn"
                        >
                            Meet <?php echo htmlspecialchars($pet['pet_name']); ?>
                            <i class="fa-solid fa-arrow-right"></i>
                        </a>

                    </div>

                </div>

            <?php endwhile; ?>

        <?php else: ?>

            <div class="empty-state">

                <i class="fa-solid fa-paw"></i>

                <h3>No Pets Found</h3>

                <p>
                    We couldn't find any available pets matching your search.
                    <br>
                    Please try another category or search term.
                </p>

                <a href="pets.php" class="reset-btn">
                    <i class="fa-solid fa-rotate-left"></i>
                    View All Pets
                </a>

            </div>

        <?php endif; ?>

    </section>

</main>

<!-- FOOTER -->

<footer>

    <p>
        © 2026 PetCare Connect.
        Made with <i class="fa-solid fa-heart"></i> for animals.
    </p>

</footer>

<script>

document.querySelectorAll('.save-pet-form').forEach(form => {

    form.addEventListener('submit', async function(event) {

        event.preventDefault();

        const button = form.querySelector('.save-pet-btn');
        const icon = button.querySelector('i');

        const actionInput = form.querySelector('input[name="pet_action"]');

        if (button.disabled) return;

        button.disabled = true;

        try {

            const response = await fetch(form.getAttribute('action'), {
                method: 'POST',
                body: new FormData(form),
                headers: {
                    'X-Requested-With': 'XMLHttpRequest'
                }
            });

            const data = await response.json();

            if (!response.ok || !data.success) {
                alert(data.message || 'Something went wrong.');
                return;
            }

            if (data.saved === true) {

                button.classList.add('saved');

                icon.classList.remove('fa-regular');
                icon.classList.add('fa-solid');

                actionInput.value = 'remove';

                button.title = 'Remove from Saved Pets';
                button.setAttribute('aria-label', 'Remove from saved pets');

            } else {

                button.classList.remove('saved');

                icon.classList.remove('fa-solid');
                icon.classList.add('fa-regular');

                actionInput.value = 'save';

                button.title = 'Save this pet';
                button.setAttribute('aria-label', 'Save pet');

            }

        } catch (error) {

            console.error('Save Pet Error:', error);
            alert('Unable to process your request. Please try again.');

        } finally {

            button.disabled = false;

        }

    });

});

</script>

</body>
</html>
