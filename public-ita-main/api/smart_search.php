<?php
declare(strict_types=1);


define('ITA_JSON_API', true);
require_once dirname(__DIR__) . '/core/bootstrap.php';

$q = trim((string)($_GET['q'] ?? ''));
$year = trim((string)($_GET['year'] ?? ''));
$type = trim((string)($_GET['type'] ?? 'all'));
$limit = min(50, max(10, (int)($_GET['limit'] ?? 35)));

if (mb_strlen($q) < 2 && $year === '') {
    Helpers::jsonResponse([
        'success' => true,
        'total'   => 0,
        'results' => [],
    ]);
}

$isLoggedIn = Auth::check();
$publishedYears = $isLoggedIn ? [] : Helpers::getPublishedYearsList($conn);

if (!$isLoggedIn && $year !== '' && !Helpers::isYearPublished($conn, $year)) {
    Helpers::jsonResponse([
        'success' => true,
        'total'   => 0,
        'results' => [],
    ]);
}

$like = '%' . $q . '%';
$results = [];


$buildPubClause = function (string $col, array &$params, string $prefix) use ($isLoggedIn, $publishedYears): string {
    if ($isLoggedIn) {
        return '';
    }
    if (empty($publishedYears)) {
        return ' AND 1=0';
    }
    $holders = [];
    foreach ($publishedYears as $idx => $py) {
        $k = ':' . $prefix . '_py' . $idx;
        $holders[] = $k;
        $params[$k] = $py;
    }
    return " AND {$col} IN (" . implode(',', $holders) . ')';
};


if (in_array($type, ['all', 'file', 'link'], true)) {
    $sql = "SELECT i.id, i.topic, i.filename, i.fileita, i.filetype, i.filelink, i.heading, i.year, i.stamp, i.updated_at, i.file_size,
                   m.moit AS moit_name, k.kpi AS kpi_name, k.main_dep
            FROM ita i
            LEFT JOIN ita_moit m ON m.id = i.moit
            LEFT JOIN ita_kpi k ON k.id = CAST(m.kpi AS UNSIGNED)
            WHERE 1=1";
    $params = [];

    if ($year !== '') {
        $sql .= " AND i.year = :year";
        $params[':year'] = $year;
    } else {
        $sql .= $buildPubClause('i.year', $params, 'ita');
    }
    if ($q !== '') {
        $sql .= " AND (i.topic LIKE :q1 OR i.filename LIKE :q2 OR i.filelink LIKE :q3 OR m.moit LIKE :q4 OR k.kpi LIKE :q5 OR k.main_dep LIKE :q6)";
        $params[':q1'] = $like;
        $params[':q2'] = $like;
        $params[':q3'] = $like;
        $params[':q4'] = $like;
        $params[':q5'] = $like;
        $params[':q6'] = $like;
    }
    if ($type === 'file') {
        $sql .= " AND i.filetype IS NOT NULL AND i.filetype <> ''";
    } elseif ($type === 'link') {
        $sql .= " AND (i.filetype IS NULL OR i.filetype = '') AND i.filelink IS NOT NULL AND i.filelink <> ''";
    }

    $sql .= " ORDER BY CAST(i.year AS UNSIGNED) DESC, i.sort_ita ASC, i.id DESC LIMIT {$limit}";
    $stmt = $conn->prepare($sql);
    $stmt->execute($params);

    foreach ($stmt->fetchAll() as $row) {
        $hasFile = !empty($row['filetype']) && !empty($row['fileita']);
        $safeLink = Helpers::sanitizeUrl((string)($row['filelink'] ?? ''));
        $kind = $hasFile ? 'file' : ($safeLink !== '' ? 'link' : 'topic');

        $url = '';
        $external = false;
        if ($hasFile) {
            $url = 'download.php?id=' . (int)$row['id'];
        } elseif ($safeLink !== '') {
            $url = $safeLink;
            $external = true;
        } else {
            $url = 'index.php?year=' . urlencode((string)$row['year']);
        }

        $metaParts = [];
        if (!empty($row['kpi_name'])) {
            $metaParts[] = mb_substr((string)$row['kpi_name'], 0, 70);
        }
        if ($hasFile && !empty($row['file_size'])) {
            $metaParts[] = 'ขนาด ' . Helpers::formatBytes((int)$row['file_size']);
        }
        $tsDisplay = !empty($row['updated_at']) ? (string)$row['updated_at'] : (string)($row['stamp'] ?? '');
        if ($tsDisplay !== '') {
            $metaParts[] = 'อัปเดต ' . ThaiDate::short($tsDisplay);
        }

        $results[] = [
            'id'       => (int)$row['id'],
            'kind'     => $kind,
            'year'     => (string)$row['year'],
            'title'    => (string)$row['topic'],
            'subtitle' => mb_substr((string)($row['moit_name'] ?? ''), 0, 90),
            'meta'     => implode(' • ', $metaParts),
            'url'      => $url,
            'external' => $external,
        ];
    }
}


if (in_array($type, ['all', 'moit'], true) && count($results) < $limit) {
    $rem = max(5, $limit - count($results));
    $sql = "SELECT m.id, m.moit, m.year, k.kpi AS kpi_name, k.main_dep
            FROM ita_moit m
            LEFT JOIN ita_kpi k ON k.id = CAST(m.kpi AS UNSIGNED)
            WHERE 1=1";
    $params = [];
    if ($year !== '') {
        $sql .= " AND m.year = :year";
        $params[':year'] = $year;
    } else {
        $sql .= $buildPubClause('m.year', $params, 'moit');
    }
    if ($q !== '') {
        $sql .= " AND (m.moit LIKE :q1 OR k.kpi LIKE :q2 OR k.main_dep LIKE :q3)";
        $params[':q1'] = $like;
        $params[':q2'] = $like;
        $params[':q3'] = $like;
    }
    $sql .= " ORDER BY CAST(m.year AS UNSIGNED) DESC, m.id ASC LIMIT {$rem}";
    $stmt = $conn->prepare($sql);
    $stmt->execute($params);
    foreach ($stmt->fetchAll() as $row) {
        $results[] = [
            'id'       => (int)$row['id'],
            'kind'     => 'moit',
            'year'     => (string)$row['year'],
            'title'    => (string)$row['moit'],
            'subtitle' => (string)($row['kpi_name'] ?? ''),
            'meta'     => !empty($row['main_dep']) ? 'ผู้รับผิดชอบ: ' . $row['main_dep'] : '',
            'url'      => 'index.php?year=' . urlencode((string)$row['year']) . '#moit-' . (int)$row['id'],
            'external' => false,
        ];
    }
}


if (in_array($type, ['all', 'kpi'], true) && count($results) < $limit) {
    $rem = max(5, $limit - count($results));
    $sql = "SELECT id, kpi, moit_ref, main_dep, year FROM ita_kpi WHERE 1=1";
    $params = [];
    if ($year !== '') {
        $sql .= " AND year = :year";
        $params[':year'] = $year;
    } else {
        $sql .= $buildPubClause('year', $params, 'kpi');
    }
    if ($q !== '') {
        $sql .= " AND (kpi LIKE :q1 OR moit_ref LIKE :q2 OR main_dep LIKE :q3)";
        $params[':q1'] = $like;
        $params[':q2'] = $like;
        $params[':q3'] = $like;
    }
    $sql .= " ORDER BY CAST(year AS UNSIGNED) DESC, id ASC LIMIT {$rem}";
    $stmt = $conn->prepare($sql);
    $stmt->execute($params);
    foreach ($stmt->fetchAll() as $row) {
        $results[] = [
            'id'       => (int)$row['id'],
            'kind'     => 'kpi',
            'year'     => (string)$row['year'],
            'title'    => (string)$row['kpi'],
            'subtitle' => (string)($row['moit_ref'] ?? ''),
            'meta'     => 'ผู้รับผิดชอบ: ' . ($row['main_dep'] ?: 'คณะกรรมการ ITA'),
            'url'      => 'index.php?year=' . urlencode((string)$row['year']) . '#kpi-' . (int)$row['id'],
            'external' => false,
        ];
    }
}

Helpers::jsonResponse([
    'success' => true,
    'total'   => count($results),
    'results' => array_slice($results, 0, $limit),
]);

