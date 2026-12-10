<?php
/**
 * ShopVerse - checkout.php
 * Flow: 1 Shipping address -> 2 Payment method -> 3 Review -> Place order.
 * Online payment: order saved as "pending" -> Paystack initialize -> redirect -> payment-callback.php verifies.
 * COD / bank transfer: order saved, cart cleared, confirmation page.
 */
require_once __DIR__ . '/includes/orders.php';

require_login();                                   // orders are tied to an account so they can be tracked
$user = current_user();

$cart = cart_details();
if (!$cart['items']) {
    flash_set('info', 'Your cart is empty.');
    redirect('cart.php');
}

$pdo     = db();
$states  = get_all_states();
$methods = checkout_methods();
$errors  = [];

// Saved addresses (default first)
$st = $pdo->prepare('SELECT * FROM addresses WHERE user_id = ? ORDER BY is_default DESC, id DESC');
$st->execute([$user['id']]);
$addresses = $st->fetchAll();
$def = $addresses[0] ?? null;

$old = [
    'full_name' => $def['full_name'] ?? trim($user['first_name'] . ' ' . $user['last_name']),
    'email'     => $user['email'],
    'phone'     => $def['phone'] ?? ($user['phone'] ?? ''),
    'address'   => $def['address_line'] ?? '',
    'city'      => $def['city'] ?? '',
    'state'     => $_SESSION['ship_state'] ?? ($def['state'] ?? ''),
    'notes'     => '',
    'method'    => (string)($_SESSION['ship_method'] ?? '') ?: 'paystack',
    'terms'     => false,
];

/* ------------------------------------------------------------------
 | PLACE ORDER
 ------------------------------------------------------------------ */
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    csrf_check();
    [$clean, $errors] = checkout_validate($_POST, $states);
    $old = array_merge($old, $clean);

    if (!$errors) {
        [$orderId, $err] = create_order((int)$user['id'], $clean);
        if (!$orderId) {
            $errors['general'] = $err;
        } else {
            $order = $pdo->query('SELECT * FROM orders WHERE id = ' . (int)$orderId)->fetch();

            // Remember the address if asked (no duplicates)
            if ($clean['save_address']) {
                $dup = $pdo->prepare('SELECT 1 FROM addresses WHERE user_id = ? AND address_line = ? AND state = ?');
                $dup->execute([$user['id'], $clean['address'], $clean['state']]);
                if (!$dup->fetchColumn()) {
                    $pdo->prepare('INSERT INTO addresses (user_id, full_name, phone, address_line, city, state, is_default) VALUES (?,?,?,?,?,?,?)')
                        ->execute([$user['id'], $clean['full_name'], $clean['phone'], $clean['address'], $clean['city'], $clean['state'], $addresses ? 0 : 1]);
                }
            }

            if (in_array($clean['method'], ['paystack', 'flutterwave'], true)) {
                // Paystack first; Flutterwave is tried automatically only if it is enabled and Paystack could not start
                $gateways = $clean['method'] === 'flutterwave' ? ['flutterwave'] : ['paystack'];
                if ($clean['method'] === 'paystack' && FLUTTERWAVE_ENABLED) $gateways[] = 'flutterwave';

                $redirectUrl = null; $lastErr = '';
                foreach ($gateways as $gw) {
                    $ref = $gw === 'paystack' ? paystack_make_reference($order['order_number']) : flutterwave_make_reference($order['order_number']);
                    $res = $gw === 'paystack' ? paystack_initialize($order, $ref) : flutterwave_initialize($order, $ref);
                    if ($res['ok']) {
                        order_attach_payment((int)$orderId, $ref, $gw, (float)$order['total']);
                        $redirectUrl = $res['url'];
                        break;
                    }
                    $lastErr = $res['error'];
                }
                if ($redirectUrl) {
                    header('Location: ' . $redirectUrl);          // -> Paystack/Flutterwave hosted checkout
                    exit;
                }
                // Could not start payment: close the order as abandoned so it never lingers as "pending"
                $pdo->prepare("UPDATE orders SET status = 'abandoned', payment_status = 'failed' WHERE id = ?")->execute([$orderId]);
                $pdo->prepare('INSERT INTO order_status_history (order_id, status) VALUES (?, ?)')->execute([$orderId, 'abandoned']);
                $errors['general'] = 'We could not start your payment (' . $lastErr . '). Your cart is safe. Please try again or choose another payment method.';
            } else {
                // COD / bank transfer: order is placed now
                cart_clear();
                unset($_SESSION['promo_code']);
                try {
                    if (function_exists('send_order_confirmation_email')) send_order_confirmation_email((int)$orderId);
                } catch (Throwable $e) { error_log('Order email failed: ' . $e->getMessage()); }
                redirect('order-confirmation.php?order=' . urlencode($order['order_number']));
            }
        }
    }
}

/* ------------------------------------------------------------------
 | PAGE DATA
 ------------------------------------------------------------------ */
$s = cart_summary($old['state'] !== '' ? $old['state'] : null, $old['method']);
$field = fn(string $k) => isset($errors[$k]) ? '<span class="field-error" role="alert">' . e($errors[$k]) . '</span>' : '';
$invalid = fn(string $k) => isset($errors[$k]) ? ' is-invalid' : '';

$pageTitle       = 'Checkout';
$metaDescription = 'Complete your ShopVerse order.';
$bodyClass       = 'page-checkout';
$extraCss        = ['checkout.css'];
$extraJs         = ['checkout.js'];
require_once __DIR__ . '/includes/header.php';
?>
<div class="container">
    <ul class="breadcrumb"><li><a href="<?= e(url()) ?>">Home</a></li><li><a href="<?= e(url('cart.php')) ?>">Cart</a></li><li>Checkout</li></ul>
    <h1 class="page-title">Checkout</h1>

    <ol class="steps" id="stepsNav" aria-label="Checkout steps">
        <li class="active" data-step-ind="1"><span>1</span> Shipping</li>
        <li data-step-ind="2"><span>2</span> Payment</li>
        <li data-step-ind="3"><span>3</span> Review</li>
    </ol>

    <?php if (isset($errors['general'])): ?>
        <div class="alert alert-error" role="alert"><?= e($errors['general']) ?></div>
    <?php endif; ?>

    <form class="checkout-layout" id="checkoutForm" method="post" action="<?= e(url('checkout.php')) ?>" novalidate>
        <?= csrf_field() ?>

        <div class="checkout-main">
            <!-- ============ STEP 1: SHIPPING ============ -->
            <section class="card step-panel" data-step="1" aria-labelledby="st1">
                <h2 id="st1">1. Shipping address</h2>

                <?php if (count($addresses) > 0): ?>
                <div class="form-group">
                    <label for="savedAddress">Use a saved address</label>
                    <select id="savedAddress" class="form-control">
                        <option value="">Enter a new address</option>
                        <?php foreach ($addresses as $a): ?>
                            <option value="<?= (int)$a['id'] ?>"
                                data-name="<?= e($a['full_name']) ?>" data-phone="<?= e($a['phone']) ?>" data-address="<?= e($a['address_line']) ?>"
                                data-city="<?= e($a['city']) ?>" data-state="<?= e($a['state']) ?>"><?= e($a['full_name'] . ', ' . $a['address_line'] . ', ' . $a['state']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <?php endif; ?>

                <div class="form-row">
                    <div class="form-group">
                        <label for="full_name">Full name</label>
                        <input class="form-control<?= $invalid('full_name') ?>" id="full_name" name="full_name" value="<?= e($old['full_name']) ?>" autocomplete="name" required>
                        <?= $field('full_name') ?>
                    </div>
                    <div class="form-group">
                        <label for="phone">Phone number</label>
                        <input class="form-control<?= $invalid('phone') ?>" id="phone" name="phone" type="tel" value="<?= e($old['phone']) ?>" placeholder="08031234567" autocomplete="tel" required>
                        <?= $field('phone') ?>
                    </div>
                </div>
                <div class="form-group">
                    <label for="email">Email address</label>
                    <input class="form-control<?= $invalid('email') ?>" id="email" name="email" type="email" value="<?= e($old['email']) ?>" autocomplete="email" required>
                    <?= $field('email') ?>
                </div>
                <div class="form-group">
                    <label for="address">Delivery address</label>
                    <input class="form-control<?= $invalid('address') ?>" id="address" name="address" value="<?= e($old['address']) ?>" placeholder="House number, street, landmark" autocomplete="street-address" required>
                    <?= $field('address') ?>
                </div>
                <div class="form-row">
                    <div class="form-group">
                        <label for="city">City / town</label>
                        <input class="form-control<?= $invalid('city') ?>" id="city" name="city" value="<?= e($old['city']) ?>" autocomplete="address-level2" required>
                        <?= $field('city') ?>
                    </div>
                    <div class="form-group">
                        <label for="state">State</label>
                        <select class="form-control<?= $invalid('state') ?>" id="state" name="state" required>
                            <option value="">Select state</option>
                            <?php foreach ($states as $stName): ?>
                                <option value="<?= e($stName) ?>" <?= $old['state'] === $stName ? 'selected' : '' ?>><?= e($stName) ?></option>
                            <?php endforeach; ?>
                        </select>
                        <?= $field('state') ?>
                        <p class="delivery-note" id="deliveryNote" aria-live="polite"><?= $s['shipping'] ? '<i class="fa-solid fa-truck-fast"></i> ' . e($s['shipping']['estimated_text']) : '' ?></p>
                    </div>
                </div>
                <div class="form-group">
                    <label for="notes">Delivery notes <span class="muted">(optional)</span></label>
                    <textarea class="form-control" id="notes" name="notes" rows="2" maxlength="500" placeholder="Gate code, nearest bus stop, preferred time..."><?= e($old['notes']) ?></textarea>
                </div>
                <label class="check"><input type="checkbox" name="save_address" value="1" <?= !empty($old['save_address']) ? 'checked' : '' ?>> <span>Save this address for next time</span></label>

                <div class="step-actions"><button type="button" class="btn btn-primary btn-lg" data-next>Continue to payment</button></div>
            </section>

            <!-- ============ STEP 2: PAYMENT ============ -->
            <section class="card step-panel" data-step="2" aria-labelledby="st2">
                <h2 id="st2">2. Payment method</h2>
                <div class="methods" role="radiogroup" aria-label="Payment method">
                    <?php foreach ($methods as $key => [$label, $desc, $icon]): ?>
                        <label class="method<?= $old['method'] === $key ? ' selected' : '' ?>">
                            <input type="radio" name="payment_method" value="<?= e($key) ?>" <?= $old['method'] === $key ? 'checked' : '' ?>>
                            <i class="fa-solid <?= e($icon) ?>"></i>
                            <span><strong><?= e($label) ?></strong><small><?= e($desc) ?></small></span>
                        </label>
                    <?php endforeach; ?>
                </div>
                <?= $field('payment_method') ?>

                <div class="bank-box" id="bankBox" hidden>
                    <h3>Bank transfer details</h3>
                    <p>Transfer the exact total to the account below. Use your order number as the payment reference (shown after you place the order).</p>
                    <dl>
                        <div><dt>Bank</dt><dd><?= e(BANK_NAME) ?></dd></div>
                        <div><dt>Account name</dt><dd><?= e(BANK_ACCOUNT_NAME) ?></dd></div>
                        <div><dt>Account number</dt><dd><?= e(BANK_ACCOUNT_NUMBER) ?></dd></div>
                    </dl>
                </div>

                <div class="step-actions">
                    <button type="button" class="btn btn-outline" data-prev>Back</button>
                    <button type="button" class="btn btn-primary btn-lg" data-next>Review order</button>
                </div>
            </section>

            <!-- ============ STEP 3: REVIEW ============ -->
            <section class="card step-panel" data-step="3" aria-labelledby="st3">
                <h2 id="st3">3. Review &amp; place order</h2>

                <div class="review-grid">
                    <div>
                        <h3>Deliver to <button type="button" class="link-btn" data-goto="1">Edit</button></h3>
                        <p id="rvAddress" class="rv-text"></p>
                        <p class="muted" id="rvDelivery"></p>
                    </div>
                    <div>
                        <h3>Payment <button type="button" class="link-btn" data-goto="2">Edit</button></h3>
                        <p id="rvMethod" class="rv-text"></p>
                    </div>
                </div>

                <h3>Items</h3>
                <ul class="rv-items">
                    <?php foreach ($s['cart']['items'] as $it): ?>
                        <li>
                            <img src="<?= e(img_url($it['product']['image'])) ?>" alt="" width="52" height="52" loading="lazy">
                            <span><?= e($it['product']['name']) ?><small><?= e(trim(($it['size'] ?? '') . ' ' . ($it['color'] ?? ''))) ?> &times; <?= (int)$it['qty'] ?></small></span>
                            <strong><?= e(naira($it['line_total'])) ?></strong>
                        </li>
                    <?php endforeach; ?>
                </ul>
                <p class="muted small"><a href="<?= e(url('cart.php')) ?>">Change items</a></p>

                <label class="check terms"><input type="checkbox" name="terms" value="1" <?= !empty($old['terms']) ? 'checked' : '' ?>>
                    <span>I agree to the <a href="<?= e(url('services.php#returns')) ?>" target="_blank">returns &amp; refunds policy</a> and delivery terms.</span></label>
                <?= $field('terms') ?>

                <div class="step-actions">
                    <button type="button" class="btn btn-outline" data-prev>Back</button>
                    <button type="submit" class="btn btn-primary btn-lg" id="placeOrder"><i class="fa-solid fa-lock"></i> <span id="placeLabel">Place order</span></button>
                </div>
            </section>
        </div>

        <!-- ============ ORDER SUMMARY ============ -->
        <aside class="summary card" aria-label="Order summary">
            <h2>Order summary</h2>
            <ul class="mini-items">
                <?php foreach ($s['cart']['items'] as $it): ?>
                    <li><span><?= (int)$it['qty'] ?> &times; <?= e($it['product']['name']) ?></span><span><?= e(naira($it['line_total'])) ?></span></li>
                <?php endforeach; ?>
            </ul>
            <dl class="sum-list">
                <div><dt>Subtotal</dt><dd data-sum="subtotal"><?= e($s['fmt']['subtotal']) ?></dd></div>
                <div id="discountRow" <?= $s['discount'] > 0 ? '' : 'hidden' ?>><dt>Discount <?= $s['promo'] !== '' ? '(' . e($s['promo']) . ')' : '' ?></dt><dd class="text-green" data-sum="discount"><?= e($s['fmt']['discount']) ?></dd></div>
                <div><dt>Shipping</dt><dd data-sum="shipping"><?= e($s['fmt']['shipping']) ?></dd></div>
                <div id="codRow" <?= $s['cod_fee'] > 0 ? '' : 'hidden' ?>><dt>Cash on delivery fee</dt><dd data-sum="cod_fee"><?= e($s['fmt']['cod_fee']) ?></dd></div>
                <div class="sum-total"><dt>Total</dt><dd data-sum="total"><?= e($s['fmt']['total']) ?></dd></div>
            </dl>
            <p class="muted small" id="totalNote"><?= $s['shipping'] ? '' : 'Select your state to see the delivery fee.' ?></p>
            <p class="secure-note"><i class="fa-solid fa-lock"></i> Payments are processed securely. We never see or store your card details.</p>
        </aside>
    </form>
</div>
<?php
$inlineJs = 'window.SV_CHECKOUT = ' . json_encode([
    'methods' => array_map(fn($m) => $m[0], $methods),
    'startStep' => $errors ? (isset($errors['payment_method']) ? 2 : (isset($errors['terms']) ? 3 : 1)) : 1,
], JSON_HEX_TAG) . ';';
require_once __DIR__ . '/includes/footer.php';
