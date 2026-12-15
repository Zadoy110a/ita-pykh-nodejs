<?php
declare(strict_types=1);

$basePath  = $basePath ?? '';
$orgCfg    = isset($conn) ? AppConfig::all($conn) : AppConfig::defaults();
$orgName   = $orgCfg['org_name'];
$orgShort  = $orgCfg['org_short_name'] ?: $orgName;
$orgLogo   = $orgCfg['org_logo_path'] ?: 'org-logo.svg';
$pageTitle = $pageTitle ?? ('ระบบประเมินคุณธรรมและความโปร่งใส (ITA) ' . $orgName);
$csrfToken = Csrf::token();
$flashMsg  = Helpers::consumeFlash();
?>
<!DOCTYPE html>
<html lang="th" data-bs-theme="light">
<head>
  <meta charset="UTF-8" />
  <meta http-equiv="X-UA-Compatible" content="IE=edge" />
  <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover" />
  <meta name="theme-color" content="#0f294a" />
  <meta name="mobile-web-app-capable" content="yes" />
  <meta name="apple-mobile-web-app-capable" content="yes" />
  <meta name="apple-mobile-web-app-status-bar-style" content="black-translucent" />
  <meta name="csrf-token" content="<?= e($csrfToken) ?>" />
  <meta name="ita-base-path" content="<?= e($basePath) ?>" />
  <meta property="og:title" content="<?= e($pageTitle) ?>" />
  <link rel="icon" href="<?= e(AppConfig::assetUrl($orgLogo, $basePath)) ?>" type="<?= substr(strtolower($orgLogo), -4) === '.svg' ? 'image/svg+xml' : 'image/png' ?>" />
  <title><?= e($pageTitle) ?> | ITA <?= e($orgShort) ?></title>

  
  <link rel="preconnect" href="https://fonts.googleapis.com" />
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin />
  <link href="https://fonts.googleapis.com/css2?family=Google+Sans:ital,opsz,wght@0,17..18,400..700;1,17..18,400..700&family=Noto+Sans+Thai:wght@300;400;500;600;700&display=swap" rel="stylesheet" />

  
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.9/dist/css/bootstrap.min.css" rel="stylesheet" crossorigin="anonymous" onerror="this.onerror=null;this.href='<?= e($basePath) ?>assets/css/bootstrap.min.css';" />

  
  <link href="https://cdn.jsdelivr.net/npm/tom-select@2.7.0/dist/css/tom-select.bootstrap5.min.css" rel="stylesheet" />

  
  <link href="https://cdn.jsdelivr.net/npm/sweetalert2@11.26.26/dist/sweetalert2.min.css" rel="stylesheet" />

  
  <link rel="stylesheet" href="<?= e($basePath) ?>styles/formal-color-pattern.css?v=<?= e(ITA_APP_VERSION) ?>.14" />
</head>
<body class="bg-light">
<div class="ita-app-shell">
