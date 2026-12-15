<?php
declare(strict_types=1);

require_once __DIR__ . '/ita_empty_session.php';
if (!Rbac::can($conn, 'user.manage') && !Rbac::can($conn, 'rbac.manage')) {
    Rbac::requirePermission($conn, 'user.manage');
}

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    Csrf::requireValid(false);

    $pairs = [
        'org_name'           => trim((string)($_POST['org_name'] ?? '')),
        'org_short_name'     => trim((string)($_POST['org_short_name'] ?? '')),
        'org_province'       => trim((string)($_POST['org_province'] ?? '')),
        'org_department'     => trim((string)($_POST['org_department'] ?? '')),
        'org_website'        => Helpers::sanitizeUrl((string)($_POST['org_website'] ?? '')),
        'site_title'         => trim((string)($_POST['site_title'] ?? '')),
        'site_subtitle'      => trim((string)($_POST['site_subtitle'] ?? '')),
        'default_manual_url' => Helpers::sanitizeUrl((string)($_POST['default_manual_url'] ?? '')),
    ];

    if ($pairs['org_name'] === '') {
        Helpers::setFlash('error', 'กรุณาระบุชื่อหน่วยงาน');
        Helpers::redirect('settings.php');
    }

    
    $orgLogoUp = AppConfig::uploadBrandingImage($_FILES['org_logo_file'] ?? null, 'org_logo');
    if (!empty($orgLogoUp['error'])) {
        Helpers::setFlash('error', 'โลโก้หน่วยงาน: ' . $orgLogoUp['error']);
        Helpers::redirect('settings.php');
    }
    if ($orgLogoUp['uploaded']) {
        $pairs['org_logo_path'] = $orgLogoUp['path'];
    }

    
    $itaLogoUp = AppConfig::uploadBrandingImage($_FILES['ita_logo_file'] ?? null, 'ita_logo');
    if (!empty($itaLogoUp['error'])) {
        Helpers::setFlash('error', 'ตราสัญลักษณ์ ITA: ' . $itaLogoUp['error']);
        Helpers::redirect('settings.php');
    }
    if ($itaLogoUp['uploaded']) {
        $pairs['ita_logo_path'] = $itaLogoUp['path'];
    }

    AppConfig::saveMany($conn, $pairs, (int)$_SESSION['id']);
    AuditLogger::log($conn, 'UPDATE_SETTINGS', 'settings', null, 'ปรับปรุงข้อมูลการตั้งค่าหน่วยงาน', null, [
        'org_name' => $pairs['org_name'], 'org_province' => $pairs['org_province'],
    ]);

    Helpers::setFlash('success', 'บันทึกการตั้งค่าหน่วยงานเรียบร้อยแล้ว');
    Helpers::redirect('settings.php');
}

$cfg = AppConfig::all($conn);


$uploadDir   = FileUploader::uploadDir();
$totalBytes  = 0;
$actualFiles = 0;
if (is_dir($uploadDir)) {
    foreach (scandir($uploadDir) as $f) {
        if ($f === '.' || $f === '..' || $f === 'index.html' || $f === '.htaccess') {
            continue;
        }
        $fp = $uploadDir . DIRECTORY_SEPARATOR . $f;
        if (is_file($fp)) {
            $actualFiles++;
            $sz = filesize($fp);
            if ($sz !== false) {
                $totalBytes += $sz;
            }
        }
    }
}
$dbFileCount = (int)$conn->query("SELECT COUNT(*) FROM ita WHERE filetype IS NOT NULL AND filetype <> ''")->fetchColumn();

$pageTitle   = 'ตั้งค่าหน่วยงาน';
$basePath    = '../';
$activeMenu  = 'settings';
$isAdminArea = true;

require dirname(__DIR__) . '/components/layout_head.php';
require dirname(__DIR__) . '/components/layout_sidebar.php';
require dirname(__DIR__) . '/components/layout_navbar.php';
?>

<div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-4">
  <div>
    <h1 class="h4 fw-bold mb-1">ตั้งค่าข้อมูลหน่วยงานและอัตลักษณ์</h1>
    <div class="small text-muted">ปรับเปลี่ยนข้อมูลหน่วยงานทั้งระบบ</div>
  </div>
  <a href="../index.php" target="_blank" class="btn btn-outline-primary">
    <i data-lucide="globe" style="width:16px;height:16px;"></i> ดูหน้าเผยแพร่สาธารณะ
  </a>
</div>


<div class="row g-3 mb-4">
  <div class="col-12 col-md-4">
    <div class="ita-stat-card">
      <div>
        <div class="ita-stat-label">ไฟล์เอกสารบนเซิร์ฟเวอร์จริง</div>
        <div class="ita-stat-value"><?= number_format($actualFiles) ?> ไฟล์</div>
        <div class="small text-muted mt-1">อ้างอิงในฐานข้อมูล <?= number_format($dbFileCount) ?> รายการ</div>
      </div>
      <div class="ita-stat-icon primary"><i data-lucide="files" style="width:22px;height:22px;"></i></div>
    </div>
  </div>
  <div class="col-12 col-md-4">
    <div class="ita-stat-card">
      <div>
        <div class="ita-stat-label">พื้นที่จัดเก็บไฟล์ทั้งหมด</div>
        <div class="ita-stat-value"><?= e(Helpers::formatBytes($totalBytes)) ?></div>
        <div class="small text-muted mt-1">คำนวณจากไฟล์จริงในคลังเอกสาร</div>
      </div>
      <div class="ita-stat-icon navy"><i data-lucide="hard-drive" style="width:22px;height:22px;"></i></div>
    </div>
  </div>
  <div class="col-12 col-md-4">
    <div class="ita-stat-card">
      <div>
        <div class="ita-stat-label">สถานะระบบพร้อมใช้งาน</div>
        <div class="ita-stat-value text-success fs-4">ปกติ</div>
        <div class="small text-muted mt-1">อัปเดตล่าสุด <?= e(ThaiDate::now()) ?></div>
      </div>
      <div class="ita-stat-icon success"><i data-lucide="check-circle-2" style="width:22px;height:22px;"></i></div>
    </div>
  </div>
</div>

<div class="ita-card">
  <form method="post" action="settings.php" enctype="multipart/form-data">
    <?= Csrf::field() ?>
    <div class="ita-card-header">
      <h2 class="h6 mb-0 fw-bold d-flex align-items-center gap-2">
        <i data-lucide="building-2" class="text-primary" style="width:18px;height:18px;"></i>
        ข้อมูลหน่วยบริการ / หน่วยงาน
      </h2>
      <button type="submit" class="btn btn-primary btn-sm">
        <i data-lucide="save" style="width:15px;height:15px;"></i> บันทึกการตั้งค่า
      </button>
    </div>

    <div class="ita-card-body">
      <div class="row g-3">
        <div class="col-12 col-md-6">
          <label class="form-label" for="orgName">ชื่อหน่วยงาน / หน่วยบริการ <span class="text-danger">*</span></label>
          <input type="text" class="form-control" id="orgName" name="org_name" value="<?= e($cfg['org_name']) ?>" required />
        </div>
        <div class="col-12 col-md-3">
          <label class="form-label" for="orgShort">ชื่อย่อ (แสดงที่แถบเมนู)</label>
          <input type="text" class="form-control" id="orgShort" name="org_short_name" value="<?= e($cfg['org_short_name']) ?>" />
        </div>
        <div class="col-12 col-md-3">
          <label class="form-label" for="orgProvince">จังหวัด</label>
          <input type="text" class="form-control" id="orgProvince" name="org_province" value="<?= e($cfg['org_province']) ?>" placeholder="เช่น จังหวัดกาฬสินธุ์" />
        </div>

        <div class="col-12 col-md-6">
          <label class="form-label" for="orgDept">กลุ่มงาน / ฝ่ายผู้ดูแลระบบ</label>
          <input type="text" class="form-control" id="orgDept" name="org_department" value="<?= e($cfg['org_department']) ?>" />
        </div>
        <div class="col-12 col-md-6">
          <label class="form-label" for="orgWeb">เว็บไซต์หลักของหน่วยงาน (URL)</label>
          <input type="url" class="form-control" id="orgWeb" name="org_website" value="<?= e($cfg['org_website']) ?>" placeholder="https://..." />
        </div>

        <div class="col-12 col-md-6">
          <label class="form-label" for="siteTitle">ข้อความหัวข้อหลักหน้าแรก</label>
          <input type="text" class="form-control" id="siteTitle" name="site_title" value="<?= e($cfg['site_title']) ?>" />
        </div>
        <div class="col-12 col-md-6">
          <label class="form-label" for="defaultManual">ลิงก์คู่มือประเมิน ITA ค่าเริ่มต้น (URL)</label>
          <input type="url" class="form-control" id="defaultManual" name="default_manual_url" value="<?= e($cfg['default_manual_url']) ?>" placeholder="https://..." />
        </div>

        <div class="col-12">
          <label class="form-label" for="siteSubtitle">คำอธิบายย่อยใต้หัวข้อหน้าแรก</label>
          <input type="text" class="form-control" id="siteSubtitle" name="site_subtitle" value="<?= e($cfg['site_subtitle']) ?>" />
        </div>

        <div class="col-12"><hr class="my-1" /></div>

        
        <div class="col-12 col-md-6">
          <label class="form-label">โลโก้หน่วยงาน (PNG / JPG / WEBP ไม่เกิน 5 MB)</label>
          <div class="d-flex align-items-center gap-3 p-3 border rounded-sm bg-light mb-2">
            <img src="../<?= e($cfg['org_logo_path']) ?>" alt="โลโก้หน่วยงานปัจจุบัน" class="bg-white border rounded-sm p-1 object-fit-contain" style="width:64px;height:64px;" />
            <div class="flex-grow-1">
              <input type="file" name="org_logo_file" class="form-control form-control-sm" accept=".png,.jpg,.jpeg,.webp" />
              <div class="small text-muted mt-1">เว้นว่างไว้หากต้องการใช้โลโก้ปัจจุบัน</div>
            </div>
          </div>
        </div>

        <div class="col-12 col-md-6">
          <label class="form-label">ตราสัญลักษณ์ ITA (PNG / JPG / WEBP ไม่เกิน 5 MB)</label>
          <div class="d-flex align-items-center gap-3 p-3 border rounded-sm bg-light mb-2">
            <img src="../<?= e($cfg['ita_logo_path']) ?>" alt="ตราสัญลักษณ์ ITA ปัจจุบัน" class="bg-white border rounded-sm p-1 object-fit-contain" style="width:64px;height:64px;" />
            <div class="flex-grow-1">
              <input type="file" name="ita_logo_file" class="form-control form-control-sm" accept=".png,.jpg,.jpeg,.webp" />
              <div class="small text-muted mt-1">แสดงบริเวณส่วนหัวหน้าแรกและหน้าเข้าสู่ระบบ</div>
            </div>
          </div>
        </div>

        <div class="col-12 pt-2">
          <button type="submit" class="btn btn-primary">
            <i data-lucide="save" style="width:16px;height:16px;"></i> บันทึกการตั้งค่าทั้งหมด
          </button>
        </div>
      </div>
    </div>
  </form>
</div>

<?php require dirname(__DIR__) . '/components/layout_footer.php';

