<?php
declare(strict_types=1);


function renderAdminItaWorkspace(PDO $conn, array $opts): array
{
    $selectedYear = (string)($opts['year'] ?? Helpers::getDefaultFiscalYear($conn));
    $selectedDep  = trim((string)($opts['dep'] ?? ''));
    $selectedKpi  = (int)($opts['kpi_id'] ?? 0);
    $viewMode     = (($opts['view'] ?? 'accordion') === 'table') ? 'table' : 'accordion';
    $tablePage    = max(1, (int)($opts['page'] ?? 1));
    $perPage      = in_array((int)($opts['per_page'] ?? 25), [10, 25, 50, 100], true) ? (int)($opts['per_page'] ?? 25) : 25;

    $canKpiManage  = Rbac::can($conn, 'kpi.manage');
    $canKpiDelete  = Rbac::can($conn, 'kpi.delete');
    $canMoitManage = Rbac::can($conn, 'moit.manage');
    $canMoitDelete = Rbac::can($conn, 'moit.delete');
    $canItaUpload  = Rbac::can($conn, 'ita.upload');
    $canItaEdit    = Rbac::can($conn, 'ita.edit');
    $canItaDelete  = Rbac::can($conn, 'ita.delete');

    $kpiSql = "SELECT * FROM ita_kpi WHERE year = :y";
    $kpiParams = [':y' => $selectedYear];
    if ($selectedDep !== '') {
        $kpiSql .= " AND main_dep = :dep";
        $kpiParams[':dep'] = $selectedDep;
    }
    if ($selectedKpi > 0) {
        $kpiSql .= " AND id = :kid";
        $kpiParams[':kid'] = $selectedKpi;
    }
    $stmtKpi = $conn->prepare($kpiSql);
    $stmtKpi->execute($kpiParams);
    $kpis = NaturalSorter::sortKpis($stmtKpi->fetchAll());

    $moitsByKpi     = [];
    $itemsByMoit    = [];
    $flatTableItems = [];
    $allMoitsList   = [];
    $allKpisList    = [];
    $missingMoits   = [];
    $missingFiles   = 0;
    $uploadDir      = FileUploader::uploadDir();

    if (!empty($kpis)) {
        $kpiIds = array_map(function ($r) {
            return (int)$r['id'];
        }, $kpis);
        $inKpi = implode(',', array_fill(0, count($kpiIds), '?'));
        $stmtMoit = $conn->prepare("SELECT * FROM ita_moit WHERE CAST(kpi AS UNSIGNED) IN ({$inKpi})");
        $stmtMoit->execute($kpiIds);
        $allMoits = NaturalSorter::sortMoits($stmtMoit->fetchAll());

        $moitIds = [];
        foreach ($allMoits as $m) {
            $kid = (int)$m['kpi'];
            $mid = (int)$m['id'];
            $moitsByKpi[$kid][] = $m;
            $moitIds[] = $mid;
        }
        foreach ($moitsByKpi as $kid => $mList) {
            $moitsByKpi[$kid] = NaturalSorter::sortMoits($mList);
        }

        if (!empty($moitIds)) {
            $inMoit = implode(',', array_fill(0, count($moitIds), '?'));
            $stmtItems = $conn->prepare("SELECT * FROM ita WHERE moit IN ({$inMoit})");
            $stmtItems->execute($moitIds);
            $rawByMoit = [];
            foreach ($stmtItems->fetchAll() as $it) {
                $rawByMoit[(int)$it['moit']][] = $it;
            }
            foreach ($rawByMoit as $mid => $list) {
                $itemsByMoit[$mid] = NaturalSorter::sortItaItems($list);
            }
        }

        $mSeq = 1;
        foreach ($kpis as $k) {
            $kid = (int)$k['id'];
            $allKpisList[] = [
                'id'   => $kid,
                'text' => (string)$k['kpi'] . (!empty($k['moit_ref']) ? (' (' . $k['moit_ref'] . ')') : ''),
            ];
            foreach (($moitsByKpi[$kid] ?? []) as $m) {
                $mid = (int)$m['id'];
                $allMoitsList[] = ['id' => $mid, 'moit' => trim((string)$m['moit']), 'kpi' => $kid];
                $mItems = $itemsByMoit[$mid] ?? [];
                $evidenceCnt = 0;

                foreach ($mItems as $it) {
                    $hasFile  = !empty($it['filetype']) && !empty($it['fileita']);
                    $safeLink = Helpers::sanitizeUrl((string)($it['filelink'] ?? ''));
                    if ($hasFile) {
                        $evidenceCnt++;
                        $fp = $uploadDir . DIRECTORY_SEPARATOR . basename((string)$it['fileita']);
                        if (!is_file($fp)) {
                            $missingFiles++;
                        }
                    } elseif ($safeLink !== '') {
                        $evidenceCnt++;
                    }
                    $flatTableItems[] = array_merge($it, [
                        '_moit_name' => trim((string)$m['moit']),
                        '_kpi_id'    => $kid,
                        '_kpi_name'  => (string)$k['kpi'],
                        '_main_dep'  => (string)($k['main_dep'] ?? '-'),
                    ]);
                }

                if ($evidenceCnt === 0) {
                    $missingMoits[] = [
                        'id'     => $mid,
                        'kpi_id' => $kid,
                        'badge'  => NaturalSorter::extractMoitBadge((string)$m['moit'], $mSeq),
                        'moit'   => trim((string)$m['moit']),
                        'year'   => (string)$k['year'],
                    ];
                }
                $mSeq++;
            }
        }
    }

    $totalTableRows = count($flatTableItems);
    $totalPages     = max(1, (int)ceil($totalTableRows / $perPage));
    $tablePage      = min($tablePage, $totalPages);
    $pagedItems     = array_slice($flatTableItems, ($tablePage - 1) * $perPage, $perPage);

    ob_start();
    
    if (!empty($missingMoits) || $missingFiles > 0): ?>
      <div class="alert alert-warning border rounded-sm mb-3 py-2 px-3">
        <div class="d-flex flex-wrap align-items-center justify-content-between gap-2">
          <div class="small">
            <i data-lucide="alert-circle" style="width:16px;height:16px;" class="me-1"></i>
            <?php if (!empty($missingMoits)): ?>
              <strong>พบ <?= count($missingMoits) ?> หมวด MOIT ที่ยังไม่มีไฟล์หรือลิงก์เผยแพร่</strong>
            <?php endif; ?>
            <?php if ($missingFiles > 0): ?>
              <span class="ms-2 text-danger fw-semibold">(พบ <?= $missingFiles ?> รายการที่ไม่พบไฟล์บนเซิร์ฟเวอร์)</span>
            <?php endif; ?>
          </div>
          <?php if (!empty($missingMoits) && $canItaUpload): ?>
            <div class="ita-badge-group">
              <?php foreach (array_slice($missingMoits, 0, 8) as $mm): ?>
                <button type="button" class="btn btn-sm btn-light border"
                        data-ita-modal="ita-add"
                        data-kpi-id="<?= (int)$mm['kpi_id'] ?>"
                        data-moit-id="<?= (int)$mm['id'] ?>"
                        data-moit-name="<?= e($mm['moit']) ?>"
                        data-year="<?= e($mm['year']) ?>"
                        data-next-sort="1"
                        title="คลิกเพื่ออัปโหลดเอกสารให้ <?= e($mm['badge']) ?>">
                  <i data-lucide="upload" style="width:12px;height:12px;"></i>
                  <span><?= e($mm['badge']) ?></span>
                </button>
              <?php endforeach; ?>
            </div>
          <?php endif; ?>
        </div>
      </div>
    <?php endif;

    if (empty($kpis)): ?>
      <div class="text-center py-5 text-muted">
        <i data-lucide="folder-plus" style="width:44px;height:44px;opacity:0.4;" class="mb-2"></i>
        <div class="fw-semibold text-dark">ยังไม่มีตัวชี้วัดในปีงบประมาณ <?= e($selectedYear) ?></div>
        <div class="small mt-1 mb-3">กดปุ่ม "เพิ่มตัวชี้วัด" เพื่อสร้างรายการใหม่ หรือคัดลอกโครงสร้างจากปีงบประมาณก่อนได้ทันที</div>
        <?php if ($canKpiManage): ?>
          <button type="button" class="btn btn-primary btn-sm" data-ita-modal="kpi-add" data-year="<?= e($selectedYear) ?>">
            <i data-lucide="plus" style="width:15px;height:15px;"></i> เพิ่มตัวชี้วัดใหม่
          </button>
        <?php endif; ?>
      </div>
    <?php elseif ($viewMode === 'accordion'): ?>
      <div class="accordion ita-accordion" id="itaAdminAccordion">
        <?php foreach ($kpis as $idx => $kpi): ?>
          <?php
            $kid = (int)$kpi['id'];
            $kpiMoits = $moitsByKpi[$kid] ?? [];
            $kpiDocTotal = 0;
            foreach ($kpiMoits as $km) {
                $kpiDocTotal += count($itemsByMoit[(int)$km['id']] ?? []);
            }
            $isOpen = ($idx === 0 || ($kpi['show'] ?? '') === 'show' || $selectedKpi > 0);
            $kpiPayload = json_encode([
                'id'         => $kid,
                'kpi'        => (string)$kpi['kpi'],
                'year'       => (string)$kpi['year'],
                'moit_ref'   => (string)($kpi['moit_ref'] ?? ''),
                'main_dep'   => (string)($kpi['main_dep'] ?? ''),
                'sort_order' => (int)($kpi['sort_order'] ?? 0),
            ], JSON_UNESCAPED_UNICODE);
          ?>
          <div class="accordion-item" data-kpi-item="<?= $kid ?>">
            <div class="ita-kpi-header-bar">
              <button class="ita-kpi-toggle" type="button"
                      data-bs-toggle="collapse" data-bs-target="#adminKpi<?= $kid ?>"
                      aria-expanded="<?= $isOpen ? 'true' : 'false' ?>" aria-controls="adminKpi<?= $kid ?>">
                <i data-lucide="chevron-down" class="ita-chevron-icon text-primary" style="width:18px;height:18px;"></i>
                <span class="badge badge-soft-primary flex-shrink-0"><?= e($kpi['moit_ref'] ?: 'KPI') ?></span>
                <span class="text-dark fw-semibold"><?= e($kpi['kpi']) ?></span>
                <span class="badge badge-soft-muted fw-normal flex-shrink-0"><?= e($kpi['main_dep'] ?: 'คณะกรรมการ ITA') ?></span>
                <span class="badge badge-soft-success fw-normal flex-shrink-0"><?= $kpiDocTotal ?> รายการ</span>
              </button>

              <div class="ita-action-group flex-shrink-0">
                <?php if ($canMoitManage): ?>
                  <button type="button" class="btn btn-sm btn-soft-primary"
                          data-ita-modal="moit-add"
                          data-kpi-id="<?= $kid ?>"
                          data-kpi-name="<?= e($kpi['kpi']) ?>"
                          data-year="<?= e($kpi['year']) ?>">
                    <i data-lucide="folder-plus" style="width:14px;height:14px;"></i>
                    <span>เพิ่ม MOIT</span>
                  </button>
                <?php endif; ?>
                <?php if ($canKpiManage): ?>
                  <button type="button" class="btn btn-sm ita-btn-icon btn-light border text-primary"
                          title="แก้ไขตัวชี้วัด"
                          data-ita-modal="kpi-edit"
                          data-record='<?= e($kpiPayload) ?>'>
                    <i data-lucide="pencil" style="width:14px;height:14px;"></i>
                  </button>
                <?php endif; ?>
                <?php if ($canKpiDelete): ?>
                  <button type="button" class="btn btn-sm ita-btn-icon btn-light border text-danger"
                          title="ลบตัวชี้วัด"
                          data-ita-ajax-delete="kpi_delete"
                          data-record-id="<?= $kid ?>"
                          data-confirm-title="ยืนยันลบตัวชี้วัด?"
                          data-confirm-text="ต้องการลบ '<?= e($kpi['kpi']) ?>' ใช่หรือไม่?">
                    <i data-lucide="trash-2" style="width:14px;height:14px;"></i>
                  </button>
                <?php endif; ?>
              </div>
            </div>

            <div id="adminKpi<?= $kid ?>" class="collapse <?= $isOpen ? 'show' : '' ?>" data-kpi-collapse="<?= $kid ?>">
              <div class="p-3 bg-light">
                <?php if (empty($kpiMoits)): ?>
                  <div class="text-muted small py-2 text-start">ยังไม่มีหมวดหมู่ MOIT — กดปุ่ม "เพิ่ม MOIT" ด้านบนเพื่อเริ่มต้น</div>
                <?php else: ?>
                  <?php foreach ($kpiMoits as $moit): ?>
                    <?php
                      $mid = (int)$moit['id'];
                      $moitItems = $itemsByMoit[$mid] ?? [];
                      $maxTopNum = 0;
                      foreach ($moitItems as $mi) {
                          $t = NaturalSorter::toTuple(NaturalSorter::resolveItaCode($mi));
                          if (!empty($t) && $t[0] > $maxTopNum) {
                              $maxTopNum = $t[0];
                          }
                      }
                      $nextSortCode = (string)($maxTopNum + 1);
                      $moitClean = trim((string)$moit['moit']);
                      $moitPayload = json_encode([
                          'id'         => $mid,
                          'kpi'        => $kid,
                          'year'       => (string)$kpi['year'],
                          'moit'       => $moitClean,
                          'sort_order' => (int)($moit['sort_order'] ?? 0),
                      ], JSON_UNESCAPED_UNICODE);
                    ?>
                    <div class="ita-moit-card" data-moit-item="<?= $mid ?>">
                      <div class="ita-moit-header flex-wrap">
                        <div class="ita-moit-toggle" data-bs-toggle="collapse" data-bs-target="#adminMoit<?= $mid ?>" role="button" aria-expanded="false">
                          <i data-lucide="folder-open" class="text-primary mt-1 flex-shrink-0" style="width:17px;height:17px;"></i>
                          <div>
                            <div class="fw-semibold text-dark"><?= nl2br(e($moitClean)) ?></div>
                            <div class="small text-muted"><?= count($moitItems) ?> รายการเอกสารและลิงก์</div>
                          </div>
                        </div>

                        <div class="ita-action-group flex-shrink-0">
                          <?php if ($canItaUpload): ?>
                            <button type="button" class="btn btn-sm btn-primary"
                                    data-ita-modal="ita-add"
                                    data-kpi-id="<?= $kid ?>"
                                    data-moit-id="<?= $mid ?>"
                                    data-moit-name="<?= e($moitClean) ?>"
                                    data-year="<?= e($kpi['year']) ?>"
                                    data-next-sort="<?= e($nextSortCode) ?>">
                              <i data-lucide="upload" style="width:14px;height:14px;"></i>
                              <span>อัปโหลดไฟล์</span>
                            </button>
                          <?php endif; ?>
                          <button type="button" class="btn btn-sm ita-btn-icon btn-light border"
                                  data-copy-public-link="../index.php?year=<?= urlencode((string)$kpi['year']) ?>#moit-<?= $mid ?>"
                                  title="คัดลอกลิงก์หน้าสาธารณะของหมวดนี้">
                            <i data-lucide="link-2" style="width:14px;height:14px;"></i>
                          </button>
                          <?php if ($canMoitManage): ?>
                            <button type="button" class="btn btn-sm ita-btn-icon btn-light border text-primary"
                                    title="แก้ไขหมวด MOIT"
                                    data-ita-modal="moit-edit"
                                    data-record='<?= e($moitPayload) ?>'>
                              <i data-lucide="pencil" style="width:14px;height:14px;"></i>
                            </button>
                          <?php endif; ?>
                          <?php if ($canMoitDelete): ?>
                            <button type="button" class="btn btn-sm ita-btn-icon btn-light border text-danger"
                                    title="ลบหมวด MOIT"
                                    data-ita-ajax-delete="moit_delete"
                                    data-record-id="<?= $mid ?>"
                                    data-kpi-id="<?= $kid ?>"
                                    data-confirm-title="ยืนยันลบหมวด MOIT?"
                                    data-confirm-text="ต้องการลบหมวด MOIT นี้ใช่หรือไม่?">
                              <i data-lucide="trash-2" style="width:14px;height:14px;"></i>
                            </button>
                          <?php endif; ?>
                        </div>
                      </div>

                      <div id="adminMoit<?= $mid ?>" class="collapse" data-moit-collapse="<?= $mid ?>">
                        <?php if (empty($moitItems)): ?>
                          <div class="p-3 text-muted small text-start">ยังไม่มีเอกสารในหมวดนี้ — กดปุ่ม "อัปโหลดไฟล์" เพื่อเพิ่มรายการ</div>
                        <?php else: ?>
                          <ul class="ita-doc-list">
                            <?php foreach ($moitItems as $doc): ?>
                              <?php
                                $hasFile   = !empty($doc['filetype']) && !empty($doc['fileita']);
                                $safeLink  = Helpers::sanitizeUrl((string)($doc['filelink'] ?? ''));
                                $isHeading = ($doc['heading'] ?? 'N') === 'Y';
                                $itemCode  = NaturalSorter::resolveItaCode($doc);
                                $fileMissing = $hasFile && !is_file($uploadDir . DIRECTORY_SEPARATOR . basename((string)$doc['fileita']));
                                $docPayload = json_encode([
                                    'id'        => (int)$doc['id'],
                                    'kpi_id'    => $kid,
                                    'moit'      => $mid,
                                    'moit_name' => $moitClean,
                                    'year'      => (string)$doc['year'],
                                    'topic'     => (string)$doc['topic'],
                                    'sort_code' => $itemCode,
                                    'filelink'  => (string)($doc['filelink'] ?? ''),
                                    'heading'   => $isHeading ? 'Y' : 'N',
                                    'has_file'  => $hasFile,
                                    'filename'  => (string)($doc['filename'] ?: $doc['fileita']),
                                    'file_size' => $hasFile ? Helpers::formatBytes((int)($doc['file_size'] ?? 0)) : '',
                                ], JSON_UNESCAPED_UNICODE);
                              ?>
                              <li class="ita-doc-item <?= $isHeading ? 'is-heading' : '' ?>" data-ita-item="<?= (int)$doc['id'] ?>">
                                <div class="flex-grow-1" style="min-width:0;">
                                  <div class="d-flex align-items-start gap-2">
                                    <span class="badge badge-soft-muted flex-shrink-0"><?= e($itemCode !== '' ? $itemCode : '-') ?></span>
                                    <div class="text-start">
                                      <?php if ($hasFile): ?>
                                        <a class="ita-doc-link" href="../download.php?id=<?= (int)$doc['id'] ?>" target="_blank" rel="noopener noreferrer">
                                          <i data-lucide="file-text" class="text-danger mt-1 flex-shrink-0" style="width:16px;height:16px;"></i>
                                          <span><?= e($doc['topic']) ?></span>
                                        </a>
                                      <?php elseif ($safeLink !== ''): ?>
                                        <a class="ita-doc-link text-primary" href="<?= e($safeLink) ?>" target="_blank" rel="noopener noreferrer">
                                          <i data-lucide="external-link" class="text-primary mt-1 flex-shrink-0" style="width:16px;height:16px;"></i>
                                          <span><?= e($doc['topic']) ?></span>
                                        </a>
                                      <?php else: ?>
                                        <span class="ita-doc-link"><?= e($doc['topic']) ?></span>
                                      <?php endif; ?>
                                      <div class="small text-muted mt-1">
                                        <?= e(ThaiDate::dateTime((string)($doc['updated_at'] ?: ($doc['stamp'] ?? '')))) ?>
                                        <?php if ($hasFile && !empty($doc['file_size'])): ?>
                                          &bull; <?= e(Helpers::formatBytes((int)$doc['file_size'])) ?>
                                        <?php endif; ?>
                                        <?php if ($fileMissing): ?>
                                          <span class="badge badge-soft-danger ms-1">ไม่พบไฟล์บนเซิร์ฟเวอร์</span>
                                        <?php endif; ?>
                                      </div>
                                    </div>
                                  </div>
                                </div>

                                <div class="ita-action-group flex-shrink-0">
                                  <?php if ($hasFile): ?>
                                    <a href="../download.php?id=<?= (int)$doc['id'] ?>" target="_blank" class="btn btn-sm ita-btn-icon btn-soft-primary" title="เปิดดูไฟล์">
                                      <i data-lucide="eye" style="width:14px;height:14px;"></i>
                                    </a>
                                  <?php endif; ?>
                                  <?php if ($canItaEdit): ?>
                                    <button type="button" class="btn btn-sm ita-btn-icon btn-light border text-primary"
                                            title="แก้ไขรายการ / เปลี่ยนไฟล์"
                                            data-ita-modal="ita-edit"
                                            data-record='<?= e($docPayload) ?>'>
                                      <i data-lucide="pencil" style="width:14px;height:14px;"></i>
                                    </button>
                                  <?php endif; ?>
                                  <?php if ($canItaDelete): ?>
                                    <button type="button" class="btn btn-sm ita-btn-icon btn-light border text-danger"
                                            title="ลบรายการนี้"
                                            data-ita-ajax-delete="ita_delete"
                                            data-record-id="<?= (int)$doc['id'] ?>"
                                            data-kpi-id="<?= $kid ?>"
                                            data-moit-id="<?= $mid ?>"
                                            data-confirm-title="ยืนยันลบรายการเอกสาร?"
                                            data-confirm-text="ไฟล์แนบของรายการนี้จะถูกลบออกจากระบบอย่างถาวร">
                                      <i data-lucide="trash-2" style="width:14px;height:14px;"></i>
                                    </button>
                                  <?php endif; ?>
                                </div>
                              </li>
                            <?php endforeach; ?>
                          </ul>
                        <?php endif; ?>
                      </div>
                    </div>
                  <?php endforeach; ?>
                <?php endif; ?>
              </div>
            </div>
          </div>
        <?php endforeach; ?>
      </div>
    <?php else: ?>
      
      <div class="ita-table-container">
        <table class="table ita-table align-middle">
          <thead>
            <tr>
              <th class="text-nowrap text-center" style="width:80px;">ข้อที่</th>
              <th class="text-nowrap">หมวด MOIT / ตัวชี้วัด</th>
              <th class="text-nowrap">หัวข้อเอกสาร ITA</th>
              <th class="text-nowrap" style="width:125px;">ประเภท</th>
              <th class="text-nowrap" style="width:105px;">ขนาดไฟล์</th>
              <th class="text-nowrap" style="width:155px;">วันเวลาอัปเดต</th>
              <th class="text-nowrap text-center" style="width:130px;">จัดการ</th>
            </tr>
          </thead>
          <tbody>
            <?php foreach ($pagedItems as $row): ?>
              <?php
                $hasFile   = !empty($row['filetype']) && !empty($row['fileita']);
                $safeLink  = Helpers::sanitizeUrl((string)($row['filelink'] ?? ''));
                $isHeading = ($row['heading'] ?? 'N') === 'Y';
                $itemCode  = NaturalSorter::resolveItaCode($row);
                $docPayload = json_encode([
                    'id'        => (int)$row['id'],
                    'kpi_id'    => (int)$row['_kpi_id'],
                    'moit'      => (int)$row['moit'],
                    'moit_name' => (string)$row['_moit_name'],
                    'year'      => (string)$row['year'],
                    'topic'     => (string)$row['topic'],
                    'sort_code' => $itemCode,
                    'filelink'  => (string)($row['filelink'] ?? ''),
                    'heading'   => $isHeading ? 'Y' : 'N',
                    'has_file'  => $hasFile,
                    'filename'  => (string)($row['filename'] ?: $row['fileita']),
                    'file_size' => $hasFile ? Helpers::formatBytes((int)($row['file_size'] ?? 0)) : '',
                ], JSON_UNESCAPED_UNICODE);
              ?>
              <tr data-ita-item="<?= (int)$row['id'] ?>">
                <td class="text-nowrap text-center fw-semibold"><?= e($itemCode !== '' ? $itemCode : '-') ?></td>
                <td style="min-width:210px;max-width:270px;">
                  <div class="fw-semibold text-dark small text-truncate" title="<?= e($row['_moit_name']) ?>"><?= e($row['_moit_name']) ?></div>
                  <div class="text-muted text-truncate" style="font-size:0.75rem;"><?= e($row['_kpi_name']) ?></div>
                </td>
                <td class="ita-table-col-topic fw-medium text-dark"><?= e($row['topic']) ?></td>
                <td class="text-nowrap">
                  <?php if ($hasFile): ?>
                    <span class="badge badge-soft-primary w-100">ไฟล์เอกสาร</span>
                  <?php elseif ($safeLink !== ''): ?>
                    <span class="badge badge-soft-info w-100">ลิงก์ภายนอก</span>
                  <?php else: ?>
                    <span class="badge badge-soft-muted w-100">หัวข้อย่อย</span>
                  <?php endif; ?>
                </td>
                <td class="text-nowrap"><?= e($hasFile ? Helpers::formatBytes((int)($row['file_size'] ?? 0)) : '-') ?></td>
                <td class="text-nowrap"><?= e(ThaiDate::dateTime((string)($row['updated_at'] ?: ($row['stamp'] ?? '')))) ?></td>
                <td class="text-nowrap text-center">
                  <div class="ita-action-group justify-content-center">
                    <?php if ($hasFile): ?>
                      <a href="../download.php?id=<?= (int)$row['id'] ?>" target="_blank" class="btn btn-sm ita-btn-icon btn-soft-primary" title="เปิดดู">
                        <i data-lucide="eye" style="width:14px;height:14px;"></i>
                      </a>
                    <?php endif; ?>
                    <?php if ($canItaEdit): ?>
                      <button type="button" class="btn btn-sm ita-btn-icon btn-light border text-primary" title="แก้ไข"
                              data-ita-modal="ita-edit"
                              data-record='<?= e($docPayload) ?>'>
                        <i data-lucide="pencil" style="width:14px;height:14px;"></i>
                      </button>
                    <?php endif; ?>
                    <?php if ($canItaDelete): ?>
                      <button type="button" class="btn btn-sm ita-btn-icon btn-light border text-danger" title="ลบ"
                              data-ita-ajax-delete="ita_delete"
                              data-record-id="<?= (int)$row['id'] ?>"
                              data-kpi-id="<?= (int)$row['_kpi_id'] ?>"
                              data-moit-id="<?= (int)$row['moit'] ?>"
                              data-confirm-title="ยืนยันลบรายการเอกสาร?"
                              data-confirm-text="ไฟล์แนบของรายการนี้จะถูกลบอย่างถาวร">
                        <i data-lucide="trash-2" style="width:14px;height:14px;"></i>
                      </button>
                    <?php endif; ?>
                  </div>
                </td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>

      <div class="ita-pagination-bar">
        <div class="small text-muted">
          แสดง <?= $totalTableRows > 0 ? (($tablePage - 1) * $perPage + 1) : 0 ?>–<?= min($tablePage * $perPage, $totalTableRows) ?>
          จากทั้งหมด <?= number_format($totalTableRows) ?> รายการ
        </div>
        <nav>
          <ul class="pagination pagination-sm">
            <?php
              $baseQ = 'year=' . urlencode($selectedYear) . '&dep=' . urlencode($selectedDep) . '&kpi_id=' . $selectedKpi . '&view=table&per_page=' . $perPage;
              $startP = max(1, $tablePage - 2);
              $endP   = min($totalPages, $tablePage + 2);
            ?>
            <li class="page-item <?= $tablePage <= 1 ? 'disabled' : '' ?>">
              <a class="page-link" href="?<?= $baseQ ?>&amp;page=<?= max(1, $tablePage - 1) ?>">ก่อนหน้า</a>
            </li>
            <?php for ($p = $startP; $p <= $endP; $p++): ?>
              <li class="page-item <?= $p === $tablePage ? 'active' : '' ?>">
                <a class="page-link" href="?<?= $baseQ ?>&amp;page=<?= $p ?>"><?= $p ?></a>
              </li>
            <?php endfor; ?>
            <li class="page-item <?= $tablePage >= $totalPages ? 'disabled' : '' ?>">
              <a class="page-link" href="?<?= $baseQ ?>&amp;page=<?= min($totalPages, $tablePage + 1) ?>">ถัดไป</a>
            </li>
          </ul>
        </nav>
      </div>
    <?php endif;

    $html = ob_get_clean();
    return [
        'html'        => $html,
        'kpi_count'   => count($kpis),
        'total_items' => $totalTableRows,
        'kpis_list'   => $allKpisList,
        'moits_list'  => $allMoitsList,
    ];
}
