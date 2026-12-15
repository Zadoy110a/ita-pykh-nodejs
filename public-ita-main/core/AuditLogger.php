<?php
declare(strict_types=1);


class AuditLogger
{
    public static function log(
        PDO $conn,
        string $action,
        string $module,
        ?string $recordId = null,
        string $summary = '',
        ?array $oldValues = null,
        ?array $newValues = null,
        string $status = 'SUCCESS',
        ?int $overrideUserId = null,
        ?string $overrideUsername = null,
        ?string $overrideRole = null
    ): void {
        try {
            $userId = $overrideUserId ?? (isset($_SESSION['id']) ? (int)$_SESSION['id'] : null);
            $username = $overrideUsername ?? (string)($_SESSION['username'] ?? 'guest');
            $roleCode = $overrideRole ?? (string)($_SESSION['role_code'] ?? ($_SESSION['role'] ?? 'guest'));

            $stmt = $conn->prepare(
                "INSERT INTO ita_audit_logs
                 (user_id, username, role_code, action, module, record_id, summary, old_values, new_values, ip_address, user_agent, request_method, request_uri, status, created_at)
                 VALUES
                 (:user_id, :username, :role_code, :action, :module, :record_id, :summary, :old_values, :new_values, :ip, :ua, :method, :uri, :status, NOW())"
            );

            $stmt->execute([
                ':user_id'    => $userId ?: null,
                ':username'   => mb_substr($username, 0, 120),
                ':role_code'  => mb_substr($roleCode, 0, 50),
                ':action'     => mb_substr(strtoupper($action), 0, 50),
                ':module'     => mb_substr($module, 0, 50),
                ':record_id'  => $recordId !== null ? mb_substr($recordId, 0, 64) : null,
                ':summary'    => mb_substr($summary, 0, 500),
                ':old_values' => $oldValues !== null ? json_encode(self::redactSensitive($oldValues), JSON_UNESCAPED_UNICODE) : null,
                ':new_values' => $newValues !== null ? json_encode(self::redactSensitive($newValues), JSON_UNESCAPED_UNICODE) : null,
                ':ip'         => Helpers::clientIp(),
                ':ua'         => Helpers::userAgent(),
                ':method'     => mb_substr((string)($_SERVER['REQUEST_METHOD'] ?? 'CLI'), 0, 10),
                ':uri'        => mb_substr((string)($_SERVER['REQUEST_URI'] ?? ''), 0, 500),
                ':status'     => mb_substr(strtoupper($status), 0, 20),
            ]);
        } catch (Throwable $e) {
            
            error_log('[ITA AUDIT ERROR] ' . $e->getMessage());
        }
    }

    private static function redactSensitive(array $data): array
    {
        $sensitive = ['password', 'pass', 'pwd', '_csrf', 'token', 'secret'];
        foreach ($data as $k => $v) {
            $lk = strtolower((string)$k);
            foreach ($sensitive as $s) {
                if (strpos($lk, $s) !== false) {
                    $data[$k] = '[REDACTED]';
                    continue 2;
                }
            }
            if (is_array($v)) {
                $data[$k] = self::redactSensitive($v);
            }
        }
        return $data;
    }
}

