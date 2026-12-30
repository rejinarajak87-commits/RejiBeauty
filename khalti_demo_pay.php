<?php
require_once 'configmenu.php';
session_start();

if (!isset($_POST['order_id'])) {
    die("Invalid request");
}

$order_id = (int)$_POST['order_id'];

/* Mark order as PAID (demo) */
mysqli_query($conn2, "
    UPDATE orders 
    SET payment_status='Paid', payment_method='Khalti'
    WHERE order_id=$order_id
");

/* Redirect to receipt */
header("Location: receipt.php?order_id=$order_id");
exit;
