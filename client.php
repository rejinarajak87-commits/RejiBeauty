```php
<?php
session_start();
include 'config.php';

if (!isset($_SESSION['user_id']) || ($_SESSION['user_type'] ?? '') !== 'client') {
    header("Location: login.php");
    exit();
}

$client_id = (int) $_SESSION['user_id'];
$client_name = $_SESSION['user_name'] ?? 'Client';
$message = '';

if (isset($_SESSION['dashboard_message'])) {
    $message = $_SESSION['dashboard_message'];
    unset($_SESSION['dashboard_message']);
}

// Book an appointment
if (isset($_POST['book_appointment'])) {
    $service_id = (int) ($_POST['service_id'] ?? 0);
    $staff_id = (int) ($_POST['staff_id'] ?? 0);
    $date = $_POST['appointment_date'] ?? '';
    $time = $_POST['appointment_time'] ?? '';
    $notes = trim($_POST['notes'] ?? '');

    if ($service_id < 1 || $staff_id < 1 || $date === '' || $time === '') {
        $message = 'Please complete all required appointment fields.';
    } elseif ($date < date('Y-m-d')) {
        $message = 'Please select today or a future date.';
    } else {
        // Check service availability
        $service_check = mysqli_prepare(
            $conn,
            "SELECT service_id FROM services
             WHERE service_id = ? AND status = 'Active'"
        );
        mysqli_stmt_bind_param($service_check, "i", $service_id);
        mysqli_stmt_execute($service_check);
        $service_result = mysqli_stmt_get_result($service_check);

        // Check that the staff member exists
        $staff_check = mysqli_prepare(
            $conn,
            "SELECT staff_id FROM staff WHERE staff_id = ?"
        );
        mysqli_stmt_bind_param($staff_check, "i", $staff_id);
        mysqli_stmt_execute($staff_check);
        $staff_result = mysqli_stmt_get_result($staff_check);

        if (mysqli_num_rows($service_result) === 0 ||
            mysqli_num_rows($staff_result) === 0) {
            $message = 'Please select a valid service and staff member.';
        } else {
            // Prevent a staff member from having two appointments
            // at exactly the same date and time.
            $conflict = mysqli_prepare(
                $conn,
                "SELECT appointment_id FROM appointments
                 WHERE staff_id = ?
                 AND appointment_date = ?
                 AND appointment_time = ?
                 AND status IN ('Pending', 'Confirmed')
                 LIMIT 1"
            );
            mysqli_stmt_bind_param(
                $conflict,
                "iss",
                $staff_id,
                $date,
                $time
            );
            mysqli_stmt_execute($conflict);
            $conflict_result = mysqli_stmt_get_result($conflict);

            if (mysqli_num_rows($conflict_result) > 0) {
                $message = 'This staff member is already booked at that time.';
            } else {
                $status = 'Pending';

                $insert = mysqli_prepare(
                    $conn,
                    "INSERT INTO appointments
                    (client_id, staff_id, service_id, appointment_date,
                     appointment_time, status, notes)
                    VALUES (?, ?, ?, ?, ?, ?, ?)"
                );

                mysqli_stmt_bind_param(
                    $insert,
                    "iiissss",
                    $client_id,
                    $staff_id,
                    $service_id,
                    $date,
                    $time,
                    $status,
                    $notes
                );

                if (mysqli_stmt_execute($insert)) {
                    $_SESSION['dashboard_message'] =
                        'Appointment booked successfully! Status: Pending.';
                    header("Location: client_dashboard.php");
                    exit();
                } else {
                    $message = 'Unable to book the appointment. Please try again.';
                }

                mysqli_stmt_close($insert);
            }

            mysqli_stmt_close($conflict);
        }

        mysqli_stmt_close($service_check);
        mysqli_stmt_close($staff_check);
    }
}

// Cancel a pending appointment belonging to this client
if (isset($_POST['cancel_appointment'])) {
    $appointment_id = (int) ($_POST['appointment_id'] ?? 0);

    $cancel = mysqli_prepare(
        $conn,
        "UPDATE appointments
         SET status = 'Cancelled'
         WHERE appointment_id = ?
         AND client_id = ?
         AND status = 'Pending'"
    );

    mysqli_stmt_bind_param($cancel, "ii", $appointment_id, $client_id);
    mysqli_stmt_execute($cancel);

    if (mysqli_stmt_affected_rows($cancel) > 0) {
        $message = 'Appointment cancelled successfully.';
    } else {
        $message = 'Only your pending appointments can be cancelled here.';
    }

    mysqli_stmt_close($cancel);
}

// Get active services
$services = mysqli_query(
    $conn,
    "SELECT service_id, service_name, description, price, duration_minutes
     FROM services
     WHERE status = 'Active'
     ORDER BY service_name"
);

// Get staff members
$staff_members = mysqli_query(
    $conn,
    "SELECT staff_id, staff_name, staff_role
     FROM staff
     ORDER BY staff_name"
);

// Get this client's appointments
$appointments_stmt = mysqli_prepare(
    $conn,
    "SELECT a.appointment_id, a.appointment_date, a.appointment_time,
            a.status, a.notes, s.service_name, s.price,
            st.staff_name
     FROM appointments a
     INNER JOIN services s ON a.service_id = s.service_id
     LEFT JOIN staff st ON a.staff_id = st.staff_id
     WHERE a.client_id = ?
     ORDER BY a.appointment_date DESC, a.appointment_time DESC"
);

mysqli_stmt_bind_param($appointments_stmt, "i", $client_id);
mysqli_stmt_execute($appointments_stmt);
$appointments = mysqli_stmt_get_result($appointments_stmt);

// Dashboard counts
$count_stmt = mysqli_prepare(
    $conn,
    "SELECT
        COUNT(*) AS total,
        SUM(status = 'Pending') AS pending,
        SUM(status = 'Confirmed') AS confirmed
     FROM appointments
     WHERE client_id = ?"
);

mysqli_stmt_bind_param($count_stmt, "i", $client_id);
mysqli_stmt_execute($count_stmt);
$counts = mysqli_fetch_assoc(mysqli_stmt_get_result($count_stmt));

$total_appointments = (int) ($counts['total'] ?? 0);
$pending_appointments = (int) ($counts['pending'] ?? 0);
$confirmed_appointments = (int) ($counts['confirmed'] ?? 0);
?>

<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">

<title>Client Dashboard | RejiBeauty</title>

<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700&family=Playfair+Display:wght@500;600;700&display=swap" rel="stylesheet">

<style>
* {
    margin: 0;
    padding: 0;
    box-sizing: border-box;
}

body {
    font-family: 'DM Sans', sans-serif;
    background: #fff7fa;
    color: #49313b;
}

.sidebar {
    width: 235px;
    height: 100vh;
    position: fixed;
    top: 0;
    left: 0;
    padding: 28px 18px;
    background: #7f294b;
    color: white;
}

.logo {
    font-family: 'Playfair Display', serif;
    font-size: 27px;
    text-align: center;
    margin-bottom: 8px;
}

.sidebar p {
    text-align: center;
    color: #f4dce5;
    font-size: 12px;
    margin-bottom: 35px;
}

.sidebar a {
    display: block;
    color: white;
    text-decoration: none;
    padding: 12px 14px;
    margin-bottom: 8px;
    border-radius: 9px;
    font-size: 14px;
}

.sidebar a:hover,
.sidebar a.active {
    background: #a84469;
}

.main {
    margin-left: 235px;
    padding: 28px;
}

.topbar {
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 15px;
    flex-wrap: wrap;
    margin-bottom: 25px;
}

.topbar h1 {
    font-family: 'Playfair Display', serif;
    font-size: 29px;
    color: #8e3155;
}

.topbar p {
    margin-top: 5px;
    color: #92717f;
    font-size: 13px;
}

.logout {
    background: #a84469;
    color: white;
    text-decoration: none;
    padding: 10px 17px;
    border-radius: 8px;
    font-size: 13px;
}

.message {
    padding: 12px 15px;
    margin-bottom: 20px;
    border-radius: 8px;
    background: #fce3ec;
    color: #8e3155;
    font-size: 14px;
}

.cards {
    display: grid;
    grid-template-columns: repeat(3, minmax(0, 1fr));
    gap: 18px;
    margin-bottom: 28px;
}

.card {
    padding: 20px;
    border-radius: 13px;
    background: white;
    border: 1px solid #f1dce5;
    box-shadow: 0 4px 14px rgba(100, 40, 65, 0.05);
}

.card p {
    color: #987987;
    font-size: 13px;
}

.card h2 {
    margin-top: 9px;
    font-size: 27px;
    color: #a84469;
}

.section {
    background: white;
    border: 1px solid #f1dce5;
    border-radius: 13px;
    padding: 22px;
    margin-bottom: 25px;
    scroll-margin-top: 20px;
}

.section h2 {
    font-family: 'Playfair Display', serif;
    color: #8e3155;
    font-size: 22px;
    margin-bottom: 18px;
}

.form-grid {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 15px;
}

.field label {
    display: block;
    font-size: 13px;
    font-weight: 600;
    margin-bottom: 6px;
}

.field input,
.field select,
.field textarea {
    width: 100%;
    padding: 11px;
    border: 1px solid #e6cbd6;
    border-radius: 8px;
    background: white;
    font-family: inherit;
    font-size: 13px;
}

.field textarea {
    min-height: 70px;
    resize: vertical;
}

.full {
    grid-column: 1 / -1;
}

.btn {
    display: inline-block;
    padding: 11px 17px;
    border: none;
    border-radius: 8px;
    background: #a84469;
    color: white;
    font-family: inherit;
    font-weight: 600;
    cursor: pointer;
}

.btn:hover {
    background: #7f294b;
}

.table-wrap {
    width: 100%;
    overflow-x: auto;
}

table {
    width: 100%;
    border-collapse: collapse;
    font-size: 13px;
    min-width: 650px;
}

th, td {
    text-align: left;
    padding: 13px 10px;
    border-bottom: 1px solid #f1e3e9;
}

th {
    color: #8e3155;
    background: #fff3f7;
}

.status {
    display: inline-block;
    padding: 5px 9px;
    border-radius: 20px;
    background: #fce3ec;
    color: #8e3155;
    font-size: 11px;
}

.cancel-btn {
    padding: 7px 10px;
    border: none;
    border-radius: 6px;
    background: #f5d5de;
    color: #8e3155;
    cursor: pointer;
}

.empty {
    padding: 18px 0;
    color: #987987;
    font-size: 14px;
}

@media (max-width: 850px) {
    .sidebar {
        width: 190px;
    }

    .main {
        margin-left: 190px;
        padding: 20px;
    }

    .cards {
        grid-template-columns: 1fr;
    }
}

@media (max-width: 600px) {
    .sidebar {
        position: static;
        width: 100%;
        height: auto;
        padding: 18px;
    }

    .sidebar p {
        margin-bottom: 15px;
    }

    .sidebar a {
        display: inline-block;
        margin: 3px;
    }

    .main {
        margin-left: 0;
        padding: 15px;
    }

    .form-grid {
        grid-template-columns: 1fr;
    }

    .full {
        grid-column: auto;
    }

    .topbar h1 {
        font-size: 25px;
    }
}
</style>
</head>

<body>

<aside class="sidebar">
    <div class="logo">RejiBeauty</div>
    <p>Client Dashboard</p>

    <a href="#dashboard" class="active">Dashboard</a>
    <a href="#book">Book Appointment</a>
    <a href="#appointments">My Appointments</a>
    <a href="#services">Salon Services</a>
    <a href="logout.php">Logout</a>
</aside>

<main class="main">

    <div class="topbar" id="dashboard">
        <div>
            <h1>Welcome, <?php echo htmlspecialchars($client_name); ?>!</h1>
            <p>Manage your salon appointments in one place.</p>
        </div>

        <a class="logout" href="logout.php">Log Out</a>
    </div>

    <?php if ($message !== '') { ?>
        <div class="message">
            <?php echo htmlspecialchars($message); ?>
        </div>
    <?php } ?>

    <div class="cards">
        <div class="card">
            <p>Total Appointments</p>
            <h2><?php echo $total_appointments; ?></h2>
        </div>

        <div class="card">
            <p>Pending Appointments</p>
            <h2><?php echo $pending_appointments; ?></h2>
        </div>

        <div class="card">
            <p>Confirmed Appointments</p>
            <h2><?php echo $confirmed_appointments; ?></h2>
        </div>
    </div>

    <section class="section" id="book">
        <h2>Book an Appointment</h2>

        <form method="POST" action="#book">
            <div class="form-grid">

                <div class="field">
                    <label for="service_id">Choose Service</label>
                    <select name="service_id" id="service_id" required>
                        <option value="">Select a service</option>
                        <?php while ($service = mysqli_fetch_assoc($services)) { ?>
                            <option
                                value="<?php echo (int)$service['service_id']; ?>"
                                <?php echo (($_POST['service_id'] ?? '') == $service['service_id']) ? 'selected' : ''; ?>>
                                <?php echo htmlspecialchars($service['service_name']); ?>
                                - Rs. <?php echo number_format((float)$service['price'], 2); ?>
                                (<?php echo (int)$service['duration_minutes']; ?> min)
                            </option>
                        <?php } ?>
                    </select>
                </div>

                <div class="field">
                    <label for="staff_id">Choose Staff</label>
                    <select name="staff_id" id="staff_id" required>
                        <option value="">Select staff</option>
                        <?php while ($staff = mysqli_fetch_assoc($staff_members)) { ?>
                            <option
                                value="<?php echo (int)$staff['staff_id']; ?>"
                                <?php echo (($_POST['staff_id'] ?? '') == $staff['staff_id']) ? 'selected' : ''; ?>>
                                <?php echo htmlspecialchars($staff['staff_name']); ?>
                                <?php if (!empty($staff['staff_role'])) { ?>
                                    - <?php echo htmlspecialchars($staff['staff_role']); ?>
                                <?php } ?>
                            </option>
                        <?php } ?>
                    </select>
                </div>

                <div class="field">
                    <label for="appointment_date">Appointment Date</label>
                    <input
                        type="date"
                        id="appointment_date"
                        name="appointment_date"
                        min="<?php echo date('Y-m-d'); ?>"
                        value="<?php echo htmlspecialchars($_POST['appointment_date'] ?? ''); ?>"
                        required
                    >
                </div>

                <div class="field">
                    <label for="appointment_time">Appointment Time</label>
                    <input
                        type="time"
                        id="appointment_time"
                        name="appointment_time"
                        value="<?php echo htmlspecialchars($_POST['appointment_time'] ?? ''); ?>"
                        required
                    >
                </div>

                <div class="field full">
                    <label for="notes">Additional Notes (Optional)</label>
                    <textarea
                        id="notes"
                        name="notes"
                        placeholder="Any special requests?"
                    ><?php echo htmlspecialchars($_POST['notes'] ?? ''); ?></textarea>
                </div>

                <div class="full">
                    <button type="submit" name="book_appointment" class="btn">
                        Book Appointment
                    </button>
                </div>

            </div>
        </form>
    </section>

    <section class="section" id="appointments">
        <h2>My Appointments</h2>

        <div class="table-wrap">
            <table>
                <thead>
                    <tr>
                        <th>Service</th>
                        <th>Staff</th>
                        <th>Date</th>
                        <th>Time</th>
                        <th>Price</th>
                        <th>Status</th>
                        <th>Action</th>
                    </tr>
                </thead>

                <tbody>
                <?php if (mysqli_num_rows($appointments) > 0) { ?>
                    <?php while ($appointment = mysqli_fetch_assoc($appointments)) { ?>
                        <tr>
                            <td><?php echo htmlspecialchars($appointment['service_name']); ?></td>

                            <td>
                                <?php echo htmlspecialchars($appointment['staff_name'] ?? 'Not assigned'); ?>
                            </td>

                            <td>
                                <?php echo htmlspecialchars($appointment['appointment_date']); ?>
                            </td>

                            <td>
                                <?php echo htmlspecialchars(substr($appointment['appointment_time'], 0, 5)); ?>
                            </td>

                            <td>
                                Rs. <?php echo number_format((float)$appointment['price'], 2); ?>
                            </td>

                            <td>
                                <span class="status">
                                    <?php echo htmlspecialchars($appointment['status']); ?>
                                </span>
                            </td>

                            <td>
                                <?php if ($appointment['status'] === 'Pending') { ?>
                                    <form method="POST" action="#appointments"
                                          onsubmit="return confirm('Cancel this appointment?');">
                                        <input
                                            type="hidden"
                                            name="appointment_id"
                                            value="<?php echo (int)$appointment['appointment_id']; ?>"
                                        >
                                        <button
                                            type="submit"
                                            name="cancel_appointment"
                                            class="cancel-btn"
                                        >
                                            Cancel
                                        </button>
                                    </form>
                                <?php } else { ?>
                                    -
                                <?php } ?>
                            </td>
                        </tr>
                    <?php } ?>
                <?php } else { ?>
                    <tr>
                        <td colspan="7" class="empty">
                            You have no appointments yet. Book your first salon appointment above!
                        </td>
                    </tr>
                <?php } ?>
                </tbody>
            </table>
        </div>
    </section>

    <section class="section" id="services">
        <h2>Available Salon Services</h2>

        <div class="table-wrap">
            <table>
                <thead>
                    <tr>
                        <th>Service</th>
                        <th>Description</th>
                        <th>Duration</th>
                        <th>Price</th>
                    </tr>
                </thead>

                <tbody>
                <?php
                $service_list = mysqli_query(
                    $conn,
                    "SELECT service_name, description, price, duration_minutes
                     FROM services
                     WHERE status = 'Active'
                     ORDER BY service_name"
                );
                ?>

                <?php if ($service_list && mysqli_num_rows($service_list) > 0) { ?>
                    <?php while ($item = mysqli_fetch_assoc($service_list)) { ?>
                        <tr>
                            <td><?php echo htmlspecialchars($item['service_name']); ?></td>
                            <td><?php echo htmlspecialchars($item['description'] ?? ''); ?></td>
                            <td><?php echo (int)$item['duration_minutes']; ?> minutes</td>
                            <td>Rs. <?php echo number_format((float)$item['price'], 2); ?></td>
                        </tr>
                    <?php } ?>
                <?php } else { ?>
                    <tr>
                        <td colspan="4" class="empty">
                            No services are available yet.
                        </td>
                    </tr>
                <?php } ?>
                </tbody>
            </table>
        </div>
    </section>

</main>
</body>
</html>
```