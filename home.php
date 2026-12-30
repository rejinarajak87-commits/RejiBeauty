
<?php
session_start();

if (isset($_SESSION["user_name"])) {
    $welcome = "Welcome back, " . htmlspecialchars($_SESSION["user_name"]);
} else {
    $welcome = "Welcome to the Salon";
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Salon Booking System</title>

    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }

        body {
            font-family: Arial, sans-serif;
            background: linear-gradient(
                rgba(0, 0, 0, 0.4),
                rgba(0, 0, 0, 0.4)
            ), url('salon.jpeg') no-repeat center center/cover;
            min-height: 100vh;
            display: flex;
            justify-content: center;
            align-items: center;
            padding: 20px;
        }

        .container {
            text-align: center;
            background-color: rgba(215, 169, 169, 0.92);
            padding: 50px 40px;
            border-radius: 15px;
            box-shadow: 0 8px 20px rgba(0, 0, 0, 0.3);
            max-width: 600px;
            width: 100%;
        }

        h1 {
            font-size: 36px;
            margin-bottom: 15px;
            color: black;
        }

        p {
            color: #150608;
            font-size: 17px;
            margin-bottom: 25px;
        }

        img {
            width: 300px;
            max-width: 100%;
            margin-bottom: 25px;
            border-radius: 10px;
        }

        .btn {
            display: inline-block;
            padding: 14px 35px;
            margin: 8px;
            font-size: 17px;
            color: white;
            background: #df6c8f;
            border-radius: 8px;
            text-decoration: none;
            transition: 0.3s;
        }

        .btn:hover {
            background: #ca8198;
            transform: translateY(-2px);
        }

        @media (max-width: 600px) {
            h1 {
                font-size: 27px;
            }

            .container {
                padding: 35px 20px;
            }

            .btn {
                padding: 12px 25px;
                font-size: 16px;
            }
        }
    </style>
</head>

<body>
    <div class="container">

        <h1>Reji Beauty Salon</h1>

        <p><?php echo $welcome; ?></p>

        <img src="Beautysalon.png" alt="RejiBeauty">

        <p>Book your favorite salon services easily and conveniently.</p>

        <a href="login.php" class="btn">Login</a>
        <a href="Register.php" class="btn">Register</a>

    </div>
</body>
</html>
