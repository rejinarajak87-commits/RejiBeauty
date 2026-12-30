<?php
session_start();

require_once 'config.php';
require_once 'configmenu.php';

$error = "";

if (isset($_POST['submit'])) {

    $user_type = strtolower(trim($_POST['user_type'] ?? ''));
    $email = trim($_POST['email'] ?? '');
    $password = $_POST['password'] ?? '';

    if ($user_type === '' || $email === '' || $password === '') {
        $error = "Please fill in all fields.";

    } elseif (!in_array($user_type, ['client', 'staff', 'admin'], true)) {
        $error = "Please select a valid login type.";

    } else {

        // Find the account in user_form
        $stmt = mysqli_prepare(
            $conn,
            "SELECT id, name, email, password, user_type
             FROM user_form
             WHERE email = ?
             LIMIT 1"
        );

        if (!$stmt) {
            $error = "Unable to process login. Please try again.";

        } else {

            mysqli_stmt_bind_param($stmt, "s", $email);
            mysqli_stmt_execute($stmt);

            $result = mysqli_stmt_get_result($stmt);
            $row = mysqli_fetch_assoc($result);

            mysqli_stmt_close($stmt);

            if (!$row) {
                $error = "Invalid email or password.";

            } elseif (!password_verify($password, $row['password'])) {
                $error = "Invalid email or password.";

            } else {

                $db_type = strtolower(trim($row['user_type']));

                if ($user_type !== $db_type) {
                    $error = "Incorrect login type selected.";

                } elseif ($db_type === 'admin') {

                    session_regenerate_id(true);

                    $_SESSION['user_id'] = (int)$row['id'];
                    $_SESSION['user_name'] = $row['name'];
                    $_SESSION['user_email'] = $row['email'];
                    $_SESSION['user_type'] = 'admin';

                    $_SESSION['admin_id'] = (int)$row['id'];
                    $_SESSION['admin_name'] = $row['name'];

                    header("Location: adminpage.php");
                    exit();

                } elseif ($db_type === 'staff') {

                    // Find the staff profile using its email.
                    // The staff table uses "id", not "staff_id".
                    $staff_stmt = mysqli_prepare(
                        $conn2,
                        "SELECT id AS staff_id, staff_name
                         FROM staff
                         WHERE email = ?
                         AND status = 'active'
                         LIMIT 1"
                    );

                    if (!$staff_stmt) {
                        $error = "Unable to verify staff registration.";

                    } else {

                        mysqli_stmt_bind_param(
                            $staff_stmt,
                            "s",
                            $row['email']
                        );

                        mysqli_stmt_execute($staff_stmt);

                        $staff_result = mysqli_stmt_get_result($staff_stmt);
                        $staff = mysqli_fetch_assoc($staff_result);

                        mysqli_stmt_close($staff_stmt);

                        if ($staff) {

                            session_regenerate_id(true);

                            // Common session variables
                            $_SESSION['user_id'] = (int)$row['id'];
                            $_SESSION['user_name'] = $row['name'];
                            $_SESSION['user_email'] = $row['email'];
                            $_SESSION['user_type'] = 'staff';

                            // Staff profile variables
                            $_SESSION['staff_id'] = (int)$staff['staff_id'];
                            $_SESSION['staff_name'] = $staff['staff_name'];

                            header("Location: staff_dashboard.php");
                            exit();

                        } else {
                            $error = "No active staff profile found for this email. Contact the admin.";
                        }
                    }

                } elseif ($db_type === 'client') {

                    session_regenerate_id(true);

                    $_SESSION['user_id'] = (int)$row['id'];
                    $_SESSION['user_name'] = $row['name'];
                    $_SESSION['user_email'] = $row['email'];
                    $_SESSION['user_type'] = 'client';

                    $_SESSION['client_id'] = (int)$row['id'];
                    $_SESSION['client_name'] = $row['name'];

                    header("Location: client_dashboard.php");
                    exit();

                } else {
                    $error = "Invalid user type in the database.";
                }
            }
        }
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Login | RejiBeauty Salon</title>

    <style>
        * {
            box-sizing: border-box;
        }

        body {
            margin: 0;
            min-height: 100vh;
            font-family: 'Poppins', Arial, sans-serif;
            background: #fff5f7;
        }

        .form-container {
            min-height: 100vh;
            width: 100%;
            display: flex;
            justify-content: center;
            align-items: center;
            padding: 35px 20px;
            background:
                linear-gradient(
                    rgba(49, 24, 35, 0.45),
                    rgba(49, 24, 35, 0.45)
                ),
                url("Beautysalon.png") center center / cover no-repeat;
        }

        .login-card {
            width: 100%;
            max-width: 430px;
            padding: 38px 35px;
            background: rgba(255, 255, 255, 0.97);
            border: 1px solid rgba(255, 255, 255, 0.8);
            border-radius: 22px;
            box-shadow: 0 15px 50px rgba(40, 15, 25, 0.28);
            text-align: center;
            animation: loginAppear 0.6s ease;
        }

        .brand {
            color: #a34669;
            font-size: 16px;
            font-weight: 600;
            letter-spacing: 3px;
            text-transform: uppercase;
            margin-bottom: 7px;
        }

        .login-card h1 {
            color: #38252d;
            font-size: 31px;
            font-weight: 600;
            margin: 0 0 8px;
        }

        .subtitle {
            color: #89727c;
            font-size: 13px;
            margin: 0 0 25px;
        }

        .login-card input[type="email"],
        .login-card input[type="password"],
        .login-card select {
            width: 100%;
            height: 52px;
            padding: 0 15px;
            margin: 0 0 16px;
            border: 1px solid #ead3dc;
            border-radius: 10px;
            background: #fff9fb;
            color: #5b3a48;
            font-size: 14px;
            font-family: inherit;
            transition: 0.25s ease;
        }

        .login-card input:focus,
        .login-card select:focus {
            border-color: #bd6686;
            box-shadow: 0 0 0 4px rgba(189, 102, 134, 0.12);
            outline: none;
        }

        .login-card input::placeholder {
            color: #a18b94;
        }

        .login-card input[type="submit"] {
            width: 100%;
            height: 52px;
            margin: 3px 0 15px;
            border: none;
            border-radius: 10px;
            background: linear-gradient(135deg, #c46d8c, #eca2bd);
            color: white;
            font-size: 16px;
            font-weight: 600;
            font-family: inherit;
            cursor: pointer;
            box-shadow: 0 6px 16px rgba(183, 133, 151, 0.23);
            transition: 0.3s ease;
        }

        .login-card input[type="submit"]:hover {
            transform: translateY(-2px);
            box-shadow: 0 9px 22px rgba(171, 114, 135, 0.3);
        }

        .error-message {
            padding: 11px;
            margin: 0 0 17px;
            border-radius: 8px;
            color: #a00028;
            background: #fff0f2;
            border: 1px solid #f2cbd4;
            font-size: 13px;
            overflow-wrap: anywhere;
        }

        .register-text {
            color: #76616a;
            font-size: 13px;
            line-height: 1.8;
            margin: 12px 0;
        }

        .login-card a {
            color: #c46d8c;
            font-weight: 600;
            text-decoration: none;
        }

        .login-card a:hover {
            color: #b76685;
            text-decoration: underline;
        }

        .home-link {
            display: inline-block;
            margin-top: 8px;
            font-size: 13px;
        }

        @keyframes loginAppear {
            from {
                opacity: 0;
                transform: translateY(15px);
            }
            to {
                opacity: 1;
                transform: translateY(0);
            }
        }

        @media (max-width: 480px) {
            .form-container {
                padding: 20px 15px;
            }

            .login-card {
                padding: 30px 22px;
            }

            .login-card h1 {
                font-size: 27px;
            }
        }
    </style>
</head>

<body>

<div class="form-container">

    <form class="login-card" action="" method="post">

        <div class="brand">RejiBeauty</div>

        <h1>Welcome Back</h1>

        <p class="subtitle">
            Your beauty journey starts here.
        </p>

        <?php if ($error !== ''): ?>
            <p class="error-message">
                <?= htmlspecialchars($error, ENT_QUOTES, 'UTF-8') ?>
            </p>
        <?php endif; ?>

        <select name="user_type" required>
            <option value="">Select Login Type</option>

            <option value="client"
                <?= (($_POST['user_type'] ?? '') === 'client') ? 'selected' : '' ?>>
                Client
            </option>

            <option value="staff"
                <?= (($_POST['user_type'] ?? '') === 'staff') ? 'selected' : '' ?>>
                Staff
            </option>

            <option value="admin"
                <?= (($_POST['user_type'] ?? '') === 'admin') ? 'selected' : '' ?>>
                Admin
            </option>
        </select>

        <input
            type="email"
            name="email"
            placeholder="Enter your email address"
            value="<?= htmlspecialchars($_POST['email'] ?? '', ENT_QUOTES, 'UTF-8') ?>"
            autocomplete="email"
            required
        >

        <input
            type="password"
            name="password"
            placeholder="Enter your password"
            autocomplete="current-password"
            required
        >

        <input type="submit" name="submit" value="Login">

        <p class="register-text">
            Don't have an account?
            <a href="Register.php">Register now</a>
        </p>

        <a href="index.php" class="home-link">
            &larr; Back to Home
        </a>

    </form>

</div>

</body>
</html>
