<?php
declare(strict_types=1);

require_once __DIR__ . '/ita_empty_session.php';
Rbac::requirePermission($conn, 'moit.manage');

$kpiId = isset($_GET['id']) ? (int)$_GET['id'] : 0;
$year  = trim((string)($_GET['year'] ?? Helpers::getDefaultFiscalYear($conn)));

$stmtKpi = $conn->prepare("SELECT * FROM ita_kpi WHERE id = :id LIMIT 1");
$stmtKpi->execute([':id' => $kpiId]);
$kpiRow = $stmtKpi->fetch();

if (!$kpiRow) {
    Helpers::setFlash('error', 'ไม่พบตัวชี้วัด KPI ต้นทาง');
    Helpers::redirect('index.php?year=' . urlencode($year));
}

$pageTitle   = 'เพิ่มหัวข้อ MOIT ปีงบประมาณ ' . $kpiRow['year'];
$basePath    = '../';
$activeMenu  = 'admin_ita';
$isAdminArea = true;

require dirname(__DIR__) . '/components/layout_head.php';
require dirname(__DIR__) . '/components/layout_sidebar.php';
require dirname(__DIR__) . '/components/layout_navbar.php';
?>

<div class="d-flex align-items-center justify-content-between mb-3">
  <div>
    <h1 class="h4 fw-bold mb-0">เพิ่มหมวดหมู่ MOIT ประจำปีงบประมาณ พ.ศ. <?= e($kpiRow['year']) ?></h1>
    <div class="small text-muted">ภายใต้ตัวชี้วัด: <strong class="text-dark"><?= e($kpiRow['kpi']) ?></strong></div>
  </div>
  <a href="index.php?year=<?= urlencode((string)$kpiRow['year']) ?>" class="btn btn-light border">
    <i data-lucide="arrow-left" style="width:16px;height:16px;"></i> กลับหน้าจัดการ
  </a>
</div>

<div class="ita-card">
  <div class="ita-card-body">
    <form action="sql_insert_moit.php" method="post">
      <?= Csrf::field() ?>
      <input type="hidden" name="kpi" value="<?= (int)$kpiRow['id'] ?>" />
      <input type="hidden" name="year" value="<?= e($kpiRow['year']) ?>" />

      <div class="row g-3">
        <div class="col-12">
          <label class="form-label" for="moitName">ชื่อหมวดหมู่ MOIT <span class="text-danger">*</span></label>
          <textarea class="form-control" id="moitName" name="moit" rows="3" placeholder="เช่น MOIT 1 หน่วยงานมีการวางระบบโดยกำหนดมาตรการเผยแพร่ข้อมูลต่อสาธารณะผ่านเว็บไซต์ของหน่วยงาน" required></textarea>
        </div>
        <div class="col-12 col-md-4">
          <label class="form-label" for="sortOrder">ลำดับการแสดงผล</label>
          <input type="number" class="form-control" id="sortOrder" name="sort_order" value="0" min="0" />
        </div>
        <div class="col-12 pt-2 d-flex gap-2">
          <button type="submit" class="btn btn-primary">
            <i data-lucide="save" style="width:16px;height:16px;"></i> บันทึก MOIT
          </button>
          <a href="index.php?year=<?= urlencode((string)$kpiRow['year']) ?>" class="btn btn-outline-secondary">ยกเลิก</a>
        </div>
      </div>
    </form>
  </div>
</div>

<?php require dirname(__DIR__) . '/components/layout_footer.php';
