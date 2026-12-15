<?php
declare(strict_types=1);


class Auth
{
    private const MAX_ATTEMPTS = 5;
    private const LOCK_MINUTES = 15;

    public static function check(): bool
    {
        return !empty($_SESSION['id']) && (int)$_SESSION['id'] > 0 && Rbac::currentRoleId() > 0;
    }

    public static function user(): ?array
    {
        if (!self::check()) {
            return null;
        }
        return [
            'id'         => (int)$_SESSION['id'],
            'username'   => (string)($_SESSION['username'] ?? ''),
            'display'    => (string)($_SESSION['display'] ?? ''),
            'fullname'   => (string)($_SESSION['fullname'] ?? ''),
            'department' => (string)($_SESSION['department'] ?? ''),
            'role'       => (string)($_SESSION['role'] ?? ''),
            'role_id'    => Rbac::currentRoleId(),
            'role_code'  => Rbac::currentRoleCode(),
            'role_name'  => Rbac::currentRoleName(),
        ];
    }

    public static function requireLogin(bool $isJson = false, string $loginPath = '../ita_login.php'): void
    {
        if (!self::check()) {
            if ($isJson) {
                Helpers::jsonResponse([
                    'success' => false,
                    'message' => 'กรุณาเข้าสู่ระบบก่อนดำเนินการ',
                ], 401);
            }
            Helpers::setFlash('warning', 'กรุณาเข้าสู่ระบบเพื่อเข้าใช้งานส่วนจัดการ');
            Helpers::redirect($loginPath);
        }
    }

    
    public static function attempt(PDO $conn, string $username, string $password): array
    {
        $username = trim($username);
        if ($username === '' || $password === '') {
            return ['ok' => false, 'message' => 'กรุณากรอกชื่อผู้ใช้งานและรหัสผ่านให้ครบถ้วน'];
        }

        $stmt = $conn->prepare(
            "SELECT u.*, r.id AS resolved_role_id, r.code AS role_code, r.name_th AS role_name
             FROM ita_user u
             LEFT JOIN ita_roles r ON r.id = COALESCE(u.role_id, CAST(u.role AS UNSIGNED))
             WHERE u.username = :username
             LIMIT 1"
        );
        $stmt->execute([':username' => $username]);
        $user = $stmt->fetch();

        if (!$user) {
            AuditLogger::log($conn, 'LOGIN_FAILED', 'auth', null, "พยายามเข้าสู่ระบบด้วยชื่อผู้ใช้ที่ไม่มีอยู่: {$username}", null, null, 'FAILED', null, $username, 'guest');
            DetectGuard::logThreat($conn, 'AUTH_INVALID_USER', 'LOW', "username={$username}", false);
            return ['ok' => false, 'message' => 'ชื่อผู้ใช้งานหรือรหัสผ่านไม่ถูกต้อง'];
        }

        
        if (($user['status'] ?? 'N') !== 'Y') {
            AuditLogger::log($conn, 'LOGIN_BLOCKED', 'auth', (string)$user['id'], 'บัญชีถูกระงับการใช้งาน', null, null, 'DENIED', (int)$user['id'], $username, (string)($user['role_code'] ?? ''));
            return ['ok' => false, 'message' => 'บัญชีผู้ใช้งานนี้ถูกระงับการใช้งาน กรุณาติดต่อผู้ดูแลระบบ'];
        }

        
        if (!empty($user['locked_until'])) {
            $lockedUntil = strtotime((string)$user['locked_until']);
            if ($lockedUntil !== false && $lockedUntil > time()) {
                $minsLeft = (int)ceil(($lockedUntil - time()) / 60);
                DetectGuard::logThreat($conn, 'AUTH_LOCKOUT_ACTIVE', 'MEDIUM', "username={$username}", true);
                return ['ok' => false, 'message' => "บัญชีถูกล็อกชั่วคราวเนื่องจากรหัสผ่านผิดหลายครั้ง กรุณารออีก {$minsLeft} นาที"];
            }
        }

        $storedHash = (string)($user['password'] ?? '');
        $verified = false;
        $needsRehash = false;

        
        if (strpos($storedHash, '$2y$') === 0 || strpos($storedHash, '$2a$') === 0 || strpos($storedHash, '$argon2') === 0) {
            $verified = password_verify($password, $storedHash);
            if ($verified && password_needs_rehash($storedHash, PASSWORD_DEFAULT)) {
                $needsRehash = true;
            }
        } elseif (strlen($storedHash) === 40 && ctype_xdigit($storedHash)) {
            
            if (hash_equals(strtolower($storedHash), sha1($password))) {
                $verified = true;
                $needsRehash = true;
            }
        }

        if (!$verified) {
            $attempts = ((int)($user['failed_attempts'] ?? 0)) + 1;
            $lockUntil = null;
            if ($attempts >= self::MAX_ATTEMPTS) {
                $lockUntil = date('Y-m-d H:i:s', time() + (self::LOCK_MINUTES * 60));
                DetectGuard::logThreat($conn, 'AUTH_BRUTE_FORCE_LOCK', 'HIGH', "username={$username}, attempts={$attempts}", true);
            }
            $upd = $conn->prepare("UPDATE ita_user SET failed_attempts = :a, locked_until = :l WHERE id = :id");
            $upd->execute([':a' => $attempts, ':l' => $lockUntil, ':id' => (int)$user['id']]);

            AuditLogger::log($conn, 'LOGIN_FAILED', 'auth', (string)$user['id'], "รหัสผ่านไม่ถูกต้อง (ครั้งที่ {$attempts})", null, null, 'FAILED', (int)$user['id'], $username, (string)($user['role_code'] ?? ''));
            return ['ok' => false, 'message' => 'ชื่อผู้ใช้งานหรือรหัสผ่านไม่ถูกต้อง'];
        }

        $roleId = (int)($user['resolved_role_id'] ?? $user['role_id'] ?? $user['role'] ?? 0);
        if ($roleId < 1) {
            return ['ok' => false, 'message' => 'บัญชีของคุณยังไม่ได้รับการกำหนดสิทธิ์เข้าใช้งาน'];
        }

        
        if ($needsRehash) {
            $newHash = password_hash($password, PASSWORD_DEFAULT);
            $upd = $conn->prepare("UPDATE ita_user SET password = :p, role_id = :rid, failed_attempts = 0, locked_until = NULL, last_login_at = NOW() WHERE id = :id");
            $upd->execute([':p' => $newHash, ':rid' => $roleId, ':id' => (int)$user['id']]);
        } else {
            $upd = $conn->prepare("UPDATE ita_user SET failed_attempts = 0, locked_until = NULL, last_login_at = NOW() WHERE id = :id");
            $upd->execute([':id' => (int)$user['id']]);
        }

        
        if (session_status() === PHP_SESSION_ACTIVE && PHP_SAPI !== 'cli') {
            session_regenerate_id(true);
        }

        $displayName = trim((string)($user['display'] ?: $user['fullname'] ?: $user['username']));
        $_SESSION['id']         = (int)$user['id'];
        $_SESSION['username']   = (string)$user['username'];
        $_SESSION['display']    = $displayName;
        $_SESSION['name']       = (string)($user['name'] ?? '');
        $_SESSION['surname']    = (string)($user['surname'] ?? '');
        $_SESSION['fullname']   = (string)($user['fullname'] ?? $displayName);
        $_SESSION['department'] = (string)($user['department'] ?? '');
        $_SESSION['status']     = (string)($user['status'] ?? 'Y');
        $_SESSION['role']       = (string)$roleId; 
        $_SESSION['role_id']    = $roleId;
        $_SESSION['role_code']  = (string)($user['role_code'] ?? ($roleId === 1 ? 'super_admin' : 'ita_committee'));
        $_SESSION['role_name']  = (string)($user['role_name'] ?? 'ผู้ใช้งานระบบ');

        Rbac::clearCache();
        Csrf::token(); 

        AuditLogger::log($conn, 'LOGIN_SUCCESS', 'auth', (string)$user['id'], "เข้าสู่ระบบสำเร็จ ({$_SESSION['role_name']})");

        return ['ok' => true, 'message' => 'เข้าสู่ระบบสำเร็จ ยินดีต้อนรับ ' . $displayName];
    }

    public static function logout(PDO $conn): void
    {
        if (self::check()) {
            AuditLogger::log($conn, 'LOGOUT', 'auth', (string)$_SESSION['id'], 'ออกจากระบบเรียบร้อย');
        }
        $_SESSION = [];
        if (ini_get('session.use_cookies') && PHP_SAPI !== 'cli') {
            $params = session_get_cookie_params();
            setcookie(session_name(), '', time() - 42000, $params['path'], $params['domain'], (bool)$params['secure'], (bool)$params['httponly']);
        }
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_destroy();
        }
    }
}

