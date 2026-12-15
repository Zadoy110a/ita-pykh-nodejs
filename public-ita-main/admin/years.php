<?php
declare(strict_types=1);

require_once __DIR__ . '/ita_empty_session.php';
Rbac::requirePermission($conn, 'year.manage');

$canClearStructure = Rbac::can($conn, 'kpi.delete');
$orgFull = AppConfig::orgFullTitle($conn);


if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    Csrf::requireValid(false);
    $act = (string)($_POST['action'] ?? '');

    if ($act === 'create') {
        $yearTh    = trim((string)($_POST['year_th'] ?? ''));
        $yearAd    = is_numeric($yearTh) ? (string)((int)$yearTh - 543) : trim((string)($_POST['year'] ?? ''));
        $dateStart = trim((string)($_POST['date_start'] ?? ''));
        $dateEnd   = trim((string)($_POST['date_end'] ?? ''));
        $status    = (($_POST['status'] ?? 'Y') === 'Y') ? 'Y' : 'N';
        $manualUrl = Helpers::sanitizeUrl((string)($_POST['manual_url'] ?? ''));
        $desc      = trim((string)($_POST['description'] ?? ''));

        if ($yearTh === '' || !ctype_digit($yearTh) || strlen($yearTh) !== 4) {
            Helpers::setFlash('error', 'กรุณาระบุปีงบประมาณ พ.ศ. เป็นตัวเลข 4 หลัก');
            Helpers::redirect('years.php');
        }

        $chk = $conn->prepare("SELECT COUNT(*) FROM ita_years WHERE year_th = :y");
        $chk->execute([':y' => $yearTh]);
        if ((int)$chk->fetchColumn() > 0) {
            Helpers::setFlash('warning', "ปีงบประมาณ พ.ศ. {$yearTh} มีอยู่ในระบบแล้ว");
            Helpers::redirect('years.php');
        }

        $stmt = $conn->prepare(
            "INSERT INTO ita_years (year, year_th, date_start, date_end, status, manual_url, description)
             VALUES (:y, :yth, :ds, :de, :st, :mu, :desc)"
        );
        $stmt->execute([
            ':y'    => $yearAd,
            ':yth'  => $yearTh,
            ':ds'   => $dateStart ?: ((int)$yearAd - 1) . '-10-01',
            ':de'   => $dateEnd ?: $yearAd . '-09-30',
            ':st'   => $status,
            ':mu'   => $manualUrl ?: null,
            ':desc' => $desc ?: null,
        ]);
        AuditLogger::log($conn, 'CREATE_YEAR', 'years', (string)$conn->lastInsertId(), "เพิ่มปีงบประมาณ พ.ศ. {$yearTh}", null, ['year_th' => $yearTh]);
        Helpers::setFlash('success', "เพิ่มปีงบประมาณ พ.ศ. {$yearTh} เรียบร้อย");
        Helpers::redirect('years.php');
    }

    if ($act === 'update') {
        $id        = (int)($_POST['id'] ?? 0);
        $dateStart = trim((string)($_POST['date_start'] ?? ''));
        $dateEnd   = trim((string)($_POST['date_end'] ?? ''));
        $status    = (($_POST['status'] ?? 'Y') === 'Y') ? 'Y' : 'N';
        $manualUrl = Helpers::sanitizeUrl((string)($_POST['manual_url'] ?? ''));
        $desc      = trim((string)($_POST['description'] ?? ''));

        $stmt = $conn->prepare(
            "UPDATE ita_years SET date_start = :ds, date_end = :de, status = :st, manual_url = :mu, description = :desc WHERE id = :id"
        );
        $stmt->execute([
            ':id'   => $id,
            ':ds'   => $dateStart,
            ':de'   => $dateEnd,
            ':st'   => $status,
            ':mu'   => $manualUrl ?: null,
            ':desc' => $desc ?: null,
        ]);
        AuditLogger::log($conn, 'UPDATE_YEAR', 'years', (string)$id, "แก้ไขข้อมูลปีงบประมาณ ID #{$id}");
        Helpers::setFlash('success', 'บันทึกข้อมูลปีงบประมาณเรียบร้อยแล้ว');
        Helpers::redirect('years.php');
    }

    if ($act === 'clone_structure') {
        $srcYear = trim((string)($_POST['source_year'] ?? ''));
        $dstYear = trim((string)($_POST['target_year'] ?? ''));
        if ($srcYear === '' || $dstYear === '' || $srcYear === $dstYear) {
            Helpers::setFlash('error', 'กรุณาเลือกปีต้นทางและปีปลายทางที่แตกต่างกัน');
            Helpers::redirect('years.php');
        }

        $chkDst = $conn->prepare("SELECT COUNT(*) FROM ita_kpi WHERE year = :y");
        $chkDst->execute([':y' => $dstYear]);
        if ((int)$chkDst->fetchColumn() > 0) {
            Helpers::setFlash('warning', "ปีงบประมาณ {$dstYear} มีตัวชี้วัดอยู่แล้ว หากต้องการคัดลอกใหม่กรุณาล้างโครงสร้างของปี {$dstYear} ก่อน");
            Helpers::redirect('years.php');
        }

        $conn->beginTransaction();
        try {
            $stmtK = $conn->prepare("SELECT * FROM ita_kpi WHERE year = :y");
            $stmtK->execute([':y' => $srcYear]);
            $srcKpis = NaturalSorter::sortKpis($stmtK->fetchAll());

            $insK = $conn->prepare("INSERT INTO ita_kpi (kpi, year, status, main_dep, moit_ref, `show`, collapsed, sort_order, created_by, updated_at) VALUES (:kpi, :year, :status, :dep, :ref, :sh, :col, :ord, :uid, NOW())");
            $selM = $conn->prepare("SELECT * FROM ita_moit WHERE CAST(kpi AS UNSIGNED) = :kid");
            $insM = $conn->prepare("INSERT INTO ita_moit (moit, kpi, year, sort_order, created_by, updated_at) VALUES (:moit, :kpi, :year, :ord, :uid, NOW())");

            $clonedK = 0;
            $clonedM = 0;
            foreach ($srcKpis as $kIdx => $k) {
                $insK->execute([
                    ':kpi'    => $k['kpi'],
                    ':year'   => $dstYear,
                    ':status' => $k['status'],
                    ':dep'    => $k['main_dep'],
                    ':ref'    => $k['moit_ref'],
                    ':sh'     => $k['show'],
                    ':col'    => $k['collapsed'],
                    ':ord'    => ($kIdx + 1),
                    ':uid'    => (int)$_SESSION['id'],
                ]);
                $newKpiId = (int)$conn->lastInsertId();
                $clonedK++;

                $selM->execute([':kid' => (int)$k['id']]);
                $srcMoits = NaturalSorter::sortMoits($selM->fetchAll());
                foreach ($srcMoits as $mIdx => $m) {
                    $insM->execute([
                        ':moit' => trim((string)$m['moit']),
                        ':kpi'  => (string)$newKpiId,
                        ':year' => $dstYear,
                        ':ord'  => ($mIdx + 1),
                        ':uid'  => (int)$_SESSION['id'],
                    ]);
                    $clonedM++;
                }
            }
            $conn->commit();
            AuditLogger::log($conn, 'CLONE_YEAR', 'years', $dstYear, "คัดลอกโครงสร้าง {$clonedK} ตัวชี้วัด และ {$clonedM} หมวด MOIT จากปี {$srcYear} ไปยังปี {$dstYear}");
            Helpers::setFlash('success', "คัดลอกโครงสร้างสำเร็จ: {$clonedK} ตัวชี้วัด และ {$clonedM} หมวด MOIT ไปยังปี {$dstYear}");
        } catch (Throwable $e) {
            $conn->rollBack();
            Helpers::setFlash('error', 'เกิดข้อผิดพลาดระหว่างคัดลอกโครงสร้างปีงบประมาณ');
        }
        Helpers::redirect('years.php');
    }

    
    if ($act === 'clear_structure') {
        Rbac::requirePermission($conn, 'kpi.delete');
        $targetYear  = trim((string)($_POST['year_th'] ?? ''));
        $confirmYear = trim((string)($_POST['confirm_year'] ?? ''));

        if ($targetYear === '' || $confirmYear !== $targetYear) {
            Helpers::setFlash('error', 'เลขปี พ.ศ. ที่พิมพ์ยืนยันไม่ตรงกับปีที่ต้องการล้างโครงสร้าง');
            Helpers::redirect('years.php');
        }

        
        $cntItems = $conn->prepare("SELECT COUNT(*) FROM ita WHERE year = :y");
        $cntItems->execute([':y' => $targetYear]);
        $itemCount = (int)$cntItems->fetchColumn();
        if ($itemCount > 0) {
            Helpers::setFlash('error', "ไม่สามารถล้างโครงสร้างปี {$targetYear} ได้ เนื่องจากยังมีเอกสารแนบอยู่ {$itemCount} รายการ กรุณาลบเอกสารออกก่อนเพื่อป้องกันข้อมูลสูญหาย");
            Helpers::redirect('years.php');
        }

        $conn->beginTransaction();
        try {
            $cntM = $conn->prepare("SELECT COUNT(*) FROM ita_moit WHERE year = :y");
            $cntM->execute([':y' => $targetYear]);
            $moitDeleted = (int)$cntM->fetchColumn();

            $cntK = $conn->prepare("SELECT COUNT(*) FROM ita_kpi WHERE year = :y");
            $cntK->execute([':y' => $targetYear]);
            $kpiDeleted = (int)$cntK->fetchColumn();

            $conn->prepare("DELETE FROM ita_moit WHERE year = :y")->execute([':y' => $targetYear]);
            $conn->prepare("DELETE FROM ita_kpi WHERE year = :y")->execute([':y' => $targetYear]);

            $conn->commit();
            AuditLogger::log(
                $conn,
                'CLEAR_YEAR_STRUCTURE',
                'years',
                $targetYear,
                "ล้างโครงสร้างปีงบประมาณ {$targetYear} ({$kpiDeleted} ตัวชี้วัด, {$moitDeleted} หมวด MOIT)",
                ['kpi_count' => $kpiDeleted, 'moit_count' => $moitDeleted],
                null
            );
            Helpers::setFlash('success', "ล้างโครงสร้างปีงบประมาณ {$targetYear} เรียบร้อยแล้ว ({$kpiDeleted} ตัวชี้วัด, {$moitDeleted} หมวด MOIT)");
        } catch (Throwable $e) {
            $conn->rollBack();
            Helpers::setFlash('error', 'ไม่สามารถล้างโครงสร้างปีงบประมาณได้');
        }
        Helpers::redirect('years.php');
    }

    
    if ($act === 'delete_year') {
        Rbac::requirePermission($conn, 'kpi.delete');
        $id = (int)($_POST['id'] ?? 0);
        $stmtY = $conn->prepare("SELECT * FROM ita_years WHERE id = :id LIMIT 1");
        $stmtY->execute([':id' => $id]);
        $yRow = $stmtY->fetch();
        if (!$yRow) {
            Helpers::setFlash('error', 'ไม่พบปีงบประมาณที่ต้องการลบ');
            Helpers::redirect('years.php');
        }

        $yTh = (string)$yRow['year_th'];
        $hasKpi = (int)$conn->query("SELECT COUNT(*) FROM ita_kpi WHERE year = " . $conn->quote($yTh))->fetchColumn();
        $hasMoit = (int)$conn->query("SELECT COUNT(*) FROM ita_moit WHERE year = " . $conn->quote($yTh))->fetchColumn();
        $hasIta = (int)$conn->query("SELECT COUNT(*) FROM ita WHERE year = " . $conn->quote($yTh))->fetchColumn();

        if ($hasKpi > 0 || $hasMoit > 0 || $hasIta > 0) {
            Helpers::setFlash('warning', "ไม่สามารถลบปีงบประมาณ {$yTh} ได้ เนื่องจากยังมีตัวชี้วัดหรือเอกสารอยู่ภายใน");
            Helpers::redirect('years.php');
        }

        $conn->prepare("DELETE FROM ita_years WHERE id = :id")->execute([':id' => $id]);
        AuditLogger::log($conn, 'DELETE_YEAR', 'years', (string)$id, "ลบปีงบประมาณที่ไม่มีข้อมูล: พ.ศ. {$yTh}", $yRow, null);
        Helpers::setFlash('success', "ลบปีงบประมาณ พ.ศ. {$yTh} เรียบร้อยแล้ว");
        Helpers::redirect('years.php');
    }
}

$latestPublishedYear = Helpers::getDefaultFiscalYear($conn);

$years = $conn->query(
    "SELECT y.*,
            (SELECT COUNT(*) FROM ita_kpi k WHERE k.year = y.year_th) AS kpi_cnt,
            (SELECT COUNT(*) FROM ita_moit m WHERE m.year = y.year_th) AS moit_cnt,
            (SELECT COUNT(*) FROM ita i WHERE i.year = y.year_th) AS item_cnt
     FROM ita_years y
     ORDER BY CAST(y.year_th AS UNSIGNED) DESC"
)->fetchAll();

$pageTitle   = 'จัดการปีงบประมาณ ITA';
$basePath    = '../';
$activeMenu  = 'years';
$isAdminArea = true;

require dirname(__DIR__) . '/components/layout_head.php';
require dirname(__DIR__) . '/components/layout_sidebar.php';
require dirname(__DIR__) . '/components/layout_navbar.php';
?>

<div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-4">
  <div>
    <h1 class="h4 fw-bold mb-1">จัดการปีงบประมาณและคู่มือ ITA <?= e($orgFull) ?></h1>
    <div class="small text-muted">เปิดปีงบประมาณใหม่ คัดลอกโครงสร้างข้ามปี ล้างโครงสร้างอย่างปลอดภัย และกำหนดลิงก์คู่มือประจำปี</div>
  </div>
  <div class="ita-action-group">
    <button class="btn btn-navy" data-bs-toggle="modal" data-bs-target="#cloneYearModal">
      <i data-lucide="copy" style="width:16px;height:16px;"></i> คัดลอกโครงสร้างข้ามปี
    </button>
    <button class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#addYearModal">
      <i data-lucide="calendar-plus" style="width:16px;height:16px;"></i> เพิ่มปีงบประมาณใหม่
    </button>
  </div>
</div>

<div class="alert alert-light border rounded-sm d-flex flex-wrap align-items-center justify-content-between gap-2 mb-4 py-2 px-3 small">
  <div>
    <i data-lucide="info" style="width:15px;height:15px;" class="text-primary me-1"></i>
    ระบบหน้าหลักจะแสดงข้อมูลของ <strong>ปีงบประมาณล่าสุดที่เปิดใช้งานและมีตัวชี้วัดโดยอัตโนมัติ</strong>
    (ปัจจุบันคือ <strong>พ.ศ. <?= e($latestPublishedYear) ?></strong>) และสามารถล้างโครงสร้างได้เฉพาะปีที่ยังไม่มีเอกสารแนบเท่านั้น
  </div>
</div>

<div class="ita-card">
  <div class="ita-card-body p-0">
    <div class="ita-table-container border-0">
      <table class="table ita-table align-middle">
        <thead>
          <tr>
            <th class="text-nowrap">ปีงบประมาณ (พ.ศ.)</th>
            <th class="text-nowrap">ค.ศ.</th>
            <th class="text-nowrap">ช่วงเวลาปีงบประมาณ</th>
            <th class="text-nowrap text-center">โครงสร้างและเอกสาร</th>
            <th class="text-nowrap">คู่มือ ITA ประจำปี</th>
            <th class="text-nowrap" style="width:125px;">สถานะ</th>
            <th class="text-nowrap text-center" style="width:205px;">จัดการ</th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($years as $y): ?>
            <?php
              $yTh       = (string)$y['year_th'];
              $kpiCnt    = (int)$y['kpi_cnt'];
              $moitCnt   = (int)$y['moit_cnt'];
              $itemCnt   = (int)$y['item_cnt'];
              $isLatest  = ($yTh === $latestPublishedYear);
              $canClear  = $canClearStructure && ($kpiCnt > 0 || $moitCnt > 0) && $itemCnt === 0;
              $canDelYr  = $canClearStructure && $kpiCnt === 0 && $moitCnt === 0 && $itemCnt === 0;
            ?>
            <tr>
              <td class="text-nowrap fw-bold text-dark">
                พ.ศ. <?= e($yTh) ?>
                <?php if ($isLatest): ?>
                  <span class="badge badge-soft-primary ms-1">ปีล่าสุดที่เผยแพร่</span>
                <?php endif; ?>
              </td>
              <td class="text-nowrap"><?= e($y['year']) ?></td>
              <td class="text-nowrap small">
                <?= e(ThaiDate::short((string)$y['date_start'], true)) ?> – <?= e(ThaiDate::short((string)$y['date_end'], true)) ?>
              </td>
              <td class="text-nowrap text-center">
                <div class="ita-badge-group justify-content-center">
                  <span class="badge badge-soft-navy"><?= $kpiCnt ?> ตัวชี้วัด</span>
                  <span class="badge badge-soft-info"><?= $moitCnt ?> MOIT</span>
                  <span class="badge badge-soft-success"><?= $itemCnt ?> รายการ</span>
                </div>
              </td>
              <td class="text-nowrap">
                <?php if (!empty($y['manual_url'])): ?>
                  <a href="<?= e(Helpers::sanitizeUrl((string)$y['manual_url'])) ?>" target="_blank" class="btn btn-sm btn-soft-primary">
                    <i data-lucide="book-open" style="width:14px;height:14px;"></i> เปิดคู่มือ
                  </a>
                <?php else: ?>
                  <span class="text-muted small">ใช้คู่มือหลักของหน่วยงาน</span>
                <?php endif; ?>
              </td>
              <td class="text-nowrap">
                <?php if (($y['status'] ?? 'N') === 'Y'): ?>
                  <span class="badge badge-soft-success w-100">เปิดเผยแพร่</span>
                <?php else: ?>
                  <span class="badge badge-soft-muted w-100">ยังไม่เปิดเผยแพร่</span>
                <?php endif; ?>
              </td>
              <td class="text-nowrap text-center">
                <div class="ita-action-group justify-content-center">
                  <a href="index.php?year=<?= urlencode($yTh) ?>" class="btn btn-sm ita-btn-icon btn-soft-primary" title="จัดการข้อมูลปีนี้">
                    <i data-lucide="folder-open" style="width:14px;height:14px;"></i>
                  </a>
                  <button type="button" class="btn btn-sm ita-btn-icon btn-light border text-primary" title="แก้ไขปีงบประมาณ"
                          data-bs-toggle="modal" data-bs-target="#editYearModal<?= (int)$y['id'] ?>">
                    <i data-lucide="pencil" style="width:14px;height:14px;"></i>
                  </button>
                  <?php if ($canClear): ?>
                    <button type="button" class="btn btn-sm ita-btn-icon btn-light border text-warning"
                            title="ล้างโครงสร้างตัวชี้วัดและ MOIT (ไม่มีไฟล์แนบ)"
                            data-bs-toggle="modal" data-bs-target="#clearYearModal<?= (int)$y['id'] ?>">
                      <i data-lucide="eraser" style="width:14px;height:14px;"></i>
                    </button>
                  <?php elseif ($canClearStructure && $itemCnt > 0): ?>
                    <button type="button" class="btn btn-sm ita-btn-icon btn-light border text-muted" disabled
                            title="ไม่สามารถล้างโครงสร้างได้ เนื่องจากมีเอกสารเผยแพร่อยู่ <?= $itemCnt ?> รายการ">
                      <i data-lucide="lock" style="width:14px;height:14px;"></i>
                    </button>
                  <?php endif; ?>
                  <?php if ($canDelYr): ?>
                    <button type="button" class="btn btn-sm ita-btn-icon btn-light border text-danger"
                            title="ลบปีงบประมาณที่ไม่มีข้อมูล"
                            data-confirm-post="years.php"
                            data-confirm-title="ยืนยันลบปีงบประมาณ พ.ศ. <?= e($yTh) ?>?"
                            data-confirm-text="ปีงบประมาณนี้ยังไม่มีข้อมูลตัวชี้วัดและเอกสาร สามารถลบออกได้"
                            data-confirm-btn="ลบปีงบประมาณ"
                            data-fields='<?= e(json_encode(['action' => 'delete_year', 'id' => (int)$y['id']])) ?>'>
                      <i data-lucide="trash-2" style="width:14px;height:14px;"></i>
                    </button>
                  <?php endif; ?>
                </div>
              </td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  </div>
</div>


<?php foreach ($years as $y): ?>
<?php
  $yTh     = (string)$y['year_th'];
  $kpiCnt  = (int)$y['kpi_cnt'];
  $moitCnt = (int)$y['moit_cnt'];
  $itemCnt = (int)$y['item_cnt'];
?>
<div class="modal fade" id="editYearModal<?= (int)$y['id'] ?>" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog">
    <form method="post" action="years.php" class="modal-content rounded-sm">
      <?= Csrf::field() ?>
      <input type="hidden" name="action" value="update" />
      <input type="hidden" name="id" value="<?= (int)$y['id'] ?>" />
      <div class="modal-header">
        <h5 class="modal-title fw-bold">แก้ไขปีงบประมาณ พ.ศ. <?= e($yTh) ?></h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
      </div>
      <div class="modal-body">
        <div class="row g-3">
          <div class="col-6">
            <label class="form-label">วันเริ่มต้น</label>
            <input type="date" name="date_start" class="form-control" value="<?= e($y['date_start']) ?>" />
          </div>
          <div class="col-6">
            <label class="form-label">วันสิ้นสุด</label>
            <input type="date" name="date_end" class="form-control" value="<?= e($y['date_end']) ?>" />
          </div>
          <div class="col-12">
            <label class="form-label">ลิงก์คู่มือประเมิน ITA ประจำปี (URL)</label>
            <input type="url" name="manual_url" class="form-control" value="<?= e($y['manual_url'] ?? '') ?>" placeholder="https://..." />
          </div>
          <div class="col-12">
            <label class="form-label">หมายเหตุเพิ่มเติม</label>
            <input type="text" name="description" class="form-control" value="<?= e($y['description'] ?? '') ?>" />
          </div>
          <div class="col-12">
            <label class="form-label">สถานะการเผยแพร่หน้าสาธารณะ</label>
            <select name="status" class="form-select ita-searchable-select" data-placeholder="เลือกสถานะการเผยแพร่...">
              <option value="Y" <?= ($y['status'] === 'Y') ? 'selected' : '' ?>>เปิดเผยแพร่</option>
              <option value="N" <?= ($y['status'] !== 'Y') ? 'selected' : '' ?>>ยังไม่เปิดเผยแพร่ (ฉบับร่าง)</option>
            </select>
          </div>
        </div>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-light border" data-bs-dismiss="modal">ยกเลิก</button>
        <button type="submit" class="btn btn-primary">บันทึกการเปลี่ยนแปลง</button>
      </div>
    </form>
  </div>
</div>

<?php if ($canClearStructure && ($kpiCnt > 0 || $moitCnt > 0) && $itemCnt === 0): ?>
<div class="modal fade" id="clearYearModal<?= (int)$y['id'] ?>" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog">
    <form method="post" action="years.php" class="modal-content rounded-sm">
      <?= Csrf::field() ?>
      <input type="hidden" name="action" value="clear_structure" />
      <input type="hidden" name="year_th" value="<?= e($yTh) ?>" />
      <div class="modal-header bg-warning bg-opacity-10">
        <h5 class="modal-title fw-bold text-dark">
          <i data-lucide="eraser" style="width:18px;height:18px;" class="text-warning me-1"></i>
          ล้างโครงสร้างปีงบประมาณ พ.ศ. <?= e($yTh) ?>
        </h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
      </div>
      <div class="modal-body">
        <div class="alert alert-warning small rounded-sm mb-3">
          คำสั่งนี้จะลบ <strong>ตัวชี้วัด <?= $kpiCnt ?> รายการ</strong> และ <strong>หมวด MOIT <?= $moitCnt ?> รายการ</strong> ของปี พ.ศ. <?= e($yTh) ?> ออกทั้งหมด เพื่อให้ท่านสามารถจัดทำหรือคัดลอกโครงสร้างใหม่ได้ (ปีนี้ยังไม่มีเอกสารแนบ จึงไม่กระทบไฟล์เอกสารใดๆ)
        </div>
        <label class="form-label" for="confirmClear<?= (int)$y['id'] ?>">
          กรุณาพิมพ์เลขปี <strong class="text-danger"><?= e($yTh) ?></strong> เพื่อยืนยันการล้างโครงสร้าง
        </label>
        <input type="text" class="form-control" id="confirmClear<?= (int)$y['id'] ?>"
               name="confirm_year" placeholder="พิมพ์ <?= e($yTh) ?>"
               pattern="<?= e($yTh) ?>" autocomplete="off" required />
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-light border" data-bs-dismiss="modal">ยกเลิก</button>
        <button type="submit" class="btn btn-danger">
          <i data-lucide="eraser" style="width:15px;height:15px;"></i> ยืนยันล้างโครงสร้าง
        </button>
      </div>
    </form>
  </div>
</div>
<?php endif; ?>
<?php endforeach; ?>


<div class="modal fade" id="addYearModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog">
    <form method="post" action="years.php" class="modal-content rounded-sm">
      <?= Csrf::field() ?>
      <input type="hidden" name="action" value="create" />
      <div class="modal-header">
        <h5 class="modal-title fw-bold">เพิ่มปีงบประมาณใหม่</h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
      </div>
      <div class="modal-body">
        <div class="row g-3">
          <div class="col-12">
            <label class="form-label">ปีงบประมาณ พ.ศ. <span class="text-danger">*</span></label>
            <input type="number" name="year_th" class="form-control" min="2560" max="2650" value="<?= (int)date('Y') + 544 ?>" required />
          </div>
          <div class="col-6">
            <label class="form-label">วันเริ่มต้น</label>
            <input type="date" name="date_start" class="form-control" value="<?= date('Y') ?>-10-01" />
          </div>
          <div class="col-6">
            <label class="form-label">วันสิ้นสุด</label>
            <input type="date" name="date_end" class="form-control" value="<?= (int)date('Y') + 1 ?>-09-30" />
          </div>
          <div class="col-12">
            <label class="form-label">ลิงก์คู่มือประเมิน ITA (URL)</label>
            <input type="url" name="manual_url" class="form-control" placeholder="https://..." />
          </div>
          <div class="col-12">
            <label class="form-label">สถานะการเผยแพร่</label>
            <select name="status" class="form-select ita-searchable-select" data-placeholder="เลือกสถานะการเผยแพร่...">
              <option value="N" selected>ยังไม่เปิดเผยแพร่ (เตรียมโครงสร้างก่อน)</option>
              <option value="Y">เปิดเผยแพร่ทันที</option>
            </select>
          </div>
        </div>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-light border" data-bs-dismiss="modal">ยกเลิก</button>
        <button type="submit" class="btn btn-primary">เพิ่มปีงบประมาณ</button>
      </div>
    </form>
  </div>
</div>


<div class="modal fade" id="cloneYearModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog">
    <form method="post" action="years.php" class="modal-content rounded-sm">
      <?= Csrf::field() ?>
      <input type="hidden" name="action" value="clone_structure" />
      <div class="modal-header">
        <h5 class="modal-title fw-bold">คัดลอกโครงสร้างตัวชี้วัดและ MOIT ข้ามปี</h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
      </div>
      <div class="modal-body">
        <div class="alert alert-info small rounded-sm">
          คัดลอกเฉพาะโครงสร้างตัวชี้วัด (KPI) และหัวข้อ MOIT โดยเรียงลำดับหมายเลขข้อให้อัตโนมัติ (ไม่คัดลอกไฟล์เดิม) หากคัดลอกผิดปีสามารถกดปุ่มล้างโครงสร้างได้ทันที
        </div>
        <div class="mb-3">
          <label class="form-label">ปีงบประมาณต้นทาง</label>
          <select name="source_year" class="form-select ita-searchable-select" required>
            <?php foreach ($years as $y): if ((int)$y['kpi_cnt'] > 0): ?>
              <option value="<?= e($y['year_th']) ?>">ปีงบประมาณ <?= e($y['year_th']) ?> (<?= (int)$y['kpi_cnt'] ?> ตัวชี้วัด / <?= (int)$y['moit_cnt'] ?> MOIT)</option>
            <?php endif; endforeach; ?>
          </select>
        </div>
        <div class="mb-3">
          <label class="form-label">ปีงบประมาณปลายทาง (ต้องยังไม่มีตัวชี้วัด)</label>
          <select name="target_year" class="form-select ita-searchable-select" required>
            <?php foreach ($years as $y): ?>
              <option value="<?= e($y['year_th']) ?>">ปีงบประมาณ <?= e($y['year_th']) ?> (ปัจจุบันมี <?= (int)$y['kpi_cnt'] ?> ตัวชี้วัด)</option>
            <?php endforeach; ?>
          </select>
        </div>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-light border" data-bs-dismiss="modal">ยกเลิก</button>
        <button type="submit" class="btn btn-navy">ดำเนินการคัดลอกโครงสร้าง</button>
      </div>
    </form>
  </div>
</div>

<?php require dirname(__DIR__) . '/components/layout_footer.php';
