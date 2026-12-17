
<?php
session_start();

require_once __DIR__ . '/config/db.php';

// User login check
if (!isset($_SESSION['user_id'])) {
    header("Location: login.php");
    exit;
}

$userId = (int) $_SESSION['user_id'];

$userName = $_SESSION['user_name'] ?? '';
$userEmail = $_SESSION['user_email'] ?? '';

// Get pet ID
$petId = filter_input(INPUT_GET, 'pet_id', FILTER_VALIDATE_INT);

if (!$petId && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $petId = filter_input(INPUT_POST, 'pet_id', FILTER_VALIDATE_INT);
}

if (!$petId) {
    die("Invalid pet selection.");
}

// CSRF token
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

$message = "";
$success = false;

// Get selected pet
$stmt = $conn->prepare(
    "SELECT id, pet_name, animal_type, breed, age, gender, location, image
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
    die("This pet is no longer available for adoption.");
}

// Default form values
$applicantName = $userName;
$applicantEmail = $userEmail;
$phone = "";
$address = "";
$city = "";
$occupation = "";
$homeType = "";
$previousPet = "";
$reason = "";

// Submit form
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $token = $_POST['csrf_token'] ?? '';

    $applicantName = trim($_POST['applicant_name'] ?? '');
    $applicantEmail = trim($_POST['applicant_email'] ?? '');
    $phone = trim($_POST['phone'] ?? '');
    $address = trim($_POST['address'] ?? '');
    $city = trim($_POST['city'] ?? '');
    $occupation = trim($_POST['occupation'] ?? '');
    $homeType = trim($_POST['home_type'] ?? '');
    $previousPet = trim($_POST['previous_pet'] ?? '');
    $reason = trim($_POST['reason'] ?? '');

    if (!hash_equals($_SESSION['csrf_token'], $token)) {
        $message = "Invalid request. Please refresh the page and try again.";

    } elseif (
        $applicantName === '' ||
        $applicantEmail === '' ||
        $phone === '' ||
        $address === '' ||
        $city === '' ||
        $occupation === '' ||
        $homeType === '' ||
        $previousPet === '' ||
        $reason === ''
    ) {
        $message = "Please fill in all required fields.";

    } elseif (!filter_var($applicantEmail, FILTER_VALIDATE_EMAIL)) {
        $message = "Please enter a valid email address.";

    } elseif (!preg_match('/^[0-9+\-\s()]{7,20}$/', $phone)) {
        $message = "Please enter a valid phone number.";

    } elseif (strlen($reason) < 10) {
        $message = "Please enter at least 10 characters for your reason.";

    } elseif (!in_array($homeType, ['House', 'Apartment'], true)) {
        $message = "Please select a valid home type.";

    } elseif (!in_array($previousPet, ['Yes', 'No'], true)) {
        $message = "Please select a valid previous pet experience.";

    } else {

        // Check duplicate pending request
        $check = $conn->prepare(
            "SELECT id FROM adoption_requests
             WHERE user_id = ? AND pet_id = ? AND status = 'pending'
             LIMIT 1"
        );

        $check->bind_param("ii", $userId, $petId);
        $check->execute();

        $duplicate = $check->get_result()->num_rows > 0;

        $check->close();

        if ($duplicate) {

            $message = "You already have a pending adoption request for this pet.";

        } else {

            $status = "pending";

            $insert = $conn->prepare(
                "INSERT INTO adoption_requests
                (
                    user_id,
                    pet_id,
                    reason,
                    status,
                    request_date,
                    applicant_name,
                    applicant_email,
                    phone,
                    address,
                    city,
                    occupation,
                    home_type,
                    previous_pet
                )
                VALUES (?, ?, ?, ?, NOW(), ?, ?, ?, ?, ?, ?, ?, ?)"
            );

            $insert->bind_param(
                "iissssssssss",
                $userId,
                $petId,
                $reason,
                $status,
                $applicantName,
                $applicantEmail,
                $phone,
                $address,
                $city,
                $occupation,
                $homeType,
                $previousPet
            );

            if ($insert->execute()) {

                $success = true;
                $message = "Your adoption request has been submitted successfully!";

                $_SESSION['csrf_token'] = bin2hex(random_bytes(32));

            } else {

                $message = "Unable to submit your request. Please try again.";
            }

            $insert->close();
        }
    }
}
?>

<!DOCTYPE html>
<html lang="en">

<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">

<title>Adoption Request | PetCare Connect</title>

<link rel="preconnect" href="https://fonts.googleapis.com">
<link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">

<style>

* {
    margin: 0;
    padding: 0;
    box-sizing: border-box;
    font-family: 'DM Sans', sans-serif;
}

body {
    background: #f7f6ef;
    color: #244b43;
    padding: 35px 15px;
}

.container {
    max-width: 850px;
    margin: auto;
}

.back-link {
    display: inline-block;
    margin-bottom: 22px;
    color: #244b43;
    text-decoration: none;
    font-weight: 700;
}

.back-link:hover {
    color: #b68a42;
}

.form-card {
    background: #ffffff;
    padding: 35px;
    border-radius: 18px;
    box-shadow: 0 8px 35px rgba(0,0,0,0.06);
}

.header {
    margin-bottom: 28px;
}

.header h1 {
    font-size: 30px;
    margin-bottom: 8px;
}

.header p {
    color: #777;
    font-size: 14px;
}

.pet-box {
    display: flex;
    align-items: center;
    gap: 20px;
    background: #f1f5ed;
    padding: 16px;
    border-radius: 13px;
    margin-bottom: 30px;
}

.pet-box img {
    width: 125px;
    height: 115px;
    object-fit: cover;
    border-radius: 10px;
}

.pet-box h3 {
    margin-bottom: 8px;
    font-size: 20px;
}

.pet-box p {
    color: #6b7771;
    font-size: 13px;
    margin-top: 5px;
}

.section-title {
    font-size: 18px;
    margin: 28px 0 18px;
    padding-bottom: 10px;
    border-bottom: 1px solid #e8e8df;
}

.form-grid {
    display: grid;
    grid-template-columns: 1fr 1fr;
    gap: 18px;
}

.form-group {
    margin-bottom: 18px;
}

.full-width {
    grid-column: 1 / -1;
}

label {
    display: block;
    font-size: 13px;
    font-weight: 700;
    margin-bottom: 8px;
}

input,
select,
textarea {
    width: 100%;
    padding: 13px 14px;
    border: 1px solid #deded6;
    border-radius: 9px;
    outline: none;
    font-size: 14px;
    background: #fff;
    color: #333;
}

input:focus,
select:focus,
textarea:focus {
    border-color: #477b68;
    box-shadow: 0 0 0 3px rgba(71,123,104,0.09);
}

input[readonly] {
    background: #f4f5f0;
    color: #6b7771;
    cursor: not-allowed;
}

textarea {
    min-height: 125px;
    resize: vertical;
}

.submit-btn {
    width: 100%;
    padding: 15px;
    margin-top: 15px;
    border: none;
    border-radius: 10px;
    background: #244b43;
    color: white;
    font-size: 15px;
    font-weight: 700;
    cursor: pointer;
    transition: 0.3s;
}

.submit-btn:hover {
    background: #37695b;
    transform: translateY(-2px);
}

.message {
    padding: 14px;
    margin-bottom: 22px;
    border-radius: 9px;
    background: #fff0df;
    color: #8a4d18;
    font-size: 14px;
}

.message.success {
    background: #e6f5e9;
    color: #246b37;
}

.message a {
    color: inherit;
    font-weight: 700;
}

@media(max-width: 600px) {

    .form-card {
        padding: 22px;
    }

    .form-grid {
        grid-template-columns: 1fr;
        gap: 0;
    }

    .full-width {
        grid-column: auto;
    }

    .pet-box {
        flex-direction: column;
        align-items: flex-start;
    }

    .pet-box img {
        width: 100%;
        height: 190px;
    }

    .header h1 {
        font-size: 25px;
    }
}

</style>
</head>

<body>

<div class="container">

    <a href="pet-details.php?id=<?php echo (int)$pet['id']; ?>" class="back-link">
        ← Back to Pet Details
    </a>

    <div class="form-card">

        <div class="header">
            <h1>Adoption Request 🐾</h1>
            <p>Complete the form below to give this lovely pet a new home.</p>
        </div>

        <?php if ($message): ?>
            <div class="message <?php echo $success ? 'success' : ''; ?>">
                <?php echo htmlspecialchars($message); ?>

                <?php if ($success): ?>
                    <br><br>
                    <a href="pets.php">Browse More Pets →</a>
                <?php endif; ?>
            </div>
        <?php endif; ?>

        <div class="pet-box">

            <?php if (!empty($pet['image'])): ?>
                <img
                    src="assets/images/pets/<?php echo htmlspecialchars(basename($pet['image'])); ?>"
                    alt="Pet Image"
                >
            <?php else: ?>
                <img
                    src="https://placehold.co/300x250?text=Pet"
                    alt="No Pet Image"
                >
            <?php endif; ?>

            <div>
                <h3><?php echo htmlspecialchars($pet['pet_name']); ?></h3>

                <p>
                    <?php echo htmlspecialchars($pet['animal_type']); ?>
                    | <?php echo htmlspecialchars($pet['breed'] ?? 'Unknown'); ?>
                </p>

                <p>
                    Age: <?php echo htmlspecialchars((string)$pet['age']); ?>
                </p>

                <p>
                    Gender: <?php echo htmlspecialchars($pet['gender']); ?>
                </p>

                <p>
                    Location: <?php echo htmlspecialchars($pet['location']); ?>
                </p>
            </div>

        </div>

        <?php if (!$success): ?>

        <form method="POST">

            <input type="hidden" name="pet_id"
                   value="<?php echo (int)$pet['id']; ?>">

            <input type="hidden" name="csrf_token"
                   value="<?php echo htmlspecialchars($_SESSION['csrf_token']); ?>">

            <h2 class="section-title">01. Applicant Details</h2>

            <div class="form-grid">

                <div class="form-group">
                    <label>Full Name *</label>
                    <input type="text"
                           name="applicant_name"
                           value="<?php echo htmlspecialchars($applicantName); ?>"
                           maxlength="150"
                           required>
                </div>

                <div class="form-group">
                    <label>Email Address *</label>
                    <input type="email"
                           name="applicant_email"
                           value="<?php echo htmlspecialchars($applicantEmail); ?>"
                           maxlength="190"
                           required>
                </div>

                <div class="form-group">
                    <label>Phone Number *</label>
                    <input type="tel"
                           name="phone"
                           placeholder="Enter your phone number"
                           value="<?php echo htmlspecialchars($phone); ?>"
                           maxlength="20"
                           required>
                </div>

                <div class="form-group">
                    <label>City *</label>
                    <input type="text"
                           name="city"
                           placeholder="Enter your city"
                           value="<?php echo htmlspecialchars($city); ?>"
                           maxlength="100"
                           required>
                </div>

                <div class="form-group full-width">
                    <label>Home Address *</label>
                    <textarea name="address"
                              placeholder="Enter your full address"
                              required><?php echo htmlspecialchars($address); ?></textarea>
                </div>

                <div class="form-group full-width">
                    <label>Occupation *</label>
                    <input type="text"
                           name="occupation"
                           placeholder="Enter your occupation"
                           value="<?php echo htmlspecialchars($occupation); ?>"
                           maxlength="100"
                           required>
                </div>

            </div>

            <h2 class="section-title">02. Home & Pet Experience</h2>

            <div class="form-grid">

                <div class="form-group">
                    <label>Home Type *</label>

                    <select name="home_type" required>
                        <option value="">Select Home Type</option>

                        <option value="House"
                            <?php echo $homeType === 'House' ? 'selected' : ''; ?>>
                            House
                        </option>

                        <option value="Apartment"
                            <?php echo $homeType === 'Apartment' ? 'selected' : ''; ?>>
                            Apartment
                        </option>
                    </select>
                </div>

                <div class="form-group">
                    <label>Have you owned a pet before? *</label>

                    <select name="previous_pet" required>
                        <option value="">Select an option</option>

                        <option value="Yes"
                            <?php echo $previousPet === 'Yes' ? 'selected' : ''; ?>>
                            Yes
                        </option>

                        <option value="No"
                            <?php echo $previousPet === 'No' ? 'selected' : ''; ?>>
                            No
                        </option>
                    </select>
                </div>

            </div>

            <h2 class="section-title">03. Adoption Reason</h2>

            <div class="form-group">
                <label>Why do you want to adopt this pet? *</label>

                <textarea name="reason"
                          placeholder="Tell us why you want to adopt this pet and how you will care for it..."
                          minlength="10"
                          maxlength="2000"
                          required><?php echo htmlspecialchars($reason); ?></textarea>
            </div>

            <button type="submit" class="submit-btn">
                Submit Adoption Request
            </button>

        </form>

        <?php endif; ?>

    </div>

</div>

</body>
</html>
