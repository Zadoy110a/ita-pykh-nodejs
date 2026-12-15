<?php
declare(strict_types=1);


class DetectGuard
{
    private const RULES = [
        'SQL_INJECTION' => [
            'severity' => 'CRITICAL',
            'pattern'  => '/(\bUNION\s+(ALL\s+)?SELECT\b|\bSELECT\s+.+\s+FROM\s+information_schema\b|\bSLEEP\s*\(\s*\d+\s*\)|\bBENCHMARK\s*\(|\bLOAD_FILE\s*\(|\bINTO\s+OUTFILE\b|\bDROP\s+(TABLE|DATABASE)\b|(\%27|\')\s*(OR|AND)\s+[\'"]?\d+[\'"]?\s*=\s*[\'"]?\d+)/i',
        ],
        'XSS_PAYLOAD' => [
            'severity' => 'HIGH',
            'pattern'  => '/(<\s*script\b|javascript\s*:|vbscript\s*:|\bon(error|load|mouseover|focus|click|submit)\s*=|<\s*iframe\b|<\s*object\b|<\s*embed\b|document\.cookie|eval\s*\()/i',
        ],
        'PATH_TRAVERSAL' => [
            'severity' => 'HIGH',
            'pattern'  => '/(\.\.[\/\\\\]|\.\.%2f|\.\.%5c|%2e%2e[\/\\\\]|\/etc\/passwd|\/proc\/self|c:\\\\windows)/i',
        ],
        'RCE_PHP_WRAPPER' => [
            'severity' => 'CRITICAL',
            'pattern'  => '/(php:\/\/(input|filter|expect)|data:\/\/text|expect:\/\/|\b(system|shell_exec|passthru|exec|proc_open|popen)\s*\(|<\?php)/i',
        ],
        'NULL_BYTE_INJECTION' => [
            'severity' => 'HIGH',
            'pattern'  => '/(\x00|%00)/i',
        ],
    ];

    public static function sendSecurityHeaders(): void
    {
        if (headers_sent() || PHP_SAPI === 'cli') {
            return;
        }
        header_remove('X-Powered-By');
        header('X-Frame-Options: SAMEORIGIN');
        header('X-Content-Type-Options: nosniff');
        header('X-XSS-Protection: 1; mode=block');
        header('Referrer-Policy: strict-origin-when-cross-origin');
        header('Permissions-Policy: camera=(), microphone=(), geolocation=(), payment=()');
    }

    public static function inspect(?PDO $conn = null): void
    {
        if (PHP_SAPI === 'cli') {
            return;
        }

        
        $targets = [
            'URI'    => (string)($_SERVER['REQUEST_URI'] ?? ''),
            'QUERY'  => (string)($_SERVER['QUERY_STRING'] ?? ''),
            'GET'    => $_GET,
            'POST'   => $_POST,
            'COOKIE' => $_COOKIE,
        ];

        
        $skipKeys = ['_csrf', 'password', 'new_password', 'confirm_password'];

        foreach ($targets as $source => $value) {
            $hit = self::scanValue($value, $source, $skipKeys);
            if ($hit !== null) {
                self::logThreat($conn, $hit['rule'], $hit['severity'], $hit['snippet'], true);
                self::blockRequest($hit['rule']);
            }
        }
    }

    private static function scanValue($val, string $keyPath, array $skipKeys): ?array
    {
        if (is_array($val)) {
            foreach ($val as $k => $v) {
                if (in_array((string)$k, $skipKeys, true)) {
                    continue;
                }
                $res = self::scanValue($v, $keyPath . '.' . $k, $skipKeys);
                if ($res !== null) {
                    return $res;
                }
            }
            return null;
        }

        if (!is_string($val) || $val === '') {
            return null;
        }

        $decoded = rawurldecode($val);
        foreach (self::RULES as $ruleName => $cfg) {
            if (preg_match($cfg['pattern'], $val) || preg_match($cfg['pattern'], $decoded)) {
                return [
                    'rule'     => $ruleName,
                    'severity' => $cfg['severity'],
                    'snippet'  => mb_substr($keyPath . ': ' . $val, 0, 400),
                ];
            }
        }
        return null;
    }

    public static function logThreat(
        ?PDO $conn,
        string $rule,
        string $severity,
        string $snippet,
        bool $blocked = true
    ): void {
        if (!$conn instanceof PDO) {
            error_log("[ITA DETECT {$severity}] {$rule} | " . Helpers::clientIp() . " | {$snippet}");
            return;
        }
        try {
            $stmt = $conn->prepare(
                "INSERT INTO ita_waf_logs
                 (ip_address, rule_triggered, severity, request_method, request_uri, payload_snippet, user_agent, blocked, created_at)
                 VALUES
                 (:ip, :rule, :severity, :method, :uri, :snippet, :ua, :blocked, NOW())"
            );
            $stmt->execute([
                ':ip'       => Helpers::clientIp(),
                ':rule'     => mb_substr($rule, 0, 80),
                ':severity' => mb_substr($severity, 0, 20),
                ':method'   => mb_substr((string)($_SERVER['REQUEST_METHOD'] ?? 'GET'), 0, 10),
                ':uri'      => mb_substr((string)($_SERVER['REQUEST_URI'] ?? ''), 0, 500),
                ':snippet'  => mb_substr($snippet, 0, 500),
                ':ua'       => Helpers::userAgent(),
                ':blocked'  => $blocked ? 1 : 0,
            ]);
        } catch (Throwable $e) {
            error_log('[ITA DETECT LOG ERROR] ' . $e->getMessage());
        }
    }

    private static function blockRequest(string $rule): void
    {
        http_response_code(403);
        $accept = (string)($_SERVER['HTTP_ACCEPT'] ?? '');
        if ((defined('ITA_JSON_API') && ITA_JSON_API) || strpos($accept, 'application/json') !== false) {
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode([
                'success' => false,
                'message' => 'ไม่สามารถดำเนินการได้ เนื่องจากระบบตรวจพบลักษณะคำขอที่ไม่ปลอดภัย',
            ], JSON_UNESCAPED_UNICODE);
            exit;
        }
        header('Content-Type: text/html; charset=utf-8');
        echo '<!DOCTYPE html><html lang="th"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>ไม่สามารถดำเนินการได้ (403)</title></head><body style="font-family:sans-serif;background:#f8fafc;display:flex;align-items:center;justify-content:center;min-height:100vh;margin:0;"><div style="background:#fff;border:1px solid #e2e8f0;border-radius:4px;padding:32px;max-width:480px;text-align:center;box-shadow:0 4px 20px rgba(15,23,42,.06);"><h2 style="color:#dc2626;margin:0 0 12px;">ไม่สามารถดำเนินการได้</h2><p style="color:#334155;margin:0 0 18px;line-height:1.6;">ระบบตรวจพบลักษณะคำขอที่ไม่ปลอดภัยจึงระงับการดำเนินการนี้ชั่วคราว และได้บันทึกประวัติไว้เพื่อตรวจสอบแล้ว</p><a href="javascript:history.back()" style="display:inline-block;padding:10px 20px;background:linear-gradient(135deg,#0f294a 0%,#1d4ed8 55%,#0ea5e9 100%);color:#fff;text-decoration:none;border-radius:4px;">ย้อนกลับหน้าเดิม</a></div></body></html>';
        exit;
    }
}

