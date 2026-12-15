/**
 * ============================================================================
 *  FILE    : frontend/public/js/admin.js
 *  ROLE    : Minimal Executive SaaS Controller for the ITA Staff Console
 *  FLOW    : Live KPI summary strip, status filter, 1-click file/URL attach,
 *            add new evidence item, fiscal years, RBAC users, audit logs, settings.
 * ============================================================================
 */

let boot         = null;
let statusFilter = "all"; // all | published | pending

const PANEL_TITLES = {
  evidence : "จัดการข้อมูลและไฟล์ ITA",
  years    : "จัดการปีงบประมาณ",
  users    : "จัดการผู้ใช้งาน (RBAC)",
  master   : "ข้อมูลพื้นฐานหน่วยงาน",
  settings : "ตั้งค่าหน่วยงาน",
  logs     : "ประวัติการใช้งาน (Audit Logs)",
  security : "Security WAF Monitor",
};

function openAdminGuide(show) {
  const modal = document.getElementById("adminGuideModal");
  if (!modal) return;
  modal.classList.toggle("hidden", !show);
  modal.classList.toggle("flex", show);
}

function toggleAdminMenu(open) {
  document.getElementById("adminSidebar").classList.toggle("-translate-x-full", !open);
  document.getElementById("adminBackdrop").classList.toggle("hidden", !open);
}

function toast(message, isError = false) {
  const el = document.getElementById("toast");
  el.textContent = message;
  el.className   = `rounded-xl px-4 py-3 text-xs font-bold ${
    isError
      ? "bg-rose-50 text-rose-700 border border-rose-200"
      : "bg-emerald-50 text-emerald-800 border border-emerald-200"
  }`;
  el.classList.remove("hidden");
  setTimeout(() => el.classList.add("hidden"), 3500);
}

function switchPanel(name) {
  ["evidence", "years", "users", "master", "settings", "logs", "security"].forEach((p) => {
    const panel = document.getElementById(`panel-${p}`);
    if (panel) panel.classList.toggle("hidden", p !== name);
    const btn = document.getElementById(`btn-${p}`);
    if (btn) {
      const hasBadge = p === "evidence" || p === "security";
      btn.className = p === name
        ? `nav-pill w-full flex items-center ${hasBadge ? "justify-between" : "gap-2.5"} px-3 py-2 rounded-xl transition nav-item-active`
        : `nav-pill w-full flex items-center ${hasBadge ? "justify-between" : "gap-2.5"} px-3 py-2 rounded-xl font-medium text-emerald-100/85 hover:bg-white/10 hover:text-white transition`;
    }
  });
  document.getElementById("panelTitle").textContent = PANEL_TITLES[name] || "ITA Console";
  toggleAdminMenu(false);
}

function setAdminStatus(mode) {
  statusFilter = mode;
  const activeStyles = {
    all       : "px-3 py-1 rounded-lg bg-white text-slate-900 shadow-2xs",
    published : "px-3 py-1 rounded-lg bg-emerald-600 text-white shadow-2xs",
    pending   : "px-3 py-1 rounded-lg bg-[#d99e0f] text-white font-extrabold shadow-2xs",
  };
  ["all", "published", "pending"].forEach((m) => {
    const btn = document.getElementById(`as-${m}`);
    if (!btn) return;
    btn.className = m === mode
      ? activeStyles[m]
      : "px-3 py-1 rounded-lg text-slate-500 hover:text-slate-800";
  });
  renderEvidenceTable();
}

async function logout() {
  await fetch("/api/auth/logout", { method: "POST" });
  window.location.href = "/login";
}

async function loadBootstrap() {
  const res = await fetch("/api/admin/bootstrap");
  if (res.status === 401) {
    window.location.href = "/login";
    return;
  }

  boot = await res.json();
  document.getElementById("adminFullName").textContent  = boot.user.fullname;
  document.getElementById("adminRoleLabel").textContent = boot.user.role;
  document.getElementById("userInitial").textContent    = (boot.user.username || "A")[0].toUpperCase();
  document.getElementById("adminUserLine").textContent  = `${boot.user.fullname} • ${boot.user.department || "ITA Team"}`;

  const yearSel = document.getElementById("fYear");
  const prevY   = yearSel.value || (boot.fiscal_years.find((y) => Number(y.is_default) === 1)?.year_th || "2570");
  yearSel.innerHTML = boot.fiscal_years
    .map((y) => `<option value="${y.year_th}" ${String(y.year_th) === String(prevY) ? "selected" : ""}>ปีงบฯ ${y.year_th}</option>`)
    .join("");

  // Update dynamic sidebar links, short org name, and Thai Buddhist date
  const nowTh = new Date().toLocaleDateString("th-TH", { day: "numeric", month: "short", year: "2-digit" });
  const dateEl = document.getElementById("thaiDateLabel");
  if (dateEl) dateEl.textContent = nowTh;
  const shortEl = document.getElementById("sideOrgShort");
  if (shortEl) shortEl.textContent = boot.settings?.org_short_name || "รพ.พยัคฆภูมิพิสัย";
  const manualLink = document.getElementById("sideManualLink");
  if (manualLink && boot.settings?.default_manual_url) manualLink.href = boot.settings.default_manual_url;
  const webLink = document.getElementById("sideWebsiteLink");
  if (webLink && boot.settings?.org_website) webLink.href = boot.settings.org_website;

  populateMoitFilter();
  renderEvidenceTable();
  renderYears();
  renderUsers();
  renderMasterData();
  renderSecurity();
  renderLogs();
  populateSettings();
}

function populateMoitFilter() {
  const y     = document.getElementById("fYear").value;
  const moits = boot.moits.filter((m) => String(m.year) === String(y));
  const sel   = document.getElementById("fMoit");
  sel.innerHTML = `<option value="">ทุกหัวข้อ MOIT (${moits.length})</option>` +
    moits.map((m) => `<option value="${m.id}">${String(m.moit).slice(0, 60)}</option>`).join("");

  document.getElementById("editMoitSelect").innerHTML = moits
    .map((m) => `<option value="${m.id}">${String(m.moit).slice(0, 72)}</option>`)
    .join("");
}

document.getElementById("fYear").addEventListener("change", () => {
  populateMoitFilter();
  renderEvidenceTable();
});

function renderEvidenceTable() {
  if (!boot) return;
  const y      = document.getElementById("fYear").value;
  const moitId = document.getElementById("fMoit").value;
  const q      = document.getElementById("fSearch").value.trim().toLowerCase();

  // Compute live KPI metrics for the selected fiscal year
  const yearEvidence = boot.ita_items.filter((it) => String(it.year) === String(y) && it.heading !== "Y");
  const yearPub      = yearEvidence.filter((it) => Boolean((it.fileita && String(it.fileita).trim()) || (it.filelink && String(it.filelink).trim())));
  const yearPend     = yearEvidence.length - yearPub.length;
  const yearPct      = yearEvidence.length > 0 ? Math.round((yearPub.length / yearEvidence.length) * 100) : 0;
  const yearDl       = yearEvidence.reduce((s, it) => s + Number(it.download_count || 0), 0);

  document.getElementById("navBadgeCount").textContent = yearEvidence.length;
  document.getElementById("stTotal").textContent       = yearEvidence.length;
  document.getElementById("stPublished").textContent   = yearPub.length;
  document.getElementById("stPending").textContent     = yearPend;
  document.getElementById("stPct").textContent         = `${yearPct}%`;
  document.getElementById("stBar").style.width         = `${yearPct}%`;
  document.getElementById("stDownloads").textContent   = yearDl.toLocaleString("th-TH");

  // Map moit id -> short label (e.g. "MOIT 1") & render Quick MOIT Chips
  const moitMap   = {};
  const yearMoits = boot.moits.filter((m) => String(m.year) === String(y));
  yearMoits.forEach((m) => {
    const match = String(m.moit || "").match(/^(MOIT\s*\d+)/i);
    moitMap[m.id] = match ? match[1] : `MOIT #${m.id}`;
  });

  const chipsEl = document.getElementById("adminMoitChips");
  if (chipsEl) {
    chipsEl.innerHTML = [
      `<button onclick="selectMoitChip('')" class="px-3 py-1 rounded-xl text-[11px] font-extrabold whitespace-nowrap transition shrink-0 ${
        !moitId ? "bg-[#0f4c5c] text-white shadow-xs" : "bg-white border border-slate-200 text-slate-600 hover:border-teal-400"
      }">ทั้งหมด (${yearMoits.length})</button>`,
      ...yearMoits.map((m) => {
        const active = String(moitId) === String(m.id);
        return `<button onclick="selectMoitChip('${m.id}')" class="px-2.5 py-1 rounded-xl text-[11px] font-bold whitespace-nowrap transition shrink-0 ${
          active
            ? "bg-teal-600 text-white shadow-xs"
            : "bg-white border border-slate-200 text-slate-600 hover:border-teal-400 hover:text-teal-800"
        }">${moitMap[m.id]}</button>`;
      }),
    ].join("");
  }

  // Harmonious rotating MOIT badge palette (Clinical Sky, Teal, Emerald, Amber)
  const badgePalettes = [
    "bg-sky-50 text-sky-800 border-sky-200",
    "bg-teal-50 text-teal-800 border-teal-200",
    "bg-emerald-50 text-emerald-800 border-emerald-200",
    "bg-amber-50 text-amber-800 border-amber-200",
  ];

  const rows = yearEvidence.filter((it) => {
    const hasDoc = Boolean((it.fileita && String(it.fileita).trim()) || (it.filelink && String(it.filelink).trim()));
    if (moitId && String(it.moit) !== String(moitId)) return false;
    if (statusFilter === "published" && !hasDoc) return false;
    if (statusFilter === "pending" && hasDoc) return false;
    if (q && !String(it.topic || "").toLowerCase().includes(q)) return false;
    return true;
  });

  document.getElementById("fCount").textContent = `${rows.length} รายการ`;
  document.getElementById("evidenceBody").innerHTML = rows.length === 0
    ? `<tr><td colspan="3" class="px-5 py-12 text-center text-xs text-slate-400">ไม่พบรายการที่ตรงกับเงื่อนไข</td></tr>`
    : rows
        .slice(0, 120)
        .map((it) => {
          const isUpload = Boolean(it.fileita && String(it.fileita).trim());
          const url = isUpload
            ? (String(it.fileita).startsWith("/") || String(it.fileita).startsWith("http") ? it.fileita : `/uploads/${it.fileita}`)
            : (it.filelink && String(it.filelink).trim() ? it.filelink : "");
          const hasDoc = Boolean(url);
          const pal = badgePalettes[Number(it.moit || 0) % badgePalettes.length];

          return `
            <tr class="hover:bg-sky-50/35 transition">
              <td class="px-5 py-4">
                <div class="flex items-start gap-3">
                  <span class="px-2.5 py-1 rounded-lg border text-[11px] font-extrabold shrink-0 mt-0.5 ${pal}">
                    ${moitMap[it.moit] || "MOIT"}
                  </span>
                  <div class="min-w-0 space-y-1">
                    <div class="text-slate-800 font-semibold text-xs sm:text-sm leading-relaxed">${it.topic}</div>
                    <div class="flex flex-wrap items-center gap-2 text-[11px]">
                      ${hasDoc
                        ? `<span class="inline-flex items-center gap-1 font-bold ${isUpload ? "text-teal-700" : "text-sky-700"}">
                             ${isUpload ? "ไฟล์แนบ PDF/เอกสาร" : "ลิงก์เผยแพร่ภายนอก"}
                           </span>
                           <span class="text-slate-300">•</span>
                           <span class="text-slate-500">เปิดดู ${(it.download_count || 0).toLocaleString("th-TH")} ครั้ง</span>`
                        : `<span class="text-amber-700/90 font-semibold">ยังไม่ได้แนบไฟล์หรือลิงก์หลักฐาน</span>`
                      }
                    </div>
                  </div>
                </div>
              </td>
              <td class="px-4 py-4 whitespace-nowrap">
                ${hasDoc
                  ? `<span class="inline-flex items-center gap-1.5 px-3 py-1 rounded-full bg-emerald-50 text-emerald-800 text-[11px] font-extrabold border border-emerald-200/80"><span class="w-1.5 h-1.5 rounded-full bg-emerald-500"></span>เผยแพร่แล้ว</span>`
                  : `<span class="inline-flex items-center gap-1.5 px-3 py-1 rounded-full bg-amber-50 text-amber-800 text-[11px] font-extrabold border border-amber-200/90"><span class="w-1.5 h-1.5 rounded-full bg-amber-500"></span>รอเอกสาร</span>`
                }
              </td>
              <td class="px-5 py-4 text-right whitespace-nowrap">
                <div class="inline-flex items-center justify-end gap-1.5">
                  ${hasDoc ? `
                    <a href="${url}" target="_blank" rel="noreferrer"
                       class="inline-flex items-center gap-1.5 px-3.5 py-1.5 rounded-lg btn-3d-green-soft text-[13px] font-bold">
                      <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" stroke-width="2.2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"/><path stroke-linecap="round" stroke-linejoin="round" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z"/></svg>
                      <span>เปิดดู</span>
                    </a>` : ""}
                  <button onclick="openEditModal(${it.id})"
                          class="inline-flex items-center gap-1.5 px-3.5 py-1.5 rounded-lg btn-3d-yellow-soft text-[13px] font-extrabold">
                    <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" stroke-width="2.4" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z"/></svg>
                    <span>${hasDoc ? "แก้ไข" : "แนบไฟล์"}</span>
                  </button>
                  <button onclick="deleteEvidence(${it.id})" title="ลบรายการ"
                          class="p-1.5 rounded-xl text-slate-400 hover:text-rose-600 hover:bg-rose-50 transition">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"/></svg>
                  </button>
                </div>
              </td>
            </tr>`;
        })
        .join("");
}

function selectMoitChip(moitId) {
  document.getElementById("fMoit").value = moitId;
  renderEvidenceTable();
}

async function deleteEvidence(id) {
  if (!confirm("ต้องการลบรายการหลักฐานนี้ใช่หรือไม่?")) return;
  const res = await fetch(`/api/admin/ita/${id}`, { method: "DELETE" });
  if (!res.ok) return toast("ลบรายการไม่สำเร็จ (ต้องใช้สิทธิ์ผู้ดูแลระบบหรือกรรมการ)", true);
  toast("ลบรายการหลักฐานเรียบร้อยแล้ว");
  loadBootstrap();
}

function updateFilePreview() {
  const input = document.getElementById("editFile");
  const text  = document.getElementById("fileDropText");
  if (!input || !text) return;

  if (input.files && input.files.length > 0) {
    const f  = input.files[0];
    const kb = Math.max(1, Math.round(f.size / 1024));
    const sz = kb >= 1024 ? `${(kb / 1024).toFixed(1)} MB` : `${kb} KB`;
    text.innerHTML = `
      <div class="text-xs sm:text-sm font-extrabold text-emerald-700">เลือกไฟล์แล้ว: ${f.name}</div>
      <div class="text-[11px] font-semibold text-teal-600">ขนาดไฟล์ ${sz} • พร้อมอัปโหลดเมื่อกดบันทึก</div>`;
  } else {
    text.innerHTML = `
      <div class="text-xs sm:text-sm font-bold text-emerald-900">คลิกเพื่อเลือกไฟล์ หรือลากไฟล์มาวางที่นี่</div>
      <div class="text-[11px] text-slate-500">เอกสารจะถูกเก็บไว้อย่างปลอดภัยในระบบเซิร์ฟเวอร์โรงพยาบาล</div>`;
  }
}

// Enable native drag-and-drop file upload onto the Dropzone
(() => {
  const dz = document.getElementById("fileDropZone");
  const fi = document.getElementById("editFile");
  if (!dz || !fi) return;
  ["dragenter", "dragover"].forEach((ev) =>
    dz.addEventListener(ev, (e) => { e.preventDefault(); dz.classList.add("bg-emerald-50", "border-emerald-500"); })
  );
  ["dragleave", "drop"].forEach((ev) =>
    dz.addEventListener(ev, (e) => { e.preventDefault(); dz.classList.remove("bg-emerald-50", "border-emerald-500"); })
  );
  dz.addEventListener("drop", (e) => {
    if (e.dataTransfer?.files?.length) {
      fi.files = e.dataTransfer.files;
      updateFilePreview();
    }
  });
})();

function openCreateModal() {
  document.getElementById("modalHeading").textContent  = "เพิ่มรายการหลักฐาน ITA ใหม่";
  document.getElementById("modalSubtitle").textContent = "เลือกหมวด MOIT และแนบไฟล์เอกสาร PDF หรือวางลิงก์เผยแพร่สาธารณะ";
  document.getElementById("editId").value              = "";
  document.getElementById("editTopic").value           = "";
  document.getElementById("editLink").value            = "";
  document.getElementById("editFile").value            = "";
  updateFilePreview();
  document.getElementById("createMoitRow").classList.remove("hidden");

  const modal = document.getElementById("editModal");
  modal.classList.remove("hidden");
  modal.classList.add("flex");
}

function openEditModal(id) {
  const item = boot.ita_items.find((it) => Number(it.id) === Number(id));
  if (!item) return;

  document.getElementById("modalHeading").textContent  = "แนบไฟล์เอกสาร / แก้ไขหลักฐาน";
  document.getElementById("modalSubtitle").textContent = "อัปโหลดไฟล์ PDF ทดแทน หรืออัปเดตลิงก์เอกสารสำหรับรายการนี้";
  document.getElementById("editId").value              = item.id;
  document.getElementById("editTopic").value           = item.topic || "";
  document.getElementById("editLink").value            = item.filelink || "";
  document.getElementById("editFile").value            = "";
  updateFilePreview();
  document.getElementById("createMoitRow").classList.add("hidden");

  const modal = document.getElementById("editModal");
  modal.classList.remove("hidden");
  modal.classList.add("flex");
}

function closeEditModal() {
  const modal = document.getElementById("editModal");
  modal.classList.add("hidden");
  modal.classList.remove("flex");
}

document.getElementById("editForm").addEventListener("submit", async (e) => {
  e.preventDefault();
  const id        = document.getElementById("editId").value;
  const fileInput = document.getElementById("editFile");
  const payload   = {
    topic    : document.getElementById("editTopic").value,
    filelink : document.getElementById("editLink").value.trim(),
  };

  if (fileInput.files.length > 0) {
    const fd = new FormData();
    fd.append("file", fileInput.files[0]);
    const up = await fetch("/api/admin/upload", { method: "POST", body: fd }).then((r) => r.json());
    if (!up.success) return toast(up.message || "อัปโหลดไฟล์ไม่สำเร็จ", true);
    payload.fileita   = up.url;
    payload.filetype  = up.file_type;
    payload.file_size = up.file_size;
  }

  let res;
  if (id) {
    res = await fetch(`/api/admin/ita/${id}`, {
      method  : "PUT",
      headers : { "Content-Type": "application/json" },
      body    : JSON.stringify(payload),
    });
  } else {
    payload.moit = document.getElementById("editMoitSelect").value;
    payload.year = document.getElementById("fYear").value;
    res = await fetch("/api/admin/ita", {
      method  : "POST",
      headers : { "Content-Type": "application/json" },
      body    : JSON.stringify(payload),
    });
  }

  const data = await res.json();
  if (!res.ok) return toast(data.message || "บันทึกไม่สำเร็จ", true);

  closeEditModal();
  toast(id ? "อัปเดตหลักฐานเรียบร้อยแล้ว" : "เพิ่มรายการหลักฐานใหม่เรียบร้อยแล้ว");
  loadBootstrap();
});

function renderYears() {
  document.getElementById("yearsGrid").innerHTML = boot.fiscal_years
    .map((y) => `
      <div class="saas-card rounded-2xl p-5 flex items-center justify-between">
        <div>
          <div class="font-extrabold text-lg text-slate-900">ปีงบประมาณ ${y.year_th}</div>
          <div class="text-xs text-slate-500 mt-0.5">${y.description || "เปิดใช้งาน"}</div>
        </div>
        ${Number(y.is_default) === 1 ? `<span class="px-2.5 py-1 rounded-full bg-emerald-50 text-emerald-700 border border-emerald-200 text-[11px] font-bold">ค่าเริ่มต้น</span>` : ""}
      </div>`)
    .join("");
}

document.getElementById("yearForm").addEventListener("submit", async (e) => {
  e.preventDefault();
  const res  = await fetch("/api/admin/years", {
    method  : "POST",
    headers : { "Content-Type": "application/json" },
    body    : JSON.stringify({ year_th: document.getElementById("newYearTh").value }),
  });
  const data = await res.json();
  if (!res.ok) return toast(data.message, true);
  e.target.reset();
  toast("เพิ่มปีงบประมาณใหม่แล้ว");
  loadBootstrap();
});

const RBAC_PERMISSIONS = [
  { key: "dashboard.view",  label: "เข้าดูแดชบอร์ดและสถิติ Real-time" },
  { key: "kpi.manage",      label: "เพิ่มและแก้ไขตัวชี้วัด (KPI / MOIT)" },
  { key: "ita.upload",      label: "อัปโหลดไฟล์ PDF และแนบลิงก์หลักฐาน" },
  { key: "ita.delete",      label: "ลบตัวชี้วัดและรายการหลักฐาน" },
  { key: "year.manage",     label: "จัดการปีงบประมาณ" },
  { key: "user.manage",     label: "จัดการผู้ใช้งานและสิทธิ์ RBAC" },
  { key: "master.manage",   label: "จัดการข้อมูลพื้นฐานหน่วยงาน" },
  { key: "settings.manage", label: "ตั้งค่าหน่วยงานและระบบ" },
  { key: "audit.view",      label: "ดูประวัติการใช้งาน (Audit Logs)" },
  { key: "security.manage", label: "ตรวจสอบและจัดการ Security WAF" },
];

function renderUsers() {
  const roleMeta = {
    super_admin         : { label: "ผู้ดูแลระบบสูงสุด",    pill: "bg-teal-50 text-teal-800 border-teal-200" },
    ita_committee       : { label: "คณะกรรมการ ITA",      pill: "bg-sky-50 text-sky-800 border-sky-200" },
    department_uploader : { label: "ผู้รับผิดชอบกลุ่มงาน",  pill: "bg-emerald-50 text-emerald-800 border-emerald-200" },
    auditor_viewer      : { label: "ผู้ตรวจสอบ / ผู้บริหาร", pill: "bg-amber-50 text-amber-800 border-amber-200" },
  };

  const countEl = document.getElementById("usersTotalCount");
  if (countEl) countEl.textContent = boot.users.length;

  document.getElementById("usersBody").innerHTML = boot.users
    .map((u) => {
      const m = roleMeta[u.role] || { label: u.role, pill: "bg-slate-100 text-slate-700 border-slate-200" };
      const isActive = (u.status || "active") === "active";
      const lastLogin = u.last_login
        ? new Date(u.last_login).toLocaleString("th-TH", { day: "numeric", month: "short", year: "2-digit", hour: "2-digit", minute: "2-digit" })
        : "-";
      return `
        <tr class="hover:bg-sky-50/35 transition">
          <td class="px-5 py-3.5 font-extrabold text-slate-900 whitespace-nowrap">${u.username}</td>
          <td class="px-4 py-3.5">
            <div class="font-bold text-slate-800 text-xs sm:text-sm">${u.fullname}</div>
          </td>
          <td class="px-4 py-3.5 text-xs font-medium text-slate-600">${u.department || "-"}</td>
          <td class="px-4 py-3.5 text-center whitespace-nowrap">
            <span class="inline-flex items-center px-3 py-1 rounded-full border text-[11px] font-bold ${m.pill}">
              ${m.label}
            </span>
          </td>
          <td class="px-4 py-3.5 text-xs text-slate-500 whitespace-nowrap">${lastLogin}</td>
          <td class="px-4 py-3.5 text-center whitespace-nowrap">
            ${isActive
              ? `<span class="inline-flex items-center px-2.5 py-0.5 rounded-full bg-emerald-50 text-emerald-700 border border-emerald-200 text-[11px] font-bold">ใช้งานปกติ</span>`
              : `<span class="inline-flex items-center px-2.5 py-0.5 rounded-full bg-rose-50 text-rose-700 border border-rose-200 text-[11px] font-bold">ปิดใช้งาน</span>`
            }
          </td>
          <td class="px-5 py-3.5 text-right whitespace-nowrap">
            <button onclick="openUserModal(${u.id})" title="แก้ไขผู้ใช้งาน"
                    class="inline-flex items-center justify-center w-8 h-8 rounded-lg border border-slate-200 bg-white hover:border-emerald-500 hover:text-emerald-700 text-slate-600 shadow-2xs transition">
              <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z"/></svg>
            </button>
          </td>
        </tr>`;
    })
    .join("");

  renderRbacMatrix();
}

function renderRbacMatrix() {
  const tbody  = document.getElementById("rbacMatrixBody");
  if (!tbody) return;
  const matrix = boot.rbac_matrix || {};

  tbody.innerHTML = RBAC_PERMISSIONS.map((perm) => {
    const chk = (role) => {
      const checked = Array.isArray(matrix[role]) && matrix[role].includes(perm.key);
      return `
        <td class="px-4 py-3 text-center">
          <input type="checkbox" data-rbac-role="${role}" data-rbac-key="${perm.key}" ${checked ? "checked" : ""}
                 class="w-4 h-4 accent-emerald-600 rounded cursor-pointer" />
        </td>`;
    };
    return `
      <tr class="hover:bg-slate-50/70 transition">
        <td class="px-5 py-3 font-medium text-slate-800">${perm.label}</td>
        <td class="px-4 py-3 text-center">
          <input type="checkbox" checked disabled class="w-4 h-4 accent-emerald-600 opacity-50 cursor-not-allowed" />
        </td>
        ${chk("ita_committee")}
        ${chk("department_uploader")}
        ${chk("auditor_viewer")}
      </tr>`;
  }).join("");
}

async function saveRbacMatrix() {
  const payload = { ita_committee: [], department_uploader: [], auditor_viewer: [] };
  document.querySelectorAll("input[data-rbac-role]").forEach((cb) => {
    if (cb.checked) payload[cb.dataset.rbacRole].push(cb.dataset.rbacKey);
  });

  const res  = await fetch("/api/admin/rbac", {
    method  : "PUT",
    headers : { "Content-Type": "application/json" },
    body    : JSON.stringify(payload),
  });
  const data = await res.json();
  if (!res.ok) return toast(data.message || "บันทึกสิทธิ์ไม่สำเร็จ (ต้องใช้สิทธิ์ Super Admin)", true);
  toast("บันทึกสิทธิ์การใช้งาน (RBAC Matrix) เรียบร้อยแล้ว");
  loadBootstrap();
}

function openUserModal(userId = null) {
  const isEdit = Boolean(userId);
  const user   = isEdit ? boot.users.find((u) => Number(u.id) === Number(userId)) : null;

  document.getElementById("userModalHeading").textContent = isEdit ? `แก้ไขบัญชี: ${user?.username}` : "เพิ่มบัญชีผู้ใช้งานใหม่";
  document.getElementById("uEditId").value                = isEdit ? user.id : "";
  document.getElementById("uUsername").value              = isEdit ? user.username : "";
  document.getElementById("uUsername").disabled           = isEdit;
  document.getElementById("uFullname").value              = isEdit ? user.fullname : "";
  document.getElementById("uDept").value                  = isEdit ? (user.department || "") : "";
  document.getElementById("uRole").value                  = isEdit ? user.role : "department_uploader";
  document.getElementById("uStatus").value                = isEdit ? (user.status || "active") : "active";
  document.getElementById("uPassword").value              = "";
  document.getElementById("uPassword").required           = !isEdit;
  document.getElementById("uPwHint").textContent          = isEdit ? "(เว้นว่างหากไม่เปลี่ยน)" : "*";

  const modal = document.getElementById("userModal");
  modal.classList.remove("hidden");
  modal.classList.add("flex");
}

function closeUserModal() {
  const modal = document.getElementById("userModal");
  modal.classList.add("hidden");
  modal.classList.remove("flex");
}

document.getElementById("userForm").addEventListener("submit", async (e) => {
  e.preventDefault();
  const editId  = document.getElementById("uEditId").value;
  const payload = {
    username   : document.getElementById("uUsername").value,
    fullname   : document.getElementById("uFullname").value,
    password   : document.getElementById("uPassword").value,
    department : document.getElementById("uDept").value,
    role       : document.getElementById("uRole").value,
    status     : document.getElementById("uStatus").value,
  };

  const res = editId
    ? await fetch(`/api/admin/users/${editId}`, { method: "PUT",  headers: { "Content-Type": "application/json" }, body: JSON.stringify(payload) })
    : await fetch("/api/admin/users",           { method: "POST", headers: { "Content-Type": "application/json" }, body: JSON.stringify(payload) });

  const data = await res.json();
  if (!res.ok) return toast(data.message || "บันทึกไม่สำเร็จ", true);
  closeUserModal();
  toast(editId ? "อัปเดตข้อมูลผู้ใช้งานเรียบร้อยแล้ว" : "เพิ่มผู้ใช้งานใหม่เรียบร้อยแล้ว");
  loadBootstrap();
});

let logCategory = "all";

function setLogCategory(cat) {
  logCategory = cat;
  const activeStyles = {
    all      : "px-3 py-1 rounded-lg bg-white text-slate-900 shadow-2xs",
    docs     : "px-3 py-1 rounded-lg bg-emerald-600 text-white shadow-2xs",
    users    : "px-3 py-1 rounded-lg bg-teal-600 text-white shadow-2xs",
    security : "px-3 py-1 rounded-lg bg-rose-600 text-white shadow-2xs",
  };
  ["all", "docs", "users", "security"].forEach((k) => {
    const btn = document.getElementById(`lc-${k}`);
    if (btn) btn.className = k === cat ? activeStyles[k] : "px-3 py-1 rounded-lg text-slate-500 hover:text-slate-800";
  });
  renderLogs();
}

function classifyLog(action) {
  const a = String(action || "").toUpperCase();
  if (a.includes("EVIDENCE") || a.includes("ITA") || a.includes("UPLOAD") || a.includes("YEAR")) return "docs";
  if (a.includes("USER") || a.includes("LOGIN") || a.includes("RBAC")) return "users";
  if (a.includes("SECURITY") || a.includes("SETTINGS") || a.includes("DEPT") || a.includes("POSITION")) return "security";
  return "other";
}

function renderLogs() {
  const allLogs = boot.audit_logs || [];
  const q       = (document.getElementById("logSearch")?.value || "").trim().toLowerCase();

  // Hydrate 4 live summary cards
  const docsCnt = allLogs.filter((l) => classifyLog(l.action) === "docs").length;
  const usrCnt  = allLogs.filter((l) => classifyLog(l.action) === "users").length;
  const secCnt  = allLogs.filter((l) => classifyLog(l.action) === "security").length;
  const setTxt  = (id, v) => { const el = document.getElementById(id); if (el) el.textContent = v; };
  setTxt("logStatTotal", allLogs.length);
  setTxt("logStatDocs",  docsCnt);
  setTxt("logStatUsers", usrCnt);
  setTxt("logStatSec",   secCnt);

  const filtered = allLogs.filter((l) => {
    if (logCategory !== "all" && classifyLog(l.action) !== logCategory) return false;
    if (q) {
      const hay = `${l.username} ${l.role} ${l.action} ${l.detail}`.toLowerCase();
      if (!hay.includes(q)) return false;
    }
    return true;
  });

  const actionStyle = (act) => {
    const a = String(act || "").toUpperCase();
    if (a.includes("DELETE") || a.includes("BLOCK")) return "bg-rose-50 text-rose-700 border-rose-200";
    if (a.includes("CREATE") || a.includes("UPLOAD")) return "bg-emerald-50 text-emerald-700 border-emerald-200";
    if (a.includes("UPDATE") || a.includes("SETTINGS")) return "bg-sky-50 text-sky-700 border-sky-200";
    return "bg-teal-50 text-teal-800 border-teal-200";
  };

  document.getElementById("logsBody").innerHTML = filtered.length === 0
    ? `<tr><td colspan="4" class="px-5 py-10 text-center text-xs text-slate-400">ไม่พบบันทึกประวัติการใช้งานที่ตรงกับเงื่อนไข</td></tr>`
    : filtered
        .map((l) => {
          const initial = (l.username || "S")[0].toUpperCase();
          return `
            <tr class="hover:bg-sky-50/35 transition">
              <td class="px-5 py-3.5 text-slate-500 text-xs font-medium whitespace-nowrap">
                ${new Date(l.created_at).toLocaleString("th-TH", { day: "numeric", month: "short", year: "2-digit", hour: "2-digit", minute: "2-digit" })} น.
              </td>
              <td class="px-4 py-3.5 whitespace-nowrap">
                <div class="flex items-center gap-2.5">
                  <div class="w-7 h-7 rounded-lg bg-emerald-100 text-emerald-800 font-extrabold text-[11px] flex items-center justify-center shrink-0">${initial}</div>
                  <div>
                    <div class="font-bold text-slate-900 text-xs">${l.username}</div>
                    <div class="text-[10px] text-slate-400">${l.role}</div>
                  </div>
                </div>
              </td>
              <td class="px-4 py-3.5 whitespace-nowrap">
                <span class="inline-flex items-center px-2.5 py-0.5 rounded-full border text-[10px] font-extrabold ${actionStyle(l.action)}">
                  ${l.action}
                </span>
              </td>
              <td class="px-5 py-3.5 text-slate-700 text-xs sm:text-sm leading-relaxed">${l.detail}</td>
            </tr>`;
        })
        .join("");
}

function exportAuditLogsCsv() {
  const rows = boot?.audit_logs || [];
  const header = ["วันเวลา", "ผู้ใช้งาน", "สิทธิ์", "Action", "รายละเอียด"];
  const lines  = [
    header.join(","),
    ...rows.map((l) =>
      [
        new Date(l.created_at).toLocaleString("th-TH"),
        l.username,
        l.role,
        l.action,
        l.detail,
      ].map((v) => `"${String(v || "").replace(/"/g, '""')}"`).join(",")
    ),
  ];
  const blob = new Blob(["\uFEFF" + lines.join("\n")], { type: "text/csv;charset=utf-8;" });
  const a    = document.createElement("a");
  a.href     = URL.createObjectURL(blob);
  a.download = `ita-audit-logs-${new Date().toISOString().slice(0, 10)}.csv`;
  a.click();
  toast("ส่งออกไฟล์ประวัติการใช้งาน (.CSV) เรียบร้อยแล้ว");
}

function syncSettingsPreview() {
  const nameEl = document.getElementById("livePreviewOrgName");
  const subEl  = document.getElementById("livePreviewSub");
  if (nameEl) nameEl.textContent = document.getElementById("sOrgName")?.value || "โรงพยาบาลพยัคฆภูมิพิสัย";
  if (subEl)  subEl.textContent  = document.getElementById("sSiteSubtitle")?.value || "ปรับเปลี่ยนอัตลักษณ์ ข้อมูลหน่วยงาน และลิงก์ระบบ ITA แบบเรียลไทม์";
}

function populateSettings() {
  document.getElementById("sOrgName").value      = boot.settings.org_name           || "";
  document.getElementById("sShortName").value    = boot.settings.org_short_name     || "";
  document.getElementById("sProvince").value     = boot.settings.org_province       || "จังหวัดมหาสารคาม";
  document.getElementById("sOrgDept").value      = boot.settings.org_department     || "กลุ่มงานสุขภาพดิจิทัล";
  document.getElementById("sSiteTitle").value    = boot.settings.site_title         || "";
  document.getElementById("sSiteSubtitle").value = boot.settings.site_subtitle      || "";
  document.getElementById("sManualUrl").value    = boot.settings.default_manual_url || "";
  document.getElementById("sWebsiteUrl").value   = boot.settings.org_website        || "";
  syncSettingsPreview();

  // Hydrate 3 live storage & health KPI cards
  const st = boot.storage_stats || { file_count: 0, total_bytes: 0, db_ref_count: 0 };
  const fcEl = document.getElementById("setFileCount");
  if (fcEl) fcEl.textContent = `${st.file_count} ไฟล์`;
  const refEl = document.getElementById("setDbRefCount");
  if (refEl) refEl.textContent = `อ้างอิงในฐานข้อมูล ${st.db_ref_count} รายการ`;
  const szEl = document.getElementById("setStorageSize");
  if (szEl) {
    const kb = Math.round((st.total_bytes || 0) / 1024);
    szEl.textContent = st.total_bytes === 0 ? "0 KB" : (kb >= 1024 ? `${(kb / 1024).toFixed(2)} MB` : `${Math.max(1, kb)} KB`);
  }
  const lcEl = document.getElementById("setLastCheck");
  if (lcEl) {
    lcEl.textContent = `อัปเดตล่าสุด ${new Date().toLocaleString("th-TH", { day: "numeric", month: "short", year: "2-digit", hour: "2-digit", minute: "2-digit" })} น.`;
  }
}

document.getElementById("settingsForm").addEventListener("submit", async (e) => {
  e.preventDefault();
  const payload = {
    org_name           : document.getElementById("sOrgName").value,
    org_short_name     : document.getElementById("sShortName").value,
    org_province       : document.getElementById("sProvince").value,
    org_department     : document.getElementById("sOrgDept").value,
    site_title         : document.getElementById("sSiteTitle").value,
    site_subtitle      : document.getElementById("sSiteSubtitle").value,
    default_manual_url : document.getElementById("sManualUrl").value,
    org_website        : document.getElementById("sWebsiteUrl").value,
  };

  // Optional logo uploads via /api/admin/upload
  const orgFile = document.getElementById("sOrgLogoFile")?.files?.[0];
  if (orgFile) {
    const fd = new FormData();
    fd.append("file", orgFile);
    const up = await fetch("/api/admin/upload", { method: "POST", body: fd }).then((r) => r.json());
    if (up.success) {
      payload.org_logo_url = up.url;
      document.getElementById("previewOrgLogo").src = up.url;
    }
  }
  const itaFile = document.getElementById("sItaLogoFile")?.files?.[0];
  if (itaFile) {
    const fd = new FormData();
    fd.append("file", itaFile);
    const up = await fetch("/api/admin/upload", { method: "POST", body: fd }).then((r) => r.json());
    if (up.success) {
      payload.ita_logo_url = up.url;
      document.getElementById("previewItaLogo").src = up.url;
    }
  }

  const res  = await fetch("/api/admin/settings", {
    method  : "PUT",
    headers : { "Content-Type": "application/json" },
    body    : JSON.stringify(payload),
  });
  const data = await res.json();
  if (!res.ok) return toast(data.message, true);
  toast("บันทึกการตั้งค่าหน่วยงานและอัตลักษณ์เรียบร้อยแล้ว");
  loadBootstrap();
});

// ============================================================================
// MASTER DATA CONTROLLER (Departments, Positions, RBAC Roles)
// ============================================================================

function setMasterTab(tab) {
  ["departments", "positions", "roles"].forEach((t) => {
    document.getElementById(`master-${t}`).classList.toggle("hidden", t !== tab);
    const btn = document.getElementById(`mt-${t}`);
    if (btn) {
      btn.className = t === tab
        ? "px-4 py-2 rounded-xl bg-emerald-700 text-white transition"
        : "px-4 py-2 rounded-xl text-slate-600 hover:text-emerald-800 transition";
    }
  });
}

function renderMasterData() {
  const depts = boot.departments || [];
  document.getElementById("deptsBody").innerHTML = depts
    .map((d) => `
      <tr class="hover:bg-slate-50/70">
        <td class="px-5 py-3 font-extrabold text-emerald-800 text-xs">${d.code || "DEPT"}</td>
        <td class="px-4 py-3 text-slate-800 font-medium">${d.name}</td>
        <td class="px-5 py-3 text-right">
          <button onclick="deleteMaster('departments', ${d.id})" class="px-3 py-1 rounded-lg btn-3d-rose text-white text-[11px] font-bold">ลบ</button>
        </td>
      </tr>`)
    .join("");

  const positions = boot.positions || [];
  document.getElementById("posBody").innerHTML = positions
    .map((p) => `
      <tr class="hover:bg-slate-50/70">
        <td class="px-5 py-3 text-slate-800 font-medium">${p.name}</td>
        <td class="px-4 py-3 text-xs text-slate-600"><span class="px-2.5 py-0.5 rounded-full bg-teal-50 text-teal-800 border border-teal-200 font-bold">${p.level || "-"}</span></td>
        <td class="px-5 py-3 text-right">
          <button onclick="deleteMaster('positions', ${p.id})" class="px-3 py-1 rounded-lg btn-3d-rose text-white text-[11px] font-bold">ลบ</button>
        </td>
      </tr>`)
    .join("");

  const roles = boot.roles || [];
  document.getElementById("master-roles").innerHTML = roles
    .map((r) => `
      <div class="saas-card rounded-2xl p-5 space-y-2 border-l-4 border-l-emerald-600">
        <div class="flex items-center justify-between gap-2">
          <div class="font-extrabold text-sm text-emerald-950">${r.name_th || r.name || r.code}</div>
          <span class="px-2.5 py-0.5 rounded-full bg-emerald-50 border border-emerald-200 text-emerald-800 text-[11px] font-bold">${r.code || r.role_key || "role"}</span>
        </div>
        <p class="text-xs text-slate-600 leading-relaxed">${r.description || "สิทธิ์การใช้งานตามบทบาท RBAC"}</p>
      </div>`)
    .join("");
}

document.getElementById("deptForm").addEventListener("submit", async (e) => {
  e.preventDefault();
  const res = await fetch("/api/admin/master/departments", {
    method  : "POST",
    headers : { "Content-Type": "application/json" },
    body    : JSON.stringify({
      code : document.getElementById("dCode").value,
      name : document.getElementById("dName").value,
    }),
  });
  const data = await res.json();
  if (!res.ok) return toast(data.message, true);
  e.target.reset();
  toast("เพิ่มกลุ่มงานใหม่เรียบร้อยแล้ว");
  loadBootstrap();
});

document.getElementById("posForm").addEventListener("submit", async (e) => {
  e.preventDefault();
  const res = await fetch("/api/admin/master/positions", {
    method  : "POST",
    headers : { "Content-Type": "application/json" },
    body    : JSON.stringify({
      name  : document.getElementById("pName").value,
      level : document.getElementById("pLevel").value,
    }),
  });
  const data = await res.json();
  if (!res.ok) return toast(data.message, true);
  e.target.reset();
  toast("เพิ่มตำแหน่งงานใหม่เรียบร้อยแล้ว");
  loadBootstrap();
});

async function deleteMaster(type, id) {
  const res  = await fetch(`/api/admin/master/${type}/${id}`, { method: "DELETE" });
  const data = await res.json();
  if (!res.ok) return toast(data.message || "ไม่สามารถลบข้อมูลได้", true);
  toast("ลบข้อมูลเรียบร้อยแล้ว");
  loadBootstrap();
}

// ============================================================================
// SECURITY WAF MONITOR CONTROLLER (Adapted from detect_monitor.php)
// ============================================================================

function renderSecurity() {
  const events  = boot.security_events || [];
  const blocked = boot.blocked_ips     || [];

  document.getElementById("navSecBadge").textContent     = events.length;
  document.getElementById("secEventsCount").textContent  = events.length;
  document.getElementById("secBlockedCount").textContent = blocked.length;

  document.getElementById("blockedIpList").innerHTML = blocked.length === 0
    ? `<div class="text-xs text-slate-400 text-center py-4">ยังไม่มี IP ที่ถูกบล็อก</div>`
    : blocked
        .map((b) => `
          <div class="flex items-center justify-between gap-2 p-2.5 rounded-xl bg-rose-50/70 border border-rose-200/80">
            <div class="min-w-0">
              <div class="text-xs font-extrabold text-rose-900">${b.ip}</div>
              <div class="text-[11px] text-rose-700/80 truncate">${b.reason || "-"} • โดย ${b.blocked_by || "WAF"}</div>
            </div>
            <button onclick="unblockIp(${b.id})" class="px-2.5 py-1 rounded-lg btn-3d-soft text-slate-700 text-[11px] font-bold shrink-0">ปลดบล็อก</button>
          </div>`)
        .join("");

  document.getElementById("secEventsBody").innerHTML = events.length === 0
    ? `<tr><td colspan="4" class="px-4 py-8 text-center text-slate-400">ไม่พบเหตุการณ์ภัยคุกคาม</td></tr>`
    : events
        .map((ev) => `
          <tr class="hover:bg-slate-50/70">
            <td class="px-4 py-2.5 text-slate-500 whitespace-nowrap">${new Date(ev.created_at).toLocaleString("th-TH")}</td>
            <td class="px-3 py-2.5 font-bold text-slate-800 whitespace-nowrap">${ev.ip}</td>
            <td class="px-3 py-2.5 whitespace-nowrap">
              <span class="px-2 py-0.5 rounded-full text-[10px] font-bold ${
                ev.severity === "high"
                  ? "bg-rose-50 text-rose-700 border border-rose-200"
                  : "bg-amber-50 text-amber-700 border border-amber-200"
              }">${ev.threat}</span>
            </td>
            <td class="px-4 py-2.5 text-slate-600 font-mono text-[11px] break-all">${ev.path}</td>
          </tr>`)
        .join("");
}

document.getElementById("blockIpForm").addEventListener("submit", async (e) => {
  e.preventDefault();
  const res = await fetch("/api/admin/security/block", {
    method  : "POST",
    headers : { "Content-Type": "application/json" },
    body    : JSON.stringify({
      ip     : document.getElementById("bIp").value,
      reason : document.getElementById("bReason").value,
    }),
  });
  const data = await res.json();
  if (!res.ok) return toast(data.message, true);
  e.target.reset();
  toast("เพิ่ม IP เข้าสู่รายการบล็อกแล้ว");
  loadBootstrap();
});

async function unblockIp(id) {
  const res = await fetch(`/api/admin/security/block/${id}`, { method: "DELETE" });
  if (!res.ok) return toast("ปลดบล็อกไม่สำเร็จ", true);
  toast("ปลดบล็อก IP เรียบร้อยแล้ว");
  loadBootstrap();
}

async function simulateThreat() {
  const res = await fetch("/api/admin/security/simulate", { method: "POST" });
  if (!res.ok) return toast("ไม่สามารถจำลองการทดสอบได้", true);
  toast("จำลองการตรวจจับและบล็อกภัยคุกคามสำเร็จ (WAF Active)");
  loadBootstrap();
}

async function clearSecurityLogs() {
  const res = await fetch("/api/admin/security/events", { method: "DELETE" });
  if (!res.ok) return toast("ไม่สามารถล้างบันทึกได้", true);
  toast("ล้างบันทึก Security Event Logs เรียบร้อยแล้ว");
  loadBootstrap();
}

loadBootstrap();
