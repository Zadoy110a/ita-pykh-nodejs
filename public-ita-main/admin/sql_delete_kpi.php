<?php
declare(strict_types=1);

require_once __DIR__ . '/ita_empty_session.php';
Rbac::requirePermission($conn, 'kpi.delete');

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
    Helpers::setFlash('warning', 'ไม่อนุญาตให้ลบข้อมูลผ่านคำขอ GET');
    Helpers::redirect('index.php');
}
Csrf::requireValid(false);

$id   = (int)($_POST['id'] ?? 0);
$year = trim((string)($_POST['year'] ?? ''));

$stmtOld = $conn->prepare("SELECT * FROM ita_kpi WHERE id = :id LIMIT 1");
$stmtOld->execute([':id' => $id]);
$oldRow = $stmtOld->fetch();

if (!$oldRow) {
    Helpers::setFlash('error', 'ไม่พบตัวชี้วัดที่ต้องการลบ');
    Helpers::redirect('index.php?year=' . urlencode($year));
}


$cntStmt = $conn->prepare("SELECT COUNT(*) FROM ita_moit WHERE CAST(kpi AS UNSIGNED) = :kid");
$cntStmt->execute([':kid' => $id]);
if ((int)$cntStmt->fetchColumn() > 0) {
    Helpers::setFlash('warning', 'ไม่สามารถลบตัวชี้วัดได้ เนื่องจากยังมีหมวดหมู่ MOIT อยู่ภายใน กรุณาลบ MOIT ก่อน');
    Helpers::redirect('index.php?year=' . urlencode((string)$oldRow['year']));
}

$del = $conn->prepare("DELETE FROM ita_kpi WHERE id = :id");
$del->execute([':id' => $id]);

AuditLogger::log($conn, 'DELETE', 'kpi', (string)$id, "ลบตัวชี้วัด KPI: {$oldRow['kpi']}", $oldRow, null);

Helpers::setFlash('success', 'ลบตัวชี้วัด KPI เรียบร้อยแล้ว');
Helpers::redirect('index.php?year=' . urlencode((string)$oldRow['year']));
