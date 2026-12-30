
<?php
session_start();
require_once 'config.php';

if (!isset($_SESSION['user_id']) || ($_SESSION['user_type'] ?? '') !== 'client') {
    header("Location: login.php");
    exit();
}

$client_id = (int)$_SESSION['user_id'];
$client_name = $_SESSION['user_name'] ?? 'Client';

$message = '';
$error = '';

function e($value) {
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

/*
|--------------------------------------------------------------------------
| Specialist matching
|--------------------------------------------------------------------------
| Staff specialization should contain service names, separated by commas.
| Example: Haircut, Hair Coloring, Facial
*/
function staffMatchesService($specialization, $serviceName) {
    $specialization = strtolower(trim((string)$specialization));
    $serviceName = strtolower(trim((string)$serviceName));

    if ($specialization === '' || $serviceName === '') {
        return false;
    }

    $items = preg_split('/[,;\/|]+/', $specialization);

    foreach ($items as $item) {
        $item = trim($item);

        if ($item !== '' &&
            ($item === $serviceName ||
             strpos($item, $serviceName) !== false ||
             strpos($serviceName, $item) !== false)) {
            return true;
        }
    }

    return false;
}

/*
|--------------------------------------------------------------------------
| Book appointment with multiple services and staff
|--------------------------------------------------------------------------
*/
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['book_appointment'])) {

    $service_ids = $_POST['service_ids'] ?? [];
    $staff_ids = $_POST['staff_ids'] ?? [];
    $appointment_date = trim($_POST['appointment_date'] ?? '');
    $appointment_time = trim($_POST['appointment_time'] ?? '');
    $notes = trim($_POST['notes'] ?? '');

    $service_ids = array_values(array_unique(array_filter(
        array_map('intval', (array)$service_ids),
        fn($id) => $id > 0
    )));

    $validDate = DateTime::createFromFormat('Y-m-d', $appointment_date);
    $validTime = DateTime::createFromFormat('H:i', $appointment_time);

    if (empty($service_ids) || empty($appointment_date) || empty($appointment_time)) {
        $error = "Please select services, date and time.";
    } elseif (!$validDate || $validDate->format('Y-m-d') !== $appointment_date ||
              $appointment_date < date('Y-m-d')) {
        $error = "Please select a valid appointment date.";
    } elseif (!$validTime || $validTime->format('H:i') !== $appointment_time) {
        $error = "Please select a valid appointment time.";
    } else {

        $selected_services = [];
        $selected_staff = [];
        $total_price = 0;
        $total_duration = 0;

        try {
            mysqli_begin_transaction($conn);

            /*
             * Get selected active services.
             */
            $service_stmt = mysqli_prepare(
                $conn,
                "SELECT service_id, service_name, price, duration_minutes
                 FROM services
                 WHERE service_id = ? AND status = 'Active'"
            );

            foreach ($service_ids as $service_id) {
                mysqli_stmt_bind_param($service_stmt, "i", $service_id);
                mysqli_stmt_execute($service_stmt);

                $result = mysqli_stmt_get_result($service_stmt);
                $service = mysqli_fetch_assoc($result);

                if (!$service) {
                    throw new Exception("One of the selected services is unavailable.");
                }

                $selected_services[$service_id] = $service;
                $total_price += (float)$service['price'];
                $total_duration += (int)$service['duration_minutes'];
            }

            mysqli_stmt_close($service_stmt);

            /*
             * Check that each service has one matching active staff member.
             */
            $staff_stmt = mysqli_prepare(
                $conn,
                "SELECT id, staff_name, specialization
                 FROM staff
                 WHERE id = ? AND status = 'active'"
            );

            foreach ($selected_services as $service_id => $service) {

                $staff_id = (int)($staff_ids[$service_id] ?? 0);

                if ($staff_id <= 0) {
                    throw new Exception(
                        "Please select a staff member for " . $service['service_name'] . "."
                    );
                }

                mysqli_stmt_bind_param($staff_stmt, "i", $staff_id);
                mysqli_stmt_execute($staff_stmt);

                $staff_result = mysqli_stmt_get_result($staff_stmt);
                $staff = mysqli_fetch_assoc($staff_result);

                if (!$staff) {
                    throw new Exception("Selected staff member is unavailable.");
                }

                if (!staffMatchesService(
                    $staff['specialization'],
                    $service['service_name']
                )) {
                    throw new Exception(
                        $staff['staff_name'] . " is not a specialist for " .
                        $service['service_name'] . "."
                    );
                }

                /*
                 * Check existing appointments for this staff member.
                 * The original appointment table stores one staff member.
                 * The detail table stores staff for each selected service.
                 */
                $conflict = mysqli_prepare(
                    $conn,
                    "SELECT a.appointment_id
                     FROM appointments a
                     LEFT JOIN appointment_services aps
                       ON aps.appointment_id = a.appointment_id
                     WHERE a.appointment_date = ?
                       AND a.appointment_time = ?
                       AND a.status IN ('Pending', 'Confirmed')
                       AND (
                           a.staff_id = ?
                           OR aps.staff_id = ?
                       )
                     LIMIT 1"
                );

                mysqli_stmt_bind_param(
                    $conflict,
                    "ssii",
                    $appointment_date,
                    $appointment_time,
                    $staff_id,
                    $staff_id
                );

                mysqli_stmt_execute($conflict);
                $conflict_result = mysqli_stmt_get_result($conflict);
                $has_conflict = mysqli_num_rows($conflict_result) > 0;

                mysqli_stmt_close($conflict);

                if ($has_conflict) {
                    throw new Exception(
                        $staff['staff_name'] .
                        " is already booked at the selected date and time."
                    );
                }

                $selected_staff[$service_id] = $staff;
            }

            mysqli_stmt_close($staff_stmt);

            /*
             * Save the first service and staff in the original
             * appointments table for compatibility with existing pages.
             */
            $first_service_id = (int)array_key_first($selected_services);
            $first_staff_id = (int)$selected_staff[$first_service_id]['id'];

            $insert = mysqli_prepare(
                $conn,
                "INSERT INTO appointments
                 (client_id, staff_id, service_id, appointment_date,
                  appointment_time, status, notes)
                 VALUES (?, ?, ?, ?, ?, 'Pending', ?)"
            );

            mysqli_stmt_bind_param(
                $insert,
                "iiisss",
                $client_id,
                $first_staff_id,
                $first_service_id,
                $appointment_date,
                $appointment_time,
                $notes
            );

            if (!mysqli_stmt_execute($insert)) {
                throw new Exception("Unable to save appointment.");
            }

            $appointment_id = mysqli_insert_id($conn);
            mysqli_stmt_close($insert);

            /*
             * Save every selected service and its assigned staff.
             * appointment_services has:
             * id, appointment_id, service_id, staff_id
             */
            $detail_insert = mysqli_prepare(
                $conn,
                "INSERT INTO appointment_services
                 (appointment_id, service_id, staff_id)
                 VALUES (?, ?, ?)"
            );

            foreach ($selected_services as $service_id => $service) {

                $assigned_staff_id = (int)$selected_staff[$service_id]['id'];

                mysqli_stmt_bind_param(
                    $detail_insert,
                    "iii",
                    $appointment_id,
                    $service_id,
                    $assigned_staff_id
                );

                if (!mysqli_stmt_execute($detail_insert)) {
                    throw new Exception("Unable to save selected services.");
                }
            }

            mysqli_stmt_close($detail_insert);

            mysqli_commit($conn);

            $message = "Appointment booked successfully! Please wait for admin confirmation.";

        } catch (Throwable $ex) {

            mysqli_rollback($conn);
            $error = $ex->getMessage();
        }
    }
}

/*
|--------------------------------------------------------------------------
| Cancel appointment
|--------------------------------------------------------------------------
*/
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['cancel_appointment'])) {

    $appointment_id = (int)($_POST['appointment_id'] ?? 0);

    $cancel = mysqli_prepare(
        $conn,
        "UPDATE appointments
         SET status = 'Cancelled'
         WHERE appointment_id = ?
           AND client_id = ?
           AND status = 'Pending'"
    );

    mysqli_stmt_bind_param($cancel, "ii", $appointment_id, $client_id);

    if (mysqli_stmt_execute($cancel) &&
        mysqli_stmt_affected_rows($cancel) > 0) {
        $message = "Appointment cancelled successfully.";
    } else {
        $error = "Appointment could not be cancelled.";
    }

    mysqli_stmt_close($cancel);
}

/*
|--------------------------------------------------------------------------
| Fetch active services and staff
|--------------------------------------------------------------------------
*/
$services_result = mysqli_query(
    $conn,
    "SELECT service_id, service_name, description, price,
            duration_minutes, image, category
     FROM services
     WHERE status = 'Active'
     ORDER BY service_id DESC"
);

if (!$services_result) {
    die("Unable to load services: " . e(mysqli_error($conn)));
}

$services = [];
while ($row = mysqli_fetch_assoc($services_result)) {
    $services[] = $row;
}

$staff_result = mysqli_query(
    $conn,
    "SELECT id, staff_name, specialization
     FROM staff
     WHERE status = 'active'
     ORDER BY staff_name ASC"
);

if (!$staff_result) {
    die("Unable to load staff: " . e(mysqli_error($conn)));
}

$staff_members = [];
while ($row = mysqli_fetch_assoc($staff_result)) {
    $staff_members[] = $row;
}

/*
|--------------------------------------------------------------------------
| Fetch appointment history
|--------------------------------------------------------------------------
*/
$appointments = mysqli_prepare(
    $conn,
    "SELECT
        a.appointment_id,
        a.appointment_date,
        a.appointment_time,
        a.status,
        a.notes,

        COALESCE(
            (SELECT GROUP_CONCAT(
                CONCAT(s2.service_name, ' (', st2.staff_name, ')')
                ORDER BY s2.service_name SEPARATOR ', '
             )
             FROM appointment_services aps2
             JOIN services s2 ON aps2.service_id = s2.service_id
             LEFT JOIN staff st2 ON aps2.staff_id = st2.id
             WHERE aps2.appointment_id = a.appointment_id),

            CONCAT(s.service_name, ' (', st.staff_name, ')')
        ) AS service_details,

        COALESCE(
            (SELECT SUM(s3.price)
             FROM appointment_services aps3
             JOIN services s3 ON aps3.service_id = s3.service_id
             WHERE aps3.appointment_id = a.appointment_id),
            s.price,
            0
        ) AS total_price,

        p.payment_method,
        p.transaction_id,
        p.payment_status

     FROM appointments a
     LEFT JOIN services s ON a.service_id = s.service_id
     LEFT JOIN staff st ON a.staff_id = st.id
     LEFT JOIN payments p ON p.appointment_id = a.appointment_id

     WHERE a.client_id = ?
     ORDER BY a.appointment_date DESC, a.appointment_time DESC"
);

mysqli_stmt_bind_param($appointments, "i", $client_id);
mysqli_stmt_execute($appointments);
$appointment_result = mysqli_stmt_get_result($appointments);
?>

<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">

<title>Client Dashboard - RejiBeauty</title>

<style>
* {
    margin: 0;
    padding: 0;
    box-sizing: border-box;
    font-family: Arial, sans-serif;
}

body {
    background: #fff5f8;
    color: #333;
}

header {
    background: #e75480;
    color: white;
    padding: 20px 7%;
    display: flex;
    justify-content: space-between;
    align-items: center;
    flex-wrap: wrap;
    gap: 15px;
}

header h2 {
    font-size: 25px;
}

nav {
    display: flex;
    gap: 20px;
    flex-wrap: wrap;
}

nav a {
    color: white;
    text-decoration: none;
    font-weight: bold;
}

.container {
    width: 90%;
    max-width: 1200px;
    margin: 30px auto;
}

.welcome, .section {
    background: white;
    padding: 25px;
    border-radius: 10px;
    margin-bottom: 25px;
    box-shadow: 0 2px 8px rgba(0,0,0,.08);
}

h2 {
    color: #e75480;
    margin-bottom: 18px;
}

.form-group {
    margin-bottom: 17px;
}

label {
    display: block;
    margin-bottom: 7px;
    font-weight: bold;
}

input, select, textarea {
    width: 100%;
    padding: 11px;
    border: 1px solid #ddd;
    border-radius: 5px;
    font-size: 15px;
}

textarea {
    resize: vertical;
}

button {
    background: #e75480;
    color: white;
    border: none;
    padding: 11px 20px;
    border-radius: 5px;
    cursor: pointer;
    font-size: 15px;
}

button:hover {
    background: #d6336c;
}

.message {
    background: #d4edda;
    color: #155724;
    padding: 12px;
    border-radius: 5px;
    margin-bottom: 20px;
}

.error {
    background: #f8d7da;
    color: #721c24;
    padding: 12px;
    border-radius: 5px;
    margin-bottom: 20px;
}

/* Service cards */

.service-grid {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(210px, 1fr));
    gap: 18px;
    margin-bottom: 25px;
}

.service-card {
    border: 2px solid #f1d5df;
    border-radius: 10px;
    overflow: hidden;
    cursor: pointer;
    transition: .2s;
    background: white;
}

.service-card:hover {
    border-color: #e75480;
    transform: translateY(-3px);
}

.service-card.selected {
    border-color: #e75480;
    background: #fff0f5;
}

.service-card img {
    width: 100%;
    height: 150px;
    object-fit: cover;
    display: block;
}

.service-info {
    padding: 13px;
}

.service-info h3 {
    color: #d6336c;
    margin-bottom: 7px;
}

.service-info p {
    font-size: 13px;
    margin-bottom: 6px;
    color: #666;
}

.service-info label {
    display: flex;
    align-items: center;
    gap: 8px;
    cursor: pointer;
}

.service-info input {
    width: auto;
}

.staff-assignment {
    border: 1px solid #f0c8d7;
    border-radius: 8px;
    padding: 15px;
    margin-bottom: 15px;
    background: #fff9fb;
}

.staff-assignment h3 {
    color: #d6336c;
    margin-bottom: 10px;
}

.booking-summary {
    background: #fff0f5;
    padding: 15px;
    border-radius: 8px;
    margin: 20px 0;
}

.booking-summary p {
    margin: 7px 0;
    font-weight: bold;
}

.table-container {
    overflow-x: auto;
}

table {
    width: 100%;
    min-width: 850px;
    border-collapse: collapse;
}

th, td {
    padding: 12px;
    border: 1px solid #eee;
    text-align: center;
}

th {
    background: #e75480;
    color: white;
}

tr:nth-child(even) {
    background: #fff5f8;
}

.status {
    font-weight: bold;
}

.Pending {
    color: #d69e00;
}

.Confirmed {
    color: #16803c;
}

.Completed {
    color: #2878c7;
}

.Cancelled, .Rejected {
    color: #dc3545;
}

.Paid {
    color: #16803c;
}

.cancel-btn {
    background: #dc3545;
    padding: 7px 12px;
}

.payment-link {
    color: #e75480;
    font-weight: bold;
    text-decoration: none;
}

footer {
    background: #e75480;
    color: white;
    text-align: center;
    padding: 15px;
    margin-top: 40px;
}

@media(max-width:600px) {
    header {
        flex-direction: column;
        text-align: center;
    }

    nav {
        justify-content: center;
    }

    .container {
        width: 94%;
    }

    .section {
        padding: 15px;
    }
}
</style>
</head>

<body>

<header>
    <h2>RejiBeauty</h2>

    <nav>
        <a href="client_dashboard.php">Dashboard</a>
        <a href="#book">Book Appointment</a>
        <a href="payment.php">Payments</a>
        <a href="logout.php">Logout</a>
    </nav>
</header>

<div class="container">

    <div class="welcome">
        <h2>Welcome, <?= e($client_name) ?>!</h2>
        <p>Manage your salon appointments easily with RejiBeauty.</p>
    </div>

    <?php if ($message !== ''): ?>
        <div class="message"><?= e($message) ?></div>
    <?php endif; ?>

    <?php if ($error !== ''): ?>
        <div class="error"><?= e($error) ?></div>
    <?php endif; ?>

    <div class="section" id="book">

        <h2>Book an Appointment</h2>

        <form method="POST" action="">

            <h3 style="margin-bottom:15px;">Choose Your Services</h3>

            <div class="service-grid">

                <?php foreach ($services as $service): ?>

                    <div class="service-card"
                         data-service-id="<?= (int)$service['service_id'] ?>">

                        <?php if (!empty($service['image'])): ?>
                            <img
                                src="uploads/services/<?= rawurlencode(basename($service['image'])) ?>"
                                alt="<?= e($service['service_name']) ?>"
                                onerror="this.style.display='none';"
                            >
                        <?php else: ?>
                            <div style="height:150px;background:#ffe0eb;display:grid;place-items:center;">
                                No Photo
                            </div>
                        <?php endif; ?>

                        <div class="service-info">

                            <label>
                                <input
                                    type="checkbox"
                                    name="service_ids[]"
                                    value="<?= (int)$service['service_id'] ?>"
                                    class="service-checkbox"
                                    data-name="<?= e($service['service_name']) ?>"
                                    data-price="<?= (float)$service['price'] ?>"
                                    data-duration="<?= (int)$service['duration_minutes'] ?>"
                                >

                                <strong>Select Service</strong>
                            </label>

                            <h3><?= e($service['service_name']) ?></h3>

                            <p><?= e($service['category'] ?? 'Unisex') ?></p>

                            <p><?= e($service['description'] ?? '') ?></p>

                            <p>
                                Price: Rs. <?= number_format((float)$service['price'], 2) ?>
                            </p>

                            <p>
                                Duration: <?= (int)$service['duration_minutes'] ?> minutes
                            </p>

                        </div>
                    </div>

                <?php endforeach; ?>

            </div>

            <h3 style="margin-bottom:15px;">Choose Specialist for Each Service</h3>

            <div id="staffAssignments">
                <p>Select services above to choose their specialists.</p>
            </div>

            <div class="booking-summary">
                <h3>Booking Summary</h3>
                <p>Selected Services: <span id="serviceCount">0</span></p>
                <p>Total Price: Rs. <span id="totalPrice">0.00</span></p>
                <p>Total Duration: <span id="totalDuration">0</span> minutes</p>
            </div>

            <div class="form-group">
                <label>Appointment Date</label>
                <input
                    type="date"
                    name="appointment_date"
                    min="<?= date('Y-m-d') ?>"
                    required
                >
            </div>

            <div class="form-group">
                <label>Appointment Time</label>
                <input type="time" name="appointment_time" required>
            </div>

            <div class="form-group">
                <label>Additional Notes</label>
                <textarea
                    name="notes"
                    rows="3"
                    placeholder="Enter any additional requirements..."
                ></textarea>
            </div>

            <button type="submit" name="book_appointment">
                Book Appointment
            </button>

        </form>

    </div>

    <div class="section">

        <h2>My Appointment History</h2>

        <div class="table-container">

            <table>

                <thead>
                    <tr>
                        <th>Appointment ID</th>
                        <th>Services and Staff</th>
                        <th>Date</th>
                        <th>Time</th>
                        <th>Total Price</th>
                        <th>Appointment Status</th>
                        <th>Payment Status</th>
                        <th>Action</th>
                    </tr>
                </thead>

                <tbody>

                <?php if (mysqli_num_rows($appointment_result) > 0): ?>

                    <?php while ($appointment = mysqli_fetch_assoc($appointment_result)): ?>

                        <?php
                            $payment_status = $appointment['payment_status'] ?? '';
                            $appointment_status = $appointment['status'];
                        ?>

                        <tr>

                            <td><?= (int)$appointment['appointment_id'] ?></td>

                            <td><?= e($appointment['service_details'] ?? 'N/A') ?></td>

                            <td><?= e($appointment['appointment_date']) ?></td>

                            <td><?= e($appointment['appointment_time']) ?></td>

                            <td>
                                Rs. <?= number_format((float)$appointment['total_price'], 2) ?>
                            </td>

                            <td>
                                <span class="status <?= e($appointment_status) ?>">
                                    <?= e($appointment_status) ?>
                                </span>
                            </td>

                            <td>

                                <?php if ($payment_status === 'Paid'): ?>

                                    <span class="status Paid">Paid</span>

                                <?php elseif ($payment_status === 'Pending'): ?>

                                    <span class="status Pending">Pending Verification</span>

                                <?php elseif ($payment_status === 'Rejected'): ?>

                                    <span class="status Rejected">Rejected</span>

                                <?php elseif ($appointment_status === 'Confirmed'): ?>

                                    <a href="payment.php" class="payment-link">
                                        Make Payment
                                    </a>

                                <?php else: ?>

                                    Not available yet

                                <?php endif; ?>

                            </td>

                            <td>

                                <?php if ($appointment_status === 'Pending'): ?>

                                    <form method="POST" action="">

                                        <input
                                            type="hidden"
                                            name="appointment_id"
                                            value="<?= (int)$appointment['appointment_id'] ?>"
                                        >

                                        <button
                                            type="submit"
                                            name="cancel_appointment"
                                            class="cancel-btn"
                                            onclick="return confirm('Are you sure you want to cancel this appointment?');"
                                        >
                                            Cancel
                                        </button>

                                    </form>

                                <?php else: ?>

                                    -

                                <?php endif; ?>

                            </td>

                        </tr>

                    <?php endwhile; ?>

                <?php else: ?>

                    <tr>
                        <td colspan="8">You have no appointments yet.</td>
                    </tr>

                <?php endif; ?>

                </tbody>

            </table>

        </div>

    </div>

</div>

<footer>
    <p>&copy; <?= date('Y') ?> RejiBeauty. All Rights Reserved.</p>
</footer>

<script>
const staffMembers = <?= json_encode($staff_members, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) ?>;

const serviceCheckboxes = document.querySelectorAll('.service-checkbox');
const staffAssignments = document.getElementById('staffAssignments');

function matchesSpecialization(specialization, serviceName) {
    const specs = (specialization || '')
        .toLowerCase()
        .split(/[,;\/|]+/)
        .map(value => value.trim())
        .filter(Boolean);

    const service = serviceName.toLowerCase();

    return specs.some(spec =>
        spec === service ||
        spec.includes(service) ||
        service.includes(spec)
    );
}

function updateBookingForm() {

    staffAssignments.innerHTML = '';

    let count = 0;
    let totalPrice = 0;
    let totalDuration = 0;

    serviceCheckboxes.forEach(checkbox => {

        const card = checkbox.closest('.service-card');

        if (checkbox.checked) {

            count++;

            card.classList.add('selected');

            totalPrice += Number(checkbox.dataset.price);
            totalDuration += Number(checkbox.dataset.duration);

            const serviceId = checkbox.value;
            const serviceName = checkbox.dataset.name;

            const matchingStaff = staffMembers.filter(staff =>
                matchesSpecialization(staff.specialization, serviceName)
            );

            const assignment = document.createElement('div');
            assignment.className = 'staff-assignment';

            const heading = document.createElement('h3');
            heading.textContent = serviceName;
            assignment.appendChild(heading);

            const label = document.createElement('label');
            label.textContent = 'Choose specialist';
            assignment.appendChild(label);

            const select = document.createElement('select');
            select.name = 'staff_ids[' + serviceId + ']';
            select.required = true;

            const defaultOption = document.createElement('option');
            defaultOption.value = '';
            defaultOption.textContent = '-- Select Specialist --';
            select.appendChild(defaultOption);

            matchingStaff.forEach(staff => {

                const option = document.createElement('option');
                option.value = staff.id;
                option.textContent =
                    staff.staff_name + ' - ' + staff.specialization;

                select.appendChild(option);
            });

            if (matchingStaff.length === 0) {
                const option = document.createElement('option');
                option.value = '';
                option.textContent = 'No matching specialist available';
                option.disabled = true;
                select.appendChild(option);
            }

            assignment.appendChild(select);
            staffAssignments.appendChild(assignment);

        } else {

            card.classList.remove('selected');
        }
    });

    if (count === 0) {
        staffAssignments.innerHTML =
            '<p>Select services above to choose their specialists.</p>';
    }

    document.getElementById('serviceCount').textContent = count;
    document.getElementById('totalPrice').textContent = totalPrice.toFixed(2);
    document.getElementById('totalDuration').textContent = totalDuration;
}

serviceCheckboxes.forEach(checkbox => {
    checkbox.addEventListener('change', updateBookingForm);
});

updateBookingForm();
</script>

</body>
</html>

<?php
mysqli_stmt_close($appointments);
?>
