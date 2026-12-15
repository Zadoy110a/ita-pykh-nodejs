<?php
declare(strict_types=1);

require_once __DIR__ . '/ita_empty_session.php';
Rbac::requirePermission($conn, 'kpi.manage');

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
    Helpers::redirect('index.php');
}
Csrf::requireValid(false);

$id        = (int)($_POST['id'] ?? 0);
$kpi       = trim((string)($_POST['kpi'] ?? ''));
$year      = trim((string)($_POST['year'] ?? ''));
$moitRef   = trim((string)($_POST['moit_ref'] ?? ''));
$mainDep   = trim((string)($_POST['main_dep'] ?? ''));
$sortOrder = (int)($_POST['sort_order'] ?? 0);

if ($id <= 0 || $kpi === '' || $year === '') {
    Helpers::setFlash('error', 'ข้อมูลสำหรับแก้ไขตัวชี้วัดไม่ครบถ้วน');
    Helpers::redirect('index.php');
}

$oldStmt = $conn->prepare("SELECT kpi, year, moit_ref, main_dep, sort_order FROM ita_kpi WHERE id = :id LIMIT 1");
$oldStmt->execute([':id' => $id]);
$oldRow = $oldStmt->fetch();
if (!$oldRow) {
    Helpers::setFlash('error', 'ไม่พบข้อมูลตัวชี้วัด');
    Helpers::redirect('index.php');
}

$stmt = $conn->prepare(
    "UPDATE ita_kpi SET kpi = :kpi, year = :year, moit_ref = :moit_ref, main_dep = :main_dep, sort_order = :sort_order, updated_at = NOW()
     WHERE id = :id"
);
$stmt->execute([
    ':id'         => $id,
    ':kpi'        => $kpi,
    ':year'       => $year,
    ':moit_ref'   => $moitRef,
    ':main_dep'   => $mainDep,
    ':sort_order' => $sortOrder,
]);

AuditLogger::log($conn, 'UPDATE', 'kpi', (string)$id, "แก้ไขตัวชี้วัด KPI ปี {$year}: {$kpi}", $oldRow, [
    'kpi' => $kpi, 'year' => $year, 'moit_ref' => $moitRef, 'main_dep' => $mainDep, 'sort_order' => $sortOrder,
]);

Helpers::setFlash('success', 'อัปเดตตัวชี้วัด KPI เรียบร้อยแล้ว');
Helpers::redirect('index.php?year=' . urlencode($year));
