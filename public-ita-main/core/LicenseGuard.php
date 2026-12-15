<?php
declare(strict_types=1);


final class LicenseGuard
{
    private const PAYLOAD_B64 = 'eyJ0YWciOiJERVZFTE9QTUVOVCBCWSB3SVRzYU5VIF88IiwibmFtZSI6IuC4p+C4tOC4qeC4k+C4uCDguKjguKPguLXguYLguKLguJjguLIiLCJyb2xlIjoi4LiZ4Lix4LiB4Lin4Li04LiK4Liy4LiB4Liy4Lij4LiE4Lit4Lih4Lie4Li04Lin4LmA4LiV4Lit4Lij4LmMIiwib3JnIjoi4LiB4Lil4Li44LmI4Lih4LiH4Liy4LiZ4Liq4Li44LiC4Lig4Liy4Lie4LiU4Li04LiI4Li04LiX4Lix4LilIOC5guC4o+C4h+C4nuC4ouC4suC4muC4suC4peC4geC4oeC4peC4suC5hOC4quC4oiDguIjguLHguIfguKvguKfguLHguJTguIHguLLguKzguKrguLTguJnguJjguLjguYwiLCJsaWMiOiJNSVQifQ==';
    private const INTEGRITY_SHA256 = '0e952a955cb8a6b048a09be1c390c309f4ddad507cb0885953a2138270c3413b';
    private const BACKUP_CHUNKS = [
        'eyJ0YWciOiJERVZFTE9QTUVOVCBCWSB3SVRzYU5VIF88IiwibmFtZSI6IuC4p+C4tOC4qeC4k+C4uCDguKjguKPguLXguYLguKLguJjguLIiLCJyb2xlIjoi',
        '4LiZ4Lix4LiB4Lin4Li04LiK4Liy4LiB4Liy4Lij4LiE4Lit4Lih4Lie4Li04Lin4LmA4LiV4Lit4Lij4LmMIiwib3JnIjoi4LiB4Lil4Li44LmI4Lih4LiH',
        '4Liy4LiZ4Liq4Li44LiC4Lig4Liy4Lie4LiU4Li04LiI4Li04LiX4Lix4LilIOC5guC4o+C4h+C4nuC4ouC4suC4muC4suC4peC4geC4oeC4peC4suC5hOC4',
        'quC4oiDguIjguLHguIfguKvguKfguLHguJTguIHguLLguKzguKrguLTguJnguJjguLjguYwiLCJsaWMiOiJNSVQifQ==',
    ];

    
    private static $decoded = null;

    
    private static $integrityOk = null;

    
    public static function isDevEnvironment(): bool
    {
        return is_dir(dirname(__DIR__) . DIRECTORY_SEPARATOR . '.git');
    }

    public static function signatureHash(): string
    {
        return substr(self::INTEGRITY_SHA256, 0, 16);
    }

    public static function verifyIntegrity(?PDO $conn = null): bool
    {
        if (self::$integrityOk !== null) {
            return self::$integrityOk;
        }

        $raw = base64_decode(self::PAYLOAD_B64, true);
        if (!is_string($raw) || $raw === '') {
            self::$integrityOk = false;
            self::recordTamperSilent($conn, 'PAYLOAD_DECODE_FAILED');
            return false;
        }

        $computed = hash('sha256', $raw);
        if (!hash_equals(self::INTEGRITY_SHA256, $computed)) {
            self::$integrityOk = false;
            self::recordTamperSilent($conn, 'CHECKSUM_MISMATCH');
            return false;
        }

        $data = json_decode($raw, true);
        if (!is_array($data) || empty($data['tag']) || empty($data['name']) || empty($data['org'])) {
            self::$integrityOk = false;
            self::recordTamperSilent($conn, 'STRUCTURE_INVALID');
            return false;
        }

        $backupRaw = base64_decode(implode('', self::BACKUP_CHUNKS), true);
        if (!is_string($backupRaw) || !hash_equals(self::INTEGRITY_SHA256, hash('sha256', $backupRaw))) {
            self::$integrityOk = false;
            self::recordTamperSilent($conn, 'BACKUP_MISMATCH');
            return false;
        }

        self::$decoded = $data;
        self::$integrityOk = true;
        return true;
    }

    
    public static function metadata(): array
    {
        if (self::$decoded === null) {
            self::verifyIntegrity(null);
        }
        if (is_array(self::$decoded)) {
            return self::$decoded;
        }
        
        $backupRaw = base64_decode(implode('', self::BACKUP_CHUNKS), true);
        if (is_string($backupRaw) && hash_equals(self::INTEGRITY_SHA256, hash('sha256', $backupRaw))) {
            $fallback = json_decode($backupRaw, true);
            if (is_array($fallback)) {
                return $fallback;
            }
        }
        return ['tag' => '', 'name' => '', 'role' => '', 'org' => '', 'lic' => 'MIT'];
    }

    
    public static function renderFooterCredit(): string
    {
        $m = self::metadata();
        $tag  = htmlspecialchars((string)$m['tag'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $name = htmlspecialchars((string)$m['name'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $role = htmlspecialchars((string)$m['role'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $org  = htmlspecialchars((string)$m['org'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');

        $rawTag = (string)$m['tag'];
        if (stripos($rawTag, 'DEVELOPMENT BY ') === 0) {
            $prefix = htmlspecialchars(substr($rawTag, 0, 14), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
            $author = htmlspecialchars(trim(substr($rawTag, 14)), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
            $tagHtml = '<span class="ita-dev-prefix">' . $prefix . '</span> <span class="ita-dev-author">' . $author . '</span>';
        } else {
            $tagHtml = '<span>' . $tag . '</span>';
        }

        $sig = substr(self::INTEGRITY_SHA256, 0, 16);

        return '<div class="d-flex flex-column gap-1" data-ita-license="MIT" data-ita-sig="' . $sig . '">'
            . '<div class="ita-dev-badge">'
            . '<span class="ita-terminal-icon-fill" aria-hidden="true"><i data-lucide="terminal"></i></span>'
            . '<span>' . $tagHtml . '</span>'
            . '</div>'
            . '<div style="font-size:0.86rem;">'
            . '<span class="ita-dev-author">' . $name . '</span> <span class="text-muted fw-normal">| ' . $role . '</span>'
            . '</div>'
            . '<div class="text-muted" style="font-size:0.82rem;">' . $org . '</div>'
            . '</div>';
    }

    private static function recordTamperSilent(?PDO $conn, string $reason): void
    {
        if (self::isDevEnvironment()) {
            return;
        }
        error_log('[ITA LICENSE INTEGRITY] Verification failed: ' . $reason);
        if ($conn instanceof PDO && class_exists('AuditLogger')) {
            try {
                AuditLogger::log($conn, 'LICENSE_INTEGRITY', 'system', null, 'ตรวจพบความไม่สอดคล้องของข้อมูลลิขสิทธิ์ผู้พัฒนา (' . $reason . ')', null, null, 'WARNING');
            } catch (Throwable $e) {
                
            }
        }
    }
}

