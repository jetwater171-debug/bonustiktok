<?php
header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');
header('Cache-Control: no-cache, no-store, must-revalidate');
header('Pragma: no-cache');
header('Expires: 0');

// ================= CONFIG =================
$UPSELLS = [
    'up0' => [
        'value' => 5.00,
        'formatted' => 'R$ 5,00'
    ],
    'up1' => [
        'value' => 19.46,
        'formatted' => 'R$ 19,46'
    ],
    'up2' => [
        'value' => 26.84,
        'formatted' => 'R$ 26,81'
    ],
    'up3' => [
        'value' => 23.90,
        'formatted' => 'R$ 23,90'
    ],
    'up4' => [
        'value' => 32.76,
        'formatted' => 'R$ 32,76'
    ],
    'up5' => [
        'value' => 49.93,
        'formatted' => 'R$ 49,93'
    ],
    'up6' => [
        'value' => 49.93,
        'formatted' => 'R$ 49,93'
    ],
    'up7' => [
        'value' => 19.46,
        'formatted' => 'R$ 19,46'
    ],
    'up8' => [
        'value' => 9.90,
        'formatted' => 'R$ 9,90'
    ],
    'up9' => [
        'value' => 76.30,
        'formatted' => 'R$ 76,30'
    ],
    'up10' => [
        'value' => 17.66,
        'formatted' => 'R$ 17,66'
    ],
    'up11' => [
        'value' => 27.90,
        'formatted' => 'R$ 27,90'
    ],
    'up12' => [
        'value' => 32.75,
        'formatted' => 'R$ 32,75'
    ],
    'up13' => [
        'value' => 25.27,
        'formatted' => 'R$ 25,27'
    ],
    'up14' => [
        'value' => 25.27,
        'formatted' => 'R$ 25,27'
    ],
    'up15' => [
        'value' => 27.90,
        'formatted' => 'R$ 27,90'
    ],
    'up16' => [
        'value' => 32.75,
        'formatted' => 'R$ 32,75'
    ],
    'up17' => [
        'value' => 39.90,
        'formatted' => 'R$ 39,90'
    ]
];
// =========================================

$upsell = $_GET['upsell'] ?? 'up1';

if (!isset($UPSELLS[$upsell])) {
    echo json_encode([
        'success' => false,
        'error' => 'Upsell inválido'
    ]);
    exit;
}

echo json_encode([
    'success' => true,
    'upsell' => $upsell,
    'value' => $UPSELLS[$upsell]['value'],
    'formatted' => $UPSELLS[$upsell]['formatted']
]);
