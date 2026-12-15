<?php
declare(strict_types=1);


require_once __DIR__ . '/core/bootstrap.php';


MigrationRunner::run($conn);


$userCount = (int)$conn->query("SELECT COUNT(*) FROM ita_user")->fetchColumn();
if ($userCount > 0) {
    Helpers::redirect('index.php');
}

$errorMsg = '';

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    Csrf::requireValid(false);

    $orgName     = trim((string)($_POST['org_name'] ?? ''));
    $orgShort    = trim((string)($_POST['org_short_name'] ?? ''));
    $orgProvince = trim((string)($_POST['org_province'] ?? ''));
    $orgDept     = trim((string)($_POST['org_department'] ?? ''));
    $orgWebsite  = Helpers::sanitizeUrl((string)($_POST['org_website'] ?? ''));
    $firstYearTh = trim((string)($_POST['first_year_th'] ?? (string)ThaiDate::currentFiscalYearBe()));

    $adminUser   = trim((string)($_POST['admin_username'] ?? ''));
    $adminPass   = (string)($_POST['admin_password'] ?? '');
    $adminName   = trim((string)($_POST['admin_fullname'] ?? ''));

    if ($orgName === '' || $adminUser === '' || strlen($adminPass) < 8) {
        $errorMsg = 'กรุณากรอกชื่อหน่วยงาน ชื่อผู้ใช้งาน และรหัสผ่านอย่างน้อย 8 ตัวอักษร';
    } else {
        $conn->beginTransaction();
        try {
            
            $settings = [
                'org_name'           => $orgName,
                'org_short_name'     => $orgShort !== '' ? $orgShort : $orgName,
                'org_province'       => $orgProvince,
                'org_department'     => $orgDept,
                'org_website'        => $orgWebsite,
                'site_title'         => 'การประเมินคุณธรรมและความโปร่งใสในการดำเนินงาน',
                'site_subtitle'      => 'ศูนย์รวมเอกสารหลักฐานและข้อมูลเปิดเผยสาธารณะตามตัวชี้วัด MOIT ประจำปีงบประมาณ',
            ];

            $logoUp = AppConfig::uploadBrandingImage($_FILES['org_logo_file'] ?? null, 'org_logo');
            if ($logoUp['uploaded']) {
                $settings['org_logo_path'] = $logoUp['path'];
            }
            AppConfig::saveMany($conn, $settings);

            
            if (ctype_digit($firstYearTh)) {
                $yrAd = (string)((int)$firstYearTh - 543);
                $chkY = $conn->prepare("SELECT COUNT(*) FROM ita_years WHERE year_th = :y");
                $chkY->execute([':y' => $firstYearTh]);
                if ((int)$chkY->fetchColumn() === 0) {
                    $insY = $conn->prepare(
                        "INSERT INTO ita_years (year, year_th, date_start, date_end, status, is_default)
                         VALUES (:y, :yth, :ds, :de, 'Y', 1)"
                    );
                    $insY->execute([
                        ':y'   => $yrAd,
                        ':yth' => $firstYearTh,
                        ':ds'  => ((int)$yrAd - 1) . '-10-01',
                        ':de'  => $yrAd . '-09-30',
                    ]);
                }
            }

            
            $insU = $conn->prepare(
                "INSERT INTO ita_user (username, password, fullname, display, role, role_id, department, status)
                 VALUES (:u, :p, :fn, :disp, '1', 1, :dep, 'Y')"
            );
            $insU->execute([
                ':u'    => $adminUser,
                ':p'    => password_hash($adminPass, PASSWORD_DEFAULT),
                ':fn'   => $adminName !== '' ? $adminName : $adminUser,
                ':disp' => $adminName !== '' ? $adminName : $adminUser,
                ':dep'  => $orgDept !== '' ? $orgDept : $orgName,
            ]);

            $conn->commit();
            Helpers::setFlash('success', 'ตั้งค่าหน่วยงานและสร้างบัญชีผู้ดูแลระบบเรียบร้อยแล้ว กรุณาเข้าสู่ระบบ');
            Helpers::redirect('ita_login.php');
        } catch (Throwable $e) {
            $conn->rollBack();
            $errorMsg = 'ไม่สามารถบันทึกการตั้งค่าเริ่มต้นได้ กรุณาลองใหม่อีกครั้ง';
        }
    }
}

$pageTitle = 'ตั้งค่าเริ่มต้นระบบ ITA';
$basePath  = '';
?>
<!DOCTYPE html>
<html lang="th" data-bs-theme="light">
<head>
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1.0" />
  <title><?= e($pageTitle) ?></title>
  <link href="https://fonts.googleapis.com/css2?family=Google+Sans:wght@400;500;600;700&family=Noto+Sans+Thai:wght@400;500;600;700&display=swap" rel="stylesheet" />
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.9/dist/css/bootstrap.min.css" rel="stylesheet" onerror="this.onerror=null;this.href='assets/css/bootstrap.min.css';" />
  <link rel="stylesheet" href="styles/formal-color-pattern.css?v=<?= e(ITA_APP_VERSION) ?>.7" />
</head>
<body class="bg-light py-4 py-md-5">
<div class="container" style="max-width:760px;">
  <div class="ita-card">
    <div class="ita-card-header bg-white">
      <div>
        <h1 class="h4 fw-bold mb-1">ตั้งค่าเริ่มต้นระบบ ITA สำหรับหน่วยงาน</h1>
        <div class="small text-muted">กำหนดข้อมูลหน่วยบริการและสร้างบัญชีผู้ดูแลระบบคนแรก (หน้านี้จะปิดอัตโนมัติหลังตั้งค่าเสร็จ)</div>
      </div>
    </div>
    <div class="ita-card-body">
      <?php if ($errorMsg !== ''): ?>
        <div class="alert alert-danger rounded-sm"><?= e($errorMsg) ?></div>
      <?php endif; ?>

      <form method="post" action="setup.php" enctype="multipart/form-data">
        <?= Csrf::field() ?>
        <h2 class="h6 fw-bold text-primary mb-3">1. ข้อมูลหน่วยงาน / หน่วยบริการ</h2>
        <div class="row g-3 mb-4">
          <div class="col-12 col-md-6">
            <label class="form-label">ชื่อหน่วยงาน <span class="text-danger">*</span></label>
            <input type="text" name="org_name" class="form-control" placeholder="เช่น โรงพยาบาลตัวอย่าง" required />
          </div>
          <div class="col-12 col-md-6">
            <label class="form-label">ชื่อย่อ</label>
            <input type="text" name="org_short_name" class="form-control" placeholder="เช่น รพ.ตัวอย่าง" />
          </div>
          <div class="col-12 col-md-6">
            <label class="form-label">จังหวัด</label>
            <input type="text" name="org_province" class="form-control" placeholder="เช่น จังหวัด..." />
          </div>
          <div class="col-12 col-md-6">
            <label class="form-label">กลุ่มงานผู้ดูแลระบบ</label>
            <input type="text" name="org_department" class="form-control" placeholder="เช่น กลุ่มงานสุขภาพดิจิทัล" />
          </div>
          <div class="col-12 col-md-6">
            <label class="form-label">เว็บไซต์หน่วยงาน (URL)</label>
            <input type="url" name="org_website" class="form-control" placeholder="https://..." />
          </div>
          <div class="col-12 col-md-6">
            <label class="form-label">ปีงบประมาณเริ่มต้น (พ.ศ.)</label>
            <input type="number" name="first_year_th" class="form-control" value="<?= e((string)ThaiDate::currentFiscalYearBe()) ?>" min="2560" max="2650" required />
          </div>
          <div class="col-12">
            <label class="form-label">โลโก้หน่วยงาน (PNG / JPG / WEBP)</label>
            <input type="file" name="org_logo_file" class="form-control" accept=".png,.jpg,.jpeg,.webp" />
          </div>
        </div>

        <h2 class="h6 fw-bold text-primary mb-3">2. สร้างบัญชีผู้ดูแลระบบคนแรก</h2>
        <div class="row g-3 mb-4">
          <div class="col-12 col-md-4">
            <label class="form-label">ชื่อผู้ใช้งาน <span class="text-danger">*</span></label>
            <input type="text" name="admin_username" class="form-control" required />
          </div>
          <div class="col-12 col-md-4">
            <label class="form-label">รหัสผ่าน (อย่างน้อย 8 ตัวอักษร) <span class="text-danger">*</span></label>
            <input type="password" name="admin_password" class="form-control" minlength="8" required />
          </div>
          <div class="col-12 col-md-4">
            <label class="form-label">ชื่อแสดงผล</label>
            <input type="text" name="admin_fullname" class="form-control" placeholder="เช่น ผู้ดูแลระบบ ITA" />
          </div>
        </div>

        <button type="submit" class="btn btn-primary w-100 fw-semibold">บันทึกและเริ่มใช้งานระบบ ITA</button>
      </form>
    </div>
  </div>
  <div class="mt-4 pt-3 border-top">
    <?= LicenseGuard::renderFooterCredit() ?>
  </div>
</div>
</body>
</html>

