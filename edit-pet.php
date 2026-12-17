
<?php
session_start();

require_once __DIR__ . '/config/db.php';

if (!isset($_SESSION['user_id'])) {
    header("Location: login.php");
    exit;
}

if (($_SESSION['user_role'] ?? '') !== 'admin') {
    die("Access Denied!");
}

$petId = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);

if (!$petId) {
    die("Invalid Pet ID");
}

$stmt = $conn->prepare("SELECT * FROM pets WHERE id = ?");
$stmt->bind_param("i", $petId);
$stmt->execute();

$result = $stmt->get_result();
$pet = $result->fetch_assoc();
$stmt->close();

if (!$pet) {
    die("Pet not found!");
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">

<title>Edit Pet | PetCare Connect</title>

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
    min-height: 100vh;
    padding: 45px 20px;
    background: #f7f8f5;
    color: #253b3b;
}

/* MAIN CONTAINER */

.container {
    max-width: 760px;
    margin: auto;
    background: #ffffff;
    padding: 38px 42px;
    border-radius: 22px;
    border: 1px solid #e1eae4;
    box-shadow: 0 12px 35px rgba(23, 62, 60, 0.09);
}

/* HEADER */

.page-header {
    display: flex;
    align-items: center;
    gap: 17px;
    margin-bottom: 30px;
    padding-bottom: 24px;
    border-bottom: 1px solid #edf0eb;
}

.header-icon {
    width: 55px;
    height: 55px;
    flex-shrink: 0;
    display: grid;
    place-items: center;
    background: #e0f1e7;
    color: #28715a;
    border-radius: 16px;
    font-size: 22px;
}

.page-header h2 {
    color: #173e3c;
    font-size: 23px;
    font-weight: 700;
    margin-bottom: 5px;
}

.page-header p {
    color: #89958f;
    font-size: 12px;
}

/* FORM */

.form-group {
    margin-bottom: 19px;
}

label {
    display: block;
    margin-bottom: 8px;
    color: #31534a;
    font-size: 12px;
    font-weight: 600;
}

input,
select,
textarea {
    width: 100%;
    padding: 13px 15px;
    border: 1px solid #dce8e1;
    border-radius: 10px;
    background: #fbfdfb;
    color: #344e45;
    font-size: 12px;
    outline: none;
    transition: 0.3s;
}

input:focus,
select:focus,
textarea:focus {
    border-color: #39816c;
    background: #ffffff;
    box-shadow: 0 0 0 3px rgba(57, 129, 108, 0.10);
}

textarea {
    min-height: 115px;
    resize: vertical;
}

input[type="file"] {
    background: #f5faf7;
    padding: 11px;
    cursor: pointer;
}

/* TWO COLUMN FORM */

.form-row {
    display: grid;
    grid-template-columns: 1fr 1fr;
    gap: 18px;
}

/* IMAGE PREVIEW */

.image-section {
    background: #f5faf7;
    border: 1px solid #e1ece5;
    padding: 18px;
    border-radius: 14px;
    margin-top: 10px;
}

.image-section label {
    margin-bottom: 12px;
}

.current-image {
    display: block;
    width: 145px;
    height: 120px;
    object-fit: cover;
    border-radius: 12px;
    border: 3px solid #ffffff;
    box-shadow: 0 5px 15px rgba(23, 62, 60, 0.12);
}

.image-note {
    color: #89958f;
    font-size: 10px;
    margin-top: 10px;
}

/* BUTTONS */

.button-group {
    display: flex;
    align-items: center;
    gap: 12px;
    margin-top: 30px;
    padding-top: 22px;
    border-top: 1px solid #edf0eb;
}

.update-btn {
    border: none;
    background: #245c50;
    color: white;
    padding: 13px 23px;
    border-radius: 10px;
    font-size: 12px;
    font-weight: 700;
    cursor: pointer;
    transition: 0.3s;
}

.update-btn:hover {
    background: #173e3c;
    transform: translateY(-2px);
}

.update-btn i {
    margin-right: 7px;
}

.back {
    display: inline-block;
    background: #fff0df;
    color: #a66a32;
    padding: 13px 22px;
    border-radius: 10px;
    font-size: 12px;
    font-weight: 700;
    transition: 0.3s;
}

.back:hover {
    background: #ffe4c5;
}

.back i {
    margin-right: 6px;
}

/* RESPONSIVE */

@media(max-width: 600px) {

    body {
        padding: 20px 12px;
    }

    .container {
        padding: 25px 19px;
    }

    .page-header h2 {
        font-size: 19px;
    }

    .form-row {
        grid-template-columns: 1fr;
        gap: 0;
    }

    .button-group {
        flex-direction: column;
        align-items: stretch;
    }

    .update-btn,
    .back {
        text-align: center;
        width: 100%;
    }

}

</style>
</head>

<body>

<div class="container">

    <!-- HEADER -->

    <div class="page-header">

        <div class="header-icon">
            <i class="fa-solid fa-pen-to-square"></i>
        </div>

        <div>
            <h2>Edit Pet Details</h2>
            <p>Update your pet information and keep the details up to date.</p>
        </div>

    </div>


    <!-- EDIT FORM -->

    <form action="update-pet.php" method="POST" enctype="multipart/form-data">

        <input type="hidden" name="pet_id"
               value="<?php echo (int)$pet['id']; ?>">


        <div class="form-group">

            <label>Pet Name</label>

            <input type="text" name="pet_name"
                   value="<?php echo htmlspecialchars($pet['pet_name']); ?>" required>

        </div>


        <div class="form-row">

            <div class="form-group">

                <label>Animal Type</label>

                <select name="animal_type" required>

                    <option value="Dog" <?php if($pet['animal_type']=='Dog') echo 'selected'; ?>>Dog</option>

                    <option value="Cat" <?php if($pet['animal_type']=='Cat') echo 'selected'; ?>>Cat</option>

                    <option value="Other" <?php if($pet['animal_type']=='Other') echo 'selected'; ?>>Other</option>

                </select>

            </div>


            <div class="form-group">

                <label>Breed</label>

                <input type="text" name="breed"
                       value="<?php echo htmlspecialchars($pet['breed'] ?? ''); ?>">

            </div>

        </div>


        <div class="form-row">

            <div class="form-group">

                <label>Age</label>

                <input type="text" name="age"
                       value="<?php echo htmlspecialchars($pet['age'] ?? ''); ?>">

            </div>


            <div class="form-group">

                <label>Gender</label>

                <select name="gender">

                    <option value="Male" <?php if($pet['gender']=='Male') echo 'selected'; ?>>Male</option>

                    <option value="Female" <?php if($pet['gender']=='Female') echo 'selected'; ?>>Female</option>

                </select>

            </div>

        </div>


        <div class="form-group">

            <label>Description</label>

            <textarea name="description"><?php echo htmlspecialchars($pet['description'] ?? ''); ?></textarea>

        </div>


        <div class="form-row">

            <div class="form-group">

                <label>Location</label>

                <input type="text" name="location"
                       value="<?php echo htmlspecialchars($pet['location'] ?? ''); ?>">

            </div>


            <div class="form-group">

                <label>Adoption Status</label>

                <select name="status">

                    <option value="available" <?php if($pet['status']=='available') echo 'selected'; ?>>Available</option>

                    <option value="adopted" <?php if($pet['status']=='adopted') echo 'selected'; ?>>Adopted</option>

                </select>

            </div>

        </div>


        <!-- CURRENT IMAGE -->

        <div class="image-section">

            <label>
                <i class="fa-solid fa-image"></i>
                Current Pet Image
            </label>

            <?php if (!empty($pet['image'])): ?>

                <img class="current-image"
                     src="<?php echo htmlspecialchars($pet['image']); ?>"
                     alt="Pet Image">

            <?php else: ?>

                <p class="image-note">No image uploaded for this pet.</p>

            <?php endif; ?>

            <p class="image-note">
                You can upload a new image if you want to change the current one.
            </p>

        </div>


        <div class="form-group" style="margin-top:20px;">

            <label>Change Image (Optional)</label>

            <input type="file" name="image" accept="image/*">

        </div>


        <!-- ACTION BUTTONS -->

        <div class="button-group">

            <button type="submit" class="update-btn">
                <i class="fa-solid fa-floppy-disk"></i>
                Update Pet
            </button>

            <a class="back" href="dashboard.php#manage-pets">
                <i class="fa-solid fa-arrow-left"></i>
                Cancel
            </a>

        </div>

    </form>

</div>

</body>
</html>
