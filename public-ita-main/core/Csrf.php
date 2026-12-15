<?php
declare(strict_types=1);


class Csrf
{
    private const SESSION_KEY = '_ita_csrf_token';

    public static function token(): string
    {
        if (session_status() !== PHP_SESSION_ACTIVE) {
            return '';
        }
        if (empty($_SESSION[self::SESSION_KEY]) || !is_string($_SESSION[self::SESSION_KEY])) {
            $_SESSION[self::SESSION_KEY] = bin2hex(random_bytes(32));
        }
        return $_SESSION[self::SESSION_KEY];
    }

    public static function field(): string
    {
        return '<input type="hidden" name="_csrf" value="' . e(self::token()) . '">';
    }

    public static function verify(?string $submitted = null): bool
    {
        if (session_status() !== PHP_SESSION_ACTIVE) {
            return false;
        }
        $expected = $_SESSION[self::SESSION_KEY] ?? '';
        if ($expected === '') {
            return false;
        }
        if ($submitted === null) {
            $submitted = $_POST['_csrf']
                ?? $_SERVER['HTTP_X_CSRF_TOKEN']
                ?? '';
        }
        if (!is_string($submitted) || $submitted === '') {
            return false;
        }
        return hash_equals($expected, $submitted);
    }

    public static function requireValid(bool $isJson = false): void
    {
        if (!self::verify()) {
            if ($isJson) {
                Helpers::jsonResponse([
                    'success' => false,
                    'message' => 'โทเค็นความปลอดภัย (CSRF) ไม่ถูกต้องหรือหมดอายุ กรุณารีเฟรชหน้าเว็บ',
                ], 403);
            }
            Helpers::setFlash('error', 'เซสชันหมดอายุหรือคำขอไม่ถูกต้อง (CSRF) กรุณาลองใหม่อีกครั้ง');
            $back = $_SERVER['HTTP_REFERER'] ?? 'index.php';
            Helpers::redirect($back);
        }
    }
}

