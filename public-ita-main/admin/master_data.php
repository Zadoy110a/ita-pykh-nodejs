<?php
declare(strict_types=1);

require_once __DIR__ . '/ita_empty_session.php';
if (!Rbac::can($conn, 'master.manage') && !Rbac::can($conn, 'user.manage')) {
    Rbac::requirePermission($conn, 'master.manage');
}

$activeTab = in_array((string)($_GET['tab'] ?? 'departments'), ['departments', 'roles', 'positions'], true)
    ? (string)($_GET['tab'] ?? 'departments')
    : 'departments';

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    Csrf::requireValid(false);
    $act = (string)($_POST['action'] ?? '');

    
    if ($act === 'dept_create') {
        $name = trim((string)($_POST['name'] ?? ''));
        $code = trim((string)($_POST['code'] ?? ''));
        if ($name === '') {
            Helpers::setFlash('error', 'กรุณาระบุชื่อกลุ่มงาน / ฝ่าย');
            Helpers::redirect('master_data.php?tab=departments');
        }
        $chk = $conn->prepare("SELECT COUNT(*) FROM ita_departments WHERE name = :n");
        $chk->execute([':n' => $name]);
        if ((int)$chk->fetchColumn() > 0) {
            Helpers::setFlash('warning', "กลุ่มงาน '{$name}' มีอยู่ในระบบแล้ว");
            Helpers::redirect('master_data.php?tab=departments');
        }
        $stmt = $conn->prepare("INSERT INTO ita_departments (name, code, is_active) VALUES (:n, :c, 1)");
        $stmt->execute([':n' => $name, ':c' => $code !== '' ? $code : null]);
        AuditLogger::log($conn, 'CREATE_DEPT', 'master', (string)$conn->lastInsertId(), "เพิ่มกลุ่มงาน: {$name}");
        Helpers::setFlash('success', "เพิ่มกลุ่มงาน '{$name}' เรียบร้อยแล้ว");
        Helpers::redirect('master_data.php?tab=departments');
    }

    if ($act === 'dept_update') {
        $id       = (int)($_POST['id'] ?? 0);
        $name     = trim((string)($_POST['name'] ?? ''));
        $code     = trim((string)($_POST['code'] ?? ''));
        $isActive = (int)($_POST['is_active'] ?? 1) === 1 ? 1 : 0;

        $oldStmt = $conn->prepare("SELECT * FROM ita_departments WHERE id = :id LIMIT 1");
        $oldStmt->execute([':id' => $id]);
        $old = $oldStmt->fetch();
        if (!$old || $name === '') {
            Helpers::setFlash('error', 'ข้อมูลกลุ่มงานไม่ถูกต้อง');
            Helpers::redirect('master_data.php?tab=departments');
        }
        $conn->beginTransaction();
        try {
            $stmt = $conn->prepare("UPDATE ita_departments SET name = :n, code = :c, is_active = :act WHERE id = :id");
            $stmt->execute([':n' => $name, ':c' => $code !== '' ? $code : null, ':act' => $isActive, ':id' => $id]);
            
            if ($old['name'] !== $name) {
                $conn->prepare("UPDATE ita_user SET department = :new WHERE department = :old")->execute([':new' => $name, ':old' => $old['name']]);
                $conn->prepare("UPDATE ita_kpi SET main_dep = :new WHERE main_dep = :old")->execute([':new' => $name, ':old' => $old['name']]);
            }
            $conn->commit();
            AuditLogger::log($conn, 'UPDATE_DEPT', 'master', (string)$id, "แก้ไขกลุ่มงาน: {$name}", $old, ['name' => $name, 'is_active' => $isActive]);
            Helpers::setFlash('success', 'บันทึกการแก้ไขกลุ่มงานเรียบร้อยแล้ว');
        } catch (Throwable $e) {
            $conn->rollBack();
            Helpers::setFlash('error', 'ไม่สามารถแก้ไขกลุ่มงานได้ (ชื่ออาจซ้ำกับที่มีอยู่)');
        }
        Helpers::redirect('master_data.php?tab=departments');
    }

    if ($act === 'dept_delete') {
        $id = (int)($_POST['id'] ?? 0);
        $oldStmt = $conn->prepare("SELECT * FROM ita_departments WHERE id = :id LIMIT 1");
        $oldStmt->execute([':id' => $id]);
        $old = $oldStmt->fetch();
        if (!$old) {
            Helpers::setFlash('error', 'ไม่พบข้อมูลกลุ่มงาน');
            Helpers::redirect('master_data.php?tab=departments');
        }
        $usedUser = $conn->prepare("SELECT COUNT(*) FROM ita_user WHERE department = :n");
        $usedUser->execute([':n' => $old['name']]);
        $usedKpi = $conn->prepare("SELECT COUNT(*) FROM ita_kpi WHERE main_dep = :n");
        $usedKpi->execute([':n' => $old['name']]);
        if ((int)$usedUser->fetchColumn() > 0 || (int)$usedKpi->fetchColumn() > 0) {
            Helpers::setFlash('warning', 'ไม่สามารถลบกลุ่มงานนี้ได้ เนื่องจากมีผู้ใช้งานหรือตัวชี้วัดอ้างอิงอยู่ (แนะนำให้เลือกปิดใช้งานแทน)');
            Helpers::redirect('master_data.php?tab=departments');
        }
        $conn->prepare("DELETE FROM ita_departments WHERE id = :id")->execute([':id' => $id]);
        AuditLogger::log($conn, 'DELETE_DEPT', 'master', (string)$id, "ลบกลุ่มงาน: {$old['name']}", $old, null);
        Helpers::setFlash('success', 'ลบกลุ่มงานเรียบร้อยแล้ว');
        Helpers::redirect('master_data.php?tab=departments');
    }

    
    if ($act === 'role_create') {
        Rbac::requirePermission($conn, 'rbac.manage');
        $nameTh = trim((string)($_POST['name_th'] ?? ''));
        $desc   = trim((string)($_POST['description'] ?? ''));
        if ($nameTh === '') {
            Helpers::setFlash('error', 'กรุณาระบุชื่อกลุ่มผู้ใช้งาน');
            Helpers::redirect('master_data.php?tab=roles');
        }
        $code = 'group_' . date('YmdHis') . '_' . random_int(10, 99);
        $stmt = $conn->prepare(
            "INSERT INTO ita_roles (code, name_th, name_en, description, level, is_system)
             VALUES (:c, :th, :en, :d, 40, 0)"
        );
        $stmt->execute([':c' => $code, ':th' => $nameTh, ':en' => $nameTh, ':d' => $desc !== '' ? $desc : null]);
        $newRoleId = (int)$conn->lastInsertId();
        
        $dashPid = $conn->query("SELECT id FROM ita_permissions WHERE perm_key = 'dashboard.view' LIMIT 1")->fetchColumn();
        if ($dashPid) {
            $conn->prepare("INSERT IGNORE INTO ita_role_permissions (role_id, permission_id) VALUES (:r, :p)")
                 ->execute([':r' => $newRoleId, ':p' => (int)$dashPid]);
        }
        AuditLogger::log($conn, 'CREATE_ROLE', 'master', (string)$newRoleId, "เพิ่มกลุ่มผู้ใช้งาน: {$nameTh}");
        Helpers::setFlash('success', "เพิ่มกลุ่มผู้ใช้งาน '{$nameTh}' เรียบร้อย สามารถกำหนดสิทธิ์เพิ่มเติมได้ที่หน้าจัดการผู้ใช้งาน");
        Helpers::redirect('master_data.php?tab=roles');
    }

    if ($act === 'role_update') {
        Rbac::requirePermission($conn, 'rbac.manage');
        $id     = (int)($_POST['id'] ?? 0);
        $nameTh = trim((string)($_POST['name_th'] ?? ''));
        $desc   = trim((string)($_POST['description'] ?? ''));
        if ($id <= 0 || $nameTh === '') {
            Helpers::setFlash('error', 'กรุณาระบุชื่อกลุ่มผู้ใช้งานให้ครบถ้วน');
            Helpers::redirect('master_data.php?tab=roles');
        }
        $stmt = $conn->prepare("UPDATE ita_roles SET name_th = :th, description = :d WHERE id = :id");
        $stmt->execute([':th' => $nameTh, ':d' => $desc !== '' ? $desc : null, ':id' => $id]);
        AuditLogger::log($conn, 'UPDATE_ROLE', 'master', (string)$id, "แก้ไขกลุ่มผู้ใช้งาน: {$nameTh}");
        Helpers::setFlash('success', 'บันทึกการแก้ไขกลุ่มผู้ใช้งานเรียบร้อยแล้ว');
        Helpers::redirect('master_data.php?tab=roles');
    }

    if ($act === 'role_delete') {
        Rbac::requirePermission($conn, 'rbac.manage');
        $id = (int)($_POST['id'] ?? 0);
        $oldStmt = $conn->prepare("SELECT * FROM ita_roles WHERE id = :id LIMIT 1");
        $oldStmt->execute([':id' => $id]);
        $old = $oldStmt->fetch();
        if (!$old) {
            Helpers::setFlash('error', 'ไม่พบกลุ่มผู้ใช้งาน');
            Helpers::redirect('master_data.php?tab=roles');
        }
        if ((int)$old['id'] === 1 || (int)($old['is_system'] ?? 0) === 1) {
            Helpers::setFlash('warning', 'ไม่สามารถลบกลุ่มผู้ใช้งานหลักของระบบได้ (สามารถแก้ไขชื่อหรือคำอธิบายได้)');
            Helpers::redirect('master_data.php?tab=roles');
        }
        $used = $conn->prepare("SELECT COUNT(*) FROM ita_user WHERE COALESCE(role_id, CAST(role AS UNSIGNED)) = :rid");
        $used->execute([':rid' => $id]);
        if ((int)$used->fetchColumn() > 0) {
            Helpers::setFlash('warning', 'ไม่สามารถลบกลุ่มผู้ใช้งานนี้ได้ เนื่องจากมีบัญชีผู้ใช้สังกัดอยู่');
            Helpers::redirect('master_data.php?tab=roles');
        }
        $conn->prepare("DELETE FROM ita_role_permissions WHERE role_id = :rid")->execute([':rid' => $id]);
        $conn->prepare("DELETE FROM ita_roles WHERE id = :id")->execute([':id' => $id]);
        AuditLogger::log($conn, 'DELETE_ROLE', 'master', (string)$id, "ลบกลุ่มผู้ใช้งาน: {$old['name_th']}", $old, null);
        Helpers::setFlash('success', 'ลบกลุ่มผู้ใช้งานเรียบร้อยแล้ว');
        Helpers::redirect('master_data.php?tab=roles');
    }

    
    if ($act === 'pos_create') {
        $name = trim((string)($_POST['name'] ?? ''));
        $ord  = (int)($_POST['sort_order'] ?? 0);
        if ($name === '') {
            Helpers::setFlash('error', 'กรุณาระบุชื่อตำแหน่ง');
            Helpers::redirect('master_data.php?tab=positions');
        }
        $chk = $conn->prepare("SELECT COUNT(*) FROM ita_positions WHERE name = :n");
        $chk->execute([':n' => $name]);
        if ((int)$chk->fetchColumn() > 0) {
            Helpers::setFlash('warning', "ตำแหน่ง '{$name}' มีอยู่ในระบบแล้ว");
            Helpers::redirect('master_data.php?tab=positions');
        }
        $stmt = $conn->prepare("INSERT INTO ita_positions (name, sort_order, is_active) VALUES (:n, :ord, 1)");
        $stmt->execute([':n' => $name, ':ord' => $ord]);
        AuditLogger::log($conn, 'CREATE_POSITION', 'master', (string)$conn->lastInsertId(), "เพิ่มตำแหน่ง: {$name}");
        Helpers::setFlash('success', "เพิ่มตำแหน่ง '{$name}' เรียบร้อยแล้ว");
        Helpers::redirect('master_data.php?tab=positions');
    }

    if ($act === 'pos_update') {
        $id       = (int)($_POST['id'] ?? 0);
        $name     = trim((string)($_POST['name'] ?? ''));
        $ord      = (int)($_POST['sort_order'] ?? 0);
        $isActive = (int)($_POST['is_active'] ?? 1) === 1 ? 1 : 0;

        $oldStmt = $conn->prepare("SELECT * FROM ita_positions WHERE id = :id LIMIT 1");
        $oldStmt->execute([':id' => $id]);
        $old = $oldStmt->fetch();
        if (!$old || $name === '') {
            Helpers::setFlash('error', 'ข้อมูลตำแหน่งไม่ถูกต้อง');
            Helpers::redirect('master_data.php?tab=positions');
        }
        $conn->beginTransaction();
        try {
            $stmt = $conn->prepare("UPDATE ita_positions SET name = :n, sort_order = :ord, is_active = :act WHERE id = :id");
            $stmt->execute([':n' => $name, ':ord' => $ord, ':act' => $isActive, ':id' => $id]);
            if ($old['name'] !== $name) {
                $conn->prepare("UPDATE ita_user SET position = :new WHERE position = :old")->execute([':new' => $name, ':old' => $old['name']]);
            }
            $conn->commit();
            AuditLogger::log($conn, 'UPDATE_POSITION', 'master', (string)$id, "แก้ไขตำแหน่ง: {$name}");
            Helpers::setFlash('success', 'บันทึกการแก้ไขตำแหน่งเรียบร้อยแล้ว');
        } catch (Throwable $e) {
            $conn->rollBack();
            Helpers::setFlash('error', 'ไม่สามารถแก้ไขตำแหน่งได้ (ชื่อตำแหน่งอาจซ้ำ)');
        }
        Helpers::redirect('master_data.php?tab=positions');
    }

    if ($act === 'pos_delete') {
        $id = (int)($_POST['id'] ?? 0);
        $oldStmt = $conn->prepare("SELECT * FROM ita_positions WHERE id = :id LIMIT 1");
        $oldStmt->execute([':id' => $id]);
        $old = $oldStmt->fetch();
        if (!$old) {
            Helpers::setFlash('error', 'ไม่พบข้อมูลตำแหน่ง');
            Helpers::redirect('master_data.php?tab=positions');
        }
        $used = $conn->prepare("SELECT COUNT(*) FROM ita_user WHERE position = :n");
        $used->execute([':n' => $old['name']]);
        if ((int)$used->fetchColumn() > 0) {
            Helpers::setFlash('warning', 'ไม่สามารถลบตำแหน่งนี้ได้ เนื่องจากมีผู้ใช้งานระบุตำแหน่งนี้อยู่ (แนะนำให้เลือกปิดใช้งานแทน)');
            Helpers::redirect('master_data.php?tab=positions');
        }
        $conn->prepare("DELETE FROM ita_positions WHERE id = :id")->execute([':id' => $id]);
        AuditLogger::log($conn, 'DELETE_POSITION', 'master', (string)$id, "ลบตำแหน่ง: {$old['name']}", $old, null);
        Helpers::setFlash('success', 'ลบตำแหน่งเรียบร้อยแล้ว');
        Helpers::redirect('master_data.php?tab=positions');
    }
}

$departments = $conn->query(
    "SELECT d.*,
            (SELECT COUNT(*) FROM ita_user u WHERE u.department = d.name) AS user_cnt,
            (SELECT COUNT(*) FROM ita_kpi k WHERE k.main_dep = d.name) AS kpi_cnt
     FROM ita_departments d ORDER BY d.id ASC"
)->fetchAll();

$roles = $conn->query(
    "SELECT r.*,
            (SELECT COUNT(*) FROM ita_user u WHERE COALESCE(u.role_id, CAST(u.role AS UNSIGNED)) = r.id) AS user_cnt
     FROM ita_roles r ORDER BY r.id ASC"
)->fetchAll();

$positions = $conn->query(
    "SELECT p.*,
            (SELECT COUNT(*) FROM ita_user u WHERE u.position = p.name) AS user_cnt
     FROM ita_positions p ORDER BY p.sort_order ASC, p.id ASC"
)->fetchAll();

$canManageRoles = Rbac::can($conn, 'rbac.manage');

$pageTitle   = 'ข้อมูลพื้นฐานหน่วยงาน';
$basePath    = '../';
$activeMenu  = 'master';
$isAdminArea = true;

require dirname(__DIR__) . '/components/layout_head.php';
require dirname(__DIR__) . '/components/layout_sidebar.php';
require dirname(__DIR__) . '/components/layout_navbar.php';
?>

<div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-4">
  <div>
    <h1 class="h4 fw-bold mb-1">ข้อมูลพื้นฐานหน่วยงาน</h1>
    <div class="small text-muted">เพิ่ม แก้ไข หรือจัดการรายชื่อกลุ่มงาน กลุ่มผู้ใช้งาน และตำแหน่ง ให้สอดคล้องกับโครงสร้างหน่วยงานของท่าน</div>
  </div>
  <a href="users.php" class="btn btn-outline-primary">
    <i data-lucide="users" style="width:16px;height:16px;"></i> ไปหน้าจัดการผู้ใช้งาน
  </a>
</div>


<ul class="nav nav-pills gap-2 mb-3">
  <li class="nav-item">
    <a class="btn btn-sm <?= $activeTab === 'departments' ? 'btn-primary' : 'btn-light border' ?>" href="?tab=departments">
      <i data-lucide="building" style="width:15px;height:15px;"></i>
      <span>กลุ่มงาน / ฝ่าย (<?= count($departments) ?>)</span>
    </a>
  </li>
  <li class="nav-item">
    <a class="btn btn-sm <?= $activeTab === 'roles' ? 'btn-primary' : 'btn-light border' ?>" href="?tab=roles">
      <i data-lucide="shield-check" style="width:15px;height:15px;"></i>
      <span>กลุ่มผู้ใช้งาน (<?= count($roles) ?>)</span>
    </a>
  </li>
  <li class="nav-item">
    <a class="btn btn-sm <?= $activeTab === 'positions' ? 'btn-primary' : 'btn-light border' ?>" href="?tab=positions">
      <i data-lucide="briefcase" style="width:15px;height:15px;"></i>
      <span>ตำแหน่ง (<?= count($positions) ?>)</span>
    </a>
  </li>
</ul>

<?php if ($activeTab === 'departments'): ?>
<div class="ita-card">
  <div class="ita-card-header">
    <h2 class="h6 mb-0 fw-bold">รายชื่อกลุ่มงาน / ฝ่ายผู้รับผิดชอบ</h2>
    <button type="button" class="btn btn-sm btn-primary" data-bs-toggle="modal" data-bs-target="#addDeptModal">
      <i data-lucide="plus" style="width:15px;height:15px;"></i> เพิ่มกลุ่มงานใหม่
    </button>
  </div>
  <div class="ita-card-body p-0">
    <div class="ita-table-container border-0">
      <table class="table ita-table align-middle">
        <thead>
          <tr>
            <th class="text-nowrap" style="width:65px;">ลำดับ</th>
            <th class="text-nowrap">ชื่อกลุ่มงาน / ฝ่าย</th>
            <th class="text-nowrap" style="width:110px;">รหัสย่อ</th>
            <th class="text-nowrap text-center" style="width:180px;">การใช้งานในระบบ</th>
            <th class="text-nowrap" style="width:115px;">สถานะ</th>
            <th class="text-nowrap text-center" style="width:110px;">จัดการ</th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($departments as $i => $d): ?>
            <tr>
              <td class="text-nowrap text-center"><?= $i + 1 ?></td>
              <td class="fw-semibold text-dark"><?= e($d['name']) ?></td>
              <td class="text-nowrap"><?= e($d['code'] ?: '-') ?></td>
              <td class="text-nowrap text-center">
                <div class="ita-badge-group justify-content-center">
                  <span class="badge badge-soft-navy"><?= (int)$d['user_cnt'] ?> ผู้ใช้</span>
                  <span class="badge badge-soft-info"><?= (int)$d['kpi_cnt'] ?> ตัวชี้วัด</span>
                </div>
              </td>
              <td class="text-nowrap">
                <span class="badge <?= (int)$d['is_active'] === 1 ? 'badge-soft-success' : 'badge-soft-muted' ?> w-100">
                  <?= (int)$d['is_active'] === 1 ? 'ใช้งาน' : 'ปิดใช้งาน' ?>
                </span>
              </td>
              <td class="text-nowrap text-center">
                <div class="ita-action-group justify-content-center">
                  <button type="button" class="btn btn-sm ita-btn-icon btn-light border text-primary"
                          data-bs-toggle="modal" data-bs-target="#editDeptModal<?= (int)$d['id'] ?>" title="แก้ไข">
                    <i data-lucide="pencil" style="width:14px;height:14px;"></i>
                  </button>
                  <button type="button" class="btn btn-sm ita-btn-icon btn-light border text-danger" title="ลบ"
                          data-confirm-post="master_data.php?tab=departments"
                          data-confirm-title="ยืนยันลบกลุ่มงาน?"
                          data-confirm-text="ต้องการลบ '<?= e($d['name']) ?>' ใช่หรือไม่?"
                          data-confirm-btn="ลบข้อมูล"
                          data-fields='<?= e(json_encode(['action' => 'dept_delete', 'id' => (int)$d['id']])) ?>'>
                    <i data-lucide="trash-2" style="width:14px;height:14px;"></i>
                  </button>
                </div>
              </td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  </div>
</div>


<div class="modal fade" id="addDeptModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog">
    <form method="post" action="master_data.php?tab=departments" class="modal-content rounded-sm">
      <?= Csrf::field() ?>
      <input type="hidden" name="action" value="dept_create" />
      <div class="modal-header">
        <h5 class="modal-title fw-bold">เพิ่มกลุ่มงาน / ฝ่ายใหม่</h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
      </div>
      <div class="modal-body">
        <div class="mb-3">
          <label class="form-label">ชื่อกลุ่มงาน / ฝ่าย <span class="text-danger">*</span></label>
          <input type="text" name="name" class="form-control" placeholder="เช่น กลุ่มงานบริหารทั่วไป" required />
        </div>
        <div>
          <label class="form-label">รหัสย่อ (ไม่บังคับ)</label>
          <input type="text" name="code" class="form-control" placeholder="เช่น ADM" maxlength="30" />
        </div>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-light border" data-bs-dismiss="modal">ยกเลิก</button>
        <button type="submit" class="btn btn-primary">บันทึกข้อมูล</button>
      </div>
    </form>
  </div>
</div>

<?php foreach ($departments as $d): ?>
<div class="modal fade" id="editDeptModal<?= (int)$d['id'] ?>" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog">
    <form method="post" action="master_data.php?tab=departments" class="modal-content rounded-sm">
      <?= Csrf::field() ?>
      <input type="hidden" name="action" value="dept_update" />
      <input type="hidden" name="id" value="<?= (int)$d['id'] ?>" />
      <div class="modal-header">
        <h5 class="modal-title fw-bold">แก้ไขกลุ่มงาน / ฝ่าย</h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
      </div>
      <div class="modal-body">
        <div class="mb-3">
          <label class="form-label">ชื่อกลุ่มงาน / ฝ่าย <span class="text-danger">*</span></label>
          <input type="text" name="name" class="form-control" value="<?= e($d['name']) ?>" required />
        </div>
        <div class="mb-3">
          <label class="form-label">รหัสย่อ</label>
          <input type="text" name="code" class="form-control" value="<?= e($d['code'] ?? '') ?>" maxlength="30" />
        </div>
        <div>
          <label class="form-label">สถานะ</label>
          <select name="is_active" class="form-select ita-searchable-select" data-placeholder="เลือกสถานะ...">
            <option value="1" <?= (int)$d['is_active'] === 1 ? 'selected' : '' ?>>ใช้งาน</option>
            <option value="0" <?= (int)$d['is_active'] !== 1 ? 'selected' : '' ?>>ปิดใช้งาน</option>
          </select>
        </div>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-light border" data-bs-dismiss="modal">ยกเลิก</button>
        <button type="submit" class="btn btn-primary">บันทึกการแก้ไข</button>
      </div>
    </form>
  </div>
</div>
<?php endforeach; ?>

<?php elseif ($activeTab === 'roles'): ?>
<div class="ita-card">
  <div class="ita-card-header">
    <div>
      <h2 class="h6 mb-0 fw-bold">กลุ่มผู้ใช้งานในระบบ</h2>
      <div class="small text-muted">เพิ่มหรือแก้ไขชื่อกลุ่มผู้ใช้งาน แล้วไปตั้งค่าสิทธิ์แต่ละเมนูได้ที่หน้าจัดการผู้ใช้งาน</div>
    </div>
    <?php if ($canManageRoles): ?>
      <button type="button" class="btn btn-sm btn-primary" data-bs-toggle="modal" data-bs-target="#addRoleModal">
        <i data-lucide="plus" style="width:15px;height:15px;"></i> เพิ่มกลุ่มผู้ใช้งานใหม่
      </button>
    <?php endif; ?>
  </div>
  <div class="ita-card-body p-0">
    <div class="ita-table-container border-0">
      <table class="table ita-table align-middle">
        <thead>
          <tr>
            <th class="text-nowrap" style="width:65px;">ลำดับ</th>
            <th class="text-nowrap">ชื่อกลุ่มผู้ใช้งาน</th>
            <th class="text-nowrap">คำอธิบายหน้าที่</th>
            <th class="text-nowrap text-center" style="width:120px;">จำนวนผู้ใช้</th>
            <th class="text-nowrap text-center" style="width:120px;">จัดการ</th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($roles as $i => $r): ?>
            <tr>
              <td class="text-nowrap text-center"><?= $i + 1 ?></td>
              <td class="text-nowrap fw-semibold text-dark">
                <?= e($r['name_th']) ?>
                <?php if ((int)($r['is_system'] ?? 0) === 1): ?>
                  <span class="badge badge-soft-muted ms-1">กลุ่มหลัก</span>
                <?php endif; ?>
              </td>
              <td class="ita-table-col-topic small text-muted"><?= e($r['description'] ?: '-') ?></td>
              <td class="text-nowrap text-center"><span class="badge badge-soft-navy"><?= (int)$r['user_cnt'] ?> บัญชี</span></td>
              <td class="text-nowrap text-center">
                <?php if ($canManageRoles): ?>
                  <div class="ita-action-group justify-content-center">
                    <button type="button" class="btn btn-sm ita-btn-icon btn-light border text-primary"
                            data-bs-toggle="modal" data-bs-target="#editRoleModal<?= (int)$r['id'] ?>" title="แก้ไข">
                      <i data-lucide="pencil" style="width:14px;height:14px;"></i>
                    </button>
                    <?php if ((int)($r['is_system'] ?? 0) !== 1): ?>
                      <button type="button" class="btn btn-sm ita-btn-icon btn-light border text-danger" title="ลบ"
                              data-confirm-post="master_data.php?tab=roles"
                              data-confirm-title="ยืนยันลบกลุ่มผู้ใช้งาน?"
                              data-confirm-text="ต้องการลบกลุ่ม '<?= e($r['name_th']) ?>' ใช่หรือไม่?"
                              data-confirm-btn="ลบกลุ่ม"
                              data-fields='<?= e(json_encode(['action' => 'role_delete', 'id' => (int)$r['id']])) ?>'>
                        <i data-lucide="trash-2" style="width:14px;height:14px;"></i>
                      </button>
                    <?php endif; ?>
                  </div>
                <?php else: ?>
                  <span class="text-muted small">-</span>
                <?php endif; ?>
              </td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  </div>
</div>

<?php if ($canManageRoles): ?>
<div class="modal fade" id="addRoleModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog">
    <form method="post" action="master_data.php?tab=roles" class="modal-content rounded-sm">
      <?= Csrf::field() ?>
      <input type="hidden" name="action" value="role_create" />
      <div class="modal-header">
        <h5 class="modal-title fw-bold">เพิ่มกลุ่มผู้ใช้งานใหม่</h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
      </div>
      <div class="modal-body">
        <div class="mb-3">
          <label class="form-label">ชื่อกลุ่มผู้ใช้งาน <span class="text-danger">*</span></label>
          <input type="text" name="name_th" class="form-control" placeholder="เช่น ผู้ประสานงานประจำฝ่าย" required />
        </div>
        <div>
          <label class="form-label">คำอธิบายหน้าที่ความรับผิดชอบ</label>
          <textarea name="description" class="form-control" rows="2"></textarea>
        </div>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-light border" data-bs-dismiss="modal">ยกเลิก</button>
        <button type="submit" class="btn btn-primary">สร้างกลุ่มผู้ใช้งาน</button>
      </div>
    </form>
  </div>
</div>

<?php foreach ($roles as $r): ?>
<div class="modal fade" id="editRoleModal<?= (int)$r['id'] ?>" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog">
    <form method="post" action="master_data.php?tab=roles" class="modal-content rounded-sm">
      <?= Csrf::field() ?>
      <input type="hidden" name="action" value="role_update" />
      <input type="hidden" name="id" value="<?= (int)$r['id'] ?>" />
      <div class="modal-header">
        <h5 class="modal-title fw-bold">แก้ไขกลุ่มผู้ใช้งาน</h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
      </div>
      <div class="modal-body">
        <div class="mb-3">
          <label class="form-label">ชื่อกลุ่มผู้ใช้งาน <span class="text-danger">*</span></label>
          <input type="text" name="name_th" class="form-control" value="<?= e($r['name_th']) ?>" required />
        </div>
        <div>
          <label class="form-label">คำอธิบายหน้าที่ความรับผิดชอบ</label>
          <textarea name="description" class="form-control" rows="2"><?= e($r['description'] ?? '') ?></textarea>
        </div>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-light border" data-bs-dismiss="modal">ยกเลิก</button>
        <button type="submit" class="btn btn-primary">บันทึกการแก้ไข</button>
      </div>
    </form>
  </div>
</div>
<?php endforeach; ?>
<?php endif; ?>

<?php else: ?>
<div class="ita-card">
  <div class="ita-card-header">
    <h2 class="h6 mb-0 fw-bold">รายชื่อตำแหน่งมาตรฐาน</h2>
    <button type="button" class="btn btn-sm btn-primary" data-bs-toggle="modal" data-bs-target="#addPosModal">
      <i data-lucide="plus" style="width:15px;height:15px;"></i> เพิ่มตำแหน่งใหม่
    </button>
  </div>
  <div class="ita-card-body p-0">
    <div class="ita-table-container border-0">
      <table class="table ita-table align-middle">
        <thead>
          <tr>
            <th class="text-nowrap text-center" style="width:70px;">ลำดับ</th>
            <th class="text-nowrap">ชื่อตำแหน่ง</th>
            <th class="text-nowrap text-center" style="width:130px;">จำนวนผู้ใช้</th>
            <th class="text-nowrap" style="width:115px;">สถานะ</th>
            <th class="text-nowrap text-center" style="width:110px;">จัดการ</th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($positions as $i => $p): ?>
            <tr>
              <td class="text-nowrap text-center"><?= (int)$p['sort_order'] ?: ($i + 1) ?></td>
              <td class="fw-semibold text-dark"><?= e($p['name']) ?></td>
              <td class="text-nowrap text-center"><span class="badge badge-soft-navy"><?= (int)$p['user_cnt'] ?> บัญชี</span></td>
              <td class="text-nowrap">
                <span class="badge <?= (int)$p['is_active'] === 1 ? 'badge-soft-success' : 'badge-soft-muted' ?> w-100">
                  <?= (int)$p['is_active'] === 1 ? 'ใช้งาน' : 'ปิดใช้งาน' ?>
                </span>
              </td>
              <td class="text-nowrap text-center">
                <div class="ita-action-group justify-content-center">
                  <button type="button" class="btn btn-sm ita-btn-icon btn-light border text-primary"
                          data-bs-toggle="modal" data-bs-target="#editPosModal<?= (int)$p['id'] ?>" title="แก้ไข">
                    <i data-lucide="pencil" style="width:14px;height:14px;"></i>
                  </button>
                  <button type="button" class="btn btn-sm ita-btn-icon btn-light border text-danger" title="ลบ"
                          data-confirm-post="master_data.php?tab=positions"
                          data-confirm-title="ยืนยันลบตำแหน่ง?"
                          data-confirm-text="ต้องการลบตำแหน่ง '<?= e($p['name']) ?>' ใช่หรือไม่?"
                          data-confirm-btn="ลบข้อมูล"
                          data-fields='<?= e(json_encode(['action' => 'pos_delete', 'id' => (int)$p['id']])) ?>'>
                    <i data-lucide="trash-2" style="width:14px;height:14px;"></i>
                  </button>
                </div>
              </td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  </div>
</div>


<div class="modal fade" id="addPosModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog">
    <form method="post" action="master_data.php?tab=positions" class="modal-content rounded-sm">
      <?= Csrf::field() ?>
      <input type="hidden" name="action" value="pos_create" />
      <div class="modal-header">
        <h5 class="modal-title fw-bold">เพิ่มตำแหน่งใหม่</h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
      </div>
      <div class="modal-body">
        <div class="mb-3">
          <label class="form-label">ชื่อตำแหน่ง <span class="text-danger">*</span></label>
          <input type="text" name="name" class="form-control" placeholder="เช่น นักวิชาการสาธารณสุข" required />
        </div>
        <div>
          <label class="form-label">ลำดับการแสดงผล</label>
          <input type="number" name="sort_order" class="form-control" value="<?= count($positions) + 1 ?>" min="0" />
        </div>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-light border" data-bs-dismiss="modal">ยกเลิก</button>
        <button type="submit" class="btn btn-primary">บันทึกข้อมูล</button>
      </div>
    </form>
  </div>
</div>

<?php foreach ($positions as $p): ?>
<div class="modal fade" id="editPosModal<?= (int)$p['id'] ?>" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog">
    <form method="post" action="master_data.php?tab=positions" class="modal-content rounded-sm">
      <?= Csrf::field() ?>
      <input type="hidden" name="action" value="pos_update" />
      <input type="hidden" name="id" value="<?= (int)$p['id'] ?>" />
      <div class="modal-header">
        <h5 class="modal-title fw-bold">แก้ไขตำแหน่ง</h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
      </div>
      <div class="modal-body">
        <div class="mb-3">
          <label class="form-label">ชื่อตำแหน่ง <span class="text-danger">*</span></label>
          <input type="text" name="name" class="form-control" value="<?= e($p['name']) ?>" required />
        </div>
        <div class="mb-3">
          <label class="form-label">ลำดับการแสดงผล</label>
          <input type="number" name="sort_order" class="form-control" value="<?= (int)$p['sort_order'] ?>" min="0" />
        </div>
        <div>
          <label class="form-label">สถานะ</label>
          <select name="is_active" class="form-select ita-searchable-select" data-placeholder="เลือกสถานะ...">
            <option value="1" <?= (int)$p['is_active'] === 1 ? 'selected' : '' ?>>ใช้งาน</option>
            <option value="0" <?= (int)$p['is_active'] !== 1 ? 'selected' : '' ?>>ปิดใช้งาน</option>
          </select>
        </div>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-light border" data-bs-dismiss="modal">ยกเลิก</button>
        <button type="submit" class="btn btn-primary">บันทึกการแก้ไข</button>
      </div>
    </form>
  </div>
</div>
<?php endforeach; ?>
<?php endif; ?>

<?php require dirname(__DIR__) . '/components/layout_footer.php';

