<?php
declare(strict_types=1);


require_once dirname(__DIR__) . '/core/bootstrap.php';

$year = trim((string)($_GET['year'] ?? ''));
if ($year === '' || (!Auth::check() && !Helpers::isYearPublished($conn, $year))) {
    $year = Helpers::getDefaultFiscalYear($conn);
}

$orgName = AppConfig::orgFullTitle($conn);


$scheme = Helpers::isHttps() ? 'https' : 'http';
$host   = (string)($_SERVER['HTTP_HOST'] ?? 'localhost');
$scriptDir = rtrim(str_replace('\\', '/', dirname(dirname((string)($_SERVER['SCRIPT_NAME'] ?? '/api/ita_export.php')))), '/');
$baseUrl = $scheme . '://' . $host . ($scriptDir !== '' ? $scriptDir : '') . '/';

$stmtK = $conn->prepare("SELECT * FROM ita_kpi WHERE year = :y");
$stmtK->execute([':y' => $year]);
$kpis = NaturalSorter::sortKpis($stmtK->fetchAll());

$filename = 'ita_index_' . preg_replace('/[^0-9]/', '', $year) . '_' . date('Ymd') . '.csv';
header('Content-Type: text/csv; charset=utf-8');
header('Content-Disposition: attachment; filename="' . $filename . '"');
header('Cache-Control: no-store, no-cache, must-revalidate');


echo "\xEF\xBB\xBF";
$out = fopen('php://output', 'w');

fputcsv($out, Helpers::csvSafeRow(['สารบัญเอกสารเปิดเผยข้อมูลสาธารณะ (ITA)', $orgName, 'ปีงบประมาณ พ.ศ. ' . $year, 'ออกรายงานเมื่อ ' . ThaiDate::now(true)]));
fputcsv($out, []);
fputcsv($out, ['ตัวชี้วัด', 'กลุ่มงานผู้รับผิดชอบ', 'หมวดหมู่ MOIT', 'ลำดับข้อ', 'หัวข้อเอกสาร / รายการ', 'ประเภท', 'ลิงก์เอกสาร / อ้างอิง', 'วันที่อัปเดต']);

$stmtM = $conn->prepare("SELECT * FROM ita_moit WHERE CAST(kpi AS UNSIGNED) = :kid");
$stmtI = $conn->prepare("SELECT * FROM ita WHERE moit = :mid");

foreach ($kpis as $kpi) {
    $stmtM->execute([':kid' => (int)$kpi['id']]);
    $moits = NaturalSorter::sortMoits($stmtM->fetchAll());

    foreach ($moits as $moit) {
        $stmtI->execute([':mid' => (int)$moit['id']]);
        $items = NaturalSorter::sortItaItems($stmtI->fetchAll());

        if (empty($items)) {
            fputcsv($out, Helpers::csvSafeRow([
                $kpi['kpi'],
                $kpi['main_dep'] ?: '-',
                trim(preg_replace('/\s+/', ' ', (string)$moit['moit'])),
                '-',
                'ยังไม่มีเอกสารแนบ',
                'อยู่ระหว่างดำเนินการ',
                $baseUrl . 'index.php?year=' . urlencode($year) . '#moit-' . (int)$moit['id'],
                '-',
            ]));
            continue;
        }

        foreach ($items as $it) {
            $hasFile  = !empty($it['filetype']) && !empty($it['fileita']);
            $safeLink = Helpers::sanitizeUrl((string)($it['filelink'] ?? ''));
            $typeLabel = $hasFile ? 'ไฟล์เอกสาร' : ($safeLink !== '' ? 'ลิงก์เผยแพร่' : 'หัวข้อย่อย');
            $docUrl = $hasFile
                ? ($baseUrl . 'download.php?id=' . (int)$it['id'])
                : ($safeLink !== '' ? $safeLink : ($baseUrl . 'index.php?year=' . urlencode($year) . '#moit-' . (int)$moit['id']));

            fputcsv($out, Helpers::csvSafeRow([
                $kpi['kpi'],
                $kpi['main_dep'] ?: '-',
                trim(preg_replace('/\s+/', ' ', (string)$moit['moit'])),
                NaturalSorter::resolveItaCode($it) ?: '-',
                trim(preg_replace('/\s+/', ' ', (string)$it['topic'])),
                $typeLabel,
                $docUrl,
                ThaiDate::short((string)($it['updated_at'] ?: $it['stamp']), true),
            ]));
        }
    }
}

fclose($out);
exit;

