<?php
require_once 'configmenu.php';
session_start();
date_default_timezone_set('Asia/Kathmandu');

/* ---------- VALIDATE ORDER ---------- */
if (!isset($_GET['order_id'])) {
    die("No order selected.");
}
$order_id = (int) $_GET['order_id'];

/* ---------- FETCH ORDER ---------- */
$order_query = "SELECT * FROM orders WHERE order_id = $order_id";
$order_result = mysqli_query($conn2, $order_query);

if (!$order_result || mysqli_num_rows($order_result) === 0) {
    die("Order not found.");
}
$order = mysqli_fetch_assoc($order_result);

/* ---------- FORMAT ORDER TIME ---------- */
if (!empty($order['order_time'])) {
    $order_time_obj = new DateTime($order['order_time']);
    $formatted_order_time = $order_time_obj->format('d M Y, h:i:s A');
} else {
    $formatted_order_time = "Not available";
}

/* ---------- FETCH ITEMS ---------- */
$item_query = "SELECT * FROM order_items WHERE order_id = $order_id";
$item_result = mysqli_query($conn2, $item_query);

$items = [];
$total_bill = 0;
while ($row = mysqli_fetch_assoc($item_result)) {
    $items[] = $row;
    $total_bill += $row['total'];
}

/* ---------- FETCH TABLE INFO ---------- */
$table_label = "Takeaway";
if(!empty($order['table_number']) && $order['table_number'] != 0){
    $table_number = (int)$order['table_number'];
    $table_label = "Table " . $table_number;
    $table_query = mysqli_query($conn2, "SELECT table_number, capacity FROM tables WHERE table_number = $table_number");
   
    if($table_query && mysqli_num_rows($table_query) > 0){
        $table_info = mysqli_fetch_assoc($table_query);
        $table_label = "Table " . $table_info['table_number'] . " (Seats: " . $table_info['capacity'] . ")";
    }
}
?>
<!DOCTYPE html>
<html>
<head>
<meta charset="UTF-8">
<title>Print Bill #<?= $order_id ?></title>
<style>
    body {
        font-family: Arial, sans-serif;
        padding: 20px;
        background: #fff;
    }
    h2 {
        text-align: center;
        margin-bottom: 20px;
    }
    p {
        margin: 5px 0;
    }
    table {
        width: 100%;
        border-collapse: collapse;
        margin-top: 20px;
        border: 1px solid #000;
    }
    th, td {
        border: 1px solid #000;
        padding: 8px;
        text-align: center;
    }
    .total-row td {
        font-weight: bold;
    }
    /* Hide buttons when printing */
    @media print {
        .no-print {
            display: none !important;
        }
    }
    .no-print {
        text-align: center;
        margin-top: 20px;
    }
    button {
        background: #333;
        color: #fff;
        padding: 10px 20px;
        font-size: 16px;
        cursor: pointer;
        border: none;
        border-radius: 4px;
        margin: 5px;
    }
    button:hover {
        background: #555;
    }
</style>
</head>
<body>

<div style="max-width: 600px; margin: 0 auto; border: 1px solid #eee; padding: 20px;">
    <h2>Order Bill</h2>
    <p><b>Order ID:</b> <?= $order['order_id'] ?></p>
    <p><b>User:</b> <?= htmlspecialchars($order['user_name']) ?></p>
    <p><b>Table:</b> <?= htmlspecialchars($table_label) ?></p>
    <p><b>Order Time:</b> <?= $formatted_order_time ?></p>
    <p><b>Payment Method:</b> <?= htmlspecialchars($order['payment_method'] ?? 'Not specified') ?></p>

    <table>
        <thead>
            <tr>
                <th>Item</th>
                <th>Qty</th>
                <th>Price</th>
                <th>Total</th>
            </tr>
        </thead>
        <tbody>
            <?php foreach($items as $item): ?>
            <tr>
                <td><?= htmlspecialchars($item['item_name']) ?></td>
                <td><?= $item['quantity'] ?></td>
                <td><?= number_format($item['price'], 2) ?></td>
                <td><?= number_format($item['total'], 2) ?></td>
            </tr>
            <?php endforeach; ?>
            <tr class="total-row">
                <td colspan="3" style="text-align:right; padding-right:15px;">Total Bill</td>
                <td><?= number_format($total_bill, 2) ?></td>
            </tr>
        </tbody>
    </table>
</div>

<div class="no-print">
    <button onclick="window.print()">Print Again</button>
    <button onclick="window.close()">Close</button>
</div>

<script>
// Automatically open print dialog on load
window.onload = function() {
    window.print();
};
</script>

</body>
</html>
