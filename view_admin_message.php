<?php
require_once 'configmenu.php';
require_once 'config.php';
session_start();

// Restrict access to staff only
if(!isset($_SESSION['staff_name'])){
    echo "<h2>Access Denied</h2>";
    echo "<p>Only staff can view admin messages. Please <a href='login.php'>login</a> as staff.</p>";
    exit();
}

$staff_name = $_SESSION['staff_name'];

// Get table number from GET
$table_number = isset($_GET['table_number']) ? (int)$_GET['table_number'] : null;

?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<title>Admin Messages</title>
<link rel="stylesheet" href="style.css">
<style>
body { font-family: Arial, sans-serif; background: #f5f5f5; padding: 20px; }
.container { max-width: 600px; margin: auto; background: #fff; padding: 20px; border-radius: 10px; box-shadow: 0 0 10px rgba(0,0,0,0.1); }
.admin-message, .order-status { background: #f0f0f0; padding: 15px; margin-bottom: 15px; border-radius: 8px; }
.admin-message p { margin: 5px 0; }
.btn { display: inline-block; padding: 10px 20px; background: #3498db; color: #fff; text-decoration: none; border-radius: 5px; margin-top: 10px; }
.btn:hover { background: #2980b9; }
select { padding: 10px; font-size: 16px; border-radius: 5px; margin-right: 10px; }
form { margin-bottom: 20px; }
</style>
</head>
<body>
<div class="container">
<h2>Admin Messages</h2>

<?php
// If table number not provided, show dropdown to select table
if(!$table_number){
    // Fetch active tables with pending orders
    $tables_query = $conn2->query("
        SELECT DISTINCT table_number 
        FROM orders 
        WHERE payment_status IS NULL OR payment_status='Pending'
        ORDER BY table_number ASC
    ");

    if($tables_query->num_rows > 0){
        echo "<form method='GET'>";
        echo "<label>Select Table: </label>";
        echo "<select name='table_number'>";
        while($row = $tables_query->fetch_assoc()){
            echo "<option value='".$row['table_number']."'>Table ".$row['table_number']."</option>";
        }
        echo "</select>";
        echo "<input type='submit' class='btn' value='View Messages'>";
        echo "</form>";
    } else {
        echo "<p>No active orders at the moment.</p>";
    }
    exit(); // Stop here until a table is selected
}

// Fetch all admin messages for the selected table
$stmt = $conn2->prepare("
    SELECT admin_message, order_status, order_time 
    FROM orders 
    WHERE table_number = ? 
    ORDER BY order_time DESC
");
$stmt->bind_param("i", $table_number);
$stmt->execute();
$result = $stmt->get_result();

// Determine latest order status
$order_status = 'No active orders';
$messages = [];
if($result->num_rows > 0){
    while($row = $result->fetch_assoc()){
        $msg = trim($row['admin_message']) ?: 'No message from admin.';
        $messages[] = [
            'message' => $msg,
            'time' => $row['order_time']
        ];
    }
    // Latest order status from first row (most recent)
    $latest = reset($messages);
    $order_status = $row['order_status'] ?: 'Pending';
}
?>

<div class="order-status">
    <h3>Current Order Status - Table <?php echo $table_number; ?>:</h3>
    <p><?php echo htmlspecialchars($order_status); ?></p>
</div>

<h3>Messages from Admin:</h3>
<?php
if(!empty($messages)){
    foreach($messages as $msg){
        echo "<div class='admin-message'>
                <p><strong>{$msg['time']}:</strong> ".htmlspecialchars($msg['message'])."</p>
              </div>";
    }
} else {
    echo "<div class='admin-message'><p>No messages from admin.</p></div>";
}
?>

<a href="place_order.php" class="btn">Back to Order Page</a>
</div>
</body>
</html>