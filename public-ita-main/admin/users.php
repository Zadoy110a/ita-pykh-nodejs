<?php
declare(strict_types=1);

require_once __DIR__ . '/ita_empty_session.php';
if (!Rbac::can($conn, 'user.manage') && !Rbac::can($conn, 'rbac.manage')) {
    Rbac::requirePermission($conn, 'user.manage');
}


if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    Csrf::requireValid(false);
    $act = (string)($_POST['action'] ?? '');

    if ($act === 'create_user') {
        Rbac::requirePermission($conn, 'user.manage');
        $username = trim((string)($_POST['username'] ?? ''));
        $password = (string)($_POST['password'] ?? '');
        $name     = trim((string)($_POST['name'] ?? ''));
        $surname  = trim((string)($_POST['surname'] ?? ''));
        $display  = trim((string)($_POST['display'] ?? ''));
        $dept     = trim((string)($_POST['department'] ?? ''));
        $position = trim((string)($_POST['position'] ?? ''));
        $roleId   = (int)($_POST['role_id'] ?? 3);
        $status   = (($_POST['status'] ?? 'Y') === 'Y') ? 'Y' : 'N';

        if ($username === '' || strlen($password) < 6) {
            Helpers::setFlash('error', 'กรุณาระบุชื่อผู้ใช้งานและรหัสผ่านอย่างน้อย 6 ตัวอักษร');
            Helpers::redirect('users.php');
        }

        $dup = $conn->prepare("SELECT COUNT(*) FROM ita_user WHERE username = :u");
        $dup->execute([':u' => $username]);
        if ((int)$dup->fetchColumn() > 0) {
            Helpers::setFlash('warning', "ชื่อผู้ใช้งาน '{$username}' มีอยู่ในระบบแล้ว");
            Helpers::redirect('users.php');
        }

        $fullname = trim($name . ' ' . $surname);
        if ($display === '') {
            $display = $fullname ?: $username;
        }
        $hash = password_hash($password, PASSWORD_DEFAULT);

        $stmt = $conn->prepare(
            "INSERT INTO ita_user (username, password, name, surname, fullname, display, role, role_id, department, position, status)
             VALUES (:u, :p, :n, :s, :fn, :disp, :r, :rid, :dep, :pos, :st)"
        );
        $stmt->execute([
            ':u'    => $username,
            ':p'    => $hash,
            ':n'    => $name,
            ':s'    => $surname,
            ':fn'   => $fullname,
            ':disp' => $display,
            ':r'    => (string)$roleId,
            ':rid'  => $roleId,
            ':dep'  => $dept,
            ':pos'  => $position,
            ':st'   => $status,
        ]);
        AuditLogger::log($conn, 'CREATE_USER', 'users', (string)$conn->lastInsertId(), "สร้างบัญชีผู้ใช้ {$username} (Role #{$roleId})", null, [
            'username' => $username, 'role_id' => $roleId, 'department' => $dept,
        ]);
        Helpers::setFlash('success', "เพิ่มผู้ใช้งาน '{$username}' เรียบร้อยแล้ว");
        Helpers::redirect('users.php');
    }

    if ($act === 'update_user') {
        Rbac::requirePermission($conn, 'user.manage');
        $id       = (int)($_POST['id'] ?? 0);
        $name     = trim((string)($_POST['name'] ?? ''));
        $surname  = trim((string)($_POST['surname'] ?? ''));
        $display  = trim((string)($_POST['display'] ?? ''));
        $dept     = trim((string)($_POST['department'] ?? ''));
        $position = trim((string)($_POST['position'] ?? ''));
        $roleId   = (int)($_POST['role_id'] ?? 2);
        $status   = (($_POST['status'] ?? 'Y') === 'Y') ? 'Y' : 'N';
        $newPass  = (string)($_POST['new_password'] ?? '');

        if ($id === (int)$_SESSION['id'] && $status !== 'Y') {
            Helpers::setFlash('warning', 'ไม่สามารถระงับการใช้งานบัญชีของตนเองได้');
            Helpers::redirect('users.php');
        }

        $fullname = trim($name . ' ' . $surname);
        if ($newPass !== '') {
            if (strlen($newPass) < 6) {
                Helpers::setFlash('error', 'รหัสผ่านใหม่ต้องมีความยาวอย่างน้อย 6 ตัวอักษร');
                Helpers::redirect('users.php');
            }
            $stmt = $conn->prepare(
                "UPDATE ita_user SET name=:n, surname=:s, fullname=:fn, display=:disp, role=:r, role_id=:rid, department=:dep, position=:pos, status=:st, password=:p, failed_attempts=0, locked_until=NULL WHERE id=:id"
            );
            $stmt->execute([
                ':id'   => $id, ':n' => $name, ':s' => $surname, ':fn' => $fullname, ':disp' => $display,
                ':r'    => (string)$roleId, ':rid' => $roleId, ':dep' => $dept, ':pos' => $position,
                ':st'   => $status, ':p' => password_hash($newPass, PASSWORD_DEFAULT),
            ]);
        } else {
            $stmt = $conn->prepare(
                "UPDATE ita_user SET name=:n, surname=:s, fullname=:fn, display=:disp, role=:r, role_id=:rid, department=:dep, position=:pos, status=:st, failed_attempts=0, locked_until=NULL WHERE id=:id"
            );
            $stmt->execute([
                ':id'   => $id, ':n' => $name, ':s' => $surname, ':fn' => $fullname, ':disp' => $display,
                ':r'    => (string)$roleId, ':rid' => $roleId, ':dep' => $dept, ':pos' => $position, ':st' => $status,
            ]);
        }

        AuditLogger::log($conn, 'UPDATE_USER', 'users', (string)$id, "อัปเดตข้อมูลบัญชีผู้ใช้ ID #{$id}", null, [
            'role_id' => $roleId, 'status' => $status, 'password_changed' => ($newPass !== ''),
        ]);
        Helpers::setFlash('success', 'บันทึกข้อมูลผู้ใช้งานเรียบร้อยแล้ว');
        Helpers::redirect('users.php');
    }

    if ($act === 'save_rbac') {
        Rbac::requirePermission($conn, 'rbac.manage');
        $matrix = $_POST['perms'] ?? [];
        if (!is_array($matrix)) {
            $matrix = [];
        }

        $rolesAll = $conn->query("SELECT id FROM ita_roles")->fetchAll(PDO::FETCH_COLUMN);
        $conn->beginTransaction();
        try {
            $del = $conn->prepare("DELETE FROM ita_role_permissions WHERE role_id = :rid");
            $ins = $conn->prepare("INSERT IGNORE INTO ita_role_permissions (role_id, permission_id) VALUES (:rid, :pid)");
            foreach ($rolesAll as $rid) {
                $ridInt = (int)$rid;
                if ($ridInt === 1) {
                    continue; 
                }
                $del->execute([':rid' => $ridInt]);
                $selectedPids = $matrix[$ridInt] ?? [];
                if (is_array($selectedPids)) {
                    foreach ($selectedPids as $pid) {
                        $ins->execute([':rid' => $ridInt, ':pid' => (int)$pid]);
                    }
                }
            }
            $conn->commit();
            Rbac::clearCache();
            AuditLogger::log($conn, 'UPDATE_RBAC_MATRIX', 'rbac', null, 'ปรับปรุงตารางกำหนดสิทธิ์ RBAC ของบทบาทผู้ใช้งาน');
            Helpers::setFlash('success', 'บันทึกการกำหนดสิทธิ์การใช้งานเรียบร้อยแล้ว');
        } catch (Throwable $e) {
            $conn->rollBack();
            Helpers::setFlash('error', 'ไม่สามารถบันทึกสิทธิ์การใช้งานได้');
        }
        Helpers::redirect('users.php#rbac-matrix');
    }
}

$users = $conn->query(
    "SELECT u.*, r.name_th AS role_name, r.code AS role_code
     FROM ita_user u
     LEFT JOIN ita_roles r ON r.id = COALESCE(u.role_id, CAST(u.role AS UNSIGNED))
     ORDER BY u.id ASC"
)->fetchAll();

$roles = $conn->query("SELECT * FROM ita_roles ORDER BY id ASC")->fetchAll();
$permissions = $conn->query("SELECT * FROM ita_permissions ORDER BY id ASC")->fetchAll();
$rpRows = $conn->query("SELECT role_id, permission_id FROM ita_role_permissions")->fetchAll();
$rpMap = [];
foreach ($rpRows as $rp) {
    $rpMap[(int)$rp['role_id']][(int)$rp['permission_id']] = true;
}
$departments = Helpers::getDepartments($conn);
$positions   = Helpers::getPositions($conn);
$canMaster   = Rbac::can($conn, 'master.manage') || Rbac::can($conn, 'user.manage');

$pageTitle   = 'จัดการผู้ใช้งาน';
$basePath    = '../';
$activeMenu  = 'users';
$isAdminArea = true;

require dirname(__DIR__) . '/components/layout_head.php';
require dirname(__DIR__) . '/components/layout_sidebar.php';
require dirname(__DIR__) . '/components/layout_navbar.php';
?>

<div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-4">
  <div>
    <h1 class="h4 fw-bold mb-1">จัดการผู้ใช้งานและสิทธิ์การเข้าใช้งาน</h1>
    <div class="small text-muted">เพิ่ม แก้ไขบัญชีเจ้าหน้าที่ กำหนดกลุ่มผู้ใช้งาน และตั้งค่าสิทธิ์การเข้าถึงแต่ละเมนู</div>
  </div>
  <div class="ita-action-group">
    <?php if ($canMaster): ?>
      <a href="master_data.php" class="btn btn-outline-primary">
        <i data-lucide="database" style="width:16px;height:16px;"></i> จัดการกลุ่มงาน / กลุ่มผู้ใช้ / ตำแหน่ง
      </a>
    <?php endif; ?>
    <?php if (Rbac::can($conn, 'user.manage')): ?>
      <button class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#addUserModal">
        <i data-lucide="user-plus" style="width:16px;height:16px;"></i> เพิ่มผู้ใช้งานใหม่
      </button>
    <?php endif; ?>
  </div>
</div>


<div class="ita-card mb-4">
  <div class="ita-card-header">
    <h2 class="h6 mb-0 fw-bold d-flex align-items-center gap-2">
      <i data-lucide="users" class="text-primary" style="width:18px;height:18px;"></i>
      บัญชีผู้ใช้งานในระบบ (<?= count($users) ?> บัญชี)
    </h2>
  </div>
  <div class="ita-card-body p-0">
    <div class="ita-table-container border-0">
      <table class="table ita-table align-middle">
        <thead>
          <tr>
            <th class="text-nowrap">ชื่อผู้ใช้งาน</th>
            <th class="text-nowrap">ชื่อแสดงผล / ชื่อ-นามสกุล</th>
            <th class="text-nowrap">กลุ่มงาน / หน่วยงาน</th>
            <th class="text-nowrap" style="width:170px;">บทบาท (Role)</th>
            <th class="text-nowrap">เข้าสู่ระบบล่าสุด</th>
            <th class="text-nowrap" style="width:115px;">สถานะ</th>
            <th class="text-nowrap text-center" style="width:90px;">จัดการ</th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($users as $u): ?>
            <tr>
              <td class="text-nowrap fw-semibold text-dark"><?= e($u['username']) ?></td>
              <td class="text-nowrap">
                <div class="fw-medium text-dark"><?= e($u['display'] ?: $u['username']) ?></div>
                <?php if (!empty($u['fullname'])): ?>
                  <div class="small text-muted"><?= e($u['fullname']) ?></div>
                <?php endif; ?>
              </td>
              <td class="text-nowrap"><?= e($u['department'] ?: '-') ?></td>
              <td class="text-nowrap">
                <span class="badge <?= ((int)($u['role_id'] ?? $u['role']) === 1) ? 'badge-soft-navy' : 'badge-soft-primary' ?> w-100">
                  <?= e($u['role_name'] ?: ('Role ' . $u['role'])) ?>
                </span>
              </td>
              <td class="text-nowrap small"><?= e(ThaiDate::dateTime((string)($u['last_login_at'] ?? ''))) ?></td>
              <td class="text-nowrap">
                <?php if (($u['status'] ?? 'N') === 'Y'): ?>
                  <span class="badge badge-soft-success w-100">ใช้งานปกติ</span>
                <?php else: ?>
                  <span class="badge badge-soft-danger w-100">ระงับสิทธิ์</span>
                <?php endif; ?>
              </td>
              <td class="text-nowrap text-center">
                <button type="button" class="btn btn-sm ita-btn-icon btn-light border text-primary" data-bs-toggle="modal" data-bs-target="#editUserModal<?= (int)$u['id'] ?>" title="แก้ไขบัญชี">
                  <i data-lucide="pencil" style="width:14px;height:14px;"></i>
                </button>
              </td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  </div>
</div>


<?php if (Rbac::can($conn, 'rbac.manage')): ?>
<div class="ita-card" id="rbac-matrix">
  <form method="post" action="users.php">
    <?= Csrf::field() ?>
    <input type="hidden" name="action" value="save_rbac" />
    <div class="ita-card-header">
      <div>
        <h2 class="h6 mb-0 fw-bold d-flex align-items-center gap-2">
          <i data-lucide="shield-check" class="text-primary" style="width:18px;height:18px;"></i>
          กำหนดสิทธิ์การใช้งานแยกตามกลุ่มผู้ใช้งาน
        </h2>
        <div class="small text-muted">กลุ่มผู้ดูแลระบบสูงสุดสามารถใช้งานได้ทุกส่วนโดยอัตโนมัติ</div>
      </div>
      <button type="submit" class="btn btn-primary btn-sm">
        <i data-lucide="save" style="width:15px;height:15px;"></i> บันทึกสิทธิ์การใช้งาน
      </button>
    </div>
    <div class="ita-card-body p-0">
      <div class="ita-table-container border-0">
        <table class="table ita-table align-middle">
          <thead>
            <tr>
              <th class="text-nowrap">รายการสิทธิ์การใช้งาน</th>
              <?php foreach ($roles as $r): ?>
                <th class="text-nowrap text-center"><?= e($r['name_th']) ?></th>
              <?php endforeach; ?>
            </tr>
          </thead>
          <tbody>
            <?php foreach ($permissions as $p): ?>
              <tr>
                <td class="text-nowrap fw-medium text-dark"><?= e($p['label_th']) ?></td>
                <?php foreach ($roles as $r): ?>
                  <?php
                    $rid = (int)$r['id'];
                    $pid = (int)$p['id'];
                    $checked = ($rid === 1) || !empty($rpMap[$rid][$pid]);
                  ?>
                  <td class="text-center">
                    <input class="form-check-input" type="checkbox"
                           name="perms[<?= $rid ?>][]" value="<?= $pid ?>"
                           <?= $checked ? 'checked' : '' ?>
                           <?= $rid === 1 ? 'disabled' : '' ?> />
                  </td>
                <?php endforeach; ?>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    </div>
  </form>
</div>
<?php endif; ?>


<?php foreach ($users as $u): ?>
<div class="modal fade" id="editUserModal<?= (int)$u['id'] ?>" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-lg">
    <form method="post" action="users.php" class="modal-content rounded-sm">
      <?= Csrf::field() ?>
      <input type="hidden" name="action" value="update_user" />
      <input type="hidden" name="id" value="<?= (int)$u['id'] ?>" />
      <div class="modal-header">
        <h5 class="modal-title fw-bold">แก้ไขผู้ใช้งาน: <?= e($u['username']) ?></h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
      </div>
      <div class="modal-body">
        <div class="row g-3">
          <div class="col-md-6">
            <label class="form-label">ชื่อ</label>
            <input type="text" name="name" class="form-control" value="<?= e($u['name'] ?? '') ?>" />
          </div>
          <div class="col-md-6">
            <label class="form-label">นามสกุล</label>
            <input type="text" name="surname" class="form-control" value="<?= e($u['surname'] ?? '') ?>" />
          </div>
          <div class="col-md-6">
            <label class="form-label">ชื่อที่แสดงในระบบ</label>
            <input type="text" name="display" class="form-control" value="<?= e($u['display'] ?? '') ?>" required />
          </div>
          <div class="col-md-6">
            <label class="form-label">กลุ่มงาน / ฝ่าย</label>
            <select name="department" class="form-select ita-searchable-select" data-placeholder="เลือกกลุ่มงาน...">
              <option value="">-- เลือกกลุ่มงาน --</option>
              <?php
                $uDep = (string)($u['department'] ?? '');
                $depFound = false;
                foreach ($departments as $d):
                  $sel = ($uDep === $d['name']);
                  if ($sel) { $depFound = true; }
              ?>
                <option value="<?= e($d['name']) ?>" <?= $sel ? 'selected' : '' ?>><?= e($d['name']) ?></option>
              <?php endforeach; ?>
              <?php if ($uDep !== '' && !$depFound): ?>
                <option value="<?= e($uDep) ?>" selected><?= e($uDep) ?></option>
              <?php endif; ?>
            </select>
          </div>
          <div class="col-md-6">
            <label class="form-label">กลุ่มผู้ใช้งาน</label>
            <select name="role_id" class="form-select ita-searchable-select">
              <?php foreach ($roles as $r): ?>
                <option value="<?= (int)$r['id'] ?>" <?= ((int)($u['role_id'] ?? $u['role']) === (int)$r['id']) ? 'selected' : '' ?>>
                  <?= e($r['name_th']) ?>
                </option>
              <?php endforeach; ?>
            </select>
          </div>
          <div class="col-md-6">
            <label class="form-label">สถานะบัญชี</label>
            <select name="status" class="form-select ita-searchable-select" data-placeholder="เลือกสถานะบัญชี...">
              <option value="Y" <?= ($u['status'] === 'Y') ? 'selected' : '' ?>>ใช้งานปกติ</option>
              <option value="N" <?= ($u['status'] !== 'Y') ? 'selected' : '' ?>>ระงับการใช้งาน</option>
            </select>
          </div>
          <div class="col-md-6">
            <label class="form-label">ตำแหน่ง</label>
            <select name="position" class="form-select ita-searchable-select" data-placeholder="เลือกตำแหน่ง...">
              <option value="">-- เลือกตำแหน่ง --</option>
              <?php
                $uPos = (string)($u['position'] ?? '');
                $posFound = false;
                foreach ($positions as $pos):
                  $sel = ($uPos === $pos['name']);
                  if ($sel) { $posFound = true; }
              ?>
                <option value="<?= e($pos['name']) ?>" <?= $sel ? 'selected' : '' ?>><?= e($pos['name']) ?></option>
              <?php endforeach; ?>
              <?php if ($uPos !== '' && !$posFound): ?>
                <option value="<?= e($uPos) ?>" selected><?= e($uPos) ?></option>
              <?php endif; ?>
            </select>
          </div>
          <div class="col-md-6">
            <label class="form-label">เปลี่ยนรหัสผ่านใหม่ (เว้นว่างหากไม่เปลี่ยน)</label>
            <input type="password" name="new_password" class="form-control" minlength="6" placeholder="อย่างน้อย 6 ตัวอักษร" />
          </div>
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


<div class="modal fade" id="addUserModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-lg">
    <form method="post" action="users.php" class="modal-content rounded-sm">
      <?= Csrf::field() ?>
      <input type="hidden" name="action" value="create_user" />
      <div class="modal-header">
        <h5 class="modal-title fw-bold">เพิ่มบัญชีผู้ใช้งานใหม่</h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
      </div>
      <div class="modal-body">
        <div class="row g-3">
          <div class="col-md-6">
            <label class="form-label">ชื่อผู้ใช้งาน <span class="text-danger">*</span></label>
            <input type="text" name="username" class="form-control" placeholder="ระบุชื่อบัญชีเข้าสู่ระบบ" required />
          </div>
          <div class="col-md-6">
            <label class="form-label">รหัสผ่าน <span class="text-danger">*</span></label>
            <input type="password" name="password" class="form-control" minlength="6" placeholder="อย่างน้อย 6 ตัวอักษร" required />
          </div>
          <div class="col-md-6">
            <label class="form-label">ชื่อ</label>
            <input type="text" name="name" class="form-control" />
          </div>
          <div class="col-md-6">
            <label class="form-label">นามสกุล</label>
            <input type="text" name="surname" class="form-control" />
          </div>
          <div class="col-md-6">
            <label class="form-label">ชื่อที่แสดงในระบบ</label>
            <input type="text" name="display" class="form-control" placeholder="เช่น เจ้าหน้าที่ประจำกลุ่มงาน" />
          </div>
          <div class="col-md-6">
            <label class="form-label">กลุ่มงาน / ฝ่าย</label>
            <select name="department" class="form-select ita-searchable-select" data-placeholder="เลือกกลุ่มงาน...">
              <option value="">-- เลือกกลุ่มงาน --</option>
              <?php foreach ($departments as $d): ?>
                <option value="<?= e($d['name']) ?>"><?= e($d['name']) ?></option>
              <?php endforeach; ?>
            </select>
          </div>
          <div class="col-md-6">
            <label class="form-label">กลุ่มผู้ใช้งาน</label>
            <select name="role_id" class="form-select ita-searchable-select">
              <?php foreach ($roles as $r): ?>
                <option value="<?= (int)$r['id'] ?>" <?= ((int)$r['id'] === 3) ? 'selected' : '' ?>><?= e($r['name_th']) ?></option>
              <?php endforeach; ?>
            </select>
          </div>
          <div class="col-md-6">
            <label class="form-label">ตำแหน่ง</label>
            <select name="position" class="form-select ita-searchable-select" data-placeholder="เลือกตำแหน่ง...">
              <option value="">-- เลือกตำแหน่ง --</option>
              <?php foreach ($positions as $pos): ?>
                <option value="<?= e($pos['name']) ?>"><?= e($pos['name']) ?></option>
              <?php endforeach; ?>
            </select>
          </div>
        </div>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-light border" data-bs-dismiss="modal">ยกเลิก</button>
        <button type="submit" class="btn btn-primary">สร้างบัญชีผู้ใช้งาน</button>
      </div>
    </form>
  </div>
</div>

<?php require dirname(__DIR__) . '/components/layout_footer.php';

