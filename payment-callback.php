<?php
/**
 * ShopVerse - payment-callback.php
 * The gateway sends the customer back here after payment. We NEVER trust the redirect:
 * the transaction is verified server-to-server with the secret key, and the amount/currency
 * must match the order before it is marked paid.
 *
 *  Paystack    : ?reference=SV_...&trxref=SV_...     (or ?cancelled=1&reference=...)
 *  Flutterwave : ?gateway=flutterwave&status=...&tx_ref=...&transaction_id=...
 */
require_once __DIR__ . '/includes/orders.php';

$gateway = ($_GET['gateway'] ?? '') === 'flutterwave' ? 'flutterwave' : 'paystack';
$cancelled = !empty($_GET['cancelled']) || (($_GET['status'] ?? '') === 'cancelled');

if ($gateway === 'paystack') {
    $ref = trim((string)($_GET['reference'] ?? ($_GET['trxref'] ?? '')));
} else {
    $ref = trim((string)($_GET['tx_ref'] ?? ''));
}
if ($ref === '' || !preg_match('/^[A-Za-z0-9_.=-]{6,100}$/', $ref)) {
    flash_set('error', 'Missing payment reference.');
    redirect('cart.php');
}

$order = order_by_reference($ref);
if (!$order) {
    flash_set('error', 'We could not find an order for that payment.');
    redirect('cart.php');
}

// Verify with the gateway (server-side)
if ($gateway === 'paystack') {
    $v = paystack_verify($ref);
} else {
    $tid = trim((string)($_GET['transaction_id'] ?? ''));
    $v = ($tid !== '' && !$cancelled) ? flutterwave_verify($tid)
        : ['ok' => true, 'success' => false, 'status' => 'cancelled', 'message' => 'Payment cancelled', 'raw' => [], 'reference' => $ref];
    if ($v['ok'] && $v['success'] && $v['reference'] !== $ref) {      // transaction id belongs to a different order
        $v['success'] = false; $v['status'] = 'failed'; $v['message'] = 'Reference mismatch';
    }
}

// Does the logged-in customer own this order? (decides where we can send them)
$owner = is_logged_in() && (int)$order['user_id'] === current_user_id();
$confirmUrl = 'order-confirmation.php?order=' . urlencode($order['order_number']);

if (!$v['ok']) {
    // Could not reach the gateway. Do NOT mark failed: money may have moved. Webhook will confirm.
    flash_set('warning', 'We could not confirm your payment right now. If you were charged, do not pay again. We will confirm it automatically, or you can check again in a moment.');
    redirect($owner ? $confirmUrl : 'login.php');
}

if ($v['success']) {
    $r = order_mark_paid($ref, $v, 'callback');
    if ($r['ok']) {
        if ($owner) {
            cart_clear();
            unset($_SESSION['promo_code']);
            flash_set('success', 'Payment received. Thank you for your order!');
            redirect($confirmUrl);
        }
        flash_set('success', 'Payment received. Log in to view your order.');
        redirect('login.php');
    }
    flash_set('error', $r['error'] ?: 'We could not complete your order.');
    redirect($owner ? $confirmUrl : 'login.php');
}

// Not successful
$failedStates = ['failed', 'abandoned', 'reversed', 'cancelled', 'declined'];
if ($cancelled || in_array($v['status'], $failedStates, true)) {
    order_mark_failed($ref, $v['status'] === 'failed' ? 'failed' : 'abandoned', $v['message'] ?: 'Payment not completed', $v['raw']);
    flash_set('error', 'Your payment was not completed' . ($v['message'] ? ' (' . $v['message'] . ')' : '') . '. Your cart is still saved. Please try again.');
    redirect($owner ? 'checkout.php' : 'login.php');
}

// Still processing (e.g. bank transfer / USSD awaiting confirmation)
flash_set('info', 'Your payment is still being processed. We will confirm it as soon as it clears.');
redirect($owner ? $confirmUrl : 'login.php');
