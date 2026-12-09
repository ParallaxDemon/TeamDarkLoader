<?php
declare(strict_types=1);

use TeamDark\Panel\{Auth,Config,Database,PanelControl,Security,TenantControl};

$root = dirname(__DIR__);
foreach (['Config','Database','TenantControl','PanelControl','Security','Auth'] as $file) {
    require_once $root.'/app/'.$file.'.php';
}
Config::load($root);

$path = rawurldecode((string)(parse_url((string)($_SERVER['REQUEST_URI'] ?? '/'), PHP_URL_PATH) ?: '/'));
$path = '/' . ltrim(preg_replace('#/+#', '/', $path) ?? '/', '/');

// Existing Bearer tokens are also cut off when a paid rental expires.
if (str_starts_with($path, '/api/')) {
    $authorization = trim((string)($_SERVER['HTTP_AUTHORIZATION'] ?? ''));
    if (preg_match('/^Bearer\s+([A-Za-z0-9_-]{40,200})$/', $authorization, $m)) {
        try {
            $hash = hash('sha256', $m[1]);
            $q = Database::pdo()->prepare('SELECT user_id FROM api_tokens WHERE token_hash=? LIMIT 1');
            $q->execute([$hash]);
            $userId = (int)($q->fetchColumn() ?: 0);
            if ($userId > 0 && Auth::rentalAccessExpired($userId)) {
                http_response_code(401);
                header('Content-Type: application/json; charset=utf-8');
                header('Cache-Control: no-store');
                echo json_encode(['ok'=>false,'error'=>'Panel rental expired'], JSON_UNESCAPED_SLASHES);
                exit;
            }
        } catch (Throwable) {
            // Let the normal API controller handle database/auth failures consistently.
        }
    }
}

$frontRole = '';
$frontTenantActive = false;
if (!str_starts_with($path, '/api/')) {
    try {
        $frontUser = Auth::user();
        $frontRole = (string)($frontUser['role'] ?? '');
        $frontTenantActive = is_array($frontUser)
            && TenantControl::tenantForActor($frontUser, true) !== null;
    } catch (Throwable) {
        $frontRole = '';
        $frontTenantActive = false;
    }
}

ob_start(static function (string $html) use ($path, $frontRole, $frontTenantActive): string {
    if ($html === '') return $html;

    // Guest login page: inject Buy Panel in two visible places. This is intentionally
    // broad enough to survive small login-markup changes on shared hosting.
    if (in_array($path, ['/login','/login/'], true)) {
        if (!str_contains($html, 'href="/buy"')) {
            $registerTab = '<a href="/register">Register</a>';
            if (str_contains($html, $registerTab)) {
                $html = str_replace(
                    $registerTab,
                    $registerTab.'<a href="/buy">Buy Panel</a>',
                    $html
                );
            }
        }

        if (!str_contains($html, 'auth-buy-cta')) {
            $html = preg_replace(
                '#(<button[^>]*class="[^"]*primary[^"]*"[^>]*>\s*Sign in\s*</button>\s*</form>)#i',
                '$1<div class="stack auth-buy-cta"><a class="ghost wide" href="/buy">BUY PANEL</a></div>',
                $html,
                1
            ) ?? $html;
        }
    }

    // Owner alone has a global key view. All other roles see only their scoped
    // keys and the navigation reflects that explicitly.
    if ($frontRole !== '' && $frontRole !== 'owner') {
        $html = str_replace('<span>All Keys</span>', '<span>My Keys</span>', $html);
    }

    // A paid Admin receives a dedicated tenant control link and an explicit
    // unlimited-balance display while the rental is active.
    if ($frontTenantActive) {
        if (!str_contains($html, 'href="/my-api-control"')) {
            $needle = '<a href="/my-apps"';
            $pos = strpos($html, $needle);
            if ($pos !== false) {
                $close = strpos($html, '</a>', $pos);
                if ($close !== false) {
                    $close += 4;
                    $tenantLink = '<a href="/my-api-control"><svg aria-hidden="true" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M4 6h16v12H4z"/><path d="M8 10h8M8 14h5"/></svg><span>My API Control</span></a>';
                    $html = substr($html, 0, $close).$tenantLink.substr($html, $close);
                }
            }
        }

        $html = preg_replace(
            '#(<div class="eyebrow">BALANCE</div>\s*<div class="stat">)[^<]*(</div>)#',
            '$1∞$2',
            $html,
            1
        ) ?? $html;

        $html = str_replace(
            'Timed cost: 0 credit(s) per day. Unlimited options are Owner-only.',
            'Purchased Admin balance: ∞ unlimited while rental is active. Your API key format is tenant-controlled.',
            $html
        );
    }

    $pricingNeedle = '<a href="/owner/pricing"';
    if (str_contains($html, $pricingNeedle) && !str_contains($html, 'href="/owner/store"')) {
        $storeLink = '<a href="/owner/store"><svg aria-hidden="true" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M3 6h18l-2 9H6L3 6Z"/><path d="M8 20h.01M17 20h.01"/></svg><span>Panel Store</span></a>';
        $html = str_replace($pricingNeedle, $storeLink.$pricingNeedle, $html);
    }

    return $html;
});

require __DIR__.'/index.php';
