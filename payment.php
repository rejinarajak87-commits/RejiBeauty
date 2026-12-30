
<?php
session_start();
require_once 'config.php';

// Only logged-in clients can access this page
if (
    !isset($_SESSION['user_id']) ||
    !isset($_SESSION['user_type']) ||
    $_SESSION['user_type'] !== 'client'
) {
    header("Location: login.php");
    exit();
}

$client_id = (int)$_SESSION['user_id'];
$message = '';
$error = '';

function e($value) {
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

// Submit payment
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['submit_payment'])) {

    $appointment_id = (int)($_POST['appointment_id'] ?? 0);
    $payment_method = $_POST['payment_method'] ?? '';
    $transaction_id = trim($_POST['transaction_id'] ?? '');

    $allowed_methods = ['Cash', 'eSewa', 'Khalti'];

    if (
        $appointment_id <= 0 ||
        !in_array($payment_method, $allowed_methods, true)
    ) {
        $error = "Please select a valid payment method.";
    } elseif (
        $payment_method !== 'Cash' &&
        $transaction_id === ''
    ) {
        $error = "Please enter your transaction reference number.";
    } else {

        // Check appointment belongs to client and is confirmed
        $check = mysqli_prepare(
            $conn,
            "SELECT a.appointment_id, s.price
             FROM appointments a
             JOIN services s ON a.service_id = s.service_id
             WHERE a.appointment_id = ?
             AND a.client_id = ?
             AND a.status = 'Confirmed'
             AND NOT EXISTS (
                 SELECT 1 FROM payments p
                 WHERE p.appointment_id = a.appointment_id
             )"
        );

        mysqli_stmt_bind_param($check, "ii", $appointment_id, $client_id);
        mysqli_stmt_execute($check);

        $result = mysqli_stmt_get_result($check);
        $appointment = mysqli_fetch_assoc($result);

        mysqli_stmt_close($check);

        if (!$appointment) {
            $error = "Appointment not available for payment or payment already submitted.";
        } else {

            $amount = (float)$appointment['price'];

            $insert = mysqli_prepare(
                $conn,
                "INSERT INTO payments
                (appointment_id, client_id, amount, payment_method,
                 transaction_id, payment_status)
                VALUES (?, ?, ?, ?, ?, 'Pending')"
            );

            mysqli_stmt_bind_param(
                $insert,
                "iidss",
                $appointment_id,
                $client_id,
                $amount,
                $payment_method,
                $transaction_id
            );

            if (mysqli_stmt_execute($insert)) {
                mysqli_stmt_close($insert);
                header("Location: payment.php?success=1");
                exit();
            } else {
                $error = "Unable to submit payment. Please try again.";
                mysqli_stmt_close($insert);
            }
        }
    }
}

// Success message
if (isset($_GET['success'])) {
    $message = "Payment details submitted successfully. Waiting for admin verification.";
}

// Fetch confirmed appointments without payment
$appointments_query = mysqli_query(
    $conn,
    "SELECT a.appointment_id, a.appointment_date,
            a.appointment_time, s.service_name, s.price
     FROM appointments a
     JOIN services s ON a.service_id = s.service_id
     LEFT JOIN payments p ON a.appointment_id = p.appointment_id
     WHERE a.client_id = $client_id
     AND a.status = 'Confirmed'
     AND p.payment_id IS NULL
     ORDER BY a.appointment_date DESC"
);

// Fetch client's payment history
$payments_query = mysqli_query(
    $conn,
    "SELECT p.*, a.appointment_date, s.service_name
     FROM payments p
     LEFT JOIN appointments a ON p.appointment_id = a.appointment_id
     LEFT JOIN services s ON a.service_id = s.service_id
     WHERE p.client_id = $client_id
     ORDER BY p.payment_id DESC"
);
?>

<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Payments | RejiBeauty</title>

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

header {
    background: #d63384;
    color: white;
    padding: 18px 5%;
    display: flex;
    justify-content: space-between;
    align-items: center;
}

header h2 {
    font-size: 23px;
}

header a {
    color: white;
    text-decoration: none;
    margin-left: 15px;
}

.container {
    width: 92%;
    max-width: 1100px;
    margin: 30px auto;
}

.panel {
    background: white;
    padding: 25px;
    border-radius: 12px;
    margin-bottom: 25px;
    box-shadow: 0 3px 14px rgba(150,55,100,.08);
}

h2 {
    color: #b52b70;
    margin-bottom: 20px;
}

.message {
    padding: 13px;
    margin-bottom: 20px;
    border-radius: 7px;
}

.success {
    background: #e4f8e9;
    color: #176b35;
}

.error {
    background: #ffe4e8;
    color: #a11d35;
}

form {
    display: grid;
    gap: 12px;
    max-width: 500px;
}

label {
    font-weight: bold;
}

select, input {
    padding: 11px;
    border: 1px solid #e5c5d5;
    border-radius: 6px;
    width: 100%;
}

button {
    background: #d63384;
    color: white;
    padding: 12px;
    border: none;
    border-radius: 6px;
    cursor: pointer;
    font-weight: bold;
}

button:hover {
    opacity: .85;
}

.table-wrapper {
    overflow-x: auto;
}

table {
    width: 100%;
    min-width: 650px;
    border-collapse: collapse;
}

th, td {
    padding: 13px;
    border-bottom: 1px solid #f1e3ea;
    text-align: left;
}

th {
    background: #fff0f6;
    color: #9c245f;
}

.status {
    padding: 5px 9px;
    border-radius: 20px;
    font-size: 12px;
    font-weight: bold;
}

.Pending {
    background: #fff2cc;
    color: #936000;
}

.Paid {
    background: #e4f8e9;
    color: #176b35;
}

.Rejected {
    background: #ffe4e8;
    color: #a11d35;
}

.empty {
    text-align: center;
    padding: 20px;
    color: #806b75;
}

@media(max-width: 600px) {
    header {
        flex-direction: column;
        gap: 12px;
        align-items: flex-start;
    }

    .panel {
        padding: 16px;
    }
}
</style>
</head>

<body>

<header>
    <h2>RejiBeauty</h2>
    <nav>
        <a href="client_dashboard.php">Dashboard</a>
        <a href="logout.php">Logout</a>
    </nav>
</header>

<main class="container">

    <?php if ($message): ?>
        <div class="message success"><?= e($message) ?></div>
    <?php endif; ?>

    <?php if ($error): ?>
        <div class="message error"><?= e($error) ?></div>
    <?php endif; ?>

    <section class="panel">
        <h2>Make a Payment</h2>

        <?php if ($appointments_query && mysqli_num_rows($appointments_query) > 0): ?>

            <form method="POST" action="payment.php">

                <label>Select Appointment</label>

                <select name="appointment_id" required>
                    <option value="">Choose Appointment</option>

                    <?php while ($appointment = mysqli_fetch_assoc($appointments_query)): ?>
                        <option value="<?= (int)$appointment['appointment_id'] ?>">
                            <?= e($appointment['service_name']) ?>
                            - <?= e($appointment['appointment_date']) ?>
                            - Rs. <?= number_format((float)$appointment['price'], 2) ?>
                        </option>
                    <?php endwhile; ?>

                </select>

                <label>Payment Method</label>

                <select name="payment_method" required>
                    <option value="">Choose Payment Method</option>
                    <option value="Cash">Cash</option>
                    <option value="eSewa">eSewa</option>
                    <option value="Khalti">Khalti</option>
                </select>

                <label>Transaction Reference Number</label>

                <input
                    type="text"
                    name="transaction_id"
                    placeholder="Enter transaction ID (not required for cash)"
                >

                <button type="submit" name="submit_payment">
                    Submit Payment
                </button>

            </form>

        <?php else: ?>

            <p class="empty">
                No confirmed appointments are available for payment.
            </p>

        <?php endif; ?>
    </section>

    <section class="panel">
        <h2>My Payment History</h2>

        <div class="table-wrapper">
            <table>
                <thead>
                    <tr>
                        <th>Payment ID</th>
                        <th>Appointment ID</th>
                        <th>Service</th>
                        <th>Date</th>
                        <th>Amount</th>
                        <th>Method</th>
                        <th>Transaction ID</th>
                        <th>Status</th>
                    </tr>
                </thead>

                <tbody>

                    <?php if ($payments_query && mysqli_num_rows($payments_query) > 0): ?>

                        <?php while ($payment = mysqli_fetch_assoc($payments_query)): ?>

                            <tr>
                                <td><?= (int)$payment['payment_id'] ?></td>
                                <td><?= (int)$payment['appointment_id'] ?></td>
                                <td><?= e($payment['service_name'] ?? 'Unknown') ?></td>
                                <td><?= e($payment['appointment_date'] ?? '') ?></td>
                                <td>Rs. <?= number_format((float)$payment['amount'], 2) ?></td>
                                <td><?= e($payment['payment_method']) ?></td>
                                <td><?= e($payment['transaction_id'] ?? 'N/A') ?></td>
                                <td>
                                    <span class="status <?= e($payment['payment_status']) ?>">
                                        <?= e($payment['payment_status']) ?>
                                    </span>
                                </td>
                            </tr>

                        <?php endwhile; ?>

                    <?php else: ?>

                        <tr>
                            <td colspan="8" class="empty">
                                No payment records found.
                            </td>
                        </tr>

                    <?php endif; ?>

                </tbody>
            </table>
        </div>
    </section>

</main>

</body>
</html>
