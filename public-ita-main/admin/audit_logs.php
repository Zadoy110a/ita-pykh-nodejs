<?php
declare(strict_types=1);

require_once __DIR__ . '/ita_empty_session.php';
Rbac::requirePermission($conn, 'audit.view');

$filterAction = trim((string)($_GET['action_type'] ?? ''));
$filterModule = trim((string)($_GET['module'] ?? ''));
$filterUser   = trim((string)($_GET['user'] ?? ''));
$page         = max(1, (int)($_GET['page'] ?? 1));
$perPage      = 25;

$where = ['1=1'];
$params = [];
if ($filterAction !== '') {
    $where[] = 'action = :act';
    $params[':act'] = $filterAction;
}
if ($filterModule !== '') {
    $where[] = 'module = :mod';
    $params[':mod'] = $filterModule;
}
if ($filterUser !== '') {
    $where[] = 'username = :usr';
    $params[':usr'] = $filterUser;
}
$whereSql = implode(' AND ', $where);

$cntStmt = $conn->prepare("SELECT COUNT(*) FROM ita_audit_logs WHERE {$whereSql}");
$cntStmt->execute($params);
$totalRows = (int)$cntStmt->fetchColumn();
$totalPages = max(1, (int)ceil($totalRows / $perPage));
$page = min($page, $totalPages);
$offset = ($page - 1) * $perPage;

$stmt = $conn->prepare("SELECT * FROM ita_audit_logs WHERE {$whereSql} ORDER BY id DESC LIMIT {$perPage} OFFSET {$offset}");
$stmt->execute($params);
$logs = $stmt->fetchAll();

$distinctActions = $conn->query("SELECT DISTINCT action FROM ita_audit_logs ORDER BY action ASC")->fetchAll(PDO::FETCH_COLUMN);
$distinctModules = $conn->query("SELECT DISTINCT module FROM ita_audit_logs ORDER BY module ASC")->fetchAll(PDO::FETCH_COLUMN);
$distinctUsers   = $conn->query("SELECT DISTINCT username FROM ita_audit_logs ORDER BY username ASC")->fetchAll(PDO::FETCH_COLUMN);

$pageTitle   = 'ประวัติการใช้งานระบบ';
$basePath    = '../';
$activeMenu  = 'audit';
$isAdminArea = true;

require dirname(__DIR__) . '/components/layout_head.php';
require dirname(__DIR__) . '/components/layout_sidebar.php';
require dirname(__DIR__) . '/components/layout_navbar.php';
?>

<div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-4">
  <div>
    <h1 class="h4 fw-bold mb-1">ประวัติการใช้งานระบบ</h1>
    <div class="small text-muted">บันทึกการเข้าสู่ระบบ การเพิ่ม แก้ไข ลบ และดาวน์โหลดเอกสารย้อนหลัง</div>
  </div>
  <a href="../api/security_logs.php?channel=audit&amp;format=csv" class="btn btn-outline-primary">
    <i data-lucide="file-spreadsheet" style="width:16px;height:16px;"></i> ส่งออก CSV
  </a>
</div>

<div class="ita-card mb-4">
  <div class="ita-card-body py-3">
    <form method="get" action="audit_logs.php" class="row g-3 align-items-end">
      <div class="col-12 col-md-3">
        <label class="form-label">ประเภทการทำรายการ</label>
        <select name="action_type" class="form-select ita-searchable-select" data-allow-clear="1">
          <option value="">ทั้งหมด</option>
          <?php foreach ($distinctActions as $a): ?>
            <option value="<?= e($a) ?>" <?= $filterAction === $a ? 'selected' : '' ?>><?= e($a) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="col-12 col-md-3">
        <label class="form-label">ส่วนงาน</label>
        <select name="module" class="form-select ita-searchable-select" data-allow-clear="1">
          <option value="">ทุกส่วนงาน</option>
          <?php foreach ($distinctModules as $m): ?>
            <option value="<?= e($m) ?>" <?= $filterModule === $m ? 'selected' : '' ?>><?= e($m) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="col-12 col-md-3">
        <label class="form-label">ผู้ใช้งาน</label>
        <select name="user" class="form-select ita-searchable-select" data-allow-clear="1">
          <option value="">ทุกคน</option>
          <?php foreach ($distinctUsers as $u): ?>
            <option value="<?= e($u) ?>" <?= $filterUser === $u ? 'selected' : '' ?>><?= e($u) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="col-12 col-md-3">
        <div class="ita-action-group w-100">
          <button type="submit" class="btn btn-primary flex-grow-1">
            <i data-lucide="filter" style="width:15px;height:15px;"></i> กรองข้อมูล
          </button>
          <a href="audit_logs.php" class="btn btn-outline-secondary" title="ล้างตัวกรอง">
            <i data-lucide="rotate-ccw" style="width:15px;height:15px;"></i>
          </a>
        </div>
      </div>
    </form>
  </div>
</div>

<div class="ita-card">
  <div class="ita-card-body p-0">
    <div class="ita-table-container border-0">
      <table class="table ita-table align-middle">
        <thead>
          <tr>
            <th class="text-nowrap">วันเวลา</th>
            <th class="text-nowrap">ผู้ใช้งาน</th>
            <th class="text-nowrap" style="width:140px;">รายการที่ทำ</th>
            <th class="text-nowrap" style="width:105px;">ส่วนงาน</th>
            <th class="text-nowrap">รายละเอียด</th>
            <th class="text-nowrap">หมายเลขเครื่อง (IP)</th>
            <th class="text-nowrap" style="width:110px;">สถานะ</th>
          </tr>
        </thead>
        <tbody>
          <?php if (empty($logs)): ?>
            <tr><td colspan="7" class="text-center py-5 text-muted">ยังไม่มีประวัติการใช้งานตามเงื่อนไขที่เลือก</td></tr>
          <?php else: ?>
            <?php foreach ($logs as $l): ?>
              <?php
                $st = (string)$l['status'];
                $stClass = $st === 'SUCCESS' ? 'badge-soft-success' : ($st === 'DENIED' ? 'badge-soft-warning' : 'badge-soft-danger');
              ?>
              <tr>
                <td class="text-nowrap small"><?= e(ThaiDate::dateTime((string)$l['created_at'])) ?></td>
                <td class="text-nowrap">
                  <div class="fw-semibold text-dark small"><?= e($l['username']) ?></div>
                </td>
                <td class="text-nowrap"><span class="badge badge-soft-navy w-100"><?= e($l['action']) ?></span></td>
                <td class="text-nowrap"><span class="badge badge-soft-muted w-100"><?= e(strtoupper((string)$l['module'])) ?></span></td>
                <td class="ita-table-col-topic small"><?= e($l['summary'] ?: '-') ?></td>
                <td class="text-nowrap font-monospace small"><?= e($l['ip_address']) ?></td>
                <td class="text-nowrap"><span class="badge <?= $stClass ?> w-100"><?= e($st) ?></span></td>
              </tr>
            <?php endforeach; ?>
          <?php endif; ?>
        </tbody>
      </table>
    </div>

    <div class="ita-pagination-bar">
      <div class="small text-muted">ทั้งหมด <?= number_format($totalRows) ?> รายการ (หน้า <?= $page ?> / <?= $totalPages ?>)</div>
      <nav>
        <ul class="pagination pagination-sm">
          <?php $bq = 'action_type=' . urlencode($filterAction) . '&module=' . urlencode($filterModule) . '&user=' . urlencode($filterUser); ?>
          <li class="page-item <?= $page <= 1 ? 'disabled' : '' ?>"><a class="page-link" href="?<?= $bq ?>&amp;page=<?= max(1, $page - 1) ?>">ก่อนหน้า</a></li>
          <li class="page-item <?= $page >= $totalPages ? 'disabled' : '' ?>"><a class="page-link" href="?<?= $bq ?>&amp;page=<?= min($totalPages, $page + 1) ?>">ถัดไป</a></li>
        </ul>
      </nav>
    </div>
  </div>
</div>

<?php require dirname(__DIR__) . '/components/layout_footer.php';

