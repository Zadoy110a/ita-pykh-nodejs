<?php
declare(strict_types=1);

$basePath    = $basePath ?? '';
$isAdminArea = $isAdminArea ?? false;
$isLoggedIn  = Auth::check();
$currentUser = Auth::user();
$orgCfg      = isset($conn) ? AppConfig::all($conn) : AppConfig::defaults();
$orgName     = $orgCfg['org_name'];
$orgLogo     = $orgCfg['org_logo_path'] ?: 'org-logo.svg';
?>
<header class="ita-navbar">
  <div class="container-fluid px-3 px-md-4">
    <div class="d-flex align-items-center justify-content-between gap-2 gap-md-3">
      
      <div class="d-flex align-items-center gap-2 gap-md-3 flex-grow-1" style="min-width:0;">
        <button type="button" class="btn btn-light border rounded-sm px-2" id="itaMenuToggle" aria-label="สลับแถบเมนู">
          <i data-lucide="panel-left" style="width:18px;height:18px;"></i>
        </button>

        <button type="button" class="ita-smart-search-trigger" data-ita-open-search="1" aria-label="ค้นหาเอกสาร ITA">
          <i data-lucide="search" style="width:16px;height:16px;flex-shrink:0;"></i>
          <span class="text-truncate">ค้นหาเอกสาร หัวข้อ หมวด MOIT หรือคำสำคัญ...</span>
          <span class="ita-kbd d-none d-md-inline">Ctrl+K</span>
        </button>
      </div>

      
      <div class="d-flex align-items-center gap-2 flex-shrink-0">
        <div class="ita-live-pill d-none d-xl-inline-flex" id="itaLiveStatusBadge" title="ข้อมูลอัปเดตอัตโนมัติ">
          <span class="ita-live-dot"></span>
          <span>เรียลไทม์</span>
        </div>

        <div class="dropdown">
          <button class="btn btn-light border rounded-sm dropdown-toggle d-flex align-items-center gap-2 px-2 px-md-3" type="button" data-bs-toggle="dropdown" aria-expanded="false">
            <img src="<?= e(AppConfig::assetUrl($orgLogo, $basePath)) ?>" alt="โลโก้" width="24" height="24" class="rounded-sm object-fit-contain bg-white border p-0" />
            <span class="fw-semibold text-dark d-none d-sm-inline" style="font-size:0.86rem;">
              <?= e($isLoggedIn ? ($currentUser['display'] ?: 'เจ้าหน้าที่') : 'ผู้ใช้งานทั่วไป') ?>
            </span>
          </button>

          <ul class="dropdown-menu dropdown-menu-end shadow-sm border rounded-sm mt-2 p-2" style="min-width:225px;">
            <?php if ($isLoggedIn): ?>
              <li class="px-2 py-2 border-bottom mb-1">
                <div class="fw-semibold text-dark small"><?= e($currentUser['fullname'] ?: $currentUser['display']) ?></div>
                <div class="text-muted" style="font-size:0.78rem;"><?= e($currentUser['department'] ?: $orgName) ?></div>
              </li>
              <li>
                <a class="dropdown-item rounded-sm d-flex align-items-center gap-2 py-2" href="<?= e($isAdminArea ? 'index.php' : 'admin/index.php') ?>">
                  <i data-lucide="folder-kanban" style="width:16px;height:16px;"></i>
                  <span>จัดการข้อมูล ITA</span>
                </a>
              </li>
              <li>
                <a class="dropdown-item rounded-sm d-flex align-items-center gap-2 py-2" href="<?= e($basePath) ?>index.php">
                  <i data-lucide="globe" style="width:16px;height:16px;"></i>
                  <span>ดูหน้าเผยแพร่สาธารณะ</span>
                </a>
              </li>
              <li><hr class="dropdown-divider my-1" /></li>
              <li>
                <a class="dropdown-item rounded-sm text-danger d-flex align-items-center gap-2 py-2" href="<?= e($isAdminArea ? 'ita_logout.php' : 'admin/ita_logout.php') ?>">
                  <i data-lucide="log-out" style="width:16px;height:16px;"></i>
                  <span>ออกจากระบบ</span>
                </a>
              </li>
            <?php else: ?>
              <li>
                <a class="dropdown-item rounded-sm d-flex align-items-center gap-2 py-2" href="<?= e($basePath) ?>ita_login.php">
                  <i data-lucide="log-in" style="width:16px;height:16px;"></i>
                  <span>เข้าสู่ระบบเจ้าหน้าที่</span>
                </a>
              </li>
            <?php endif; ?>
          </ul>
        </div>
      </div>
    </div>
  </div>
</header>

<main class="ita-content-wrapper">
  <div class="container-fluid px-0">
