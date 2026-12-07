<?php
// Builds a Stripe Checkout page from the cart and sends the shopper to it.
// Prices and shipping come from catalog.php on this server, never from the browser.
// The Stripe secret key lives OUTSIDE the public site in ../private/stripe-config.php
// (never in this repo). That file returns: ['secret' => 'sk_...', 'webhook' => 'whsec_...'].
declare(strict_types=1);
require __DIR__ . '/catalog.php';

header('Content-Type: application/json; charset=utf-8');
header('X-Robots-Tag: noindex');

function out(int $code, array $body): void { http_response_code($code); echo json_encode($body); exit; }

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') out(405, ['error' => 'Use the cart to check out.']);

$in = json_decode((string)file_get_contents('php://input'), true);
if (!is_array($in) || !is_array($in['items'] ?? null)) out(400, ['error' => 'Your cart is empty.']);

// DIY Sign Guy does not sell into Missouri.
$state = strtoupper(substr(preg_replace('/[^A-Za-z]/', '', (string)($in['state'] ?? '')), 0, 2));
if ($state === '') out(400, ['error' => 'Pick the state the order ships to.']);
if ($state === 'MO') out(400, ['error' => 'Sorry, we do not ship DIY Sign Guy orders to Missouri.']);

$lines = [];
foreach (array_slice($in['items'], 0, 30) as $it) {
    $id = (string)($it['id'] ?? '');
    $qty = (int)($it['qty'] ?? 0);
    if (!isset(CATALOG[$id]) || $qty < 1) continue;
    $lines[$id] = [$id, min(($lines[$id][1] ?? 0) + $qty, 20)];
}
$lines = array_values($lines);
if (!$lines) out(400, ['error' => 'Your cart is empty.']);

$ship = shipping_total($lines);
$host = (($_SERVER['HTTPS'] ?? '') !== '' && $_SERVER['HTTPS'] !== 'off' ? 'https://' : 'http://') . ($_SERVER['HTTP_HOST'] ?? 'diysignguy.com');
$base = $host . rtrim(dirname($_SERVER['SCRIPT_NAME'] ?? '/shop-preview/checkout.php'), '/');

$p = [
    'mode' => 'payment',
    'success_url' => $base . '/thanks.html?order={CHECKOUT_SESSION_ID}',
    'cancel_url' => $base . '/#cart',
    'billing_address_collection' => 'required',
    'shipping_address_collection' => ['allowed_countries' => ['US']],
    'phone_number_collection' => ['enabled' => 'true'],
    'shipping_options' => [[ 'shipping_rate_data' => [
        'type' => 'fixed_amount',
        'display_name' => 'Flat-rate shipping',
        'fixed_amount' => ['amount' => $ship * 100, 'currency' => 'usd'],
    ]]],
    'metadata' => ['site' => 'diysignguy.com', 'ship_state_picked' => $state],
    'line_items' => [],
];
$summary = [];
foreach ($lines as $i => [$id, $qty]) {
    [$name, , $price] = CATALOG[$id];
    $p['line_items'][$i] = [
        'quantity' => $qty,
        'price_data' => ['currency' => 'usd', 'unit_amount' => $price * 100, 'product_data' => ['name' => $name]],
    ];
    $summary[] = $qty . 'x ' . $id;
}
$p['metadata']['cart'] = substr(implode(', ', $summary), 0, 480);

$cfgPath = dirname(__DIR__, 2) . '/private/stripe-config.php';
$cfg = is_readable($cfgPath) ? @include $cfgPath : null;
if (!is_array($cfg) || empty($cfg['secret'])) {
    out(503, ['error' => 'Checkout is not switched on yet. Email dean@diysignguy.com to order.', 'preview_total' => array_sum(array_map(fn($l) => CATALOG[$l[0]][2] * $l[1], $lines)) + $ship, 'preview_shipping' => $ship]);
}

$ch = curl_init('https://api.stripe.com/v1/checkout/sessions');
curl_setopt_array($ch, [
    CURLOPT_POST => true,
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_TIMEOUT => 20,
    CURLOPT_USERPWD => $cfg['secret'] . ':',
    CURLOPT_POSTFIELDS => http_build_query($p),
]);
$res = json_decode((string)curl_exec($ch), true);
$code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
curl_close($ch);

if ($code !== 200 || empty($res['url'])) {
    error_log('Stripe checkout error: ' . json_encode($res['error'] ?? $res));
    out(502, ['error' => 'Checkout could not start. Please try again, or email dean@diysignguy.com.']);
}
out(200, ['url' => $res['url']]);
