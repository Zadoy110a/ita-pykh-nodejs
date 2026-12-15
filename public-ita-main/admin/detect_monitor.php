<?php
declare(strict_types=1);

require_once __DIR__ . '/ita_empty_session.php';
Rbac::requirePermission($conn, 'waf.view');

$page    = max(1, (int)($_GET['page'] ?? 1));
$perPage = 25;

$totalWaf     = (int)$conn->query("SELECT COUNT(*) FROM ita_waf_logs")->fetchColumn();
$blockedCount = (int)$conn->query("SELECT COUNT(*) FROM ita_waf_logs WHERE blocked = 1")->fetchColumn();
$criticalCnt  = (int)$conn->query("SELECT COUNT(*) FROM ita_waf_logs WHERE severity IN ('CRITICAL', 'HIGH')")->fetchColumn();
$todayCnt     = (int)$conn->query("SELECT COUNT(*) FROM ita_waf_logs WHERE DATE(created_at) = CURDATE()")->fetchColumn();

$totalPages = max(1, (int)ceil($totalWaf / $perPage));
$page = min($page, $totalPages);
$offset = ($page - 1) * $perPage;

$logs = $conn->query("SELECT * FROM ita_waf_logs ORDER BY id DESC LIMIT {$perPage} OFFSET {$offset}")->fetchAll();

$pageTitle   = 'Security';
$basePath    = '../';
$activeMenu  = 'detect';
$isAdminArea = true;

require dirname(__DIR__) . '/components/layout_head.php';
require dirname(__DIR__) . '/components/layout_sidebar.php';
require dirname(__DIR__) . '/components/layout_navbar.php';
?>

<div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-4">
  <div>
    <h1 class="h4 fw-bold mb-1">Security</h1>
    <div class="small text-muted">ติดตามรายการตรวจจับพฤติกรรมผิดปกติและรายงานย้อนหลัง</div>
  </div>
  <a href="../api/security_logs.php?channel=detect&amp;format=csv" class="btn btn-outline-primary">
    <i data-lucide="file-spreadsheet" style="width:16px;height:16px;"></i> ส่งออกรายงาน (CSV)
  </a>
</div>

<div class="row g-3 mb-4">
  <div class="col-6 col-xl-3">
    <div class="ita-stat-card">
      <div>
        <div class="ita-stat-label">สถานะระบบป้องกัน</div>
        <div class="ita-stat-value text-success fs-4">ทำงานปกติ</div>
        <div class="small text-muted mt-1">ป้องกันการเข้าถึงอัตโนมัติ</div>
      </div>
      <div class="ita-stat-icon success"><i data-lucide="shield-check" style="width:22px;height:22px;"></i></div>
    </div>
  </div>
  <div class="col-6 col-xl-3">
    <div class="ita-stat-card">
      <div>
        <div class="ita-stat-label">คำขอที่ถูกบล็อก</div>
        <div class="ita-stat-value"><?= number_format($blockedCount) ?></div>
        <div class="small text-muted mt-1">จากทั้งหมด <?= number_format($totalWaf) ?> เหตุการณ์</div>
      </div>
      <div class="ita-stat-icon danger"><i data-lucide="shield-ban" style="width:22px;height:22px;"></i></div>
    </div>
  </div>
  <div class="col-6 col-xl-3">
    <div class="ita-stat-card">
      <div>
        <div class="ita-stat-label">ระดับความเสี่ยงสูง</div>
        <div class="ita-stat-value"><?= number_format($criticalCnt) ?></div>
        <div class="small text-muted mt-1">เหตุการณ์ที่ต้องเฝ้าระวัง</div>
      </div>
      <div class="ita-stat-icon warning"><i data-lucide="alert-triangle" style="width:22px;height:22px;"></i></div>
    </div>
  </div>
  <div class="col-6 col-xl-3">
    <div class="ita-stat-card">
      <div>
        <div class="ita-stat-label">ตรวจพบวันนี้</div>
        <div class="ita-stat-value"><?= number_format($todayCnt) ?></div>
        <div class="small text-muted mt-1"><?= e(ThaiDate::short(date('Y-m-d'))) ?></div>
      </div>
      <div class="ita-stat-icon info"><i data-lucide="radar" style="width:22px;height:22px;"></i></div>
    </div>
  </div>
</div>

<div class="ita-card">
  <div class="ita-card-header">
    <h2 class="h6 mb-0 fw-bold">รายการตรวจจับและบล็อกภัยคุกคามล่าสุด</h2>
  </div>
  <div class="ita-card-body p-0">
    <div class="ita-table-container border-0">
      <table class="table ita-table align-middle">
        <thead>
          <tr>
            <th class="text-nowrap">วันเวลา</th>
            <th class="text-nowrap">หมายเลขเครื่อง (IP)</th>
            <th class="text-nowrap" style="width:170px;">ประเภทเหตุการณ์</th>
            <th class="text-nowrap" style="width:110px;">ระดับความเสี่ยง</th>
            <th class="text-nowrap">เส้นทางที่เรียกใช้</th>
            <th class="text-nowrap">รายละเอียดที่ตรวจพบ</th>
            <th class="text-nowrap" style="width:105px;">สถานะ</th>
          </tr>
        </thead>
        <tbody>
          <?php if (empty($logs)): ?>
            <tr><td colspan="7" class="text-center py-5 text-muted">ไม่พบเหตุการณ์ภัยคุกคาม — ระบบทำงานปลอดภัยเป็นปกติ</td></tr>
          <?php else: ?>
            <?php foreach ($logs as $w): ?>
              <?php
                $sev = (string)$w['severity'];
                $sevClass = in_array($sev, ['CRITICAL', 'HIGH'], true) ? 'badge-soft-danger' : ($sev === 'MEDIUM' ? 'badge-soft-warning' : 'badge-soft-info');
              ?>
              <tr>
                <td class="text-nowrap small"><?= e(ThaiDate::dateTime((string)$w['created_at'])) ?></td>
                <td class="text-nowrap font-monospace small"><?= e($w['ip_address']) ?></td>
                <td class="text-nowrap"><span class="badge badge-soft-navy w-100"><?= e($w['rule_triggered']) ?></span></td>
                <td class="text-nowrap"><span class="badge <?= $sevClass ?> w-100"><?= e($sev) ?></span></td>
                <td class="small text-truncate" style="max-width:220px;" title="<?= e($w['request_uri']) ?>">
                  <strong><?= e($w['request_method']) ?></strong> <?= e($w['request_uri']) ?>
                </td>
                <td class="ita-table-col-topic small font-monospace"><?= e($w['payload_snippet']) ?></td>
                <td class="text-nowrap">
                  <span class="badge <?= ((int)$w['blocked'] === 1) ? 'badge-soft-danger' : 'badge-soft-muted' ?> w-100">
                    <?= ((int)$w['blocked'] === 1) ? 'BLOCKED' : 'LOGGED' ?>
                  </span>
                </td>
              </tr>
            <?php endforeach; ?>
          <?php endif; ?>
        </tbody>
      </table>
    </div>
    <div class="ita-pagination-bar">
      <div class="small text-muted">ทั้งหมด <?= number_format($totalWaf) ?> รายการ</div>
      <nav>
        <ul class="pagination pagination-sm">
          <li class="page-item <?= $page <= 1 ? 'disabled' : '' ?>"><a class="page-link" href="?page=<?= max(1, $page - 1) ?>">ก่อนหน้า</a></li>
          <li class="page-item <?= $page >= $totalPages ? 'disabled' : '' ?>"><a class="page-link" href="?page=<?= min($totalPages, $page + 1) ?>">ถัดไป</a></li>
        </ul>
      </nav>
    </div>
  </div>
</div>

<?php require dirname(__DIR__) . '/components/layout_footer.php';

