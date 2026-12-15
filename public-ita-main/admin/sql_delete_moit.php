<?php
declare(strict_types=1);

require_once __DIR__ . '/ita_empty_session.php';
Rbac::requirePermission($conn, 'moit.delete');

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
    Helpers::setFlash('warning', 'ไม่อนุญาตให้ลบข้อมูลผ่านคำขอ GET');
    Helpers::redirect('index.php');
}
Csrf::requireValid(false);

$id   = (int)($_POST['id'] ?? 0);
$year = trim((string)($_POST['year'] ?? ''));

$stmtOld = $conn->prepare("SELECT * FROM ita_moit WHERE id = :id LIMIT 1");
$stmtOld->execute([':id' => $id]);
$oldRow = $stmtOld->fetch();

if (!$oldRow) {
    Helpers::setFlash('error', 'ไม่พบหมวดหมู่ MOIT ที่ต้องการลบ');
    Helpers::redirect('index.php?year=' . urlencode($year));
}

$cntStmt = $conn->prepare("SELECT COUNT(*) FROM ita WHERE moit = :mid");
$cntStmt->execute([':mid' => $id]);
if ((int)$cntStmt->fetchColumn() > 0) {
    Helpers::setFlash('warning', 'ไม่สามารถลบหมวด MOIT ได้ เนื่องจากยังมีรายการเอกสารแนบอยู่ภายใน กรุณาลบเอกสารก่อน');
    Helpers::redirect('index.php?year=' . urlencode((string)$oldRow['year']));
}

$del = $conn->prepare("DELETE FROM ita_moit WHERE id = :id");
$del->execute([':id' => $id]);

AuditLogger::log($conn, 'DELETE', 'moit', (string)$id, 'ลบหมวด MOIT: ' . mb_substr((string)$oldRow['moit'], 0, 100), $oldRow, null);

Helpers::setFlash('success', 'ลบหมวดหมู่ MOIT เรียบร้อยแล้ว');
Helpers::redirect('index.php?year=' . urlencode((string)$oldRow['year']));
