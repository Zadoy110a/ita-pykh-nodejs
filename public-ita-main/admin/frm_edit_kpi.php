<?php
declare(strict_types=1);

require_once __DIR__ . '/ita_empty_session.php';
Rbac::requirePermission($conn, 'kpi.manage');

$id   = isset($_GET['id']) ? (int)$_GET['id'] : 0;
$year = trim((string)($_GET['year'] ?? Helpers::getDefaultFiscalYear($conn)));

$stmt = $conn->prepare("SELECT * FROM ita_kpi WHERE id = :id LIMIT 1");
$stmt->execute([':id' => $id]);
$row = $stmt->fetch();

if (!$row) {
    Helpers::setFlash('error', 'ไม่พบข้อมูลตัวชี้วัดที่ต้องการแก้ไข');
    Helpers::redirect('index.php?year=' . urlencode($year));
}

$departments = Helpers::getDepartments($conn);
$fiscalYears = Helpers::getFiscalYears($conn);

$pageTitle   = 'แก้ไขตัวชี้วัด (KPI)';
$basePath    = '../';
$activeMenu  = 'admin_ita';
$isAdminArea = true;

require dirname(__DIR__) . '/components/layout_head.php';
require dirname(__DIR__) . '/components/layout_sidebar.php';
require dirname(__DIR__) . '/components/layout_navbar.php';
?>

<div class="d-flex align-items-center justify-content-between mb-3">
  <div>
    <h1 class="h4 fw-bold mb-0">แก้ไขตัวชี้วัดหลัก (KPI) ปีงบประมาณ พ.ศ. <?= e($row['year']) ?></h1>
    <div class="small text-muted">ปรับปรุงรายละเอียดและผู้รับผิดชอบหลัก</div>
  </div>
  <a href="index.php?year=<?= urlencode((string)$row['year']) ?>" class="btn btn-light border">
    <i data-lucide="arrow-left" style="width:16px;height:16px;"></i> กลับหน้าจัดการ
  </a>
</div>

<div class="ita-card">
  <div class="ita-card-body">
    <form action="sql_update_kpi.php" method="post">
      <?= Csrf::field() ?>
      <input type="hidden" name="id" value="<?= (int)$row['id'] ?>" />

      <div class="row g-3">
        <div class="col-12">
          <label class="form-label" for="kpiName">ชื่อตัวชี้วัด (KPI) <span class="text-danger">*</span></label>
          <input type="text" class="form-control" id="kpiName" name="kpi" value="<?= e($row['kpi']) ?>" required />
        </div>

        <div class="col-12 col-md-4">
          <label class="form-label" for="kpiYear">ปีงบประมาณ (พ.ศ.)</label>
          <select id="kpiYear" name="year" class="form-select ita-searchable-select" required>
            <?php foreach ($fiscalYears as $fy): ?>
              <option value="<?= e($fy['year_th']) ?>" <?= (string)$row['year'] === (string)$fy['year_th'] ? 'selected' : '' ?>>
                ปีงบประมาณ <?= e($fy['year_th']) ?>
              </option>
            <?php endforeach; ?>
          </select>
        </div>

        <div class="col-12 col-md-4">
          <label class="form-label" for="moitRef">MOIT ที่เกี่ยวข้อง <span class="text-danger">*</span></label>
          <input type="text" class="form-control" id="moitRef" name="moit_ref" value="<?= e($row['moit_ref']) ?>" required />
        </div>

        <div class="col-12 col-md-4">
          <label class="form-label" for="mainDep">กลุ่มงานผู้รับผิดชอบ <span class="text-danger">*</span></label>
          <select id="mainDep" name="main_dep" class="form-select ita-searchable-select" required>
            <option value="">-- เลือกผู้รับผิดชอบ --</option>
            <?php foreach ($departments as $d): ?>
              <option value="<?= e($d['name']) ?>" <?= ($row['main_dep'] === $d['name']) ? 'selected' : '' ?>>
                <?= e($d['name']) ?>
              </option>
            <?php endforeach; ?>
          </select>
        </div>

        <div class="col-12 col-md-4">
          <label class="form-label" for="sortOrder">ลำดับการแสดงผล</label>
          <input type="number" class="form-control" id="sortOrder" name="sort_order" value="<?= (int)($row['sort_order'] ?? 0) ?>" min="0" />
        </div>

        <div class="col-12 pt-2 d-flex gap-2">
          <button type="submit" class="btn btn-primary">
            <i data-lucide="save" style="width:16px;height:16px;"></i> อัปเดตข้อมูล
          </button>
          <a href="index.php?year=<?= urlencode((string)$row['year']) ?>" class="btn btn-outline-secondary">ยกเลิก</a>
        </div>
      </div>
    </form>
  </div>
</div>

<?php require dirname(__DIR__) . '/components/layout_footer.php';
