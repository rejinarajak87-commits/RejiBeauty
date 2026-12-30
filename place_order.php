<?php
require_once 'configmenu.php';
require_once 'config.php';

// Set session lifetime before starting session
ini_set('session.gc_maxlifetime', 28800);
ini_set('session.cookie_lifetime', 28800);

session_start();

// Restore staff session from cookie if exists
if (!isset($_SESSION['staff_name']) && isset($_COOKIE['staff_login'])) {
    $_SESSION['staff_name'] = $_COOKIE['staff_login'];
}

// Redirect if neither user nor staff is logged in
if(!isset($_SESSION['user_name']) && !isset($_SESSION['staff_name'])){
    header('Location: login.php');
    exit();
}

$user_name = $_SESSION['user_name'] ?? '';
$staff_name = $_SESSION['staff_name'] ?? '';
$current_user = $staff_name ?: $user_name;

// Fetch menu items and tables
$menu_result = mysqli_query($conn2, "SELECT * FROM menu_items ORDER BY category, name");
$tables_result = mysqli_query($conn2, "SELECT * FROM tables ORDER BY table_number");

$total_bill = 0;
$order_msg = "";
$admin_message = "";

// --- Fetch Admin Message for current user's active order ---
$msg_query = mysqli_query($conn2, "
    SELECT admin_message 
    FROM orders 
    WHERE " . ($staff_name ? "staff_name" : "user_name") . " = '".mysqli_real_escape_string($conn2, $current_user)."'
    AND (payment_status IS NULL OR payment_status='Pending')
    ORDER BY order_time DESC
    LIMIT 1
");

if($msg_query && mysqli_num_rows($msg_query) > 0){
    $msg_row = mysqli_fetch_assoc($msg_query);
    $admin_message = !empty($msg_row['admin_message']) ? $msg_row['admin_message'] : "No messages from admin yet.";
} else {
    $admin_message = "No active orders at the moment.";
}

// --- PLACE ORDER LOGIC ---
if($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['place_order'])){
    $order_items = $_POST['quantity'] ?? [];
    $selected_table = $_POST['table_number'] ?? '';
    $customer_input = trim($_POST['customer_name'] ?? '');
    $order_details = [];
    $total_bill = 0;

    // Prepare order items
    foreach ($order_items as $id => $qty){
        $id = (int)$id;
        $qty = (int)$qty;
        if($qty > 0){
            $item_query = mysqli_query($conn2, "SELECT * FROM menu_items WHERE id = $id");
            $item = mysqli_fetch_assoc($item_query);
            if($item){
                $item_total = $item['price'] * $qty;
                $total_bill += $item_total;
                $order_details[] = [
                    'name' => $item['name'],
                    'quantity' => $qty,
                    'price' => $item['price'],
                    'total' => $item_total
                ];
            }
        }
    }

    // Customer name validation for staff
    if($staff_name){
        if(empty($customer_input)){
            $order_msg = "Please enter customer name.";
        } elseif (!preg_match("/^[a-zA-Z\s]+$/", $customer_input)) {
            $order_msg = "Customer name should contain only alphabets.";
        } else {
            $customer_name = mysqli_real_escape_string($conn2, $customer_input);
        }
    } else {
        $customer_name = mysqli_real_escape_string($conn2, $user_name);
    }

    // Table validation
    $table_number = ($selected_table !== '') ? (int)$selected_table : null;
    if($table_number !== null){
        $table_check = mysqli_query($conn2, "SELECT status FROM tables WHERE table_number = $table_number");
        if(!$table_check || mysqli_num_rows($table_check) == 0){
            $order_msg = "Invalid table selected.";
        }
    }

    // Place order if no errors
    if(empty($order_msg) && $total_bill > 0){
        $order_time = date('Y-m-d H:i:s');
        $staff_for_order = $staff_name ?: NULL;

        // Check for existing order on table
        $existing_order_id = null;
        if($table_number !== null){
            $check_existing = mysqli_query($conn2, "
                SELECT order_id FROM orders
                WHERE table_number = $table_number
                AND (payment_status IS NULL OR payment_status = 'Pending')
                LIMIT 1
            ");
            if($check_existing && mysqli_num_rows($check_existing) > 0){
                $existing = mysqli_fetch_assoc($check_existing);
                $existing_order_id = $existing['order_id'];
            }
        }

        if($existing_order_id){
            $order_id = $existing_order_id;
            foreach ($order_details as $detail){
                $item_name = mysqli_real_escape_string($conn2, $detail['name']);
                $check_item = mysqli_query($conn2, "
                    SELECT * FROM order_items
                    WHERE order_id = $order_id
                    AND item_name = '$item_name'
                ");
                if(mysqli_num_rows($check_item) > 0){
                    mysqli_query($conn2, "
                        UPDATE order_items
                        SET quantity = quantity + {$detail['quantity']},
                            total = total + {$detail['total']}
                        WHERE order_id = $order_id
                        AND item_name = '$item_name'
                    ");
                } else {
                    mysqli_query($conn2, "
                        INSERT INTO order_items (order_id, item_name, quantity, price, total)
                        VALUES ($order_id, '$item_name', {$detail['quantity']}, {$detail['price']}, {$detail['total']})
                    ");
                }
            }
            mysqli_query($conn2, "UPDATE orders SET total_bill = total_bill + $total_bill WHERE order_id = $order_id");
            header("Location: billing.php?order_id=$order_id");
            exit();
        }

        // Insert new order
        $stmt_order = $conn2->prepare("INSERT INTO orders (user_name, staff_name, total_bill, order_time, table_number) VALUES (?, ?, ?, ?, ?)");
        $stmt_order->bind_param("ssdsi", $customer_name, $staff_for_order, $total_bill, $order_time, $table_number);
        $stmt_order->execute();
        $order_id = $stmt_order->insert_id;
        $stmt_order->close();

        // Insert order items
        $stmt_item = $conn2->prepare("INSERT INTO order_items (order_id, item_name, quantity, price, total) VALUES (?, ?, ?, ?, ?)");
        foreach ($order_details as $detail){
            $item_name = $detail['name'];
            $stmt_item->bind_param("isidd", $order_id, $item_name, $detail['quantity'], $detail['price'], $detail['total']);
            $stmt_item->execute();
        }
        $stmt_item->close();

        // Update table status
        if($table_number !== null){
            mysqli_query($conn2, "UPDATE tables SET status= 'Occupied' WHERE table_number = $table_number");
        }

        header("Location: billing.php?order_id=$order_id");
        exit();

    } elseif($total_bill == 0){
        $order_msg = "Please select at least one item to place an order.";
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<title>Place Order</title>
<link rel="stylesheet" href="style.css">
</head>
<body>
<div class="container">
<div class="content">

<h3>Hello! <span><?php echo htmlspecialchars($user_name ?: $staff_name); ?></span></h3>
<h1>Welcome to our cafe</h1>
<a href="logout.php" class="btn">Logout</a>

<?php if($order_msg != ""): ?>
<div class="message"><?php echo $order_msg; ?></div>
<?php endif; ?>

<form class="menu-form" method="post">

<?php if ($staff_name): ?>
  <br>
  <!-- Button to open the separate page -->
<a href="view_admin_message.php" target="_blank" class="btn">View Admin Message & Order Status</a>
<h3>Customer & Table Section:</h3>
<input type="text" name="customer_name" placeholder="Enter customer name" 
value="<?php echo htmlspecialchars($_POST['customer_name'] ?? ''); ?>" required><br><br>
<label for="table_number">Select Table (optional for takeaway):</label>
<select name="table_number" id="table_number">
    <option value="">Takeaway</option>
    <?php mysqli_data_seek($tables_result, 0); ?>
    <?php while ($table = mysqli_fetch_assoc($tables_result)): ?>
        <option value="<?php echo $table['table_number']; ?>">
            Table <?php echo $table['table_number']; ?> 
            (Seats: <?php echo $table['capacity']; ?>, Status: <?php echo $table['status']; ?>)
        </option>
    <?php endwhile; ?>
</select>
<br><br>
<?php endif; ?>

<h2>Menu</h2> 
<div class="menu-grid">
<?php mysqli_data_seek($menu_result, 0); ?>
<?php while($item = mysqli_fetch_assoc($menu_result)): ?>
    <div class="menu-card">
        <img src="<?php echo htmlspecialchars($item['image']); ?>" alt="<?php echo htmlspecialchars($item['name']); ?>">
        <h3><?php echo htmlspecialchars($item['name']); ?></h3>
        <p><strong>Category:</strong> <?php echo htmlspecialchars($item['category']); ?></p>
        <p><strong>Price:</strong> <?php echo number_format($item['price'], 2); ?></p>
        <input type="number" name="quantity[<?php echo $item['id']; ?>]" min="0" value="0">
    </div>
<?php endwhile; ?>
</div>

<button type="submit" name="place_order">Place Order</button>
</form>
</div>
</div>  
</body>
</html>