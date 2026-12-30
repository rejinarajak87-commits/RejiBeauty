<?php
include 'config.php';

$message = '';

if (isset($_POST['register'])) {
    $name = trim($_POST['name'] ?? '');
    $email = trim($_POST['email'] ?? '');
    $phone_number = trim($_POST['phone_number'] ?? '');
    $address = trim($_POST['address'] ?? '');
    $password = $_POST['password'] ?? '';
    $confirm_password = $_POST['confirm_password'] ?? '';
    $user_type = $_POST['user_type'] ?? '';

    if (
        $name === '' || $email === '' || $phone_number === '' ||
        $address === '' || $password === '' || $confirm_password === ''
    ) {
        $message = 'Please fill in all fields.';
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $message = 'Please enter a valid email address.';
    } elseif (!in_array($user_type, ['client', 'staff', 'admin'], true)) {
        $message = 'Please select a valid role.';
    } elseif ($user_type !== 'client') {
        $message = 'Admin and staff accounts must be created by the salon owner.';
    } elseif ($password !== $confirm_password) {
        $message = 'Passwords do not match.';
    } elseif (strlen($password) < 8) {
        $message = 'Password must contain at least 8 characters.';
    } else {
        $check = mysqli_prepare(
            $conn,
            "SELECT id FROM user_form WHERE email = ?"
        );

        mysqli_stmt_bind_param($check, "s", $email);
        mysqli_stmt_execute($check);
        mysqli_stmt_store_result($check);

        if (mysqli_stmt_num_rows($check) > 0) {
            $message = 'This email is already registered.';
        } else {
            $hashed_password = password_hash($password, PASSWORD_DEFAULT);

            $stmt = mysqli_prepare(
                $conn,
                "INSERT INTO user_form
                (name, email, password, user_type, address, phone_number)
                VALUES (?, ?, ?, ?, ?, ?)"
            );

            mysqli_stmt_bind_param(
                $stmt,
                "ssssss",
                $name,
                $email,
                $hashed_password,
                $user_type,
                $address,
                $phone_number
            );

            if (mysqli_stmt_execute($stmt)) {
                mysqli_stmt_close($stmt);
                mysqli_stmt_close($check);
                header("Location: login.php?registered=1");
                exit();
            } else {
                $message = 'Registration failed. Please try again.';
            }

            mysqli_stmt_close($stmt);
        }

        mysqli_stmt_close($check);
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Register | RejiBeauty Salon</title>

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
            min-height: 100vh;
            display: flex;
            justify-content: center;
            align-items: center;
            padding: 15px;
            font-family: 'DM Sans', sans-serif;
            background:
                linear-gradient(rgba(67, 35, 46, 0.45), rgba(67, 35, 46, 0.55)),
                url('Beautysalon.png') center/cover no-repeat fixed,
                #f8e8ed;
        }

        .register-container {
            width: 100%;
            max-width: 420px;
            padding: 22px;
            background: rgba(255, 250, 251, 0.97);
            border: 1px solid #f0d5df;
            border-radius: 18px;
            box-shadow: 0 12px 35px rgba(65, 24, 40, 0.25);
        }

        .brand {
            text-align: center;
            margin-bottom: 15px;
        }

        .brand h1 {
            font-family: 'Playfair Display', serif;
            font-size: 28px;
            color: #a43d64;
        }

        .brand p {
            margin-top: 4px;
            font-size: 12px;
            color: #806571;
        }

        .message {
            padding: 9px;
            margin-bottom: 12px;
            color: #8f2348;
            background: #ffe4ec;
            border: 1px solid #f5bfd0;
            border-radius: 8px;
            font-size: 12px;
            text-align: center;
        }

        .input-box {
            margin-bottom: 10px;
        }

        .input-box label {
            display: block;
            margin-bottom: 4px;
            color: #583543;
            font-size: 12px;
            font-weight: 600;
        }

        .input-box input,
        .input-box select,
        .input-box textarea {
            width: 100%;
            padding: 9px 12px;
            border: 1px solid #e7c8d4;
            border-radius: 8px;
            background: #fff;
            color: #39252d;
            font-family: 'DM Sans', sans-serif;
            font-size: 13px;
            outline: none;
            transition: 0.2s;
        }

        .input-box textarea {
            min-height: 55px;
            resize: vertical;
        }

        .input-box input:focus,
        .input-box select:focus,
        .input-box textarea:focus {
            border-color: #c45b83;
            box-shadow: 0 0 0 3px rgba(196, 91, 131, 0.12);
        }

        .role-note {
            margin-top: 4px;
            color: #8b6b78;
            font-size: 11px;
            line-height: 1.4;
        }

        .register-btn {
            width: 100%;
            padding: 10px;
            border: none;
            border-radius: 8px;
            background: linear-gradient(135deg, #c95c85, #9f365f);
            color: white;
            font-family: 'DM Sans', sans-serif;
            font-size: 14px;
            font-weight: 700;
            cursor: pointer;
            transition: 0.2s;
        }

        .register-btn:hover {
            transform: translateY(-1px);
            box-shadow: 0 5px 14px rgba(159, 54, 95, 0.25);
        }

        .login-link {
            margin-top: 12px;
            text-align: center;
            font-size: 12px;
            color: #806571;
        }

        .login-link a {
            color: #a43d64;
            font-weight: 700;
            text-decoration: none;
        }

        .login-link a:hover {
            text-decoration: underline;
        }

        @media (max-width: 500px) {
            body {
                padding: 10px;
            }

            .register-container {
                padding: 18px;
            }
        }
    </style>
</head>

<body>

<div class="register-container">

    <div class="brand">
        <h1>RejiBeauty</h1>
        <p>Create your salon booking account</p>
    </div>

    <?php if ($message !== '') { ?>
        <div class="message">
            <?php echo htmlspecialchars($message); ?>
        </div>
    <?php } ?>

    <form action="" method="POST">

        <div class="input-box">
            <label for="name">Full Name</label>
            <input
                type="text"
                id="name"
                name="name"
                placeholder="Enter your full name"
                value="<?php echo htmlspecialchars($_POST['name'] ?? ''); ?>"
                required
            >
        </div>

        <div class="input-box">
            <label for="email">Email Address</label>
            <input
                type="email"
                id="email"
                name="email"
                placeholder="Enter your email"
                value="<?php echo htmlspecialchars($_POST['email'] ?? ''); ?>"
                required
            >
        </div>

        <div class="input-box">
            <label for="phone_number">Phone Number</label>
            <input
                type="tel"
                id="phone_number"
                name="phone_number"
                placeholder="Enter your phone number"
                value="<?php echo htmlspecialchars($_POST['phone_number'] ?? ''); ?>"
                required
            >
        </div>

        <div class="input-box">
            <label for="address">Address</label>
            <textarea
                id="address"
                name="address"
                placeholder="Enter your address"
                required
            ><?php echo htmlspecialchars($_POST['address'] ?? ''); ?></textarea>
        </div>

        <div class="input-box">
            <label for="user_type">Register As</label>
            <select id="user_type" name="user_type" required>
                <option value="">-- Select Your Role --</option>
                <option value="client"
                    <?php echo (($_POST['user_type'] ?? '') === 'client') ? 'selected' : ''; ?>>
                    Client
                </option>
                <option value="staff"
                    <?php echo (($_POST['user_type'] ?? '') === 'staff') ? 'selected' : ''; ?>>
                    Staff
                </option>
                <option value="admin"
                    <?php echo (($_POST['user_type'] ?? '') === 'admin') ? 'selected' : ''; ?>>
                    Admin / Owner
                </option>
            </select>
            <p class="role-note">
                Only clients can register publicly. Admin and staff accounts must be created by the salon owner.
            </p>
        </div>

        <div class="input-box">
            <label for="password">Password</label>
            <input
                type="password"
                id="password"
                name="password"
                placeholder="Create a password (minimum 8 characters)"
                minlength="8"
                required
            >
        </div>

        <div class="input-box">
            <label for="confirm_password">Confirm Password</label>
            <input
                type="password"
                id="confirm_password"
                name="confirm_password"
                placeholder="Enter your password again"
                minlength="8"
                required
            >
        </div>

        <button type="submit" name="register" class="register-btn">
            Create Account
        </button>

    </form>

    <div class="login-link">
        Already have an account?
        <a href="login.php">Login here</a>
    </div>

</div>

</body>
</html>