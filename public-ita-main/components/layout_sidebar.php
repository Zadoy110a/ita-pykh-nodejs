<?php
declare(strict_types=1);

$basePath    = $basePath ?? '';
$activeMenu  = $activeMenu ?? 'home';
$isAdminArea = $isAdminArea ?? false;
$isLoggedIn  = Auth::check();
$orgCfg      = isset($conn) ? AppConfig::all($conn) : AppConfig::defaults();
$orgName     = $orgCfg['org_name'];
$orgShort    = $orgCfg['org_short_name'] ?: $orgName;
$orgLogo     = $orgCfg['org_logo_path'] ?: 'org-logo.svg';
$orgWebsite  = Helpers::sanitizeUrl((string)($orgCfg['org_website'] ?? ''));
$manualUrl   = isset($selectedYear) ? Helpers::getManualUrlForYear($conn, (string)$selectedYear) : Helpers::getManualUrlForYear($conn, Helpers::getDefaultFiscalYear($conn));
?>
<aside class="ita-sidebar" id="itaSidebar" aria-label="เมนูหลัก">
  <div class="ita-sidebar-brand">
    <a href="index.php" class="d-flex align-items-center gap-2 text-decoration-none w-100">
      <img src="<?= e(AppConfig::assetUrl($orgLogo, $basePath)) ?>" alt="โลโก้<?= e($orgName) ?>" class="ita-brand-logo" />
      <div class="overflow-hidden">
        <div class="ita-brand-title text-truncate">ITA <?= e($orgShort) ?></div>
        <div class="ita-brand-sub text-truncate">คุณธรรมและความโปร่งใส</div>
      </div>
    </a>
    <button type="button" class="btn btn-sm ita-btn-icon btn-light d-lg-none ms-auto rounded-sm" id="sidebarCloseMobile" aria-label="ปิดเมนู">
      <i data-lucide="x" style="width:16px;height:16px;"></i>
    </button>
  </div>

  <div class="ita-sidebar-body">
    <div class="ita-nav-section-label">ข้อมูลเปิดเผยสาธารณะ</div>
    <a href="<?= e($basePath) ?>index.php" class="ita-nav-link <?= (!$isAdminArea && $activeMenu === 'home') ? 'active' : '' ?>">
      <i data-lucide="layout-dashboard"></i>
      <span>หน้าแรก ITA</span>
    </a>
    <a href="#" class="ita-nav-link" data-ita-open-search="1">
      <i data-lucide="search"></i>
      <span>ค้นหาเอกสาร ITA</span>
    </a>
    <?php if ($manualUrl !== ''): ?>
    <a href="<?= e($manualUrl) ?>" target="_blank" rel="noopener noreferrer" class="ita-nav-link">
      <i data-lucide="book-open-check"></i>
      <span>คู่มือประเมิน ITA</span>
      <i data-lucide="external-link" class="ms-auto" style="width:14px;height:14px;"></i>
    </a>
    <?php endif; ?>
    <a href="<?= e($basePath) ?>manual.php" class="ita-nav-link <?= (!$isAdminArea && $activeMenu === 'manual') ? 'active' : '' ?>">
      <i data-lucide="book-open"></i>
      <span>คู่มือการใช้งานระบบ</span>
    </a>

    <?php if ($isLoggedIn): ?>
      <div class="ita-nav-section-label mt-3">เมนูจัดการข้อมูล</div>
      <a href="<?= e($isAdminArea ? 'index.php' : 'admin/index.php') ?>" class="ita-nav-link <?= ($isAdminArea && $activeMenu === 'admin_ita') ? 'active' : '' ?>">
        <i data-lucide="folder-kanban"></i>
        <span>จัดการข้อมูลและไฟล์ ITA</span>
      </a>

      <?php if (Rbac::can($conn, 'year.manage')): ?>
      <a href="<?= e($isAdminArea ? 'years.php' : 'admin/years.php') ?>" class="ita-nav-link <?= ($isAdminArea && $activeMenu === 'years') ? 'active' : '' ?>">
        <i data-lucide="calendar-range"></i>
        <span>จัดการปีงบประมาณ</span>
      </a>
      <?php endif; ?>

      <?php if (Rbac::can($conn, 'user.manage') || Rbac::can($conn, 'rbac.manage')): ?>
      <a href="<?= e($isAdminArea ? 'users.php' : 'admin/users.php') ?>" class="ita-nav-link <?= ($isAdminArea && $activeMenu === 'users') ? 'active' : '' ?>">
        <i data-lucide="users"></i>
        <span>จัดการผู้ใช้งาน</span>
      </a>
      <?php endif; ?>

      <?php if (Rbac::can($conn, 'master.manage') || Rbac::can($conn, 'user.manage')): ?>
      <a href="<?= e($isAdminArea ? 'master_data.php' : 'admin/master_data.php') ?>" class="ita-nav-link <?= ($isAdminArea && $activeMenu === 'master') ? 'active' : '' ?>">
        <i data-lucide="database"></i>
        <span>ข้อมูลพื้นฐานหน่วยงาน</span>
      </a>
      <?php endif; ?>

      <?php if (Rbac::can($conn, 'user.manage') || Rbac::can($conn, 'rbac.manage')): ?>
      <a href="<?= e($isAdminArea ? 'settings.php' : 'admin/settings.php') ?>" class="ita-nav-link <?= ($isAdminArea && $activeMenu === 'settings') ? 'active' : '' ?>">
        <i data-lucide="sliders-horizontal"></i>
        <span>ตั้งค่าหน่วยงาน</span>
      </a>
      <?php endif; ?>

      <?php if (Rbac::can($conn, 'audit.view')): ?>
      <a href="<?= e($isAdminArea ? 'audit_logs.php' : 'admin/audit_logs.php') ?>" class="ita-nav-link <?= ($isAdminArea && $activeMenu === 'audit') ? 'active' : '' ?>">
        <i data-lucide="history"></i>
        <span>ประวัติการใช้งาน</span>
      </a>
      <?php endif; ?>

      <?php if (Rbac::can($conn, 'waf.view')): ?>
      <a href="<?= e($isAdminArea ? 'detect_monitor.php' : 'admin/detect_monitor.php') ?>" class="ita-nav-link <?= ($isAdminArea && $activeMenu === 'detect') ? 'active' : '' ?>">
        <i data-lucide="shield-check"></i>
        <span>Security</span>
      </a>
      <?php endif; ?>
    <?php else: ?>
      <div class="ita-nav-section-label mt-3">สำหรับเจ้าหน้าที่</div>
      <a href="<?= e($basePath) ?>ita_login.php" class="ita-nav-link <?= $activeMenu === 'login' ? 'active' : '' ?>">
        <i data-lucide="log-in"></i>
        <span>เข้าสู่ระบบเจ้าหน้าที่</span>
      </a>
    <?php endif; ?>

    <?php if ($orgWebsite !== ''): ?>
      <div class="ita-nav-section-label mt-3">ลิงก์หน่วยงาน</div>
      <a href="<?= e($orgWebsite) ?>" target="_blank" rel="noopener noreferrer" class="ita-nav-link">
        <i data-lucide="building-2"></i>
        <span class="text-truncate">เว็บไซต์ <?= e($orgShort) ?></span>
      </a>
    <?php endif; ?>
  </div>

  <div class="ita-sidebar-footer">
    <div class="d-flex align-items-center justify-content-between gap-2">
      <span class="d-inline-flex align-items-center gap-1 fw-semibold text-dark flex-shrink-0">
        <i data-lucide="calendar" style="width:14px;height:14px;"></i>
        <?= e(ThaiDate::short(date('Y-m-d'))) ?>
      </span>
      <span class="text-muted text-truncate"><?= e($orgShort) ?></span>
    </div>
  </div>
</aside>
<div class="ita-sidebar-backdrop" id="itaSidebarBackdrop"></div>

<div class="ita-main-area">
