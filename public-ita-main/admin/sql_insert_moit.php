<?php
declare(strict_types=1);

require_once __DIR__ . '/ita_empty_session.php';
Rbac::requirePermission($conn, 'moit.manage');

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
    Helpers::redirect('index.php');
}
Csrf::requireValid(false);

$kpiId     = (int)($_POST['kpi'] ?? 0);
$year      = trim((string)($_POST['year'] ?? ''));
$moit      = trim((string)($_POST['moit'] ?? ''));
$sortOrder = (int)($_POST['sort_order'] ?? 0);

if ($kpiId <= 0 || $year === '' || $moit === '') {
    Helpers::setFlash('error', 'กรุณากรอกข้อมูล MOIT ให้ครบถ้วน');
    Helpers::redirect('index.php?year=' . urlencode($year));
}

$stmt = $conn->prepare(
    "INSERT INTO ita_moit (kpi, year, moit, sort_order, created_by, updated_at)
     VALUES (:kpi, :year, :moit, :sort_order, :uid, NOW())"
);
$stmt->execute([
    ':kpi'        => (string)$kpiId,
    ':year'       => $year,
    ':moit'       => $moit,
    ':sort_order' => $sortOrder,
    ':uid'        => (int)$_SESSION['id'],
]);
$newId = (string)$conn->lastInsertId();

AuditLogger::log($conn, 'CREATE', 'moit', $newId, "เพิ่มหมวด MOIT ปี {$year}: " . mb_substr($moit, 0, 100), null, [
    'kpi' => $kpiId, 'year' => $year, 'moit' => $moit,
]);

Helpers::setFlash('success', 'เพิ่มหมวดหมู่ MOIT เรียบร้อยแล้ว');
Helpers::redirect('index.php?year=' . urlencode($year));
