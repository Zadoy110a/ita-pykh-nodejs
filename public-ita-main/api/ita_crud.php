<?php
declare(strict_types=1);


define('ITA_JSON_API', true);
require_once dirname(__DIR__) . '/core/bootstrap.php';
require_once dirname(__DIR__) . '/components/admin_ita_workspace_fragment.php';

Auth::requireLogin(true);

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
    Helpers::jsonResponse(['success' => false, 'message' => 'รองรับเฉพาะคำขอแบบ POST เท่านั้น'], 405);
}

Csrf::requireValid(true);

$action = trim((string)($_POST['action'] ?? ''));

$filterOpts = [
    'year'     => trim((string)($_POST['filter_year'] ?? Helpers::getDefaultFiscalYear($conn))),
    'dep'      => trim((string)($_POST['filter_dep'] ?? '')),
    'kpi_id'   => (int)($_POST['filter_kpi_id'] ?? 0),
    'view'     => (string)($_POST['filter_view'] ?? 'accordion'),
    'page'     => max(1, (int)($_POST['filter_page'] ?? 1)),
    'per_page' => (int)($_POST['filter_per_page'] ?? 25),
];

$active = ['type' => '', 'id' => 0, 'kpi_id' => 0, 'moit_id' => 0];
$message = '';

switch ($action) {
    case 'kpi_create':
        Rbac::requirePermission($conn, 'kpi.manage', true);
        $kpi       = trim((string)($_POST['kpi'] ?? ''));
        $year      = trim((string)($_POST['year'] ?? $filterOpts['year']));
        $moitRef   = trim((string)($_POST['moit_ref'] ?? ''));
        $mainDep   = trim((string)($_POST['main_dep'] ?? ''));
        $sortOrder = (int)($_POST['sort_order'] ?? 0);

        if ($kpi === '' || $year === '' || $moitRef === '' || $mainDep === '') {
            Helpers::jsonResponse(['success' => false, 'message' => 'กรุณากรอกข้อมูลตัวชี้วัดให้ครบถ้วน'], 422);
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
        $newId = (int)$conn->lastInsertId();
        AuditLogger::log($conn, 'CREATE', 'kpi', (string)$newId, "เพิ่มตัวชี้วัด ปี {$year}: {$kpi}", null, [
            'kpi' => $kpi, 'year' => $year, 'moit_ref' => $moitRef, 'main_dep' => $mainDep,
        ]);
        $active = ['type' => 'kpi', 'id' => $newId, 'kpi_id' => $newId, 'moit_id' => 0];
        $message = 'เพิ่มตัวชี้วัดเรียบร้อยแล้ว';
        break;

    case 'kpi_update':
        Rbac::requirePermission($conn, 'kpi.manage', true);
        $id        = (int)($_POST['id'] ?? 0);
        $kpi       = trim((string)($_POST['kpi'] ?? ''));
        $year      = trim((string)($_POST['year'] ?? $filterOpts['year']));
        $moitRef   = trim((string)($_POST['moit_ref'] ?? ''));
        $mainDep   = trim((string)($_POST['main_dep'] ?? ''));
        $sortOrder = (int)($_POST['sort_order'] ?? 0);

        if ($id <= 0 || $kpi === '' || $year === '') {
            Helpers::jsonResponse(['success' => false, 'message' => 'ข้อมูลสำหรับแก้ไขตัวชี้วัดไม่ครบถ้วน'], 422);
        }

        $oldStmt = $conn->prepare("SELECT kpi, year, moit_ref, main_dep, sort_order FROM ita_kpi WHERE id = :id LIMIT 1");
        $oldStmt->execute([':id' => $id]);
        $oldRow = $oldStmt->fetch();
        if (!$oldRow) {
            Helpers::jsonResponse(['success' => false, 'message' => 'ไม่พบข้อมูลตัวชี้วัดที่ต้องการแก้ไข'], 404);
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
        AuditLogger::log($conn, 'UPDATE', 'kpi', (string)$id, "แก้ไขตัวชี้วัด ปี {$year}: {$kpi}", $oldRow, [
            'kpi' => $kpi, 'year' => $year, 'moit_ref' => $moitRef, 'main_dep' => $mainDep,
        ]);
        $active = ['type' => 'kpi', 'id' => $id, 'kpi_id' => $id, 'moit_id' => 0];
        $message = 'บันทึกการแก้ไขตัวชี้วัดเรียบร้อยแล้ว';
        break;

    case 'kpi_delete':
        Rbac::requirePermission($conn, 'kpi.delete', true);
        $id = (int)($_POST['id'] ?? 0);
        $stmtOld = $conn->prepare("SELECT * FROM ita_kpi WHERE id = :id LIMIT 1");
        $stmtOld->execute([':id' => $id]);
        $oldRow = $stmtOld->fetch();
        if (!$oldRow) {
            Helpers::jsonResponse(['success' => false, 'message' => 'ไม่พบตัวชี้วัดที่ต้องการลบ'], 404);
        }

        $cntStmt = $conn->prepare("SELECT COUNT(*) FROM ita_moit WHERE CAST(kpi AS UNSIGNED) = :kid");
        $cntStmt->execute([':kid' => $id]);
        if ((int)$cntStmt->fetchColumn() > 0) {
            Helpers::jsonResponse(['success' => false, 'message' => 'ไม่สามารถลบตัวชี้วัดได้ เนื่องจากยังมีหมวดหมู่ MOIT อยู่ภายใน'], 409);
        }

        $conn->prepare("DELETE FROM ita_kpi WHERE id = :id")->execute([':id' => $id]);
        AuditLogger::log($conn, 'DELETE', 'kpi', (string)$id, "ลบตัวชี้วัด: {$oldRow['kpi']}", $oldRow, null);
        $message = 'ลบตัวชี้วัดเรียบร้อยแล้ว';
        break;

    case 'moit_create':
        Rbac::requirePermission($conn, 'moit.manage', true);
        $kpiId     = (int)($_POST['kpi'] ?? 0);
        $year      = trim((string)($_POST['year'] ?? $filterOpts['year']));
        $moit      = trim((string)($_POST['moit'] ?? ''));
        $sortOrder = (int)($_POST['sort_order'] ?? 0);

        if ($kpiId <= 0 || $moit === '') {
            Helpers::jsonResponse(['success' => false, 'message' => 'กรุณาระบุชื่อหมวดหมู่ MOIT ให้ครบถ้วน'], 422);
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
        $newId = (int)$conn->lastInsertId();
        AuditLogger::log($conn, 'CREATE', 'moit', (string)$newId, "เพิ่มหมวด MOIT ปี {$year}: " . mb_substr($moit, 0, 100), null, [
            'kpi' => $kpiId, 'year' => $year, 'moit' => $moit,
        ]);
        $active = ['type' => 'moit', 'id' => $newId, 'kpi_id' => $kpiId, 'moit_id' => $newId];
        $message = 'เพิ่มหมวดหมู่ MOIT เรียบร้อยแล้ว';
        break;

    case 'moit_update':
        Rbac::requirePermission($conn, 'moit.manage', true);
        $id        = (int)($_POST['id'] ?? 0);
        $moit      = trim((string)($_POST['moit'] ?? ''));
        $kpiId     = (int)($_POST['kpi'] ?? 0);
        $sortOrder = (int)($_POST['sort_order'] ?? 0);

        $stmtOld = $conn->prepare("SELECT * FROM ita_moit WHERE id = :id LIMIT 1");
        $stmtOld->execute([':id' => $id]);
        $oldRow = $stmtOld->fetch();
        if (!$oldRow || $moit === '') {
            Helpers::jsonResponse(['success' => false, 'message' => 'ข้อมูลสำหรับแก้ไขหมวด MOIT ไม่ถูกต้อง'], 422);
        }

        $targetKpi = $kpiId > 0 ? $kpiId : (int)$oldRow['kpi'];
        $stmt = $conn->prepare(
            "UPDATE ita_moit SET moit = :moit, kpi = :kpi, sort_order = :sort_order, updated_at = NOW() WHERE id = :id"
        );
        $stmt->execute([
            ':id'         => $id,
            ':moit'       => $moit,
            ':kpi'        => (string)$targetKpi,
            ':sort_order' => $sortOrder,
        ]);
        AuditLogger::log($conn, 'UPDATE', 'moit', (string)$id, 'แก้ไขหมวด MOIT: ' . mb_substr($moit, 0, 100), $oldRow, [
            'moit' => $moit, 'kpi' => $targetKpi,
        ]);
        $active = ['type' => 'moit', 'id' => $id, 'kpi_id' => $targetKpi, 'moit_id' => $id];
        $message = 'บันทึกการแก้ไขหมวด MOIT เรียบร้อยแล้ว';
        break;

    case 'moit_delete':
        Rbac::requirePermission($conn, 'moit.delete', true);
        $id = (int)($_POST['id'] ?? 0);
        $stmtOld = $conn->prepare("SELECT * FROM ita_moit WHERE id = :id LIMIT 1");
        $stmtOld->execute([':id' => $id]);
        $oldRow = $stmtOld->fetch();
        if (!$oldRow) {
            Helpers::jsonResponse(['success' => false, 'message' => 'ไม่พบหมวดหมู่ MOIT ที่ต้องการลบ'], 404);
        }

        $cntStmt = $conn->prepare("SELECT COUNT(*) FROM ita WHERE moit = :mid");
        $cntStmt->execute([':mid' => $id]);
        if ((int)$cntStmt->fetchColumn() > 0) {
            Helpers::jsonResponse(['success' => false, 'message' => 'ไม่สามารถลบหมวด MOIT ได้ เนื่องจากยังมีรายการเอกสารอยู่ภายใน'], 409);
        }

        $conn->prepare("DELETE FROM ita_moit WHERE id = :id")->execute([':id' => $id]);
        AuditLogger::log($conn, 'DELETE', 'moit', (string)$id, 'ลบหมวด MOIT: ' . mb_substr((string)$oldRow['moit'], 0, 100), $oldRow, null);
        $active = ['type' => 'kpi', 'id' => (int)$oldRow['kpi'], 'kpi_id' => (int)$oldRow['kpi'], 'moit_id' => 0];
        $message = 'ลบหมวดหมู่ MOIT เรียบร้อยแล้ว';
        break;

    case 'ita_create':
        Rbac::requirePermission($conn, 'ita.upload', true);
        $topic    = trim((string)($_POST['topic'] ?? ''));
        $moit     = (int)($_POST['moit'] ?? 0);
        $kpiId    = (int)($_POST['kpi_id'] ?? 0);
        $year     = trim((string)($_POST['year'] ?? $filterOpts['year']));
        $rawLink  = trim((string)($_POST['filelink'] ?? ''));
        $filelink = $rawLink !== '' ? Helpers::sanitizeUrl($rawLink) : '';
        $heading  = (($_POST['heading'] ?? 'N') === 'Y') ? 'Y' : 'N';

        $rawSortCode = trim((string)($_POST['sort_code'] ?? $_POST['sort_ita'] ?? ''));
        $sortCode    = NaturalSorter::normalizeSortCode($rawSortCode);
        if ($sortCode === '') {
            $sortCode = NaturalSorter::extractSortCodeFromTopic($topic);
        }
        $sortIta = NaturalSorter::toLegacyFloat($sortCode);

        if ($topic === '' || $moit <= 0) {
            Helpers::jsonResponse(['success' => false, 'message' => 'กรุณาระบุหัวข้อเอกสารให้ครบถ้วน'], 422);
        }
        if ($rawLink !== '' && $filelink === '') {
            Helpers::jsonResponse(['success' => false, 'message' => 'รูปแบบลิงก์ไม่ถูกต้อง (ต้องขึ้นต้นด้วย http:// หรือ https://)'], 422);
        }

        $upload = FileUploader::handle($_FILES['doc_file'] ?? null, $conn);
        if (!empty($upload['error'])) {
            Helpers::jsonResponse(['success' => false, 'message' => $upload['error']], 422);
        }

        $stamp = date('Y-m-d H:i:s');
        $stmt = $conn->prepare(
            "INSERT INTO ita
             (sort_ita, sort_code, topic, heading, moit, fileita, filename, filetype, file_size, filelink, stamp, year, uploaded_by, updated_at)
             VALUES
             (:sort_ita, :sort_code, :topic, :heading, :moit, :fileita, :filename, :filetype, :file_size, :filelink, :stamp, :year, :uid, NOW())"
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
        ]);
        $newId = (int)$conn->lastInsertId();

        if ($kpiId <= 0) {
            $kLookup = $conn->prepare("SELECT kpi FROM ita_moit WHERE id = :m LIMIT 1");
            $kLookup->execute([':m' => $moit]);
            $kpiId = (int)$kLookup->fetchColumn();
        }

        AuditLogger::log($conn, 'UPLOAD_ITA', 'ita', (string)$newId, "อัปโหลด/เพิ่มรายการ ITA ปี {$year}: " . mb_substr($topic, 0, 120), null, [
            'moit' => $moit, 'topic' => $topic, 'filename' => $upload['orig_name'],
        ]);
        $active = ['type' => 'ita', 'id' => $newId, 'kpi_id' => $kpiId, 'moit_id' => $moit];
        $message = $upload['uploaded'] ? 'อัปโหลดไฟล์และบันทึกข้อมูลเรียบร้อย' : 'เพิ่มรายการเอกสารเรียบร้อย';
        break;

    case 'ita_update':
        Rbac::requirePermission($conn, 'ita.edit', true);
        $id       = (int)($_POST['id'] ?? 0);
        $topic    = trim((string)($_POST['topic'] ?? ''));
        $moit     = (int)($_POST['moit'] ?? 0);
        $kpiId    = (int)($_POST['kpi_id'] ?? 0);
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
            Helpers::jsonResponse(['success' => false, 'message' => 'ไม่พบรายการหรือข้อมูลไม่ครบถ้วน'], 422);
        }
        if ($rawLink !== '' && $filelink === '') {
            Helpers::jsonResponse(['success' => false, 'message' => 'รูปแบบลิงก์ไม่ถูกต้อง'], 422);
        }

        $upload = FileUploader::handle($_FILES['doc_file'] ?? null, $conn);
        if (!empty($upload['error'])) {
            Helpers::jsonResponse(['success' => false, 'message' => $upload['error']], 422);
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

        if ($kpiId <= 0) {
            $kLookup = $conn->prepare("SELECT kpi FROM ita_moit WHERE id = :m LIMIT 1");
            $kLookup->execute([':m' => $moit]);
            $kpiId = (int)$kLookup->fetchColumn();
        }

        AuditLogger::log($conn, 'UPDATE_ITA', 'ita', (string)$id, 'แก้ไขรายการ ITA: ' . mb_substr($topic, 0, 120), [
            'topic' => $oldRow['topic'], 'filename' => $oldRow['filename'],
        ], [
            'topic' => $topic, 'filename' => $filename, 'file_replaced' => $upload['uploaded'],
        ]);
        $active = ['type' => 'ita', 'id' => $id, 'kpi_id' => $kpiId, 'moit_id' => $moit];
        $message = 'บันทึกการแก้ไขรายการเอกสารเรียบร้อย';
        break;

    case 'ita_delete':
        Rbac::requirePermission($conn, 'ita.delete', true);
        $id = (int)($_POST['id'] ?? 0);
        $stmtOld = $conn->prepare("SELECT * FROM ita WHERE id = :id LIMIT 1");
        $stmtOld->execute([':id' => $id]);
        $oldRow = $stmtOld->fetch();
        if (!$oldRow) {
            Helpers::jsonResponse(['success' => false, 'message' => 'ไม่พบรายการที่ต้องการลบ'], 404);
        }

        if (!empty($oldRow['filetype']) && !empty($oldRow['fileita'])) {
            FileUploader::deleteStored((string)$oldRow['fileita']);
        }
        $conn->prepare("DELETE FROM ita WHERE id = :id")->execute([':id' => $id]);

        $moitId = (int)$oldRow['moit'];
        $kLookup = $conn->prepare("SELECT kpi FROM ita_moit WHERE id = :m LIMIT 1");
        $kLookup->execute([':m' => $moitId]);
        $kpiId = (int)$kLookup->fetchColumn();

        AuditLogger::log($conn, 'DELETE_ITA', 'ita', (string)$id, 'ลบรายการ ITA: ' . mb_substr((string)$oldRow['topic'], 0, 120), [
            'topic' => $oldRow['topic'], 'fileita' => $oldRow['fileita'],
        ], null);
        $active = ['type' => 'moit', 'id' => $moitId, 'kpi_id' => $kpiId, 'moit_id' => $moitId];
        $message = 'ลบรายการและไฟล์แนบเรียบร้อยแล้ว';
        break;

    case 'auto_sort_year':
        Rbac::requirePermission($conn, 'kpi.manage', true);
        $targetYear = $filterOpts['year'];
        $conn->beginTransaction();
        try {
            
            $stmtK = $conn->prepare("SELECT * FROM ita_kpi WHERE year = :y");
            $stmtK->execute([':y' => $targetYear]);
            $kpis = NaturalSorter::sortKpis($stmtK->fetchAll());
            $updK = $conn->prepare("UPDATE ita_kpi SET sort_order = :ord WHERE id = :id");
            foreach ($kpis as $i => $k) {
                $updK->execute([':ord' => ($i + 1), ':id' => (int)$k['id']]);
            }

            
            $stmtM = $conn->prepare("SELECT * FROM ita_moit WHERE year = :y");
            $stmtM->execute([':y' => $targetYear]);
            $moits = NaturalSorter::sortMoits($stmtM->fetchAll());
            $updM = $conn->prepare("UPDATE ita_moit SET sort_order = :ord WHERE id = :id");
            foreach ($moits as $i => $m) {
                $updM->execute([':ord' => ($i + 1), ':id' => (int)$m['id']]);
            }

            
            $stmtI = $conn->prepare("SELECT id, topic, sort_code, sort_ita FROM ita WHERE year = :y");
            $stmtI->execute([':y' => $targetYear]);
            $updI = $conn->prepare("UPDATE ita SET sort_code = :sc, sort_ita = :si WHERE id = :id");
            $synced = 0;
            foreach ($stmtI->fetchAll() as $it) {
                $code = NaturalSorter::extractSortCodeFromTopic((string)$it['topic']);
                if ($code === '') {
                    $code = NaturalSorter::resolveItaCode($it);
                }
                if ($code !== '') {
                    $updI->execute([
                        ':sc' => $code,
                        ':si' => NaturalSorter::toLegacyFloat($code),
                        ':id' => (int)$it['id'],
                    ]);
                    $synced++;
                }
            }
            $conn->commit();
            AuditLogger::log($conn, 'AUTO_SORT', 'ita', $targetYear, "จัดเรียงลำดับตามหมายเลขข้อ ปี {$targetYear} ({$synced} รายการ)");
            $message = "จัดเรียงลำดับตามหมายเลขข้อเรียบร้อยแล้ว ({$synced} รายการ)";
        } catch (Throwable $e) {
            $conn->rollBack();
            Helpers::jsonResponse(['success' => false, 'message' => 'ไม่สามารถจัดเรียงลำดับได้'], 500);
        }
        break;

    default:
        Helpers::jsonResponse(['success' => false, 'message' => 'ไม่พบคำสั่งที่ระบุ'], 400);
}

$rendered = renderAdminItaWorkspace($conn, $filterOpts);

Helpers::jsonResponse([
    'success'     => true,
    'message'     => $message,
    'active'      => $active,
    'html'        => $rendered['html'],
    'kpi_count'   => $rendered['kpi_count'],
    'total_items' => $rendered['total_items'],
    'kpis_list'   => $rendered['kpis_list'],
    'moits_list'  => $rendered['moits_list'],
]);

