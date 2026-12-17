
<?php
session_start();

require_once __DIR__ . '/config/db.php';

// Get pet ID
$petId = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);

if (!$petId || $petId <= 0) {
    header("Location: pets.php");
    exit;
}

// Get pet details
$stmt = $conn->prepare(
    "SELECT id, pet_name, animal_type, breed, age,
            gender, description, location, image, status, added_by
     FROM pets
     WHERE id = ? AND status = 'available'
     LIMIT 1"
);

$stmt->bind_param("i", $petId);
$stmt->execute();

$result = $stmt->get_result();
$pet = $result->fetch_assoc();
$stmt->close();

if (!$pet) {
    http_response_code(404);
}

$isLoggedIn = isset($_SESSION['user_id']);

$currentUserId = (int)($_SESSION['user_id'] ?? 0);

$isPetOwner = $pet && $currentUserId > 0
    && (int)$pet['added_by'] === $currentUserId;

// CSRF token
if (!isset($_SESSION['contact_csrf_token'])) {
    $_SESSION['contact_csrf_token'] = bin2hex(random_bytes(32));
}

$csrfToken = $_SESSION['contact_csrf_token'];

function h($value) {
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

$imagePath = trim($pet['image'] ?? '');

if ($imagePath === '') {
    $imagePath = 'https://placehold.co/800x600/e4f0e9/28624f?text=PetCare+Connect';
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">

<title>
    <?php echo $pet ? h($pet['pet_name']) . ' | PetCare Connect' : 'Pet Not Found'; ?>
</title>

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
    font-size: 21px;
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
    background: #173e3c;
    color: white;
    padding: 10px 17px;
    border-radius: 9px;
    font-size: 12px;
    font-weight: 600;
}

/* MAIN */

.container {
    max-width: 1100px;
    margin: 45px auto;
    padding: 0 20px;
}

.back-link {
    display: inline-block;
    color: #34766b;
    font-size: 13px;
    font-weight: 600;
    margin-bottom: 22px;
}

.pet-details-card {
    display: grid;
    grid-template-columns: 1fr 1fr;
    background: white;
    border-radius: 22px;
    overflow: hidden;
    box-shadow: 0 8px 30px rgba(23,62,60,0.08);
}

.pet-image {
    min-height: 450px;
    background: #e4f0e9;
}

.pet-image img {
    width: 100%;
    height: 100%;
    min-height: 450px;
    object-fit: cover;
}

.pet-content {
    padding: 38px;
}

.available {
    display: inline-block;
    background: #e0f1e7;
    color: #28715a;
    padding: 7px 14px;
    border-radius: 20px;
    font-size: 11px;
    font-weight: 700;
    margin-bottom: 17px;
}

.pet-content h1 {
    color: #214b42;
    font-size: 30px;
    margin-bottom: 7px;
}

.breed {
    color: #89958f;
    font-size: 14px;
    margin-bottom: 25px;
}

.info-grid {
    display: grid;
    grid-template-columns: 1fr 1fr;
    gap: 15px;
    margin-bottom: 25px;
}

.info-item {
    background: #f5f9f6;
    padding: 15px;
    border-radius: 12px;
}

.info-item i {
    color: #d99553;
    margin-right: 7px;
}

.info-item span {
    display: block;
    color: #89958f;
    font-size: 10px;
    margin-bottom: 5px;
}

.info-item strong {
    color: #31594c;
    font-size: 13px;
}

.description {
    border-top: 1px solid #edf1ed;
    padding-top: 20px;
    margin-bottom: 25px;
}

.description h3 {
    color: #214b42;
    font-size: 16px;
    margin-bottom: 10px;
}

.description p {
    color: #78877f;
    font-size: 12px;
    line-height: 1.9;
    white-space: pre-line;
}

.adopt-btn {
    display: block;
    text-align: center;
    background: #173e3c;
    color: white;
    padding: 14px;
    border-radius: 10px;
    font-size: 13px;
    font-weight: 700;
    transition: 0.3s;
}

.adopt-btn:hover {
    background: #36776b;
}

.note {
    color: #89958f;
    font-size: 10px;
    text-align: center;
    margin-top: 12px;
}

/* CONTACT OWNER */

.contact-section {
    margin-top: 25px;
    padding: 22px;
    background: #f5f9f6;
    border-radius: 15px;
    border: 1px solid #e5eee7;
}

.contact-section h3 {
    color: #214b42;
    font-size: 17px;
    margin-bottom: 7px;
}

.contact-section .contact-intro {
    color: #89958f;
    font-size: 11px;
    margin-bottom: 17px;
    line-height: 1.7;
}

.contact-section label {
    display: block;
    color: #31594c;
    font-size: 11px;
    font-weight: 600;
    margin-bottom: 6px;
}

.contact-section input,
.contact-section textarea {
    width: 100%;
    padding: 12px;
    border: 1px solid #dce8df;
    border-radius: 9px;
    outline: none;
    background: white;
    color: #31594c;
    font-size: 12px;
    margin-bottom: 15px;
}

.contact-section input:focus,
.contact-section textarea:focus {
    border-color: #36776b;
}

.contact-section textarea {
    min-height: 110px;
    resize: vertical;
}

.contact-btn {
    display: block;
    width: 100%;
    border: none;
    background: #d99553;
    color: white;
    padding: 13px;
    border-radius: 9px;
    font-size: 12px;
    font-weight: 700;
    cursor: pointer;
    transition: 0.3s;
}

.contact-btn:hover {
    background: #c47c39;
}

.contact-notice {
    padding: 12px;
    border-radius: 9px;
    font-size: 11px;
    margin-bottom: 15px;
    line-height: 1.6;
}

.contact-success {
    background: #e0f1e7;
    color: #28715a;
}

.contact-error {
    background: #fde8e6;
    color: #a43e36;
}

/* NOT FOUND */

.not-found {
    background: white;
    padding: 60px 20px;
    text-align: center;
    border-radius: 18px;
}

.not-found i {
    color: #d99553;
    font-size: 45px;
    margin-bottom: 15px;
}

.not-found h2 {
    color: #214b42;
    margin-bottom: 10px;
}

.not-found p {
    color: #89958f;
    font-size: 13px;
    margin-bottom: 20px;
}

footer {
    background: #173e3c;
    color: #c5d8d1;
    text-align: center;
    padding: 25px;
    font-size: 12px;
    margin-top: 60px;
}

footer i {
    color: #f6b879;
}

@media(max-width: 750px) {
    .pet-details-card {
        grid-template-columns: 1fr;
    }

    .pet-image,
    .pet-image img {
        min-height: 280px;
        height: 280px;
    }

    .pet-content {
        padding: 25px;
    }

    .pet-content h1 {
        font-size: 25px;
    }
}
</style>
</head>

<body>

<header class="navbar">

    <a href="index.php" class="logo">
        <i class="fa-solid fa-paw"></i>
        PetCare<span>Connect</span>
    </a>

    <a href="<?php echo $isLoggedIn ? 'dashboard.php' : 'login.php'; ?>"
       class="nav-btn">
        <?php echo $isLoggedIn ? 'Dashboard' : 'Log In'; ?>
    </a>

</header>

<main class="container">

    <a href="pets.php" class="back-link">
        <i class="fa-solid fa-arrow-left"></i>
        Back to Find Pets
    </a>

    <?php if ($pet): ?>

        <section class="pet-details-card">

            <div class="pet-image">
                <img
                    src="<?php echo h($imagePath); ?>"
                    alt="<?php echo h($pet['pet_name']); ?>"
                    onerror="this.onerror=null;this.src='https://placehold.co/800x600/e4f0e9/28624f?text=Pet+Image';">
            </div>

            <div class="pet-content">

                <span class="available">
                    <i class="fa-solid fa-circle-check"></i>
                    Available for Adoption
                </span>

                <h1><?php echo h($pet['pet_name']); ?></h1>

                <p class="breed">
                    <?php echo h($pet['breed'] ?: 'Breed not specified'); ?>
                </p>

                <div class="info-grid">

                    <div class="info-item">
                        <span><i class="fa-solid fa-paw"></i> Animal Type</span>
                        <strong><?php echo h($pet['animal_type']); ?></strong>
                    </div>

                    <div class="info-item">
                        <span><i class="fa-solid fa-cake-candles"></i> Age</span>
                        <strong><?php echo h($pet['age'] ?: 'Unknown'); ?></strong>
                    </div>

                    <div class="info-item">
                        <span><i class="fa-solid fa-venus-mars"></i> Gender</span>
                        <strong><?php echo h($pet['gender'] ?: 'Unknown'); ?></strong>
                    </div>

                    <div class="info-item">
                        <span><i class="fa-solid fa-location-dot"></i> Location</span>
                        <strong><?php echo h($pet['location'] ?: 'Not specified'); ?></strong>
                    </div>

                </div>

                <div class="description">
                    <h3>About <?php echo h($pet['pet_name']); ?></h3>

                    <p>
                        <?php
                        echo $pet['description']
                            ? h($pet['description'])
                            : 'A lovely pet waiting for a caring home.';
                        ?>
                    </p>
                </div>

                <?php if ($isLoggedIn): ?>

                    <a href="adoption-request.php?pet_id=<?php echo (int)$pet['id']; ?>"
                       class="adopt-btn">
                        <i class="fa-solid fa-heart"></i>
                        Adopt This Pet
                    </a>

                    <p class="note">
                        Submit an adoption request to give this pet a loving home.
                    </p>

                <?php else: ?>

                    <a href="login.php" class="adopt-btn">
                        <i class="fa-solid fa-right-to-bracket"></i>
                        Login to Adopt
                    </a>

                    <p class="note">
                        Please log in to submit an adoption request.
                    </p>

                <?php endif; ?>

                <!-- CONTACT OWNER -->

                <div class="contact-section" id="contact-owner">

                    <h3>
                        <i class="fa-solid fa-envelope"></i>
                        Contact Pet Owner
                    </h3>

                    <p class="contact-intro">
                        Have questions about this pet?
                        Send a message directly to the pet owner.
                    </p>

                    <?php if (isset($_GET['contact']) && $_GET['contact'] === 'success'): ?>

                        <div class="contact-notice contact-success">
                            <i class="fa-solid fa-circle-check"></i>
                            Your message has been sent successfully!
                        </div>

                    <?php elseif (isset($_GET['contact']) && $_GET['contact'] === 'error'): ?>

                        <div class="contact-notice contact-error">
                            Unable to send your message. Please try again.
                        </div>

                    <?php endif; ?>

                    <?php if (!$isLoggedIn): ?>

                        <a href="login.php" class="contact-btn">
                            <i class="fa-solid fa-right-to-bracket"></i>
                            Login to Contact Owner
                        </a>

                    <?php elseif ($isPetOwner): ?>

                        <div class="contact-notice contact-success">
                            This is your own pet listing.
                        </div>

                    <?php elseif (empty($pet['added_by'])): ?>

                        <div class="contact-notice contact-error">
                            Owner contact is currently unavailable.
                        </div>

                    <?php else: ?>

                        <form action="send-pet-message.php" method="POST">

                            <input type="hidden" name="pet_id"
                                   value="<?php echo (int)$pet['id']; ?>">

                            <input type="hidden" name="csrf_token"
                                   value="<?php echo h($csrfToken); ?>">

                            <label>Subject</label>

                            <input type="text"
                                   name="subject"
                                   placeholder="Example: Interested in adopting this pet"
                                   maxlength="255"
                                   required>

                            <label>Your Message</label>

                            <textarea name="message"
                                      placeholder="Write your message to the pet owner..."
                                      maxlength="5000"
                                      required></textarea>

                            <label>Contact Number (Optional)</label>

                            <input type="tel"
                                   name="contact_number"
                                   placeholder="Enter your phone number"
                                   maxlength="20">

                            <button type="submit" class="contact-btn">
                                <i class="fa-solid fa-paper-plane"></i>
                                Send Message
                            </button>

                        </form>

                    <?php endif; ?>

                </div>

            </div>

        </section>

    <?php else: ?>

        <div class="not-found">
            <i class="fa-solid fa-paw"></i>
            <h2>Pet Not Found</h2>
            <p>This pet is unavailable or may have already been adopted.</p>
            <a href="pets.php" class="nav-btn">Browse Available Pets</a>
        </div>

    <?php endif; ?>

</main>

<footer>
    © 2026 PetCare Connect. Made with
    <i class="fa-solid fa-heart"></i> for animals.
</footer>

</body>
</html>
