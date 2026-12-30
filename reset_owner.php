```php
<?php
require_once 'config.php';

$email = 'owner@rejibeauty.com';
$name = 'Salon Owner';
$password = 'Owner@123';
$hash = password_hash($password, PASSWORD_DEFAULT);

// Check whether the owner account exists
$stmt = mysqli_prepare(
    $conn,
    "SELECT id FROM user_form WHERE email = ? LIMIT 1"
);

mysqli_stmt_bind_param($stmt, "s", $email);
mysqli_stmt_execute($stmt);

$result = mysqli_stmt_get_result($stmt);
$owner = mysqli_fetch_assoc($result);
mysqli_stmt_close($stmt);

if ($owner) {
    // Reset the existing account
    $stmt = mysqli_prepare(
        $conn,
        "UPDATE user_form
         SET password = ?, user_type = 'admin'
         WHERE email = ?"
    );

    mysqli_stmt_bind_param($stmt, "ss", $hash, $email);
} else {
    // Create the first owner account
    $stmt = mysqli_prepare(
        $conn,
        "INSERT INTO user_form (name, email, password, user_type)
         VALUES (?, ?, ?, 'admin')"
    );

    mysqli_stmt_bind_param($stmt, "sss", $name, $email, $hash);
}

if (mysqli_stmt_execute($stmt)) {
    echo "Owner account created or reset successfully.";
    echo "<br>Email: owner@rejibeauty.com";
    echo "<br>Password: Owner@123";
} else {
    echo "Database error: " .
         htmlspecialchars(mysqli_stmt_error($stmt));
}

mysqli_stmt_close($stmt);
?>
```