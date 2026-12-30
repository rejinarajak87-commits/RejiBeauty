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

/* ---------- CASH PAYMENT ---------- */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['payment'])) {
    if ($_POST['payment'] === 'Cash') {
        mysqli_query($conn2, "
            UPDATE orders 
            SET payment_method='Cash', payment_status='Paid'
            WHERE order_id = $order_id
        ");
        echo "<script>
            alert('Cash payment recorded as Paid.');
            window.location.href='place_order.php';
        </script>";
        exit;
    }
}
?>
<!DOCTYPE html>
<html>
<head>
<meta charset="UTF-8">
<title>Billing</title>
<style>
body{
    font-family:Arial;
    background:#e5d0d0;
    padding:20px
}
table{
    width:100%;
    border-collapse:collapse;
    margin-top:20px;
    background:#b87e7e
}
th,td{
    border:1px solid #000;
    padding:10px;
    text-align:center
}
.payment-section{
    margin-top:30px;
    background:#b97474;
    padding:20px;
    border-radius:10px;
    text-align:center
}
.payment-options{
    display:flex;
    justify-content:center;
    gap:30px
}
.payment-option{
    cursor:pointer;
    border:2px solid transparent;
    border-radius:10px;
    padding:10px;
    transition: border-color 0.2s, box-shadow 0.2s;
}
.payment-option.selected{
    border-color:brown;
    box-shadow:0 0 10px palevioletred
}
.btn{
    background:brown;
    color:#fff;
    padding:10px 18px;
    border:none;
    cursor:pointer;
    border-radius: 4px;
    font-size: 14px;
}
.btn:hover{
    background: #6b1a1a;
}
.payment-option img{
    width:120px
}
</style>
</head>
<body>

<h2>Order Bill</h2>
<p><b>Order ID:</b> <?= $order['order_id'] ?></p>
<p><b>User:</b> <?= htmlspecialchars($order['user_name']) ?></p>
<p><b>Table:</b> <?= htmlspecialchars($table_label) ?></p>
<p><b>Order Time:</b> <?= $formatted_order_time ?></p>
<p><b>Payment Method:</b> <?= htmlspecialchars($order['payment_method'] ?? 'Not specified') ?></p>

<table>
<tr><th>Item</th><th>Qty</th><th>Price</th><th>Total</th></tr>
<?php foreach($items as $item): ?>
<tr>
<td><?= htmlspecialchars($item['item_name']) ?></td>
<td><?= $item['quantity'] ?></td>
<td><?= number_format($item['price'],2) ?></td>
<td><?= number_format($item['total'],2) ?></td>
</tr>
<?php endforeach; ?>
<tr>
<td colspan="3"><b>Total Bill</b></td>
<td><b><?= number_format($total_bill,2) ?></b></td>
</tr>
</table>

<!-- PRINT & BACK BUTTONS -->
<br>
<button class="btn" onclick="window.print()">Print Bill</button>
<button class="btn" onclick="window.location.href='place_order.php'">← Back</button>

<!-- PAYMENT SECTION -->
<?php if(empty($order['payment_status']) || $order['payment_status'] != 'Paid'): ?>
<div class="payment-section">
<h3 style="margin-bottom:15px; color:#fff;">Select Payment Method</h3>

<div class="payment-options">
    <div class="payment-option" data-method="Khalti" id="opt-khalti">
        <img src="khalti.png">
        <p style="margin-top:5px; font-weight:bold;">Khalti</p>
    </div>
    <div class="payment-option" data-method="Cash" id="opt-cash">
        <img src="cash.jpeg">
        <p style="margin-top:5px; font-weight:bold;">Cash</p>
    </div>
</div>

<!-- Hidden forms for each payment method -->
<!-- Khalti: POST to khalti_initiate.php -->
<form id="khaltiForm" method="POST" action="khalti_initiate.php" style="display:none;">
    <input type="hidden" name="order_id" value="<?= $order_id ?>">
</form>

<!-- Cash: POST to this page -->
<form id="cashForm" method="POST" action="">
    <input type="hidden" name="payment" value="Cash">
</form>

<br>
<button type="button" class="btn" id="payBtn" style="font-size:16px; padding:12px 30px;">
    Proceed to Pay
</button>
</div>
<?php endif; ?>

<script>
const options = document.querySelectorAll('.payment-option');
let selectedMethod = '';

/* ---------- SELECT PAYMENT ---------- */
options.forEach(o => {
    o.onclick = () => {
        options.forEach(x => x.classList.remove('selected'));
        o.classList.add('selected');
        selectedMethod = o.dataset.method;
    }
});

/* ---------- PAY BUTTON ---------- */
document.getElementById('payBtn').addEventListener('click', function(){
    if (!selectedMethod) {
        alert('Please select a payment method first.');
        return;
    }
    
    if (selectedMethod === 'Khalti') {
        // Submit to khalti_initiate.php → redirects to Khalti portal
        document.getElementById('khaltiForm').submit();
    } else if (selectedMethod === 'Cash') {
        // Submit cash payment to this page
        document.getElementById('cashForm').submit();
    }
});
</script>

</body>
</html>