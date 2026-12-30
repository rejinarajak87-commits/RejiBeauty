
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>RejiBeauty Salon</title>

    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }

        body {
            font-family: Arial, sans-serif;
            background: #fff0f5;
            min-height: 100vh;
            display: flex;
            justify-content: center;
            align-items: center;
            padding: 20px;
        }

        .container {
            background: white;
            text-align: center;
            padding: 35px;
            border-radius: 15px;
            box-shadow: 0 5px 20px rgba(120, 50, 80, 0.2);
            max-width: 650px;
            width: 100%;
        }

        h1 {
            color: #a23b5a;
            margin-bottom: 15px;
        }

        p {
            color: #555;
            margin: 15px 0;
        }

        .salon-image {
            display: block;
            width: 100%;
            max-width: 550px;
            height: auto;
            margin: 20px auto;
            border-radius: 12px;
        }

        .btn {
            display: inline-block;
            background: #a23b5a;
            color: white;
            padding: 12px 28px;
            margin: 8px;
            text-decoration: none;
            border-radius: 7px;
        }

        .btn:hover {
            background: #7d2944;
        }
    </style>
</head>

<body>
    <div class="container">
        <h1>Reji Beauty Salon</h1>
        <h2>Welcome to RejiBeauty</h2>

        <p>Book your favorite salon services easily and conveniently.</p>

        <img
            src="Beautysalon.png"
            alt="RejiBeauty Salon"
            class="salon-image"
        >

        <a href="login.php" class="btn">Login</a>
        <a href="Register.php" class="btn">Register</a>
    </div>
</body>
</html>
