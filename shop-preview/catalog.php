<?php
// DIY Sign Guy shop catalog. PRICES LIVE HERE ON THE SERVER ONLY.
// The shop page reads this list; checkout.php re-reads it, so a browser can never change a price.
// price and ship are whole dollars. ship = flat-rate shipping for ONE of that item.
// Every price below is a SAMPLE for the preview. Dean sets the real ones before go-live.
declare(strict_types=1);

const CATALOG = [
    // id => [name, category, price, ship, image, short description]
    'kit-4in-2x4'  => ['LED Sign Cabinet Kit - 4" frame, 2x4 ft', 'Lighted Sign Kits', 399, 95, 'diy-led-sign-kit-unboxed-contents.webp', 'Single-sided lighted cabinet kit with LED modules, power supply and hardware.'],
    'kit-4in-3x6'  => ['LED Sign Cabinet Kit - 4" frame, 3x6 ft', 'Lighted Sign Kits', 649, 145, 'diy-led-sign-kit-packed-banded-ready-to-ship.webp', 'Single-sided lighted cabinet kit with LED modules, power supply and hardware.'],
    'kit-7in-4x8'  => ['LED Sign Cabinet Kit - 7" frame, 4x8 ft', 'Lighted Sign Kits', 1199, 225, 'prepared-diy-led-sign-kit-frame-sections-wiring.webp', 'Double-sided lighted cabinet kit for pole or wall mount.'],
    'swing-mount'  => ['Heavy-Duty Swing Mount Brackets (pair)', 'Install Hardware', 129, 25, 'heavy-duty-hanging-sign-swing-mount-brackets.webp', 'Hang a cabinet from an arm or overhang.'],
    'wall-bracket' => ['Wall-Mount Cantilever Sign Bracket', 'Install Hardware', 149, 35, 'heavy-duty-wall-mount-cantilever-sign-bracket.webp', 'Projects a sign off a storefront wall.'],
    'conduit-kit'  => ['Conduit and Wiring Hookup Kit', 'Install Hardware', 59, 15, 'diy-sign-conduit-wiring-kit-electrical-hookup.webp', 'Fittings and wire to tie the sign into power.'],
];

// Shipping rules: flat rate per item; the most expensive single shipping charge is used in full,
// each extra item adds half its flat rate (simple combined-shipping discount). Change here if wanted.
function shipping_total(array $lines): int {
    $rates = [];
    foreach ($lines as [$id, $qty]) for ($i = 0; $i < $qty; $i++) $rates[] = CATALOG[$id][3];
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
        $out[] = compact('id', 'name', 'cat', 'price', 'ship', 'img', 'desc');
    }
    echo json_encode($out);
}
