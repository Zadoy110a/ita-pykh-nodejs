<?php
declare(strict_types=1);

require_once __DIR__ . '/core/bootstrap.php';

$orgCfg      = AppConfig::all($conn);
$orgFull     = AppConfig::orgFullTitle($conn);
$siteTitle   = $orgCfg['site_title'] ?: 'การประเมินคุณธรรมและความโปร่งใสในการดำเนินงาน';
$siteSub     = $orgCfg['site_subtitle'] ?: 'ศูนย์รวมเอกสารหลักฐานและข้อมูลเปิดเผยสาธารณะตามตัวชี้วัด MOIT ประจำปีงบประมาณ';
$itaLogo     = $orgCfg['ita_logo_path'] ?: 'ita-logo.svg';

$fiscalYears  = Helpers::getFiscalYears($conn, true);
$latestYear   = Helpers::getDefaultFiscalYear($conn);

$selectedYear = trim((string)($_GET['year'] ?? $_POST['year'] ?? ''));
if ($selectedYear === '' || (!Auth::check() && !Helpers::isYearPublished($conn, $selectedYear))) {
    $selectedYear = $latestYear;
}
$isHistorical = ((int)$selectedYear < (int)$latestYear);
$selectedDep = trim((string)($_GET['dep'] ?? ''));
$selectedKpi = isset($_GET['kpi_id']) ? (int)$_GET['kpi_id'] : 0;
$viewMode    = (($_GET['view'] ?? 'accordion') === 'table') ? 'table' : 'accordion';
$tablePage   = max(1, (int)($_GET['page'] ?? 1));
$perPage     = in_array((int)($_GET['per_page'] ?? 25), [10, 25, 50, 100], true) ? (int)($_GET['per_page'] ?? 25) : 25;
$manualUrl   = Helpers::getManualUrlForYear($conn, $selectedYear);


$stmtAllKpi = $conn->prepare("SELECT id, kpi, moit_ref, main_dep, sort_order FROM ita_kpi WHERE year = :y");
$stmtAllKpi->execute([':y' => $selectedYear]);
$allKpisForYear = NaturalSorter::sortKpis($stmtAllKpi->fetchAll());

$departments = Helpers::getDepartments($conn);


$kpiSql = "SELECT * FROM ita_kpi WHERE year = :y";
$kpiParams = [':y' => $selectedYear];
if ($selectedDep !== '') {
    $kpiSql .= " AND main_dep = :dep";
    $kpiParams[':dep'] = $selectedDep;
}
if ($selectedKpi > 0) {
    $kpiSql .= " AND id = :kid";
    $kpiParams[':kid'] = $selectedKpi;
}
$stmtKpi = $conn->prepare($kpiSql);
$stmtKpi->execute($kpiParams);
$kpis = NaturalSorter::sortKpis($stmtKpi->fetchAll());


$moitsByKpi     = [];
$itemsByMoit    = [];
$flatTableItems = [];
$readinessStrip = [];

if (!empty($kpis)) {
    $kpiIds = array_map(function ($r) {
        return (int)$r['id'];
    }, $kpis);
    $inKpi = implode(',', array_fill(0, count($kpiIds), '?'));
    $stmtMoit = $conn->prepare("SELECT * FROM ita_moit WHERE CAST(kpi AS UNSIGNED) IN ({$inKpi})");
    $stmtMoit->execute($kpiIds);
    $allMoits = NaturalSorter::sortMoits($stmtMoit->fetchAll());

    $moitIds    = [];
    $moitLookup = [];
    $kpiLookup  = [];
    foreach ($kpis as $k) {
        $kpiLookup[(int)$k['id']] = $k;
    }
    foreach ($allMoits as $m) {
        $kid = (int)$m['kpi'];
        $mid = (int)$m['id'];
        $moitsByKpi[$kid][] = $m;
        $moitIds[] = $mid;
        $moitLookup[$mid] = $m;
    }
    
    foreach ($moitsByKpi as $kid => $mList) {
        $moitsByKpi[$kid] = NaturalSorter::sortMoits($mList);
    }

    if (!empty($moitIds)) {
        $inMoit = implode(',', array_fill(0, count($moitIds), '?'));
        $stmtItems = $conn->prepare("SELECT * FROM ita WHERE moit IN ({$inMoit})");
        $stmtItems->execute($moitIds);
        $rawItemsByMoit = [];
        foreach ($stmtItems->fetchAll() as $it) {
            $rawItemsByMoit[(int)$it['moit']][] = $it;
        }
        foreach ($rawItemsByMoit as $mid => $list) {
            $itemsByMoit[$mid] = NaturalSorter::sortItaItems($list);
        }
    }

    
    $mSeq = 1;
    foreach ($kpis as $k) {
        $kid = (int)$k['id'];
        foreach (($moitsByKpi[$kid] ?? []) as $m) {
            $mid = (int)$m['id'];
            $mItems = $itemsByMoit[$mid] ?? [];
            $evidenceCount = 0;
            foreach ($mItems as $it) {
                $hasFile  = !empty($it['filetype']) && !empty($it['fileita']);
                $safeLink = Helpers::sanitizeUrl((string)($it['filelink'] ?? ''));
                if ($hasFile || $safeLink !== '') {
                    $evidenceCount++;
                }
                $flatTableItems[] = array_merge($it, [
                    '_moit_name' => $m['moit'] ?? '-',
                    '_kpi_name'  => $k['kpi'] ?? '-',
                    '_main_dep'  => $k['main_dep'] ?? '-',
                ]);
            }
            $readinessStrip[] = [
                'id'             => $mid,
                'kpi_id'         => $kid,
                'badge'          => NaturalSorter::extractMoitBadge((string)$m['moit'], $mSeq),
                'title'          => trim((string)$m['moit']),
                'item_count'     => count($mItems),
                'evidence_count' => $evidenceCount,
            ];
            $mSeq++;
        }
    }
}


$stmtRecent = $conn->prepare(
    "SELECT i.id, i.topic, i.fileita, i.filetype, i.filelink, i.file_size,
            COALESCE(i.updated_at, i.stamp) AS last_ts,
            m.id AS moit_id, m.moit AS moit_name, CAST(m.kpi AS UNSIGNED) AS kpi_id,
            COALESCE(
                NULLIF(TRIM(u_upd.fullname), ''),
                NULLIF(TRIM(u_upd.display), ''),
                NULLIF(TRIM(u_up.fullname), ''),
                NULLIF(TRIM(u_up.display), ''),
                NULLIF(TRIM(k.main_dep), ''),
                'คณะกรรมการ ITA'
            ) AS updater_name
     FROM ita i
     LEFT JOIN ita_moit m ON m.id = i.moit
     LEFT JOIN ita_kpi k ON k.id = CAST(m.kpi AS UNSIGNED)
     LEFT JOIN ita_user u_upd ON u_upd.id = i.updated_by
     LEFT JOIN ita_user u_up ON u_up.id = i.uploaded_by
     WHERE i.year = :y
       AND ((i.filetype IS NOT NULL AND i.filetype <> '') OR (i.filelink IS NOT NULL AND i.filelink <> ''))
     ORDER BY COALESCE(i.updated_at, i.stamp) DESC, i.id DESC
     LIMIT 6"
);
$stmtRecent->execute([':y' => $selectedYear]);
$recentDocs = $stmtRecent->fetchAll();

$totalTableRows = count($flatTableItems);
$totalPages     = max(1, (int)ceil($totalTableRows / $perPage));
$tablePage      = min($tablePage, $totalPages);
$pagedItems     = array_slice($flatTableItems, ($tablePage - 1) * $perPage, $perPage);

$pageTitle   = 'ITA ปีงบประมาณ ' . $selectedYear . ' - ' . $orgFull;
$basePath    = '';
$activeMenu  = 'home';
$isAdminArea = false;

require __DIR__ . '/components/layout_head.php';
require __DIR__ . '/components/layout_sidebar.php';
require __DIR__ . '/components/layout_navbar.php';
?>

<div data-ita-dashboard-year="<?= e($selectedYear) ?>">
  
  <div class="ita-hero-banner mb-4">
    <div class="row align-items-center gy-3">
      <div class="col-12 col-xl-8">
        <div class="d-flex flex-column flex-sm-row align-items-start align-items-sm-stretch gap-3">
          <div class="ita-hero-logo-box">
            <img src="<?= e(AppConfig::assetUrl($itaLogo)) ?>" alt="ตราสัญลักษณ์ ITA" />
          </div>
          <div class="d-flex flex-column justify-content-between py-1">
            <div class="ita-badge-group mb-2">
              <span class="badge bg-white text-dark fw-semibold">
                <i data-lucide="shield-check" style="width:14px;height:14px;" class="text-success"></i>
                ข้อมูลเปิดเผยสาธารณะ (ITA)
              </span>
              <span class="badge bg-white bg-opacity-25 text-white">
                ปีงบประมาณ พ.ศ. <?= e($selectedYear) ?>
              </span>
              <span class="badge bg-white bg-opacity-25 text-white">
                <i data-lucide="calendar" style="width:13px;height:13px;"></i>
                <?= e(ThaiDate::full(date('Y-m-d'))) ?>
              </span>
            </div>
            <h1 class="h4 text-white fw-bold mb-1 lh-sm">
              <?= e($siteTitle) ?><br />
              <?= e($orgFull) ?>
            </h1>
            <p class="mb-0 text-white-50 small">
              <?= e($siteSub) ?> พ.ศ. <?= e($selectedYear) ?>
            </p>
          </div>
        </div>
      </div>

      <div class="col-12 col-xl-4 text-xl-end">
        <div class="ita-action-group justify-content-xl-end">
          <?php if ($manualUrl !== ''): ?>
            <a href="<?= e($manualUrl) ?>" target="_blank" rel="noopener noreferrer" class="btn btn-light text-primary fw-semibold">
              <i data-lucide="book-open-check" style="width:17px;height:17px;"></i>
              <span>คู่มือ ITA ปี <?= e($selectedYear) ?></span>
            </a>
          <?php endif; ?>
          <a href="api/ita_export.php?year=<?= urlencode($selectedYear) ?>" class="btn btn-outline-light" title="ดาวน์โหลดสารบัญเอกสารเป็นไฟล์ตาราง CSV">
            <i data-lucide="file-spreadsheet" style="width:16px;height:16px;"></i>
            <span>สารบัญเอกสาร</span>
          </a>
          <button type="button" class="btn btn-outline-light px-2" id="btnManualRefreshStats" title="อัปเดตข้อมูลล่าสุด">
            <i data-lucide="refresh-cw" style="width:16px;height:16px;"></i>
          </button>
        </div>
      </div>
    </div>
  </div>

  
  <div class="row g-3 mb-4">
    <div class="col-6 col-xl-3">
      <div class="ita-stat-card">
        <div>
          <div class="ita-stat-label">ตัวชี้วัดหลัก (KPI)</div>
          <div class="ita-stat-value" id="statKpiCount"><?= number_format(count($allKpisForYear)) ?></div>
          <div class="small text-muted mt-1">ปีงบประมาณ พ.ศ. <?= e($selectedYear) ?></div>
        </div>
        <div class="ita-stat-icon primary">
          <i data-lucide="layers" style="width:22px;height:22px;"></i>
        </div>
      </div>
    </div>
    <div class="col-6 col-xl-3">
      <div class="ita-stat-card">
        <div>
          <div class="ita-stat-label">หมวดหมู่ MOIT</div>
          <div class="ita-stat-value" id="statMoitCount">-</div>
          <div class="small text-success fw-medium mt-1" id="statMoitCoverage">กำลังสรุปข้อมูล...</div>
        </div>
        <div class="ita-stat-icon navy">
          <i data-lucide="folder-check" style="width:22px;height:22px;"></i>
        </div>
      </div>
    </div>
    <div class="col-6 col-xl-3">
      <div class="ita-stat-card">
        <div>
          <div class="ita-stat-label">ไฟล์เอกสารหลักฐาน</div>
          <div class="ita-stat-value" id="statFileCount">-</div>
          <div class="small text-muted mt-1" id="statTotalItems">รายการทั้งหมด</div>
        </div>
        <div class="ita-stat-icon success">
          <i data-lucide="file-text" style="width:22px;height:22px;"></i>
        </div>
      </div>
    </div>
    <div class="col-6 col-xl-3">
      <div class="ita-stat-card">
        <div>
          <div class="ita-stat-label">ลิงก์เผยแพร่ / ดาวน์โหลด</div>
          <div class="ita-stat-value" id="statLinkCount">-</div>
          <div class="small text-info fw-medium mt-1" id="statDownloadCount">0 ครั้ง</div>
        </div>
        <div class="ita-stat-icon info">
          <i data-lucide="globe" style="width:22px;height:22px;"></i>
        </div>
      </div>
    </div>
  </div>

  
  <?php if (!empty($readinessStrip) && $viewMode === 'accordion'): ?>
  <div class="ita-card mb-4">
    <div class="ita-card-header py-2 px-3">
      <div class="d-flex align-items-center gap-2">
        <i data-lucide="check-circle-2" class="text-primary" style="width:17px;height:17px;"></i>
        <h2 class="h6 mb-0">ทางลัดตรวจสอบความครบถ้วนรายหมวด MOIT ปี <?= e($selectedYear) ?></h2>
      </div>
      <div class="ita-badge-group small">
        <span class="badge badge-soft-success">มีเอกสารเผยแพร่แล้ว</span>
        <span class="badge badge-soft-muted">อยู่ระหว่างดำเนินการ</span>
      </div>
    </div>
    <div class="ita-card-body py-3 px-3">
      <div class="ita-moit-strip">
        <?php foreach ($readinessStrip as $rs): ?>
          <?php $ready = $rs['evidence_count'] > 0; ?>
          <button type="button"
                  class="ita-moit-chip <?= $ready ? 'is-ready' : 'is-pending' ?>"
                  data-jump-kpi="<?= (int)$rs['kpi_id'] ?>"
                  data-jump-moit="<?= (int)$rs['id'] ?>"
                  title="<?= e($rs['title']) ?> (<?= (int)$rs['item_count'] ?> รายการ)">
            <span class="fw-semibold"><?= e($rs['badge']) ?></span>
            <span class="ita-moit-chip-count"><?= (int)$rs['item_count'] ?></span>
          </button>
        <?php endforeach; ?>
      </div>
    </div>
  </div>
  <?php endif; ?>

  
  <div class="row g-3 mb-4">
    <div class="col-12 col-xl-5">
      <div class="ita-card h-100">
        <div class="ita-card-header">
          <div class="d-flex align-items-center gap-2">
            <i data-lucide="bar-chart-3" class="text-primary" style="width:18px;height:18px;"></i>
            <h2 class="h6 mb-0">จำนวนเอกสารแยกตามตัวชี้วัด (ปี <?= e($selectedYear) ?>)</h2>
          </div>
          <span class="small text-muted" id="statLastUpdated"></span>
        </div>
        <div class="ita-card-body">
          <div class="ita-chart-box">
            <canvas id="chartKpiBar"></canvas>
          </div>
        </div>
      </div>
    </div>

    <div class="col-12 col-md-7 col-xl-4">
      <div class="ita-card h-100">
        <div class="ita-card-header">
          <div class="d-flex align-items-center gap-2">
            <i data-lucide="trending-up" class="text-primary" style="width:18px;height:18px;"></i>
            <h2 class="h6 mb-0">สถิติการเผยแพร่ข้อมูลรายปีงบประมาณ</h2>
          </div>
        </div>
        <div class="ita-card-body">
          <div class="ita-chart-box">
            <canvas id="chartYearTrend"></canvas>
          </div>
        </div>
      </div>
    </div>

    <div class="col-12 col-md-5 col-xl-3">
      <div class="ita-card h-100">
        <div class="ita-card-header">
          <div class="d-flex align-items-center gap-2">
            <i data-lucide="pie-chart" class="text-primary" style="width:18px;height:18px;"></i>
            <h2 class="h6 mb-0">สัดส่วนประเภทเอกสาร</h2>
          </div>
        </div>
        <div class="ita-card-body">
          <div class="ita-chart-box">
            <canvas id="chartTypeDoughnut"></canvas>
          </div>
        </div>
      </div>
    </div>
  </div>

  
  <?php if (!empty($recentDocs)): ?>
  <div class="ita-card mb-4">
    <div class="ita-card-header py-2 px-3">
      <div class="d-flex align-items-center gap-2">
        <i data-lucide="clock" class="text-primary" style="width:17px;height:17px;"></i>
        <h2 class="h6 mb-0">เอกสารที่มีการอัปเดตล่าสุด (ปีงบประมาณ <?= e($selectedYear) ?>)</h2>
      </div>
      <span class="small text-muted">แสดง 6 รายการล่าสุด</span>
    </div>
    <div class="ita-card-body p-3">
      <div class="row g-2">
        <?php foreach ($recentDocs as $rd): ?>
          <?php
            $rdHasFile  = !empty($rd['filetype']) && !empty($rd['fileita']);
            $rdLink     = Helpers::sanitizeUrl((string)($rd['filelink'] ?? ''));
            $rdTs       = strtotime((string)($rd['last_ts'] ?? ''));
            $isNew      = ($rdTs !== false) && ((time() - $rdTs) <= (7 * 86400));
            $moitBadge  = NaturalSorter::extractMoitBadge((string)($rd['moit_name'] ?? ''));
            $openHref   = $rdHasFile ? ('download.php?id=' . (int)$rd['id']) : $rdLink;
          ?>
          <div class="col-12 col-md-6 col-xl-4">
            <div class="ita-recent-card h-100">
              <div class="d-flex align-items-center justify-content-between gap-2 mb-1">
                <div class="ita-badge-group">
                  <span class="badge badge-soft-navy"><?= e($moitBadge) ?></span>
                  <?php if ($isNew): ?>
                    <span class="badge badge-soft-success">ใหม่</span>
                  <?php endif; ?>
                </div>
                <span class="small text-muted text-nowrap"><?= e(ThaiDate::short((string)$rd['last_ts'])) ?></span>
              </div>
              <a href="<?= e($openHref ?: '#') ?>" target="_blank" rel="noopener noreferrer" class="ita-recent-title text-decoration-none">
                <?= e($rd['topic']) ?>
              </a>
              <div class="d-flex align-items-center gap-1 text-muted mt-2" style="font-size:0.78rem;">
                <i data-lucide="user" style="width:13px;height:13px;flex-shrink:0;" class="text-primary"></i>
                <span class="text-truncate" title="อัปเดตโดย <?= e($rd['updater_name']) ?>">อัปเดตโดย: <strong class="fw-medium text-dark"><?= e($rd['updater_name']) ?></strong></span>
              </div>
              <div class="d-flex align-items-center justify-content-between gap-2 mt-2 pt-2 border-top">
                <span class="small text-muted">
                  <?= $rdHasFile ? ('ไฟล์แนบ ' . e(Helpers::formatBytes((int)($rd['file_size'] ?? 0)))) : 'ลิงก์เผยแพร่' ?>
                </span>
                <div class="ita-action-group">
                  <?php if (!empty($rd['moit_id']) && $viewMode === 'accordion'): ?>
                    <button type="button" class="btn btn-sm btn-light border"
                            data-jump-kpi="<?= (int)$rd['kpi_id'] ?>"
                            data-jump-moit="<?= (int)$rd['moit_id'] ?>">
                      ไปที่หมวด
                    </button>
                  <?php endif; ?>
                  <?php if ($openHref !== ''): ?>
                    <a href="<?= e($openHref) ?>" target="_blank" rel="noopener noreferrer" class="btn btn-sm btn-soft-primary">
                      <i data-lucide="<?= $rdHasFile ? 'eye' : 'external-link' ?>" style="width:13px;height:13px;"></i>
                      <span>เปิดดู</span>
                    </a>
                  <?php endif; ?>
                </div>
              </div>
            </div>
          </div>
        <?php endforeach; ?>
      </div>
    </div>
  </div>
  <?php endif; ?>

  
  <?php if ($isHistorical): ?>
  <div class="alert alert-info border rounded-sm d-flex flex-wrap align-items-center justify-content-between gap-2 mb-4 py-2 px-3">
    <div class="small fw-medium">
      <i data-lucide="history" style="width:16px;height:16px;" class="me-1"></i>
      ขณะนี้ท่านกำลังดูข้อมูลย้อนหลัง <strong>ปีงบประมาณ พ.ศ. <?= e($selectedYear) ?></strong>
    </div>
    <a href="index.php?year=<?= urlencode($latestYear) ?>&amp;view=<?= urlencode($viewMode) ?>" class="btn btn-sm btn-primary">
      <i data-lucide="arrow-up-right" style="width:14px;height:14px;"></i>
      <span>กลับไปปีงบประมาณล่าสุด (<?= e($latestYear) ?>)</span>
    </a>
  </div>
  <?php endif; ?>

  
  <div class="ita-card mb-4">
    <div class="ita-card-body py-3">
      <?php if (count($fiscalYears) > 1): ?>
      <div class="d-flex flex-wrap align-items-center gap-2 pb-3 mb-3 border-bottom">
        <span class="small fw-semibold text-muted me-1">
          <i data-lucide="calendar-clock" style="width:14px;height:14px;" class="me-1 text-primary"></i>
          เลือกดูปีงบประมาณ:
        </span>
        <div class="ita-action-group">
          <?php foreach ($fiscalYears as $fy): ?>
            <?php
              $fyTh = (string)$fy['year_th'];
              $isCurrentSelected = ($selectedYear === $fyTh);
              $isLatestTag = ($fyTh === $latestYear);
            ?>
            <a href="index.php?year=<?= urlencode($fyTh) ?>&amp;view=<?= urlencode($viewMode) ?>"
               class="btn btn-sm <?= $isCurrentSelected ? 'btn-primary' : 'btn-light border' ?>">
              <span>พ.ศ. <?= e($fyTh) ?></span>
              <?php if ($isLatestTag): ?>
                <span class="badge <?= $isCurrentSelected ? 'bg-white text-primary' : 'badge-soft-success' ?>" style="min-height:18px;padding:0 5px;font-size:0.7rem;">ล่าสุด</span>
              <?php endif; ?>
            </a>
          <?php endforeach; ?>
        </div>
      </div>
      <?php endif; ?>

      <form method="get" action="index.php" class="row g-3 align-items-end">
        <input type="hidden" name="view" value="<?= e($viewMode) ?>" />

        <div class="col-12 col-sm-6 col-lg-3">
          <label class="form-label" for="filterYear">
            <i data-lucide="calendar-range" style="width:14px;height:14px;" class="me-1 text-primary"></i>
            ปีงบประมาณ (ล่าสุด / ย้อนหลัง)
          </label>
          <select id="filterYear" name="year" class="form-select ita-searchable-select" data-auto-submit="1" data-placeholder="เลือกปีงบประมาณ...">
            <?php foreach ($fiscalYears as $fy): ?>
              <?php
                $fyTh = (string)$fy['year_th'];
                $fyTag = ($fyTh === $latestYear) ? 'ปีล่าสุด' : 'ย้อนหลัง';
                $fyCnt = (int)($fy['item_count'] ?? 0);
              ?>
              <option value="<?= e($fyTh) ?>" <?= ($selectedYear === $fyTh) ? 'selected' : '' ?>>
                ปีงบประมาณ <?= e($fyTh) ?> (<?= $fyTag ?><?= $fyCnt > 0 ? (' • ' . number_format($fyCnt) . ' รายการ') : '' ?>)
              </option>
            <?php endforeach; ?>
          </select>
        </div>

        <div class="col-12 col-sm-6 col-lg-3">
          <label class="form-label" for="filterKpi">
            <i data-lucide="layers" style="width:14px;height:14px;" class="me-1 text-primary"></i>
            ตัวชี้วัด (KPI)
          </label>
          <select id="filterKpi" name="kpi_id" class="form-select ita-searchable-select" data-allow-clear="1" data-placeholder="เลือกตัวชี้วัด...">
            <option value="">ทั้งหมด (<?= count($allKpisForYear) ?> ตัวชี้วัด)</option>
            <?php foreach ($allKpisForYear as $ak): ?>
              <option value="<?= (int)$ak['id'] ?>" <?= ($selectedKpi === (int)$ak['id']) ? 'selected' : '' ?>>
                <?= e($ak['kpi']) ?> (<?= e($ak['moit_ref']) ?>)
              </option>
            <?php endforeach; ?>
          </select>
        </div>

        <div class="col-12 col-sm-6 col-lg-3">
          <label class="form-label" for="filterDep">
            <i data-lucide="building" style="width:14px;height:14px;" class="me-1 text-primary"></i>
            กลุ่มงานผู้รับผิดชอบ
          </label>
          <select id="filterDep" name="dep" class="form-select ita-searchable-select" data-allow-clear="1" data-placeholder="เลือกกลุ่มงาน...">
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
              <i data-lucide="filter" style="width:16px;height:16px;"></i>
              <span>กรองข้อมูล</span>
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
        <h2 class="h5 mb-0 fw-bold d-flex align-items-center gap-2">
          <i data-lucide="folder-open" class="text-primary" style="width:20px;height:20px;"></i>
          <span>เอกสารเปิดเผยข้อมูลสาธารณะ ปีงบประมาณ พ.ศ. <?= e($selectedYear) ?></span>
        </h2>
        <div class="small text-muted mt-1">
          พบ <?= number_format(count($kpis)) ?> ตัวชี้วัด &bull; <?= number_format($totalTableRows) ?> รายการเอกสารและลิงก์ (เรียงลำดับตามหมายเลขข้อมาตรฐาน)
        </div>
      </div>

      <div class="ita-action-group">
        <?php if ($viewMode === 'accordion'): ?>
          <button type="button" class="btn btn-sm btn-light border" id="btnExpandAllKpi">
            <i data-lucide="chevrons-down" style="width:15px;height:15px;"></i>
            <span>ขยายทั้งหมด</span>
          </button>
          <button type="button" class="btn btn-sm btn-light border" id="btnCollapseAllKpi">
            <i data-lucide="chevrons-up" style="width:15px;height:15px;"></i>
            <span>ย่อทั้งหมด</span>
          </button>
        <?php endif; ?>

        <div class="btn-group" role="group" aria-label="สลับมุมมอง">
          <a href="?year=<?= urlencode($selectedYear) ?>&amp;dep=<?= urlencode($selectedDep) ?>&amp;kpi_id=<?= $selectedKpi ?>&amp;view=accordion"
             class="btn btn-sm <?= $viewMode === 'accordion' ? 'btn-primary' : 'btn-outline-secondary' ?>">
            <i data-lucide="list-tree" style="width:15px;height:15px;"></i>
            <span>หมวดหมู่ ITA</span>
          </a>
          <a href="?year=<?= urlencode($selectedYear) ?>&amp;dep=<?= urlencode($selectedDep) ?>&amp;kpi_id=<?= $selectedKpi ?>&amp;view=table"
             class="btn btn-sm <?= $viewMode === 'table' ? 'btn-primary' : 'btn-outline-secondary' ?>">
            <i data-lucide="table-2" style="width:15px;height:15px;"></i>
            <span>ตารางเอกสาร</span>
          </a>
        </div>
      </div>
    </div>

    <div class="ita-card-body">
      <?php if (empty($kpis)): ?>
        <div class="text-center py-5 text-muted">
          <i data-lucide="folder-x" style="width:46px;height:46px;opacity:0.4;" class="mb-2"></i>
          <div class="fw-semibold fs-6 text-dark">ยังไม่มีข้อมูลตัวชี้วัดในปีงบประมาณหรือเงื่อนไขที่เลือก</div>
          <div class="small mt-1">กรุณาเลือกปีงบประมาณอื่น หรือกดปุ่มล้างตัวกรองเพื่อดูข้อมูลทั้งหมด</div>
        </div>
      <?php elseif ($viewMode === 'accordion'): ?>
        <div class="accordion ita-accordion" id="itaPublicAccordion">
          <?php foreach ($kpis as $idx => $kpi): ?>
            <?php
              $kid = (int)$kpi['id'];
              $kpiMoits = $moitsByKpi[$kid] ?? [];
              $kpiDocTotal = 0;
              foreach ($kpiMoits as $km) {
                  $kpiDocTotal += count($itemsByMoit[(int)$km['id']] ?? []);
              }
              $isOpen = ($idx === 0 || ($kpi['show'] ?? '') === 'show' || $selectedKpi > 0);
            ?>
            <div class="accordion-item" id="kpi-<?= $kid ?>">
              <h3 class="accordion-header" id="headingKpi<?= $kid ?>">
                <button class="accordion-button <?= $isOpen ? '' : 'collapsed' ?>" type="button"
                        data-bs-toggle="collapse" data-bs-target="#collapseKpi<?= $kid ?>"
                        aria-expanded="<?= $isOpen ? 'true' : 'false' ?>" aria-controls="collapseKpi<?= $kid ?>">
                  <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 w-100 me-2">
                    <div class="d-flex flex-wrap align-items-center gap-2 text-start">
                      <span class="badge badge-soft-primary"><?= e($kpi['moit_ref'] ?: 'KPI') ?></span>
                      <span><?= e($kpi['kpi']) ?></span>
                    </div>
                    <div class="ita-badge-group fw-normal">
                      <span class="badge badge-soft-muted"><?= e($kpi['main_dep'] ?: 'คณะกรรมการ ITA') ?></span>
                      <span class="badge badge-soft-navy"><?= count($kpiMoits) ?> หมวด MOIT</span>
                      <span class="badge badge-soft-success"><?= $kpiDocTotal ?> รายการ</span>
                    </div>
                  </div>
                </button>
              </h3>
              <div id="collapseKpi<?= $kid ?>" class="accordion-collapse collapse <?= $isOpen ? 'show' : '' ?>" aria-labelledby="headingKpi<?= $kid ?>">
                <div class="accordion-body bg-light p-3">
                  <?php if (empty($kpiMoits)): ?>
                    <div class="text-muted small py-2 text-start">ยังไม่มีหัวข้อ MOIT ในตัวชี้วัดนี้</div>
                  <?php else: ?>
                    <?php foreach ($kpiMoits as $moit): ?>
                      <?php
                        $mid = (int)$moit['id'];
                        $moitItems = $itemsByMoit[$mid] ?? [];
                      ?>
                      <div class="ita-moit-card" id="moit-<?= $mid ?>">
                        <div class="ita-moit-header flex-wrap">
                          <div class="ita-moit-toggle" data-bs-toggle="collapse" data-bs-target="#collapseMoit<?= $mid ?>" role="button" aria-expanded="false">
                            <i data-lucide="folder" class="text-primary mt-1 flex-shrink-0" style="width:17px;height:17px;"></i>
                            <div class="fw-semibold text-dark"><?= nl2br(e(trim((string)$moit['moit']))) ?></div>
                          </div>
                          <div class="ita-action-group flex-shrink-0 align-items-center">
                            <span class="badge ita-badge-eq-sm <?= count($moitItems) > 0 ? 'badge-soft-primary' : 'badge-soft-muted' ?>">
                              <?= count($moitItems) ?> รายการ
                            </span>
                            <button type="button" class="btn btn-sm ita-btn-icon btn-light border"
                                    data-copy-link="#moit-<?= $mid ?>" title="คัดลอกลิงก์อ้างอิงหมวดนี้">
                              <i data-lucide="link-2" style="width:14px;height:14px;"></i>
                            </button>
                            <button type="button" class="btn btn-sm ita-btn-icon btn-light border"
                                    data-bs-toggle="collapse" data-bs-target="#collapseMoit<?= $mid ?>" title="เปิด/ปิดรายการ">
                              <i data-lucide="chevron-down" style="width:14px;height:14px;"></i>
                            </button>
                          </div>
                        </div>

                        <div id="collapseMoit<?= $mid ?>" class="collapse">
                          <?php if (empty($moitItems)): ?>
                            <div class="p-3 text-muted small text-start">อยู่ระหว่างดำเนินการรวบรวมเอกสารหลักฐาน</div>
                          <?php else: ?>
                            <ul class="ita-doc-list">
                              <?php foreach ($moitItems as $doc): ?>
                                <?php
                                  $hasFile   = !empty($doc['filetype']) && !empty($doc['fileita']);
                                  $safeLink  = Helpers::sanitizeUrl((string)($doc['filelink'] ?? ''));
                                  $isHeading = ($doc['heading'] ?? 'N') === 'Y';
                                  $itemCode  = NaturalSorter::resolveItaCode($doc);
                                ?>
                                <li class="ita-doc-item <?= $isHeading ? 'is-heading' : '' ?>">
                                  <div class="flex-grow-1" style="min-width:0;">
                                    <div class="d-flex align-items-start gap-2">
                                      <?php if ($itemCode !== ''): ?>
                                        <span class="badge badge-soft-muted flex-shrink-0"><?= e($itemCode) ?></span>
                                      <?php endif; ?>
                                      <div class="text-start">
                                        <?php if ($hasFile): ?>
                                          <a class="ita-doc-link" href="download.php?id=<?= (int)$doc['id'] ?>" target="_blank" rel="noopener noreferrer">
                                            <i data-lucide="file-text" class="text-danger mt-1 flex-shrink-0" style="width:16px;height:16px;"></i>
                                            <span><?= e($doc['topic']) ?></span>
                                          </a>
                                        <?php elseif ($safeLink !== ''): ?>
                                          <a class="ita-doc-link text-primary" href="<?= e($safeLink) ?>" target="_blank" rel="noopener noreferrer">
                                            <i data-lucide="external-link" class="text-primary mt-1 flex-shrink-0" style="width:16px;height:16px;"></i>
                                            <span><?= e($doc['topic']) ?></span>
                                          </a>
                                        <?php else: ?>
                                          <span class="ita-doc-link">
                                            <i data-lucide="<?= $isHeading ? 'bookmark' : 'minus' ?>" class="text-muted mt-1 flex-shrink-0" style="width:16px;height:16px;"></i>
                                            <span><?= e($doc['topic']) ?></span>
                                          </span>
                                        <?php endif; ?>

                                        <div class="d-flex flex-wrap align-items-center gap-3 mt-1 text-muted" style="font-size:0.77rem;">
                                          <?php if (!empty($doc['stamp'])): ?>
                                            <span><i data-lucide="clock" style="width:12px;height:12px;" class="me-1"></i><?= e(ThaiDate::short((string)($doc['updated_at'] ?: $doc['stamp']))) ?></span>
                                          <?php endif; ?>
                                          <?php if ($hasFile && !empty($doc['file_size'])): ?>
                                            <span><i data-lucide="hard-drive" style="width:12px;height:12px;" class="me-1"></i><?= e(Helpers::formatBytes((int)$doc['file_size'])) ?></span>
                                          <?php endif; ?>
                                          <?php if ($hasFile && (int)($doc['download_count'] ?? 0) > 0): ?>
                                            <span><i data-lucide="download" style="width:12px;height:12px;" class="me-1"></i><?= number_format((int)$doc['download_count']) ?> ครั้ง</span>
                                          <?php endif; ?>
                                        </div>
                                      </div>
                                    </div>
                                  </div>

                                  <div class="ita-action-group flex-shrink-0">
                                    <?php if ($hasFile): ?>
                                      <a href="download.php?id=<?= (int)$doc['id'] ?>" target="_blank" rel="noopener noreferrer" class="btn btn-sm btn-soft-primary" title="เปิดดูเอกสาร">
                                        <i data-lucide="eye" style="width:14px;height:14px;"></i>
                                        <span class="d-none d-md-inline">เปิดดู</span>
                                      </a>
                                      <a href="download.php?id=<?= (int)$doc['id'] ?>&amp;mode=download" class="btn btn-sm ita-btn-icon btn-light border" title="ดาวน์โหลดไฟล์">
                                        <i data-lucide="download" style="width:14px;height:14px;"></i>
                                      </a>
                                    <?php elseif ($safeLink !== ''): ?>
                                      <a href="<?= e($safeLink) ?>" target="_blank" rel="noopener noreferrer" class="btn btn-sm btn-soft-primary">
                                        <i data-lucide="external-link" style="width:14px;height:14px;"></i>
                                        <span class="d-none d-md-inline">เปิดลิงก์</span>
                                      </a>
                                    <?php endif; ?>
                                  </div>
                                </li>
                              <?php endforeach; ?>
                            </ul>
                          <?php endif; ?>
                        </div>
                      </div>
                    <?php endforeach; ?>
                  <?php endif; ?>
                </div>
              </div>
            </div>
          <?php endforeach; ?>
        </div>
      <?php else: ?>
        <div class="ita-table-container">
          <table class="table ita-table align-middle">
            <thead>
              <tr>
                <th class="text-nowrap text-center" style="width:80px;">ข้อที่</th>
                <th class="text-nowrap">หมวด MOIT / ตัวชี้วัด</th>
                <th class="text-nowrap">หัวข้อเอกสารหลักฐาน ITA</th>
                <th class="text-nowrap" style="width:130px;">ประเภท</th>
                <th class="text-nowrap" style="width:110px;">ขนาดไฟล์</th>
                <th class="text-nowrap" style="width:135px;">วันที่อัปเดต</th>
                <th class="text-nowrap text-center" style="width:130px;">เปิดดู / โหลด</th>
              </tr>
            </thead>
            <tbody>
              <?php if (empty($pagedItems)): ?>
                <tr><td colspan="7" class="text-center py-4 text-muted">ไม่พบรายการเอกสาร</td></tr>
              <?php else: ?>
                <?php foreach ($pagedItems as $i => $row): ?>
                  <?php
                    $codeDisp = NaturalSorter::resolveItaCode($row) ?: (string)((($tablePage - 1) * $perPage) + $i + 1);
                    $hasFile  = !empty($row['filetype']) && !empty($row['fileita']);
                    $safeLink = Helpers::sanitizeUrl((string)($row['filelink'] ?? ''));
                  ?>
                  <tr>
                    <td class="text-nowrap text-center fw-semibold"><?= e($codeDisp) ?></td>
                    <td style="min-width:210px;max-width:280px;">
                      <div class="fw-semibold text-dark small text-truncate" title="<?= e($row['_moit_name']) ?>"><?= e($row['_moit_name']) ?></div>
                      <div class="text-muted text-truncate" style="font-size:0.76rem;" title="<?= e($row['_kpi_name']) ?>"><?= e($row['_kpi_name']) ?></div>
                    </td>
                    <td class="ita-table-col-topic">
                      <div class="fw-medium text-dark"><?= e($row['topic']) ?></div>
                    </td>
                    <td class="text-nowrap">
                      <?php if ($hasFile): ?>
                        <span class="badge badge-soft-primary w-100">ไฟล์เอกสาร</span>
                      <?php elseif ($safeLink !== ''): ?>
                        <span class="badge badge-soft-info w-100">ลิงก์ภายนอก</span>
                      <?php else: ?>
                        <span class="badge badge-soft-muted w-100">หัวข้อย่อย</span>
                      <?php endif; ?>
                    </td>
                    <td class="text-nowrap"><?= e($hasFile ? Helpers::formatBytes((int)($row['file_size'] ?? 0)) : '-') ?></td>
                    <td class="text-nowrap"><?= e(ThaiDate::short((string)($row['updated_at'] ?: ($row['stamp'] ?? '')))) ?></td>
                    <td class="text-nowrap text-center">
                      <div class="ita-action-group justify-content-center">
                        <?php if ($hasFile): ?>
                          <a href="download.php?id=<?= (int)$row['id'] ?>" target="_blank" rel="noopener noreferrer" class="btn btn-sm ita-btn-icon btn-soft-primary" title="เปิดดู">
                            <i data-lucide="eye" style="width:14px;height:14px;"></i>
                          </a>
                          <a href="download.php?id=<?= (int)$row['id'] ?>&amp;mode=download" class="btn btn-sm ita-btn-icon btn-light border" title="ดาวน์โหลด">
                            <i data-lucide="download" style="width:14px;height:14px;"></i>
                          </a>
                        <?php elseif ($safeLink !== ''): ?>
                          <a href="<?= e($safeLink) ?>" target="_blank" rel="noopener noreferrer" class="btn btn-sm btn-soft-primary">
                            <i data-lucide="external-link" style="width:14px;height:14px;"></i> เปิดลิงก์
                          </a>
                        <?php else: ?>
                          <span class="text-muted small">-</span>
                        <?php endif; ?>
                      </div>
                    </td>
                  </tr>
                <?php endforeach; ?>
              <?php endif; ?>
            </tbody>
          </table>
        </div>

        <div class="ita-pagination-bar">
          <div class="small text-muted">
            แสดง <?= $totalTableRows > 0 ? (($tablePage - 1) * $perPage + 1) : 0 ?>–<?= min($tablePage * $perPage, $totalTableRows) ?>
            จากทั้งหมด <?= number_format($totalTableRows) ?> รายการ
          </div>
          <nav aria-label="การเปลี่ยนหน้าตาราง">
            <ul class="pagination pagination-sm">
              <?php
                $baseQuery = 'year=' . urlencode($selectedYear) . '&dep=' . urlencode($selectedDep) . '&kpi_id=' . $selectedKpi . '&view=table&per_page=' . $perPage;
                $startP = max(1, $tablePage - 2);
                $endP   = min($totalPages, $tablePage + 2);
              ?>
              <li class="page-item <?= $tablePage <= 1 ? 'disabled' : '' ?>">
                <a class="page-link" href="?<?= $baseQuery ?>&amp;page=<?= max(1, $tablePage - 1) ?>">ก่อนหน้า</a>
              </li>
              <?php for ($p = $startP; $p <= $endP; $p++): ?>
                <li class="page-item <?= $p === $tablePage ? 'active' : '' ?>">
                  <a class="page-link" href="?<?= $baseQuery ?>&amp;page=<?= $p ?>"><?= $p ?></a>
                </li>
              <?php endfor; ?>
              <li class="page-item <?= $tablePage >= $totalPages ? 'disabled' : '' ?>">
                <a class="page-link" href="?<?= $baseQuery ?>&amp;page=<?= min($totalPages, $tablePage + 1) ?>">ถัดไป</a>
              </li>
            </ul>
          </nav>
        </div>
      <?php endif; ?>
    </div>
  </div>
</div>

<?php
$extraScripts = <<<'HTML'
<script>
document.addEventListener('DOMContentLoaded', function () {
  var btnExp = document.getElementById('btnExpandAllKpi');
  var btnCol = document.getElementById('btnCollapseAllKpi');
  if (btnExp) {
    btnExp.addEventListener('click', function () {
      document.querySelectorAll('#itaPublicAccordion .collapse').forEach(function (el) {
        bootstrap.Collapse.getOrCreateInstance(el, { toggle: false }).show();
      });
    });
  }
  if (btnCol) {
    btnCol.addEventListener('click', function () {
      document.querySelectorAll('#itaPublicAccordion .collapse').forEach(function (el) {
        bootstrap.Collapse.getOrCreateInstance(el, { toggle: false }).hide();
      });
    });
  }
});
</script>
HTML;
require __DIR__ . '/components/layout_footer.php';
