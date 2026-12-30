<?php
session_start();
require_once 'config.php';

// Admin access only.
if (
    !isset($_SESSION['user_id']) ||
    ($_SESSION['user_type'] ?? '') !== 'admin'
) {
    header("Location: login.php");
    exit();
}

$message = '';
$error = '';

// Add or update staff.
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    // Add staff.
    if (isset($_POST['add_staff'])) {
        $staff_name = trim($_POST['staff_name'] ?? '');
        $email = trim($_POST['email'] ?? '');
        $phone = trim($_POST['phone'] ?? '');
        $specialization = trim($_POST['specialization'] ?? '');

        $password = $_POST['password'] ?? '';

        if (
            $staff_name === '' ||
            $email === '' ||
            $phone === '' ||
            $specialization === '' ||
            $password === ''
        ) {
            $error = "Please fill in all fields.";
        } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $error = "Please enter a valid email address.";
        } elseif (strlen($password) < 8) {
            $error = "Password must contain at least 8 characters.";
        } else {
            // Prevent duplicate email addresses.
            $check = mysqli_prepare(
                $conn,
                "SELECT id FROM staff WHERE email = ?
                 UNION
                 SELECT id FROM user_form WHERE email = ?
                 LIMIT 1"
            );

            mysqli_stmt_bind_param($check, "ss", $email, $email);
            mysqli_stmt_execute($check);
            $check_result = mysqli_stmt_get_result($check);
            $email_exists = mysqli_num_rows($check_result) > 0;
            mysqli_stmt_close($check);

            if ($email_exists) {
                $error = "This email address is already registered.";
            } else {
                // Create a staff login account and staff profile.
                mysqli_begin_transaction($conn);

                try {
                    $hashed_password = password_hash(
                        $password,
                        PASSWORD_DEFAULT
                    );

                    $user_insert = mysqli_prepare(
                        $conn,
                        "INSERT INTO user_form
                         (name, email, password, user_type)
                         VALUES (?, ?, ?, 'staff')"
                    );

                    mysqli_stmt_bind_param(
                        $user_insert,
                        "sss",
                        $staff_name,
                        $email,
                        $hashed_password
                    );

                    if (!mysqli_stmt_execute($user_insert)) {
                        throw new Exception("Unable to create staff login.");
                    }

                    mysqli_stmt_close($user_insert);

                    $staff_insert = mysqli_prepare(
                        $conn,
                        "INSERT INTO staff
                         (staff_name, email, phone, specialization, status)
                         VALUES (?, ?, ?, ?, 'active')"
                    );

                    mysqli_stmt_bind_param(
                        $staff_insert,
                        "ssss",
                        $staff_name,
                        $email,
                        $phone,
                        $specialization
                    );

                    if (!mysqli_stmt_execute($staff_insert)) {
                        throw new Exception("Unable to create staff profile.");
                    }

                    mysqli_stmt_close($staff_insert);

                    mysqli_commit($conn);

                    header("Location: staff_management.php?added=1");
                    exit();

                } catch (Throwable $e) {
                    mysqli_rollback($conn);
                    $error = "Unable to add staff. Please check the database structure and try again.";
                }
            }
        }
    }

    // Update staff details.
    if (isset($_POST['update_staff'])) {
        $staff_id = (int) ($_POST['staff_id'] ?? 0);
        $staff_name = trim($_POST['staff_name'] ?? '');
        $email = trim($_POST['email'] ?? '');
        $phone = trim($_POST['phone'] ?? '');
        $specialization = trim($_POST['specialization'] ?? '');

        if (
            $staff_id <= 0 ||
            $staff_name === '' ||
            $email === '' ||
            $phone === '' ||
            $specialization === ''
        ) {
            $error = "Please fill in all required fields.";
        } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $error = "Please enter a valid email address.";
        } else {
            // Ensure email is not used by another staff profile or login.
            $check = mysqli_prepare(
                $conn,
                "SELECT id FROM staff
                 WHERE email = ? AND id <> ?
                 UNION
                 SELECT id FROM user_form
                 WHERE email = ?
                   AND NOT EXISTS (
                       SELECT 1 FROM staff WHERE id = ? AND email = ?
                   )
                 LIMIT 1"
            );

            mysqli_stmt_bind_param(
                $check,
                "sisis",
                $email,
                $staff_id,
                $email,
                $staff_id,
                $email
            );

            mysqli_stmt_execute($check);
            $check_result = mysqli_stmt_get_result($check);
            $email_exists = mysqli_num_rows($check_result) > 0;
            mysqli_stmt_close($check);

            if ($email_exists) {
                $error = "This email address is already in use.";
            } else {
                mysqli_begin_transaction($conn);

                try {
                    $update_staff = mysqli_prepare(
                        $conn,
                        "UPDATE staff
                         SET staff_name = ?, email = ?, phone = ?,
                             specialization = ?
                         WHERE id = ?"
                    );

                    mysqli_stmt_bind_param(
                        $update_staff,
                        "ssssi",
                        $staff_name,
                        $email,
                        $phone,
                        $specialization,
                        $staff_id
                    );

                    if (!mysqli_stmt_execute($update_staff)) {
                        throw new Exception("Unable to update staff profile.");
                    }

                    mysqli_stmt_close($update_staff);

                    // Synchronize the matching staff login by its old profile ID.
                    // The login table has no staff_id column, so email is used
                    // to locate the account before the profile is changed.
                    // Existing staff accounts should use the same email in both tables.
                    $find_login = mysqli_prepare(
                        $conn,
                        "SELECT id FROM user_form WHERE email = ? AND user_type = 'staff'"
                    );

                    // The profile email may already have been changed above.
                    // Find the matching login by the submitted email first.
                    mysqli_stmt_bind_param($find_login, "s", $email);
                    mysqli_stmt_execute($find_login);
                    $login_result = mysqli_stmt_get_result($find_login);
                    $login = mysqli_fetch_assoc($login_result);
                    mysqli_stmt_close($find_login);

                    if ($login) {
                        $update_login = mysqli_prepare(
                            $conn,
                            "UPDATE user_form
                             SET name = ?, email = ?
                             WHERE id = ? AND user_type = 'staff'"
                        );

                        mysqli_stmt_bind_param(
                            $update_login,
                            "ssi",
                            $staff_name,
                            $email,
                            $login['id']
                        );

                        if (!mysqli_stmt_execute($update_login)) {
                            throw new Exception("Unable to update staff login.");
                        }

                        mysqli_stmt_close($update_login);
                    }

                    mysqli_commit($conn);

                    header("Location: staff_management.php?updated=1");
                    exit();

                } catch (Throwable $e) {
                    mysqli_rollback($conn);
                    $error = "Unable to update staff. Please check the database and try again.";
                }
            }
        }
    }

    // Activate or deactivate staff.
    if (isset($_POST['toggle_status'])) {
        $staff_id = (int) ($_POST['staff_id'] ?? 0);

        $toggle = mysqli_prepare(
            $conn,
            "UPDATE staff
             SET status = CASE
                 WHEN status = 'active' THEN 'inactive'
                 ELSE 'active'
             END
             WHERE id = ?"
        );

        mysqli_stmt_bind_param($toggle, "i", $staff_id);

        if (mysqli_stmt_execute($toggle) &&
            mysqli_stmt_affected_rows($toggle) > 0) {
            mysqli_stmt_close($toggle);
            header("Location: staff_management.php?status_changed=1");
            exit();
        } else {
            $error = "Unable to change staff status.";
            mysqli_stmt_close($toggle);
        }
    }
}

// Redirect messages.
if (isset($_GET['added'])) {
    $message = "Staff member added successfully.";
} elseif (isset($_GET['updated'])) {
    $message = "Staff details updated successfully.";
} elseif (isset($_GET['status_changed'])) {
    $message = "Staff status changed successfully.";
}

// Fetch staff list.
$staff_list = mysqli_query(
    $conn,
    "SELECT id, staff_name, email, phone, specialization, status
     FROM staff
     ORDER BY id DESC"
);

if (!$staff_list) {
    die("Staff query error: " . mysqli_error($conn));
}

// Fetch a staff member for editing.
$edit_staff = null;

if (isset($_GET['edit'])) {
    $edit_id = (int) $_GET['edit'];

    $edit_query = mysqli_prepare(
        $conn,
        "SELECT id, staff_name, email, phone, specialization, status
         FROM staff
         WHERE id = ?"
    );

    mysqli_stmt_bind_param($edit_query, "i", $edit_id);
    mysqli_stmt_execute($edit_query);
    $edit_result = mysqli_stmt_get_result($edit_query);
    $edit_staff = mysqli_fetch_assoc($edit_result);
    mysqli_stmt_close($edit_query);
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Staff Management | RejiBeauty Salon</title>

    <style>
        * {
            box-sizing: border-box;
        }

        body {
            margin: 0;
            font-family: Arial, sans-serif;
            background: #fff5f8;
            color: #432d37;
        }

        .navbar {
            background: #a9476d;
            color: white;
            padding: 18px 5%;
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 15px;
            flex-wrap: wrap;
        }

        .brand {
            font-size: 22px;
            font-weight: bold;
        }

        .navbar a {
            color: white;
            text-decoration: none;
            margin-left: 15px;
            font-size: 14px;
        }

        .container {
            width: 92%;
            max-width: 1200px;
            margin: 28px auto;
        }

        .page-heading {
            margin-bottom: 22px;
        }

        .page-heading h1 {
            margin: 0 0 8px;
        }

        .page-heading p {
            color: #856b78;
            margin: 0;
        }

        .panel {
            background: white;
            border: 1px solid #f0dce4;
            border-radius: 13px;
            padding: 24px;
            margin-bottom: 25px;
            box-shadow: 0 4px 16px #7d3c520a;
        }

        .panel h2 {
            margin: 0 0 20px;
            font-size: 21px;
        }

        .alert {
            padding: 12px 15px;
            border-radius: 8px;
            margin-bottom: 18px;
        }

        .success {
            background: #e8f8ee;
            color: #216b40;
            border: 1px solid #b8e5c7;
        }

        .error {
            background: #fff0f2;
            color: #a32145;
            border: 1px solid #f2cbd4;
        }

        .form-grid {
            display: grid;
            grid-template-columns: repeat(2, minmax(0, 1fr));
            gap: 16px;
        }

        .field {
            display: flex;
            flex-direction: column;
            gap: 7px;
        }

        .field label {
            font-size: 13px;
            font-weight: bold;
        }

        .field input {
            width: 100%;
            padding: 12px;
            border: 1px solid #e7ced9;
            border-radius: 8px;
            background: #fffafd;
            color: #432d37;
            font: inherit;
        }

        .full {
            grid-column: 1 / -1;
        }

        .btn {
            display: inline-block;
            border: none;
            border-radius: 7px;
            padding: 10px 15px;
            background: #b9517b;
            color: white;
            text-decoration: none;
            cursor: pointer;
            font-size: 13px;
        }

        .btn:hover {
            background: #963b60;
        }

        .btn-secondary {
            background: #806b75;
        }

        .btn-secondary:hover {
            background: #66525c;
        }

        .btn-danger {
            background: #fff0f2;
            color: #a32145;
            border: 1px solid #f0c7d1;
        }

        .btn-danger:hover {
            background: #ffe0e7;
        }

        .table-wrap {
            overflow-x: auto;
        }

        table {
            width: 100%;
            border-collapse: collapse;
            min-width: 800px;
        }

        th, td {
            padding: 13px 12px;
            text-align: left;
            border-bottom: 1px solid #f0e2e8;
            font-size: 13px;
        }

        th {
            background: #fff3f7;
            color: #7e3a56;
        }

        .status {
            display: inline-block;
            padding: 5px 9px;
            border-radius: 20px;
            font-size: 12px;
        }

        .active {
            background: #e5f7eb;
            color: #247344;
        }

        .inactive {
            background: #fff0f2;
            color: #a32145;
        }

        .actions {
            display: flex;
            gap: 7px;
            align-items: center;
            flex-wrap: wrap;
        }

        .actions form {
            margin: 0;
        }

        footer {
            text-align: center;
            padding: 22px;
            color: #856b78;
            font-size: 13px;
        }

        @media (max-width: 700px) {
            .form-grid {
                grid-template-columns: 1fr;
            }

            .full {
                grid-column: auto;
            }

            .panel {
                padding: 17px;
            }

            .navbar a {
                margin-left: 0;
                margin-right: 12px;
            }
        }
    </style>
</head>

<body>
    <nav class="navbar">
        <div class="brand">RejiBeauty Salon</div>
        <div>
            <a href="adminpage.php">Admin Dashboard</a>
            <a href="service.php">Manage Services</a>
            <a href="staff_management.php">Manage Staff</a>
            <a href="logout.php">Logout</a>
        </div>
    </nav>

    <main class="container">
        <section class="page-heading">
            <h1>Staff Management</h1>
            <p>Add staff members, update their details, and manage their availability.</p>
        </section>

        <?php if ($message !== ''): ?>
            <div class="alert success">
                <?= htmlspecialchars($message, ENT_QUOTES, 'UTF-8') ?>
            </div>
        <?php endif; ?>

        <?php if ($error !== ''): ?>
            <div class="alert error">
                <?= htmlspecialchars($error, ENT_QUOTES, 'UTF-8') ?>
            </div>
        <?php endif; ?>

        <section class="panel">
            <h2>
                <?= $edit_staff ? 'Edit Staff Member' : 'Add New Staff Member' ?>
            </h2>

            <form method="post" action="staff_management.php">
                <div class="form-grid">
                    <div class="field">
                        <label for="staff_name">Full Name *</label>
                        <input
                            type="text"
                            name="staff_name"
                            id="staff_name"
                            maxlength="100"
                            required
                            value="<?= htmlspecialchars($edit_staff['staff_name'] ?? '', ENT_QUOTES, 'UTF-8') ?>"
                        >
                    </div>

                    <div class="field">
                        <label for="email">Email Address *</label>
                        <input
                            type="email"
                            name="email"
                            id="email"
                            maxlength="150"
                            required
                            value="<?= htmlspecialchars($edit_staff['email'] ?? '', ENT_QUOTES, 'UTF-8') ?>"
                        >
                    </div>

                    <div class="field">
                        <label for="phone">Phone Number *</label>
                        <input
                            type="text"
                            name="phone"
                            id="phone"
                            maxlength="30"
                            required
                            value="<?= htmlspecialchars($edit_staff['phone'] ?? '', ENT_QUOTES, 'UTF-8') ?>"
                        >
                    </div>

                    <div class="field">
                        <label for="specialization">Specialization *</label>
                        <input
                            type="text"
                            name="specialization"
                            id="specialization"
                            maxlength="100"
                            placeholder="e.g. Hair Stylist, Makeup Artist"
                            required
                            value="<?= htmlspecialchars($edit_staff['specialization'] ?? '', ENT_QUOTES, 'UTF-8') ?>"
                        >
                    </div>

                    <?php if (!$edit_staff): ?>
                        <div class="field full">
                            <label for="password">Login Password *</label>
                            <input
                                type="password"
                                name="password"
                                id="password"
                                minlength="8"
                                autocomplete="new-password"
                                required
                            >
                        </div>
                    <?php endif; ?>

                    <div class="full">
                        <?php if ($edit_staff): ?>
                            <input
                                type="hidden"
                                name="staff_id"
                                value="<?= (int) $edit_staff['id'] ?>"
                            >

                            <button
                                class="btn"
                                type="submit"
                                name="update_staff"
                            >
                                Update Staff
                            </button>

                            <a class="btn btn-secondary" href="staff_management.php">
                                Cancel Edit
                            </a>
                        <?php else: ?>
                            <button
                                class="btn"
                                type="submit"
                                name="add_staff"
                            >
                                Add Staff
                            </button>
                        <?php endif; ?>
                    </div>
                </div>
            </form>
        </section>

        <section class="panel">
            <h2>All Staff Members</h2>

            <div class="table-wrap">
                <table>
                    <thead>
                        <tr>
                            <th>ID</th>
                            <th>Name</th>
                            <th>Email</th>
                            <th>Phone</th>
                            <th>Specialization</th>
                            <th>Status</th>
                            <th>Actions</th>
                        </tr>
                    </thead>

                    <tbody>
                        <?php if (mysqli_num_rows($staff_list) > 0): ?>
                            <?php while ($staff = mysqli_fetch_assoc($staff_list)): ?>
                                <tr>
                                    <td><?= (int) $staff['id'] ?></td>

                                    <td>
                                        <?= htmlspecialchars($staff['staff_name'], ENT_QUOTES, 'UTF-8') ?>
                                    </td>

                                    <td>
                                        <?= htmlspecialchars($staff['email'], ENT_QUOTES, 'UTF-8') ?>
                                    </td>

                                    <td>
                                        <?= htmlspecialchars($staff['phone'] ?? '', ENT_QUOTES, 'UTF-8') ?>
                                    </td>

                                    <td>
                                        <?= htmlspecialchars($staff['specialization'] ?? '', ENT_QUOTES, 'UTF-8') ?>
                                    </td>

                                    <td>
                                        <span class="status <?= strtolower($staff['status']) === 'active' ? 'active' : 'inactive' ?>">
                                            <?= htmlspecialchars(ucfirst($staff['status']), ENT_QUOTES, 'UTF-8') ?>
                                        </span>
                                    </td>

                                    <td>
                                        <div class="actions">
                                            <a
                                                class="btn"
                                                href="staff_management.php?edit=<?= (int) $staff['id'] ?>"
                                            >
                                                Edit
                                            </a>

                                            <form
                                                method="post"
                                                action="staff_management.php"
                                                onsubmit="return confirm('Change this staff member’s status?');"
                                            >
                                                <input
                                                    type="hidden"
                                                    name="staff_id"
                                                    value="<?= (int) $staff['id'] ?>"
                                                >

                                                <button
                                                    class="btn btn-danger"
                                                    type="submit"
                                                    name="toggle_status"
                                                >
                                                    <?= strtolower($staff['status']) === 'active' ? 'Deactivate' : 'Activate' ?>
                                                </button>
                                            </form>
                                        </div>
                                    </td>
                                </tr>
                            <?php endwhile; ?>
                        <?php else: ?>
                            <tr>
                                <td colspan="7">No staff members found.</td>
                            </tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </section>
    </main>

    <footer>
        &copy; <?= date('Y') ?> RejiBeauty Salon. All rights reserved.
    </footer>
</body>
</html>

<?php
mysqli_free_result($staff_list);
?>
