<?php
/*=============================================================
 *  KHALTI ePAYMENT V2 — PAYMENT SUCCESS CALLBACK
 *  
 *  Khalti redirects users here after payment with GET params:
 *    pidx, status, transaction_id, amount, purchase_order_id, etc.
 *  
 *  We verify the payment server-side using the Lookup API
 *  before marking the order as paid.
 *=============================================================*/

require_once 'configmenu.php';
require_once 'khalti_config.php';
session_start();

/* ---------- GET CALLBACK PARAMS ---------- */
$pidx              = $_GET['pidx']              ?? '';
$status            = $_GET['status']            ?? '';
$transaction_id    = $_GET['transaction_id']    ?? '';
$amount            = $_GET['amount']            ?? 0;
$purchase_order_id = $_GET['purchase_order_id'] ?? '';

/* ---------- BASIC VALIDATION ---------- */
if (empty($pidx)) {
    header('Location: payment_failed.php?reason=missing_pidx');
    exit;
}

// If user cancelled or status not Completed, redirect to failed
if ($status === 'User canceled') {
    header('Location: payment_failed.php?reason=cancelled');
    exit;
}

/* ---------- EXTRACT ORDER ID ---------- */
// purchase_order_id format: "ORDER-123"
$order_id = 0;
if (preg_match('/ORDER-(\d+)/', $purchase_order_id, $matches)) {
    $order_id = (int) $matches[1];
}

// Fallback: lookup order by pidx in database
if ($order_id === 0) {
    $pidx_escaped = mysqli_real_escape_string($conn2, $pidx);
    $lookup_result = mysqli_query($conn2, "SELECT order_id FROM orders WHERE khalti_pidx = '$pidx_escaped' LIMIT 1");
    if ($lookup_result && mysqli_num_rows($lookup_result) > 0) {
        $row = mysqli_fetch_assoc($lookup_result);
        $order_id = (int) $row['order_id'];
    }
}

if ($order_id === 0) {
    header('Location: payment_failed.php?reason=order_not_found');
    exit;
}

/* ---------- SERVER-SIDE VERIFICATION (LOOKUP API) ---------- */
$verified = false;
$lookup_status = '';

$url = KHALTI_BASE_URL . '/epayment/lookup/';
$payload = json_encode(['pidx' => $pidx]);

$ch = curl_init();
curl_setopt_array($ch, [
    CURLOPT_URL            => $url,
    CURLOPT_POST           => true,
    CURLOPT_POSTFIELDS     => $payload,
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_HTTPHEADER     => [
        'Authorization: Key ' . KHALTI_SECRET_KEY,
        'Content-Type: application/json',
    ],
]);

$response = curl_exec($ch);
$http_code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
curl_close($ch);

$result = json_decode($response, true);

if ($http_code === 200 && isset($result['status'])) {
    $lookup_status = $result['status'];
    if ($lookup_status === 'Completed') {
        $verified = true;
    }
}

/* ---------- UPDATE DATABASE ---------- */
if ($verified) {
    $txn_id = mysqli_real_escape_string($conn2, $result['transaction_id'] ?? $transaction_id);
    mysqli_query($conn2, "
        UPDATE orders 
        SET payment_status = 'Paid', 
            payment_method = 'Khalti',
            transaction_id = '$txn_id'
        WHERE order_id = $order_id
    ");

    // Free the table if applicable
    $order_result = mysqli_query($conn2, "SELECT table_number FROM orders WHERE order_id = $order_id");
    if ($order_result) {
        $order_data = mysqli_fetch_assoc($order_result);
        if (!empty($order_data['table_number']) && $order_data['table_number'] != 0) {
            $table_num = (int) $order_data['table_number'];
            mysqli_query($conn2, "UPDATE tables SET status = 'Available' WHERE table_number = $table_num");
        }
    }
} else {
    // Payment not verified — redirect to failed
    header('Location: payment_failed.php?reason=verification_failed&order_id=' . $order_id);
    exit;
}

/* ---------- FETCH ORDER DETAILS FOR DISPLAY ---------- */
$order_query = mysqli_query($conn2, "SELECT * FROM orders WHERE order_id = $order_id");
$order = mysqli_fetch_assoc($order_query);

$item_query = mysqli_query($conn2, "SELECT * FROM order_items WHERE order_id = $order_id");
$items = [];
$total = 0;
while ($row = mysqli_fetch_assoc($item_query)) {
    $items[] = $row;
    $total += $row['total'];
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<title>Payment Successful</title>
<style>
* { margin: 0; padding: 0; box-sizing: border-box; }
body {
    font-family: 'Segoe UI', Arial, sans-serif;
    background: linear-gradient(135deg, #e8f5e9 0%, #c8e6c9 100%);
    min-height: 100vh;
    display: flex;
    justify-content: center;
    align-items: center;
    padding: 20px;
}
.success-card {
    background: #fff;
    border-radius: 16px;
    box-shadow: 0 8px 32px rgba(0,0,0,0.1);
    padding: 40px;
    max-width: 500px;
    width: 100%;
    text-align: center;
}
.checkmark {
    width: 80px;
    height: 80px;
    background: #4caf50;
    border-radius: 50%;
    display: flex;
    align-items: center;
    justify-content: center;
    margin: 0 auto 20px;
    animation: pop 0.4s ease;
}
@keyframes pop {
    0% { transform: scale(0); }
    80% { transform: scale(1.1); }
    100% { transform: scale(1); }
}
.checkmark svg { width: 40px; height: 40px; fill: #fff; }
h1 { color: #2e7d32; font-size: 24px; margin-bottom: 8px; }
.subtitle { color: #666; margin-bottom: 24px; }
.details {
    background: #f9f9f9;
    border-radius: 10px;
    padding: 16px;
    text-align: left;
    margin-bottom: 24px;
}
.details .row {
    display: flex;
    justify-content: space-between;
    padding: 6px 0;
    border-bottom: 1px solid #eee;
}
.details .row:last-child { border: none; }
.details .label { color: #888; font-size: 14px; }
.details .value { color: #333; font-weight: 600; font-size: 14px; }
.total-row { background: #e8f5e9; border-radius: 8px; padding: 10px 12px; margin-top: 8px; }
.total-row .value { color: #2e7d32; font-size: 16px; }
.btn {
    display: inline-block;
    background: #4caf50;
    color: #fff;
    padding: 12px 28px;
    border-radius: 8px;
    text-decoration: none;
    font-weight: 600;
    transition: background 0.2s;
}
.btn:hover { background: #388e3c; }
.txn-id { color: #999; font-size: 12px; margin-top: 16px; }
</style>
</head>
<body>

<div class="success-card">
    <div class="checkmark">
        <svg viewBox="0 0 24 24"><path d="M9 16.17L4.83 12l-1.42 1.41L9 19 21 7l-1.41-1.41z"/></svg>
    </div>
    
    <h1>Payment Successful!</h1>
    <p class="subtitle">Your Khalti payment has been verified</p>
    
    <div class="details">
        <div class="row">
            <span class="label">Order ID</span>
            <span class="value">#<?= $order_id ?></span>
        </div>
        <div class="row">
            <span class="label">Customer</span>
            <span class="value"><?= htmlspecialchars($order['user_name'] ?? '') ?></span>
        </div>
        <div class="row">
            <span class="label">Payment Method</span>
            <span class="value">Khalti</span>
        </div>
        <?php foreach ($items as $item): ?>
        <div class="row">
            <span class="label"><?= htmlspecialchars($item['item_name']) ?> × <?= $item['quantity'] ?></span>
            <span class="value">Rs. <?= number_format($item['total'], 2) ?></span>
        </div>
        <?php endforeach; ?>
        <div class="row total-row">
            <span class="label" style="font-weight:600;color:#333;">Total Paid</span>
            <span class="value">Rs. <?= number_format($total, 2) ?></span>
        </div>
    </div>
    
    <a href="print_bill.php?order_id=<?= $order_id ?>" target="_blank" class="btn" style="background:#2196F3; margin-right:10px;">Print Bill</a>
    <a href="place_order.php" class="btn">← Back to Orders</a>
    
    <?php if (!empty($transaction_id)): ?>
    <p class="txn-id">Transaction ID: <?= htmlspecialchars($transaction_id) ?></p>
    <?php endif; ?>
</div>

</body>
</html>