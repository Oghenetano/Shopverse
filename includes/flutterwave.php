<?php
/**
 * ShopVerse - includes/flutterwave.php
 * Flutterwave Standard (fallback gateway). Enabled with FLUTTERWAVE_ENABLED in config.php.
 *   1. flutterwave_initialize() -> hosted payment link, redirect customer
 *   2. customer returns to payment-callback.php?gateway=flutterwave&status=...&transaction_id=...
 *   3. flutterwave_verify()     -> server-side verification by transaction id
 * Note: Flutterwave amounts are in NAIRA (not kobo).
 */
require_once __DIR__ . '/config.php';

function flutterwave_request(string $method, string $path, ?array $payload = null): array
{
    if (!function_exists('curl_init')) {          // PHP cURL extension missing (enable it in cPanel > Select PHP Version)
        error_log('Flutterwave: PHP cURL extension is not enabled');
        return ['ok' => false, 'data' => null, 'error' => 'Online payment is temporarily unavailable.', 'http' => 0];
    }
    $ch = curl_init(rtrim(FLUTTERWAVE_BASE_URL, '/') . $path);
    $headers = ['Authorization: Bearer ' . FLUTTERWAVE_SECRET_KEY, 'Accept: application/json'];
    $opts = [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 30, CURLOPT_CONNECTTIMEOUT => 10,
             CURLOPT_SSL_VERIFYPEER => true, CURLOPT_SSL_VERIFYHOST => 2];
    if (strtoupper($method) === 'POST') {
        $headers[] = 'Content-Type: application/json';
        $opts[CURLOPT_POST] = true;
        $opts[CURLOPT_POSTFIELDS] = json_encode($payload ?? [], JSON_UNESCAPED_SLASHES);
    }
    $opts[CURLOPT_HTTPHEADER] = $headers;
    curl_setopt_array($ch, $opts);
    $body = curl_exec($ch);
    $http = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $err  = curl_error($ch);
    curl_close($ch);

    if ($body === false) {
        error_log('Flutterwave cURL error: ' . $err);
        return ['ok' => false, 'data' => null, 'error' => 'Could not reach Flutterwave. Please try again.'];
    }
    $json = json_decode($body, true);
    $ok = is_array($json) && $http >= 200 && $http < 300 && ($json['status'] ?? '') === 'success';
    return ['ok' => $ok, 'data' => is_array($json) ? $json : null, 'error' => $ok ? null : (($json['message'] ?? null) ?: 'Flutterwave error')];
}

function flutterwave_make_reference(string $orderNumber): string
{
    return 'SVFLW_' . str_replace('-', '', $orderNumber) . '_' . bin2hex(random_bytes(3));
}

/** Returns ['ok'=>bool,'url'=>?string,'error'=>?string]. $order needs customer_* fields, total, order_number. */
function flutterwave_initialize(array $order, string $txRef): array
{
    $res = flutterwave_request('POST', '/payments', [
        'tx_ref'       => $txRef,
        'amount'       => (float)$order['total'],
        'currency'     => CURRENCY,
        'redirect_url' => PAYSTACK_CALLBACK_URL . '?gateway=flutterwave',
        'customer'     => ['email' => $order['customer_email'], 'name' => $order['customer_name'], 'phonenumber' => $order['customer_phone']],
        'customizations' => ['title' => SITE_NAME, 'description' => 'Order ' . $order['order_number']],
        'meta'         => ['order_id' => (int)$order['id']],
    ]);
    if (!$res['ok'] || empty($res['data']['data']['link'])) {
        return ['ok' => false, 'url' => null, 'error' => $res['error'] ?: 'Could not start payment.'];
    }
    return ['ok' => true, 'url' => $res['data']['data']['link'], 'error' => null];
}

/** Verify by transaction id (sent back on the redirect). Same return shape as paystack_verify(). */
function flutterwave_verify(string $transactionId): array
{
    $res = flutterwave_request('GET', '/transactions/' . rawurlencode($transactionId) . '/verify');
    if (!$res['ok']) {
        return ['ok' => false, 'success' => false, 'amount_kobo' => 0, 'currency' => '', 'status' => 'error',
                'message' => $res['error'] ?? 'Verification failed', 'channel' => null, 'paid_at' => null, 'raw' => $res['data'] ?? [], 'reference' => ''];
    }
    $d = $res['data']['data'] ?? [];
    return [
        'ok'          => true,
        'success'     => ($d['status'] ?? '') === 'successful',
        'amount_kobo' => to_kobo($d['amount'] ?? 0),
        'currency'    => (string)($d['currency'] ?? ''),
        'status'      => (string)($d['status'] ?? 'unknown'),
        'message'     => (string)($d['processor_response'] ?? ($res['data']['message'] ?? '')),
        'channel'     => $d['payment_type'] ?? null,
        'paid_at'     => !empty($d['created_at']) ? date('Y-m-d H:i:s', strtotime($d['created_at'])) : null,
        'raw'         => $res['data'],
        'reference'   => (string)($d['tx_ref'] ?? ''),
    ];
}
