<?php
/*=============================================================
 *  KHALTI ePAYMENT V2 — PAYMENT FAILED / CANCELLED
 *=============================================================*/
session_start();

$reason = $_GET['reason'] ?? 'unknown';
$order_id = $_GET['order_id'] ?? '';

$messages = [
    'cancelled'           => 'You cancelled the payment.',
    'verification_failed' => 'Payment could not be verified. Please try again.',
    'missing_pidx'        => 'Invalid payment response received.',
    'order_not_found'     => 'Could not find the associated order.',
    'unknown'             => 'Something went wrong with the payment.',
];

$message = $messages[$reason] ?? $messages['unknown'];
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<title>Payment Failed</title>
<style>
* { margin: 0; padding: 0; box-sizing: border-box; }
body {
    font-family: 'Segoe UI', Arial, sans-serif;
    background: linear-gradient(135deg, #ffebee 0%, #ffcdd2 100%);
    min-height: 100vh;
    display: flex;
    justify-content: center;
    align-items: center;
    padding: 20px;
}
.fail-card {
    background: #fff;
    border-radius: 16px;
    box-shadow: 0 8px 32px rgba(0,0,0,0.1);
    padding: 40px;
    max-width: 440px;
    width: 100%;
    text-align: center;
}
.error-icon {
    width: 80px;
    height: 80px;
    background: #ef5350;
    border-radius: 50%;
    display: flex;
    align-items: center;
    justify-content: center;
    margin: 0 auto 20px;
    animation: shake 0.5s ease;
}
@keyframes shake {
    0%, 100% { transform: translateX(0); }
    20%, 60% { transform: translateX(-6px); }
    40%, 80% { transform: translateX(6px); }
}
.error-icon svg { width: 40px; height: 40px; fill: #fff; }
h1 { color: #c62828; font-size: 24px; margin-bottom: 12px; }
.message { color: #666; margin-bottom: 28px; line-height: 1.5; }
.btn {
    display: inline-block;
    padding: 12px 28px;
    border-radius: 8px;
    text-decoration: none;
    font-weight: 600;
    transition: background 0.2s;
    margin: 0 6px;
}
.btn-primary { background: #ef5350; color: #fff; }
.btn-primary:hover { background: #c62828; }
.btn-secondary { background: #e0e0e0; color: #333; }
.btn-secondary:hover { background: #bdbdbd; }
</style>
</head>
<body>

<div class="fail-card">
    <div class="error-icon">
        <svg viewBox="0 0 24 24"><path d="M19 6.41L17.59 5 12 10.59 6.41 5 5 6.41 10.59 12 5 17.59 6.41 19 12 13.41 17.59 19 19 17.59 13.41 12z"/></svg>
    </div>
    
    <h1>Payment Failed</h1>
    <p class="message"><?= htmlspecialchars($message) ?></p>
    
    <?php if ($order_id): ?>
        <a href="billing.php?order_id=<?= (int)$order_id ?>" class="btn btn-primary">Try Again</a>
    <?php endif; ?>
    <a href="place_order.php" class="btn btn-secondary">← Back to Orders</a>
</div>

</body>
</html>