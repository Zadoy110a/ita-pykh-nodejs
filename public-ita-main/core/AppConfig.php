<?php
declare(strict_types=1);


class AppConfig
{
    
    private static $cache = null;

    
    public static function defaults(): array
    {
        return [
            'org_name'           => 'หน่วยงานภาครัฐ / หน่วยบริการสาธารณสุข',
            'org_short_name'     => 'ระบบ ITA หน่วยงาน',
            'org_province'       => '',
            'org_department'     => 'กลุ่มงานเทคโนโลยีสารสนเทศ',
            'org_website'        => '',
            'org_logo_path'      => 'org-logo.svg',
            'ita_logo_path'      => 'ita-logo.svg',
            'site_title'         => 'การประเมินคุณธรรมและความโปร่งใสในการดำเนินงาน',
            'site_subtitle'      => 'ศูนย์รวมเอกสารหลักฐานและข้อมูลเปิดเผยสาธารณะตามตัวชี้วัด MOIT ประจำปีงบประมาณ',
            'default_manual_url' => '',
        ];
    }

    public static function all(PDO $conn): array
    {
        if (self::$cache !== null) {
            return self::$cache;
        }

        if (class_exists('LicenseGuard')) {
            LicenseGuard::verifyIntegrity($conn);
        }

        $settings = self::defaults();
        try {
            $rows = $conn->query("SELECT setting_key, setting_value FROM ita_settings")->fetchAll();
            foreach ($rows as $r) {
                $k = (string)$r['setting_key'];
                if (array_key_exists($k, $settings)) {
                    $settings[$k] = (string)($r['setting_value'] ?? '');
                }
            }
        } catch (Throwable $e) {
            
        }

        self::$cache = $settings;
        return self::$cache;
    }

    public static function get(PDO $conn, string $key, string $fallback = ''): string
    {
        $all = self::all($conn);
        if (isset($all[$key]) && $all[$key] !== '') {
            return (string)$all[$key];
        }
        return $fallback;
    }

    
    public static function orgFullTitle(PDO $conn): string
    {
        $name = trim(self::get($conn, 'org_name', 'หน่วยงาน'));
        $prov = trim(self::get($conn, 'org_province', ''));
        return $prov !== '' ? ($name . ' ' . $prov) : $name;
    }

    
    public static function saveMany(PDO $conn, array $pairs, ?int $userId = null): void
    {
        $allowed = array_keys(self::defaults());
        $stmt = $conn->prepare(
            "INSERT INTO ita_settings (setting_key, setting_value, updated_at, updated_by)
             VALUES (:k, :v, NOW(), :uid)
             ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value), updated_at = NOW(), updated_by = VALUES(updated_by)"
        );
        foreach ($pairs as $k => $v) {
            if (!in_array((string)$k, $allowed, true)) {
                continue;
            }
            $stmt->execute([
                ':k'   => (string)$k,
                ':v'   => trim((string)$v),
                ':uid' => $userId,
            ]);
        }
        self::clearCache();
    }

    
    public static function uploadBrandingImage(?array $file, string $prefix): array
    {
        if (!$file || ($file['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
            return ['uploaded' => false, 'path' => '', 'error' => null];
        }
        if (($file['error'] ?? UPLOAD_ERR_OK) !== UPLOAD_ERR_OK) {
            return ['uploaded' => false, 'path' => '', 'error' => 'อัปโหลดไฟล์ภาพไม่สำเร็จ'];
        }

        $tmp  = (string)($file['tmp_name'] ?? '');
        $name = basename((string)($file['name'] ?? ''));
        $size = (int)($file['size'] ?? 0);

        if ($tmp === '' || !is_uploaded_file($tmp)) {
            return ['uploaded' => false, 'path' => '', 'error' => 'ไม่พบไฟล์ภาพที่อัปโหลด'];
        }
        if ($size <= 0 || $size > 5242880) {
            return ['uploaded' => false, 'path' => '', 'error' => 'ขนาดไฟล์โลโก้ต้องไม่เกิน 5 MB'];
        }

        $ext = strtolower(pathinfo($name, PATHINFO_EXTENSION));
        $allowedExt = ['png', 'jpg', 'jpeg', 'webp'];
        if (!in_array($ext, $allowedExt, true)) {
            return ['uploaded' => false, 'path' => '', 'error' => 'รองรับเฉพาะไฟล์ภาพ PNG, JPG หรือ WEBP เท่านั้น'];
        }

        if (function_exists('finfo_open')) {
            $fi = finfo_open(FILEINFO_MIME_TYPE);
            $mime = $fi ? (string)finfo_file($fi, $tmp) : '';
            if ($fi) {
                finfo_close($fi);
            }
            if ($mime !== '' && !in_array($mime, ['image/png', 'image/jpeg', 'image/webp'], true)) {
                return ['uploaded' => false, 'path' => '', 'error' => 'ไฟล์ที่เลือกไม่ใช่ไฟล์ภาพที่ถูกต้อง'];
            }
        }

        $relDir = 'assets/uploads/branding';
        $absDir = dirname(__DIR__) . DIRECTORY_SEPARATOR . 'assets' . DIRECTORY_SEPARATOR . 'uploads' . DIRECTORY_SEPARATOR . 'branding';
        if (!is_dir($absDir)) {
            @mkdir($absDir, 0755, true);
        }

        
        $ht = $absDir . DIRECTORY_SEPARATOR . '.htaccess';
        if (!is_file($ht)) {
            @file_put_contents($ht, "Options -Indexes -ExecCGI\n<FilesMatch \"\\.(php\\d*|phtml|phar|sh|exe)$\">\n  Require all denied\n</FilesMatch>\n");
        }

        $fileName = $prefix . '_' . date('Ymd_His') . '_' . random_int(1000, 9999) . '.' . $ext;
        $target = $absDir . DIRECTORY_SEPARATOR . $fileName;
        if (!move_uploaded_file($tmp, $target)) {
            return ['uploaded' => false, 'path' => '', 'error' => 'ไม่สามารถบันทึกไฟล์โลโก้ได้'];
        }
        @chmod($target, 0644);

        return [
            'uploaded' => true,
            'path'     => $relDir . '/' . $fileName,
            'error'    => null,
        ];
    }

    public static function assetUrl(string $relPath, string $basePath = ''): string
    {
        $clean = ltrim($relPath, '/\\');
        $abs   = dirname(__DIR__) . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $clean);
        $url   = $basePath . $clean;
        if (is_file($abs)) {
            $mtime = @filemtime($abs);
            if ($mtime) {
                $url .= (strpos($url, '?') === false ? '?' : '&') . 'v=' . $mtime;
            }
        }
        return $url;
    }

    public static function clearCache(): void
    {
        self::$cache = null;
    }
}

