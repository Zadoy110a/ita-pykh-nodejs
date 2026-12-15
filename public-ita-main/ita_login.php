<?php
declare(strict_types=1);

require_once __DIR__ . '/core/bootstrap.php';

if (Auth::check()) {
    Helpers::redirect('admin/index.php');
}

$orgCfg   = AppConfig::all($conn);
$orgName  = $orgCfg['org_name'];
$orgProv  = $orgCfg['org_province'];
$orgDept  = $orgCfg['org_department'];
$orgLogo  = $orgCfg['org_logo_path'] ?: 'org-logo.svg';
$itaLogo  = $orgCfg['ita_logo_path'] ?: 'ita-logo.svg';
$orgFull  = AppConfig::orgFullTitle($conn);

$pageTitle   = 'เข้าสู่ระบบเจ้าหน้าที่ ITA';
$basePath    = '';
$activeMenu  = 'login';
$isAdminArea = false;

require __DIR__ . '/components/layout_head.php';
require __DIR__ . '/components/layout_sidebar.php';
require __DIR__ . '/components/layout_navbar.php';
?>

<div class="row justify-content-center align-items-center py-3 py-md-4">
  <div class="col-12 col-lg-10 col-xl-9">
    <div class="ita-card overflow-hidden">
      <div class="row g-0">
        
        <div class="col-lg-5 d-flex flex-column justify-content-between p-4 p-md-5 text-white"
             style="background: linear-gradient(145deg, #0f172a 0%, #1e3a8a 48%, #0e7490 100%);">
          <div>
            <div class="d-flex align-items-center gap-2 mb-4">
              <img src="<?= e(AppConfig::assetUrl($orgLogo)) ?>" alt="<?= e($orgName) ?>" width="44" height="44" class="bg-white rounded-sm p-1 object-fit-contain" />
              <div>
                <div class="fw-bold"><?= e($orgName) ?></div>
                <?php if ($orgProv !== ''): ?>
                  <div class="small text-white-50"><?= e($orgProv) ?></div>
                <?php endif; ?>
              </div>
            </div>
            <h2 class="h4 text-white fw-bold mb-2">ระบบจัดการข้อมูล ITA</h2>
            <p class="small text-white-50 mb-4">
              สำหรับเจ้าหน้าที่ผู้รับผิดชอบในการจัดเก็บ ปรับปรุง และเผยแพร่เอกสารหลักฐานประเมินคุณธรรมและความโปร่งใสประจำปีงบประมาณ
            </p>
          </div>

          <div class="text-center my-3">
            <div class="d-inline-block bg-white rounded-sm p-3 p-md-4 shadow-sm border border-white">
              <img src="<?= e(AppConfig::assetUrl($itaLogo)) ?>" alt="ตราสัญลักษณ์ ITA" class="img-fluid" style="max-height:175px;object-fit:contain;" />
            </div>
          </div>

          <div class="small text-white-50 pt-3 border-top border-white border-opacity-25">
            <?= e(($orgDept !== '' ? $orgDept . ' ' : '') . $orgFull) ?>
          </div>
        </div>

        
        <div class="col-lg-7 bg-white p-4 p-md-5 d-flex flex-column justify-content-center">
          <div class="mb-4">
            <h1 class="h4 fw-bold mb-1">เข้าสู่ระบบเจ้าหน้าที่</h1>
            <p class="text-muted small mb-0">กรุณาระบุชื่อผู้ใช้งานและรหัสผ่านของท่านเพื่อเข้าสู่ระบบจัดการข้อมูล</p>
          </div>

          <form action="admin/ita_authen.php" method="post" autocomplete="on" novalidate>
            <?= Csrf::field() ?>

            <div class="mb-3">
              <label for="loginUsername" class="form-label">ชื่อผู้ใช้งาน</label>
              <div class="input-group">
                <span class="input-group-text bg-light"><i data-lucide="user" style="width:17px;height:17px;"></i></span>
                <input type="text" class="form-control" id="loginUsername" name="username" placeholder="ระบุชื่อผู้ใช้งาน" required autofocus />
              </div>
            </div>

            <div class="mb-4">
              <label for="loginPassword" class="form-label">รหัสผ่าน</label>
              <div class="input-group">
                <span class="input-group-text bg-light"><i data-lucide="lock" style="width:17px;height:17px;"></i></span>
                <input type="password" class="form-control" id="loginPassword" name="password" placeholder="ระบุรหัสผ่าน" required />
                <button type="button" class="btn btn-outline-secondary" id="toggleLoginPwd" aria-label="แสดงหรือซ่อนรหัสผ่าน">
                  <i data-lucide="eye" style="width:17px;height:17px;"></i>
                </button>
              </div>
            </div>

            <div class="d-grid gap-2">
              <button type="submit" class="btn btn-primary fw-semibold">
                <i data-lucide="log-in" style="width:18px;height:18px;"></i>
                <span>เข้าสู่ระบบ</span>
              </button>
              <a href="index.php" class="btn btn-light border text-muted">
                <i data-lucide="arrow-left" style="width:16px;height:16px;"></i>
                <span>กลับหน้าหลักเผยแพร่ข้อมูล</span>
              </a>
            </div>
          </form>
        </div>
      </div>
    </div>
  </div>
</div>

<?php
$extraScripts = <<<'HTML'
<script>
document.addEventListener('DOMContentLoaded', function () {
  var btn = document.getElementById('toggleLoginPwd');
  var pwd = document.getElementById('loginPassword');
  if (btn && pwd) {
    btn.addEventListener('click', function () {
      pwd.type = pwd.type === 'password' ? 'text' : 'password';
    });
  }
});
</script>
HTML;
require __DIR__ . '/components/layout_footer.php';
