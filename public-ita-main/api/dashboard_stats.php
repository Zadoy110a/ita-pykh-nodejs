<?php
declare(strict_types=1);

define('ITA_JSON_API', true);
require_once dirname(__DIR__) . '/core/bootstrap.php';

$year = trim((string)($_GET['year'] ?? ''));
if ($year === '' || (!Auth::check() && !Helpers::isYearPublished($conn, $year))) {
    $year = Helpers::getDefaultFiscalYear($conn);
}


$stmtKpi = $conn->prepare("SELECT COUNT(*) FROM ita_kpi WHERE year = :y");
$stmtKpi->execute([':y' => $year]);
$kpiCount = (int)$stmtKpi->fetchColumn();

$stmtMoit = $conn->prepare("SELECT COUNT(*) FROM ita_moit WHERE year = :y");
$stmtMoit->execute([':y' => $year]);
$moitCount = (int)$stmtMoit->fetchColumn();

$stmtCovered = $conn->prepare(
    "SELECT COUNT(DISTINCT m.id)
     FROM ita_moit m
     INNER JOIN ita i ON i.moit = m.id
     WHERE m.year = :y
       AND ((i.filetype IS NOT NULL AND i.filetype <> '') OR (i.filelink IS NOT NULL AND i.filelink <> ''))"
);
$stmtCovered->execute([':y' => $year]);
$coveredMoit = (int)$stmtCovered->fetchColumn();
$coveragePct = $moitCount > 0 ? round(($coveredMoit / $moitCount) * 100, 1) : 0.0;

$stmtItems = $conn->prepare(
    "SELECT
        COUNT(*) AS total_items,
        SUM(CASE WHEN filetype IS NOT NULL AND filetype <> '' THEN 1 ELSE 0 END) AS file_count,
        SUM(CASE WHEN (filetype IS NULL OR filetype = '') AND filelink IS NOT NULL AND filelink <> '' THEN 1 ELSE 0 END) AS link_count,
        SUM(CASE WHEN heading = 'Y' THEN 1 ELSE 0 END) AS heading_count,
        COALESCE(SUM(download_count), 0) AS total_downloads,
        COALESCE(SUM(file_size), 0) AS total_bytes
     FROM ita
     WHERE year = :y"
);
$stmtItems->execute([':y' => $year]);
$itemAgg = $stmtItems->fetch() ?: [];


$stmtBreak = $conn->prepare(
    "SELECT
        k.id,
        k.kpi,
        k.moit_ref,
        k.main_dep,
        k.sort_order,
        COUNT(DISTINCT m.id) AS moit_total,
        SUM(CASE WHEN i.filetype IS NOT NULL AND i.filetype <> '' THEN 1 ELSE 0 END) AS file_count,
        SUM(CASE WHEN (i.filetype IS NULL OR i.filetype = '') AND i.filelink IS NOT NULL AND i.filelink <> '' THEN 1 ELSE 0 END) AS link_count,
        COUNT(i.id) AS total_items
     FROM ita_kpi k
     LEFT JOIN ita_moit m ON CAST(m.kpi AS UNSIGNED) = k.id
     LEFT JOIN ita i ON i.moit = m.id
     WHERE k.year = :y
     GROUP BY k.id, k.kpi, k.moit_ref, k.main_dep, k.sort_order"
);
$stmtBreak->execute([':y' => $year]);
$breakRows = NaturalSorter::sortKpis($stmtBreak->fetchAll());
$kpiBreakdown = [];
$idx = 1;
foreach ($breakRows as $row) {
    $shortLabel = 'KPI ' . $idx;
    if (!empty($row['moit_ref'])) {
        $shortLabel = mb_substr((string)$row['moit_ref'], 0, 14);
    }
    $kpiBreakdown[] = [
        'id'          => (int)$row['id'],
        'short_label' => $shortLabel,
        'full_label'  => (string)$row['kpi'],
        'moit_ref'    => (string)($row['moit_ref'] ?? ''),
        'main_dep'    => (string)($row['main_dep'] ?? ''),
        'moit_total'  => (int)$row['moit_total'],
        'file_count'  => (int)$row['file_count'],
        'link_count'  => (int)$row['link_count'],
        'total_items' => (int)$row['total_items'],
    ];
    $idx++;
}


$trendWhere = "year IS NOT NULL AND year <> ''";
$trendParams = [];
if (!Auth::check()) {
    $pubYears = Helpers::getPublishedYearsList($conn);
    if (empty($pubYears)) {
        $trendWhere .= " AND 1=0";
    } else {
        $holders = [];
        foreach ($pubYears as $idx => $py) {
            $k = ':ty' . $idx;
            $holders[] = $k;
            $trendParams[$k] = $py;
        }
        $trendWhere .= " AND year IN (" . implode(',', $holders) . ")";
    }
}
$stmtTrend = $conn->prepare(
    "SELECT
        year,
        COUNT(*) AS total_items,
        SUM(CASE WHEN filetype IS NOT NULL AND filetype <> '' THEN 1 ELSE 0 END) AS file_count,
        SUM(CASE WHEN (filetype IS NULL OR filetype = '') AND filelink IS NOT NULL AND filelink <> '' THEN 1 ELSE 0 END) AS link_count
     FROM ita
     WHERE {$trendWhere}
     GROUP BY year
     ORDER BY CAST(year AS UNSIGNED) ASC"
);
$stmtTrend->execute($trendParams);
$trendRows = $stmtTrend->fetchAll();


$fileCount = (int)($itemAgg['file_count'] ?? 0);
$linkCount = (int)($itemAgg['link_count'] ?? 0);
$headingOnly = max(0, (int)($itemAgg['total_items'] ?? 0) - $fileCount - $linkCount);

$typeDist = [
    ['label' => 'ไฟล์เอกสารแนบ (PDF/เอกสาร)', 'count' => $fileCount],
    ['label' => 'ลิงก์เผยแพร่ภายนอก',        'count' => $linkCount],
    ['label' => 'หัวข้อย่อย / รายการข้อความ',  'count' => $headingOnly],
];


$adminExtra = null;
if (Auth::check() && (Rbac::can($conn, 'audit.view') || Rbac::can($conn, 'waf.view') || Rbac::can($conn, 'user.manage'))) {
    $auditToday = (int)$conn->query("SELECT COUNT(*) FROM ita_audit_logs WHERE DATE(created_at) = CURDATE()")->fetchColumn();
    $wafBlocked = (int)$conn->query("SELECT COUNT(*) FROM ita_waf_logs WHERE blocked = 1")->fetchColumn();
    $activeUsers = (int)$conn->query("SELECT COUNT(*) FROM ita_user WHERE status = 'Y'")->fetchColumn();
    $adminExtra = [
        'audit_today'  => $auditToday,
        'waf_blocked'  => $wafBlocked,
        'active_users' => $activeUsers,
    ];
}

Helpers::jsonResponse([
    'success' => true,
    'data'    => [
        'year'              => $year,
        'updated_at_th'     => ThaiDate::now(false),
        'summary'           => [
            'kpi_count'         => $kpiCount,
            'moit_count'        => $moitCount,
            'moit_covered'      => $coveredMoit,
            'moit_coverage_pct' => $coveragePct,
            'total_items'       => (int)($itemAgg['total_items'] ?? 0),
            'file_count'        => $fileCount,
            'link_count'        => $linkCount,
            'heading_count'     => (int)($itemAgg['heading_count'] ?? 0),
            'total_downloads'   => (int)($itemAgg['total_downloads'] ?? 0),
            'total_size_text'   => Helpers::formatBytes((int)($itemAgg['total_bytes'] ?? 0)),
        ],
        'kpi_breakdown'     => $kpiBreakdown,
        'year_trend'        => $trendRows,
        'type_distribution' => $typeDist,
        'admin_extra'       => $adminExtra,
    ],
]);

