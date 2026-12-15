<?php
declare(strict_types=1);


class NaturalSorter
{
    
    public static function extractSortCodeFromTopic(string $topic): string
    {
        $clean = ltrim($topic);
        if (preg_match('/^(\d+(?:\.\d+)*)(?:[\.\)\s]|$)/u', $clean, $m)) {
            $parts = explode('.', $m[1]);
            $norm = [];
            foreach ($parts as $p) {
                $norm[] = (string)((int)$p);
            }
            return implode('.', $norm);
        }
        return '';
    }

    
    public static function normalizeSortCode(?string $code): string
    {
        $raw = trim((string)($code ?? ''));
        if ($raw === '') {
            return '';
        }
        $raw = rtrim($raw, '.');
        if (preg_match('/^\d+(?:\.\d+)*$/', $raw)) {
            $parts = explode('.', $raw);
            $norm = [];
            foreach ($parts as $p) {
                $norm[] = (string)((int)$p);
            }
            return implode('.', $norm);
        }
        return '';
    }

    
    public static function toTuple(string $code): array
    {
        $norm = self::normalizeSortCode($code);
        if ($norm === '') {
            return [];
        }
        $parts = explode('.', $norm);
        $tuple = [];
        foreach ($parts as $p) {
            $tuple[] = (int)$p;
        }
        return $tuple;
    }

    
    public static function compareTuples(array $a, array $b): int
    {
        $lenA = count($a);
        $lenB = count($b);
        $minLen = min($lenA, $lenB);
        for ($i = 0; $i < $minLen; $i++) {
            if ($a[$i] !== $b[$i]) {
                return ($a[$i] < $b[$i]) ? -1 : 1;
            }
        }
        if ($lenA === $lenB) {
            return 0;
        }
        return ($lenA < $lenB) ? -1 : 1;
    }

    
    public static function extractMoitNumber(string $moitTitle): array
    {
        $clean = trim($moitTitle);
        if (preg_match('/MOIT\s*(\d+(?:\.\d+)?)/iu', $clean, $m)) {
            return self::toTuple($m[1]);
        }
        $fallback = self::extractSortCodeFromTopic($clean);
        return $fallback !== '' ? self::toTuple($fallback) : [];
    }

    
    public static function extractMoitBadge(string $moitTitle, int $fallbackIndex = 1): string
    {
        $clean = trim($moitTitle);
        if (preg_match('/MOIT\s*(\d+(?:\.\d+)?)/iu', $clean, $m)) {
            return 'MOIT ' . $m[1];
        }
        return 'MOIT ' . $fallbackIndex;
    }

    
    public static function extractKpiNumber(array $kpiRow): array
    {
        $title = trim((string)($kpiRow['kpi'] ?? ''));
        if (preg_match('/(?:ตัวชี้วัด(?:ที่)?\s*|KPI\s*)(\d+(?:\.\d+)?)/iu', $title, $m)) {
            return self::toTuple($m[1]);
        }
        $code = self::extractSortCodeFromTopic($title);
        if ($code !== '') {
            return self::toTuple($code);
        }
        $ref = trim((string)($kpiRow['moit_ref'] ?? ''));
        if (preg_match('/(\d+)/', $ref, $m)) {
            return [(int)$m[1]];
        }
        return [];
    }

    
    public static function sortKpis(array $kpis): array
    {
        usort($kpis, function (array $a, array $b) {
            $ordA = (int)($a['sort_order'] ?? 0);
            $ordB = (int)($b['sort_order'] ?? 0);
            if ($ordA > 0 && $ordB > 0 && $ordA !== $ordB) {
                return ($ordA < $ordB) ? -1 : 1;
            }
            if (($ordA > 0) !== ($ordB > 0)) {
                return ($ordA > 0) ? -1 : 1;
            }

            $tA = self::extractKpiNumber($a);
            $tB = self::extractKpiNumber($b);
            if (!empty($tA) && !empty($tB)) {
                $cmp = self::compareTuples($tA, $tB);
                if ($cmp !== 0) {
                    return $cmp;
                }
            }
            return ((int)($a['id'] ?? 0)) <=> ((int)($b['id'] ?? 0));
        });
        return $kpis;
    }

    
    public static function sortMoits(array $moits): array
    {
        usort($moits, function (array $a, array $b) {
            $ordA = (int)($a['sort_order'] ?? 0);
            $ordB = (int)($b['sort_order'] ?? 0);
            if ($ordA > 0 && $ordB > 0 && $ordA !== $ordB) {
                return ($ordA < $ordB) ? -1 : 1;
            }
            if (($ordA > 0) !== ($ordB > 0)) {
                return ($ordA > 0) ? -1 : 1;
            }

            $tA = self::extractMoitNumber((string)($a['moit'] ?? ''));
            $tB = self::extractMoitNumber((string)($b['moit'] ?? ''));
            if (!empty($tA) && !empty($tB)) {
                $cmp = self::compareTuples($tA, $tB);
                if ($cmp !== 0) {
                    return $cmp;
                }
            } elseif (!empty($tA) || !empty($tB)) {
                return !empty($tA) ? -1 : 1;
            }
            return ((int)($a['id'] ?? 0)) <=> ((int)($b['id'] ?? 0));
        });
        return $moits;
    }

    
    public static function resolveItaCode(array $row): string
    {
        $explicit = self::normalizeSortCode((string)($row['sort_code'] ?? ''));
        if ($explicit !== '') {
            return $explicit;
        }
        $fromTopic = self::extractSortCodeFromTopic((string)($row['topic'] ?? ''));
        if ($fromTopic !== '') {
            return $fromTopic;
        }
        $num = (float)($row['sort_ita'] ?? 0);
        if ($num > 0) {
            $str = rtrim(rtrim(number_format($num, 3, '.', ''), '0'), '.');
            return self::normalizeSortCode($str);
        }
        return '';
    }

    
    public static function sortItaItems(array $items): array
    {
        usort($items, function (array $a, array $b) {
            $cA = self::resolveItaCode($a);
            $cB = self::resolveItaCode($b);
            $tA = $cA !== '' ? self::toTuple($cA) : [];
            $tB = $cB !== '' ? self::toTuple($cB) : [];

            if (!empty($tA) && !empty($tB)) {
                $cmp = self::compareTuples($tA, $tB);
                if ($cmp !== 0) {
                    return $cmp;
                }
            } elseif (!empty($tA) || !empty($tB)) {
                return !empty($tA) ? -1 : 1;
            }

            $sA = (float)($a['sort_ita'] ?? 0);
            $sB = (float)($b['sort_ita'] ?? 0);
            if ($sA !== $sB) {
                return ($sA < $sB) ? -1 : 1;
            }

            return ((int)($a['id'] ?? 0)) <=> ((int)($b['id'] ?? 0));
        });
        return $items;
    }

    
    public static function toLegacyFloat(string $code): float
    {
        $tuple = self::toTuple($code);
        if (empty($tuple)) {
            return 0.0;
        }
        if (count($tuple) === 1) {
            return (float)$tuple[0];
        }
        return (float)($tuple[0] . '.' . $tuple[1]);
    }
}

