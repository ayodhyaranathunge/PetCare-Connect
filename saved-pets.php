
<?php
session_start();

require_once __DIR__ . '/config/db.php';

// Login check
if (!isset($_SESSION['user_id'])) {
    header("Location: login.php");
    exit;
}

$userId = (int) $_SESSION['user_id'];

// Create CSRF token if not available
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

// Get saved pets
$sql = "SELECT
            p.id,
            p.pet_name,
            p.animal_type,
            p.breed,
            p.age,
            p.gender,
            p.description,
            p.location,
            p.image,
            p.status,
            sp.saved_at
        FROM saved_pets sp
        INNER JOIN pets p ON sp.pet_id = p.id
        WHERE sp.user_id = ?
        AND p.approval_status = 'approved'
        ORDER BY sp.saved_at DESC";

$stmt = $conn->prepare($sql);
$stmt->bind_param("i", $userId);
$stmt->execute();

$result = $stmt->get_result();
$totalPets = $result->num_rows;

function h($value) {
    return htmlspecialchars((string)($value ?? ''), ENT_QUOTES, 'UTF-8');
}
?>

<!DOCTYPE html>
<html lang="en">

<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">

<title>Saved Pets | PetCare Connect</title>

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

.nav-btn {
    padding: 10px 18px;
    border-radius: 9px;
    background: #173e3c;
    color: white;
    font-size: 12px;
    font-weight: 600;
}

/* HERO */

.hero {
    background: linear-gradient(110deg, #174c48, #36776b);
    padding: 55px 20px;
    text-align: center;
    color: white;
}

.hero span {
    color: #ffc58c;
}

.hero h1 {
    font-size: 34px;
    margin-bottom: 10px;
}

.hero p {
    font-size: 13px;
    color: #e0efeb;
}

/* MAIN */

.container {
    max-width: 1250px;
    margin: auto;
    padding: 45px 25px;
}

.heading {
    display: flex;
    justify-content: space-between;
    align-items: center;
    margin-bottom: 25px;
}

.heading h2 {
    font-size: 23px;
    color: #214b42;
}

.count {
    background: #e4f0e9;
    color: #28624f;
    padding: 9px 16px;
    border-radius: 20px;
    font-size: 12px;
    font-weight: 600;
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
    transform: translateY(-6px);
    box-shadow: 0 14px 30px rgba(23,62,60,0.13);
}

.pet-image {
    height: 225px;
    position: relative;
    background: #e9f0eb;
}

.pet-image img {
    width: 100%;
    height: 100%;
    object-fit: cover;
}

.saved-label {
    position: absolute;
    top: 13px;
    right: 14px;
    background: white;
    color: #e74c64;
    padding: 10px;
    border-radius: 50%;
    box-shadow: 0 3px 12px rgba(0,0,0,0.12);
}

.pet-info {
    padding: 20px;
}

.pet-title {
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 8px;
    margin-bottom: 7px;
}

.pet-title h3 {
    color: #214b42;
    font-size: 18px;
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
    gap: 12px;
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

/* BUTTONS */

.actions {
    display: flex;
    gap: 10px;
}

.meet-btn {
    flex: 1;
    text-align: center;
    padding: 11px 8px;
    border-radius: 9px;
    background: #e4f0e9;
    color: #28624f;
    font-size: 11px;
    font-weight: 700;
    transition: 0.3s;
}

.meet-btn:hover {
    background: #173e3c;
    color: white;
}

.remove-btn {
    border: none;
    padding: 11px 13px;
    border-radius: 9px;
    background: #fff0f2;
    color: #df5266;
    font-size: 11px;
    font-weight: 600;
    cursor: pointer;
    transition: 0.3s;
}

.remove-btn:hover {
    background: #df5266;
    color: white;
}

/* EMPTY STATE */

.empty-state {
    background: white;
    text-align: center;
    padding: 70px 20px;
    border-radius: 18px;
    border: 1px solid #e8eee9;
}

.empty-state i {
    font-size: 55px;
    color: #e5b5bf;
    margin-bottom: 20px;
}

.empty-state h3 {
    font-size: 21px;
    color: #214b42;
    margin-bottom: 10px;
}

.empty-state p {
    font-size: 12px;
    color: #89958f;
    line-height: 1.8;
}

.explore-btn {
    display: inline-block;
    margin-top: 22px;
    background: #173e3c;
    color: white;
    padding: 12px 23px;
    border-radius: 9px;
    font-size: 12px;
    font-weight: 600;
}

/* FOOTER */

footer {
    background: #173e3c;
    color: white;
    padding: 30px 7%;
    text-align: center;
    margin-top: 45px;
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
}

@media(max-width: 650px) {
    .navbar {
        gap: 15px;
        flex-wrap: wrap;
    }

    .hero h1 {
        font-size: 27px;
    }

    .pet-grid {
        grid-template-columns: 1fr;
    }

    .heading {
        align-items: flex-start;
        gap: 12px;
        flex-direction: column;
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

    <a href="dashboard.php" class="nav-btn">
        <i class="fa-solid fa-gauge-high"></i>
        Dashboard
    </a>

</header>

<!-- HERO -->

<section class="hero">

    <h1>
        <i class="fa-solid fa-heart"></i>
        My <span>Saved Pets</span>
    </h1>

    <p>
        All your favourite pets are waiting here.
    </p>

</section>

<!-- MAIN -->

<main class="container">

    <div class="heading">

        <h2>My Favourite Pets 🐾</h2>

        <span class="count">
            <?php echo $totalPets; ?>
            <?php echo $totalPets === 1 ? 'Pet Saved' : 'Pets Saved'; ?>
        </span>

    </div>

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
                            src="<?php echo h($imagePath); ?>"
                            alt="<?php echo h($pet['pet_name']); ?>"
                            onerror="this.onerror=null;this.src='https://placehold.co/600x400/e4f0e9/28624f?text=Pet+Image';"
                        >

                        <span class="saved-label">
                            <i class="fa-solid fa-heart"></i>
                        </span>

                    </div>

                    <div class="pet-info">

                        <div class="pet-title">

                            <h3><?php echo h($pet['pet_name']); ?></h3>

                            <span class="pet-type">
                                <?php echo h($pet['animal_type']); ?>
                            </span>

                        </div>

                        <p class="breed">
                            <?php echo h($pet['breed'] ?: 'Breed not specified'); ?>
                        </p>

                        <div class="pet-details">

                            <span>
                                <i class="fa-solid fa-cake-candles"></i>
                                <?php echo h($pet['age'] ?: 'Unknown'); ?>
                            </span>

                            <span>
                                <i class="fa-solid fa-venus-mars"></i>
                                <?php echo h($pet['gender'] ?: 'Unknown'); ?>
                            </span>

                            <span>
                                <i class="fa-solid fa-location-dot"></i>
                                <?php echo h($pet['location'] ?: 'Not specified'); ?>
                            </span>

                        </div>

                        <p class="pet-description">
                            <?php
                            $description = $pet['description'] ?? '';

                            if ($description === '') {
                                echo 'A lovely pet waiting for a caring home.';
                            } else {
                                echo h(
                                    strlen($description) > 100
                                    ? substr($description, 0, 100) . '...'
                                    : $description
                                );
                            }
                            ?>
                        </p>

                        <div class="actions">

                            <a
                                href="pet-details.php?id=<?php echo (int)$pet['id']; ?>"
                                class="meet-btn"
                            >
                                Meet <?php echo h($pet['pet_name']); ?>
                                <i class="fa-solid fa-arrow-right"></i>
                            </a>

                            <form action="save-pet.php" method="POST"
                                  onsubmit="return confirm('Remove this pet from your saved list?');">

                                <input type="hidden"
                                       name="csrf_token"
                                       value="<?php echo h($_SESSION['csrf_token']); ?>">

                                <input type="hidden"
                                       name="pet_id"
                                       value="<?php echo (int)$pet['id']; ?>">

                                <input type="hidden"
                                       name="pet_action"
                                       value="remove">

                                <button type="submit" class="remove-btn">
                                    <i class="fa-solid fa-trash"></i>
                                    Remove
                                </button>

                            </form>

                        </div>

                    </div>

                </div>

            <?php endwhile; ?>

        <?php else: ?>

            <div class="empty-state">

                <i class="fa-regular fa-heart"></i>

                <h3>No Saved Pets Yet!</h3>

                <p>
                    You haven't saved any pets yet.
                    <br>
                    Explore our lovely pets and save your favourites here.
                </p>

                <a href="pets.php" class="explore-btn">
                    <i class="fa-solid fa-paw"></i>
                    Explore Pets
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

</body>
</html>

<?php
$stmt->close();
?>
