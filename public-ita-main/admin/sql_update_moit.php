<?php
declare(strict_types=1);

require_once __DIR__ . '/ita_empty_session.php';
Rbac::requirePermission($conn, 'moit.manage');

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
    Helpers::redirect('index.php');
}
Csrf::requireValid(false);

$id        = (int)($_POST['id'] ?? 0);
$moit      = trim((string)($_POST['moit'] ?? ''));
$kpiId     = isset($_POST['kpi']) ? (int)$_POST['kpi'] : 0;
$sortOrder = (int)($_POST['sort_order'] ?? 0);

$stmtOld = $conn->prepare("SELECT * FROM ita_moit WHERE id = :id LIMIT 1");
$stmtOld->execute([':id' => $id]);
$oldRow = $stmtOld->fetch();

if (!$oldRow || $moit === '') {
    Helpers::setFlash('error', 'ข้อมูลสำหรับแก้ไข MOIT ไม่ถูกต้อง');
    Helpers::redirect('index.php');
}

$targetKpi = $kpiId > 0 ? (string)$kpiId : (string)$oldRow['kpi'];
$stmt = $conn->prepare(
    "UPDATE ita_moit SET moit = :moit, kpi = :kpi, sort_order = :sort_order, updated_at = NOW() WHERE id = :id"
);
$stmt->execute([
    ':id'         => $id,
    ':moit'       => $moit,
    ':kpi'        => $targetKpi,
    ':sort_order' => $sortOrder,
]);

AuditLogger::log($conn, 'UPDATE', 'moit', (string)$id, 'แก้ไขหมวด MOIT: ' . mb_substr($moit, 0, 100), $oldRow, [
    'moit' => $moit, 'kpi' => $targetKpi, 'sort_order' => $sortOrder,
]);

Helpers::setFlash('success', 'อัปเดตหมวดหมู่ MOIT เรียบร้อยแล้ว');
Helpers::redirect('index.php?year=' . urlencode((string)$oldRow['year']));
