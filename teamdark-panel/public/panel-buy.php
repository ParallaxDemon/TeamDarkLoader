<?php
declare(strict_types=1);

use TeamDark\Panel\{AppRegistry,Auth,Config,Database,PanelControl,PurchaseService,ReferralManager,Security,View};

$root = dirname(__DIR__);
foreach (['Config','Database','PanelControl','Security','Auth','View','AppRegistry','ReferralManager','PurchaseService'] as $file) {
    require_once $root.'/app/'.$file.'.php';
}

Config::load($root);
Security::enforceHttpsWeb();
Security::headers();
Security::startSession();

// Razorpay-hosted QR images are the only external image source allowed on this page.
header("Content-Security-Policy: default-src 'self'; base-uri 'none'; object-src 'none'; frame-ancestors 'none'; form-action 'self'; connect-src 'self'; img-src 'self' data: https://rzp.io https://*.razorpay.com; style-src 'self'; script-src 'self'");

$method = strtoupper((string)($_SERVER['REQUEST_METHOD'] ?? 'GET'));
$path = rawurldecode((string)(parse_url((string)($_SERVER['REQUEST_URI'] ?? '/buy'), PHP_URL_PATH) ?: '/buy'));
$path = '/' . ltrim(preg_replace('#/+#', '/', $path) ?? '/buy', '/');

function buyRedirect(string $to): never
{
    header('Location: '.$to, true, 303);
    exit;
}

function buyJson(array $data, int $status = 200): never
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    exit;
}

function buyOwnToken(string $token): bool
{
    if (!preg_match('/^[a-f0-9]{64}$/', $token)) return false;
    $owned = $_SESSION['panel_store_tokens'] ?? [];
    return is_array($owned) && isset($owned[$token]);
}

function buyRememberToken(string $token): void
{
    $owned = $_SESSION['panel_store_tokens'] ?? [];
    if (!is_array($owned)) $owned = [];
    $owned[$token] = time();
    arsort($owned);
    $_SESSION['panel_store_tokens'] = array_slice($owned, 0, 10, true);
}

function buyRememberUpiIntent(string $token, string $upiUri): void
{
    $upiUri = trim($upiUri);
    if (
        !preg_match('/^[a-f0-9]{64}$/', $token)
        || $upiUri === ''
        || strlen($upiUri) > 4096
        || !str_starts_with(strtolower($upiUri), 'upi://pay?')
    ) {
        return;
    }

    $items = $_SESSION['panel_store_upi_intents'] ?? [];
    if (!is_array($items)) $items = [];
    $items[$token] = $upiUri;

    $owned = $_SESSION['panel_store_tokens'] ?? [];
    foreach (array_keys($items) as $savedToken) {
        if (!is_array($owned) || !isset($owned[$savedToken])) {
            unset($items[$savedToken]);
        }
    }

    $_SESSION['panel_store_upi_intents'] = array_slice($items, -10, 10, true);
}

function buyUpiIntentForToken(string $token): string
{
    if (!buyOwnToken($token)) return '';
    $items = $_SESSION['panel_store_upi_intents'] ?? [];
    if (!is_array($items)) return '';

    $upiUri = trim((string)($items[$token] ?? ''));
    if (
        $upiUri === ''
        || strlen($upiUri) > 4096
        || !str_starts_with(strtolower($upiUri), 'upi://pay?')
    ) {
        return '';
    }
    return $upiUri;
}

function buyRenderUpiButtons(string $upiUri): string
{
    if ($upiUri === '') {
        return '<div class="store-upi-unavailable"><strong>Pay with UPI app</strong><span>Direct app buttons need Razorpay QR image-content access. You can still scan the QR normally.</span></div>';
    }

    return '<div class="store-upi-apps" data-upi-intent data-upi-uri="'.View::e($upiUri).'">'
        .'<div class="store-upi-head"><div><span class="eyebrow">PAY ON THIS PHONE</span><strong>Open your UPI app</strong></div><small>Same Razorpay QR • same amount • auto tracked</small></div>'
        .'<div class="store-upi-grid">'
        .'<button type="button" class="store-upi-btn phonepe" data-upi-app="phonepe"><b>PhonePe</b><span>Pay now</span></button>'
        .'<button type="button" class="store-upi-btn gpay" data-upi-app="gpay"><b>Google Pay</b><span>Pay now</span></button>'
        .'<button type="button" class="store-upi-btn bhim" data-upi-app="bhim"><b>BHIM</b><span>Pay now</span></button>'
        .'<button type="button" class="store-upi-btn any" data-upi-app="any"><b>Any UPI App</b><span>Choose app</span></button>'
        .'</div>'
        .'<small class="store-upi-help">Payment is considered successful only after Razorpay confirms a captured payment.</small>'
        .'</div>';
}

function buyRenderResult(array $order): string
{
    $ref = trim((string)($order['referral_code'] ?? ''));
    $endpoint = trim((string)($order['endpoint_url'] ?? ''));
    if ($ref === '' || $endpoint === '') return '';

    $registerUrl = '/register?ref='.rawurlencode($ref);
    return '<div class="store-success">'
        .'<div class="store-success-mark">✓</div>'
        .'<div><div class="eyebrow">PAYMENT VERIFIED</div><h2>Your Admin panel is ready</h2>'
        .'<p class="muted">Save these details now. The referral is one-use and creates an Admin account with this dedicated API.</p></div>'
        .'<div class="store-secret"><span>Admin referral</span><code>'.View::e($ref).'</code><button type="button" data-store-copy="'.View::e($ref).'">Copy</button></div>'
        .'<div class="store-secret"><span>Dedicated API</span><code>'.View::e($endpoint).'</code><button type="button" data-store-copy="'.View::e($endpoint).'">Copy</button></div>'
        .'<div class="store-expiry"><span>Rental valid until</span><strong>'.View::e((string)($order['rental_expires_at'] ?? '')).'</strong></div>'
        .'<a class="primary wide" href="'.View::e($registerUrl).'">Create Admin account</a>'
        .'</div>';
}

try {
    PurchaseService::prepareStorage();

    if ($path === '/buy' && $method === 'GET') {
        if (Auth::user()) {
            buyRedirect('/dashboard');
        }

        $settings = PurchaseService::settings();
        $plans = '';
        foreach ($settings['prices'] as $months => $price) {
            $plans .= '<form method="post" action="/buy/create" class="store-plan">'
                .View::csrf()
                .'<input type="hidden" name="months" value="'.(int)$months.'">'
                .'<div class="store-plan-top"><span>'.(int)$months.' MONTH'.((int)$months === 1 ? '' : 'S').'</span><b>'.View::e(PurchaseService::formatRupees((int)$price)).'</b></div>'
                .'<ul><li>Dedicated random Connect API</li><li>One-use Admin referral</li><li>Auto payment verification</li><li>Rental expiry enforcement</li></ul>'
                .'<button class="primary wide" type="submit"'.($settings['enabled'] ? '' : ' disabled').'>'.($settings['enabled'] ? 'Buy with UPI QR' : 'Purchases paused').'</button>'
                .'</form>';
        }

        $mode = PurchaseService::razorpayMode();
        $modeNote = $mode === 'live'
            ? 'LIVE MODE • QR payments move real money.'
            : 'TEST MODE • Use Live Razorpay keys for an actual UPI scan/payment.';

        $body = '<link rel="stylesheet" href="/assets/panel-store.css?v=20260914-4">'
            .'<section class="store-shell"><div class="store-hero">'
            .'<div><div class="eyebrow">TEAM DARK PANEL STORE</div><h1>Buy Admin panel access</h1><p class="muted">Choose a rental duration. After Razorpay confirms a captured payment, your dedicated API and Admin referral are generated automatically.</p></div>'
            .'<a class="ghost" href="/login">Back to login</a></div>'
            .'<div class="store-mode '.($mode === 'live' ? 'live' : 'test').'">'.View::e($modeNote).'</div>'
            .'<div class="store-grid">'.$plans.'</div>'
            .'<div class="store-note">Payment amount is locked server-side. Editing HTML or request values cannot change the selected plan price.</div>'
            .'</section>';
        View::page('Buy Panel', $body);
        exit;
    }

    if ($path === '/buy/create' && $method === 'POST') {
        if (Auth::user()) buyRedirect('/dashboard');
        Security::verifyCsrf($_POST['csrf'] ?? null);
        Security::rateLimit('panel-store-create', 8, 3600);

        $months = (int)($_POST['months'] ?? 0);
        if (!in_array($months, [1,2,3], true)) {
            throw new RuntimeException('Invalid rental plan.');
        }

        $order = PurchaseService::createOrder($months);
        $token = (string)$order['public_token'];
        buyRememberToken($token);
        buyRememberUpiIntent($token, (string)($order['qr_image_content'] ?? ''));
        buyRedirect('/buy/order?token='.rawurlencode($token));
    }

    if ($path === '/buy/status' && $method === 'GET') {
        $token = strtolower(trim((string)($_GET['token'] ?? '')));
        if (!buyOwnToken($token)) {
            buyJson(['ok'=>false,'error'=>'Purchase session not found.'], 403);
        }

        Security::rateLimit('panel-store-status', 120, 60);
        $order = PurchaseService::refreshOrder($token);
        buyJson(['ok'=>true,'order'=>PurchaseService::publicOrder($order)]);
    }

    if ($path === '/buy/order' && $method === 'GET') {
        $token = strtolower(trim((string)($_GET['token'] ?? '')));
        if (!buyOwnToken($token)) {
            buyRedirect('/buy');
        }

        $order = PurchaseService::refreshOrder($token);
        $status = (string)$order['status'];
        $result = $status === 'fulfilled' ? buyRenderResult($order) : '';
        $qr = '';

        if ($status === 'pending') {
            $upiButtons = buyRenderUpiButtons(buyUpiIntentForToken($token));
            $qr = '<div class="store-qr-card" data-panel-store-order data-token="'.View::e($token).'">'
                .'<div class="store-qr-frame"><img src="'.View::e((string)$order['qr_image_url']).'" alt="Razorpay UPI payment QR"></div>'
                .'<div class="store-order-copy"><div class="eyebrow">SCAN & PAY</div><h2>'.View::e(PurchaseService::formatRupees((int)$order['amount_paise'])).'</h2>'
                .'<p class="muted">'.(int)$order['plan_months'].' month'.((int)$order['plan_months'] === 1 ? '' : 's').' Admin panel rental</p>'
                .$upiButtons
                .'<div class="store-wait"><i></i><span data-store-status>Waiting for captured payment…</span></div>'
                .'<small>QR expires: '.View::e((string)$order['qr_expires_at']).'</small></div>'
                .'</div>';
        } elseif ($status === 'failed') {
            $qr = '<div class="alert">'.View::e((string)($order['last_error'] ?: 'QR creation failed.')).'</div><a class="primary" href="/buy">Try again</a>';
        } elseif ($status === 'expired') {
            $qr = '<div class="alert">This payment QR expired before a captured payment was confirmed.</div><a class="primary" href="/buy">Generate a new QR</a>';
        }

        $body = '<link rel="stylesheet" href="/assets/panel-store.css?v=20260914-4">'
            .'<section class="store-shell"><div class="store-hero"><div><div class="eyebrow">SECURE CHECKOUT</div><h1>Panel rental checkout</h1><p class="muted">Do not close this page while paying. Verification happens only from Razorpay server data.</p></div><a class="ghost" href="/buy">Plans</a></div>'
            .$qr.$result
            .'</section><script src="/assets/panel-store.js?v=20260914-4" defer></script>';
        View::page('Panel Checkout', $body);
        exit;
    }

    http_response_code(404);
    View::page('Not found', '<section class="auth"><div class="card"><h1>Not found</h1><a class="primary" href="/buy">Panel Store</a></div></section>');
} catch (Throwable $e) {
    if ($path === '/buy/status') {
        buyJson(['ok'=>false,'error'=>substr(trim($e->getMessage()) ?: 'Payment check failed.', 0, 240)], 400);
    }

    $message = $e instanceof PDOException
        ? 'Panel store database is not ready.'
        : (trim($e->getMessage()) ?: 'Panel purchase failed.');
    View::page(
        'Panel Store Error',
        '<link rel="stylesheet" href="/assets/panel-store.css?v=20260914-4"><section class="auth"><div class="card"><div class="eyebrow">PANEL STORE</div><h1>Could not continue</h1><div class="alert">'.View::e(substr($message,0,240)).'</div><a class="primary wide" href="/buy">Back to plans</a></div></section>'
    );
}
