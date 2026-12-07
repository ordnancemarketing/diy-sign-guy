<?php
// DIY Sign Guy shop catalog. PRICES LIVE HERE ON THE SERVER ONLY.
// The shop page reads this list; checkout.php re-reads it, so a browser can never change a price.
// price and ship are whole dollars. ship = flat-rate shipping for ONE of that item.
// No items yet: Dean adds them himself, one at a time.
declare(strict_types=1);

const CATALOG = [
    // id => [name, category, price, ship, image, short description]
    // EMPTY ON PURPOSE. Dean hand-picks every item and price. Example line:
    // 'kit-4in-2x4' => ['LED Sign Cabinet Kit - 4" frame, 2x4 ft', 'Lighted Sign Kits', 0, 0, 'diy-led-sign-kit-unboxed-contents.webp', 'Short description.'],
];
// Items in these categories count as a sign kit. When the cart has a sign kit, everything else ships free.
const KIT_CATEGORIES = ['Lighted Sign Kits'];

// Shipping rules: flat rate per item; the most expensive single shipping charge is used in full,
// each extra item adds half its flat rate (simple combined-shipping discount). Change here if wanted.
function shipping_total(array $lines): int {
    $hasKit = false;
    foreach ($lines as [$id]) if (in_array(CATALOG[$id][1], KIT_CATEGORIES, true)) $hasKit = true;
    $rates = [];
    foreach ($lines as [$id, $qty]) {
        if ($hasKit && !in_array(CATALOG[$id][1], KIT_CATEGORIES, true)) continue; // components ride free with a kit
        for ($i = 0; $i < $qty; $i++) $rates[] = CATALOG[$id][3];
    }
    if (!$rates) return 0;
    rsort($rates);
    $total = array_shift($rates);
    foreach ($rates as $r) $total += (int)ceil($r / 2);
    return $total;
}

// Opened directly (shop page fetch), return the public list as JSON.
if (realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) {
    header('Content-Type: application/json; charset=utf-8');
    header('X-Robots-Tag: noindex');
    $out = [];
    foreach (CATALOG as $id => [$name, $cat, $price, $ship, $img, $desc]) {
        $kit = in_array($cat, KIT_CATEGORIES, true);
        $out[] = compact('id', 'name', 'cat', 'price', 'ship', 'img', 'desc', 'kit');
    }
    echo json_encode($out);
}
