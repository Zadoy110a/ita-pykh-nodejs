<?php
declare(strict_types=1);

require_once __DIR__ . '/ita_empty_session.php';
Rbac::requirePermission($conn, 'ita.upload');

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
    Helpers::redirect('index.php');
}
Csrf::requireValid(false);

$topic    = trim((string)($_POST['topic'] ?? ''));
$moit     = (int)($_POST['moit'] ?? 0);
$year     = trim((string)($_POST['year'] ?? ''));
$rawLink  = trim((string)($_POST['filelink'] ?? ''));
$filelink = $rawLink !== '' ? Helpers::sanitizeUrl($rawLink) : '';
$heading  = (($_POST['heading'] ?? 'N') === 'Y') ? 'Y' : 'N';
$rawSortCode = trim((string)($_POST['sort_code'] ?? $_POST['sort_ita'] ?? ''));
$sortCode    = NaturalSorter::normalizeSortCode($rawSortCode);
if ($sortCode === '') {
    $sortCode = NaturalSorter::extractSortCodeFromTopic($topic);
}
$sortIta = NaturalSorter::toLegacyFloat($sortCode);

if ($topic === '' || $moit <= 0 || $year === '') {
    Helpers::setFlash('error', 'กรุณากรอกหัวข้อเอกสาร ITA ให้ครบถ้วน');
    Helpers::redirect('frm_add_ita.php?moit=' . $moit . '&year=' . urlencode($year));
}

if ($rawLink !== '' && $filelink === '') {
    Helpers::setFlash('error', 'รูปแบบลิงก์ URL ไม่ถูกต้อง (ต้องขึ้นต้นด้วย http:// หรือ https://)');
    Helpers::redirect('frm_add_ita.php?moit=' . $moit . '&year=' . urlencode($year));
}

$upload = FileUploader::handle($_FILES['doc_file'] ?? null, $conn);
if (!empty($upload['error'])) {
    Helpers::setFlash('error', $upload['error']);
    Helpers::redirect('frm_add_ita.php?moit=' . $moit . '&year=' . urlencode($year));
}

$stamp = date('Y-m-d H:i:s');
$stmt = $conn->prepare(
    "INSERT INTO ita
     (sort_ita, sort_code, topic, heading, moit, fileita, filename, filetype, file_size, filelink, stamp, year, uploaded_by, updated_by, updated_at)
     VALUES
     (:sort_ita, :sort_code, :topic, :heading, :moit, :fileita, :filename, :filetype, :file_size, :filelink, :stamp, :year, :uid, :ubid, NOW())"
);
$stmt->execute([
    ':sort_ita'  => $sortIta,
    ':sort_code' => $sortCode !== '' ? $sortCode : null,
    ':topic'     => $topic,
    ':heading'   => $heading,
    ':moit'      => $moit,
    ':fileita'   => $upload['uploaded'] ? $upload['stored_name'] : '',
    ':filename'  => $upload['uploaded'] ? $upload['orig_name'] : '',
    ':filetype'  => $upload['uploaded'] ? $upload['mime'] : '',
    ':file_size' => $upload['uploaded'] ? $upload['size'] : null,
    ':filelink'  => $filelink,
    ':stamp'     => $stamp,
    ':year'      => $year,
    ':uid'       => (int)$_SESSION['id'],
    ':ubid'      => (int)$_SESSION['id'],
]);
$newId = (string)$conn->lastInsertId();

AuditLogger::log($conn, 'UPLOAD_ITA', 'ita', $newId, "เพิ่ม/อัปโหลดรายการ ITA ปี {$year}: " . mb_substr($topic, 0, 120), null, [
    'moit' => $moit, 'topic' => $topic, 'filename' => $upload['orig_name'], 'filelink' => $filelink,
]);

Helpers::setFlash('success', $upload['uploaded'] ? 'อัปโหลดไฟล์และบันทึกข้อมูล ITA เรียบร้อย' : 'บันทึกข้อมูล ITA เรียบร้อยแล้ว');
Helpers::redirect('index.php?year=' . urlencode($year));
