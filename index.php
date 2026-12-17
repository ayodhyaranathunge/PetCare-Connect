
<?php
session_start();

require_once __DIR__ . '/config/db.php';

$isLoggedIn = isset($_SESSION['user_id']);

// Get latest approved and available pets
$petsSql = "SELECT id, pet_name, animal_type, breed, age,
                   gender, location, image
            FROM pets
            WHERE status = 'available'
            AND approval_status = 'approved'
            ORDER BY id DESC
            LIMIT 3";

$petsResult = $conn->query($petsSql);


// =====================================
// DYNAMIC HERO STATISTICS
// =====================================

// Happy Adoptions
$happyAdoptions = 0;

$adoptionCountSql = "SELECT COUNT(*) AS total
                     FROM adoption_requests
                     WHERE status = 'approved'";

$adoptionCountResult = $conn->query($adoptionCountSql);

if ($adoptionCountResult) {
    $happyAdoptions = (int) $adoptionCountResult->fetch_assoc()['total'];
}


// Rescued Animals
$rescuedAnimals = 0;

$rescueCountSql = "SELECT COUNT(*) AS total
                   FROM rescue_reports
                   WHERE status = 'rescued'";

$rescueCountResult = $conn->query($rescueCountSql);

if ($rescueCountResult) {
    $rescuedAnimals = (int) $rescueCountResult->fetch_assoc()['total'];
}


// Lovely Friends - approved pets
$lovelyFriends = 0;

$petCountSql = "SELECT COUNT(*) AS total
                FROM pets
                WHERE approval_status = 'approved'";

$petCountResult = $conn->query($petCountSql);

if ($petCountResult) {
    $lovelyFriends = (int) $petCountResult->fetch_assoc()['total'];
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>PetCare Connect | Find Your Best Friend</title>

    <link rel="stylesheet" href="assets/css/style.css">

    <link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700;800&family=Nunito:wght@400;600;700;800;900&display=swap" rel="stylesheet">

    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">

    <!-- CATEGORY BOX HIGHLIGHT STYLES -->
    <style>
        .category-grid .category-card {
            position: relative;
            overflow: hidden;
            transition: all 0.3s ease;
            border: 1px solid #e9ece7;
        }

        .category-grid .category-card::before {
            content: "";
            position: absolute;
            top: 0;
            left: 0;
            width: 100%;
            height: 5px;
        }

        .category-grid .category-card:nth-child(1)::before {
            background: #39816c;
        }

        .category-grid .category-card:nth-child(2)::before {
            background: #eda85d;
        }

        .category-grid .category-card:nth-child(3)::before {
            background: #6597d5;
        }

        .category-grid .category-card:nth-child(4)::before {
            background: #c18bbd;
        }

        .category-grid .category-card:hover {
            transform: translateY(-7px);
            box-shadow: 0 12px 28px rgba(23, 62, 60, 0.13);
            border-color: #d5e4da;
        }

        .category-grid .category-card {
            cursor: pointer;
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
        <a href="index.php" class="active">Home</a>
        <a href="#pets">Adopt a Pet</a>
        <a href="#rescue">Rescue</a>
        <a href="#about">About Us</a>
        <a href="#contact">Contact</a>
    </nav>

    <div class="nav-buttons">

    <?php if ($isLoggedIn): ?>

        <a href="dashboard.php" class="login-btn">
            <i class="fa-solid fa-gauge-high"></i>
            My Dashboard
        </a>

        <a href="logout.php" class="signup-btn">
            <i class="fa-solid fa-right-from-bracket"></i>
            Logout
        </a>

    <?php else: ?>

        <a href="login.php" class="login-btn">
            <i class="fa-solid fa-right-to-bracket"></i>
            Log In
        </a>

        <a href="register.php" class="signup-btn">
            <i class="fa-solid fa-user-plus"></i>
            Sign Up
        </a>

        <a href="dashboard.php" class="login-btn">
            <i class="fa-solid fa-gauge-high"></i>
            My Dashboard
        </a>

    <?php endif; ?>

</div>

    <button class="menu-toggle" id="menuToggle" aria-label="Open menu">
        <i class="fa-solid fa-bars"></i>
    </button>

</header>


<!-- HERO SECTION -->

<section class="hero">

    <div class="hero-content">

        <span class="small-heading">
            <i class="fa-solid fa-heart"></i>
            GIVE LOVE. SAVE LIVES.
        </span>

        <h1>
            Find Your New
            <span>Best Friend.</span>
        </h1>

        <p>
            Every little soul deserves a loving home.
            Discover adorable pets waiting for someone
            just like you. Adopt, rescue and make a difference.
        </p>

        <div class="hero-buttons">

            <a href="#pets" class="primary-btn">
                Explore Pets
                <i class="fa-solid fa-arrow-right"></i>
            </a>

            <a href="#rescue" class="secondary-btn">
                <i class="fa-solid fa-heart"></i>
                Help an Animal
            </a>

            <?php if ($isLoggedIn): ?>

                <a href="submit-pet.php" class="secondary-btn">
                    <i class="fa-solid fa-paw"></i>
                    Submit a Pet
                </a>

            <?php else: ?>

                <a href="login.php" class="secondary-btn">
                    <i class="fa-solid fa-paw"></i>
                    Submit a Pet
                </a>

            <?php endif; ?>

        </div>

        <!-- DYNAMIC HERO STATISTICS -->

        <div class="hero-stats">

            <div>
                <h3><?php echo number_format($happyAdoptions); ?>+</h3>
                <p>Happy Adoptions</p>
            </div>

            <div>
                <h3><?php echo number_format($rescuedAnimals); ?>+</h3>
                <p>Rescued Animals</p>
            </div>

            <div>
                <h3><?php echo number_format($lovelyFriends); ?>+</h3>
                <p>Lovely Friends</p>
            </div>

        </div>

    </div>

    <div class="hero-image">

        <img
        src="https://images.unsplash.com/photo-1450778869180-41d0601e046e?w=900"
        alt="Happy dog and cat">

        <div class="image-badge">

            <i class="fa-solid fa-heart"></i>

            <div>
                <strong>Give them a home</strong>
                <small>Love changes everything</small>
            </div>

        </div>

    </div>

</section>


<!-- PET CATEGORY -->

<section class="categories">

    <div class="section-heading">
        <span>FIND YOUR COMPANION</span>
        <h2>Who Are You Looking For?</h2>
        <p>Choose your favourite little friend.</p>
    </div>

    <div class="category-grid">

        <a href="pets.php?category=Dog" class="category-card">
            <div class="category-icon dog-icon">
                <i class="fa-solid fa-dog"></i>
            </div>
            <h3>Dogs</h3>
            <p>Loyal little companions</p>
        </a>

        <a href="pets.php?category=Cat" class="category-card">
            <div class="category-icon cat-icon">
                <i class="fa-solid fa-cat"></i>
            </div>
            <h3>Cats</h3>
            <p>Lovely furry friends</p>
        </a>

        <a href="pets.php?category=Bird" class="category-card">
            <div class="category-icon bird-icon">
                <i class="fa-solid fa-dove"></i>
            </div>
            <h3>Birds</h3>
            <p>Beautiful little souls</p>
        </a>

        <a href="pets.php?category=Other" class="category-card">
            <div class="category-icon other-icon">
                <i class="fa-solid fa-paw"></i>
            </div>
            <h3>Others</h3>
            <p>Special companions</p>
        </a>

    </div>

</section>


<!-- PETS SECTION -->

<section class="pets-section" id="pets">

    <div class="section-heading">
        <span>MEET YOUR NEW FRIEND</span>
        <h2>Pets Waiting For You</h2>
        <p>These adorable friends are looking for a forever home.</p>
    </div>

    <div class="pet-grid">

        <?php if ($petsResult && $petsResult->num_rows > 0): ?>

            <?php while ($pet = $petsResult->fetch_assoc()): ?>

                <?php
                    $petImage = !empty($pet['image'])
                        ? $pet['image']
                        : 'assets/images/default-pet.png';

                    $gender = strtolower($pet['gender'] ?? '');

                    $genderIcon = ($gender === 'female')
                        ? 'fa-venus'
                        : 'fa-mars';
                ?>

                <div class="pet-card">

                    <div class="pet-image">

                        <img
                            src="<?php echo htmlspecialchars($petImage); ?>"
                            alt="<?php echo htmlspecialchars($pet['pet_name']); ?>"
                        >

                        <span class="pet-status">Available</span>

                    </div>

                    <div class="pet-info">

                        <h3>
                            <?php echo htmlspecialchars($pet['pet_name']); ?>

                            <i class="fa-solid <?php echo $genderIcon; ?>"></i>
                        </h3>

                        <p>
                            <?php echo htmlspecialchars($pet['breed'] ?: $pet['animal_type']); ?>
                        </p>

                        <div class="pet-details">

                            <span>
                                <i class="fa-solid fa-cake-candles"></i>
                                <?php echo htmlspecialchars($pet['age']); ?>
                            </span>

                            <span>
                                <i class="fa-solid fa-location-dot"></i>
                                <?php echo htmlspecialchars($pet['location']); ?>
                            </span>

                        </div>

                        <a
                            href="pet-details.php?id=<?php echo (int)$pet['id']; ?>"
                            class="pet-btn"
                        >
                            Meet <?php echo htmlspecialchars($pet['pet_name']); ?>
                        </a>

                    </div>

                </div>

            <?php endwhile; ?>

        <?php else: ?>

            <p class="no-pets-message">
                No pets are currently available. Please check again soon!
            </p>

        <?php endif; ?>

    </div>

    <div class="view-all">
        <a href="pets.php">
            View All Pets
            <i class="fa-solid fa-arrow-right"></i>
        </a>
    </div>

</section>


<!-- RESCUE SECTION -->

<section class="rescue-section" id="rescue">

    <div class="rescue-image">
        <img
        src="https://images.unsplash.com/photo-1548199973-03cce0bbc87b?w=800"
        alt="Rescued dogs">
    </div>

    <div class="rescue-content">

        <span>BE THEIR HERO</span>

        <h2>Small Actions Can Make A Big Difference.</h2>

        <p>
            Seen a stray, injured or abandoned animal?
            Your report could be the first step towards
            saving a precious life.
        </p>

        <a href="report-animal.php" class="primary-btn">
            Report an Animal
            <i class="fa-solid fa-arrow-right"></i>
        </a>

    </div>

</section>


<!-- ABOUT SECTION -->

<section class="about-section" id="about">

    <div class="section-heading">
        <span>ABOUT PETCARE CONNECT</span>
        <h2>Every Life Deserves Love.</h2>

        <p>
            We connect loving families with animals in need
            and help communities rescue vulnerable animals.
        </p>
    </div>

    <div class="about-features">

        <div>
            <i class="fa-solid fa-house"></i>
            <h3>Find Loving Homes</h3>
            <p>Connect adorable animals with caring families.</p>
        </div>

        <div>
            <i class="fa-solid fa-hand-holding-heart"></i>
            <h3>Rescue & Protect</h3>
            <p>Help abandoned and injured animals get support.</p>
        </div>

        <div>
            <i class="fa-solid fa-people-group"></i>
            <h3>Build a Community</h3>
            <p>Bring animal lovers and rescuers together.</p>
        </div>

    </div>

</section>


<!-- FOOTER -->

<footer id="contact">

    <div class="footer-content">

        <div class="footer-about">

            <a href="index.php" class="logo">
                <i class="fa-solid fa-paw"></i>
                PetCare<span>Connect</span>
            </a>

            <p>
                Creating a world where every animal
                has a loving place to call home.
            </p>

        </div>

        <div>
            <h3>Quick Links</h3>
            <a href="#pets">Adopt a Pet</a>
            <a href="#rescue">Animal Rescue</a>
            <a href="#about">About Us</a>
        </div>

        <div>
            <h3>Contact</h3>
            <p>Email: info@petcareconnect.com</p>
            <p>Sri Lanka</p>
        </div>

    </div>

    <div class="copyright">
        <p>
            © 2026 PetCare Connect. Made with
            <i class="fa-solid fa-heart"></i> for animals.
        </p>
    </div>

</footer>

<script src="assets/js/script.js"></script>

</body>
</html>
