<?php
/*=============================================================
 *  KHALTI ePAYMENT V2 — INITIATE PAYMENT
 *  
 *  Called from billing.php when user selects Khalti.
 *  Makes a server-side POST to Khalti API, then redirects
 *  the user to Khalti's payment portal.
 *=============================================================*/

require_once 'configmenu.php';
require_once 'khalti_config.php';
session_start();

/* ---------- VALIDATE REQUEST ---------- */
if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !isset($_POST['order_id'])) {
    die("Invalid request.");
}

$order_id = (int) $_POST['order_id'];

/* ---------- FETCH ORDER FROM DB ---------- */
$order_query = mysqli_query($conn2, "SELECT * FROM orders WHERE order_id = $order_id");
if (!$order_query || mysqli_num_rows($order_query) === 0) {
    die("Order not found.");
}
$order = mysqli_fetch_assoc($order_query);
$total_bill = (float) $order['total_bill'];

if ($total_bill <= 0) {
    die("Invalid order amount.");
}

/* ---------- PREPARE KHALTI PAYLOAD ---------- */
$amount_in_paisa = (int)($total_bill * 100);

$return_url = KHALTI_WEBSITE_URL . '/payment_success.php';
$purchase_order_id = 'ORDER-' . $order_id;
$purchase_order_name = 'Cafe Order #' . $order_id;
$customer_name = $order['user_name'] ?? 'Customer';

$payload = json_encode([
    'return_url'          => $return_url,
    'website_url'         => KHALTI_WEBSITE_URL,
    'amount'              => $amount_in_paisa,
    'purchase_order_id'   => $purchase_order_id,
    'purchase_order_name' => $purchase_order_name,
    'customer_info'       => [
        'name' => $customer_name,
    ]
]);

/* ---------- CALL KHALTI API ---------- */
$url = KHALTI_BASE_URL . '/epayment/initiate/';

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
$curl_error = curl_error($ch);
curl_close($ch);

/* ---------- HANDLE RESPONSE ---------- */
if ($curl_error) {
    die("Connection error: " . htmlspecialchars($curl_error));
}

$result = json_decode($response, true);

if ($http_code !== 200 || !isset($result['pidx']) || !isset($result['payment_url'])) {
    // Show error details for debugging
    $error_msg = $result['detail'] ?? $result['message'] ?? $response;
    die("Khalti Error: " . htmlspecialchars($error_msg));
}

/* ---------- STORE pidx IN DATABASE ---------- */
$pidx = mysqli_real_escape_string($conn2, $result['pidx']);
mysqli_query($conn2, "
    UPDATE orders 
    SET payment_method = 'Khalti', 
        payment_status = 'Initiated',
        khalti_pidx = '$pidx'
    WHERE order_id = $order_id
");

/* ---------- REDIRECT TO KHALTI ---------- */
header('Location: ' . $result['payment_url']);
exit;
