<?php
session_start();

require_once 'config.php';

// Only logged-in staff can access this page
if (
    !isset($_SESSION['user_id']) ||
    !isset($_SESSION['user_type']) ||
    $_SESSION['user_type'] !== 'staff'
) {
    header("Location: login.php");
    exit();
}

$staff_id = (int)($_SESSION['staff_id'] ?? 0);
$staff_name = $_SESSION['staff_name'] ?? $_SESSION['user_name'] ?? 'Staff';
$staff_email = $_SESSION['user_email'] ?? '';

if ($staff_id <= 0) {
    session_unset();
    session_destroy();
    header("Location: login.php");
    exit();
}

// Confirm staff profile exists and is active
$profile_stmt = mysqli_prepare(
    $conn,
    "SELECT id, staff_name, email, specialization, status
     FROM staff
     WHERE id = ?
     LIMIT 1"
);

if (!$profile_stmt) {
    die("Unable to load staff profile.");
}

mysqli_stmt_bind_param($profile_stmt, "i", $staff_id);
mysqli_stmt_execute($profile_stmt);

$profile_result = mysqli_stmt_get_result($profile_stmt);
$staff_profile = mysqli_fetch_assoc($profile_result);

mysqli_stmt_close($profile_stmt);

if (!$staff_profile || strtolower($staff_profile['status']) !== 'active') {
    session_unset();
    session_destroy();
    header("Location: login.php");
    exit();
}

$staff_name = $staff_profile['staff_name'];
$staff_email = $staff_profile['email'];
$specialization = $staff_profile['specialization'] ?? 'General Services';

// Handle appointment status updates
$update_error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['update_status'])) {

    $appointment_id = filter_input(
        INPUT_POST,
        'appointment_id',
        FILTER_VALIDATE_INT
    );

    $new_status = trim($_POST['status'] ?? '');

    $allowed_statuses = ['Confirmed', 'Completed', 'Cancelled'];

    if (!$appointment_id || !in_array($new_status, $allowed_statuses, true)) {
        $update_error = "Invalid appointment update.";
    } else {

        // Only update appointments assigned to this staff member
        $update_stmt = mysqli_prepare(
            $conn,
            "UPDATE appointments
             SET status = ?
             WHERE appointment_id = ?
             AND staff_id = ?
             AND status IN ('Pending', 'Confirmed')"
        );

        if (!$update_stmt) {
            $update_error = "Unable to update appointment.";
        } else {

            mysqli_stmt_bind_param(
                $update_stmt,
                "sii",
                $new_status,
                $appointment_id,
                $staff_id
            );

            mysqli_stmt_execute($update_stmt);
            $changed = mysqli_stmt_affected_rows($update_stmt);

            mysqli_stmt_close($update_stmt);

            if ($changed > 0) {
                header("Location: staff_dashboard.php?updated=1");
                exit();
            } else {
                $update_error = "Appointment could not be updated. It may already have changed.";
            }
        }
    }
}

// Appointment statistics
$stats_sql = "
    SELECT
        COUNT(*) AS total_appointments,
        COALESCE(SUM(status = 'Pending'), 0) AS pending_appointments,
        COALESCE(SUM(status = 'Confirmed'), 0) AS confirmed_appointments,
        COALESCE(SUM(status = 'Completed'), 0) AS completed_appointments
    FROM appointments
    WHERE staff_id = ?
";

$stats_stmt = mysqli_prepare($conn, $stats_sql);
mysqli_stmt_bind_param($stats_stmt, "i", $staff_id);
mysqli_stmt_execute($stats_stmt);

$stats_result = mysqli_stmt_get_result($stats_stmt);
$stats = mysqli_fetch_assoc($stats_result);

mysqli_stmt_close($stats_stmt);

// Get appointments assigned to this staff member
$appointments_sql = "
    SELECT
        a.appointment_id,
        a.client_id,
        a.service_id,
        a.appointment_date,
        a.appointment_time,
        a.status,
        a.notes,
        u.name AS client_name,
        u.email AS client_email,
        s.service_name,
        s.price,
        s.duration_minutes
    FROM appointments a
    LEFT JOIN user_form u ON a.client_id = u.id
    LEFT JOIN services s ON a.service_id = s.service_id
    WHERE a.staff_id = ?
    ORDER BY
        CASE
            WHEN a.status = 'Pending' THEN 1
            WHEN a.status = 'Confirmed' THEN 2
            WHEN a.status = 'Completed' THEN 3
            WHEN a.status = 'Cancelled' THEN 4
            ELSE 5
        END,
        a.appointment_date DESC,
        a.appointment_time DESC
";

$appointments_stmt = mysqli_prepare($conn, $appointments_sql);
mysqli_stmt_bind_param($appointments_stmt, "i", $staff_id);
mysqli_stmt_execute($appointments_stmt);

$appointments_result = mysqli_stmt_get_result($appointments_stmt);
$appointments = [];

while ($appointment = mysqli_fetch_assoc($appointments_result)) {
    $appointments[] = $appointment;
}

mysqli_stmt_close($appointments_stmt);

// Today's appointments
$today_sql = "
    SELECT COUNT(*) AS today_count
    FROM appointments
    WHERE staff_id = ?
    AND appointment_date = CURDATE()
    AND status IN ('Pending', 'Confirmed')
";

$today_stmt = mysqli_prepare($conn, $today_sql);
mysqli_stmt_bind_param($today_stmt, "i", $staff_id);
mysqli_stmt_execute($today_stmt);

$today_result = mysqli_stmt_get_result($today_stmt);
$today_data = mysqli_fetch_assoc($today_result);
$today_count = (int)($today_data['today_count'] ?? 0);

mysqli_stmt_close($today_stmt);
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Staff Dashboard | RejiBeauty</title>

    <style>
        * {
            box-sizing: border-box;
            margin: 0;
            padding: 0;
        }

        body {
            font-family: Arial, sans-serif;
            background: #fff5f8;
            color: #49343d;
        }

        .navbar {
            background: #c46d8c;
            color: white;
            padding: 18px 5%;
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 15px;
            flex-wrap: wrap;
        }

        .navbar h2 {
            font-size: 22px;
        }

        .navbar a {
            color: white;
            text-decoration: none;
            font-weight: bold;
        }

        .navbar a:hover {
            text-decoration: underline;
        }

        .container {
            width: 92%;
            max-width: 1250px;
            margin: 30px auto;
        }

        .welcome {
            background: white;
            padding: 25px;
            border-radius: 15px;
            box-shadow: 0 4px 15px rgba(130, 70, 90, 0.08);
            margin-bottom: 25px;
        }

        .welcome h1 {
            color: #a34669;
            font-size: 27px;
            margin-bottom: 10px;
        }

        .welcome p {
            color: #806b74;
            margin-top: 7px;
            overflow-wrap: anywhere;
        }

        .stats {
            display: grid;
            grid-template-columns: repeat(4, minmax(0, 1fr));
            gap: 18px;
            margin-bottom: 30px;
        }

        .stat-card {
            background: white;
            padding: 23px;
            border-radius: 14px;
            border-left: 5px solid #d884a2;
            box-shadow: 0 4px 15px rgba(130, 70, 90, 0.07);
        }

        .stat-card h3 {
            color: #806b74;
            font-size: 14px;
            margin-bottom: 12px;
        }

        .stat-card p {
            font-size: 30px;
            font-weight: bold;
            color: #b65379;
        }

        .section {
            background: white;
            padding: 25px;
            border-radius: 15px;
            box-shadow: 0 4px 15px rgba(130, 70, 90, 0.07);
            margin-bottom: 30px;
        }

        .section h2 {
            color: #a34669;
            margin-bottom: 20px;
            font-size: 22px;
        }

        .message {
            background: #e7f8ed;
            border: 1px solid #b9e5c8;
            color: #216a3b;
            padding: 12px;
            border-radius: 8px;
            margin-bottom: 20px;
        }

        .error {
            background: #fff0f2;
            border: 1px solid #f2cbd4;
            color: #a00028;
            padding: 12px;
            border-radius: 8px;
            margin-bottom: 20px;
        }

        .table-wrapper {
            width: 100%;
            overflow-x: auto;
        }

        table {
            width: 100%;
            min-width: 850px;
            border-collapse: collapse;
        }

        th, td {
            padding: 14px 12px;
            text-align: left;
            border-bottom: 1px solid #f1dfe6;
            font-size: 14px;
            vertical-align: top;
        }

        th {
            background: #fff0f5;
            color: #a34669;
        }

        tbody tr:hover {
            background: #fffafd;
        }

        .status {
            display: inline-block;
            padding: 6px 10px;
            border-radius: 20px;
            font-size: 12px;
            font-weight: bold;
        }

        .Pending {
            background: #fff1cc;
            color: #8a6100;
        }

        .Confirmed {
            background: #dff2ff;
            color: #155d8b;
        }

        .Completed {
            background: #ddf5e5;
            color: #206b3b;
        }

        .Cancelled {
            background: #ffe2e5;
            color: #a22235;
        }

        .status-form {
            display: flex;
            align-items: center;
            gap: 7px;
            flex-wrap: wrap;
        }

        .status-form select {
            padding: 8px;
            border: 1px solid #e4c3d0;
            border-radius: 7px;
            background: white;
        }

        .btn {
            border: none;
            padding: 9px 12px;
            border-radius: 7px;
            cursor: pointer;
            font-weight: bold;
            font-size: 12px;
        }

        .btn-update {
            background: #c46d8c;
            color: white;
        }

        .btn-update:hover {
            background: #a34669;
        }

        .no-data {
            color: #806b74;
            padding: 20px 0;
        }

        footer {
            text-align: center;
            padding: 25px;
            color: #806b74;
            font-size: 13px;
        }

        @media (max-width: 900px) {
            .stats {
                grid-template-columns: repeat(2, minmax(0, 1fr));
            }
        }

        @media (max-width: 500px) {
            .stats {
                grid-template-columns: 1fr;
            }

            .navbar h2 {
                font-size: 18px;
            }

            .welcome h1 {
                font-size: 23px;
            }

            .section {
                padding: 17px;
            }
        }
    </style>
</head>

<body>

<nav class="navbar">
    <h2>RejiBeauty | Staff Dashboard</h2>
    <a href="logout.php">Logout</a>
</nav>

<main class="container">

    <section class="welcome">
        <h1>Welcome, <?= htmlspecialchars($staff_name, ENT_QUOTES, 'UTF-8') ?>!</h1>

        <p>
            <strong>Email:</strong>
            <?= htmlspecialchars($staff_email, ENT_QUOTES, 'UTF-8') ?>
        </p>

        <p>
            <strong>Specialization:</strong>
            <?= htmlspecialchars($specialization, ENT_QUOTES, 'UTF-8') ?>
        </p>

        
    </section>

    <?php if (isset($_GET['updated'])): ?>
        <div class="message">Appointment status updated successfully.</div>
    <?php endif; ?>

    <?php if ($update_error !== ''): ?>
        <div class="error">
            <?= htmlspecialchars($update_error, ENT_QUOTES, 'UTF-8') ?>
        </div>
    <?php endif; ?>

    <section class="stats">

        <div class="stat-card">
            <h3>Total Appointments</h3>
            <p><?= (int)($stats['total_appointments'] ?? 0) ?></p>
        </div>

        <div class="stat-card">
            <h3>Pending</h3>
            <p><?= (int)($stats['pending_appointments'] ?? 0) ?></p>
        </div>

        <div class="stat-card">
            <h3>Confirmed</h3>
            <p><?= (int)($stats['confirmed_appointments'] ?? 0) ?></p>
        </div>

        <div class="stat-card">
            <h3>Today's Appointments</h3>
            <p><?= $today_count ?></p>
        </div>

    </section>

    <section class="section">
        <h2>My Appointments</h2>

        <?php if (empty($appointments)): ?>

            <p class="no-data">
                No appointments have been assigned to you yet.
            </p>

        <?php else: ?>

            <div class="table-wrapper">
                <table>
                    <thead>
                        <tr>
                            <th>ID</th>
                            <th>Client</th>
                            <th>Service</th>
                            <th>Date</th>
                            <th>Time</th>
                            <th>Price</th>
                            <th>Status</th>
                            <th>Notes</th>
                            <th>Action</th>
                        </tr>
                    </thead>

                    <tbody>
                    <?php foreach ($appointments as $appointment): ?>

                        <?php
                        $status = $appointment['status'] ?? 'Pending';
                        $status_class = in_array(
                            $status,
                            ['Pending', 'Confirmed', 'Completed', 'Cancelled'],
                            true
                        ) ? $status : 'Pending';
                        ?>

                        <tr>
                            <td>
                                <?= (int)$appointment['appointment_id'] ?>
                            </td>

                            <td>
                                <strong>
                                    <?= htmlspecialchars(
                                        $appointment['client_name'] ?? 'Unknown Client',
                                        ENT_QUOTES,
                                        'UTF-8'
                                    ) ?>
                                </strong>
                                <br>
                                <small>
                                    <?= htmlspecialchars(
                                        $appointment['client_email'] ?? '',
                                        ENT_QUOTES,
                                        'UTF-8'
                                    ) ?>
                                </small>
                            </td>

                            <td>
                                <?= htmlspecialchars(
                                    $appointment['service_name'] ?? 'Unknown Service',
                                    ENT_QUOTES,
                                    'UTF-8'
                                ) ?>
                                <br>
                                <small>
                                    <?= (int)($appointment['duration_minutes'] ?? 0) ?> minutes
                                </small>
                            </td>

                            <td>
                                <?= htmlspecialchars(
                                    $appointment['appointment_date'],
                                    ENT_QUOTES,
                                    'UTF-8'
                                ) ?>
                            </td>

                            <td>
                                <?= htmlspecialchars(
                                    $appointment['appointment_time'],
                                    ENT_QUOTES,
                                    'UTF-8'
                                ) ?>
                            </td>

                            <td>
                                Rs. <?= number_format(
                                    (float)($appointment['price'] ?? 0),
                                    2
                                ) ?>
                            </td>

                            <td>
                                <span class="status <?= $status_class ?>">
                                    <?= htmlspecialchars($status, ENT_QUOTES, 'UTF-8') ?>
                                </span>
                            </td>

                            <td>
                                <?= htmlspecialchars(
                                    $appointment['notes'] ?? '',
                                    ENT_QUOTES,
                                    'UTF-8'
                                ) ?: '-' ?>
                            </td>

                            <td>
                                <?php if (in_array($status, ['Pending', 'Confirmed'], true)): ?>

                                    <form method="post" class="status-form">
                                        <input
                                            type="hidden"
                                            name="appointment_id"
                                            value="<?= (int)$appointment['appointment_id'] ?>"
                                        >

                                        <select name="status" required>
                                            <?php if ($status === 'Pending'): ?>
                                                <option value="Confirmed">Confirm</option>
                                            <?php endif; ?>

                                            <option value="Completed">Complete</option>
                                            <option value="Cancelled">Cancel</option>
                                        </select>

                                        <button
                                            type="submit"
                                            name="update_status"
                                            class="btn btn-update"
                                            onclick="return confirm('Update this appointment status?');"
                                        >
                                            Update
                                        </button>
                                    </form>

                                <?php else: ?>
                                    <span>-</span>
                                <?php endif; ?>
                            </td>
                        </tr>

                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>

        <?php endif; ?>
    </section>

</main>

<footer>
    &copy; <?= date('Y') ?> RejiBeauty Salon Booking System
</footer>

</body>
</html>
