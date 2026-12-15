<?php
declare(strict_types=1);

require_once __DIR__ . '/ita_empty_session.php';
Rbac::requirePermission($conn, 'ita.delete');

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
    Helpers::setFlash('warning', 'ไม่อนุญาตให้ลบข้อมูลผ่านคำขอ GET');
    Helpers::redirect('index.php');
}
Csrf::requireValid(false);

$id   = (int)($_POST['id'] ?? 0);
$year = trim((string)($_POST['year'] ?? ''));

$stmtOld = $conn->prepare("SELECT * FROM ita WHERE id = :id LIMIT 1");
$stmtOld->execute([':id' => $id]);
$oldRow = $stmtOld->fetch();

if (!$oldRow) {
    Helpers::setFlash('error', 'ไม่พบรายการ ITA ที่ต้องการลบ');
    Helpers::redirect('index.php?year=' . urlencode($year));
}

if (!empty($oldRow['filetype']) && !empty($oldRow['fileita'])) {
    FileUploader::deleteStored((string)$oldRow['fileita']);
}

$del = $conn->prepare("DELETE FROM ita WHERE id = :id");
$del->execute([':id' => $id]);

AuditLogger::log($conn, 'DELETE_ITA', 'ita', (string)$id, 'ลบรายการ ITA: ' . mb_substr((string)$oldRow['topic'], 0, 120), [
    'topic' => $oldRow['topic'], 'fileita' => $oldRow['fileita'], 'year' => $oldRow['year'],
], null);

Helpers::setFlash('success', 'ลบรายการและไฟล์แนบ ITA เรียบร้อยแล้ว');
Helpers::redirect('index.php?year=' . urlencode((string)$oldRow['year']));
