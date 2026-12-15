<?php
declare(strict_types=1);


class FileUploader
{
    public const MAX_BYTES = 52428800; 

    private const ALLOWED_MAP = [
        'pdf'  => ['application/pdf'],
        'doc'  => ['application/msword', 'application/octet-stream'],
        'docx' => ['application/vnd.openxmlformats-officedocument.wordprocessingml.document', 'application/zip'],
        'xls'  => ['application/vnd.ms-excel', 'application/octet-stream'],
        'xlsx' => ['application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', 'application/zip'],
        'ppt'  => ['application/vnd.ms-powerpoint', 'application/octet-stream'],
        'pptx' => ['application/vnd.openxmlformats-officedocument.presentationml.presentation', 'application/zip'],
        'jpg'  => ['image/jpeg'],
        'jpeg' => ['image/jpeg'],
        'png'  => ['image/png'],
        'webp' => ['image/webp'],
        'zip'  => ['application/zip', 'application/x-zip-compressed'],
    ];

    public static function uploadDir(): string
    {
        return dirname(__DIR__) . DIRECTORY_SEPARATOR . 'admin' . DIRECTORY_SEPARATOR . 'files';
    }

    
    public static function handle(?array $file, ?PDO $conn = null): array
    {
        if (!$file || ($file['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
            return [
                'uploaded'    => false,
                'stored_name' => '',
                'orig_name'   => '',
                'mime'        => '',
                'size'        => 0,
                'error'       => null,
            ];
        }

        if (($file['error'] ?? UPLOAD_ERR_OK) !== UPLOAD_ERR_OK) {
            return [
                'uploaded' => false,
                'error'    => self::uploadErrorMessage((int)$file['error']),
            ];
        }

        $tmpPath = (string)($file['tmp_name'] ?? '');
        $origName = basename((string)($file['name'] ?? ''));
        $size = (int)($file['size'] ?? 0);

        if ($tmpPath === '' || !is_uploaded_file($tmpPath)) {
            return ['uploaded' => false, 'error' => 'ไม่พบไฟล์อัปโหลดที่ถูกต้อง'];
        }

        if ($size <= 0 || $size > self::MAX_BYTES) {
            return ['uploaded' => false, 'error' => 'ขนาดไฟล์ต้องไม่เกิน 50 MB'];
        }

        
        if (preg_match('/\.(php\d*|phtml|phar|htaccess|exe|sh|bat|cmd|js|jsp|asp|aspx)(\.|$)/i', $origName)) {
            DetectGuard::logThreat($conn, 'MALICIOUS_FILE_UPLOAD', 'CRITICAL', "filename={$origName}", true);
            return ['uploaded' => false, 'error' => 'ไม่อนุญาตให้อัปโหลดไฟล์ที่มีนามสกุลต้องห้าม'];
        }

        $ext = strtolower(pathinfo($origName, PATHINFO_EXTENSION));
        if ($ext === '' || !array_key_exists($ext, self::ALLOWED_MAP)) {
            return ['uploaded' => false, 'error' => 'รองรับเฉพาะไฟล์ PDF, Word, Excel, PowerPoint, รูปภาพ (JPG/PNG/WEBP) และ ZIP เท่านั้น'];
        }

        
        $detectedMime = '';
        if (function_exists('finfo_open')) {
            $finfo = finfo_open(FILEINFO_MIME_TYPE);
            if ($finfo) {
                $detectedMime = (string)finfo_file($finfo, $tmpPath);
                finfo_close($finfo);
            }
        }

        if ($detectedMime !== '' && !in_array($detectedMime, self::ALLOWED_MAP[$ext], true)) {
            
            if (preg_match('/(php|html|javascript|x-executable|x-sh)/i', $detectedMime)) {
                DetectGuard::logThreat($conn, 'MIME_SPOOF_UPLOAD', 'CRITICAL', "filename={$origName}, mime={$detectedMime}", true);
                return ['uploaded' => false, 'error' => 'ตรวจพบประเภทไฟล์ไม่ตรงกับนามสกุล (MIME ไม่ปลอดภัย)'];
            }
        }

        
        $head = file_get_contents($tmpPath, false, null, 0, 512);
        if (is_string($head) && preg_match('/<\?(php|=)/i', $head)) {
            DetectGuard::logThreat($conn, 'PHP_TAG_IN_UPLOAD', 'CRITICAL', "filename={$origName}", true);
            return ['uploaded' => false, 'error' => 'ตรวจพบโค้ดไม่ปลอดภัยภายในไฟล์แนบ'];
        }

        $dir = self::uploadDir();
        if (!is_dir($dir)) {
            mkdir($dir, 0755, true);
        }

        $rand = (string)random_int(100000000, 999999999);
        $storedName = 'ita_' . date('Ymd_His') . $rand . '.' . $ext;
        $targetPath = $dir . DIRECTORY_SEPARATOR . $storedName;

        if (!move_uploaded_file($tmpPath, $targetPath)) {
            return ['uploaded' => false, 'error' => 'ไม่สามารถบันทึกไฟล์ลงเซิร์ฟเวอร์ได้ กรุณาตรวจสอบสิทธิ์โฟลเดอร์'];
        }

        @chmod($targetPath, 0644);

        return [
            'uploaded'    => true,
            'stored_name' => $storedName,
            'orig_name'   => $origName,
            'mime'        => $detectedMime ?: (self::ALLOWED_MAP[$ext][0] ?? 'application/octet-stream'),
            'size'        => $size,
            'error'       => null,
        ];
    }

    public static function deleteStored(?string $storedName): void
    {
        $clean = basename((string)($storedName ?? ''));
        if ($clean === '' || $clean === 'index.html' || $clean === '.htaccess') {
            return;
        }
        $fullPath = self::uploadDir() . DIRECTORY_SEPARATOR . $clean;
        if (is_file($fullPath)) {
            @unlink($fullPath);
        }
    }

    private static function uploadErrorMessage(int $code): string
    {
        switch ($code) {
            case UPLOAD_ERR_INI_SIZE:
            case UPLOAD_ERR_FORM_SIZE:
                return 'ไฟล์มีขนาดใหญ่เกินกว่าที่เซิร์ฟเวอร์กำหนด';
            case UPLOAD_ERR_PARTIAL:
                return 'อัปโหลดไฟล์ไม่สมบูรณ์ กรุณาลองใหม่';
            case UPLOAD_ERR_NO_TMP_DIR:
                return 'ไม่พบโฟลเดอร์ชั่วคราวบนเซิร์ฟเวอร์';
            case UPLOAD_ERR_CANT_WRITE:
                return 'ไม่สามารถเขียนไฟล์ลงดิสก์ได้';
            default:
                return 'เกิดข้อผิดพลาดระหว่างอัปโหลดไฟล์';
        }
    }
}

