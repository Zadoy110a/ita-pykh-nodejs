<?php
declare(strict_types=1);

require_once __DIR__ . '/ita_empty_session.php';
Rbac::requirePermission($conn, 'ita.edit');

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
    Helpers::redirect('index.php');
}
Csrf::requireValid(false);

$id       = (int)($_POST['id'] ?? 0);
$topic    = trim((string)($_POST['topic'] ?? ''));
$moit     = (int)($_POST['moit'] ?? 0);
$rawLink  = trim((string)($_POST['filelink'] ?? ''));
$filelink = $rawLink !== '' ? Helpers::sanitizeUrl($rawLink) : '';
$heading  = (($_POST['heading'] ?? 'N') === 'Y') ? 'Y' : 'N';
$rawSortCode = trim((string)($_POST['sort_code'] ?? $_POST['sort_ita'] ?? ''));
$sortCode    = NaturalSorter::normalizeSortCode($rawSortCode);
if ($sortCode === '') {
    $sortCode = NaturalSorter::extractSortCodeFromTopic($topic);
}
$sortIta = NaturalSorter::toLegacyFloat($sortCode);

$oldStmt = $conn->prepare("SELECT * FROM ita WHERE id = :id LIMIT 1");
$oldStmt->execute([':id' => $id]);
$oldRow = $oldStmt->fetch();

if (!$oldRow || $topic === '' || $moit <= 0) {
    Helpers::setFlash('error', 'ไม่พบข้อมูลหรือกรอกข้อมูลไม่ครบถ้วน');
    Helpers::redirect('index.php');
}

$year = (string)$oldRow['year'];
if ($rawLink !== '' && $filelink === '') {
    Helpers::setFlash('error', 'รูปแบบลิงก์ URL ไม่ถูกต้อง');
    Helpers::redirect('frm_edit_ita.php?id=' . $id . '&year=' . urlencode($year));
}

$upload = FileUploader::handle($_FILES['doc_file'] ?? null, $conn);
if (!empty($upload['error'])) {
    Helpers::setFlash('error', $upload['error']);
    Helpers::redirect('frm_edit_ita.php?id=' . $id . '&year=' . urlencode($year));
}

$fileita  = (string)($oldRow['fileita'] ?? '');
$filename = (string)($oldRow['filename'] ?? '');
$filetype = (string)($oldRow['filetype'] ?? '');
$fileSize = $oldRow['file_size'] !== null ? (int)$oldRow['file_size'] : null;

if ($upload['uploaded']) {
    
    if ($filetype !== '' && $fileita !== '') {
        FileUploader::deleteStored($fileita);
    }
    $fileita  = $upload['stored_name'];
    $filename = $upload['orig_name'];
    $filetype = $upload['mime'];
    $fileSize = $upload['size'];
}

$stmt = $conn->prepare(
    "UPDATE ita
     SET sort_ita = :sort_ita, sort_code = :sort_code, topic = :topic, heading = :heading, moit = :moit,
         fileita = :fileita, filename = :filename, filetype = :filetype, file_size = :file_size,
         filelink = :filelink, updated_by = :uid, updated_at = NOW()
     WHERE id = :id"
);
$stmt->execute([
    ':id'        => $id,
    ':sort_ita'  => $sortIta,
    ':sort_code' => $sortCode !== '' ? $sortCode : null,
    ':topic'     => $topic,
    ':heading'   => $heading,
    ':moit'      => $moit,
    ':fileita'   => $fileita,
    ':filename'  => $filename,
    ':filetype'  => $filetype,
    ':file_size' => $fileSize,
    ':filelink'  => $filelink,
    ':uid'       => (int)$_SESSION['id'],
]);

AuditLogger::log($conn, 'UPDATE_ITA', 'ita', (string)$id, 'แก้ไขรายการ ITA: ' . mb_substr($topic, 0, 120), [
    'topic' => $oldRow['topic'], 'filename' => $oldRow['filename'], 'filelink' => $oldRow['filelink'],
], [
    'topic' => $topic, 'filename' => $filename, 'filelink' => $filelink, 'file_replaced' => $upload['uploaded'],
]);

Helpers::setFlash('success', 'บันทึกการแก้ไขรายการ ITA เรียบร้อยแล้ว');
Helpers::redirect('index.php?year=' . urlencode($year));

