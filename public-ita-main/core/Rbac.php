<?php
declare(strict_types=1);


class Rbac
{
    
    private static $cachedPermissions = null;

    public static function currentRoleId(): int
    {
        if (!empty($_SESSION['role_id'])) {
            return (int)$_SESSION['role_id'];
        }
        
        if (!empty($_SESSION['role']) && is_numeric($_SESSION['role'])) {
            return (int)$_SESSION['role'];
        }
        return 0;
    }

    public static function currentRoleCode(): string
    {
        if (!empty($_SESSION['role_code'])) {
            return (string)$_SESSION['role_code'];
        }
        switch (self::currentRoleId()) {
            case 1:
                return 'super_admin';
            case 2:
                return 'ita_committee';
            case 3:
                return 'department_uploader';
            case 4:
                return 'auditor_viewer';
            default:
                return 'guest';
        }
    }

    public static function currentRoleName(): string
    {
        if (!empty($_SESSION['role_name'])) {
            return (string)$_SESSION['role_name'];
        }
        switch (self::currentRoleId()) {
            case 1:
                return 'ผู้ดูแลระบบสูงสุด';
            case 2:
                return 'คณะกรรมการ ITA';
            case 3:
                return 'ผู้รับผิดชอบกลุ่มงาน';
            case 4:
                return 'ผู้ตรวจสอบ/ผู้บริหาร';
            default:
                return 'ผู้ใช้งานทั่วไป';
        }
    }

    public static function getPermissions(PDO $conn, ?int $roleId = null): array
    {
        $rid = $roleId ?? self::currentRoleId();
        if ($rid <= 0) {
            return [];
        }
        if ($roleId === null && self::$cachedPermissions !== null) {
            return self::$cachedPermissions;
        }

        try {
            $stmt = $conn->prepare(
                "SELECT p.perm_key
                 FROM ita_role_permissions rp
                 INNER JOIN ita_permissions p ON p.id = rp.permission_id
                 WHERE rp.role_id = :rid"
            );
            $stmt->execute([':rid' => $rid]);
            $perms = $stmt->fetchAll(PDO::FETCH_COLUMN);
        } catch (Throwable $e) {
            
            $perms = ($rid === 1) ? ['*'] : ['kpi.manage', 'moit.manage', 'ita.upload', 'ita.edit', 'ita.delete'];
        }

        if ($roleId === null) {
            self::$cachedPermissions = $perms;
        }
        return $perms;
    }

    public static function can(PDO $conn, string $permKey): bool
    {
        if (empty($_SESSION['id'])) {
            return false;
        }
        
        if (self::currentRoleId() === 1 || self::currentRoleCode() === 'super_admin') {
            return true;
        }
        $perms = self::getPermissions($conn);
        return in_array('*', $perms, true) || in_array($permKey, $perms, true);
    }

    public static function requirePermission(PDO $conn, string $permKey, bool $isJson = false): void
    {
        if (!self::can($conn, $permKey)) {
            AuditLogger::log(
                $conn,
                'ACCESS_DENIED',
                'rbac',
                null,
                "ไม่มีสิทธิ์เข้าถึงคำสั่ง: {$permKey}",
                null,
                ['required_permission' => $permKey],
                'DENIED'
            );
            if ($isJson) {
                Helpers::jsonResponse([
                    'success' => false,
                    'message' => 'บัญชีของคุณไม่มีสิทธิ์ในการดำเนินการนี้ (' . $permKey . ')',
                ], 403);
            }
            Helpers::setFlash('error', 'คุณไม่มีสิทธิ์เข้าถึงหรือดำเนินการในส่วนนี้');
            Helpers::redirect('index.php');
        }
    }

    public static function clearCache(): void
    {
        self::$cachedPermissions = null;
    }
}

