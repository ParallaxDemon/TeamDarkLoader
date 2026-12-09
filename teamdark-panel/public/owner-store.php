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

$user = Auth::requireLogin();
Auth::requireRole($user, 'owner');
PurchaseService::prepareStorage();

$method = strtoupper((string)($_SERVER['REQUEST_METHOD'] ?? 'GET'));
$path = rawurldecode((string)(parse_url((string)($_SERVER['REQUEST_URI'] ?? '/owner/store'), PHP_URL_PATH) ?: '/owner/store'));
$path = '/' . ltrim(preg_replace('#/+#', '/', $path) ?? '/owner/store', '/');

function storeOwnerRedirect(string $to): never
{
    header('Location: '.$to, true, 303);
    exit;
}

function storeOwnerFlash(string $type, string $message): void
{
    $_SESSION['flash'] = [$type, $message];
}

function storeOwnerTakeFlash(): string
{
    $f = $_SESSION['flash'] ?? null;
    unset($_SESSION['flash']);
    if (!is_array($f)) return '';
    return '<div class="alert '.(($f[0] ?? '') === 'ok' ? 'ok' : '').'">'.View::e((string)($f[1] ?? '')).'</div>';
}

try {
    if ($method === 'POST' && $path === '/owner/store/save') {
        Security::verifyCsrf($_POST['csrf'] ?? null);
        if (!Auth::recentlyAuthenticated(300)) {
            Auth::logout();
            Security::startSession();
            storeOwnerFlash('err', 'Fresh sign-in required to change panel rental prices.');
            storeOwnerRedirect('/login');
        }

        PurchaseService::saveSettings($user, $_POST);
        storeOwnerFlash('ok', 'Panel Store pricing updated.');
        storeOwnerRedirect('/owner/store');
    }

    if ($method !== 'GET' || $path !== '/owner/store') {
        http_response_code(404);
        View::page('Not found', '<section class="card"><h1>Not found</h1></section>', $user);
        exit;
    }

    $settings = PurchaseService::settings();
    $orders = PurchaseService::recentOrders(50);
    $rows = '';
    foreach ($orders as $order) {
        $status = (string)$order['status'];
        $rows .= '<tr>'
            .'<td>#'.(int)$order['id'].'</td>'
            .'<td>'.(int)$order['plan_months'].' month'.((int)$order['plan_months'] === 1 ? '' : 's').'</td>'
            .'<td>'.View::e(PurchaseService::formatRupees((int)$order['amount_paise'])).'</td>'
            .'<td><span class="status-chip status-'.View::e($status).'">'.View::e(strtoupper($status)).'</span></td>'
            .'<td>'.View::e((string)($order['payment_id'] ?: '—')).'</td>'
            .'<td>'.View::e((string)($order['referral_code'] ?: '—')).'</td>'
            .'<td>'.View::e((string)($order['rental_expires_at'] ?: '—')).'</td>'
            .'<td>'.View::e((string)$order['created_at']).'</td>'
            .'</tr>';
    }
    if ($rows === '') {
        $rows = '<tr><td colspan="8">No panel purchases yet.</td></tr>';
    }

    $appUrl = rtrim((string)Config::get('app_url', ''), '/');
    $webhookUrl = ($appUrl !== '' ? $appUrl : '').'/razorpay/panel-store-webhook';
    if ($webhookUrl === '/razorpay/panel-store-webhook') {
        $host = preg_replace('/[^A-Za-z0-9.\-:\[\]]/', '', (string)($_SERVER['HTTP_HOST'] ?? '')) ?: '';
        if ($host !== '') $webhookUrl = (Security::isHttpsRequest() ? 'https://' : 'http://').$host.'/razorpay/panel-store-webhook';
    }

    $keyId = trim((string)(getenv('RAZORPAY_KEY_ID') ?: ''));
    $maskedKey = $keyId === '' ? 'NOT CONFIGURED' : substr($keyId, 0, min(14, strlen($keyId))).'…';

    $body = '<link rel="stylesheet" href="/assets/panel-store.css?v=20260914-1">'
        .'<section class="hero keys-hero"><div><div class="eyebrow">OWNER • PANEL STORE</div><h1>Rental pricing & Razorpay</h1><p class="muted">Control public Admin-panel rental prices. Paid orders automatically receive a dedicated Connect API and one-use Admin referral.</p></div><a class="ghost" href="/buy">Open public store</a></section>'
        .storeOwnerTakeFlash()
        .'<div class="grid"><section class="card half spotlight"><div class="eyebrow">RENTAL PRICES</div><h3>Public plans</h3>'
        .'<form method="post" action="/owner/store/save" class="stack">'.View::csrf()
        .'<label class="toggle"><input type="checkbox" name="store_enabled" value="1"'.($settings['enabled'] ? ' checked' : '').'><span>Enable Panel Store purchases</span></label>'
        .'<div class="field"><label>1 Month price (₹)</label><input name="price_1" inputmode="decimal" value="'.View::e(number_format($settings['prices'][1] / 100, 2, '.', '')).'" required></div>'
        .'<div class="field"><label>2 Month price (₹)</label><input name="price_2" inputmode="decimal" value="'.View::e(number_format($settings['prices'][2] / 100, 2, '.', '')).'" required></div>'
        .'<div class="field"><label>3 Month price (₹)</label><input name="price_3" inputmode="decimal" value="'.View::e(number_format($settings['prices'][3] / 100, 2, '.', '')).'" required></div>'
        .'<button class="primary" type="submit">Save Store pricing</button></form></section>'
        .'<section class="card half"><div class="eyebrow">RAZORPAY STATUS</div><h3>'.View::e(strtoupper(PurchaseService::razorpayMode())).' mode</h3>'
        .'<div class="store-owner-status"><span>API keys</span><strong>'.View::e(PurchaseService::razorpayConfigured() ? $maskedKey : 'Not configured').'</strong></div>'
        .'<div class="store-owner-status"><span>Webhook secret</span><strong>'.(PurchaseService::webhookConfigured() ? 'Configured' : 'Not configured').'</strong></div>'
        .'<div class="store-owner-status"><span>Webhook URL</span><code>'.View::e($webhookUrl).'</code></div>'
        .'<p class="hint">Add the webhook URL in Razorpay and set the same secret as RAZORPAY_WEBHOOK_SECRET. The checkout also verifies payments from Razorpay while the buyer page is open.</p></section></div>'
        .'<section class="card store-orders"><div class="toolbar"><div><div class="eyebrow">PURCHASE HISTORY</div><h3>Latest 50 orders</h3></div></div>'
        .'<div class="table-wrap"><table><thead><tr><th>ID</th><th>Plan</th><th>Amount</th><th>Status</th><th>Payment</th><th>Admin referral</th><th>Rental expiry</th><th>Created</th></tr></thead><tbody>'.$rows.'</tbody></table></div></section>';

    View::page('Panel Store', $body, $user);
} catch (Throwable $e) {
    $message = $e instanceof PDOException ? 'Panel Store database error.' : (trim($e->getMessage()) ?: 'Panel Store request failed.');
    View::page('Panel Store', '<section class="card"><h1>Panel Store</h1><div class="alert">'.View::e(substr($message,0,240)).'</div></section>', $user);
}
