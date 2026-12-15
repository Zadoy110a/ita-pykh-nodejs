<?php
declare(strict_types=1);

require_once __DIR__ . '/core/bootstrap.php';

$orgCfg      = AppConfig::all($conn);
$orgName     = $orgCfg['org_name'];
$orgShort    = $orgCfg['org_short_name'] ?: $orgName;
$orgFull     = AppConfig::orgFullTitle($conn);
$itaLogo     = $orgCfg['ita_logo_path'] ?: 'ita-logo.svg';
$defaultYear = Helpers::getDefaultFiscalYear($conn);
$manualUrl   = Helpers::getManualUrlForYear($conn, $defaultYear);

$isLoggedIn  = Auth::check();
$currentUser = Auth::user();
$roleLabel   = 'ผู้ใช้งานทั่วไป';

if ($isLoggedIn) {
    $roleCode = (string)($currentUser['role'] ?? '');
    $roleId   = (int)($currentUser['role_id'] ?? 0);
    if ($roleId > 0) {
        $stmtRole = $conn->prepare("SELECT name_th FROM ita_roles WHERE id = :id LIMIT 1");
        $stmtRole->execute([':id' => $roleId]);
        $foundRole = $stmtRole->fetchColumn();
        if (is_string($foundRole) && $foundRole !== '') {
            $roleLabel = $foundRole;
        }
    } elseif ($roleCode !== '') {
        $stmtRole = $conn->prepare("SELECT name_th FROM ita_roles WHERE code = :code LIMIT 1");
        $stmtRole->execute([':code' => $roleCode]);
        $foundRole = $stmtRole->fetchColumn();
        if (is_string($foundRole) && $foundRole !== '') {
            $roleLabel = $foundRole;
        }
    }
}

$canKpiManage    = $isLoggedIn && Rbac::can($conn, 'kpi.manage');
$canMoitManage   = $isLoggedIn && Rbac::can($conn, 'moit.manage');
$canItaUpload    = $isLoggedIn && (Rbac::can($conn, 'ita.upload') || Rbac::can($conn, 'ita.edit'));
$canItaDelete    = $isLoggedIn && Rbac::can($conn, 'ita.delete');
$canYearManage   = $isLoggedIn && Rbac::can($conn, 'year.manage');
$canUserManage   = $isLoggedIn && (Rbac::can($conn, 'user.manage') || Rbac::can($conn, 'rbac.manage'));
$canMasterManage = $isLoggedIn && (Rbac::can($conn, 'master.manage') || Rbac::can($conn, 'user.manage'));
$canSettings     = $isLoggedIn && (Rbac::can($conn, 'user.manage') || Rbac::can($conn, 'rbac.manage'));
$canAuditView    = $isLoggedIn && Rbac::can($conn, 'audit.view');
$canSecurityView = $isLoggedIn && Rbac::can($conn, 'waf.view');

$tocItems = [
    ['id' => 'sec-public', 'icon' => 'layout-dashboard', 'label' => 'หน้าแรก ITA และการค้นหา'],
];
if (!$isLoggedIn) {
    $tocItems[] = ['id' => 'sec-login', 'icon' => 'log-in', 'label' => 'เข้าสู่ระบบเจ้าหน้าที่'];
}
if ($isLoggedIn) {
    $tocItems[] = ['id' => 'sec-admin-ita', 'icon' => 'folder-kanban', 'label' => 'จัดการข้อมูลและไฟล์ ITA'];
}
if ($canYearManage) {
    $tocItems[] = ['id' => 'sec-years', 'icon' => 'calendar-range', 'label' => 'จัดการปีงบประมาณ'];
}
if ($canUserManage) {
    $tocItems[] = ['id' => 'sec-users', 'icon' => 'users', 'label' => 'จัดการผู้ใช้งาน'];
}
if ($canMasterManage) {
    $tocItems[] = ['id' => 'sec-master', 'icon' => 'database', 'label' => 'ข้อมูลพื้นฐานหน่วยงาน'];
}
if ($canSettings) {
    $tocItems[] = ['id' => 'sec-settings', 'icon' => 'sliders-horizontal', 'label' => 'ตั้งค่าหน่วยงาน'];
}
if ($canAuditView) {
    $tocItems[] = ['id' => 'sec-audit', 'icon' => 'history', 'label' => 'ประวัติการใช้งาน'];
}
if ($canSecurityView) {
    $tocItems[] = ['id' => 'sec-security', 'icon' => 'shield-check', 'label' => 'Security'];
}
$tocItems[] = ['id' => 'sec-faq', 'icon' => 'help-circle', 'label' => 'คำถามที่พบบ่อย'];

$pageTitle   = 'คู่มือการใช้งานระบบ';
$basePath    = '';
$activeMenu  = 'manual';
$isAdminArea = false;

require __DIR__ . '/components/layout_head.php';
require __DIR__ . '/components/layout_sidebar.php';
require __DIR__ . '/components/layout_navbar.php';
?>

<div class="ita-hero-banner mb-4">
  <div class="row align-items-center gy-3">
    <div class="col-12 col-xl-8">
      <div class="d-flex flex-column flex-sm-row align-items-start align-items-sm-stretch gap-3">
        <div class="ita-hero-logo-box">
          <img src="<?= e(AppConfig::assetUrl($itaLogo)) ?>" alt="ตราสัญลักษณ์ ITA" />
        </div>
        <div class="d-flex flex-column justify-content-between py-1">
          <div class="ita-badge-group mb-2">
            <span class="badge bg-white text-dark fw-semibold">
              <i data-lucide="book-open" style="width:14px;height:14px;" class="text-primary"></i>
              คู่มือการใช้งานระบบ
            </span>
            <span class="badge bg-white bg-opacity-25 text-white border border-white border-opacity-25">
              <i data-lucide="user-check" style="width:14px;height:14px;"></i>
              สิทธิ์ปัจจุบัน: <?= e($roleLabel) ?>
            </span>
          </div>
          <div>
            <h1 class="h4 text-white fw-bold mb-1">คู่มือการใช้งานระบบ ITA <?= e($orgShort) ?></h1>
            <p class="small text-white-50 mb-0">
              คำแนะนำการใช้งานทีละขั้นตอน ครอบคลุมทุกเมนูตามสิทธิ์การใช้งานของคุณ พร้อมลิงก์เข้าสู่หน้างานจริงได้ทันที
            </p>
          </div>
        </div>
      </div>
    </div>
    <div class="col-12 col-xl-4 text-xl-end">
      <div class="ita-action-group justify-content-xl-end">
        <a href="index.php" class="btn bg-white text-primary fw-semibold">
          <i data-lucide="layout-dashboard" style="width:16px;height:16px;"></i>
          <span>หน้าแรก ITA</span>
        </a>
        <?php if ($isLoggedIn): ?>
          <a href="admin/index.php" class="btn btn-outline-light">
            <i data-lucide="folder-kanban" style="width:16px;height:16px;"></i>
            <span>จัดการข้อมูลและไฟล์ ITA</span>
          </a>
        <?php else: ?>
          <a href="ita_login.php" class="btn btn-outline-light">
            <i data-lucide="log-in" style="width:16px;height:16px;"></i>
            <span>เข้าสู่ระบบเจ้าหน้าที่</span>
          </a>
        <?php endif; ?>
      </div>
    </div>
  </div>
</div>

<div class="ita-card mb-4">
  <div class="ita-card-body">
    <div class="row g-3 align-items-center">
      <div class="col-12 col-lg-5">
        <label for="manualSearchInput" class="form-label mb-1">ค้นหาหัวข้อในคู่มือ</label>
        <div class="input-group">
          <span class="input-group-text bg-light"><i data-lucide="search" style="width:16px;height:16px;"></i></span>
          <input type="text" id="manualSearchInput" class="form-control" placeholder="พิมพ์คำที่ต้องการค้นหา เช่น อัปโหลด, ปีงบประมาณ, ผู้ใช้งาน..." autocomplete="off" />
          <button type="button" id="manualSearchClear" class="btn btn-light border d-none" aria-label="ล้างคำค้นหา">
            <i data-lucide="x" style="width:15px;height:15px;"></i>
          </button>
        </div>
      </div>
      <div class="col-12 col-lg-7">
        <div class="small fw-semibold text-muted mb-2">ทางลัดเลือกหมวดคู่มือตามสิทธิ์ของคุณ (<?= count($tocItems) ?> หมวด)</div>
        <div class="d-flex flex-wrap gap-2">
          <?php foreach ($tocItems as $item): ?>
            <a href="#<?= e($item['id']) ?>" class="btn btn-sm btn-soft-primary">
              <i data-lucide="<?= e($item['icon']) ?>" style="width:14px;height:14px;"></i>
              <?= e($item['label']) ?>
            </a>
          <?php endforeach; ?>
        </div>
      </div>
    </div>
  </div>
</div>

<div id="manualEmptyNotice" class="ita-card mb-4 d-none">
  <div class="ita-card-body text-center py-4">
    <i data-lucide="search-x" class="text-muted mb-2" style="width:32px;height:32px;"></i>
    <div class="fw-semibold text-dark">ไม่พบหัวข้อคู่มือที่ตรงกับคำค้นหา</div>
    <div class="small text-muted">กรุณาลองใช้คำค้นหาอื่น หรือล้างคำค้นหาเพื่อแสดงคู่มือทั้งหมด</div>
  </div>
</div>

<div class="d-flex flex-column gap-4" id="manualSectionsContainer">

  <section id="sec-public" class="ita-card ita-manual-section" data-keywords="หน้าแรก ดูข้อมูล ค้นหา ดาวน์โหลด ลิงก์ ปีงบประมาณ moit kpi คู่มือประเมิน เอกสาร สาธารณะ">
    <div class="ita-card-header">
      <div class="d-flex align-items-center gap-2">
        <span class="ita-stat-icon primary" style="width:36px;height:36px;">
          <i data-lucide="layout-dashboard" style="width:18px;height:18px;"></i>
        </span>
        <div>
          <h2 class="h6 fw-bold mb-0">1. การใช้งานหน้าแรก ITA และการค้นหาเอกสาร</h2>
          <div class="small text-muted">สำหรับผู้ใช้งานทั่วไปและเจ้าหน้าที่ทุกท่านในการเข้าดูข้อมูลเปิดเผยสาธารณะ</div>
        </div>
      </div>
      <div class="d-flex flex-wrap gap-2">
        <a href="index.php" class="btn btn-sm btn-primary">
          <i data-lucide="external-link" style="width:14px;height:14px;"></i> ไปหน้าแรก ITA
        </a>
        <button type="button" class="btn btn-sm btn-outline-primary" data-ita-open-search="1">
          <i data-lucide="search" style="width:14px;height:14px;"></i> เปิดค้นหาเอกสาร
        </button>
      </div>
    </div>
    <div class="ita-card-body">
      <div class="row g-3">
        <div class="col-12 col-md-6">
          <div class="p-3 rounded-sm border bg-light h-100">
            <div class="fw-semibold text-dark mb-2 d-flex align-items-center gap-2">
              <span class="badge badge-soft-primary">ขั้นตอนที่ 1</span> เลือกปีงบประมาณและดูภาพรวม
            </div>
            <ul class="small text-body mb-0 ps-3 d-flex flex-column gap-1">
              <li>เปิดเมนู <strong>หน้าแรก ITA</strong> ระบบจะแสดงข้อมูลของปีงบประมาณปัจจุบันให้อัตโนมัติ</li>
              <li>ดูสรุปจำนวน <strong>ตัวชี้วัดหลัก (KPI)</strong>, <strong>หมวดหมู่ MOIT</strong>, <strong>ไฟล์เอกสารหลักฐาน</strong> และ <strong>ลิงก์เผยแพร่ / ดาวน์โหลด</strong> ได้จากแถบการ์ดด้านบน</li>
              <li>หากต้องการดูข้อมูลย้อนหลัง ให้เลือกปีงบประมาณจากช่องเลือกปีในส่วนสารบัญเอกสาร</li>
            </ul>
          </div>
        </div>
        <div class="col-12 col-md-6">
          <div class="p-3 rounded-sm border bg-light h-100">
            <div class="fw-semibold text-dark mb-2 d-flex align-items-center gap-2">
              <span class="badge badge-soft-primary">ขั้นตอนที่ 2</span> ใช้ทางลัดหมวด MOIT และเปิดเอกสาร
            </div>
            <ul class="small text-body mb-0 ps-3 d-flex flex-column gap-1">
              <li>คลิกปุ่มหมวดในกล่อง <strong>ทางลัดตรวจสอบความครบถ้วนรายหมวด MOIT</strong> เพื่อเลื่อนไปยังหมวดที่ต้องการทันที</li>
              <li>ปุ่มสีเขียวหมายถึง <strong>มีเอกสารเผยแพร่แล้ว</strong> ส่วนปุ่มสีเทาหมายถึง <strong>อยู่ระหว่างดำเนินการ</strong></li>
              <li>คลิกที่ชื่อเอกสารเพื่อเปิดดูหรือดาวน์โหลดไฟล์แนบ หรือคลิกปุ่มลิงก์เพื่อเปิดเอกสารเผยแพร่ภายนอก และสามารถกดปุ่มคัดลอกลิงก์เพื่อส่งต่อได้</li>
            </ul>
          </div>
        </div>
        <div class="col-12 col-md-6">
          <div class="p-3 rounded-sm border bg-light h-100">
            <div class="fw-semibold text-dark mb-2 d-flex align-items-center gap-2">
              <span class="badge badge-soft-primary">ขั้นตอนที่ 3</span> ค้นหาเอกสารอย่างรวดเร็ว
            </div>
            <ul class="small text-body mb-0 ps-3 d-flex flex-column gap-1">
              <li>คลิกแถบค้นหาด้านบนหน้าจอ เมนู <strong>ค้นหาเอกสาร ITA</strong> หรือกดปุ่ม <strong>Ctrl + K</strong> บนแป้นพิมพ์</li>
              <li>พิมพ์ชื่อเอกสาร เลขข้อ หมวด MOIT หรือคำสำคัญที่เกี่ยวข้อง ระบบจะแสดงรายการที่ตรงกันทันที</li>
              <li>คลิกเลือกรายการจากผลการค้นหาเพื่อเปิดไปยังตำแหน่งเอกสารนั้นโดยตรง</li>
            </ul>
          </div>
        </div>
        <div class="col-12 col-md-6">
          <div class="p-3 rounded-sm border bg-light h-100">
            <div class="fw-semibold text-dark mb-2 d-flex align-items-center gap-2">
              <span class="badge badge-soft-primary">ขั้นตอนที่ 4</span> ดูคู่มือประเมินและขยายรายการทั้งหมด
            </div>
            <ul class="small text-body mb-0 ps-3 d-flex flex-column gap-1">
              <li>ในส่วนสารบัญเอกสาร สามารถกดปุ่ม <strong>ขยายทั้งหมด</strong> หรือ <strong>ย่อทั้งหมด</strong> เพื่อดูรายการเอกสารทุกหมวดได้สะดวก</li>
              <?php if ($manualUrl !== ''): ?>
                <li>สามารถเปิดเอกสารอ้างอิงเกณฑ์การประเมินได้จากเมนู <a href="<?= e($manualUrl) ?>" target="_blank" rel="noopener noreferrer" class="fw-semibold text-decoration-none">คู่มือประเมิน ITA</a></li>
              <?php else: ?>
                <li>เมื่อผู้ดูแลระบบเพิ่มลิงก์คู่มือประเมินประจำปี ปุ่ม <strong>คู่มือประเมิน ITA</strong> จะปรากฏขึ้นในแถบเมนูและแถบหัวข้อโดยอัตโนมัติ</li>
              <?php endif; ?>
            </ul>
          </div>
        </div>
      </div>
    </div>
  </section>

  <?php if (!$isLoggedIn): ?>
  <section id="sec-login" class="ita-card ita-manual-section" data-keywords="เข้าสู่ระบบ ล็อกอิน เจ้าหน้าที่ รหัสผ่าน ชื่อผู้ใช้งาน">
    <div class="ita-card-header">
      <div class="d-flex align-items-center gap-2">
        <span class="ita-stat-icon navy" style="width:36px;height:36px;">
          <i data-lucide="log-in" style="width:18px;height:18px;"></i>
        </span>
        <div>
          <h2 class="h6 fw-bold mb-0">2. การเข้าสู่ระบบสำหรับเจ้าหน้าที่</h2>
          <div class="small text-muted">สำหรับเจ้าหน้าที่ผู้รับผิดชอบในการจัดเก็บ ปรับปรุง และตรวจสอบเอกสาร ITA</div>
        </div>
      </div>
      <a href="ita_login.php" class="btn btn-sm btn-primary">
        <i data-lucide="log-in" style="width:14px;height:14px;"></i> ไปหน้าเข้าสู่ระบบเจ้าหน้าที่
      </a>
    </div>
    <div class="ita-card-body">
      <ol class="small text-body mb-0 ps-3 d-flex flex-column gap-2">
        <li>คลิกเมนู <strong>เข้าสู่ระบบเจ้าหน้าที่</strong> ที่แถบเมนูด้านซ้าย หรือปุ่มมุมขวาบน</li>
        <li>กรอก <strong>ชื่อผู้ใช้งาน</strong> และ <strong>รหัสผ่าน</strong> ที่ได้รับจากผู้ดูแลระบบของหน่วยงาน (สามารถกดไอคอนรูปตาเพื่อตรวจสอบตัวอักษรที่พิมพ์ได้)</li>
        <li>กดปุ่ม <strong>เข้าสู่ระบบ</strong> เมื่อเข้าสู่ระบบสำเร็จ แถบเมนูจัดการข้อมูลและเนื้อหาคู่มือตามสิทธิ์ของคุณจะแสดงขึ้นโดยอัตโนมัติ</li>
        <li>หากกรอกรหัสผ่านผิดติดต่อกันหลายครั้ง ระบบจะระงับการเข้าสู่ระบบชั่วคราวเพื่อความปลอดภัย กรุณารอสักครู่แล้วลองใหม่ หรือติดต่อผู้ดูแลระบบ</li>
      </ol>
    </div>
  </section>
  <?php endif; ?>

  <?php if ($isLoggedIn): ?>
  <section id="sec-admin-ita" class="ita-card ita-manual-section" data-keywords="จัดการข้อมูล ไฟล์ อัปโหลด เอกสาร ลิงก์ หัวข้อ kpi moit ตัวชี้วัด แก้ไข ลบ ส่งออก">
    <div class="ita-card-header">
      <div class="d-flex align-items-center gap-2">
        <span class="ita-stat-icon primary" style="width:36px;height:36px;">
          <i data-lucide="folder-kanban" style="width:18px;height:18px;"></i>
        </span>
        <div>
          <h2 class="h6 fw-bold mb-0">จัดการข้อมูลและไฟล์ ITA</h2>
          <div class="small text-muted">ศูนย์กลางจัดการตัวชี้วัด หมวดหมู่ MOIT หัวข้อย่อย เอกสารแนบ และลิงก์เผยแพร่</div>
        </div>
      </div>
      <a href="admin/index.php" class="btn btn-sm btn-primary">
        <i data-lucide="external-link" style="width:14px;height:14px;"></i> ไปหน้าจัดการข้อมูลและไฟล์ ITA
      </a>
    </div>
    <div class="ita-card-body">
      <div class="row g-3">
        <div class="col-12 col-md-6">
          <div class="p-3 rounded-sm border bg-light h-100">
            <div class="fw-semibold text-dark mb-2">การเลือกปีงบประมาณและตรวจสอบสถานะ</div>
            <ul class="small text-body mb-0 ps-3 d-flex flex-column gap-1">
              <li>เลือกปีงบประมาณที่ต้องการดำเนินงานจากช่องเลือกปีด้านบน ระบบจะแสดงความคืบหน้าและจำนวนเอกสารของปีนั้นทันที</li>
              <li>ใช้แถบทางลัดหมวด MOIT หรือช่องกรองข้อมูล เพื่อเปิดดูหัวข้อที่ยังไม่มีเอกสารแนบ</li>
              <li>สามารถกดปุ่มส่งออกข้อมูลเพื่อนำไปใช้รายงานผลการดำเนินงานได้ตลอดเวลา</li>
            </ul>
          </div>
        </div>

        <?php if ($canKpiManage || $canMoitManage): ?>
        <div class="col-12 col-md-6">
          <div class="p-3 rounded-sm border bg-light h-100">
            <div class="fw-semibold text-dark mb-2">การเพิ่มและแก้ไขโครงสร้าง KPI และหมวด MOIT</div>
            <ul class="small text-body mb-0 ps-3 d-flex flex-column gap-1">
              <?php if ($canKpiManage): ?>
                <li>กดปุ่ม <strong>เพิ่มตัวชี้วัด (KPI)</strong> เพื่อสร้างหมวดหลัก กำหนดชื่อ กลุ่มงานหลักที่รับผิดชอบ และลำดับการแสดงผล</li>
              <?php endif; ?>
              <?php if ($canMoitManage): ?>
                <li>กดปุ่ม <strong>เพิ่มหมวด MOIT</strong> ภายใต้ตัวชี้วัดที่ต้องการ เพื่อสร้างหัวข้อประเมินย่อย</li>
              <?php endif; ?>
              <li>สามารถกดปุ่ม <strong>แก้ไข</strong> เพื่อปรับชื่อหรือจัดลำดับใหม่ได้ทันทีโดยไม่ต้องโหลดหน้าใหม่</li>
            </ul>
          </div>
        </div>
        <?php endif; ?>

        <?php if ($canItaUpload): ?>
        <div class="col-12 col-md-6">
          <div class="p-3 rounded-sm border bg-light h-100">
            <div class="fw-semibold text-dark mb-2">การเพิ่มหัวข้อย่อย อัปโหลดไฟล์ และแนบลิงก์เผยแพร่</div>
            <ul class="small text-body mb-0 ps-3 d-flex flex-column gap-1">
              <li>เปิดหมวด MOIT ที่ต้องการ แล้วกดปุ่ม <strong>เพิ่มรายการเอกสาร</strong> หรือกดปุ่ม <strong>แก้ไข</strong> ในรายการที่มีอยู่</li>
              <li>กรอกเลขข้อและชื่อหัวข้อ เลือกว่าเป็น <strong>หัวข้อหลัก (ไม่มีไฟล์)</strong> หรือ <strong>รายการเอกสาร</strong></li>
              <li>ลากไฟล์มาวางหรือคลิกเลือกไฟล์จากเครื่อง (รองรับ PDF, เอกสารสำนักงาน, รูปภาพ, ZIP ขนาดไม่เกิน 50 MB) หรือวาง <strong>ลิงก์เผยแพร่ภายนอก</strong></li>
              <li>กด <strong>บันทึกข้อมูล</strong> เอกสารจะเผยแพร่บนหน้าแรก ITA ทันทีพร้อมแสดงแถบเน้นรายการที่เพิ่งบันทึก</li>
            </ul>
          </div>
        </div>
        <?php endif; ?>

        <?php if ($canItaDelete): ?>
        <div class="col-12 col-md-6">
          <div class="p-3 rounded-sm border bg-light h-100">
            <div class="fw-semibold text-dark mb-2">การลบรายการเอกสารหรือหมวดหมู่</div>
            <ul class="small text-body mb-0 ps-3 d-flex flex-column gap-1">
              <li>กดปุ่ม <strong>ลบ</strong> ที่รายการที่ต้องการ จากนั้นยืนยันการดำเนินการในหน้าต่างแจ้งเตือน</li>
              <li>ควรตรวจสอบให้แน่ใจก่อนลบ เนื่องจากไฟล์เอกสารที่ลบออกจากรายการจะไม่สามารถกู้คืนได้</li>
            </ul>
          </div>
        </div>
        <?php elseif (!$canItaUpload): ?>
        <div class="col-12 col-md-6">
          <div class="p-3 rounded-sm border bg-light h-100">
            <div class="fw-semibold text-dark mb-2">สิทธิ์การตรวจสอบข้อมูล (อ่านอย่างเดียว)</div>
            <ul class="small text-body mb-0 ps-3 d-flex flex-column gap-1">
              <li>บัญชีของคุณสามารถเข้าดูภาพรวมสถิติ ตรวจสอบความครบถ้วนของเอกสารรายตัวชี้วัด และดาวน์โหลดเอกสารทุกหมวดได้</li>
              <li>หากต้องการสิทธิ์เพิ่มหรือแก้ไขเอกสาร กรุณาติดต่อผู้ดูแลระบบของหน่วยงาน</li>
            </ul>
          </div>
        </div>
        <?php endif; ?>
      </div>
    </div>
  </section>
  <?php endif; ?>

  <?php if ($canYearManage): ?>
  <section id="sec-years" class="ita-card ita-manual-section" data-keywords="ปีงบประมาณ คัดลอกโครงสร้าง ปีเริ่มต้น คู่มือประเมิน เปิดใช้งาน">
    <div class="ita-card-header">
      <div class="d-flex align-items-center gap-2">
        <span class="ita-stat-icon info" style="width:36px;height:36px;">
          <i data-lucide="calendar-range" style="width:18px;height:18px;"></i>
        </span>
        <div>
          <h2 class="h6 fw-bold mb-0">จัดการปีงบประมาณ</h2>
          <div class="small text-muted">สร้างปีงบประมาณใหม่ ตั้งค่าปีปัจจุบัน คัดลอกโครงสร้างข้ามปี และแนบลิงก์คู่มือประเมิน</div>
        </div>
      </div>
      <a href="admin/years.php" class="btn btn-sm btn-primary">
        <i data-lucide="external-link" style="width:14px;height:14px;"></i> ไปหน้าจัดการปีงบประมาณ
      </a>
    </div>
    <div class="ita-card-body">
      <ol class="small text-body mb-0 ps-3 d-flex flex-column gap-2">
        <li>กดปุ่ม <strong>เพิ่มปีงบประมาณ</strong> กรอกปี พ.ศ. ช่วงวันที่เริ่มต้น–สิ้นสุด และลิงก์ <strong>คู่มือประเมิน ITA</strong> (ถ้ามี)</li>
        <li>หากต้องการใช้โครงสร้างตัวชี้วัดและหัวข้อเหมือนปีก่อนหน้า ให้ใช้ฟังก์ชัน <strong>คัดลอกโครงสร้างจากปีงบประมาณเดิม</strong> เพื่อลดเวลาการสร้างหัวข้อใหม่ทั้งหมด</li>
        <li>กดปุ่ม <strong>ตั้งเป็นปีเริ่มต้น</strong> เพื่อให้หน้าแรก ITA แสดงปีงบประมาณนั้นเป็นค่าเริ่มต้นทันทีที่ผู้ใช้งานเปิดเว็บไซต์</li>
        <li>สามารถเปิดหรือปิดการแสดงผลปีงบประมาณแต่ละปีได้จากตารางรายการ</li>
      </ol>
    </div>
  </section>
  <?php endif; ?>

  <?php if ($canUserManage): ?>
  <section id="sec-users" class="ita-card ita-manual-section" data-keywords="ผู้ใช้งาน บัญชี เจ้าหน้าที่ สิทธิ์ รหัสผ่าน บทบาท เพิ่มผู้ใช้ ระงับบัญชี">
    <div class="ita-card-header">
      <div class="d-flex align-items-center gap-2">
        <span class="ita-stat-icon navy" style="width:36px;height:36px;">
          <i data-lucide="users" style="width:18px;height:18px;"></i>
        </span>
        <div>
          <h2 class="h6 fw-bold mb-0">จัดการผู้ใช้งานและกลุ่มสิทธิ์</h2>
          <div class="small text-muted">เพิ่มบัญชีเจ้าหน้าที่ แก้ไขข้อมูล กำหนดบทบาทหน้าที่ และจัดการสถานะการใช้งาน</div>
        </div>
      </div>
      <a href="admin/users.php" class="btn btn-sm btn-primary">
        <i data-lucide="external-link" style="width:14px;height:14px;"></i> ไปหน้าจัดการผู้ใช้งาน
      </a>
    </div>
    <div class="ita-card-body">
      <div class="row g-3">
        <div class="col-12 col-lg-6">
          <div class="p-3 rounded-sm border bg-light h-100">
            <div class="fw-semibold text-dark mb-2">การเพิ่มและดูแลบัญชีเจ้าหน้าที่</div>
            <ul class="small text-body mb-0 ps-3 d-flex flex-column gap-1">
              <li>กดปุ่ม <strong>เพิ่มผู้ใช้งาน</strong> กรอกชื่อผู้ใช้งาน รหัสผ่าน ชื่อ–นามสกุล กลุ่มงาน ตำแหน่ง และเลือกกลุ่มสิทธิ์</li>
              <li>สามารถแก้ไขข้อมูล เปลี่ยนรหัสผ่านใหม่ ปลดล็อกบัญชีที่กรอกรหัสผิดเกินกำหนด หรือปิดการใช้งานบัญชีที่ไม่ได้ใช้แล้ว</li>
            </ul>
          </div>
        </div>
        <div class="col-12 col-lg-6">
          <div class="p-3 rounded-sm border bg-light h-100">
            <div class="fw-semibold text-dark mb-2">ระดับสิทธิ์การใช้งานในระบบ</div>
            <ul class="small text-body mb-0 ps-3 d-flex flex-column gap-1">
              <li><strong>ผู้ดูแลระบบสูงสุด:</strong> จัดการได้ทุกเมนู ตั้งค่าหน่วยงาน ผู้ใช้งาน ปีงบประมาณ ประวัติการใช้งาน และ Security</li>
              <li><strong>คณะกรรมการ ITA:</strong> จัดการตัวชี้วัด KPI หมวด MOIT เอกสารทั้งหมด ปีงบประมาณ และดูประวัติการใช้งาน</li>
              <li><strong>ผู้รับผิดชอบกลุ่มงาน:</strong> อัปโหลดและแก้ไขเอกสารหลักฐานในหมวดที่รับผิดชอบ</li>
              <li><strong>ผู้ตรวจสอบ / ผู้บริหาร:</strong> ดูภาพรวมสถิติ เอกสาร และประวัติการใช้งาน (อ่านอย่างเดียว)</li>
            </ul>
          </div>
        </div>
      </div>
    </div>
  </section>
  <?php endif; ?>

  <?php if ($canMasterManage): ?>
  <section id="sec-master" class="ita-card ita-manual-section" data-keywords="ข้อมูลพื้นฐาน กลุ่มงาน ตำแหน่ง หน่วยงานย่อย แผนก">
    <div class="ita-card-header">
      <div class="d-flex align-items-center gap-2">
        <span class="ita-stat-icon success" style="width:36px;height:36px;">
          <i data-lucide="database" style="width:18px;height:18px;"></i>
        </span>
        <div>
          <h2 class="h6 fw-bold mb-0">ข้อมูลพื้นฐานหน่วยงาน</h2>
          <div class="small text-muted">จัดการรายชื่อกลุ่มงานและตำแหน่งมาตรฐานของหน่วยงาน</div>
        </div>
      </div>
      <a href="admin/master_data.php" class="btn btn-sm btn-primary">
        <i data-lucide="external-link" style="width:14px;height:14px;"></i> ไปหน้าข้อมูลพื้นฐานหน่วยงาน
      </a>
    </div>
    <div class="ita-card-body">
      <ul class="small text-body mb-0 ps-3 d-flex flex-column gap-2">
        <li>เพิ่ม แก้ไข หรือปิดการใช้งานรายชื่อ <strong>กลุ่มงาน / ฝ่าย</strong> เพื่อให้เลือกใช้งานได้สะดวกในหน้าจัดการผู้ใช้งานและตัวชี้วัดหลัก</li>
        <li>เพิ่มและจัดการรายชื่อ <strong>ตำแหน่งงาน</strong> เพื่อให้ข้อมูลบุคลากรในระบบเป็นมาตรฐานเดียวกันทั้งหน่วยงาน</li>
      </ul>
    </div>
  </section>
  <?php endif; ?>

  <?php if ($canSettings): ?>
  <section id="sec-settings" class="ita-card ita-manual-section" data-keywords="ตั้งค่าหน่วยงาน อัตลักษณ์ โลโก้ ชื่อหน่วยงาน จังหวัด เว็บไซต์ ตราสัญลักษณ์">
    <div class="ita-card-header">
      <div class="d-flex align-items-center gap-2">
        <span class="ita-stat-icon warning" style="width:36px;height:36px;">
          <i data-lucide="sliders-horizontal" style="width:18px;height:18px;"></i>
        </span>
        <div>
          <h2 class="h6 fw-bold mb-0">ตั้งค่าข้อมูลหน่วยงานและอัตลักษณ์</h2>
          <div class="small text-muted">ปรับเปลี่ยนข้อมูลหน่วยงานทั้งระบบได้ทันทีจากหน้าจอตั้งค่า</div>
        </div>
      </div>
      <a href="admin/settings.php" class="btn btn-sm btn-primary">
        <i data-lucide="external-link" style="width:14px;height:14px;"></i> ไปหน้าตั้งค่าหน่วยงาน
      </a>
    </div>
    <div class="ita-card-body">
      <ol class="small text-body mb-0 ps-3 d-flex flex-column gap-2">
        <li>กรอก <strong>ชื่อหน่วยงาน</strong>, <strong>ชื่อย่อ</strong>, <strong>จังหวัด</strong>, <strong>หน่วยงานที่รับผิดชอบ</strong> และ <strong>เว็บไซต์หลักของหน่วยงาน</strong></li>
        <li>อัปโหลดไฟล์ <strong>โลโก้หน่วยงาน</strong> และ <strong>ตราสัญลักษณ์ ITA</strong> (รองรับ PNG, JPG, WEBP ขนาดไม่เกิน 5 MB) หรือคงค่าตราสัญลักษณ์เริ่มต้นของระบบไว้</li>
        <li>กดปุ่ม <strong>บันทึกการตั้งค่า</strong> ข้อมูลและโลโก้จะอัปเดตให้เห็นทั่วทั้งระบบทันที</li>
      </ol>
    </div>
  </section>
  <?php endif; ?>

  <?php if ($canAuditView): ?>
  <section id="sec-audit" class="ita-card ita-manual-section" data-keywords="ประวัติการใช้งาน ตรวจสอบย้อนหลัง รายงาน csv กิจกรรม บันทึก">
    <div class="ita-card-header">
      <div class="d-flex align-items-center gap-2">
        <span class="ita-stat-icon info" style="width:36px;height:36px;">
          <i data-lucide="history" style="width:18px;height:18px;"></i>
        </span>
        <div>
          <h2 class="h6 fw-bold mb-0">ประวัติการใช้งาน</h2>
          <div class="small text-muted">ตรวจสอบบันทึกกิจกรรมย้อนหลังของเจ้าหน้าที่ทุกคนในระบบ</div>
        </div>
      </div>
      <a href="admin/audit_logs.php" class="btn btn-sm btn-primary">
        <i data-lucide="external-link" style="width:14px;height:14px;"></i> ไปหน้าประวัติการใช้งาน
      </a>
    </div>
    <div class="ita-card-body">
      <ul class="small text-body mb-0 ps-3 d-flex flex-column gap-2">
        <li>แสดงวัน–เวลา ผู้ดำเนินการ ประเภทกิจกรรม รายละเอียดการเปลี่ยนแปลง และระดับความสำคัญของทุกรายการ</li>
        <li>สามารถกรองดูรายการตามประเภทกิจกรรมหรือคำค้นหาเพื่อตรวจสอบความถูกต้องย้อนหลังได้</li>
        <li>กดปุ่ม <strong>ส่งออกรายงาน (CSV)</strong> เพื่อดาวน์โหลดประวัติการใช้งานเก็บเป็นหลักฐานประกอบการตรวจสอบ</li>
      </ul>
    </div>
  </section>
  <?php endif; ?>

  <?php if ($canSecurityView): ?>
  <section id="sec-security" class="ita-card ita-manual-section" data-keywords="security ความปลอดภัย ตรวจจับ ผิดปกติ บล็อก รายงาน csv">
    <div class="ita-card-header">
      <div class="d-flex align-items-center gap-2">
        <span class="ita-stat-icon danger" style="width:36px;height:36px;">
          <i data-lucide="shield-check" style="width:18px;height:18px;"></i>
        </span>
        <div>
          <h2 class="h6 fw-bold mb-0">Security</h2>
          <div class="small text-muted">ติดตามรายการตรวจจับพฤติกรรมผิดปกติและรายงานความปลอดภัยย้อนหลัง</div>
        </div>
      </div>
      <a href="admin/detect_monitor.php" class="btn btn-sm btn-primary">
        <i data-lucide="external-link" style="width:14px;height:14px;"></i> ไปหน้า Security
      </a>
    </div>
    <div class="ita-card-body">
      <ul class="small text-body mb-0 ps-3 d-flex flex-column gap-2">
        <li>ดูสถิติภาพรวมจำนวนเหตุการณ์ที่ระบบตรวจจับและระงับอัตโนมัติ แยกตามระดับความรุนแรงและรายการประจำวัน</li>
        <li>ตรวจสอบรายละเอียดวัน–เวลา ที่อยู่เครื่องที่เข้าถึง และประเภทเหตุการณ์ที่ตรวจพบได้จากตารางด้านล่าง</li>
        <li>กดปุ่ม <strong>ส่งออกรายงาน (CSV)</strong> เพื่อบันทึกข้อมูลสำหรับรายงานหรือการตรวจสอบด้านความมั่นคงปลอดภัย</li>
      </ul>
    </div>
  </section>
  <?php endif; ?>

  <section id="sec-faq" class="ita-card ita-manual-section" data-keywords="คำถามที่พบบ่อย ปัญหา ไฟล์ ขนาด ปลอดภัย ออกจากระบบ รหัสผ่าน แนะนำ">
    <div class="ita-card-header">
      <div class="d-flex align-items-center gap-2">
        <span class="ita-stat-icon success" style="width:36px;height:36px;">
          <i data-lucide="help-circle" style="width:18px;height:18px;"></i>
        </span>
        <div>
          <h2 class="h6 fw-bold mb-0">คำถามที่พบบ่อยและข้อแนะนำการใช้งาน</h2>
          <div class="small text-muted">แนวทางปฏิบัติที่ช่วยให้ใช้งานระบบได้อย่างราบรื่นและปลอดภัย</div>
        </div>
      </div>
    </div>
    <div class="ita-card-body">
      <div class="accordion ita-accordion" id="manualFaqAccordion">
        <div class="accordion-item">
          <h3 class="accordion-header">
            <button class="accordion-button" type="button" data-bs-toggle="collapse" data-bs-target="#faq1" aria-expanded="true">
              เอกสารที่เปิดดูจากหน้าแรกสามารถส่งลิงก์ให้ผู้อื่นเปิดตรงหัวข้อได้หรือไม่?
            </button>
          </h3>
          <div id="faq1" class="accordion-collapse collapse show" data-bs-parent="#manualFaqAccordion">
            <div class="accordion-body small text-body">
              ได้ครับ ในแต่ละหมวด MOIT และแต่ละรายการเอกสารจะมีปุ่ม <strong>คัดลอกลิงก์</strong> เมื่อส่งลิงก์ดังกล่าวให้ผู้อื่น ระบบจะพาไปยังหมวดหรือเอกสารนั้นโดยตรงทันที
            </div>
          </div>
        </div>

        <div class="accordion-item">
          <h3 class="accordion-header">
            <button class="accordion-button collapsed" type="button" data-bs-toggle="collapse" data-bs-target="#faq2" aria-expanded="false">
              ระบบรองรับการอัปโหลดไฟล์ประเภทใดและขนาดสูงสุดเท่าไร?
            </button>
          </h3>
          <div id="faq2" class="accordion-collapse collapse" data-bs-parent="#manualFaqAccordion">
            <div class="accordion-body small text-body">
              รองรับไฟล์เอกสาร <strong>PDF, DOC, DOCX, XLS, XLSX, PPT, PPTX</strong>, ไฟล์รูปภาพ <strong>JPG, JPEG, PNG, WEBP</strong> และไฟล์บีบอัด <strong>ZIP</strong> ขนาดไม่เกิน <strong>50 MB ต่อไฟล์</strong> แนะนำให้ใช้ไฟล์ <strong>PDF</strong> เพื่อให้เปิดอ่านได้สะดวกบนทุกอุปกรณ์
            </div>
          </div>
        </div>

        <div class="accordion-item">
          <h3 class="accordion-header">
            <button class="accordion-button collapsed" type="button" data-bs-toggle="collapse" data-bs-target="#faq3" aria-expanded="false">
              หากต้องการใช้ลิงก์เอกสารจากภายนอก (เช่น Google Drive หรือเว็บไซต์หน่วยงาน) ต้องทำอย่างไร?
            </button>
          </h3>
          <div id="faq3" class="accordion-collapse collapse" data-bs-parent="#manualFaqAccordion">
            <div class="accordion-body small text-body">
              สามารถวางลิงก์ในช่อง <strong>ลิงก์เผยแพร่ภายนอก</strong> ได้โดยตรง และควรตั้งค่าสิทธิ์การเข้าถึงของลิงก์ปลายทางเป็นสาธารณะ (ทุกคนที่มีลิงก์สามารถดูได้) เพื่อให้ผู้ตรวจประเมินและประชาชนเปิดอ่านได้ทันที
            </div>
          </div>
        </div>

        <div class="accordion-item">
          <h3 class="accordion-header">
            <button class="accordion-button collapsed" type="button" data-bs-toggle="collapse" data-bs-target="#faq4" aria-expanded="false">
              ข้อแนะนำด้านความปลอดภัยสำหรับเจ้าหน้าที่เมื่อใช้งานเสร็จแล้ว
            </button>
          </h3>
          <div id="faq4" class="accordion-collapse collapse" data-bs-parent="#manualFaqAccordion">
            <div class="accordion-body small text-body">
              ควรเปลี่ยนรหัสผ่านเริ่มต้นทันทีหลังได้รับบัญชี ตั้งรหัสผ่านที่มีความยาวและคาดเดาได้ยาก และกดปุ่ม <strong>ออกจากระบบ</strong> ที่เมนูมุมขวาบนทุกครั้งเมื่อใช้งานบนเครื่องคอมพิวเตอร์ส่วนกลางเสร็จสิ้น
            </div>
          </div>
        </div>
      </div>
    </div>
  </section>

</div>

<?php
$pageScripts = <<<'HTML'
<script>
document.addEventListener('DOMContentLoaded', function () {
  var input = document.getElementById('manualSearchInput');
  var clearBtn = document.getElementById('manualSearchClear');
  var sections = document.querySelectorAll('.ita-manual-section');
  var emptyNotice = document.getElementById('manualEmptyNotice');

  function filterManual() {
    var q = (input.value || '').trim().toLowerCase();
    if (clearBtn) {
      clearBtn.classList.toggle('d-none', q === '');
    }
    var visible = 0;
    sections.forEach(function (sec) {
      var text = ((sec.textContent || '') + ' ' + (sec.getAttribute('data-keywords') || '')).toLowerCase();
      var match = q === '' || text.indexOf(q) !== -1;
      sec.classList.toggle('d-none', !match);
      if (match) visible++;
    });
    if (emptyNotice) {
      emptyNotice.classList.toggle('d-none', visible > 0);
    }
  }

  if (input) {
    input.addEventListener('input', filterManual);
  }
  if (clearBtn) {
    clearBtn.addEventListener('click', function () {
      input.value = '';
      filterManual();
      input.focus();
    });
  }
});
</script>
HTML;

require __DIR__ . '/components/layout_footer.php';

