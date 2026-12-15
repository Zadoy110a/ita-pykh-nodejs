<?php
declare(strict_types=1);


class Database
{
    
    private static $instance = null;

    public static function getConnection(): PDO
    {
        if (self::$instance instanceof PDO) {
            return self::$instance;
        }

        
        $host = getenv('ITA_DB_HOST') ?: '127.0.0.1';
        $port = getenv('ITA_DB_PORT') ?: '3306';
        $dbname = getenv('ITA_DB_NAME') ?: 'db_ita';
        $username = getenv('ITA_DB_USER') ?: 'root';
        $password = getenv('ITA_DB_PASS');
        if ($password === false) {
            $password = 'password';
        }

        
        $configFile = dirname(__DIR__) . '/core/config.local.php';
        if (is_file($configFile)) {
            $cfg = require $configFile;
            if (is_array($cfg)) {
                $host = $cfg['host'] ?? $host;
                $port = (string)($cfg['port'] ?? $port);
                $dbname = $cfg['dbname'] ?? $dbname;
                $username = $cfg['username'] ?? $username;
                $password = $cfg['password'] ?? $password;
            }
        }

        $dsn = "mysql:host={$host};port={$port};dbname={$dbname};charset=utf8mb4";

        $options = [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES   => false,
            PDO::MYSQL_ATTR_INIT_COMMAND => "SET NAMES utf8mb4 COLLATE utf8mb4_general_ci, time_zone = '+07:00'",
        ];

        try {
            self::$instance = new PDO($dsn, $username, $password, $options);
        } catch (PDOException $e) {
            error_log('[ITA DB ERROR] ' . $e->getMessage());
            http_response_code(503);
            if (defined('ITA_JSON_API') && ITA_JSON_API) {
                header('Content-Type: application/json; charset=utf-8');
                echo json_encode([
                    'success' => false,
                    'message' => 'ไม่สามารถเชื่อมต่อฐานข้อมูลได้ในขณะนี้ กรุณาลองใหม่อีกครั้ง',
                ], JSON_UNESCAPED_UNICODE);
                exit;
            }
            die('<!DOCTYPE html><html lang="th"><head><meta charset="utf-8"><title>ไม่สามารถเชื่อมต่อฐานข้อมูล</title></head><body style="font-family:sans-serif;padding:40px;text-align:center;color:#0f172a;"><h2>ไม่สามารถเชื่อมต่อฐานข้อมูลระบบ ITA ได้ในขณะนี้</h2><p style="color:#64748b;">กรุณาตรวจสอบการตั้งค่าฐานข้อมูลหรือติดต่อผู้ดูแลระบบของหน่วยงาน</p></body></html>');
        }

        return self::$instance;
    }
}

