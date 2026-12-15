<?php
declare(strict_types=1);



if (!function_exists('e')) {
    function e($value): string
    {
        return htmlspecialchars((string)($value ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }
}

class Helpers
{
    public static function isHttps(): bool
    {
        if (!empty($_SERVER['HTTPS']) && strtolower((string)$_SERVER['HTTPS']) !== 'off') {
            return true;
        }
        if ((int)($_SERVER['SERVER_PORT'] ?? 80) === 443) {
            return true;
        }
        $fwdProto = strtolower(trim(explode(',', (string)($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? ''))[0]));
        if ($fwdProto === 'https') {
            return true;
        }
        return false;
    }

    
    public static function csvSafeCell($value): string
    {
        $str = (string)($value ?? '');
        if ($str === '' || $str === '-') {
            return $str;
        }
        $first = substr($str, 0, 1);
        if ($first === '=' || $first === '+' || $first === '-' || $first === '@' || $first === "\t" || $first === "\r") {
            return "'" . $str;
        }
        return $str;
    }

    public static function csvSafeRow(array $row): array
    {
        return array_map(function ($v) {
            return self::csvSafeCell($v);
        }, $row);
    }

    public static function clientIp(): string
    {
        $candidates = [
            $_SERVER['HTTP_CF_CONNECTING_IP'] ?? null,
            $_SERVER['HTTP_X_FORWARDED_FOR'] ?? null,
            $_SERVER['REMOTE_ADDR'] ?? null,
        ];
        foreach ($candidates as $ip) {
            if (!is_string($ip) || trim($ip) === '') {
                continue;
            }
            $first = trim(explode(',', $ip)[0]);
            if (filter_var($first, FILTER_VALIDATE_IP)) {
                return $first;
            }
        }
        return '127.0.0.1';
    }

    public static function userAgent(): string
    {
        return mb_substr((string)($_SERVER['HTTP_USER_AGENT'] ?? 'CLI'), 0, 500);
    }

    public static function sanitizeUrl(?string $url): string
    {
        $url = trim((string)($url ?? ''));
        if ($url === '') {
            return '';
        }
        
        if (preg_match('#^(https?://)#i', $url)) {
            return filter_var($url, FILTER_VALIDATE_URL) ? $url : '';
        }
        if (strpos($url, '/') === 0 && strpos($url, '//') !== 0) {
            return $url;
        }
        return '';
    }

    public static function formatBytes(?int $bytes): string
    {
        if ($bytes === null || $bytes <= 0) {
            return '-';
        }
        $units = ['B', 'KB', 'MB', 'GB'];
        $i = 0;
        $val = (float)$bytes;
        while ($val >= 1024 && $i < count($units) - 1) {
            $val /= 1024;
            $i++;
        }
        return number_format($val, $i === 0 ? 0 : 1) . ' ' . $units[$i];
    }

    public static function setFlash(string $type, string $message): void
    {
        if (session_status() === PHP_SESSION_ACTIVE) {
            $_SESSION['ita_flash'] = [
                'type'    => in_array($type, ['success', 'error', 'warning', 'info'], true) ? $type : 'info',
                'message' => $message,
            ];
        }
    }

    public static function consumeFlash(): ?array
    {
        if (session_status() === PHP_SESSION_ACTIVE && isset($_SESSION['ita_flash'])) {
            $flash = $_SESSION['ita_flash'];
            unset($_SESSION['ita_flash']);
            return $flash;
        }
        return null;
    }

    public static function jsonResponse(array $payload, int $status = 200): void
    {
        http_response_code($status);
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
        echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        exit;
    }

    public static function redirect(string $url): void
    {
        header('Location: ' . $url);
        exit;
    }

    
    public static function getFiscalYears(PDO $conn, bool $onlyActive = false): array
    {
        $allYearRows = $conn->query(
            "SELECT id, year, year_th, date_start, date_end, status, manual_url, is_default, description
             FROM ita_years
             ORDER BY CAST(year_th AS UNSIGNED) DESC"
        )->fetchAll();

        $yearStatusMap = [];
        $years = [];
        foreach ($allYearRows as $r) {
            $yth = (string)$r['year_th'];
            $st  = (string)($r['status'] ?? 'Y');
            $yearStatusMap[$yth] = $st;
            if (!$onlyActive || $st === 'Y') {
                $years[] = $r;
            }
        }

        
        $kpiCounts = [];
        foreach ($conn->query("SELECT year, COUNT(*) AS cnt FROM ita_kpi WHERE year IS NOT NULL AND year <> '' GROUP BY year")->fetchAll() as $r) {
            $kpiCounts[(string)$r['year']] = (int)$r['cnt'];
        }
        $itemCounts = [];
        foreach ($conn->query("SELECT year, COUNT(*) AS cnt FROM ita WHERE year IS NOT NULL AND year <> '' GROUP BY year")->fetchAll() as $r) {
            $itemCounts[(string)$r['year']] = (int)$r['cnt'];
        }

        
        $existing = [];
        foreach ($years as &$yRow) {
            $yth = (string)$yRow['year_th'];
            $existing[$yth] = true;
            $yRow['kpi_count']  = $kpiCounts[$yth] ?? 0;
            $yRow['item_count'] = $itemCounts[$yth] ?? 0;
        }
        unset($yRow);

        
        foreach ($kpiCounts as $ky => $kCnt) {
            if ($onlyActive && isset($yearStatusMap[$ky]) && $yearStatusMap[$ky] !== 'Y') {
                continue;
            }
            if (!isset($existing[$ky])) {
                $years[] = [
                    'id'          => 0,
                    'year'        => (string)((int)$ky - 543),
                    'year_th'     => (string)$ky,
                    'date_start'  => '',
                    'date_end'    => '',
                    'status'      => 'Y',
                    'manual_url'  => null,
                    'is_default'  => 0,
                    'description' => null,
                    'kpi_count'   => $kCnt,
                    'item_count'  => $itemCounts[$ky] ?? 0,
                ];
            }
        }

        
        if ($onlyActive) {
            $withData = array_values(array_filter($years, function (array $y) {
                return ($y['kpi_count'] ?? 0) > 0 || ($y['item_count'] ?? 0) > 0;
            }));
            if (!empty($withData)) {
                $years = $withData;
            }
        }

        usort($years, function (array $a, array $b) {
            return ((int)$b['year_th']) <=> ((int)$a['year_th']);
        });
        return $years;
    }

    
    public static function getPublishedYearsList(PDO $conn): array
    {
        $rows = self::getFiscalYears($conn, true);
        $list = [];
        foreach ($rows as $r) {
            $yth = trim((string)($r['year_th'] ?? ''));
            if ($yth !== '') {
                $list[] = $yth;
            }
        }
        return $list;
    }

    
    public static function isYearPublished(PDO $conn, string $yearTh): bool
    {
        $yearTh = trim($yearTh);
        if ($yearTh === '') {
            return false;
        }
        $stmt = $conn->prepare("SELECT status FROM ita_years WHERE year_th = :y LIMIT 1");
        $stmt->execute([':y' => $yearTh]);
        $row = $stmt->fetch();
        if ($row) {
            return (string)($row['status'] ?? 'N') === 'Y';
        }
        
        $chk = $conn->prepare("SELECT 1 FROM ita_kpi WHERE year = :y LIMIT 1");
        $chk->execute([':y' => $yearTh]);
        return (bool)$chk->fetchColumn();
    }

    
    public static function getDefaultFiscalYear(PDO $conn): string
    {
        $sqlLatestData = "SELECT k.year
                          FROM ita_kpi k
                          LEFT JOIN ita_years y ON y.year_th = k.year
                          WHERE k.year IS NOT NULL AND k.year <> ''
                            AND (y.id IS NULL OR y.status = 'Y')
                          ORDER BY CAST(k.year AS UNSIGNED) DESC
                          LIMIT 1";
        $latestWithData = $conn->query($sqlLatestData)->fetchColumn();
        if ($latestWithData) {
            return (string)$latestWithData;
        }

        $latestActive = $conn->query("SELECT year_th FROM ita_years WHERE status = 'Y' ORDER BY CAST(year_th AS UNSIGNED) DESC LIMIT 1")->fetchColumn();
        if ($latestActive) {
            return (string)$latestActive;
        }

        return (string)ThaiDate::currentFiscalYearBe();
    }

    public static function getManualUrlForYear(PDO $conn, string $yearTh): string
    {
        $stmt = $conn->prepare("SELECT manual_url FROM ita_years WHERE year_th = :y LIMIT 1");
        $stmt->execute([':y' => $yearTh]);
        $url = self::sanitizeUrl((string)$stmt->fetchColumn());
        if ($url !== '') {
            return $url;
        }
        return self::sanitizeUrl(AppConfig::get($conn, 'default_manual_url', ''));
    }

    public static function getDepartments(PDO $conn): array
    {
        try {
            $rows = $conn->query("SELECT id, name, code FROM ita_departments WHERE is_active = 1 ORDER BY id ASC")->fetchAll();
            if (!empty($rows)) {
                return $rows;
            }
        } catch (Throwable $e) {
            
        }
        return [
            ['id' => 1, 'name' => 'คณะกรรมการ ITA', 'code' => 'ITA'],
            ['id' => 2, 'name' => 'กลุ่มงานสุขภาพดิจิทัล', 'code' => 'DH'],
            ['id' => 3, 'name' => 'งานเทคโนโลยีสารสนเทศ', 'code' => 'IT'],
            ['id' => 4, 'name' => 'งานพัสดุ', 'code' => 'SUP'],
            ['id' => 5, 'name' => 'งานทรัพยากรบุคคล', 'code' => 'HR'],
            ['id' => 6, 'name' => 'งานกฎหมาย', 'code' => 'LAW'],
            ['id' => 7, 'name' => AppConfig::get($conn, 'org_name', 'หน่วยงาน'), 'code' => 'ORG'],
        ];
    }

    public static function getPositions(PDO $conn): array
    {
        try {
            $rows = $conn->query("SELECT id, name, sort_order FROM ita_positions WHERE is_active = 1 ORDER BY sort_order ASC, id ASC")->fetchAll();
            if (!empty($rows)) {
                return $rows;
            }
        } catch (Throwable $e) {
            
        }
        return [
            ['id' => 1, 'name' => 'ผู้อำนวยการ / หัวหน้าหน่วยงาน', 'sort_order' => 1],
            ['id' => 2, 'name' => 'นักวิชาการคอมพิวเตอร์', 'sort_order' => 2],
            ['id' => 3, 'name' => 'นักจัดการงานทั่วไป', 'sort_order' => 3],
            ['id' => 4, 'name' => 'นักวิชาการพัสดุ', 'sort_order' => 4],
            ['id' => 5, 'name' => 'เจ้าพนักงานธุรการ', 'sort_order' => 5],
        ];
    }
}

