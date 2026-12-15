<?php
declare(strict_types=1);


class MigrationRunner
{
    public static function run(PDO $conn): array
    {
        $log = [];

        
        $tables = [
            'ita_roles' => "CREATE TABLE IF NOT EXISTS `ita_roles` (
                `id` INT NOT NULL AUTO_INCREMENT,
                `code` VARCHAR(50) NOT NULL,
                `name_th` VARCHAR(120) NOT NULL,
                `name_en` VARCHAR(120) NOT NULL,
                `description` VARCHAR(255) NULL DEFAULT NULL,
                `level` TINYINT UNSIGNED NOT NULL DEFAULT 1,
                `is_system` TINYINT(1) NOT NULL DEFAULT 1,
                `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                PRIMARY KEY (`id`),
                UNIQUE KEY `uk_ita_roles_code` (`code`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci",

            'ita_permissions' => "CREATE TABLE IF NOT EXISTS `ita_permissions` (
                `id` INT NOT NULL AUTO_INCREMENT,
                `perm_key` VARCHAR(80) NOT NULL,
                `module` VARCHAR(50) NOT NULL,
                `label_th` VARCHAR(150) NOT NULL,
                PRIMARY KEY (`id`),
                UNIQUE KEY `uk_ita_permissions_key` (`perm_key`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci",

            'ita_role_permissions' => "CREATE TABLE IF NOT EXISTS `ita_role_permissions` (
                `role_id` INT NOT NULL,
                `permission_id` INT NOT NULL,
                PRIMARY KEY (`role_id`, `permission_id`),
                KEY `idx_rp_perm` (`permission_id`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci",

            'ita_departments' => "CREATE TABLE IF NOT EXISTS `ita_departments` (
                `id` INT NOT NULL AUTO_INCREMENT,
                `name` VARCHAR(200) NOT NULL,
                `code` VARCHAR(30) NULL DEFAULT NULL,
                `is_active` TINYINT(1) NOT NULL DEFAULT 1,
                `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                PRIMARY KEY (`id`),
                UNIQUE KEY `uk_ita_departments_name` (`name`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci",

            'ita_positions' => "CREATE TABLE IF NOT EXISTS `ita_positions` (
                `id` INT NOT NULL AUTO_INCREMENT,
                `name` VARCHAR(200) NOT NULL,
                `sort_order` INT NOT NULL DEFAULT 0,
                `is_active` TINYINT(1) NOT NULL DEFAULT 1,
                `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                PRIMARY KEY (`id`),
                UNIQUE KEY `uk_ita_positions_name` (`name`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci",

            'ita_audit_logs' => "CREATE TABLE IF NOT EXISTS `ita_audit_logs` (
                `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
                `user_id` INT NULL DEFAULT NULL,
                `username` VARCHAR(120) NOT NULL DEFAULT 'guest',
                `role_code` VARCHAR(50) NOT NULL DEFAULT 'guest',
                `action` VARCHAR(50) NOT NULL,
                `module` VARCHAR(50) NOT NULL,
                `record_id` VARCHAR(64) NULL DEFAULT NULL,
                `summary` VARCHAR(500) NULL DEFAULT NULL,
                `old_values` LONGTEXT NULL,
                `new_values` LONGTEXT NULL,
                `ip_address` VARCHAR(45) NOT NULL DEFAULT '127.0.0.1',
                `user_agent` VARCHAR(500) NULL DEFAULT NULL,
                `request_method` VARCHAR(10) NOT NULL DEFAULT 'GET',
                `request_uri` VARCHAR(500) NULL DEFAULT NULL,
                `status` VARCHAR(20) NOT NULL DEFAULT 'SUCCESS',
                `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                PRIMARY KEY (`id`),
                KEY `idx_audit_created` (`created_at`),
                KEY `idx_audit_user` (`user_id`),
                KEY `idx_audit_action` (`action`),
                KEY `idx_audit_module` (`module`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci",

            'ita_waf_logs' => "CREATE TABLE IF NOT EXISTS `ita_waf_logs` (
                `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
                `ip_address` VARCHAR(45) NOT NULL,
                `rule_triggered` VARCHAR(80) NOT NULL,
                `severity` VARCHAR(20) NOT NULL DEFAULT 'MEDIUM',
                `request_method` VARCHAR(10) NOT NULL DEFAULT 'GET',
                `request_uri` VARCHAR(500) NULL DEFAULT NULL,
                `payload_snippet` VARCHAR(500) NULL DEFAULT NULL,
                `user_agent` VARCHAR(500) NULL DEFAULT NULL,
                `blocked` TINYINT(1) NOT NULL DEFAULT 1,
                `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                PRIMARY KEY (`id`),
                KEY `idx_waf_created` (`created_at`),
                KEY `idx_waf_ip` (`ip_address`),
                KEY `idx_waf_rule` (`rule_triggered`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci",

            'ita_settings' => "CREATE TABLE IF NOT EXISTS `ita_settings` (
                `setting_key` VARCHAR(80) NOT NULL,
                `setting_value` TEXT NULL,
                `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                `updated_by` INT NULL DEFAULT NULL,
                PRIMARY KEY (`setting_key`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci",
        ];

        foreach ($tables as $name => $ddl) {
            $conn->exec($ddl);
            $log[] = "Ensured table: {$name}";
        }

        
        $alterMap = [
            'ita_user' => [
                'role_id'         => "INT NULL DEFAULT NULL AFTER `role`",
                'email'           => "VARCHAR(150) NULL DEFAULT NULL AFTER `department`",
                'phone'           => "VARCHAR(50) NULL DEFAULT NULL AFTER `email`",
                'position'        => "VARCHAR(150) NULL DEFAULT NULL AFTER `phone`",
                'last_login_at'   => "DATETIME NULL DEFAULT NULL AFTER `status`",
                'failed_attempts' => "INT NOT NULL DEFAULT 0 AFTER `last_login_at`",
                'locked_until'    => "DATETIME NULL DEFAULT NULL AFTER `failed_attempts`",
                'created_at'      => "DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP AFTER `locked_until`",
                'updated_at'      => "DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP AFTER `created_at`",
            ],
            'ita' => [
                'sort_code'      => "VARCHAR(32) NULL DEFAULT NULL AFTER `sort_ita`",
                'file_size'      => "BIGINT UNSIGNED NULL DEFAULT NULL AFTER `filetype`",
                'download_count' => "INT UNSIGNED NOT NULL DEFAULT 0 AFTER `file_size`",
                'uploaded_by'    => "INT NULL DEFAULT NULL AFTER `download_count`",
                'updated_by'     => "INT NULL DEFAULT NULL AFTER `uploaded_by`",
                'updated_at'     => "DATETIME NULL DEFAULT NULL AFTER `updated_by`",
            ],
            'ita_kpi' => [
                'sort_order' => "INT NOT NULL DEFAULT 0 AFTER `collapsed`",
                'created_by' => "INT NULL DEFAULT NULL AFTER `sort_order`",
                'updated_at' => "DATETIME NULL DEFAULT NULL AFTER `created_by`",
            ],
            'ita_moit' => [
                'sort_order' => "INT NOT NULL DEFAULT 0 AFTER `year`",
                'created_by' => "INT NULL DEFAULT NULL AFTER `sort_order`",
                'updated_at' => "DATETIME NULL DEFAULT NULL AFTER `created_by`",
            ],
            'ita_years' => [
                'manual_url'  => "VARCHAR(500) NULL DEFAULT NULL AFTER `status`",
                'is_default'  => "TINYINT(1) NOT NULL DEFAULT 0 AFTER `manual_url`",
                'description' => "VARCHAR(255) NULL DEFAULT NULL AFTER `is_default`",
            ],
        ];

        foreach ($alterMap as $table => $cols) {
            foreach ($cols as $col => $definition) {
                if (!self::columnExists($conn, $table, $col)) {
                    $conn->exec("ALTER TABLE `{$table}` ADD COLUMN `{$col}` {$definition}");
                    $log[] = "Added column {$table}.{$col}";
                }
            }
        }

        
        $indexes = [
            ['ita', 'idx_ita_year_moit_sort', '`year`, `moit`, `sort_ita`'],
            ['ita_kpi', 'idx_kpi_year', '`year`'],
            ['ita_moit', 'idx_moit_kpi_year', '`kpi`, `year`'],
        ];
        foreach ($indexes as [$tbl, $idxName, $colsSql]) {
            if (!self::indexExists($conn, $tbl, $idxName)) {
                $conn->exec("ALTER TABLE `{$tbl}` ADD INDEX `{$idxName}` ({$colsSql})");
                $log[] = "Added index {$tbl}.{$idxName}";
            }
        }

        
        $roles = [
            [1, 'super_admin',         'ผู้ดูแลระบบสูงสุด',       'Super Administrator',  'สิทธิ์สูงสุดในการจัดการข้อมูล ITA, ปีงบประมาณ, ผู้ใช้งาน, RBAC, Audit Logs และ Security', 100],
            [2, 'ita_committee',       'คณะกรรมการ ITA',          'ITA Committee',        'จัดการตัวชี้วัด KPI, หมวด MOIT, อัปโหลด/แก้ไข/ลบเอกสาร ITA และดูแดชบอร์ดสถิติ', 80],
            [3, 'department_uploader', 'ผู้รับผิดชอบกลุ่มงาน',    'Department Uploader',  'อัปโหลดและปรับปรุงเอกสาร ITA ตามกลุ่มงานที่รับผิดชอบ', 50],
            [4, 'auditor_viewer',      'ผู้ตรวจสอบ / ผู้บริหาร',  'Auditor / Executive',  'ดูภาพรวมแดชบอร์ด Real-time, เอกสาร ITA และประวัติการใช้งาน Audit Logs (อ่านอย่างเดียว)', 30],
        ];
        $stmtRole = $conn->prepare(
            "INSERT INTO `ita_roles` (`id`, `code`, `name_th`, `name_en`, `description`, `level`, `is_system`)
             VALUES (:id, :code, :th, :en, :desc, :lvl, 1)
             ON DUPLICATE KEY UPDATE `name_th` = VALUES(`name_th`), `name_en` = VALUES(`name_en`), `description` = VALUES(`description`), `level` = VALUES(`level`)"
        );
        foreach ($roles as $r) {
            $stmtRole->execute([
                ':id'   => $r[0],
                ':code' => $r[1],
                ':th'   => $r[2],
                ':en'   => $r[3],
                ':desc' => $r[4],
                ':lvl'  => $r[5],
            ]);
        }

        
        $permissions = [
            ['dashboard.view', 'dashboard', 'เข้าดูแดชบอร์ดและสถิติ Real-time'],
            ['kpi.manage',     'kpi',       'เพิ่มและแก้ไขตัวชี้วัด (KPI)'],
            ['kpi.delete',     'kpi',       'ลบตัวชี้วัด (KPI)'],
            ['moit.manage',    'moit',      'เพิ่มและแก้ไขหัวข้อ MOIT'],
            ['moit.delete',    'moit',      'ลบหัวข้อ MOIT'],
            ['ita.upload',     'ita',       'อัปโหลดไฟล์และเพิ่มรายการ ITA'],
            ['ita.edit',       'ita',       'แก้ไขรายการและไฟล์ ITA'],
            ['ita.delete',     'ita',       'ลบรายการและไฟล์ ITA'],
            ['year.manage',    'years',     'จัดการปีงบประมาณและคัดลอกโครงสร้างข้ามปี'],
            ['master.manage',  'master',    'จัดการข้อมูลพื้นฐาน (กลุ่มงาน / กลุ่มผู้ใช้งาน / ตำแหน่ง)'],
            ['user.manage',    'users',     'จัดการบัญชีผู้ใช้งานระบบ'],
            ['rbac.manage',    'rbac',      'กำหนดบทบาทและสิทธิ์การเข้าถึง (RBAC)'],
            ['audit.view',     'audit',     'ตรวจสอบประวัติการใช้งาน (Audit Logs)'],
            ['waf.view',       'detect',    'ตรวจสอบรายการ Security'],
        ];
        $stmtPerm = $conn->prepare(
            "INSERT INTO `ita_permissions` (`perm_key`, `module`, `label_th`)
             VALUES (:k, :m, :l)
             ON DUPLICATE KEY UPDATE `module` = VALUES(`module`), `label_th` = VALUES(`label_th`)"
        );
        foreach ($permissions as $p) {
            $stmtPerm->execute([':k' => $p[0], ':m' => $p[1], ':l' => $p[2]]);
        }

        
        $permIds = $conn->query("SELECT perm_key, id FROM ita_permissions")->fetchAll(PDO::FETCH_KEY_PAIR);
        $rolePermMap = [
            1 => array_keys($permIds),
            2 => ['dashboard.view', 'kpi.manage', 'moit.manage', 'ita.upload', 'ita.edit', 'ita.delete', 'year.manage', 'audit.view'],
            3 => ['dashboard.view', 'ita.upload', 'ita.edit'],
            4 => ['dashboard.view', 'audit.view'],
        ];
        $existingCount = (int)$conn->query("SELECT COUNT(*) FROM ita_role_permissions")->fetchColumn();
        if ($existingCount === 0) {
            $stmtRp = $conn->prepare("INSERT IGNORE INTO ita_role_permissions (role_id, permission_id) VALUES (:r, :p)");
            foreach ($rolePermMap as $rid => $pKeys) {
                foreach ($pKeys as $pk) {
                    if (isset($permIds[$pk])) {
                        $stmtRp->execute([':r' => $rid, ':p' => (int)$permIds[$pk]]);
                    }
                }
            }
            $log[] = 'Seeded default role-permission matrix';
        }

        
        $conn->exec("UPDATE ita_user SET role_id = CAST(role AS UNSIGNED) WHERE role_id IS NULL AND role REGEXP '^[0-9]+$'");

        
        $seedDeps = [
            ['คณะกรรมการ ITA', 'ITA'],
            ['กลุ่มงานสุขภาพดิจิทัล', 'DH'],
            ['งานเทคโนโลยีสารสนเทศ', 'IT'],
            ['งานพัสดุ', 'SUP'],
            ['งานทรัพยากรบุคคล', 'HR'],
            ['งานกฎหมาย', 'LAW'],
            ['โรงพยาบาลกมลาไสย', 'KMLH'],
        ];
        $stmtDep = $conn->prepare("INSERT IGNORE INTO ita_departments (name, code, is_active) VALUES (:n, :c, 1)");
        foreach ($seedDeps as $d) {
            $stmtDep->execute([':n' => $d[0], ':c' => $d[1]]);
        }
        $conn->exec("INSERT IGNORE INTO ita_departments (name, is_active) SELECT DISTINCT TRIM(main_dep), 1 FROM ita_kpi WHERE main_dep IS NOT NULL AND TRIM(main_dep) <> ''");

        
        $posCount = (int)$conn->query("SELECT COUNT(*) FROM ita_positions")->fetchColumn();
        if ($posCount === 0) {
            $seedPositions = [
                ['ผู้อำนวยการ / หัวหน้าหน่วยงาน', 1],
                ['นักวิชาการคอมพิวเตอร์', 2],
                ['นักจัดการงานทั่วไป', 3],
                ['นักวิชาการพัสดุ', 4],
                ['นักทรัพยากรบุคคล', 5],
                ['นิติกร', 6],
                ['นักวิชาการสาธารณสุข', 7],
                ['พยาบาลวิชาชีพ', 8],
                ['เจ้าพนักงานธุรการ', 9],
                ['เจ้าหน้าที่ประจำกลุ่มงาน', 10],
            ];
            $stmtPos = $conn->prepare("INSERT IGNORE INTO ita_positions (name, sort_order, is_active) VALUES (:n, :ord, 1)");
            foreach ($seedPositions as $sp) {
                $stmtPos->execute([':n' => $sp[0], ':ord' => $sp[1]]);
            }
            $log[] = 'Seeded standard positions into ita_positions';
        }
        $conn->exec("INSERT IGNORE INTO ita_positions (name, sort_order, is_active) SELECT DISTINCT TRIM(position), 99, 1 FROM ita_user WHERE position IS NOT NULL AND TRIM(position) <> ''");

        
        $hasDefault = (int)$conn->query("SELECT COUNT(*) FROM ita_years WHERE is_default = 1")->fetchColumn();
        if ($hasDefault === 0) {
            $conn->exec("UPDATE ita_years SET is_default = 1 WHERE year_th = '2569'");
        }
        $conn->exec("UPDATE ita_years SET manual_url = 'https://kkhos.moph.go.th/kkhos/data_workmanual/manualmophita_2026.pdf' WHERE year_th = '2569' AND (manual_url IS NULL OR manual_url = '')");

        
        $missingSizes = $conn->query("SELECT id, fileita FROM ita WHERE file_size IS NULL AND filetype IS NOT NULL AND filetype <> '' AND fileita IS NOT NULL AND fileita <> ''")->fetchAll();
        if (!empty($missingSizes)) {
            $uploadDir = FileUploader::uploadDir();
            $updSize = $conn->prepare("UPDATE ita SET file_size = :sz WHERE id = :id");
            $updatedFiles = 0;
            foreach ($missingSizes as $row) {
                $path = $uploadDir . DIRECTORY_SEPARATOR . basename((string)$row['fileita']);
                if (is_file($path)) {
                    $sz = filesize($path);
                    if ($sz !== false) {
                        $updSize->execute([':sz' => $sz, ':id' => (int)$row['id']]);
                        $updatedFiles++;
                    }
                }
            }
            if ($updatedFiles > 0) {
                $log[] = "Backfilled file_size for {$updatedFiles} existing ITA files";
            }
        }

        
        $settingsCnt = (int)$conn->query("SELECT COUNT(*) FROM ita_settings")->fetchColumn();
        if ($settingsCnt === 0) {
            $hasExistingData = (int)$conn->query("SELECT COUNT(*) FROM ita")->fetchColumn() > 0;
            if ($hasExistingData) {
                AppConfig::saveMany($conn, [
                    'org_name'           => 'โรงพยาบาลกมลาไสย',
                    'org_short_name'     => 'รพ.กมลาไสย',
                    'org_province'       => 'จังหวัดกาฬสินธุ์',
                    'org_department'     => 'กลุ่มงานสุขภาพดิจิทัล',
                    'org_website'        => 'https://kamalasai-hosp.moph.go.th',
                    'org_logo_path'      => 'org-logo.svg',
                    'ita_logo_path'      => 'ita-logo.svg',
                    'site_title'         => 'การประเมินคุณธรรมและความโปร่งใสในการดำเนินงาน',
                    'site_subtitle'      => 'ศูนย์รวมเอกสารหลักฐานและข้อมูลเปิดเผยสาธารณะตามตัวชี้วัด MOIT ประจำปีงบประมาณ',
                    'default_manual_url' => 'https://kkhos.moph.go.th/kkhos/data_workmanual/manualmophita_2026.pdf',
                ]);
                $log[] = 'Seeded organization settings into ita_settings';
            } else {
                AppConfig::saveMany($conn, AppConfig::defaults());
                $log[] = 'Seeded generic Open Source defaults into ita_settings';
            }
        }

        
        $conn->exec("DELETE FROM ita_settings WHERE setting_key = 'dev_credit_enabled'");

        
        $missingCodes = $conn->query("SELECT id, topic, sort_ita FROM ita WHERE sort_code IS NULL OR sort_code = ''")->fetchAll();
        if (!empty($missingCodes)) {
            $updCode = $conn->prepare("UPDATE ita SET sort_code = :sc WHERE id = :id");
            $codeCnt = 0;
            foreach ($missingCodes as $row) {
                $extracted = NaturalSorter::extractSortCodeFromTopic((string)($row['topic'] ?? ''));
                if ($extracted === '' && (float)($row['sort_ita'] ?? 0) > 0) {
                    $str = rtrim(rtrim(number_format((float)$row['sort_ita'], 3, '.', ''), '0'), '.');
                    $extracted = NaturalSorter::normalizeSortCode($str);
                }
                if ($extracted !== '') {
                    $updCode->execute([':sc' => $extracted, ':id' => (int)$row['id']]);
                    $codeCnt++;
                }
            }
            if ($codeCnt > 0) {
                $log[] = "Backfilled hierarchical sort_code for {$codeCnt} ITA records";
            }
        }

        return $log;
    }

    private static function columnExists(PDO $conn, string $table, string $column): bool
    {
        $stmt = $conn->prepare(
            "SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = :t AND COLUMN_NAME = :c"
        );
        $stmt->execute([':t' => $table, ':c' => $column]);
        return (int)$stmt->fetchColumn() > 0;
    }

    private static function indexExists(PDO $conn, string $table, string $indexName): bool
    {
        $stmt = $conn->prepare(
            "SELECT COUNT(*) FROM INFORMATION_SCHEMA.STATISTICS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = :t AND INDEX_NAME = :i"
        );
        $stmt->execute([':t' => $table, ':i' => $indexName]);
        return (int)$stmt->fetchColumn() > 0;
    }
}

