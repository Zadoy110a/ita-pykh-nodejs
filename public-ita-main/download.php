<?php
declare(strict_types=1);


require_once __DIR__ . '/core/bootstrap.php';

$id = isset($_GET['id']) ? (int)$_GET['id'] : 0;
$mode = (($_GET['mode'] ?? 'inline') === 'download') ? 'attachment' : 'inline';

if ($id <= 0) {
    http_response_code(400);
    exit('Invalid document ID.');
}

$stmt = $conn->prepare("SELECT id, topic, fileita, filename, filetype, year FROM ita WHERE id = :id LIMIT 1");
$stmt->execute([':id' => $id]);
$doc = $stmt->fetch();

if (!$doc || empty($doc['fileita']) || empty($doc['filetype'])) {
    http_response_code(404);
    exit('ไม่พบเอกสารที่ต้องการ');
}

if (!Auth::check() && !Helpers::isYearPublished($conn, (string)($doc['year'] ?? ''))) {
    http_response_code(403);
    exit('เอกสารนี้ยังไม่เปิดเผยแพร่ต่อสาธารณะ');
}

$stored = basename((string)$doc['fileita']);
$fullPath = FileUploader::uploadDir() . DIRECTORY_SEPARATOR . $stored;

if (!is_file($fullPath) || !is_readable($fullPath)) {
    http_response_code(404);
    exit('ไม่พบไฟล์เอกสารบนเซิร์ฟเวอร์');
}


try {
    $upd = $conn->prepare("UPDATE ita SET download_count = download_count + 1 WHERE id = :id");
    $upd->execute([':id' => $id]);
    AuditLogger::log(
        $conn,
        $mode === 'attachment' ? 'FILE_DOWNLOAD' : 'FILE_VIEW',
        'ita',
        (string)$id,
        'เปิด/ดาวน์โหลดไฟล์ ITA ปี ' . ($doc['year'] ?? '-') . ': ' . mb_substr((string)$doc['topic'], 0, 120)
    );
} catch (Throwable $e) {
    error_log('[ITA DOWNLOAD COUNT ERROR] ' . $e->getMessage());
}

$mime = 'application/octet-stream';
if (function_exists('finfo_open')) {
    $fi = finfo_open(FILEINFO_MIME_TYPE);
    if ($fi) {
        $detected = finfo_file($fi, $fullPath);
        if (is_string($detected) && $detected !== '') {
            $mime = $detected;
        }
        finfo_close($fi);
    }
} elseif (!empty($doc['filetype'])) {
    $mime = (string)$doc['filetype'];
}


if (preg_match('/(php|html|javascript|svg)/i', $mime)) {
    $mode = 'attachment';
    $mime = 'application/octet-stream';
}

$displayFilename = trim((string)($doc['filename'] ?: $stored));
$displayFilename = str_replace(["\r", "\n", '"', '/', '\\'], '_', $displayFilename);
$encodedFilename = rawurlencode($displayFilename);

header('Content-Type: ' . $mime);
header('Content-Length: ' . (string)filesize($fullPath));
header("Content-Disposition: {$mode}; filename=\"{$stored}\"; filename*=UTF-8''{$encodedFilename}");
header('X-Content-Type-Options: nosniff');
header('Cache-Control: private, max-age=3600');

readfile($fullPath);
exit;

