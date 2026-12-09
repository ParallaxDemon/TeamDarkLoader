<?php
declare(strict_types=1);

namespace TeamDark\Panel;

use PDOException;
use RuntimeException;
use Throwable;

final class TenantControl
{
    private static bool $storageReady = false;

    public static function prepareStorage(): void
    {
        if (self::$storageReady) return;

        Database::pdo()->exec(
            "CREATE TABLE IF NOT EXISTS app_tenant_settings (
                app_id BIGINT UNSIGNED NOT NULL PRIMARY KEY,
                maintenance_enabled TINYINT(1) NOT NULL DEFAULT 0,
                maintenance_message VARCHAR(180) NOT NULL DEFAULT 'API under maintenance',
                key_pattern VARCHAR(96) NOT NULL DEFAULT 'Team-Dark-{RANDOM}',
                key_random_length TINYINT UNSIGNED NOT NULL DEFAULT 16,
                updated_by BIGINT UNSIGNED NULL,
                created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
                updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                INDEX idx_tenant_updated_by(updated_by)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
        );

        self::$storageReady = true;
    }

    public static function tenantForUserId(int $userId, bool $activeOnly = true): ?array
    {
        if ($userId <= 0) return null;

        try {
            self::prepareStorage();
            $sql = "SELECT o.id AS order_id,o.app_id,o.rental_expires_at,o.plan_months,
                           a.name,a.endpoint_token,a.notes,a.status,a.is_official,
                           r.id AS referral_id,r.code AS referral_code,r.used_by
                    FROM panel_store_orders o
                    JOIN referral_invites r ON r.id=o.referral_id
                    JOIN app_registry a ON a.id=o.app_id
                    WHERE o.status='fulfilled'
                      AND r.used_by=?
                      AND o.app_id IS NOT NULL
                      AND a.is_official=0";
            if ($activeOnly) {
                $sql .= " AND o.rental_expires_at IS NOT NULL AND o.rental_expires_at>NOW()";
            }
            $sql .= ' ORDER BY o.id DESC LIMIT 1';

            $q = Database::pdo()->prepare($sql);
            $q->execute([$userId]);
            $row = $q->fetch();
            return $row ?: null;
        } catch (PDOException $e) {
            if (($e->errorInfo[1] ?? 0) === 1146) return null;
            throw $e;
        }
    }

    public static function tenantForActor(array $actor, bool $activeOnly = true): ?array
    {
        if (($actor['role'] ?? '') !== 'admin') return null;
        return self::tenantForUserId((int)($actor['id'] ?? 0), $activeOnly);
    }

    public static function hasUnlimitedBalance(array $actor): bool
    {
        if (($actor['role'] ?? '') === 'owner') return true;
        return self::tenantForActor($actor, true) !== null;
    }

    public static function requireTenant(array $actor): array
    {
        $tenant = self::tenantForActor($actor, true);
        if (!$tenant) {
            throw new RuntimeException('Active purchased panel access is required.');
        }
        return $tenant;
    }

    public static function settingsForApp(int $appId): array
    {
        self::prepareStorage();
        $defaults = [
            'maintenance_enabled'=>false,
            'maintenance_message'=>'API under maintenance',
            'key_pattern'=>'Team-Dark-{RANDOM}',
            'key_random_length'=>16,
        ];
        if ($appId <= 0) return $defaults;

        $q = Database::pdo()->prepare(
            'SELECT maintenance_enabled,maintenance_message,key_pattern,key_random_length FROM app_tenant_settings WHERE app_id=? LIMIT 1'
        );
        $q->execute([$appId]);
        $row = $q->fetch();
        if (!$row) return $defaults;

        return [
            'maintenance_enabled'=>(bool)$row['maintenance_enabled'],
            'maintenance_message'=>(string)$row['maintenance_message'],
            'key_pattern'=>(string)$row['key_pattern'],
            'key_random_length'=>(int)$row['key_random_length'],
        ];
    }

    public static function maintenanceForApp(int $appId): array
    {
        $settings = self::settingsForApp($appId);
        return [
            'enabled'=>(bool)$settings['maintenance_enabled'],
            'message'=>trim((string)$settings['maintenance_message']) ?: 'API under maintenance',
        ];
    }

    public static function keyFormatForApp(int $appId): array
    {
        $settings = self::settingsForApp($appId);
        $pattern = (string)$settings['key_pattern'];
        $marker = '{RANDOM}';
        $prefix = str_ends_with($pattern, $marker)
            ? substr($pattern, 0, -strlen($marker))
            : 'Team-Dark-';

        // Defensive compatibility with KeyManager::newLicense(). Old/bad rows
        // can never force the generator into an unexpected silent format.
        if (
            $prefix === ''
            || strlen($prefix) > 30
            || !preg_match('/^[A-Za-z0-9_-]+$/', $prefix)
        ) {
            $prefix = 'Team-Dark-';
            $pattern = 'Team-Dark-{RANDOM}';
        }

        return [
            'pattern'=>$pattern,
            'prefix'=>$prefix,
            'random_length'=>max(8, min(32, (int)$settings['key_random_length'])),
        ];
    }

    public static function saveOwnApiSettings(array $actor, array $input): array
    {
        $tenant = self::requireTenant($actor);
        $appId = (int)$tenant['app_id'];

        $name = trim((string)($input['name'] ?? ''));
        $notes = trim((string)($input['notes'] ?? ''));
        $maintenanceMessage = trim((string)($input['maintenance_message'] ?? 'API under maintenance'));
        $keyPattern = trim((string)($input['key_pattern'] ?? 'Team-Dark-{RANDOM}'));
        $randomLength = (int)($input['key_random_length'] ?? 16);
        $maintenance = isset($input['maintenance_enabled']) && (string)$input['maintenance_enabled'] === '1';

        if ($name === '' || strlen($name) > 80 || preg_match('/[\x00-\x1F\x7F]/', $name)) {
            throw new RuntimeException('API name must be 1-80 clean characters.');
        }
        if (strlen($notes) > 240) {
            throw new RuntimeException('API notes must be 240 characters or fewer.');
        }
        if ($maintenanceMessage === '' || strlen($maintenanceMessage) > 180 || preg_match('/[\x00-\x1F\x7F]/', $maintenanceMessage)) {
            throw new RuntimeException('Maintenance message must be 1-180 clean characters.');
        }
        self::validateKeyPattern($keyPattern, $randomLength);

        $pdo = Database::pdo();
        $pdo->beginTransaction();
        try {
            $fresh = self::tenantForUserId((int)$actor['id'], true);
            if (!$fresh || (int)$fresh['app_id'] !== $appId) {
                throw new RuntimeException('This API is no longer assigned to your active rental.');
            }

            $pdo->prepare(
                'UPDATE app_registry SET name=?,notes=? WHERE id=? AND is_official=0'
            )->execute([$name, $notes, $appId]);

            $pdo->prepare(
                "INSERT INTO app_tenant_settings(app_id,maintenance_enabled,maintenance_message,key_pattern,key_random_length,updated_by)
                 VALUES(?,?,?,?,?,?)
                 ON DUPLICATE KEY UPDATE
                   maintenance_enabled=VALUES(maintenance_enabled),
                   maintenance_message=VALUES(maintenance_message),
                   key_pattern=VALUES(key_pattern),
                   key_random_length=VALUES(key_random_length),
                   updated_by=VALUES(updated_by)"
            )->execute([
                $appId,
                $maintenance ? 1 : 0,
                $maintenanceMessage,
                $keyPattern,
                $randomLength,
                (int)$actor['id'],
            ]);

            $pdo->commit();
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            throw $e;
        }

        try {
            Security::audit((int)$actor['id'], 'tenant_api_settings_changed', [
                'app_id'=>$appId,
                'maintenance'=>$maintenance,
                'key_pattern'=>$keyPattern,
                'key_random_length'=>$randomLength,
            ]);
        } catch (Throwable) {
        }

        return self::tenantForUserId((int)$actor['id'], true) ?? $tenant;
    }

    public static function rotateOwnEndpoint(array $actor, string $prefix = ''): array
    {
        $tenant = self::requireTenant($actor);
        $appId = (int)$tenant['app_id'];
        $prefix = self::normalizeEndpointPrefix($prefix);
        $pdo = Database::pdo();

        for ($attempt = 0; $attempt < 8; $attempt++) {
            $token = ($prefix === '' ? 'rent' : $prefix).'-'.bin2hex(random_bytes(12));
            try {
                $q = $pdo->prepare(
                    'UPDATE app_registry SET endpoint_token=? WHERE id=? AND is_official=0'
                );
                $q->execute([$token, $appId]);
                if ($q->rowCount() !== 1) {
                    throw new RuntimeException('Application API not found.');
                }

                Security::audit((int)$actor['id'], 'tenant_api_endpoint_rotated', [
                    'app_id'=>$appId,
                ]);

                $get = $pdo->prepare('SELECT * FROM app_registry WHERE id=? LIMIT 1');
                $get->execute([$appId]);
                return $get->fetch() ?: [];
            } catch (PDOException $e) {
                if ($e->getCode() !== '23000') throw $e;
            }
        }

        throw new RuntimeException('Could not rotate your API endpoint.');
    }

    public static function actorOwnsApp(array $actor, int $appId): bool
    {
        if (($actor['role'] ?? '') === 'owner') return true;
        $tenant = self::tenantForActor($actor, true);
        return $tenant !== null && (int)$tenant['app_id'] === $appId;
    }

    private static function validateKeyPattern(string $pattern, int $randomLength): void
    {
        if ($randomLength < 8 || $randomLength > 32) {
            throw new RuntimeException('Random key length must be between 8 and 32 characters.');
        }
        if (!str_ends_with($pattern, '{RANDOM}') || substr_count($pattern, '{RANDOM}') !== 1) {
            throw new RuntimeException('Key format must end with {RANDOM}, for example TEAM-{RANDOM}.');
        }

        $prefix = substr($pattern, 0, -strlen('{RANDOM}'));
        if (
            $prefix === ''
            || strlen($prefix) > 30
            || !preg_match('/^[A-Za-z0-9_-]+$/', $prefix)
        ) {
            throw new RuntimeException('Key prefix must be 1-30 letters, numbers, dash or underscore.');
        }

        $generatedLength = strlen($prefix) + $randomLength;
        if ($generatedLength < 5 || $generatedLength > 80) {
            throw new RuntimeException('Generated keys must be 5-80 characters long.');
        }
    }

    private static function normalizeEndpointPrefix(string $prefix): string
    {
        $prefix = trim($prefix);
        if ($prefix === '') return '';
        if (
            strlen($prefix) > 24
            || !preg_match('/^[A-Za-z0-9](?:[A-Za-z0-9_-]{0,22}[A-Za-z0-9])?$/', $prefix)
        ) {
            throw new RuntimeException('Endpoint prefix must be 1-24 letters, numbers, dash or underscore.');
        }
        return $prefix;
    }
}
