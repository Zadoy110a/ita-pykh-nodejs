<?php
declare(strict_types=1);

require_once __DIR__ . '/ita_empty_session.php';
require_once dirname(__DIR__) . '/components/admin_ita_workspace_fragment.php';

$fiscalYears  = Helpers::getFiscalYears($conn, false);
$latestYear   = Helpers::getDefaultFiscalYear($conn);
$selectedYear = trim((string)($_GET['year'] ?? $_POST['year'] ?? ''));
if ($selectedYear === '') {
    $selectedYear = $latestYear;
}
$selectedDep = trim((string)($_GET['dep'] ?? ''));
$selectedKpi = isset($_GET['kpi_id']) ? (int)$_GET['kpi_id'] : 0;
$viewMode    = (($_GET['view'] ?? 'accordion') === 'table') ? 'table' : 'accordion';
$tablePage   = max(1, (int)($_GET['page'] ?? 1));
$perPage     = in_array((int)($_GET['per_page'] ?? 25), [10, 25, 50, 100], true) ? (int)($_GET['per_page'] ?? 25) : 25;
$manualUrl   = Helpers::getManualUrlForYear($conn, $selectedYear);

$canKpiManage = Rbac::can($conn, 'kpi.manage');
$orgFull      = AppConfig::orgFullTitle($conn);

$stmtAllKpi = $conn->prepare("SELECT id, kpi, moit_ref, main_dep, sort_order FROM ita_kpi WHERE year = :y");
$stmtAllKpi->execute([':y' => $selectedYear]);
$allKpisForYear = NaturalSorter::sortKpis($stmtAllKpi->fetchAll());

$stmtAllMoit = $conn->prepare("SELECT id, moit, kpi, sort_order FROM ita_moit WHERE year = :y");
$stmtAllMoit->execute([':y' => $selectedYear]);
$allMoitsForYear = NaturalSorter::sortMoits($stmtAllMoit->fetchAll());

$departments = Helpers::getDepartments($conn);

$workspace = renderAdminItaWorkspace($conn, [
    'year'     => $selectedYear,
    'dep'      => $selectedDep,
    'kpi_id'   => $selectedKpi,
    'view'     => $viewMode,
    'page'     => $tablePage,
    'per_page' => $perPage,
]);

$pageTitle   = 'จัดการข้อมูลและไฟล์ ITA ปีงบประมาณ ' . $selectedYear;
$basePath    = '../';
$activeMenu  = 'admin_ita';
$isAdminArea = true;

require dirname(__DIR__) . '/components/layout_head.php';
require dirname(__DIR__) . '/components/layout_sidebar.php';
require dirname(__DIR__) . '/components/layout_navbar.php';
?>

<div data-ita-dashboard-year="<?= e($selectedYear) ?>"
     id="itaAdminWorkspaceRoot"
     data-filter-year="<?= e($selectedYear) ?>"
     data-filter-dep="<?= e($selectedDep) ?>"
     data-filter-kpi-id="<?= $selectedKpi ?>"
     data-filter-view="<?= e($viewMode) ?>"
     data-filter-page="<?= $tablePage ?>"
     data-filter-per-page="<?= $perPage ?>">

  
  <div class="d-flex flex-wrap align-items-center justify-content-between gap-3 mb-4">
    <div>
      <div class="ita-badge-group mb-1">
        <span class="badge badge-soft-primary">ระบบจัดการข้อมูล ITA</span>
        <span class="badge badge-soft-muted">ปีงบประมาณ พ.ศ. <?= e($selectedYear) ?></span>
      </div>
      <h1 class="h4 fw-bold mb-0">จัดการตัวชี้วัดและคลังเอกสาร ITA <?= e($orgFull) ?></h1>
    </div>

    <div class="ita-action-group">
      <?php if ($canKpiManage): ?>
        <button type="button" class="btn btn-primary" data-ita-modal="kpi-add" data-year="<?= e($selectedYear) ?>">
          <i data-lucide="folder-plus" style="width:17px;height:17px;"></i>
          <span>เพิ่มตัวชี้วัด (KPI)</span>
        </button>
      <?php endif; ?>
      <?php if ($manualUrl !== ''): ?>
        <a href="<?= e($manualUrl) ?>" target="_blank" rel="noopener noreferrer" class="btn btn-outline-primary">
          <i data-lucide="book-open-check" style="width:17px;height:17px;"></i>
          <span>คู่มือ ITA <?= e($selectedYear) ?></span>
        </a>
      <?php endif; ?>
      <a href="../api/ita_export.php?year=<?= urlencode($selectedYear) ?>" class="btn btn-light border" title="ส่งออกสารบัญเอกสาร (CSV)">
        <i data-lucide="file-spreadsheet" style="width:16px;height:16px;"></i>
        <span class="d-none d-md-inline">สารบัญเอกสาร</span>
      </a>
      <button type="button" class="btn btn-light border px-2" id="btnManualRefreshStats" title="อัปเดตตัวเลขและกราฟ">
        <i data-lucide="refresh-cw" style="width:16px;height:16px;"></i>
      </button>
    </div>
  </div>

  
  <div class="row g-3 mb-4">
    <div class="col-6 col-xl-3">
      <div class="ita-stat-card">
        <div>
          <div class="ita-stat-label">ตัวชี้วัดหลัก (KPI)</div>
          <div class="ita-stat-value" id="statKpiCount"><?= number_format(count($allKpisForYear)) ?></div>
          <div class="small text-muted mt-1">ปีงบประมาณ <?= e($selectedYear) ?></div>
        </div>
        <div class="ita-stat-icon primary"><i data-lucide="layers" style="width:22px;height:22px;"></i></div>
      </div>
    </div>
    <div class="col-6 col-xl-3">
      <div class="ita-stat-card">
        <div>
          <div class="ita-stat-label">หมวดหมู่ MOIT</div>
          <div class="ita-stat-value" id="statMoitCount">-</div>
          <div class="small text-success fw-medium mt-1" id="statMoitCoverage">กำลังสรุปข้อมูล...</div>
        </div>
        <div class="ita-stat-icon navy"><i data-lucide="folder-check" style="width:22px;height:22px;"></i></div>
      </div>
    </div>
    <div class="col-6 col-xl-3">
      <div class="ita-stat-card">
        <div>
          <div class="ita-stat-label">ไฟล์เอกสารแนบ</div>
          <div class="ita-stat-value" id="statFileCount">-</div>
          <div class="small text-muted mt-1" id="statTotalItems">รายการทั้งหมด</div>
        </div>
        <div class="ita-stat-icon success"><i data-lucide="upload-cloud" style="width:22px;height:22px;"></i></div>
      </div>
    </div>
    <div class="col-6 col-xl-3">
      <div class="ita-stat-card">
        <div>
          <div class="ita-stat-label">ลิงก์เผยแพร่ / ยอดดาวน์โหลด</div>
          <div class="ita-stat-value" id="statLinkCount">-</div>
          <div class="small text-info fw-medium mt-1" id="statDownloadCount">0 ครั้ง</div>
        </div>
        <div class="ita-stat-icon info"><i data-lucide="activity" style="width:22px;height:22px;"></i></div>
      </div>
    </div>
  </div>

  
  <div class="ita-card mb-4">
    <div class="ita-card-header">
      <div class="d-flex align-items-center gap-2">
        <i data-lucide="bar-chart-3" class="text-primary" style="width:18px;height:18px;"></i>
        <h2 class="h6 mb-0">กราฟสรุปความก้าวหน้าเอกสาร ITA ปี <?= e($selectedYear) ?></h2>
      </div>
      <div class="ita-action-group align-items-center">
        <span class="small text-muted me-1" id="statLastUpdated"></span>
        <button class="btn btn-sm btn-light border" type="button" data-bs-toggle="collapse" data-bs-target="#adminChartsPanel" aria-expanded="true">
          <i data-lucide="chevron-down" style="width:15px;height:15px;"></i> ซ่อน/แสดงกราฟ
        </button>
      </div>
    </div>
    <div class="collapse show" id="adminChartsPanel">
      <div class="ita-card-body">
        <div class="row g-3">
          <div class="col-12 col-xl-5"><div class="ita-chart-box"><canvas id="chartKpiBar"></canvas></div></div>
          <div class="col-12 col-md-7 col-xl-4"><div class="ita-chart-box"><canvas id="chartYearTrend"></canvas></div></div>
          <div class="col-12 col-md-5 col-xl-3"><div class="ita-chart-box"><canvas id="chartTypeDoughnut"></canvas></div></div>
        </div>
      </div>
    </div>
  </div>

  
  <div class="ita-card mb-4">
    <div class="ita-card-body py-3">
      <form method="get" action="index.php" class="row g-3 align-items-end">
        <input type="hidden" name="view" value="<?= e($viewMode) ?>" />

        <div class="col-12 col-sm-6 col-lg-3">
          <label class="form-label" for="adminFilterYear">ปีงบประมาณ (ล่าสุด / ย้อนหลัง)</label>
          <select id="adminFilterYear" name="year" class="form-select ita-searchable-select" data-auto-submit="1">
            <?php foreach ($fiscalYears as $fy): ?>
              <?php
                $fyTh = (string)$fy['year_th'];
                $fyNote = (($fy['status'] ?? 'Y') !== 'Y') ? 'ยังไม่เปิดเผยแพร่' : ($fyTh === $latestYear ? 'ปีล่าสุด' : 'ย้อนหลัง');
              ?>
              <option value="<?= e($fyTh) ?>" <?= ($selectedYear === $fyTh) ? 'selected' : '' ?>>
                ปีงบประมาณ <?= e($fyTh) ?> (<?= $fyNote ?>)
              </option>
            <?php endforeach; ?>
          </select>
        </div>

        <div class="col-12 col-sm-6 col-lg-3">
          <label class="form-label" for="adminFilterKpi">ตัวชี้วัด (KPI)</label>
          <select id="adminFilterKpi" name="kpi_id" class="form-select ita-searchable-select" data-allow-clear="1">
            <option value="">ทั้งหมด (<?= count($allKpisForYear) ?> ตัวชี้วัด)</option>
            <?php foreach ($allKpisForYear as $ak): ?>
              <option value="<?= (int)$ak['id'] ?>" <?= ($selectedKpi === (int)$ak['id']) ? 'selected' : '' ?>>
                <?= e($ak['kpi']) ?>
              </option>
            <?php endforeach; ?>
          </select>
        </div>

        <div class="col-12 col-sm-6 col-lg-3">
          <label class="form-label" for="adminFilterDep">กลุ่มงานผู้รับผิดชอบ</label>
          <select id="adminFilterDep" name="dep" class="form-select ita-searchable-select" data-allow-clear="1">
            <option value="">ทุกกลุ่มงาน</option>
            <?php foreach ($departments as $d): ?>
              <option value="<?= e($d['name']) ?>" <?= ($selectedDep === $d['name']) ? 'selected' : '' ?>>
                <?= e($d['name']) ?>
              </option>
            <?php endforeach; ?>
          </select>
        </div>

        <div class="col-12 col-sm-6 col-lg-3">
          <div class="ita-action-group w-100">
            <button type="submit" class="btn btn-primary flex-grow-1">
              <i data-lucide="filter" style="width:16px;height:16px;"></i> กรองข้อมูล
            </button>
            <a href="index.php?year=<?= urlencode($selectedYear) ?>" class="btn btn-outline-secondary" title="ล้างตัวกรอง">
              <i data-lucide="rotate-ccw" style="width:16px;height:16px;"></i>
            </a>
          </div>
        </div>
      </form>
    </div>
  </div>

  
  <div class="ita-card">
    <div class="ita-card-header">
      <div>
        <h2 class="h5 mb-0 fw-bold">โครงสร้างข้อมูลและไฟล์เอกสาร ITA ปี <?= e($selectedYear) ?></h2>
        <div class="small text-muted">เพิ่ม แก้ไข ลบ และอัปโหลดไฟล์ได้ทันทีในหน้านี้ โดยคงตำแหน่งที่กำลังทำงานอยู่</div>
      </div>

      <div class="ita-action-group">
        <?php if ($canKpiManage): ?>
          <button type="button" class="btn btn-sm btn-soft-primary" id="btnAutoSortYear" title="จัดเรียงลำดับตัวชี้วัด หมวด MOIT และหมายเลขข้อย่อยอัตโนมัติ">
            <i data-lucide="arrow-up-narrow-wide" style="width:15px;height:15px;"></i> จัดเรียงตามหมายเลขข้อ
          </button>
        <?php endif; ?>
        <?php if ($viewMode === 'accordion'): ?>
          <button type="button" class="btn btn-sm btn-light border" id="btnExpandAllAdmin">
            <i data-lucide="chevrons-down" style="width:15px;height:15px;"></i> ขยายทั้งหมด
          </button>
          <button type="button" class="btn btn-sm btn-light border" id="btnCollapseAllAdmin">
            <i data-lucide="chevrons-up" style="width:15px;height:15px;"></i> ย่อทั้งหมด
          </button>
        <?php endif; ?>

        <div class="btn-group">
          <a href="?year=<?= urlencode($selectedYear) ?>&amp;dep=<?= urlencode($selectedDep) ?>&amp;kpi_id=<?= $selectedKpi ?>&amp;view=accordion"
             class="btn btn-sm <?= $viewMode === 'accordion' ? 'btn-primary' : 'btn-outline-secondary' ?>">
            <i data-lucide="list-tree" style="width:15px;height:15px;"></i> หมวดหมู่
          </a>
          <a href="?year=<?= urlencode($selectedYear) ?>&amp;dep=<?= urlencode($selectedDep) ?>&amp;kpi_id=<?= $selectedKpi ?>&amp;view=table"
             class="btn btn-sm <?= $viewMode === 'table' ? 'btn-primary' : 'btn-outline-secondary' ?>">
            <i data-lucide="table-2" style="width:15px;height:15px;"></i> ตารางเอกสาร
          </a>
        </div>
      </div>
    </div>

    <div class="ita-card-body" id="itaAdminWorkspaceContainer">
      <?= $workspace['html'] ?>
    </div>
  </div>
</div>


<div class="modal fade" id="itaKpiModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-lg">
    <form id="itaKpiForm" class="modal-content rounded-sm">
      <input type="hidden" name="action" id="kpiModalAction" value="kpi_create" />
      <input type="hidden" name="id" id="kpiModalId" value="" />
      <div class="modal-header">
        <h5 class="modal-title fw-bold" id="kpiModalTitle">เพิ่มตัวชี้วัด (KPI)</h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="ปิด"></button>
      </div>
      <div class="modal-body">
        <div class="row g-3">
          <div class="col-12">
            <label class="form-label" for="kpiModalName">ชื่อตัวชี้วัด <span class="text-danger">*</span></label>
            <input type="text" class="form-control" id="kpiModalName" name="kpi" placeholder="เช่น ตัวชี้วัดที่ 1 การเปิดเผยข้อมูล" required />
          </div>
          <div class="col-12 col-md-4">
            <label class="form-label" for="kpiModalYear">ปีงบประมาณ (พ.ศ.)</label>
            <input type="text" class="form-control" id="kpiModalYear" name="year" value="<?= e($selectedYear) ?>" readonly />
          </div>
          <div class="col-12 col-md-4">
            <label class="form-label" for="kpiModalRef">MOIT ที่เกี่ยวข้อง <span class="text-danger">*</span></label>
            <input type="text" class="form-control" id="kpiModalRef" name="moit_ref" placeholder="เช่น MOIT 1 - 2" required />
          </div>
          <div class="col-12 col-md-4">
            <label class="form-label" for="kpiModalSort">ลำดับที่แสดง</label>
            <input type="number" class="form-control" id="kpiModalSort" name="sort_order" value="0" min="0" />
          </div>
          <div class="col-12">
            <label class="form-label" for="kpiModalDep">กลุ่มงานผู้รับผิดชอบ <span class="text-danger">*</span></label>
            <select class="form-select ita-searchable-select" id="kpiModalDep" name="main_dep" data-placeholder="พิมพ์ค้นหากลุ่มงาน..." required>
              <option value="">-- เลือกกลุ่มงาน --</option>
              <?php foreach ($departments as $d): ?>
                <option value="<?= e($d['name']) ?>"><?= e($d['name']) ?></option>
              <?php endforeach; ?>
            </select>
          </div>
        </div>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-light border" data-bs-dismiss="modal">ยกเลิก</button>
        <button type="submit" class="btn btn-primary" id="kpiModalSubmitBtn">
          <i data-lucide="save" style="width:16px;height:16px;"></i> บันทึกข้อมูล
        </button>
      </div>
    </form>
  </div>
</div>


<div class="modal fade" id="itaMoitModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-lg">
    <form id="itaMoitForm" class="modal-content rounded-sm">
      <input type="hidden" name="action" id="moitModalAction" value="moit_create" />
      <input type="hidden" name="id" id="moitModalId" value="" />
      <input type="hidden" name="year" id="moitModalYear" value="<?= e($selectedYear) ?>" />
      <div class="modal-header">
        <h5 class="modal-title fw-bold" id="moitModalTitle">เพิ่มหมวดหมู่ MOIT</h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="ปิด"></button>
      </div>
      <div class="modal-body">
        <div class="row g-3">
          <div class="col-12 col-md-8">
            <label class="form-label" for="moitModalKpi">ตัวชี้วัดหลัก (KPI)</label>
            <select class="form-select ita-searchable-select" id="moitModalKpi" name="kpi" data-placeholder="พิมพ์ค้นหาตัวชี้วัด..." required>
              <?php foreach ($allKpisForYear as $ak): ?>
                <option value="<?= (int)$ak['id'] ?>"><?= e($ak['kpi']) ?> (<?= e($ak['moit_ref']) ?>)</option>
              <?php endforeach; ?>
            </select>
          </div>
          <div class="col-12 col-md-4">
            <label class="form-label" for="moitModalSort">ลำดับที่แสดง</label>
            <input type="number" class="form-control" id="moitModalSort" name="sort_order" value="0" min="0" />
          </div>
          <div class="col-12">
            <label class="form-label" for="moitModalName">ชื่อหมวดหมู่ MOIT <span class="text-danger">*</span></label>
            <textarea class="form-control" id="moitModalName" name="moit" rows="3" placeholder="เช่น MOIT 1 หน่วยงานมีการวางระบบ..." required></textarea>
          </div>
        </div>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-light border" data-bs-dismiss="modal">ยกเลิก</button>
        <button type="submit" class="btn btn-primary" id="moitModalSubmitBtn">
          <i data-lucide="save" style="width:16px;height:16px;"></i> บันทึกข้อมูล
        </button>
      </div>
    </form>
  </div>
</div>


<div class="modal fade" id="itaDocModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-lg">
    <form id="itaDocForm" class="modal-content rounded-sm" enctype="multipart/form-data">
      <input type="hidden" name="action" id="docModalAction" value="ita_create" />
      <input type="hidden" name="id" id="docModalId" value="" />
      <input type="hidden" name="kpi_id" id="docModalKpiId" value="" />
      <input type="hidden" name="year" id="docModalYear" value="<?= e($selectedYear) ?>" />
      <div class="modal-header">
        <div>
          <h5 class="modal-title fw-bold mb-0" id="docModalTitle">อัปโหลดไฟล์เอกสาร ITA</h5>
          <div class="small text-muted" id="docModalSubtitle"></div>
        </div>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="ปิด"></button>
      </div>
      <div class="modal-body">
        <div class="row g-3">
          <div class="col-12 col-md-9" id="docModalMoitWrap">
            <label class="form-label" for="docModalMoit">หมวดหมู่ MOIT</label>
            <select class="form-select ita-searchable-select" id="docModalMoit" name="moit" data-placeholder="พิมพ์ค้นหาหมวดหมู่ MOIT..." required>
              <?php foreach ($allMoitsForYear as $am): ?>
                <option value="<?= (int)$am['id'] ?>"><?= e($am['moit']) ?></option>
              <?php endforeach; ?>
            </select>
          </div>
          <div class="col-12 col-md-3">
            <label class="form-label" for="docModalSort">หมายเลขข้อ (เช่น 1, 1.1, 6.2.3)</label>
            <input type="text" class="form-control" id="docModalSort" name="sort_code" placeholder="เช่น 1.1 หรือเว้นว่าง" />
          </div>

          <div class="col-12">
            <label class="form-label" for="docModalTopic">หัวข้อเอกสาร / รายการ <span class="text-danger">*</span></label>
            <input type="text" class="form-control" id="docModalTopic" name="topic" placeholder="ระบุชื่อหัวข้อเอกสารหรือรายการที่เผยแพร่" required />
          </div>

          <div class="col-12 d-none" id="docModalCurrentFileBox">
            <div class="alert alert-light border rounded-sm d-flex align-items-center justify-content-between gap-2 py-2 px-3 mb-0">
              <div class="small">
                <i data-lucide="file-check-2" class="text-success me-1" style="width:16px;height:16px;"></i>
                <strong>ไฟล์เดิม:</strong> <span id="docModalCurrentFilename"></span>
              </div>
              <a href="#" target="_blank" id="docModalCurrentFileLink" class="btn btn-sm btn-soft-primary">เปิดดูไฟล์เดิม</a>
            </div>
          </div>

          <div class="col-12">
            <label class="form-label" id="docModalFileLabel">แนบไฟล์เอกสาร (PDF, Word, Excel, PowerPoint, รูปภาพ, ZIP สูงสุด 50 MB)</label>
            <div class="ita-dropzone" id="docModalDropzone">
              <i data-lucide="upload-cloud" class="text-primary mb-1" style="width:30px;height:30px;"></i>
              <div class="fw-semibold text-dark small" data-dropzone-filename="1">คลิกเพื่อเลือกไฟล์ หรือ ลากไฟล์มาวางที่นี่</div>
              <div class="small text-muted mt-1">ขนาดไฟล์ไม่เกิน 50 MB</div>
              <input type="file" class="d-none" id="docModalFileInput" name="doc_file" accept=".pdf,.doc,.docx,.xls,.xlsx,.ppt,.pptx,.jpg,.jpeg,.png,.webp,.zip" />
            </div>
          </div>

          <div class="col-12 col-md-8">
            <label class="form-label" for="docModalLink">หรือระบุลิงก์เว็บไซต์ภายนอก (URL)</label>
            <input type="url" class="form-control" id="docModalLink" name="filelink" placeholder="https://..." />
          </div>

          <div class="col-12 col-md-4">
            <label class="form-label" for="docModalHeading">รูปแบบรายการ</label>
            <select class="form-select ita-searchable-select" id="docModalHeading" name="heading" data-placeholder="เลือกรูปแบบรายการ...">
              <option value="N">รายการเอกสารปกติ</option>
              <option value="Y">หัวข้อย่อย (เน้นแถบสี)</option>
            </select>
          </div>
        </div>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-light border" data-bs-dismiss="modal">ยกเลิก</button>
        <button type="submit" class="btn btn-primary" id="docModalSubmitBtn">
          <i data-lucide="save" style="width:16px;height:16px;"></i> บันทึกข้อมูล
        </button>
      </div>
    </form>
  </div>
</div>

<?php require dirname(__DIR__) . '/components/layout_footer.php';
