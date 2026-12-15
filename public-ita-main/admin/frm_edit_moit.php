<?php
declare(strict_types=1);

require_once __DIR__ . '/ita_empty_session.php';
Rbac::requirePermission($conn, 'moit.manage');

$id   = isset($_GET['id']) ? (int)$_GET['id'] : 0;
$year = trim((string)($_GET['year'] ?? Helpers::getDefaultFiscalYear($conn)));

$stmt = $conn->prepare("SELECT * FROM ita_moit WHERE id = :id LIMIT 1");
$stmt->execute([':id' => $id]);
$row = $stmt->fetch();

if (!$row) {
    Helpers::setFlash('error', 'ไม่พบข้อมูล MOIT ที่ต้องการแก้ไข');
    Helpers::redirect('index.php?year=' . urlencode($year));
}

$stmtKpis = $conn->prepare("SELECT id, kpi, moit_ref FROM ita_kpi WHERE year = :y ORDER BY sort_order ASC, id ASC");
$stmtKpis->execute([':y' => $row['year']]);
$kpisInYear = $stmtKpis->fetchAll();

$pageTitle   = 'แก้ไขหัวข้อ MOIT';
$basePath    = '../';
$activeMenu  = 'admin_ita';
$isAdminArea = true;

require dirname(__DIR__) . '/components/layout_head.php';
require dirname(__DIR__) . '/components/layout_sidebar.php';
require dirname(__DIR__) . '/components/layout_navbar.php';
?>

<div class="d-flex align-items-center justify-content-between mb-3">
  <div>
    <h1 class="h4 fw-bold mb-0">แก้ไขหมวดหมู่ MOIT ประจำปีงบประมาณ พ.ศ. <?= e($row['year']) ?></h1>
    <div class="small text-muted">ปรับปรุงชื่อหมวดหมู่ ตัวชี้วัดต้นสังกัด หรือลำดับการแสดงผล</div>
  </div>
  <a href="index.php?year=<?= urlencode((string)$row['year']) ?>" class="btn btn-light border">
    <i data-lucide="arrow-left" style="width:16px;height:16px;"></i> กลับหน้าจัดการ
  </a>
</div>

<div class="ita-card">
  <div class="ita-card-body">
    <form action="sql_update_moit.php" method="post">
      <?= Csrf::field() ?>
      <input type="hidden" name="id" value="<?= (int)$row['id'] ?>" />
      <input type="hidden" name="year" value="<?= e($row['year']) ?>" />

      <div class="row g-3">
        <div class="col-12 col-md-8">
          <label class="form-label" for="moitKpi">ตัวชี้วัด (KPI) ต้นสังกัด</label>
          <select id="moitKpi" name="kpi" class="form-select ita-searchable-select" required>
            <?php foreach ($kpisInYear as $k): ?>
              <option value="<?= (int)$k['id'] ?>" <?= ((int)$row['kpi'] === (int)$k['id']) ? 'selected' : '' ?>>
                <?= e($k['kpi']) ?> (<?= e($k['moit_ref']) ?>)
              </option>
            <?php endforeach; ?>
          </select>
        </div>

        <div class="col-12 col-md-4">
          <label class="form-label" for="sortOrder">ลำดับการแสดงผล</label>
          <input type="number" class="form-control" id="sortOrder" name="sort_order" value="<?= (int)($row['sort_order'] ?? 0) ?>" min="0" />
        </div>

        <div class="col-12">
          <label class="form-label" for="moitName">ชื่อหมวดหมู่ MOIT <span class="text-danger">*</span></label>
          <textarea class="form-control" id="moitName" name="moit" rows="3" required><?= e($row['moit']) ?></textarea>
        </div>

        <div class="col-12 pt-2 d-flex gap-2">
          <button type="submit" class="btn btn-primary">
            <i data-lucide="save" style="width:16px;height:16px;"></i> อัปเดต MOIT
          </button>
          <a href="index.php?year=<?= urlencode((string)$row['year']) ?>" class="btn btn-outline-secondary">ยกเลิก</a>
        </div>
      </div>
    </form>
  </div>
</div>

<?php require dirname(__DIR__) . '/components/layout_footer.php';
