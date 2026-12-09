<?php
declare(strict_types=1);

use TeamDark\Panel\{AppRegistry,Auth,Config,Database,PanelControl,Security,TenantControl,View};

$root = dirname(__DIR__);
foreach (['Config','Database','Security','TenantControl','PanelControl','Auth','View','AppRegistry'] as $file) {
    require_once $root.'/app/'.$file.'.php';
}

Config::load($root);
Security::enforceHttpsWeb();
Security::headers();
Security::startSession();

function tenantRedirect(string $to): never
{
    header('Location: '.$to, true, 303);
    exit;
}

function tenantFlash(string $type, string $message): void
{
    $_SESSION['tenant_api_flash'] = [$type, $message];
}

function tenantTakeFlash(): string
{
    $f = $_SESSION['tenant_api_flash'] ?? null;
    unset($_SESSION['tenant_api_flash']);
    if (!is_array($f)) return '';
    return '<div class="alert '.(($f[0] ?? '') === 'ok' ? 'ok' : '').'">'.View::e((string)($f[1] ?? '')).'</div>';
}

try {
    $user = Auth::requireLogin();
    $tenant = TenantControl::requireTenant($user);
    $method = strtoupper((string)($_SERVER['REQUEST_METHOD'] ?? 'GET'));

    if ($method === 'POST') {
        Security::verifyCsrf($_POST['csrf'] ?? null);
        Security::rateLimit('tenant-api-control-user', 30, 300, (string)$user['id']);
        $action = trim((string)($_POST['action'] ?? 'save'));

        if ($action === 'save') {
            TenantControl::saveOwnApiSettings($user, $_POST);
            tenantFlash('ok', 'Your API settings were updated. Only your dedicated API was changed.');
        } elseif ($action === 'rotate') {
            TenantControl::rotateOwnEndpoint($user, trim((string)($_POST['endpoint_prefix'] ?? '')));
            tenantFlash('ok', 'Your API endpoint was rotated. Update your loader/client to the new URL.');
        } else {
            throw new RuntimeException('Invalid API control action.');
        }

        tenantRedirect('/my-api-control');
    }

    if (!in_array($method, ['GET','HEAD'], true)) {
        http_response_code(405);
        exit;
    }

    $tenant = TenantControl::requireTenant($user);
    $settings = TenantControl::settingsForApp((int)$tenant['app_id']);
    $endpoint = AppRegistry::endpointUrl([
        'id'=>(int)$tenant['app_id'],
        'endpoint_token'=>(string)$tenant['endpoint_token'],
        'is_official'=>0,
    ]);

    $maintenance = (bool)$settings['maintenance_enabled'];
    $statusText = $maintenance ? 'MAINTENANCE' : 'LIVE';
    $statusClass = $maintenance ? 'status-failed' : 'status-fulfilled';

    $body = '<section class="hero"><div><span class="eyebrow">PAID ADMIN TENANT</span><h1>My API Control</h1>'
        .'<p class="muted">Full control of your purchased API and your own keys. Owner and other Admin APIs are isolated from this workspace.</p></div>'
        .'<a class="ghost" href="/dashboard">Dashboard</a></section>'
        .tenantTakeFlash()
        .'<div class="grid two">'
        .'<div class="card spotlight"><div class="eyebrow">YOUR RENTAL</div><h2>'.View::e((string)$tenant['name']).'</h2>'
        .'<div class="security-detail"><span>API status</span><strong class="'.$statusClass.'">'.$statusText.'</strong></div>'
        .'<div class="security-detail"><span>Balance</span><strong>∞ Unlimited</strong></div>'
        .'<div class="security-detail"><span>Rental valid until</span><strong>'.View::e((string)$tenant['rental_expires_at']).'</strong></div>'
        .'<div class="security-detail"><span>Dedicated endpoint</span><code style="overflow-wrap:anywhere">'.View::e($endpoint).'</code></div>'
        .'<div class="toolbar"><a class="primary" href="/keys">Manage My Keys</a><a class="ghost" href="/keys#key-generator">Generate Key</a></div></div>'
        .'<div class="card"><div class="eyebrow">ISOLATION</div><h3>Your permissions</h3>'
        .'<ul class="muted"><li>View, edit, disable, enable, reset devices and delete only your own keys.</li>'
        .'<li>Unlimited generation balance while this paid rental is active.</li>'
        .'<li>Maintenance, branding metadata, endpoint rotation and key format apply only to your API.</li>'
        .'<li>You cannot control Owner or another Admin API/key.</li></ul></div></div>'

        .'<div class="card spotlight"><div class="eyebrow">API SETTINGS</div><h2>Control your dedicated API</h2>'
        .'<form method="post" action="/my-api-control" class="stack" data-busy="Saving API settings…">'.View::csrf()
        .'<input type="hidden" name="action" value="save">'
        .'<div class="form-row"><div class="field"><label>API name</label><input name="name" maxlength="80" required value="'.View::e((string)$tenant['name']).'"></div>'
        .'<div class="field"><label>Random key length</label><input type="number" name="key_random_length" min="8" max="32" required value="'.(int)$settings['key_random_length'].'"></div></div>'
        .'<div class="field"><label>API notes</label><input name="notes" maxlength="240" value="'.View::e((string)$tenant['notes']).'"></div>'
        .'<div class="field"><label>Key format</label><input name="key_pattern" maxlength="96" required value="'.View::e((string)$settings['key_pattern']).'">'
        .'<p class="hint">Must end with <code>{RANDOM}</code>. Example: <code>MY-PANEL-{RANDOM}</code>. New keys from your panel will use this format.</p></div>'
        .'<label class="checkline"><input type="checkbox" name="maintenance_enabled" value="1" '.($maintenance ? 'checked' : '').'> Put my API in maintenance mode</label>'
        .'<div class="field"><label>Maintenance message</label><input name="maintenance_message" maxlength="180" required value="'.View::e((string)$settings['maintenance_message']).'"></div>'
        .'<button class="primary wide" type="submit">Save My API Settings</button></form></div>'

        .'<div class="card"><div class="eyebrow">ENDPOINT SECURITY</div><h2>Rotate my API URL</h2>'
        .'<p class="muted">Rotation invalidates the old random endpoint immediately. Your keys stay unchanged, but clients must use the new URL.</p>'
        .'<form method="post" action="/my-api-control" class="stack" data-busy="Rotating endpoint…">'.View::csrf()
        .'<input type="hidden" name="action" value="rotate">'
        .'<div class="field"><label>Optional endpoint prefix</label><input name="endpoint_prefix" maxlength="24" placeholder="myapi"><p class="hint">Letters, numbers, dash and underscore only.</p></div>'
        .'<button class="danger wide" type="submit" data-confirm="Rotate your API endpoint? The old endpoint will stop working immediately.">Rotate My Endpoint</button>'
        .'</form></div>';

    View::page('My API Control', $body, $user);
} catch (Throwable $e) {
    $message = $e instanceof PDOException
        ? 'API control database is not ready.'
        : (trim($e->getMessage()) ?: 'API control unavailable.');

    http_response_code(403);
    View::page(
        'My API Control',
        '<section class="auth"><div class="card"><div class="eyebrow">MY API</div><h1>Control unavailable</h1><div class="alert">'.View::e(substr($message,0,240)).'</div><a class="ghost wide" href="/dashboard">Back to dashboard</a></div></section>',
        isset($user) && is_array($user) ? $user : null
    );
}
