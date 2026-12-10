<?php
/**
 * ShopVerse - includes/paystack.php
 * Paystack Standard flow helpers (server-side only; the secret key never reaches the browser).
 *   1. paystack_initialize()  -> get authorization_url, redirect customer there
 *   2. customer pays on Paystack, is sent back to PAYSTACK_CALLBACK_URL
 *   3. paystack_verify()      -> server-to-server check with the secret key
 * Docs: https://paystack.com/docs/payments/accept-payments/
 */
require_once __DIR__ . '/config.php';

/**
 * Low-level cURL call. Returns ['ok' => bool, 'data' => array|null, 'error' => string|null, 'http' => int].
 */
function paystack_request(string $method, string $path, ?array $payload = null): array
{
    if (!function_exists('curl_init')) {          // PHP cURL extension missing (enable it in cPanel > Select PHP Version)
        error_log('Paystack: PHP cURL extension is not enabled');
        return ['ok' => false, 'data' => null, 'error' => 'Online payment is temporarily unavailable.', 'http' => 0];
    }
    $ch = curl_init(rtrim(PAYSTACK_BASE_URL, '/') . $path);
    $headers = [
        'Authorization: Bearer ' . PAYSTACK_SECRET_KEY,
        'Cache-Control: no-cache',
        'Accept: application/json',
    ];
    $opts = [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT        => 30,
        CURLOPT_CONNECTTIMEOUT => 10,
        CURLOPT_SSL_VERIFYPEER => true,   // keep ON in production
        CURLOPT_SSL_VERIFYHOST => 2,
    ];
    if (strtoupper($method) === 'POST') {
        $headers[] = 'Content-Type: application/json';
        $opts[CURLOPT_POST]       = true;
        $opts[CURLOPT_POSTFIELDS] = json_encode($payload ?? [], JSON_UNESCAPED_SLASHES);
    }
    $opts[CURLOPT_HTTPHEADER] = $headers;
    curl_setopt_array($ch, $opts);

    $body = curl_exec($ch);
    $http = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $err  = curl_error($ch);
    curl_close($ch);

    if ($body === false) {
        error_log('Paystack cURL error: ' . $err);
        return ['ok' => false, 'data' => null, 'error' => 'Could not reach Paystack. Please try again.', 'http' => 0];
    }
    $json = json_decode($body, true);
    if (!is_array($json)) {
        error_log('Paystack invalid JSON (HTTP ' . $http . ')');
        return ['ok' => false, 'data' => null, 'error' => 'Unexpected response from Paystack.', 'http' => $http];
    }
    $ok = $http >= 200 && $http < 300 && !empty($json['status']);
    return ['ok' => $ok, 'data' => $json, 'error' => $ok ? null : ($json['message'] ?? 'Paystack error'), 'http' => $http];
}

/** Unique, URL-safe transaction reference, e.g. SV_SV202648213_a1b2c3 */
function paystack_make_reference(string $orderNumber): string
{
    return 'SV_' . str_replace('-', '', $orderNumber) . '_' . bin2hex(random_bytes(3));
}

/**
 * Step 1: initialize. $order needs: customer_email, total, order_number, id.
 * Returns ['ok'=>bool, 'url'=>string|null, 'error'=>string|null].
 */
function paystack_initialize(array $order, string $reference): array
{
    $res = paystack_request('POST', '/transaction/initialize', [
        'email'        => $order['customer_email'],
        'amount'       => to_kobo($order['total']),            // Paystack wants kobo
        'currency'     => CURRENCY,
        'reference'    => $reference,
        'callback_url' => PAYSTACK_CALLBACK_URL,
        'metadata'     => [
            'order_id'     => (int)$order['id'],
            'order_number' => $order['order_number'],
            'cancel_action'=> PAYSTACK_CALLBACK_URL . '?cancelled=1&reference=' . urlencode($reference),
        ],
    ]);
    if (!$res['ok'] || empty($res['data']['data']['authorization_url'])) {
        return ['ok' => false, 'url' => null, 'error' => $res['error'] ?: 'Could not start payment.'];
    }
    return ['ok' => true, 'url' => $res['data']['data']['authorization_url'], 'error' => null];
}

/**
 * Step 3: verify a transaction server-side.
 * Returns ['ok'=>bool (API call worked), 'success'=>bool (money received), 'amount_kobo'=>int,
 *          'currency'=>string, 'status'=>string, 'message'=>string, 'channel'=>?string, 'paid_at'=>?string, 'raw'=>array]
 */
function paystack_verify(string $reference): array
{
    $res = paystack_request('GET', '/transaction/verify/' . rawurlencode($reference));
    if (!$res['ok']) {
        return ['ok' => false, 'success' => false, 'amount_kobo' => 0, 'currency' => '', 'status' => 'error',
                'message' => $res['error'] ?? 'Verification failed', 'channel' => null, 'paid_at' => null, 'raw' => $res['data'] ?? []];
    }
    $d = $res['data']['data'] ?? [];
    $paidAt = !empty($d['paid_at']) ? date('Y-m-d H:i:s', strtotime($d['paid_at'])) : null;
    return [
        'ok'          => true,
        'success'     => ($d['status'] ?? '') === 'success',
        'amount_kobo' => (int)($d['amount'] ?? 0),
        'currency'    => (string)($d['currency'] ?? ''),
        'status'      => (string)($d['status'] ?? 'unknown'),      // success | failed | abandoned | ongoing ...
        'message'     => (string)($d['gateway_response'] ?? ($res['data']['message'] ?? '')),
        'channel'     => $d['channel'] ?? null,
        'paid_at'     => $paidAt,
        'raw'         => $res['data'],
    ];
}

/** Webhook security: Paystack signs the raw body with HMAC-SHA512 using your secret key. */
function paystack_valid_signature(string $rawBody, ?string $signature): bool
{
    if (!$signature) return false;
    return hash_equals(hash_hmac('sha512', $rawBody, PAYSTACK_SECRET_KEY), $signature);
}
