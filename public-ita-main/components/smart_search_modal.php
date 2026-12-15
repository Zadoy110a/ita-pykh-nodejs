<?php
declare(strict_types=1);

$searchYears = isset($conn) ? Helpers::getFiscalYears($conn, !Auth::check()) : [];
$orgFull     = isset($conn) ? AppConfig::orgFullTitle($conn) : 'หน่วยงาน';
?>
<div class="modal fade" id="itaSmartSearchModal" tabindex="-1" aria-labelledby="itaSmartSearchLabel" aria-hidden="true">
  <div class="modal-dialog modal-xl modal-dialog-scrollable">
    <div class="modal-content border-0 shadow-lg rounded-sm">
      <div class="modal-header border-bottom bg-white py-3 px-4">
        <div class="d-flex align-items-center gap-2">
          <span class="ita-stat-icon primary" style="width:36px;height:36px;">
            <i data-lucide="search" style="width:18px;height:18px;"></i>
          </span>
          <div>
            <h5 class="modal-title mb-0 fw-bold" id="itaSmartSearchLabel">ค้นหาข้อมูล ITA</h5>
            <div class="text-muted small">ค้นหาเอกสาร ไฟล์แนบ ลิงก์ หมวด MOIT และตัวชี้วัดได้ทุกปีงบประมาณ</div>
          </div>
        </div>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="ปิด"></button>
      </div>

      <div class="modal-body p-4 bg-light">
        <div class="row g-2 mb-3">
          <div class="col-12 col-md-7">
            <div class="input-group">
              <span class="input-group-text bg-white border-end-0">
                <i data-lucide="search" class="text-muted" style="width:17px;height:17px;"></i>
              </span>
              <input type="text" id="itaSmartSearchInput" class="form-control border-start-0 ps-0" placeholder="พิมพ์คำค้น เช่น จัดซื้อจัดจ้าง, MOIT 1, แผนปฏิบัติการ, กฎหมาย..." autocomplete="off" />
              <button type="button" class="btn btn-outline-secondary" id="itaSmartSearchClear" title="ล้างคำค้น">
                <i data-lucide="x" style="width:16px;height:16px;"></i>
              </button>
            </div>
          </div>
          <div class="col-6 col-md-3">
            <select id="itaSmartSearchYear" class="form-select ita-searchable-select" data-placeholder="ทุกปีงบประมาณ">
              <option value="">ทุกปีงบประมาณ</option>
              <?php foreach ($searchYears as $sy): ?>
                <option value="<?= e($sy['year_th']) ?>">ปีงบประมาณ <?= e($sy['year_th']) ?></option>
              <?php endforeach; ?>
            </select>
          </div>
          <div class="col-6 col-md-2">
            <select id="itaSmartSearchType" class="form-select ita-searchable-select" data-placeholder="ทุกประเภท">
              <option value="all">ทุกประเภท</option>
              <option value="file">ไฟล์เอกสาร</option>
              <option value="link">ลิงก์เผยแพร่</option>
              <option value="moit">หมวด MOIT</option>
              <option value="kpi">ตัวชี้วัด</option>
            </select>
          </div>
        </div>

        <div id="itaSmartSearchMeta" class="d-flex align-items-center justify-content-between small text-muted mb-2">
          <span>พิมพ์อย่างน้อย 2 ตัวอักษร หรือเลือกปีงบประมาณเพื่อค้นหา</span>
          <span id="itaSmartSearchCount"></span>
        </div>

        <div id="itaSmartSearchResults" style="min-height:240px;">
          <div class="text-center py-5 text-muted">
            <i data-lucide="file-search" style="width:40px;height:40px;opacity:0.45;" class="mb-2"></i>
            <div class="fw-medium">พิมพ์คำที่ต้องการค้นหาในช่องด้านบน</div>
            <div class="small">รองรับการค้นหาชื่อเอกสาร รหัส MOIT ปีงบประมาณ และชื่อไฟล์</div>
          </div>
        </div>
      </div>

      <div class="modal-footer bg-white border-top py-2 px-4 justify-content-between small text-muted">
        <span>กด <kbd class="ita-kbd">Esc</kbd> เพื่อปิดหน้าต่าง</span>
        <span>ระบบค้นหาข้อมูล ITA &bull; <?= e($orgFull) ?></span>
      </div>
    </div>
  </div>
</div>
