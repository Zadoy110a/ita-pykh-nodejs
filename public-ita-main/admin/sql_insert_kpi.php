<?php
declare(strict_types=1);

require_once __DIR__ . '/ita_empty_session.php';
Rbac::requirePermission($conn, 'kpi.manage');

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
    Helpers::redirect('index.php');
}
Csrf::requireValid(false);

$kpi       = trim((string)($_POST['kpi'] ?? ''));
$year      = trim((string)($_POST['year'] ?? ''));
$moitRef   = trim((string)($_POST['moit_ref'] ?? ''));
$mainDep   = trim((string)($_POST['main_dep'] ?? ''));
$sortOrder = (int)($_POST['sort_order'] ?? 0);

if ($kpi === '' || $year === '' || $moitRef === '' || $mainDep === '') {
    Helpers::setFlash('error', 'กรุณากรอกข้อมูลตัวชี้วัดให้ครบถ้วน');
    Helpers::redirect('frm_add_kpi.php?year=' . urlencode($year));
}

$stmt = $conn->prepare(
    "INSERT INTO ita_kpi (kpi, year, moit_ref, main_dep, sort_order, created_by, updated_at)
     VALUES (:kpi, :year, :moit_ref, :main_dep, :sort_order, :uid, NOW())"
);
$stmt->execute([
    ':kpi'        => $kpi,
    ':year'       => $year,
    ':moit_ref'   => $moitRef,
    ':main_dep'   => $mainDep,
    ':sort_order' => $sortOrder,
    ':uid'        => (int)$_SESSION['id'],
]);
$newId = (string)$conn->lastInsertId();

AuditLogger::log($conn, 'CREATE', 'kpi', $newId, "เพิ่มตัวชี้วัด KPI ปี {$year}: {$kpi}", null, [
    'kpi' => $kpi, 'year' => $year, 'moit_ref' => $moitRef, 'main_dep' => $mainDep,
]);

Helpers::setFlash('success', 'เพิ่มตัวชี้วัด KPI เรียบร้อยแล้ว');
Helpers::redirect('index.php?year=' . urlencode($year));
