<?php
/**
 * ShopVerse - includes/orders.php
 * Cart summary, checkout validation, order creation and payment finalisation.
 * RULE: every amount is recomputed on the server from the database. The browser only sends
 * product ids, quantities and the chosen state/method, never prices or fees.
 */
require_once __DIR__ . '/functions.php';
require_once __DIR__ . '/paystack.php';
require_once __DIR__ . '/flutterwave.php';
if (is_file(__DIR__ . '/mailer.php')) {          // added in Phase 6; safe to be absent until then
    require_once __DIR__ . '/mailer.php';
}

/* =====================================================================
 | 1. SUMMARY (cart page, checkout page, shipping API)
 ===================================================================== */

/**
 * Totals for the current cart. $state/$method optional (shipping/COD fee need them).
 * Returns raw numbers plus a 'fmt' array of ₦-formatted strings for JSON/UI.
 */
function cart_summary(?string $state = null, string $method = ''): array
{
    $cart  = cart_details();
    $code  = (string)($_SESSION['promo_code'] ?? '');
    $disc  = 0.0;
    if ($code !== '') {
        [$disc, $err] = promo_apply($code, $cart['subtotal']);
        if ($err) {                                   // expired or min-order no longer met
            unset($_SESSION['promo_code']);
            $code = ''; $disc = 0.0;
        }
    }

    $ship = $state ? calc_shipping($state, $cart['weight'], $cart['subtotal'], $method) : null;
    $shipFee = $ship ? (float)$ship['shipping_fee'] : 0.0;
    $codFee  = $ship ? (float)$ship['cod_fee'] : 0.0;
    $total   = max(0.0, $cart['subtotal'] - $disc + $shipFee + $codFee);

    $threshold = (float)FREE_SHIPPING_THRESHOLD;
    $toFree    = $cart['subtotal'] > $threshold ? 0.0 : $threshold - $cart['subtotal'] + 1;   // free only ABOVE threshold
    $progress  = $threshold > 0 ? min(100, round($cart['subtotal'] / $threshold * 100)) : 100;

    return [
        'cart'      => $cart,
        'count'     => $cart['count'],
        'weight'    => $cart['weight'],
        'subtotal'  => $cart['subtotal'],
        'promo'     => $code,
        'discount'  => $disc,
        'shipping'  => $ship,                         // null until a state is chosen
        'shipping_fee' => $shipFee,
        'cod_fee'   => $codFee,
        'total'     => $total,
        'to_free'   => $toFree,
        'progress'  => $progress,
        'fmt'       => [
            'subtotal' => naira($cart['subtotal']),
            'discount' => $disc > 0 ? '-' . naira($disc) : naira(0),
            'shipping' => $ship ? ($ship['is_free'] ? 'FREE' : naira($shipFee)) : 'Select state',
            'cod_fee'  => naira($codFee),
            'total'    => naira($total),
            'to_free'  => naira($toFree),
        ],
    ];
}

/* =====================================================================
 | 2. CHECKOUT VALIDATION
 ===================================================================== */

/** Returns [cleanData, errors[field => message]]. */
function checkout_validate(array $in, array $allowedStates): array
{
    $clean = [
        'full_name' => trim((string)($in['full_name'] ?? '')),
        'email'     => trim((string)($in['email'] ?? '')),
        'phone'     => preg_replace('/[\s-]/', '', trim((string)($in['phone'] ?? ''))),
        'address'   => trim((string)($in['address'] ?? '')),
        'city'      => trim((string)($in['city'] ?? '')),
        'state'     => trim((string)($in['state'] ?? '')),
        'notes'     => mb_substr(trim((string)($in['notes'] ?? '')), 0, 500),
        'method'    => (string)($in['payment_method'] ?? ''),
        'save_address' => !empty($in['save_address']),
        'terms'     => !empty($in['terms']),
    ];
    $e = [];
    if (mb_strlen($clean['full_name']) < 3 || !str_contains($clean['full_name'], ' ')) $e['full_name'] = 'Enter your first and last name.';
    if (!valid_email($clean['email']))        $e['email']   = 'Enter a valid email address.';
    if (!valid_ng_phone($clean['phone']))     $e['phone']   = 'Enter a valid Nigerian phone number, e.g. 08031234567.';
    if (mb_strlen($clean['address']) < 8)     $e['address'] = 'Enter your full delivery address (house number and street).';
    if (mb_strlen($clean['city']) < 2)        $e['city']    = 'Enter your city or town.';
    if (!in_array($clean['state'], $allowedStates, true)) $e['state'] = 'Select your state.';

    $methods = checkout_methods();
    if (!isset($methods[$clean['method']]))   $e['payment_method'] = 'Choose a payment method.';
    if (!$clean['terms'])                     $e['terms'] = 'Please accept the terms to place your order.';
    return [$clean, $e];
}

/** Payment methods offered at checkout: key => [label, description, icon]. */
function checkout_methods(): array
{
    $m = [
        'paystack'      => ['Pay online (Paystack)', 'Card, bank transfer or USSD. Secured by Paystack.', 'fa-credit-card'],
        'bank_transfer' => ['Bank transfer', 'Pay to our account; we process your order once payment is confirmed.', 'fa-building-columns'],
        'cod'           => ['Cash on delivery', COD_SURCHARGE > 0 ? 'Pay when your order arrives (+' . naira(COD_SURCHARGE) . ' handling fee).' : 'Pay when your order arrives.', 'fa-money-bill-wave'],
    ];
    if (FLUTTERWAVE_ENABLED) {
        $m['flutterwave'] = ['Pay online (Flutterwave)', 'Card, bank or mobile money via Flutterwave.', 'fa-wallet'];
    }
    return $m;
}

/* =====================================================================
 | 3. ORDER CREATION
 ===================================================================== */

/**
 * Creates the order from the CURRENT session cart. Returns [orderId|null, errorMessage|null].
 * Stock is reserved immediately for COD/bank transfer; for online payments it is deducted
 * when the payment is confirmed (order_mark_paid).
 */
function create_order(int $userId, array $ship): array
{
    $pdo     = db();
    $summary = cart_summary($ship['state'], $ship['method']);
    $cart    = $summary['cart'];

    if (!$cart['items'])                       return [null, 'Your cart is empty.'];
    if ($cart['count'] !== cart_count())       return [null, 'Some items in your cart are no longer available in the quantity you chose. Please review your cart.'];
    if ($summary['shipping'] === null)         return [null, 'We could not calculate delivery for that state.'];

    $z = $summary['shipping'];
    try {
        $pdo->beginTransaction();
        $num = generate_order_number();
        $pdo->prepare(
            'INSERT INTO orders (order_number, user_id, customer_name, customer_email, customer_phone, shipping_address, shipping_city,
                shipping_state, delivery_zone, estimated_delivery, subtotal, shipping_fee, discount, cod_fee, total, total_weight_kg,
                promo_code, payment_method, payment_status, status, notes)
             VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)'
        )->execute([
            $num, $userId, $ship['full_name'], $ship['email'], $ship['phone'], $ship['address'], $ship['city'],
            $ship['state'], $z['zone_code'], $z['estimated_days'] . ' days', $summary['subtotal'], $summary['shipping_fee'],
            $summary['discount'], $summary['cod_fee'], $summary['total'], round($summary['weight'], 2),
            $summary['promo'] !== '' ? $summary['promo'] : null, $ship['method'], 'pending', 'pending', $ship['notes'] !== '' ? $ship['notes'] : null,
        ]);
        $orderId = (int)$pdo->lastInsertId();

        $ins = $pdo->prepare('INSERT INTO order_items (order_id, product_id, product_name, product_image, size, color, quantity, unit_price, line_total) VALUES (?,?,?,?,?,?,?,?,?)');
        foreach ($cart['items'] as $it) {
            $ins->execute([$orderId, (int)$it['product']['id'], $it['product']['name'], $it['product']['image'], $it['size'], $it['color'],
                           $it['qty'], $it['unit_price'], $it['line_total']]);
        }
        $pdo->prepare('INSERT INTO order_status_history (order_id, status) VALUES (?, ?)')->execute([$orderId, 'pending']);

        if (in_array($ship['method'], ['cod', 'bank_transfer'], true)) {
            order_apply_stock($orderId);
        }
        $pdo->commit();
        return [$orderId, null];
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        error_log('create_order failed: ' . $e->getMessage());
        return [null, 'We could not place your order. Please try again.'];
    }
}

/** Deduct stock and bump sold_count for every line of an order. */
function order_apply_stock(int $orderId): void
{
    $pdo = db();
    $st = $pdo->prepare('SELECT product_id, quantity FROM order_items WHERE order_id = ? AND product_id IS NOT NULL');
    $st->execute([$orderId]);
    $upd = $pdo->prepare('UPDATE products SET stock = GREATEST(stock - ?, 0), sold_count = sold_count + ? WHERE id = ?');
    foreach ($st->fetchAll() as $row) {
        $upd->execute([(int)$row['quantity'], (int)$row['quantity'], (int)$row['product_id']]);
    }
}

/** Save the gateway reference on the order and create the pending payment row. */
function order_attach_payment(int $orderId, string $reference, string $gateway, float $total): void
{
    $pdo = db();
    $pdo->prepare('UPDATE orders SET paystack_reference = ?, payment_method = ? WHERE id = ?')->execute([$reference, $gateway, $orderId]);
    $pdo->prepare('INSERT INTO payments (order_id, reference, gateway, amount_kobo, currency, status) VALUES (?,?,?,?,?,?)')
        ->execute([$orderId, $reference, $gateway, to_kobo($total), CURRENCY, 'pending']);
}

/* =====================================================================
 | 4. LOOKUPS
 ===================================================================== */
function order_by_number(string $number): ?array
{
    $st = db()->prepare('SELECT * FROM orders WHERE order_number = ?');
    $st->execute([$number]);
    return $st->fetch() ?: null;
}

function order_by_reference(string $reference): ?array
{
    $st = db()->prepare('SELECT * FROM orders WHERE paystack_reference = ?');
    $st->execute([$reference]);
    return $st->fetch() ?: null;
}

function order_items(int $orderId): array
{
    $st = db()->prepare('SELECT * FROM order_items WHERE order_id = ? ORDER BY id');
    $st->execute([$orderId]);
    return $st->fetchAll();
}

/* =====================================================================
 | 5. PAYMENT FINALISATION (idempotent: callback AND webhook may both call it)
 ===================================================================== */

/**
 * Confirms payment for the order that owns $reference.
 * $v = result of paystack_verify() / flutterwave_verify().
 * Returns ['ok'=>bool, 'already'=>bool, 'order_id'=>?int, 'error'=>?string].
 */
function order_mark_paid(string $reference, array $v, string $source): array
{
    $pdo = db();
    try {
        $pdo->beginTransaction();
        $st = $pdo->prepare('SELECT * FROM orders WHERE paystack_reference = ? FOR UPDATE');
        $st->execute([$reference]);
        $order = $st->fetch();
        if (!$order) {
            $pdo->rollBack();
            return ['ok' => false, 'already' => false, 'order_id' => null, 'error' => 'Order not found for this payment.'];
        }
        $orderId = (int)$order['id'];

        if ($order['payment_status'] === 'success') {          // second caller: nothing to do
            $pdo->commit();
            return ['ok' => true, 'already' => true, 'order_id' => $orderId, 'error' => null];
        }

        // Never trust the redirect: amount and currency must match what we asked for.
        $expected = to_kobo($order['total']);
        if ($v['currency'] !== CURRENCY || $v['amount_kobo'] !== $expected) {
            $msg = 'Amount mismatch: expected ' . $expected . ' ' . CURRENCY . ', got ' . $v['amount_kobo'] . ' ' . $v['currency'];
            error_log("Payment $reference rejected ($source): $msg");
            $pdo->prepare("UPDATE payments SET status = 'failed', gateway_response = ?, raw_response = ? WHERE reference = ?")
                ->execute([mb_substr($msg, 0, 255), json_encode($v['raw']), $reference]);
            $pdo->commit();
            return ['ok' => false, 'already' => false, 'order_id' => $orderId, 'error' => 'Payment amount did not match your order. Please contact support.'];
        }

        $pdo->prepare("UPDATE payments SET status = 'success', gateway_response = ?, channel = ?, paid_at = ?, raw_response = ? WHERE reference = ?")
            ->execute([mb_substr($v['message'] ?: 'Successful', 0, 255), $v['channel'], $v['paid_at'] ?: date('Y-m-d H:i:s'), json_encode($v['raw']), $reference]);
        $pdo->prepare("UPDATE orders SET payment_status = 'success', status = 'processing' WHERE id = ?")->execute([$orderId]);
        $pdo->prepare('INSERT INTO order_status_history (order_id, status) VALUES (?, ?)')->execute([$orderId, 'processing']);
        order_apply_stock($orderId);
        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        error_log('order_mark_paid failed: ' . $e->getMessage());
        return ['ok' => false, 'already' => false, 'order_id' => null, 'error' => 'Could not record your payment. Please contact support with your reference: ' . $reference];
    }

    // Saved cart for this customer is no longer needed (session cart is cleared by the caller)
    if (!empty($order['user_id'])) {
        $pdo->prepare('DELETE FROM cart_items WHERE user_id = ?')->execute([(int)$order['user_id']]);
    }

    // Email must NEVER break the payment flow
    try {
        if (function_exists('send_order_confirmation_email')) {
            send_order_confirmation_email($orderId);
        }
    } catch (Throwable $e) {
        error_log('Order email failed: ' . $e->getMessage());
    }
    return ['ok' => true, 'already' => false, 'order_id' => $orderId, 'error' => null];
}

/** Payment failed or was cancelled: mark payment failed and the order "abandoned". Cart is kept. */
function order_mark_failed(string $reference, string $paymentStatus, string $message, array $raw = []): void
{
    $paymentStatus = $paymentStatus === 'failed' ? 'failed' : 'abandoned';
    $pdo = db();
    $order = order_by_reference($reference);
    if (!$order || $order['payment_status'] === 'success') return;

    $pdo->prepare('UPDATE payments SET status = ?, gateway_response = ?, raw_response = ? WHERE reference = ? AND status <> \'success\'')
        ->execute([$paymentStatus, mb_substr($message, 0, 255), json_encode($raw), $reference]);
    if ($order['status'] !== 'abandoned') {
        $pdo->prepare("UPDATE orders SET payment_status = ?, status = 'abandoned' WHERE id = ?")->execute([$paymentStatus, (int)$order['id']]);
        $pdo->prepare('INSERT INTO order_status_history (order_id, status) VALUES (?, ?)')->execute([(int)$order['id'], 'abandoned']);
    }
}
