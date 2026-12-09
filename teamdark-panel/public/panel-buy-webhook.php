<?php
declare(strict_types=1);

use TeamDark\Panel\{AppRegistry,Auth,Config,Database,PanelControl,PurchaseService,ReferralManager,Security};

$root = dirname(__DIR__);
foreach (['Config','Database','PanelControl','Security','Auth','AppRegistry','ReferralManager','PurchaseService'] as $file) {
    require_once $root.'/app/'.$file.'.php';
}

Config::load($root);
Security::enforceHttpsWeb();
Security::headers();
header('Content-Type: application/json; charset=utf-8');

if (strtoupper((string)($_SERVER['REQUEST_METHOD'] ?? 'GET')) !== 'POST') {
    http_response_code(405);
    header('Allow: POST');
    echo json_encode(['ok'=>false,'error'=>'POST required']);
    exit;
}

$raw = file_get_contents('php://input') ?: '';
$signature = trim((string)($_SERVER['HTTP_X_RAZORPAY_SIGNATURE'] ?? ''));

try {
    $handled = PurchaseService::handleWebhook($raw, $signature);
    echo json_encode(['ok'=>true,'handled'=>$handled], JSON_UNESCAPED_SLASHES);
} catch (Throwable $e) {
    http_response_code(400);
    echo json_encode(['ok'=>false,'error'=>'Invalid webhook request.']);
}
