<?php
// Stripe calls this when a payment goes through. It checks Stripe's signature, then emails
// the order to Dean. Missouri ship-to addresses are flagged at the top of the email.
declare(strict_types=1);
require __DIR__ . '/mailer.php';

const TO = 'dean@diysignguy.com';

$payload = (string)file_get_contents('php://input');
$cfgPath = dirname(__DIR__, 2) . '/private/stripe-config.php';
$cfg = is_readable($cfgPath) ? @include $cfgPath : null;
if (!is_array($cfg) || empty($cfg['webhook'])) { http_response_code(503); exit; }

// Verify Stripe-Signature: t=timestamp,v1=hmac
$sig = (string)($_SERVER['HTTP_STRIPE_SIGNATURE'] ?? '');
$t = null; $v1 = [];
foreach (explode(',', $sig) as $part) {
    [$k, $v] = array_pad(explode('=', trim($part), 2), 2, '');
    if ($k === 't') $t = (int)$v;
    if ($k === 'v1') $v1[] = $v;
}
$good = $t !== null && abs(time() - $t) < 600;
if ($good) {
    $expect = hash_hmac('sha256', $t . '.' . $payload, (string)$cfg['webhook']);
    $good = false;
    foreach ($v1 as $s) if (hash_equals($expect, $s)) $good = true;
}
if (!$good) { http_response_code(400); exit; }

$ev = json_decode($payload, true);
if (($ev['type'] ?? '') !== 'checkout.session.completed') { http_response_code(200); exit; }
$s = $ev['data']['object'] ?? [];
if (($s['payment_status'] ?? '') !== 'paid') { http_response_code(200); exit; }

$cd = $s['customer_details'] ?? [];
$sh = $s['collected_information']['shipping_details'] ?? ($s['shipping_details'] ?? []);
$a = $sh['address'] ?? [];
$mo = strtoupper((string)($a['state'] ?? '')) === 'MO';
$money = fn($c) => '$' . number_format(((int)$c) / 100, 2);

$body = ($mo ? "*** SHIPS TO MISSOURI - DIY Sign Guy does not sell into Missouri. Refund or move to Blackwell Sign Co. ***\n\n" : '')
    . "New DIY Sign Guy shop order (paid)\n\n"
    . 'Items: ' . ($s['metadata']['cart'] ?? '') . "\n"
    . 'Shipping charged: ' . $money($s['total_details']['amount_shipping'] ?? 0) . "\n"
    . 'Total paid: ' . $money($s['amount_total'] ?? 0) . "\n\n"
    . 'Customer: ' . ($cd['name'] ?? '') . "\n"
    . 'Email: ' . ($cd['email'] ?? '') . "\n"
    . 'Phone: ' . ($cd['phone'] ?? '') . "\n\n"
    . "Ship to:\n" . ($sh['name'] ?? '') . "\n" . ($a['line1'] ?? '') . ' ' . ($a['line2'] ?? '') . "\n"
    . ($a['city'] ?? '') . ', ' . ($a['state'] ?? '') . ' ' . ($a['postal_code'] ?? '') . "\n\n"
    . 'Stripe payment: https://dashboard.stripe.com/payments/' . ($s['payment_intent'] ?? '') . "\n";

$subject = ($mo ? '[MISSOURI] ' : '') . 'Shop order paid - ' . $money($s['amount_total'] ?? 0) . ' - ' . ($cd['name'] ?? 'customer');
$headers = "MIME-Version: 1.0\r\nContent-Type: text/plain; charset=UTF-8\r\n";
if (!empty($cd['email']) && filter_var($cd['email'], FILTER_VALIDATE_EMAIL)) $headers .= 'Reply-To: ' . $cd['email'] . "\r\n";
send_mail(TO, '=?UTF-8?B?' . base64_encode($subject) . '?=', $body, 'DIY Sign Guy Shop', $headers);
http_response_code(200);
