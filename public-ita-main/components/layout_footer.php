<?php
declare(strict_types=1);

$basePath    = $basePath ?? '';
$activeMenu  = $activeMenu ?? '';
$isAdminArea = $isAdminArea ?? false;
$isLoggedIn  = Auth::check();
$orgCfg      = isset($conn) ? AppConfig::all($conn) : AppConfig::defaults();
$orgFull     = isset($conn) ? AppConfig::orgFullTitle($conn) : 'หน่วยงาน';
require_once __DIR__ . '/smart_search_modal.php';
?>
  </div>
</main>

<footer class="ita-footer">
  <div class="container-fluid px-0">
    <div class="row align-items-center gy-3">
      <div class="col-12 col-lg-7">
        <?= LicenseGuard::renderFooterCredit() ?>
      </div>
      <div class="col-12 col-lg-5 text-lg-end">
        <div class="small text-muted">
          ระบบประเมินคุณธรรมและความโปร่งใสในการดำเนินงาน (ITA)
        </div>
        <div class="small text-muted mt-1">
          &copy; <?= e((string)((int)date('Y') + 543)) ?> <?= e($orgFull) ?>
        </div>
      </div>
    </div>
  </div>
</footer>

<nav class="ita-mobile-bottom-nav d-lg-none" aria-label="เมนูหลักมือถือ">
  <a href="<?= e($basePath) ?>index.php" class="ita-mobile-nav-item <?= (!$isAdminArea && $activeMenu === 'home') ? 'active' : '' ?>">
    <i data-lucide="layout-dashboard"></i>
    <span>หน้าแรก</span>
  </a>
  <?php if ($isLoggedIn): ?>
    <a href="<?= e($isAdminArea ? 'index.php' : 'admin/index.php') ?>" class="ita-mobile-nav-item <?= ($isAdminArea && $activeMenu === 'admin_ita') ? 'active' : '' ?>">
      <i data-lucide="folder-kanban"></i>
      <span>จัดการ ITA</span>
    </a>
  <?php endif; ?>
  <button type="button" class="ita-mobile-nav-item" data-ita-open-search="1">
    <i data-lucide="search"></i>
    <span>ค้นหา</span>
  </button>
  <a href="<?= e($basePath) ?>manual.php" class="ita-mobile-nav-item <?= (!$isAdminArea && $activeMenu === 'manual') ? 'active' : '' ?>">
    <i data-lucide="book-open"></i>
    <span>คู่มือ</span>
  </a>
  <?php if (!$isLoggedIn): ?>
    <a href="<?= e($basePath) ?>ita_login.php" class="ita-mobile-nav-item <?= $activeMenu === 'login' ? 'active' : '' ?>">
      <i data-lucide="log-in"></i>
      <span>เข้าสู่ระบบ</span>
    </a>
  <?php endif; ?>
  <button type="button" class="ita-mobile-nav-item" data-ita-open-drawer="1" aria-label="เปิดเมนูทั้งหมด">
    <i data-lucide="menu"></i>
    <span>เมนู</span>
  </button>
</nav>

</div>
</div>


<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.9/dist/js/bootstrap.bundle.min.js" crossorigin="anonymous" onerror="var s=document.createElement('script');s.src='<?= e($basePath) ?>assets/js/bootstrap.bundle.min.js';document.head.appendChild(s);"></script>


<script src="https://cdn.jsdelivr.net/npm/lucide@latest/dist/umd/lucide.min.js"></script>


<script src="https://cdn.jsdelivr.net/npm/chart.js@4.6.2/dist/chart.umd.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/chartjs-plugin-datalabels@2.2.0/dist/chartjs-plugin-datalabels.min.js"></script>


<script src="https://cdn.jsdelivr.net/npm/sweetalert2@11.26.26/dist/sweetalert2.all.min.js"></script>


<script src="https://cdn.jsdelivr.net/npm/tom-select@2.7.0/dist/js/tom-select.complete.min.js"></script>


<script src="<?= e($basePath) ?>assets/js/ita-app.js?v=<?= e(ITA_APP_VERSION) ?>.7"></script>

<?php if (!empty($flashMsg)): ?>
<script>
  document.addEventListener('DOMContentLoaded', function () {
    if (window.ITAApp && typeof window.ITAApp.toast === 'function') {
      window.ITAApp.toast(<?= json_encode($flashMsg['type'], JSON_UNESCAPED_UNICODE) ?>, <?= json_encode($flashMsg['message'], JSON_UNESCAPED_UNICODE) ?>);
    }
  });
</script>
<?php endif; ?>

<?php if (!empty($extraScripts)): ?>
  <?= $extraScripts ?>
<?php endif; ?>
</body>
</html>
