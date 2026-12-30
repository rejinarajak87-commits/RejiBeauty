<?php
session_start();
require_once 'config.php';

// Admin access only
if (
    !isset($_SESSION['user_id']) ||
    !isset($_SESSION['user_type']) ||
    $_SESSION['user_type'] !== 'admin'
) {
    header("Location: login.php");
    exit();
}

function e($value)
{
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

$message = '';
$message_type = 'success';

// Upload service photo
function uploadServiceImage($fieldName)
{
    if (
        !isset($_FILES[$fieldName]) ||
        $_FILES[$fieldName]['error'] === UPLOAD_ERR_NO_FILE
    ) {
        return ['filename' => null, 'error' => null];
    }

    if ($_FILES[$fieldName]['error'] !== UPLOAD_ERR_OK) {
        return ['filename' => null, 'error' => 'Image upload failed.'];
    }

    $file = $_FILES[$fieldName];

    if ($file['size'] > 5 * 1024 * 1024) {
        return ['filename' => null, 'error' => 'Image must be 5 MB or smaller.'];
    }

    $imageInfo = getimagesize($file['tmp_name']);

    if ($imageInfo === false) {
        return ['filename' => null, 'error' => 'Please upload a valid image.'];
    }

    $allowedTypes = [
        'image/jpeg' => 'jpg',
        'image/png'  => 'png',
        'image/webp' => 'webp'
    ];

    $mime = $imageInfo['mime'];

    if (!isset($allowedTypes[$mime])) {
        return [
            'filename' => null,
            'error' => 'Only JPG, PNG, and WebP images are allowed.'
        ];
    }

    $folder = __DIR__ . '/uploads/services/';

    if (!is_dir($folder) && !mkdir($folder, 0755, true)) {
        return ['filename' => null, 'error' => 'Could not create upload folder.'];
    }

    $filename = bin2hex(random_bytes(16)) . '.' . $allowedTypes[$mime];

    if (!move_uploaded_file($file['tmp_name'], $folder . $filename)) {
        return ['filename' => null, 'error' => 'Could not save the image.'];
    }

    return ['filename' => $filename, 'error' => null];
}

// ADD SERVICE
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['add_service'])) {
    $service_name = trim($_POST['service_name'] ?? '');
    $category = $_POST['category'] ?? '';
    $description = trim($_POST['description'] ?? '');
    $price = $_POST['price'] ?? '';
    $duration = $_POST['duration_minutes'] ?? '';

    if (
        $service_name === '' ||
        !in_array($category, ['Men', 'Women', 'Unisex'], true) ||
        !is_numeric($price) ||
        (float)$price < 0 ||
        filter_var($duration, FILTER_VALIDATE_INT) === false ||
        (int)$duration < 1
    ) {
        $message = 'Please enter valid service details.';
        $message_type = 'error';
    } else {
        $upload = uploadServiceImage('service_image');

        if ($upload['error'] !== null) {
            $message = $upload['error'];
            $message_type = 'error';
        } else {
            $image = $upload['filename'];
            $price_value = (float)$price;
            $duration_value = (int)$duration;

            $stmt = mysqli_prepare(
                $conn,
                "INSERT INTO services
                (service_name, category, description, price,
                 duration_minutes, status, image)
                VALUES (?, ?, ?, ?, ?, 'Active', ?)"
            );

            if ($stmt) {
                // Six variables: string, string, string, double, integer, string
                mysqli_stmt_bind_param(
                    $stmt,
                    "sssdis",
                    $service_name,
                    $category,
                    $description,
                    $price_value,
                    $duration_value,
                    $image
                );

                if (mysqli_stmt_execute($stmt)) {
                    mysqli_stmt_close($stmt);
                    header("Location: service.php?message=added");
                    exit();
                }

                mysqli_stmt_close($stmt);

                if ($image !== null) {
                    @unlink(__DIR__ . '/uploads/services/' . $image);
                }

                $message = 'Unable to add service. Check your database columns.';
                $message_type = 'error';
            } else {
                $message = 'Unable to prepare the add-service query.';
                $message_type = 'error';
            }
        }
    }
}

// UPDATE SERVICE
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['update_service'])) {
    $service_id = (int)($_POST['service_id'] ?? 0);
    $service_name = trim($_POST['service_name'] ?? '');
    $category = $_POST['category'] ?? '';
    $description = trim($_POST['description'] ?? '');
    $price = $_POST['price'] ?? '';
    $duration = $_POST['duration_minutes'] ?? '';

    if (
        $service_id < 1 ||
        $service_name === '' ||
        !in_array($category, ['Men', 'Women', 'Unisex'], true) ||
        !is_numeric($price) ||
        (float)$price < 0 ||
        filter_var($duration, FILTER_VALIDATE_INT) === false ||
        (int)$duration < 1
    ) {
        $message = 'Please enter valid service details.';
        $message_type = 'error';
    } else {
        $upload = uploadServiceImage('service_image');

        if ($upload['error'] !== null) {
            $message = $upload['error'];
            $message_type = 'error';
        } else {
            $new_image = $upload['filename'];
            $price_value = (float)$price;
            $duration_value = (int)$duration;

            if ($new_image !== null) {
                // Update service and replace photo
                $stmt = mysqli_prepare(
                    $conn,
                    "UPDATE services
                     SET service_name = ?, category = ?, description = ?,
                         price = ?, duration_minutes = ?, image = ?
                     WHERE service_id = ?"
                );

                if ($stmt) {
                    // Seven variables: string, string, string, double,
                    // integer, string, integer
                    mysqli_stmt_bind_param(
                        $stmt,
                        "sssd isi",
                        $service_name,
                        $category,
                        $description,
                        $price_value,
                        $duration_value,
                        $new_image,
                        $service_id
                    );

                    if (mysqli_stmt_execute($stmt)) {
                        mysqli_stmt_close($stmt);
                        header("Location: service.php?message=updated");
                        exit();
                    }

                    mysqli_stmt_close($stmt);
                    @unlink(__DIR__ . '/uploads/services/' . $new_image);
                    $message = 'Unable to update service.';
                    $message_type = 'error';
                } else {
                    @unlink(__DIR__ . '/uploads/services/' . $new_image);
                    $message = 'Unable to prepare the update query.';
                    $message_type = 'error';
                }
            } else {
                // Update details and preserve existing photo
                $stmt = mysqli_prepare(
                    $conn,
                    "UPDATE services
                     SET service_name = ?, category = ?, description = ?,
                         price = ?, duration_minutes = ?
                     WHERE service_id = ?"
                );

                if ($stmt) {
                    mysqli_stmt_bind_param(
                        $stmt,
                        "sssdii",
                        $service_name,
                        $category,
                        $description,
                        $price_value,
                        $duration_value,
                        $service_id
                    );

                    if (mysqli_stmt_execute($stmt)) {
                        mysqli_stmt_close($stmt);
                        header("Location: service.php?message=updated");
                        exit();
                    }

                    mysqli_stmt_close($stmt);
                    $message = 'Unable to update service.';
                    $message_type = 'error';
                } else {
                    $message = 'Unable to prepare the update query.';
                    $message_type = 'error';
                }
            }
        }
    }
}

// ACTIVATE OR DEACTIVATE SERVICE
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['toggle_status'])) {
    $service_id = (int)($_POST['service_id'] ?? 0);

    if ($service_id > 0) {
        $stmt = mysqli_prepare(
            $conn,
            "UPDATE services
             SET status = CASE
                 WHEN status = 'Active' THEN 'Inactive'
                 ELSE 'Active'
             END
             WHERE service_id = ?"
        );

        if ($stmt) {
            mysqli_stmt_bind_param($stmt, "i", $service_id);

            if (
                mysqli_stmt_execute($stmt) &&
                mysqli_stmt_affected_rows($stmt) > 0
            ) {
                mysqli_stmt_close($stmt);
                header("Location: service.php?message=status");
                exit();
            }

            mysqli_stmt_close($stmt);
            $message = 'Unable to change service status.';
            $message_type = 'error';
        }
    }
}

// LOAD SERVICE FOR EDITING
$edit_service = null;

if (isset($_GET['edit'])) {
    $edit_id = (int)$_GET['edit'];

    if ($edit_id > 0) {
        $stmt = mysqli_prepare(
            $conn,
            "SELECT * FROM services WHERE service_id = ? LIMIT 1"
        );

        if ($stmt) {
            mysqli_stmt_bind_param($stmt, "i", $edit_id);
            mysqli_stmt_execute($stmt);

            $result = mysqli_stmt_get_result($stmt);
            $edit_service = mysqli_fetch_assoc($result);

            mysqli_stmt_close($stmt);
        }
    }

    if (!$edit_service) {
        $message = 'Service not found.';
        $message_type = 'error';
    }
}

// SUCCESS MESSAGES
if (isset($_GET['message'])) {
    $messages = [
        'added' => 'Service added successfully!',
        'updated' => 'Service updated successfully!',
        'status' => 'Service status changed successfully.'
    ];

    if (isset($messages[$_GET['message']])) {
        $message = $messages[$_GET['message']];
        $message_type = 'success';
    }
}

// FETCH ALL SERVICES
$services_query = mysqli_query(
    $conn,
    "SELECT service_id, service_name, category, description,
            price, duration_minutes, status, image
     FROM services
     ORDER BY service_id DESC"
);

if (!$services_query) {
    die('Unable to load services. Check the services table and image column.');
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Manage Services | RejiBeauty</title>

    <style>
        * {
            box-sizing: border-box;
            margin: 0;
            padding: 0;
        }

        body {
            font-family: Arial, sans-serif;
            background: #fff5f8;
            color: #40333a;
        }

        .navbar {
            background: #d63384;
            color: white;
            padding: 18px 5%;
            display: flex;
            justify-content: space-between;
            align-items: center;
            flex-wrap: wrap;
            gap: 15px;
        }

        .brand {
            font-size: 24px;
            font-weight: bold;
        }

        nav {
            display: flex;
            flex-wrap: wrap;
            gap: 18px;
        }

        nav a {
            color: white;
            text-decoration: none;
            font-size: 14px;
        }

        .container {
            width: 92%;
            max-width: 1250px;
            margin: 30px auto;
        }

        .heading {
            margin-bottom: 24px;
        }

        .heading h1 {
            color: #b52b70;
            margin-bottom: 8px;
        }

        .heading p {
            color: #806b75;
            line-height: 1.5;
        }

        .message {
            padding: 13px 16px;
            border-radius: 8px;
            margin-bottom: 20px;
        }

        .success {
            background: #e4f8e9;
            color: #176b35;
        }

        .error {
            background: #ffe4e8;
            color: #a11d35;
        }

        .panel {
            background: white;
            padding: 25px;
            border-radius: 12px;
            box-shadow: 0 3px 14px rgba(150, 55, 100, 0.08);
            margin-bottom: 28px;
        }

        .panel h2 {
            color: #b52b70;
            font-size: 21px;
            margin-bottom: 20px;
        }

        .form-grid {
            display: grid;
            grid-template-columns: repeat(2, minmax(0, 1fr));
            gap: 18px;
        }

        .field {
            display: flex;
            flex-direction: column;
            gap: 8px;
        }

        .full {
            grid-column: 1 / -1;
        }

        label {
            font-size: 14px;
            font-weight: bold;
        }

        input, select, textarea {
            width: 100%;
            padding: 12px;
            border: 1px solid #e5c5d5;
            border-radius: 7px;
            font: inherit;
            background: #fffafd;
            color: #40333a;
        }

        textarea {
            min-height: 90px;
            resize: vertical;
        }

        .preview {
            width: 110px;
            height: 85px;
            object-fit: cover;
            border-radius: 8px;
            border: 1px solid #f1d6e3;
            margin-top: 8px;
        }

        .buttons {
            display: flex;
            gap: 10px;
            flex-wrap: wrap;
            margin-top: 20px;
        }

        .btn {
            display: inline-block;
            padding: 10px 14px;
            border: none;
            border-radius: 7px;
            cursor: pointer;
            font-size: 13px;
            font-weight: bold;
            text-align: center;
            text-decoration: none;
        }

        .primary {
            background: #d63384;
            color: white;
        }

        .primary:hover {
            background: #b52b70;
        }

        .secondary {
            background: #eee4e9;
            color: #57434d;
        }

        .status-button {
            background: #fff0f6;
            color: #a32664;
            border: 1px solid #f1c5da;
        }

        .table-wrapper {
            width: 100%;
            overflow-x: auto;
        }

        table {
            width: 100%;
            min-width: 1050px;
            border-collapse: collapse;
        }

        th, td {
            padding: 13px 12px;
            border-bottom: 1px solid #f1e3ea;
            text-align: left;
            vertical-align: middle;
            font-size: 13px;
        }

        th {
            background: #fff0f6;
            color: #9c245f;
        }

        .service-photo {
            width: 85px;
            height: 70px;
            object-fit: cover;
            border-radius: 8px;
            display: block;
        }

        .category {
            display: inline-block;
            padding: 5px 9px;
            border-radius: 20px;
            background: #fce4ef;
            color: #9c245f;
            font-size: 12px;
            font-weight: bold;
        }

        .active {
            color: #176b35;
            font-weight: bold;
        }

        .inactive {
            color: #a11d35;
            font-weight: bold;
        }

        .actions {
            display: flex;
            align-items: center;
            gap: 7px;
        }

        .actions form {
            margin: 0;
        }

        .empty {
            padding: 25px;
            text-align: center;
            color: #806b75;
        }

        footer {
            padding: 25px 10px;
            text-align: center;
            color: #8a7480;
            font-size: 13px;
        }

        @media (max-width: 650px) {
            .form-grid {
                grid-template-columns: 1fr;
            }

            .full {
                grid-column: auto;
            }

            .panel {
                padding: 17px;
            }

            .navbar {
                align-items: flex-start;
                flex-direction: column;
            }
        }
    </style>
</head>

<body>

<header class="navbar">
    <div class="brand">RejiBeauty</div>

    <nav>
        <a href="adminpage.php">Dashboard</a>
        <a href="service.php">Manage Services</a>
        <a href="logout.php">Logout</a>
    </nav>
</header>

<main class="container">

    <section class="heading">
        <h1>Manage Salon Services</h1>
        <p>Add photos, set prices, and manage your salon services.</p>
    </section>

    <?php if ($message !== ''): ?>
        <div class="message <?= e($message_type) ?>">
            <?= e($message) ?>
        </div>
    <?php endif; ?>

    <section class="panel">
        <h2><?= $edit_service ? 'Edit Service' : 'Add New Service' ?></h2>

        <form
            method="POST"
            action="service.php<?= $edit_service ? '?edit=' . (int)$edit_service['service_id'] : '' ?>"
            enctype="multipart/form-data"
        >
            <?php if ($edit_service): ?>
                <input type="hidden" name="service_id"
                       value="<?= (int)$edit_service['service_id'] ?>">
            <?php endif; ?>

            <div class="form-grid">

                <div class="field">
                    <label for="service_name">Service Name *</label>
                    <input type="text" id="service_name" name="service_name"
                           maxlength="100" required placeholder="Example: Haircut"
                           value="<?= e($edit_service['service_name'] ?? '') ?>">
                </div>

                <div class="field">
                    <label for="category">Service Category *</label>
                    <select id="category" name="category" required>
                        <?php
                        $selected_category = $edit_service['category'] ?? 'Unisex';

                        foreach (['Men', 'Women', 'Unisex'] as $option):
                        ?>
                            <option value="<?= e($option) ?>"
                                <?= $selected_category === $option ? 'selected' : '' ?>>
                                <?= e($option) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="field">
                    <label for="price">Price (Rs.) *</label>
                    <input type="number" id="price" name="price"
                           min="0" step="0.01" required
                           placeholder="Example: 500"
                           value="<?= e($edit_service['price'] ?? '') ?>">
                </div>

                <div class="field">
                    <label for="duration_minutes">Duration (minutes) *</label>
                    <input type="number" id="duration_minutes"
                           name="duration_minutes" min="1" step="1" required
                           value="<?= e($edit_service['duration_minutes'] ?? '30') ?>">
                </div>

                <div class="field full">
                    <label for="description">Description</label>
                    <textarea id="description" name="description"
                              placeholder="Describe this salon service..."><?= e($edit_service['description'] ?? '') ?></textarea>
                </div>

                <div class="field full">
                    <label for="service_image">Service Photo (optional)</label>

                    <?php if ($edit_service && !empty($edit_service['image'])): ?>
                        <div>
                            <p>Current photo:</p>
                            <img class="preview"
                                 src="uploads/services/<?= e($edit_service['image']) ?>"
                                 alt="Current service photo">
                        </div>
                    <?php endif; ?>

                    <input type="file" id="service_image" name="service_image"
                           accept="image/jpeg,image/png,image/webp">
                    <small>JPG, PNG, or WebP. Maximum size: 5 MB.</small>
                </div>

            </div>

            <div class="buttons">
                <?php if ($edit_service): ?>
                    <button type="submit" name="update_service" class="btn primary">
                        Update Service
                    </button>
                    <a href="service.php" class="btn secondary">Cancel</a>
                <?php else: ?>
                    <button type="submit" name="add_service" class="btn primary">
                        Add Service
                    </button>
                <?php endif; ?>
            </div>
        </form>
    </section>

    <section class="panel">
        <h2>All Salon Services</h2>

        <div class="table-wrapper">
            <table>
                <thead>
                    <tr>
                        <th>ID</th>
                        <th>Photo</th>
                        <th>Service Name</th>
                        <th>Category</th>
                        <th>Price</th>
                        <th>Duration</th>
                        <th>Status</th>
                        <th>Actions</th>
                    </tr>
                </thead>

                <tbody>
                    <?php if (mysqli_num_rows($services_query) > 0): ?>
                        <?php while ($service = mysqli_fetch_assoc($services_query)): ?>
                            <tr>
                                <td><?= (int)$service['service_id'] ?></td>

                                <td>
                                    <?php if (!empty($service['image'])): ?>
                                        <img class="service-photo"
                                             src="uploads/services/<?= e($service['image']) ?>"
                                             alt="<?= e($service['service_name']) ?>">
                                    <?php else: ?>
                                        <span>No photo</span>
                                    <?php endif; ?>
                                </td>

                                <td>
                                    <strong><?= e($service['service_name']) ?></strong>
                                    <?php if (!empty($service['description'])): ?>
                                        <br><small><?= e($service['description']) ?></small>
                                    <?php endif; ?>
                                </td>

                                <td>
                                    <span class="category"><?= e($service['category']) ?></span>
                                </td>

                                <td>Rs. <?= number_format((float)$service['price'], 2) ?></td>
                                <td><?= (int)$service['duration_minutes'] ?> min</td>

                                <td class="<?= $service['status'] === 'Active' ? 'active' : 'inactive' ?>">
                                    <?= e($service['status']) ?>
                                </td>

                                <td>
                                    <div class="actions">
                                        <a class="btn primary"
                                           href="service.php?edit=<?= (int)$service['service_id'] ?>">
                                            Edit
                                        </a>

                                        <form method="POST" action="service.php">
                                            <input type="hidden" name="service_id"
                                                   value="<?= (int)$service['service_id'] ?>">

                                            <button type="submit" name="toggle_status"
                                                    class="btn status-button"
                                                    onclick="return confirm('Change this service status?');">
                                                <?= $service['status'] === 'Active' ? 'Deactivate' : 'Activate' ?>
                                            </button>
                                        </form>
                                    </div>
                                </td>
                            </tr>
                        <?php endwhile; ?>
                    <?php else: ?>
                        <tr>
                            <td colspan="8" class="empty">No services have been added yet.</td>
                        </tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </section>

</main>

<footer>
    &copy; <?= date('Y') ?> RejiBeauty Salon Booking System
</footer>

</body>
</html>
