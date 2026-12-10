<?php
/**
 * ShopVerse - webhook.php  (Paystack event notifications)
 * Set in Paystack Dashboard > Settings > API Keys & Webhooks:
 *     https://yourdomain.com/webhook.php
 * Safety net: if the customer closes the browser before payment-callback.php runs,
 * this still confirms the order. order_mark_paid() is idempotent, so running twice is harmless.
 * Always answer quickly with HTTP 200 for valid signed events.
 */
require_once __DIR__ . '/includes/orders.php';

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    http_response_code(405);
    exit('Method not allowed');
}

$raw = file_get_contents('php://input');
$sig = $_SERVER['HTTP_X_PAYSTACK_SIGNATURE'] ?? '';
if (!paystack_valid_signature((string)$raw, $sig)) {
    http_response_code(401);               // not from Paystack
    exit('Invalid signature');
}

$event = json_decode((string)$raw, true);
if (!is_array($event)) {
    http_response_code(400);
    exit('Bad payload');
}

if (($event['event'] ?? '') === 'charge.success') {
    $d   = $event['data'] ?? [];
    $ref = (string)($d['reference'] ?? '');
    if ($ref !== '' && order_by_reference($ref)) {
        $v = [
            'ok'          => true,
            'success'     => ($d['status'] ?? '') === 'success',
            'amount_kobo' => (int)($d['amount'] ?? 0),
            'currency'    => (string)($d['currency'] ?? ''),
            'status'      => (string)($d['status'] ?? ''),
            'message'     => (string)($d['gateway_response'] ?? 'Successful'),
            'channel'     => $d['channel'] ?? null,
            'paid_at'     => !empty($d['paid_at']) ? date('Y-m-d H:i:s', strtotime($d['paid_at'])) : null,
            'raw'         => $event,
        ];
        if ($v['success']) {
            order_mark_paid($ref, $v, 'webhook');
        }
    } else {
        error_log('Paystack webhook for unknown reference: ' . $ref);
    }
}

http_response_code(200);
echo 'OK';
