<?php
declare(strict_types=1);


define('ITA_JSON_API', true);
require_once dirname(__DIR__) . '/core/bootstrap.php';

Auth::requireLogin(true);

$channel = (string)($_GET['channel'] ?? 'audit');
$format  = (string)($_GET['format'] ?? 'json');

if ($channel === 'detect' || $channel === 'waf') {
    Rbac::requirePermission($conn, 'waf.view', true);
    $rows = $conn->query(
        "SELECT id, created_at, ip_address, rule_triggered, severity, request_method, request_uri, payload_snippet, blocked
         FROM ita_waf_logs
         ORDER BY id DESC
         LIMIT 500"
    )->fetchAll();

    if ($format === 'csv') {
        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="ita_detect_logs_' . date('Ymd_His') . '.csv"');
        echo "\xEF\xBB\xBF";
        $out = fopen('php://output', 'w');
        fputcsv($out, ['ID', 'วันเวลา (พ.ศ.)', 'IP Address', 'กฎที่ตรวจพบ', 'ระดับความรุนแรง', 'Method', 'URI', 'รายละเอียด', 'สถานะบล็อก']);
        foreach ($rows as $r) {
            fputcsv($out, Helpers::csvSafeRow([
                $r['id'],
                ThaiDate::dateTime((string)$r['created_at']),
                $r['ip_address'],
                $r['rule_triggered'],
                $r['severity'],
                $r['request_method'],
                $r['request_uri'],
                $r['payload_snippet'],
                ((int)$r['blocked'] === 1) ? 'BLOCKED' : 'LOGGED',
            ]));
        }
        fclose($out);
        exit;
    }

    Helpers::jsonResponse(['success' => true, 'data' => $rows]);
}


Rbac::requirePermission($conn, 'audit.view', true);
$rows = $conn->query(
    "SELECT id, created_at, username, role_code, action, module, record_id, summary, ip_address, request_method, status
     FROM ita_audit_logs
     ORDER BY id DESC
     LIMIT 1000"
)->fetchAll();

if ($format === 'csv') {
    AuditLogger::log($conn, 'EXPORT_AUDIT_CSV', 'audit', null, 'ส่งออกรายงานประวัติการใช้งานระบบ (CSV)');
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="ita_audit_logs_' . date('Ymd_His') . '.csv"');
    echo "\xEF\xBB\xBF";
    $out = fopen('php://output', 'w');
    fputcsv($out, ['ID', 'วันเวลา (พ.ศ.)', 'ผู้ใช้งาน', 'บทบาท', 'การกระทำ', 'โมดูล', 'รหัสอ้างอิง', 'รายละเอียด', 'IP Address', 'Method', 'สถานะ']);
    foreach ($rows as $r) {
        fputcsv($out, Helpers::csvSafeRow([
            $r['id'],
            ThaiDate::dateTime((string)$r['created_at']),
            $r['username'],
            $r['role_code'],
            $r['action'],
            $r['module'],
            $r['record_id'],
            $r['summary'],
            $r['ip_address'],
            $r['request_method'],
            $r['status'],
        ]));
    }
    fclose($out);
    exit;
}

Helpers::jsonResponse(['success' => true, 'data' => $rows]);

