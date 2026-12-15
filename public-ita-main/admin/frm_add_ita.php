<?php
declare(strict_types=1);

require_once __DIR__ . '/ita_empty_session.php';
Rbac::requirePermission($conn, 'ita.upload');

$moitId = isset($_GET['moit']) ? (int)$_GET['moit'] : 0;
$year   = trim((string)($_GET['year'] ?? Helpers::getDefaultFiscalYear($conn)));

$stmtM = $conn->prepare("SELECT m.*, k.kpi AS kpi_name FROM ita_moit m LEFT JOIN ita_kpi k ON k.id = CAST(m.kpi AS UNSIGNED) WHERE m.id = :id LIMIT 1");
$stmtM->execute([':id' => $moitId]);
$moitRow = $stmtM->fetch();

if (!$moitRow) {
    Helpers::setFlash('error', 'ไม่พบหมวดหมู่ MOIT ที่ต้องการอัปโหลดเอกสาร');
    Helpers::redirect('index.php?year=' . urlencode($year));
}


$stmtMax = $conn->prepare("SELECT COALESCE(MAX(sort_ita), 0) FROM ita WHERE moit = :m");
$stmtMax->execute([':m' => $moitId]);
$nextSort = floor((float)$stmtMax->fetchColumn()) + 1;

$pageTitle   = 'อัปโหลดไฟล์ ITA ประจำปีงบประมาณ ' . $moitRow['year'];
$basePath    = '../';
$activeMenu  = 'admin_ita';
$isAdminArea = true;

require dirname(__DIR__) . '/components/layout_head.php';
require dirname(__DIR__) . '/components/layout_sidebar.php';
require dirname(__DIR__) . '/components/layout_navbar.php';
?>

<div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-3">
  <div>
    <h1 class="h4 fw-bold mb-1">อัปโหลดไฟล์ / เพิ่มรายการ ITA ปีงบประมาณ พ.ศ. <?= e($moitRow['year']) ?></h1>
    <div class="small text-muted">
      <strong><?= e($moitRow['kpi_name'] ?? '') ?></strong> &rsaquo; <?= e($moitRow['moit']) ?>
    </div>
  </div>
  <a href="index.php?year=<?= urlencode((string)$moitRow['year']) ?>" class="btn btn-light border">
    <i data-lucide="arrow-left" style="width:16px;height:16px;"></i> กลับหน้าจัดการ
  </a>
</div>

<div class="ita-card">
  <div class="ita-card-body">
    <form action="sql_insert_ita.php" method="post" enctype="multipart/form-data">
      <?= Csrf::field() ?>
      <input type="hidden" name="moit" value="<?= (int)$moitRow['id'] ?>" />
      <input type="hidden" name="year" value="<?= e($moitRow['year']) ?>" />

      <div class="row g-3">
        <div class="col-12 col-md-9">
          <label class="form-label" for="itaTopic">หัวข้อเอกสาร / รายการ ITA <span class="text-danger">*</span></label>
          <input type="text" class="form-control" id="itaTopic" name="topic" placeholder="เช่น 1. บันทึกข้อความขออนุมัติเผยแพร่..." required />
        </div>

        <div class="col-12 col-md-3">
          <label class="form-label" for="sortIta">ลำดับข้อ (รองรับทศนิยม เช่น 1, 1.1)</label>
          <input type="number" step="0.1" min="0" class="form-control" id="sortIta" name="sort_ita" value="<?= e((string)$nextSort) ?>" />
        </div>

        <div class="col-12">
          <label class="form-label">นำเข้าไฟล์แนบเอกสาร (PDF, Word, Excel, PowerPoint, รูปภาพ, ZIP สูงสุด 50 MB)</label>
          <div class="ita-dropzone">
            <i data-lucide="upload-cloud" class="text-primary mb-2" style="width:36px;height:36px;"></i>
            <div class="fw-semibold text-dark" data-dropzone-filename="1">คลิกเพื่อเลือกไฟล์ หรือ ลากไฟล์มาวางบริเวณนี้</div>
            <div class="small text-muted mt-1">รองรับไฟล์ PDF, Word, Excel, PowerPoint, รูปภาพ และ ZIP ขนาดไม่เกิน 50 MB</div>
            <input type="file" class="d-none" name="doc_file" accept=".pdf,.doc,.docx,.xls,.xlsx,.ppt,.pptx,.jpg,.jpeg,.png,.webp,.zip" />
          </div>
        </div>

        <div class="col-12 col-md-8">
          <label class="form-label" for="fileLink">หรือระบุลิงก์เผยแพร่ภายนอก (URL https://...)</label>
          <input type="url" class="form-control" id="fileLink" name="filelink" placeholder="https://..." />
        </div>

        <div class="col-12 col-md-4">
          <label class="form-label" for="headingFlag">รูปแบบรายการ (หัวเรื่อง Heading)</label>
          <select id="headingFlag" name="heading" class="form-select ita-searchable-select">
            <option value="N" selected>ไม่ใช่ (รายการเอกสาร/ลิงก์ปกติ)</option>
            <option value="Y">ใช่ (หัวข้อหลักเน้นสี)</option>
          </select>
        </div>

        <div class="col-12 pt-2 d-flex gap-2">
          <button type="submit" class="btn btn-primary">
            <i data-lucide="upload" style="width:16px;height:16px;"></i> บันทึกและอัปโหลดข้อมูล
          </button>
          <a href="index.php?year=<?= urlencode((string)$moitRow['year']) ?>" class="btn btn-outline-secondary">ยกเลิก</a>
        </div>
      </div>
    </form>
  </div>
</div>

<?php require dirname(__DIR__) . '/components/layout_footer.php';
