<?php
declare(strict_types=1);

namespace TeamDark\Panel;

use RuntimeException;
use Throwable;

final class PurchaseService
{
    public const DEFAULT_PRICES = [
        1 => 4900,
        2 => 10000,
        3 => 15000,
    ];

    private static bool $storageReady = false;

    public static function prepareStorage(): void
    {
        if (self::$storageReady) return;

        $pdo = Database::pdo();
        $pdo->exec(
            "CREATE TABLE IF NOT EXISTS panel_store_orders (
                id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
                public_token CHAR(64) NOT NULL UNIQUE,
                plan_months TINYINT UNSIGNED NOT NULL,
                amount_paise INT UNSIGNED NOT NULL,
                status ENUM('pending','failed','expired','fulfilled') NOT NULL DEFAULT 'pending',
                razorpay_mode ENUM('test','live') NOT NULL DEFAULT 'test',
                razorpay_qr_id VARCHAR(80) NULL UNIQUE,
                qr_image_url VARCHAR(500) NOT NULL DEFAULT '',
                payment_id VARCHAR(80) NULL UNIQUE,
                app_id BIGINT UNSIGNED NULL,
                referral_id BIGINT UNSIGNED NULL,
                qr_expires_at DATETIME NULL,
                paid_at DATETIME NULL,
                rental_expires_at DATETIME NULL,
                last_error VARCHAR(240) NOT NULL DEFAULT '',
                created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
                updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                INDEX idx_panel_store_status(status),
                INDEX idx_panel_store_created(created_at),
                INDEX idx_panel_store_referral(referral_id),
                INDEX idx_panel_store_app(app_id),
                INDEX idx_panel_store_expiry(rental_expires_at)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
        );

        ReferralManager::prepareStorage();
        self::$storageReady = true;
    }

    public static function settings(): array
    {
        $settings = PanelControl::settings();
        $prices = [];

        foreach (self::DEFAULT_PRICES as $months => $fallback) {
            $raw = (int)($settings['panel_store_price_'.$months.'_paise'] ?? $fallback);
            $prices[$months] = ($raw >= 100 && $raw <= 10000000) ? $raw : $fallback;
        }

        return [
            'enabled'=>(bool)($settings['panel_store_enabled'] ?? true),
            'prices'=>$prices,
        ];
    }

    public static function saveSettings(array $actor, array $input): void
    {
        Auth::requireRole($actor, 'owner');

        $prices = [];
        foreach ([1,2,3] as $months) {
            $prices[$months] = self::rupeesToPaise((string)($input['price_'.$months] ?? ''));
        }

        $pdo = Database::pdo();
        $pdo->beginTransaction();
        try {
            $q = $pdo->query('SELECT settings_json FROM panel_settings WHERE id=1 FOR UPDATE');
            $row = $q->fetch();
            $settings = $row ? (json_decode((string)$row['settings_json'], true) ?: []) : [];
            $settings['panel_store_enabled'] = isset($input['store_enabled']) && (string)$input['store_enabled'] === '1';
            foreach ($prices as $months => $paise) {
                $settings['panel_store_price_'.$months.'_paise'] = $paise;
            }

            $pdo->prepare(
                'UPDATE panel_settings SET settings_json=?,revision=revision+1,updated_by=? WHERE id=1'
            )->execute([
                json_encode($settings, JSON_THROW_ON_ERROR),
                (int)$actor['id'],
            ]);
            $pdo->commit();
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            throw $e;
        }

        try {
            Security::audit((int)$actor['id'], 'panel_store_settings_changed', [
                'enabled'=>(bool)$settings['panel_store_enabled'],
                'prices'=>$prices,
            ]);
        } catch (Throwable) {
        }
    }

    private static function rupeesToPaise(string $raw): int
    {
        $raw = trim($raw);
        if (!preg_match('/^\d{1,6}(?:\.\d{1,2})?$/', $raw)) {
            throw new RuntimeException('Enter a valid price between ₹1 and ₹100000.');
        }

        [$whole, $fraction] = array_pad(explode('.', $raw, 2), 2, '');
        $fraction = str_pad($fraction, 2, '0');
        $paise = ((int)$whole * 100) + (int)substr($fraction, 0, 2);
        if ($paise < 100 || $paise > 10000000) {
            throw new RuntimeException('Each panel rental price must be between ₹1 and ₹100000.');
        }
        return $paise;
    }

    public static function formatRupees(int $paise): string
    {
        $rupees = intdiv(max(0, $paise), 100);
        $fraction = max(0, $paise) % 100;
        return '₹'.number_format($rupees).($fraction ? '.'.str_pad((string)$fraction, 2, '0', STR_PAD_LEFT) : '');
    }

    public static function razorpayMode(): string
    {
        $id = trim((string)(getenv('RAZORPAY_KEY_ID') ?: ''));
        return str_starts_with($id, 'rzp_live_') ? 'live' : 'test';
    }

    public static function razorpayConfigured(): bool
    {
        return trim((string)(getenv('RAZORPAY_KEY_ID') ?: '')) !== ''
            && trim((string)(getenv('RAZORPAY_KEY_SECRET') ?: '')) !== '';
    }

    public static function webhookConfigured(): bool
    {
        return trim((string)(getenv('RAZORPAY_WEBHOOK_SECRET') ?: '')) !== '';
    }

    public static function createOrder(int $months): array
    {
        self::prepareStorage();
        $settings = self::settings();

        if (!$settings['enabled']) {
            throw new RuntimeException('Panel purchases are currently paused by the Owner.');
        }
        if (!isset($settings['prices'][$months])) {
            throw new RuntimeException('Invalid rental plan.');
        }
        if (!self::razorpayConfigured()) {
            throw new RuntimeException('Razorpay is not configured on the server yet.');
        }

        $amount = (int)$settings['prices'][$months];
        $token = bin2hex(random_bytes(32));
        $mode = self::razorpayMode();
        $pdo = Database::pdo();
        $imageContent = '';

        $qrExpiry = (string)$pdo->query(
            'SELECT DATE_ADD(NOW(),INTERVAL 30 MINUTE)'
        )->fetchColumn();

        $pdo->prepare(
            "INSERT INTO panel_store_orders(public_token,plan_months,amount_paise,status,razorpay_mode,qr_expires_at)
             VALUES(?,?,?,'pending',?,?)"
        )->execute([$token, $months, $amount, $mode, $qrExpiry]);
        $orderId = (int)$pdo->lastInsertId();

        try {
            $qr = self::razorpayRequest('POST', '/v1/payments/qr_codes', [
                'type'=>'upi_qr',
                'name'=>'Team Dark Panel '.$months.' Month'.($months === 1 ? '' : 's'),
                'usage'=>'single_use',
                'fixed_amount'=>true,
                'payment_amount'=>$amount,
                'description'=>'Team Dark panel rental',
                'close_by'=>time() + 1800,
                'notes'=>[
                    'panel_store_order'=>(string)$orderId,
                    'plan_months'=>(string)$months,
                ],
            ]);

            $qrId = trim((string)($qr['id'] ?? ''));
            $imageUrl = trim((string)($qr['image_url'] ?? ''));
            $imageContent = trim((string)($qr['image_content'] ?? ''));
            if ($qrId === '' || $imageUrl === '') {
                throw new RuntimeException('Razorpay did not return a usable QR code.');
            }

            // image_content is optional and is returned only when Razorpay's
            // qr_image_content feature is enabled. Only a normal UPI pay URI
            // is retained for same-device app intent buttons.
            if (
                $imageContent === ''
                || strlen($imageContent) > 4096
                || !str_starts_with(strtolower($imageContent), 'upi://pay?')
            ) {
                $imageContent = '';
            }

            $pdo->prepare(
                'UPDATE panel_store_orders SET razorpay_qr_id=?,qr_image_url=?,last_error=\'\' WHERE id=?'
            )->execute([$qrId, $imageUrl, $orderId]);
        } catch (Throwable $e) {
            $message = substr(trim($e->getMessage()) ?: 'QR creation failed.', 0, 240);
            $pdo->prepare(
                "UPDATE panel_store_orders SET status='failed',last_error=? WHERE id=?"
            )->execute([$message, $orderId]);
            throw $e;
        }

        $order = self::orderByToken($token);
        // Ephemeral only: panel-buy.php stores this in the current checkout
        // session. It is never returned from publicOrder() or persisted in DB.
        $order['qr_image_content'] = $imageContent;
        return $order;
    }

    public static function refreshOrder(string $token): array
    {
        self::prepareStorage();
        $order = self::orderByToken($token);

        if (($order['status'] ?? '') === 'fulfilled') return $order;
        if (($order['status'] ?? '') === 'failed') return $order;

        if (
            ($order['status'] ?? '') === 'pending'
            && !empty($order['qr_expires_at'])
            && strtotime((string)$order['qr_expires_at']) <= time()
        ) {
            Database::pdo()->prepare(
                "UPDATE panel_store_orders SET status='expired' WHERE id=? AND status='pending'"
            )->execute([(int)$order['id']]);
            $order = self::orderByToken($token);
        }

        $qrId = trim((string)($order['razorpay_qr_id'] ?? ''));
        if ($qrId === '' || !in_array((string)$order['status'], ['pending','expired'], true)) {
            return $order;
        }

        $payments = self::razorpayRequest(
            'GET',
            '/v1/payments/qr_codes/'.rawurlencode($qrId).'/payments?count=100'
        );

        foreach (($payments['items'] ?? []) as $payment) {
            if (!is_array($payment)) continue;
            if (($payment['status'] ?? '') !== 'captured') continue;
            if (($payment['currency'] ?? '') !== 'INR') continue;
            if ((int)($payment['amount'] ?? -1) !== (int)$order['amount_paise']) continue;

            $paymentId = trim((string)($payment['id'] ?? ''));
            if ($paymentId === '') continue;

            return self::fulfill((int)$order['id'], $paymentId);
        }

        return $order;
    }

    private static function fulfill(int $orderId, string $paymentId): array
    {
        $pdo = Database::pdo();
        $pdo->beginTransaction();
        try {
            $q = $pdo->prepare('SELECT * FROM panel_store_orders WHERE id=? LIMIT 1 FOR UPDATE');
            $q->execute([$orderId]);
            $order = $q->fetch();
            if (!$order) throw new RuntimeException('Purchase order not found.');
            if ((string)$order['status'] === 'fulfilled') {
                $pdo->commit();
                return self::orderByToken((string)$order['public_token']);
            }

            $duplicate = $pdo->prepare(
                'SELECT id FROM panel_store_orders WHERE payment_id=? AND id<>? LIMIT 1'
            );
            $duplicate->execute([$paymentId, $orderId]);
            if ($duplicate->fetchColumn()) {
                throw new RuntimeException('This Razorpay payment is already attached to another order.');
            }

            $owner = $pdo->query(
                "SELECT id FROM users WHERE role='owner' AND status='active' ORDER BY id ASC LIMIT 1 FOR UPDATE"
            )->fetch();
            if (!$owner) throw new RuntimeException('No active Owner account is available to issue panel access.');
            $ownerId = (int)$owner['id'];

            $months = (int)$order['plan_months'];
            if (!in_array($months, [1,2,3], true)) {
                throw new RuntimeException('Invalid stored rental duration.');
            }
            $rentalExpiry = (string)$pdo->query(
                'SELECT DATE_ADD(NOW(),INTERVAL '.$months.' MONTH)'
            )->fetchColumn();

            $appName = 'Rental API #'.$orderId;
            $endpointToken = 'rent-'.bin2hex(random_bytes(16));
            $pdo->prepare(
                "INSERT INTO app_registry(name,endpoint_token,notes,status,is_official,created_by)
                 VALUES(?,?,?,'active',0,?)"
            )->execute([
                $appName,
                $endpointToken,
                'Auto-created for paid panel rental order #'.$orderId.'.',
                $ownerId,
            ]);
            $appId = (int)$pdo->lastInsertId();

            $referralId = 0;
            $referralCode = '';
            for ($attempt = 0; $attempt < 8; $attempt++) {
                $referralCode = 'TD-ADMIN-'.strtoupper(bin2hex(random_bytes(6)));
                try {
                    $pdo->prepare(
                        "INSERT INTO referral_invites(code,created_by,role,grant_balance,status,expires_at)
                         VALUES(?,?,'admin',0,'pending',?)"
                    )->execute([$referralCode, $ownerId, $rentalExpiry]);
                    $referralId = (int)$pdo->lastInsertId();
                    break;
                } catch (\PDOException $e) {
                    if ($e->getCode() !== '23000') throw $e;
                }
            }
            if ($referralId <= 0) {
                throw new RuntimeException('Could not create a unique Admin referral.');
            }

            $pdo->prepare(
                'INSERT INTO referral_invite_limits(referral_id,max_registrations,used_count,updated_by) VALUES(?,1,0,?)'
            )->execute([$referralId, $ownerId]);
            $pdo->prepare(
                'INSERT INTO referral_app_access(referral_id,app_id) VALUES(?,?)'
            )->execute([$referralId, $appId]);

            $pdo->prepare(
                "UPDATE panel_store_orders
                 SET status='fulfilled',payment_id=?,app_id=?,referral_id=?,paid_at=NOW(),rental_expires_at=?,last_error=''
                 WHERE id=?"
            )->execute([
                $paymentId,
                $appId,
                $referralId,
                $rentalExpiry,
                $orderId,
            ]);

            $pdo->commit();

            try {
                Security::audit($ownerId, 'panel_store_purchase_fulfilled', [
                    'order_id'=>$orderId,
                    'payment_id'=>$paymentId,
                    'plan_months'=>$months,
                    'amount_paise'=>(int)$order['amount_paise'],
                    'app_id'=>$appId,
                    'referral_id'=>$referralId,
                    'rental_expires_at'=>$rentalExpiry,
                ]);
            } catch (Throwable) {
            }

            return self::orderByToken((string)$order['public_token']);
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            throw $e;
        }
    }

    public static function orderByToken(string $token): array
    {
        if (!preg_match('/^[a-f0-9]{64}$/', $token)) {
            throw new RuntimeException('Invalid purchase token.');
        }
        self::prepareStorage();

        $q = Database::pdo()->prepare(
            "SELECT o.*,a.name AS app_name,a.endpoint_token,
                    r.code AS referral_code,r.status AS referral_status,r.used_by
             FROM panel_store_orders o
             LEFT JOIN app_registry a ON a.id=o.app_id
             LEFT JOIN referral_invites r ON r.id=o.referral_id
             WHERE o.public_token=? LIMIT 1"
        );
        $q->execute([$token]);
        $row = $q->fetch();
        if (!$row) throw new RuntimeException('Purchase order not found.');
        return self::decorate($row);
    }

    private static function decorate(array $row): array
    {
        $row['id'] = (int)$row['id'];
        $row['plan_months'] = (int)$row['plan_months'];
        $row['amount_paise'] = (int)$row['amount_paise'];
        $row['app_id'] = isset($row['app_id']) ? (int)$row['app_id'] : null;
        $row['referral_id'] = isset($row['referral_id']) ? (int)$row['referral_id'] : null;
        $row['used_by'] = isset($row['used_by']) ? (int)$row['used_by'] : null;

        if (!empty($row['endpoint_token'])) {
            $row['endpoint_url'] = AppRegistry::endpointUrl([
                'id'=>$row['app_id'],
                'endpoint_token'=>$row['endpoint_token'],
                'is_official'=>0,
            ]);
        } else {
            $row['endpoint_url'] = '';
        }
        return $row;
    }

    public static function publicOrder(array $order): array
    {
        return [
            'status'=>(string)$order['status'],
            'plan_months'=>(int)$order['plan_months'],
            'amount_paise'=>(int)$order['amount_paise'],
            'mode'=>(string)$order['razorpay_mode'],
            'qr_image_url'=>(string)$order['qr_image_url'],
            'qr_expires_at'=>$order['qr_expires_at'],
            'payment_id'=>$order['payment_id'],
            'referral_code'=>$order['referral_code'],
            'referral_status'=>$order['referral_status'],
            'endpoint_url'=>$order['endpoint_url'],
            'rental_expires_at'=>$order['rental_expires_at'],
            'error'=>$order['last_error'] ?: null,
        ];
    }

    public static function recentOrders(int $limit = 50): array
    {
        self::prepareStorage();
        $limit = max(1, min(200, $limit));
        return Database::pdo()->query(
            "SELECT o.*,r.code AS referral_code,r.used_by,a.name AS app_name
             FROM panel_store_orders o
             LEFT JOIN referral_invites r ON r.id=o.referral_id
             LEFT JOIN app_registry a ON a.id=o.app_id
             ORDER BY o.id DESC LIMIT {$limit}"
        )->fetchAll() ?: [];
    }

    public static function handleWebhook(string $rawBody, string $signature): bool
    {
        self::prepareStorage();
        $secret = trim((string)(getenv('RAZORPAY_WEBHOOK_SECRET') ?: ''));
        if ($secret === '') {
            throw new RuntimeException('Razorpay webhook secret is not configured.');
        }
        if (!preg_match('/^[a-fA-F0-9]{64}$/', $signature)) {
            throw new RuntimeException('Invalid Razorpay webhook signature.');
        }

        $expected = hash_hmac('sha256', $rawBody, $secret);
        if (!hash_equals($expected, strtolower($signature))) {
            throw new RuntimeException('Invalid Razorpay webhook signature.');
        }

        $payload = json_decode($rawBody, true);
        if (!is_array($payload)) return false;

        $event = (string)($payload['event'] ?? '');
        if (!in_array($event, ['qr_code.credited','payment.captured'], true)) {
            return false;
        }

        $qrId = trim((string)($payload['payload']['qr_code']['entity']['id'] ?? ''));
        if ($qrId === '') return false;

        $q = Database::pdo()->prepare(
            'SELECT public_token FROM panel_store_orders WHERE razorpay_qr_id=? LIMIT 1'
        );
        $q->execute([$qrId]);
        $token = (string)($q->fetchColumn() ?: '');
        if ($token === '') return false;

        self::refreshOrder($token);
        return true;
    }

    private static function razorpayRequest(string $method, string $path, ?array $body = null): array
    {
        if (!function_exists('curl_init')) {
            throw new RuntimeException('PHP cURL extension is required for Razorpay.');
        }

        $keyId = trim((string)(getenv('RAZORPAY_KEY_ID') ?: ''));
        $keySecret = trim((string)(getenv('RAZORPAY_KEY_SECRET') ?: ''));
        if ($keyId === '' || $keySecret === '') {
            throw new RuntimeException('Razorpay API credentials are missing.');
        }
        if (!preg_match('/^rzp_(?:test|live)_[A-Za-z0-9]+$/', $keyId)) {
            throw new RuntimeException('Razorpay Key ID format is invalid.');
        }

        $ch = curl_init('https://api.razorpay.com'.$path);
        if ($ch === false) throw new RuntimeException('Could not initialise Razorpay request.');

        $headers = ['Accept: application/json'];
        if ($body !== null) $headers[] = 'Content-Type: application/json';

        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER=>true,
            CURLOPT_CUSTOMREQUEST=>$method,
            CURLOPT_HTTPHEADER=>$headers,
            CURLOPT_USERPWD=>$keyId.':'.$keySecret,
            CURLOPT_HTTPAUTH=>CURLAUTH_BASIC,
            CURLOPT_CONNECTTIMEOUT=>10,
            CURLOPT_TIMEOUT=>25,
            CURLOPT_SSL_VERIFYPEER=>true,
            CURLOPT_SSL_VERIFYHOST=>2,
        ]);
        if ($body !== null) {
            curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($body, JSON_THROW_ON_ERROR));
        }

        $raw = curl_exec($ch);
        if ($raw === false) {
            $error = curl_error($ch);
            curl_close($ch);
            throw new RuntimeException('Razorpay connection failed: '.$error);
        }
        $http = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        $json = json_decode((string)$raw, true);
        if (!is_array($json)) {
            throw new RuntimeException('Razorpay returned an invalid response.');
        }
        if ($http < 200 || $http >= 300) {
            $description = trim((string)($json['error']['description'] ?? $json['error']['reason'] ?? 'Razorpay API request failed.'));
            throw new RuntimeException(substr('Razorpay: '.$description, 0, 240));
        }
        return $json;
    }
}
