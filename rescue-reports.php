
<?php
session_start();
require_once __DIR__ . '/config/db.php';

if (!isset($_SESSION['user_id'])) {
    header("Location: login.php");
    exit;
}

$sql = "SELECT * FROM rescue_reports
        WHERE status = 'rescued'
        ORDER BY reported_at DESC";

$result = $conn->query($sql);
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Rescue Reports | PetCare Connect</title>

    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;500;600;700&display=swap" rel="stylesheet">

    <style>
        * {
            box-sizing: border-box;
        }

        body {
            margin: 0;
            padding: 30px;
            font-family: 'Poppins', sans-serif;
            background: #f7f8f5;
            color: #173e3c;
        }

        .container {
            max-width: 1150px;
            margin: auto;
        }

        .top {
            display: flex;
            justify-content: space-between;
            align-items: center;
            flex-wrap: wrap;
            gap: 15px;
            margin-bottom: 30px;
        }

        h1 {
            margin: 0 0 8px;
        }

        .top p {
            color: #777;
            margin: 0;
        }

        .btn {
            display: inline-block;
            padding: 11px 20px;
            background: #173e3c;
            color: white;
            text-decoration: none;
            border-radius: 8px;
            font-size: 14px;
        }

        .reports {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(280px, 1fr));
            gap: 22px;
        }

        .report-card {
            background: white;
            border-radius: 14px;
            overflow: hidden;
            box-shadow: 0 4px 18px rgba(0,0,0,0.06);
        }

        .report-card img {
            width: 100%;
            height: 210px;
            object-fit: cover;
        }

        .report-content {
            padding: 20px;
        }

        .report-content h3 {
            margin-top: 0;
        }

        .report-content p {
            color: #666;
            font-size: 14px;
            line-height: 1.7;
        }

        .empty {
            background: white;
            padding: 35px;
            border-radius: 12px;
            text-align: center;
            color: #777;
        }

        @media(max-width: 600px) {
            body {
                padding: 18px;
            }
        }
    </style>
</head>

<body>
<div class="container">

    <div class="top">
        <div>
            <h1>Rescue Reports</h1>
            <p>Animals successfully rescued by our community.</p>
        </div>

        <a href="dashboard.php" class="btn">Back to Dashboard</a>
    </div>

    <div class="reports">

        <?php if ($result && $result->num_rows > 0): ?>

            <?php while ($report = $result->fetch_assoc()): ?>

                <div class="report-card">

                    <?php
                    $imagePath = $report['image'] ?? '';
                    $imageExists = $imagePath !== '' && file_exists(__DIR__ . '/' . $imagePath);
                    ?>

                    <?php if ($imageExists): ?>
                        <img src="<?php echo htmlspecialchars($imagePath); ?>" alt="Rescued animal">
                    <?php else: ?>
                        <img src="assets/images/pets/default-pet.jpg" alt="Animal image">
                    <?php endif; ?>

                    <div class="report-content">

                        <h3>
                            <?php echo htmlspecialchars($report['animal_type']); ?>
                        </h3>

                        <p>
                            <?php echo nl2br(htmlspecialchars($report['description'])); ?>
                        </p>

                        <p>
                            <strong>Location:</strong>
                            <?php echo htmlspecialchars($report['location']); ?>
                        </p>

                        <p>
                            <strong>Contact:</strong>
                            <?php echo htmlspecialchars($report['contact_number']); ?>
                        </p>

                        <p>
                            <strong>Reported:</strong>
                            <?php echo htmlspecialchars($report['reported_at']); ?>
                        </p>

                    </div>
                </div>

            <?php endwhile; ?>

        <?php else: ?>

            <div class="empty">
                <h3>No rescued animals yet</h3>
                <p>Approved rescue updates will appear here.</p>
            </div>

        <?php endif; ?>

    </div>
</div>
</body>
</html>
