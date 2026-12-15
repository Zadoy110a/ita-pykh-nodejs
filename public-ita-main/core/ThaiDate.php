<?php
declare(strict_types=1);


class ThaiDate
{
    private const MONTHS_FULL = [
        1  => 'มกราคม',
        2  => 'กุมภาพันธ์',
        3  => 'มีนาคม',
        4  => 'เมษายน',
        5  => 'พฤษภาคม',
        6  => 'มิถุนายน',
        7  => 'กรกฎาคม',
        8  => 'สิงหาคม',
        9  => 'กันยายน',
        10 => 'ตุลาคม',
        11 => 'พฤศจิกายน',
        12 => 'ธันวาคม',
    ];

    private const MONTHS_SHORT = [
        1  => 'ม.ค.',
        2  => 'ก.พ.',
        3  => 'มี.ค.',
        4  => 'เม.ย.',
        5  => 'พ.ค.',
        6  => 'มิ.ย.',
        7  => 'ก.ค.',
        8  => 'ส.ค.',
        9  => 'ก.ย.',
        10 => 'ต.ค.',
        11 => 'พ.ย.',
        12 => 'ธ.ค.',
    ];

    public static function parse(?string $dateStr): ?DateTimeImmutable
    {
        if ($dateStr === null || trim($dateStr) === '' || $dateStr === '0000-00-00' || $dateStr === '0000-00-00 00:00:00') {
            return null;
        }
        try {
            return new DateTimeImmutable($dateStr, new DateTimeZone('Asia/Bangkok'));
        } catch (Throwable $e) {
            return null;
        }
    }

    
    public static function full(?string $dateStr): string
    {
        $dt = self::parse($dateStr);
        if (!$dt) {
            return '-';
        }
        $day = (int)$dt->format('j');
        $month = self::MONTHS_FULL[(int)$dt->format('n')];
        $yearBe = (int)$dt->format('Y') + 543;
        return "{$day} {$month} {$yearBe}";
    }

    
    public static function short(?string $dateStr, bool $fullYear = false): string
    {
        $dt = self::parse($dateStr);
        if (!$dt) {
            return '-';
        }
        $day = (int)$dt->format('j');
        $month = self::MONTHS_SHORT[(int)$dt->format('n')];
        $yearBe = (int)$dt->format('Y') + 543;
        $yr = $fullYear ? (string)$yearBe : substr((string)$yearBe, -2);
        return "{$day} {$month} {$yr}";
    }

    
    public static function dateTime(?string $dateStr, bool $fullMonth = false): string
    {
        $dt = self::parse($dateStr);
        if (!$dt) {
            return '-';
        }
        $datePart = $fullMonth ? self::full($dateStr) : self::short($dateStr);
        return $datePart . ' เวลา ' . $dt->format('H:i') . ' น.';
    }

    
    public static function now(bool $fullMonth = false): string
    {
        return self::dateTime((new DateTimeImmutable('now', new DateTimeZone('Asia/Bangkok')))->format('Y-m-d H:i:s'), $fullMonth);
    }

    
    public static function currentFiscalYearBe(): int
    {
        $now = new DateTimeImmutable('now', new DateTimeZone('Asia/Bangkok'));
        $y = (int)$now->format('Y');
        $m = (int)$now->format('n');
        return ($m >= 10 ? $y + 1 : $y) + 543;
    }
}

