
<?php
session_start();
require_once 'config.php';

// Only admin can access this dashboard
if (
    !isset($_SESSION['user_id']) ||
    !isset($_SESSION['user_type']) ||
    $_SESSION['user_type'] !== 'admin'
) {
    header("Location: login.php");
    exit();
}

// Escape output
function e($value) {
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

$message = '';
$error = '';

// Update appointment status
if (isset($_POST['update_status'])) {

    $appointment_id = (int)($_POST['appointment_id'] ?? 0);
    $status = $_POST['status'] ?? '';

    $allowed_statuses = [
        'Pending',
        'Confirmed',
        'Completed',
        'Cancelled'
    ];

    if (
        $appointment_id > 0 &&
        in_array($status, $allowed_statuses, true)
    ) {
        $stmt = mysqli_prepare(
            $conn,
            "UPDATE appointments
             SET status = ?
             WHERE appointment_id = ?"
        );

        if ($stmt) {
            mysqli_stmt_bind_param(
                $stmt,
                "si",
                $status,
                $appointment_id
            );

            if (mysqli_stmt_execute($stmt)) {
                mysqli_stmt_close($stmt);
                header("Location: adminpage.php?message=status_updated");
                exit();
            }

            $error = "Unable to update appointment status.";
            mysqli_stmt_close($stmt);

        } else {
            $error = "Unable to prepare appointment update.";
        }

    } else {
        $error = "Invalid appointment information.";
    }
}

// Update payment status
if (isset($_POST['update_payment'])) {

    $payment_id = (int)($_POST['payment_id'] ?? 0);
    $payment_status = $_POST['payment_status'] ?? '';

    $allowed_payment_statuses = [
        'Pending',
        'Paid',
        'Rejected'
    ];

    if (
        $payment_id > 0 &&
        in_array($payment_status, $allowed_payment_statuses, true)
    ) {

        $stmt = mysqli_prepare(
            $conn,
            "UPDATE payments
             SET payment_status = ?,
                 payment_date = CASE
                     WHEN ? = 'Paid' THEN NOW()
                     ELSE NULL
                 END
             WHERE payment_id = ?"
        );

        if ($stmt) {

            mysqli_stmt_bind_param(
                $stmt,
                "ssi",
                $payment_status,
                $payment_status,
                $payment_id
            );

            if (mysqli_stmt_execute($stmt)) {
                mysqli_stmt_close($stmt);
                header("Location: adminpage.php?message=payment_updated");
                exit();
            }

            $error = "Unable to update payment status.";
            mysqli_stmt_close($stmt);

        } else {
            $error = "Unable to prepare payment update.";
        }

    } else {
        $error = "Invalid payment information.";
    }
}

// Display success messages
if (isset($_GET['message'])) {

    if ($_GET['message'] === 'status_updated') {
        $message = "Appointment status updated successfully.";
    }

    if ($_GET['message'] === 'payment_updated') {
        $message = "Payment status updated successfully.";
    }
}

// Dashboard count function
function getCount($conn, $sql) {

    $result = mysqli_query($conn, $sql);

    if (!$result) {
        return 0;
    }

    $row = mysqli_fetch_row($result);

    return (int)($row[0] ?? 0);
}

// Dashboard statistics
$total_clients = getCount(
    $conn,
    "SELECT COUNT(*) FROM user_form WHERE user_type = 'client'"
);

$total_staff = getCount(
    $conn,
    "SELECT COUNT(*) FROM staff WHERE status = 'active'"
);

$total_services = getCount(
    $conn,
    "SELECT COUNT(*) FROM services WHERE status = 'Active'"
);

$total_appointments = getCount(
    $conn,
    "SELECT COUNT(*) FROM appointments"
);

$pending_appointments = getCount(
    $conn,
    "SELECT COUNT(*) FROM appointments WHERE status = 'Pending'"
);

// Fetch appointments
$appointments_query = mysqli_query(
    $conn,
    "SELECT
        a.appointment_id,
        a.appointment_date,
        a.appointment_time,
        a.status,
        a.notes,
        u.name AS client_name,
        u.email AS client_email,
        st.staff_name,
        s.service_name,
        s.price
     FROM appointments a
     LEFT JOIN user_form u
        ON a.client_id = u.id
     LEFT JOIN staff st
        ON a.staff_id = st.id
     LEFT JOIN services s
        ON a.service_id = s.service_id
     ORDER BY a.appointment_date DESC, a.appointment_time DESC"
);

if (!$appointments_query) {
    $error = "Unable to load appointments. Please check your database columns.";
}

// Fetch staff
$staff_query = mysqli_query(
    $conn,
    "SELECT
        id,
        staff_name,
        email,
        phone,
        specialization,
        status
     FROM staff
     ORDER BY id DESC"
);

// Fetch clients
$clients_query = mysqli_query(
    $conn,
    "SELECT id, name, email
     FROM user_form
     WHERE user_type = 'client'
     ORDER BY id DESC"
);

// Fetch services
$services_query = mysqli_query(
    $conn,
    "SELECT
        service_id,
        service_name,
        category,
        price,
        duration_minutes,
        status
     FROM services
     ORDER BY service_id DESC"
);

// Fetch payment records
$payments_query = mysqli_query(
    $conn,
    "SELECT
        p.payment_id,
        p.appointment_id,
        p.client_id,
        p.amount,
        p.payment_method,
        p.transaction_id,
        p.payment_status,
        p.payment_date,
        u.name AS client_name,
        u.email AS client_email,
        s.service_name
     FROM payments p
     LEFT JOIN user_form u
        ON p.client_id = u.id
     LEFT JOIN appointments a
        ON p.appointment_id = a.appointment_id
     LEFT JOIN services s
        ON a.service_id = s.service_id
     ORDER BY p.payment_id DESC"
);

if (!$payments_query) {
    $error = "Unable to load payments. Please check your payments table.";
}
?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Admin Dashboard | RejiBeauty</title>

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

        /* Navbar */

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

        .navbar nav {
            display: flex;
            gap: 18px;
            flex-wrap: wrap;
        }

        .navbar a {
            color: white;
            text-decoration: none;
            font-size: 14px;
        }

        .navbar a:hover {
            text-decoration: underline;
        }

        /* Main container */

        .container {
            width: 92%;
            max-width: 1250px;
            margin: 30px auto;
        }

        .welcome {
            margin-bottom: 25px;
        }

        .welcome h1 {
            color: #b52b70;
            margin-bottom: 8px;
        }

        .welcome p {
            color: #806b75;
            line-height: 1.5;
        }

        /* Messages */

        .message {
            padding: 13px 16px;
            margin-bottom: 20px;
            border-radius: 8px;
        }

        .success {
            background: #e4f8e9;
            color: #176b35;
        }

        .error {
            background: #ffe4e8;
            color: #a11d35;
        }

        /* Dashboard cards */

        .cards {
            display: grid;
            grid-template-columns: repeat(3, minmax(0, 1fr));
            gap: 18px;
            margin-bottom: 30px;
        }

        .stat-card {
            background: white;
            padding: 23px;
            border-radius: 12px;
            box-shadow: 0 3px 14px rgba(150, 55, 100, 0.08);
            border-left: 5px solid #d63384;
        }

        .stat-card p {
            color: #806b75;
            font-size: 14px;
            margin-bottom: 12px;
        }

        .stat-card h2 {
            color: #b52b70;
            font-size: 30px;
        }

        /* Panels */

        .panel {
            background: white;
            padding: 24px;
            margin-bottom: 28px;
            border-radius: 12px;
            box-shadow: 0 3px 14px rgba(150, 55, 100, 0.08);
        }

        .panel h2 {
            color: #b52b70;
            font-size: 21px;
            margin-bottom: 20px;
        }

        /* Tables */

        .table-wrapper {
            overflow-x: auto;
        }

        table {
            width: 100%;
            min-width: 800px;
            border-collapse: collapse;
        }

        th, td {
            padding: 13px 12px;
            text-align: left;
            border-bottom: 1px solid #f1e3ea;
            font-size: 13px;
            vertical-align: middle;
        }

        th {
            background: #fff0f6;
            color: #9c245f;
        }

        tr:hover td {
            background: #fffafd;
        }

        /* Status labels */

        .status {
            display: inline-block;
            padding: 5px 9px;
            border-radius: 20px;
            font-size: 12px;
            font-weight: bold;
        }

        .Pending {
            color: #936000;
            background: #fff2cc;
        }

        .Confirmed {
            color: #1756a9;
            background: #e0edff;
        }

        .Completed,
        .Paid {
            color: #176b35;
            background: #e4f8e9;
        }

        .Cancelled,
        .Rejected {
            color: #a11d35;
            background: #ffe4e8;
        }

        /* Buttons */

        .btn {
            display: inline-block;
            padding: 9px 12px;
            border: none;
            border-radius: 6px;
            cursor: pointer;
            text-decoration: none;
            font-size: 13px;
            font-weight: bold;
        }

        .btn-primary {
            background: #d63384;
            color: white;
        }

        .btn-light {
            background: #fff0f6;
            color: #a32664;
        }

        .btn:hover {
            opacity: 0.85;
        }

        /* Status update form */

        .status-form {
            display: flex;
            flex-direction: column;
            gap: 7px;
            min-width: 130px;
        }

        .status-form select {
            padding: 8px;
            border: 1px solid #e5c5d5;
            border-radius: 6px;
            background: white;
        }

        /* Quick links */

        .quick-links {
            display: grid;
            grid-template-columns: repeat(3, minmax(0, 1fr));
            gap: 16px;
        }

        .quick-link {
            display: block;
            padding: 20px;
            background: #fff5f9;
            border: 1px solid #f1d5e2;
            border-radius: 10px;
            color: #a32664;
            text-decoration: none;
        }

        .quick-link strong {
            display: block;
            margin-bottom: 8px;
        }

        .quick-link p {
            font-size: 13px;
            color: #806b75;
            line-height: 1.5;
        }

        .empty {
            text-align: center;
            padding: 25px;
            color: #806b75;
        }

        /* Footer */

        footer {
            text-align: center;
            padding: 25px 10px;
            color: #8a7480;
            font-size: 13px;
        }

        /* Responsive design */

        @media (max-width: 900px) {

            .cards {
                grid-template-columns: repeat(2, minmax(0, 1fr));
            }

            .quick-links {
                grid-template-columns: 1fr;
            }
        }

        @media (max-width: 500px) {

            .cards {
                grid-template-columns: 1fr;
            }

            .panel {
                padding: 16px;
            }

            .navbar {
                align-items: flex-start;
                flex-direction: column;
            }
        }

    </style>

</head>

<body>

<!-- Navbar -->

<header class="navbar">

    <div class="brand">RejiBeauty</div>

    <nav>
        <a href="adminpage.php">Dashboard</a>
        <a href="logout.php">Logout</a>
    </nav>

</header>

<main class="container">

    <!-- Welcome section -->

    <section class="welcome">

        <h1>
            Welcome, <?= e($_SESSION['user_name'] ?? 'Admin') ?>!
        </h1>

        <p>
            Manage your salon, appointments, services, clients, and staff from one place.
        </p>

    </section>

    <!-- Messages -->

    <?php if ($message !== ''): ?>

        <div class="message success">
            <?= e($message) ?>
        </div>

    <?php endif; ?>

    <?php if ($error !== ''): ?>

        <div class="message error">
            <?= e($error) ?>
        </div>

    <?php endif; ?>


    <!-- Dashboard statistics -->

    <section class="cards">

        <div class="stat-card">
            <p>Total Appointments</p>
            <h2><?= $total_appointments ?></h2>
        </div>

        <div class="stat-card">
            <p>Pending Appointments</p>
            <h2><?= $pending_appointments ?></h2>
        </div>

        <div class="stat-card">
            <p>Registered Clients</p>
            <h2><?= $total_clients ?></h2>
        </div>

        <div class="stat-card">
            <p>Active Staff</p>
            <h2><?= $total_staff ?></h2>
        </div>

        <div class="stat-card">
            <p>Active Services</p>
            <h2><?= $total_services ?></h2>
        </div>

    </section>


    <!-- Quick management -->

    <section class="panel">

        <h2>Quick Management</h2>

        <div class="quick-links">

            <a href="service.php" class="quick-link">

                <strong>Manage Services</strong>

                <p>
                    Add services, set prices and durations, and manage salon services.
                </p>

            </a>

            <a href="staff_management.php" class="quick-link">

                <strong>Manage Staff</strong>

                <p>
                    Manage salon staff accounts, details, and information.
                </p>

            </a>

            <a href="client_dashboard.php" class="quick-link">

                <strong>Client Booking Page</strong>

                <p>
                    Open the client booking dashboard to review the customer experience.
                </p>

            </a>

        </div>

    </section>


    <!-- Appointment management -->

    <section class="panel">

        <h2>All Appointments</h2>

        <div class="table-wrapper">

            <table>

                <thead>
                    <tr>
                        <th>ID</th>
                        <th>Client</th>
                        <th>Service</th>
                        <th>Staff</th>
                        <th>Date</th>
                        <th>Time</th>
                        <th>Price</th>
                        <th>Status</th>
                        <th>Update Status</th>
                    </tr>
                </thead>

                <tbody>

                <?php if ($appointments_query && mysqli_num_rows($appointments_query) > 0): ?>

                    <?php while ($appointment = mysqli_fetch_assoc($appointments_query)): ?>

                        <?php
                        $status_class = preg_replace(
                            '/[^A-Za-z]/',
                            '',
                            $appointment['status'] ?? 'Pending'
                        );
                        ?>

                        <tr>

                            <td>
                                <?= (int)$appointment['appointment_id'] ?>
                            </td>

                            <td>
                                <strong>
                                    <?= e($appointment['client_name'] ?? 'Unknown client') ?>
                                </strong>
                                <br>
                                <small>
                                    <?= e($appointment['client_email'] ?? '') ?>
                                </small>
                            </td>

                            <td>
                                <?= e($appointment['service_name'] ?? 'Unknown service') ?>
                            </td>

                            <td>
                                <?= e($appointment['staff_name'] ?? 'Not assigned') ?>
                            </td>

                            <td>
                                <?= e($appointment['appointment_date']) ?>
                            </td>

                            <td>
                                <?= e($appointment['appointment_time']) ?>
                            </td>

                            <td>
                                <?= $appointment['price'] !== null
                                    ? 'Rs. ' . number_format((float)$appointment['price'], 2)
                                    : 'N/A' ?>
                            </td>

                            <td>
                                <span class="status <?= e($status_class) ?>">
                                    <?= e($appointment['status']) ?>
                                </span>
                            </td>

                            <td>

                                <form
                                    method="POST"
                                    action="adminpage.php"
                                    class="status-form"
                                >

                                    <input
                                        type="hidden"
                                        name="appointment_id"
                                        value="<?= (int)$appointment['appointment_id'] ?>"
                                    >

                                    <select name="status" required>

                                        <?php foreach (
                                            ['Pending', 'Confirmed', 'Completed', 'Cancelled']
                                            as $option
                                        ): ?>

                                            <option
                                                value="<?= e($option) ?>"
                                                <?= ($appointment['status'] === $option) ? 'selected' : '' ?>
                                            >
                                                <?= e($option) ?>
                                            </option>

                                        <?php endforeach; ?>

                                    </select>

                                    <button
                                        type="submit"
                                        name="update_status"
                                        class="btn btn-primary"
                                    >
                                        Update
                                    </button>

                                </form>

                            </td>

                        </tr>

                    <?php endwhile; ?>

                <?php else: ?>

                    <tr>
                        <td colspan="9" class="empty">
                            No appointments found.
                        </td>
                    </tr>

                <?php endif; ?>

                </tbody>

            </table>

        </div>

    </section>


    <!-- Staff information -->

    <section class="panel">

        <h2>Staff Information</h2>

        <div class="table-wrapper">

            <table>

                <thead>
                    <tr>
                        <th>ID</th>
                        <th>Name</th>
                        <th>Email</th>
                        <th>Phone</th>
                        <th>Specialization</th>
                        <th>Status</th>
                    </tr>
                </thead>

                <tbody>

                <?php if ($staff_query && mysqli_num_rows($staff_query) > 0): ?>

                    <?php while ($staff = mysqli_fetch_assoc($staff_query)): ?>

                        <tr>

                            <td><?= (int)$staff['id'] ?></td>

                            <td><?= e($staff['staff_name']) ?></td>

                            <td><?= e($staff['email'] ?? '') ?></td>

                            <td><?= e($staff['phone'] ?? '') ?></td>

                            <td><?= e($staff['specialization'] ?? '') ?></td>

                            <td><?= e(ucfirst($staff['status'])) ?></td>

                        </tr>

                    <?php endwhile; ?>

                <?php else: ?>

                    <tr>
                        <td colspan="6" class="empty">
                            No staff records found.
                        </td>
                    </tr>

                <?php endif; ?>

                </tbody>

            </table>

        </div>

    </section>


    <!-- Registered clients -->

    <section class="panel">

        <h2>Registered Clients</h2>

        <div class="table-wrapper">

            <table>

                <thead>
                    <tr>
                        <th>Client ID</th>
                        <th>Name</th>
                        <th>Email</th>
                    </tr>
                </thead>

                <tbody>

                <?php if ($clients_query && mysqli_num_rows($clients_query) > 0): ?>

                    <?php while ($client = mysqli_fetch_assoc($clients_query)): ?>

                        <tr>

                            <td><?= (int)$client['id'] ?></td>

                            <td><?= e($client['name']) ?></td>

                            <td><?= e($client['email']) ?></td>

                        </tr>

                    <?php endwhile; ?>

                <?php else: ?>

                    <tr>
                        <td colspan="3" class="empty">
                            No registered clients found.
                        </td>
                    </tr>

                <?php endif; ?>

                </tbody>

            </table>

        </div>

    </section>


    <!-- Payment management -->

    <section class="panel">

        <h2>Payment Management</h2>

        <div class="table-wrapper">

            <table>

                <thead>
                    <tr>
                        <th>Payment ID</th>
                        <th>Appointment ID</th>
                        <th>Client</th>
                        <th>Service</th>
                        <th>Amount</th>
                        <th>Method</th>
                        <th>Transaction ID</th>
                        <th>Payment Status</th>
                        <th>Payment Date</th>
                        <th>Update</th>
                    </tr>
                </thead>

                <tbody>

                <?php if ($payments_query && mysqli_num_rows($payments_query) > 0): ?>

                    <?php while ($payment = mysqli_fetch_assoc($payments_query)): ?>

                        <tr>

                            <td>
                                <?= (int)$payment['payment_id'] ?>
                            </td>

                            <td>
                                <?= (int)$payment['appointment_id'] ?>
                            </td>

                            <td>
                                <?= e($payment['client_name'] ?? 'Unknown') ?>
                                <br>
                                <small>
                                    <?= e($payment['client_email'] ?? '') ?>
                                </small>
                            </td>

                            <td>
                                <?= e($payment['service_name'] ?? 'Unknown') ?>
                            </td>

                            <td>
                                Rs. <?= number_format((float)$payment['amount'], 2) ?>
                            </td>

                            <td>
                                <?= e($payment['payment_method']) ?>
                            </td>

                            <td>
                                <?= e($payment['transaction_id'] ?? 'N/A') ?>
                            </td>

                            <td>
                                <span class="status <?= e($payment['payment_status']) ?>">
                                    <?= e($payment['payment_status']) ?>
                                </span>
                            </td>

                            <td>
                                <?= e($payment['payment_date'] ?? 'Not paid yet') ?>
                            </td>

                            <td>

                                <form
                                    method="POST"
                                    action="adminpage.php"
                                    class="status-form"
                                >

                                    <input
                                        type="hidden"
                                        name="payment_id"
                                        value="<?= (int)$payment['payment_id'] ?>"
                                    >

                                    <select name="payment_status" required>

                                        <?php foreach (
                                            ['Pending', 'Paid', 'Rejected']
                                            as $option
                                        ): ?>

                                            <option
                                                value="<?= e($option) ?>"
                                                <?= ($payment['payment_status'] === $option) ? 'selected' : '' ?>
                                            >
                                                <?= e($option) ?>
                                            </option>

                                        <?php endforeach; ?>

                                    </select>

                                    <button
                                        type="submit"
                                        name="update_payment"
                                        class="btn btn-primary"
                                    >
                                        Update
                                    </button>

                                </form>

                            </td>

                        </tr>

                    <?php endwhile; ?>

                <?php else: ?>

                    <tr>
                        <td colspan="10" class="empty">
                            No payment records found.
                        </td>
                    </tr>

                <?php endif; ?>

                </tbody>

            </table>

        </div>

    </section>


    <!-- Salon services -->

    <section class="panel">

        <h2>Salon Services</h2>

        <div class="table-wrapper">

            <table>

                <thead>
                    <tr>
                        <th>ID</th>
                        <th>Service</th>
                        <th>Category</th>
                        <th>Price</th>
                        <th>Duration</th>
                        <th>Status</th>
                    </tr>
                </thead>

                <tbody>

                <?php if ($services_query && mysqli_num_rows($services_query) > 0): ?>

                    <?php while ($service = mysqli_fetch_assoc($services_query)): ?>

                        <tr>

                            <td><?= (int)$service['service_id'] ?></td>

                            <td><?= e($service['service_name']) ?></td>

                            <td><?= e($service['category'] ?? 'Unisex') ?></td>

                            <td>
                                Rs. <?= number_format((float)$service['price'], 2) ?>
                            </td>

                            <td>
                                <?= (int)$service['duration_minutes'] ?> minutes
                            </td>

                            <td><?= e($service['status']) ?></td>

                        </tr>

                    <?php endwhile; ?>

                <?php else: ?>

                    <tr>
                        <td colspan="6" class="empty">
                            No services found.
                        </td>
                    </tr>

                <?php endif; ?>

                </tbody>

            </table>

        </div>

        <p style="margin-top: 18px;">
            <a href="service.php" class="btn btn-primary">
                Manage All Services
            </a>
        </p>

    </section>

</main>

<!-- Footer -->

<footer>
    &copy; <?= date('Y') ?> RejiBeauty Salon Booking System
</footer>

</body>
</html>
