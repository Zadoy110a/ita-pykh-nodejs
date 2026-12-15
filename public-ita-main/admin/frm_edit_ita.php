<?php
declare(strict_types=1);

require_once __DIR__ . '/ita_empty_session.php';
Rbac::requirePermission($conn, 'ita.edit');

$id   = isset($_GET['id']) ? (int)$_GET['id'] : 0;
$year = trim((string)($_GET['year'] ?? Helpers::getDefaultFiscalYear($conn)));

$stmt = $conn->prepare(
    "SELECT i.*, m.moit AS moit_name, k.kpi AS kpi_name
     FROM ita i
     LEFT JOIN ita_moit m ON m.id = i.moit
     LEFT JOIN ita_kpi k ON k.id = CAST(m.kpi AS UNSIGNED)
     WHERE i.id = :id LIMIT 1"
);
$stmt->execute([':id' => $id]);
$row = $stmt->fetch();

if (!$row) {
    Helpers::setFlash('error', 'ไม่พบรายการ ITA ที่ต้องการแก้ไข');
    Helpers::redirect('index.php?year=' . urlencode($year));
}

$stmtMoits = $conn->prepare("SELECT id, moit FROM ita_moit WHERE year = :y ORDER BY sort_order ASC, id ASC");
$stmtMoits->execute([':y' => $row['year']]);
$moitsInYear = $stmtMoits->fetchAll();

$hasFile = !empty($row['filetype']) && !empty($row['fileita']);

$pageTitle   = 'แก้ไขรายการ / เปลี่ยนไฟล์ ITA';
$basePath    = '../';
$activeMenu  = 'admin_ita';
$isAdminArea = true;

require dirname(__DIR__) . '/components/layout_head.php';
require dirname(__DIR__) . '/components/layout_sidebar.php';
require dirname(__DIR__) . '/components/layout_navbar.php';
?>

<div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-3">
  <div>
    <h1 class="h4 fw-bold mb-1">แก้ไขรายการเอกสาร ITA ปีงบประมาณ พ.ศ. <?= e($row['year']) ?></h1>
    <div class="small text-muted">ปรับปรุงหัวข้อ ลำดับข้อ ลิงก์ หรืออัปโหลดไฟล์ใหม่เพื่อแทนที่ไฟล์เดิม</div>
  </div>
  <a href="index.php?year=<?= urlencode((string)$row['year']) ?>" class="btn btn-light border">
    <i data-lucide="arrow-left" style="width:16px;height:16px;"></i> กลับหน้าจัดการ
  </a>
</div>

<div class="ita-card">
  <div class="ita-card-body">
    <form action="sql_update_ita.php" method="post" enctype="multipart/form-data">
      <?= Csrf::field() ?>
      <input type="hidden" name="id" value="<?= (int)$row['id'] ?>" />
      <input type="hidden" name="year" value="<?= e($row['year']) ?>" />

      <div class="row g-3">
        <div class="col-12 col-md-9">
          <label class="form-label" for="itaMoit">หมวดหมู่ MOIT</label>
          <select id="itaMoit" name="moit" class="form-select ita-searchable-select" required>
            <?php foreach ($moitsInYear as $m): ?>
              <option value="<?= (int)$m['id'] ?>" <?= ((int)$row['moit'] === (int)$m['id']) ? 'selected' : '' ?>>
                <?= e($m['moit']) ?>
              </option>
            <?php endforeach; ?>
          </select>
        </div>

        <div class="col-12 col-md-3">
          <label class="form-label" for="sortIta">ลำดับข้อ</label>
          <input type="number" step="0.1" min="0" class="form-control" id="sortIta" name="sort_ita" value="<?= e((string)($row['sort_ita'] ?? '0')) ?>" />
        </div>

        <div class="col-12">
          <label class="form-label" for="itaTopic">หัวข้อเอกสาร / รายการ ITA <span class="text-danger">*</span></label>
          <input type="text" class="form-control" id="itaTopic" name="topic" value="<?= e($row['topic']) ?>" required />
        </div>

        <?php if ($hasFile): ?>
          <div class="col-12">
            <div class="alert alert-light border rounded-sm d-flex flex-wrap align-items-center justify-content-between gap-2 mb-0">
              <div class="d-flex align-items-center gap-2">
                <i data-lucide="file-check-2" class="text-success" style="width:20px;height:20px;"></i>
                <div>
                  <div class="fw-semibold text-dark small">ไฟล์ปัจจุบัน: <?= e($row['filename'] ?: $row['fileita']) ?></div>
                  <div class="text-muted" style="font-size:0.78rem;">ขนาด <?= e(Helpers::formatBytes((int)($row['file_size'] ?? 0))) ?> &bull; อัปโหลดเมื่อ <?= e(ThaiDate::dateTime((string)$row['stamp'])) ?></div>
                </div>
              </div>
              <a href="../download.php?id=<?= (int)$row['id'] ?>" target="_blank" class="btn btn-sm btn-soft-primary">
                <i data-lucide="eye" style="width:14px;height:14px;"></i> เปิดดูไฟล์เดิม
              </a>
            </div>
          </div>
        <?php endif; ?>

        <div class="col-12">
          <label class="form-label">อัปโหลดไฟล์ใหม่เพื่อแทนที่ไฟล์เดิม (เว้นว่างไว้หากต้องการคงไฟล์เดิม)</label>
          <div class="ita-dropzone">
            <i data-lucide="upload-cloud" class="text-primary mb-2" style="width:32px;height:32px;"></i>
            <div class="fw-semibold text-dark" data-dropzone-filename="1">คลิกเลือกไฟล์ใหม่ หรือลากไฟล์มาวางที่นี่</div>
            <div class="small text-muted mt-1">PDF, Word, Excel, PowerPoint, รูปภาพ, ZIP สูงสุด 50 MB</div>
            <input type="file" class="d-none" name="doc_file" accept=".pdf,.doc,.docx,.xls,.xlsx,.ppt,.pptx,.jpg,.jpeg,.png,.webp,.zip" />
          </div>
        </div>

        <div class="col-12 col-md-8">
          <label class="form-label" for="fileLink">ลิงก์เผยแพร่ภายนอก (URL)</label>
          <input type="url" class="form-control" id="fileLink" name="filelink" value="<?= e($row['filelink'] ?? '') ?>" placeholder="https://..." />
        </div>

        <div class="col-12 col-md-4">
          <label class="form-label" for="headingFlag">หัวเรื่อง Heading</label>
          <select id="headingFlag" name="heading" class="form-select ita-searchable-select">
            <option value="N" <?= (($row['heading'] ?? 'N') !== 'Y') ? 'selected' : '' ?>>ไม่ใช่ (รายการปกติ)</option>
            <option value="Y" <?= (($row['heading'] ?? 'N') === 'Y') ? 'selected' : '' ?>>ใช่ (หัวข้อหลักเน้นสี)</option>
          </select>
        </div>

        <div class="col-12 pt-2 d-flex gap-2">
          <button type="submit" class="btn btn-primary">
            <i data-lucide="save" style="width:16px;height:16px;"></i> บันทึกการแก้ไข
          </button>
          <a href="index.php?year=<?= urlencode((string)$row['year']) ?>" class="btn btn-outline-secondary">ยกเลิก</a>
        </div>
      </div>
    </form>
  </div>
</div>

<?php require dirname(__DIR__) . '/components/layout_footer.php';

