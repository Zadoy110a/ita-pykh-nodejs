<?php
declare(strict_types=1);

require_once __DIR__ . '/ita_empty_session.php';
Rbac::requirePermission($conn, 'kpi.manage');

$year = trim((string)($_GET['year'] ?? Helpers::getDefaultFiscalYear($conn)));
$departments = Helpers::getDepartments($conn);
$fiscalYears = Helpers::getFiscalYears($conn);

$pageTitle   = 'เพิ่มตัวชี้วัด (KPI) ปีงบประมาณ ' . $year;
$basePath    = '../';
$activeMenu  = 'admin_ita';
$isAdminArea = true;

require dirname(__DIR__) . '/components/layout_head.php';
require dirname(__DIR__) . '/components/layout_sidebar.php';
require dirname(__DIR__) . '/components/layout_navbar.php';
?>

<div class="d-flex align-items-center justify-content-between mb-3">
  <div>
    <h1 class="h4 fw-bold mb-0">เพิ่มตัวชี้วัดหลัก (KPI) ประจำปีงบประมาณ พ.ศ. <?= e($year) ?></h1>
    <div class="small text-muted">สร้างหมวดตัวชี้วัดหลักเพื่อรองรับการเพิ่มหัวข้อ MOIT และอัปโหลดเอกสาร</div>
  </div>
  <a href="index.php?year=<?= urlencode($year) ?>" class="btn btn-light border">
    <i data-lucide="arrow-left" style="width:16px;height:16px;"></i> กลับหน้าจัดการ
  </a>
</div>

<div class="ita-card">
  <div class="ita-card-body">
    <form action="sql_insert_kpi.php" method="post">
      <?= Csrf::field() ?>
      <div class="row g-3">
        <div class="col-12">
          <label class="form-label" for="kpiName">ชื่อตัวชี้วัด (KPI) <span class="text-danger">*</span></label>
          <input type="text" class="form-control" id="kpiName" name="kpi" placeholder="เช่น ตัวชี้วัดที่ 1 การเปิดเผยข้อมูล" required />
        </div>

        <div class="col-12 col-md-4">
          <label class="form-label" for="kpiYear">ปีงบประมาณ (พ.ศ.) <span class="text-danger">*</span></label>
          <select id="kpiYear" name="year" class="form-select ita-searchable-select" required>
            <?php foreach ($fiscalYears as $fy): ?>
              <option value="<?= e($fy['year_th']) ?>" <?= $year === (string)$fy['year_th'] ? 'selected' : '' ?>>
                ปีงบประมาณ <?= e($fy['year_th']) ?>
              </option>
            <?php endforeach; ?>
          </select>
        </div>

        <div class="col-12 col-md-4">
          <label class="form-label" for="moitRef">MOIT ที่เกี่ยวข้อง <span class="text-danger">*</span></label>
          <input type="text" class="form-control" id="moitRef" name="moit_ref" value="MOIT " placeholder="เช่น MOIT 1 - 2" required />
        </div>

        <div class="col-12 col-md-4">
          <label class="form-label" for="mainDep">กลุ่มงานผู้รับผิดชอบ <span class="text-danger">*</span></label>
          <select id="mainDep" name="main_dep" class="form-select ita-searchable-select" required>
            <option value="">-- เลือกผู้รับผิดชอบ --</option>
            <?php foreach ($departments as $d): ?>
              <option value="<?= e($d['name']) ?>" <?= $d['name'] === 'คณะกรรมการ ITA' ? 'selected' : '' ?>>
                <?= e($d['name']) ?>
              </option>
            <?php endforeach; ?>
          </select>
        </div>

        <div class="col-12 col-md-4">
          <label class="form-label" for="sortOrder">ลำดับการแสดงผล</label>
          <input type="number" class="form-control" id="sortOrder" name="sort_order" value="0" min="0" />
        </div>

        <div class="col-12 pt-2 d-flex gap-2">
          <button type="submit" class="btn btn-primary">
            <i data-lucide="save" style="width:16px;height:16px;"></i> บันทึกตัวชี้วัด
          </button>
          <a href="index.php?year=<?= urlencode($year) ?>" class="btn btn-outline-secondary">ยกเลิก</a>
        </div>
      </div>
    </form>
  </div>
</div>

<?php require dirname(__DIR__) . '/components/layout_footer.php';
