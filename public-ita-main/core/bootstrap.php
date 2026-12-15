<?php
declare(strict_types=1);



if (defined('ITA_BOOTSTRAPPED')) {
    return;
}
define('ITA_BOOTSTRAPPED', true);
define('ITA_APP_VERSION', '2.0.0');
define('ITA_ROOT_DIR', dirname(__DIR__));


date_default_timezone_set('Asia/Bangkok');


ini_set('display_errors', '0');
ini_set('display_startup_errors', '0');
ini_set('log_errors', '1');
$logDir = ITA_ROOT_DIR . DIRECTORY_SEPARATOR . 'storage' . DIRECTORY_SEPARATOR . 'logs';
if (!is_dir($logDir)) {
    @mkdir($logDir, 0755, true);
}
ini_set('error_log', $logDir . DIRECTORY_SEPARATOR . 'php_errors.log');


require_once __DIR__ . '/Database.php';
require_once __DIR__ . '/ThaiDate.php';
require_once __DIR__ . '/NaturalSorter.php';
require_once __DIR__ . '/AppConfig.php';
require_once __DIR__ . '/LicenseGuard.php';
require_once __DIR__ . '/Helpers.php';
require_once __DIR__ . '/Csrf.php';
require_once __DIR__ . '/AuditLogger.php';
require_once __DIR__ . '/DetectGuard.php';
require_once __DIR__ . '/Rbac.php';
require_once __DIR__ . '/Auth.php';
require_once __DIR__ . '/FileUploader.php';
require_once __DIR__ . '/MigrationRunner.php';


DetectGuard::sendSecurityHeaders();


if (session_status() === PHP_SESSION_NONE && PHP_SAPI !== 'cli') {
    $isHttps = Helpers::isHttps();

    session_name('ITA_KMLH_SESSID');
    session_set_cookie_params([
        'lifetime' => 0,
        'path'     => '/',
        'domain'   => '',
        'secure'   => $isHttps,
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    ini_set('session.use_strict_mode', '1');
    ini_set('session.use_only_cookies', '1');
    session_start();
}


$conn = Database::getConnection();


if (!defined('ITA_SKIP_DETECT')) {
    DetectGuard::inspect($conn);
}
LicenseGuard::verifyIntegrity($conn);

