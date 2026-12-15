/**
 * ============================================================================
 *  FILE    : frontend/public/js/portal.js
 *  ROLE    : Client controller for the Spacious Executive Hospital ITA Portal
 *  DESIGN  : Top Header + Hero Ring Progress + Horizontal KPI Pills + Clean Cards
 * ============================================================================
 */

const state = {
  year          : "2570",
  kpiId         : null,
  dep           : "",
  statusFilter  : "all",       // all | published | pending
  displayMode   : "accordion", // accordion | table
  showRecent    : true,
  query         : "",
  view          : "explorer",
  expandedMoits : new Set(),
  payload       : null,
};

let chartInstances = { bar: null, trend: null, doughnut: null };

// Keyboard shortcut '/' focuses the floating search bar instantly
window.addEventListener("keydown", (e) => {
  if (e.key === "/" && document.activeElement.tagName !== "INPUT") {
    e.preventDefault();
    document.getElementById("smartSearch").focus();
  }
});

// Toggle quick user guide modal
function openGuide(show) {
  const modal = document.getElementById("guideModal");
  modal.classList.toggle("hidden", !show);
  modal.classList.toggle("flex", show);
}

// Switch between MOIT Explorer and Executive Analytics views
function setView(viewName) {
  state.view = viewName;
  document.getElementById("view-explorer").classList.toggle("hidden", viewName !== "explorer");
  document.getElementById("view-analytics").classList.toggle("hidden", viewName !== "analytics");

  const exp = document.getElementById("tab-explorer");
  const ana = document.getElementById("tab-analytics");
  if (exp && ana) {
    exp.className = viewName === "explorer"
      ? "inline-flex items-center gap-1.5 px-4 py-2 rounded-xl bg-emerald-700 text-white shadow-xs transition"
      : "inline-flex items-center gap-1.5 px-4 py-2 rounded-xl text-slate-600 hover:text-emerald-800 hover:bg-emerald-50/70 transition";
    ana.className = viewName === "analytics"
      ? "inline-flex items-center gap-1.5 px-4 py-2 rounded-xl bg-emerald-700 text-white shadow-xs transition"
      : "inline-flex items-center gap-1.5 px-4 py-2 rounded-xl text-slate-600 hover:text-emerald-800 hover:bg-emerald-50/70 transition";
  }
  if (viewName === "analytics") renderCharts();
}

// Switch between Accordion and Table display modes
function setDisplayMode(mode) {
  state.displayMode = mode;
  const acc = document.getElementById("dm-accordion");
  const tbl = document.getElementById("dm-table");
  if (acc && tbl) {
    acc.className = mode === "accordion"
      ? "px-3 py-1.5 rounded-lg bg-emerald-700 text-white shadow-sm"
      : "px-3 py-1.5 rounded-lg text-slate-600 hover:text-emerald-800";
    tbl.className = mode === "table"
      ? "px-3 py-1.5 rounded-lg bg-emerald-700 text-white shadow-sm"
      : "px-3 py-1.5 rounded-lg text-slate-600 hover:text-emerald-800";
  }
  const expBtn = document.getElementById("expandAllBtn");
  if (expBtn) expBtn.classList.toggle("hidden", mode === "table");
  renderTree();
}

// Filter by responsible hospital department
function setDepFilter(dep) {
  state.dep = dep;
  fetchPortal();
}

// Jump directly to a MOIT card from Readiness Strip or Recent Updates
function jumpToMoit(moitId) {
  setView("explorer");
  if (state.displayMode !== "accordion") setDisplayMode("accordion");
  state.expandedMoits.add(Number(moitId));
  renderTree();
  setTimeout(() => {
    const el = document.getElementById(`moit-card-${moitId}`);
    if (el) {
      el.scrollIntoView({ behavior: "smooth", block: "center" });
      el.classList.add("ring-2", "ring-emerald-500");
      setTimeout(() => el.classList.remove("ring-2", "ring-emerald-500"), 1800);
    }
  }, 80);
}

// Return to the latest active fiscal year from Historical Banner
function goLatestYear() {
  if (state.payload?.latest_year) {
    selectYear(state.payload.latest_year);
  }
}

// Toggle visibility of the Recent Updates strip
function toggleRecentDocs() {
  state.showRecent = !state.showRecent;
  document.getElementById("recentDocsGrid").classList.toggle("hidden", !state.showRecent);
  document.getElementById("toggleRecentBtn").textContent = state.showRecent ? "ซ่อนรายการ" : "แสดงรายการล่าสุด";
}

// Filter evidence rows by publication status (all | published | pending)
function setStatusFilter(mode) {
  state.statusFilter = mode;
  const activeStyles = {
    all       : "px-3 py-1.5 rounded-lg bg-white text-slate-900 shadow-sm",
    published : "px-3 py-1.5 rounded-lg bg-emerald-600 text-white shadow-sm",
    pending   : "px-3 py-1.5 rounded-lg bg-amber-500 text-white shadow-sm",
  };
  ["all", "published", "pending"].forEach((k) => {
    const btn = document.getElementById(`sf-${k}`);
    if (!btn) return;
    btn.className = k === mode
      ? activeStyles[k]
      : "px-3 py-1.5 rounded-lg text-slate-600 hover:text-slate-900";
  });
  renderTree();
}

// Switch active fiscal year
function selectYear(yearTh) {
  state.year  = yearTh;
  state.kpiId = null;
  state.expandedMoits.clear();
  fetchPortal();
}

// Filter tree by horizontal KPI pill
function filterByKpi(kpiId) {
  state.kpiId = kpiId;
  setView("explorer");
  fetchPortal();
}

// Toggle individual MOIT card expansion
function toggleMoit(moitId) {
  if (state.expandedMoits.has(moitId)) state.expandedMoits.delete(moitId);
  else state.expandedMoits.add(moitId);
  renderTree();
}

// Expand or collapse all currently visible MOIT cards
function toggleExpandAll() {
  if (!state.payload) return;
  const allIds = state.payload.data.flatMap((k) => k.moits.map((m) => m.id));
  const shouldCollapse = allIds.length > 0 && state.expandedMoits.size >= allIds.length;

  state.expandedMoits.clear();
  if (!shouldCollapse) allIds.forEach((id) => state.expandedMoits.add(id));

  document.getElementById("expandAllBtn").textContent = shouldCollapse ? "กางทั้งหมด" : "ย่อทั้งหมด";
  renderTree();
}

// Track evidence download and open link in new tab
async function openEvidence(itemId, url) {
  await fetch(`/api/public/download/${itemId}`, { method: "POST" });
  if (url) window.open(url, "_blank");
  fetchPortal();
}

// Fetch live portal tree from Node.js Backend API
async function fetchPortal() {
  const params = new URLSearchParams({ year: state.year });
  if (state.query) params.set("q", state.query);
  if (state.kpiId) params.set("kpi_id", String(state.kpiId));
  if (state.dep)   params.set("dep", state.dep);

  const res  = await fetch(`/api/public/portal?${params.toString()}`);
  const json = await res.json();
  if (!json.success) return;

  state.payload = json;
  state.year    = json.active_year;

  // Auto-open the first MOIT card on fresh load
  if (state.expandedMoits.size === 0 && json.data[0]?.moits[0]) {
    state.expandedMoits.add(json.data[0].moits[0].id);
  }

  renderChrome();
  renderReadinessAndRecent();
  renderTree();
  renderAnalytics();
  if (state.view === "analytics") renderCharts();
}

// Hydrate navbar, hero metrics, SVG donut progress ring, and horizontal KPI pills
function renderChrome() {
  const { settings, fiscal_years, active_year, kpi_menu, stats } = state.payload;

  document.getElementById("navOrgName").textContent   = settings.org_name;
  document.getElementById("heroTitle").textContent    = settings.site_title;
  document.getElementById("heroSubtitle").textContent = settings.site_subtitle;
  document.getElementById("footerOrg").textContent    = `${settings.org_name} • ${settings.site_title}`;
  document.getElementById("exportCsvLink").href       = `/api/public/export?year=${encodeURIComponent(active_year)}`;
  const manualEl = document.getElementById("portalManualLink");
  if (manualEl && settings.default_manual_url) manualEl.href = settings.default_manual_url;
  const webEl = document.getElementById("footerWebsite");
  if (webEl && settings.org_website) webEl.href = settings.org_website;

  document.getElementById("mKpis").textContent      = stats.total_kpis;
  document.getElementById("mMoits").textContent     = stats.total_moits;
  document.getElementById("mPublished").textContent = `${stats.published_count} / ${stats.total_evidence}`;
  document.getElementById("mDownloads").textContent = stats.total_downloads.toLocaleString("th-TH");
  document.getElementById("mPct").textContent       = `${stats.completion_pct}%`;
  document.getElementById("mYearLabel").textContent = `ปีงบฯ ${active_year}`;

  // Animate circular SVG donut ring (circumference = 2 * pi * 40 ≈ 251.2)
  const circumference = 251.2;
  const offset        = circumference - (circumference * stats.completion_pct) / 100;
  document.getElementById("ringProgress").style.strokeDashoffset = String(offset);

  // Fiscal year pill switcher inside Hero
  document.getElementById("yearPills").innerHTML = fiscal_years
    .map((y) => {
      const active = String(y.year_th) === String(active_year);
      return `
        <button onclick="selectYear('${y.year_th}')"
                class="px-3 py-1 rounded-full text-xs font-bold transition ${
                  active ? "bg-emerald-700 text-white shadow-xs" : "text-slate-600 hover:text-emerald-800"
                }">
          พ.ศ. ${y.year_th}
        </button>`;
    })
    .join("");

  // Horizontal KPI Pill Tabs (clean, scannable, zero cramped truncation)
  const allActive = state.kpiId === null;
  const pillsHtml = [
    `<button onclick="filterByKpi(null)"
             class="px-4 py-2 rounded-xl text-xs font-bold whitespace-nowrap transition shrink-0 ${
               allActive
                 ? "hospital-bar-gradient text-white shadow-sm"
                 : "bg-slate-100 text-slate-600 hover:bg-emerald-50 hover:text-emerald-800"
             }">
       ทั้งหมด (${stats.total_moits} MOIT)
     </button>`,
    ...kpi_menu.map((k) => {
      const active = Number(state.kpiId) === Number(k.id);
      return `
        <button onclick="filterByKpi(${k.id})"
                class="px-3.5 py-2 rounded-xl text-xs font-bold whitespace-nowrap transition shrink-0 flex items-center gap-1.5 ${
                  active
                    ? "btn-3d text-white"
                    : "bg-white border border-slate-200 text-slate-700 hover:border-emerald-400 hover:text-emerald-800"
                }">
          <span>${k.moit_ref || "KPI"}</span>
          <span class="opacity-75 font-medium">${k.kpi.replace(/^ตัวชี้วัดที่\s*\d+\s*/, "").slice(0, 22)}</span>
        </button>`;
    }),
  ];
  document.getElementById("kpiPills").innerHTML = pillsHtml.join("");

  // Populate Department Filter Dropdown
  const depSel = document.getElementById("depFilter");
  if (depSel) {
    const deps = state.payload.departments || [];
    depSel.innerHTML = `<option value="">ทุกกลุ่มงาน (${deps.length})</option>` +
      deps.map((d) => `<option value="${d}" ${state.dep === d ? "selected" : ""}>${d}</option>`).join("");
  }

  // Toggle Historical Fiscal Year Alert Banner
  const histBanner = document.getElementById("historicalBanner");
  if (histBanner) {
    const isHist = Boolean(state.payload.is_historical);
    histBanner.classList.toggle("hidden", !isHist);
    if (isHist) {
      document.getElementById("historicalText").textContent =
        `ขณะนี้ท่านกำลังดูข้อมูลย้อนหลัง ปีงบประมาณ พ.ศ. ${active_year}`;
      document.getElementById("backLatestYearBtn").textContent =
        `กลับไปปีงบประมาณล่าสุด (${state.payload.latest_year}) →`;
    }
  }
}

// Render MOIT Readiness Quick-Jump Strip + 6 Recent Updates Cards
function renderReadinessAndRecent() {
  const strip = state.payload?.readiness_strip || [];
  const stripEl = document.getElementById("readinessStrip");
  if (stripEl) {
    stripEl.innerHTML = strip
      .map((rs) => `
        <button onclick="jumpToMoit(${rs.id})" title="${rs.title} (${rs.evidence_published}/${rs.evidence_total})"
                class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-xl text-[11px] font-bold border transition ${
                  rs.ready
                    ? "bg-emerald-50 hover:bg-emerald-100 border-emerald-200 text-emerald-900"
                    : "bg-amber-50 hover:bg-amber-100 border-amber-200 text-amber-800"
                }">
          <span>${rs.badge}</span>
          <span class="px-1.5 py-0.2 rounded-md text-[10px] font-extrabold ${
            rs.ready ? "bg-emerald-600 text-white" : "bg-amber-400 text-amber-950"
          }">${rs.evidence_published}/${rs.evidence_total}</span>
        </button>`)
      .join("");
  }

  const recent = state.payload?.recent_docs || [];
  const recentWrap = document.getElementById("recentDocsWrapper");
  const recentGrid = document.getElementById("recentDocsGrid");
  if (recentWrap && recentGrid) {
    recentWrap.classList.toggle("hidden", recent.length === 0);
    recentGrid.innerHTML = recent
      .map((rd) => `
        <div class="rounded-2xl bg-slate-50/80 hover:bg-white border border-slate-200/80 hover:border-emerald-300 p-3.5 flex flex-col justify-between gap-2.5 transition">
          <div class="space-y-1.5">
            <div class="flex items-center justify-between gap-2">
              <span class="px-2 py-0.5 rounded-lg bg-emerald-100 text-emerald-900 text-[10px] font-extrabold">${rd.moit_badge}</span>
              <span class="text-[11px] text-slate-400 font-semibold">${new Date(rd.updated_at).toLocaleDateString("th-TH", { day: "numeric", month: "short", year: "2-digit" })}</span>
            </div>
            <div class="text-xs font-bold text-slate-800 line-clamp-2 leading-relaxed">${rd.topic}</div>
            <div class="text-[11px] text-slate-500 truncate">โดย: ${rd.updater_name}</div>
          </div>
          <div class="flex items-center justify-between gap-2 pt-2 border-t border-slate-200/70">
            <button onclick="jumpToMoit(${rd.moit_id})" class="text-[11px] font-bold text-emerald-700 hover:underline">ไปที่หมวด →</button>
            <button onclick="openEvidence(${rd.id}, '${String(rd.url || "").replace(/'/g, "\\'")}')"
                    class="px-3 py-1 rounded-lg btn-3d-sky text-xs font-bold">เปิดดู</button>
          </div>
        </div>`)
      .join("");
  }
}

// Render clean spacious KPI -> MOIT -> Evidence cards
function renderTree() {
  const container = document.getElementById("portalTree");
  const groups    = state.payload?.data || [];

  if (groups.length === 0) {
    container.innerHTML = `<div class="min-card rounded-3xl p-14 text-center text-sm text-slate-400">ไม่พบหัวข้อ MOIT หรือเอกสารที่ตรงกับคำค้นหา</div>`;
    return;
  }

  // TABLE VIEW MODE (Adapted from Kamalasai ITA ?view=table)
  if (state.displayMode === "table") {
    const flatRows = groups.flatMap((kpi) =>
      kpi.moits.flatMap((moit) => {
        const badgeMatch = String(moit.moit || "").match(/^(MOIT\s*\d+)/i);
        const badge = badgeMatch ? badgeMatch[1] : "MOIT";
        return moit.items
          .filter((it) => {
            if (it.heading === "Y") return false;
            const hasDoc = Boolean((it.fileita && String(it.fileita).trim()) || (it.filelink && String(it.filelink).trim()));
            if (state.statusFilter === "published") return hasDoc;
            if (state.statusFilter === "pending") return !hasDoc;
            return true;
          })
          .map((it) => ({ ...it, _badge: badge, _dep: kpi.main_dep || "คณะกรรมการ ITA" }));
      })
    );

    container.innerHTML = `
      <div class="panel-3d rounded-3xl overflow-hidden">
        <div class="px-5 py-3.5 border-b border-emerald-100 bg-[#e8f2ee] flex items-center justify-between text-xs font-extrabold text-emerald-950">
          <span>มุมมองตารางเอกสารเปิดเผยสาธารณะ (${flatRows.length} รายการ)</span>
          <span class="text-emerald-700">ปีงบประมาณ ${state.year}</span>
        </div>
        <div class="overflow-x-auto">
          <table class="w-full text-sm text-left">
            <thead class="bg-slate-50 text-slate-600 text-[11px] font-extrabold uppercase tracking-wider border-b border-slate-200">
              <tr>
                <th class="px-5 py-3 w-28">หมวด</th>
                <th class="px-4 py-3">รายการเอกสารหลักฐาน</th>
                <th class="px-4 py-3 w-44">กลุ่มงานรับผิดชอบ</th>
                <th class="px-5 py-3 text-right w-44">เอกสาร</th>
              </tr>
            </thead>
            <tbody class="divide-y divide-slate-100 bg-white">
              ${flatRows.length === 0
                ? `<tr><td colspan="4" class="px-5 py-10 text-center text-slate-400 text-xs">ไม่พบรายการในสถานะที่เลือก</td></tr>`
                : flatRows.map((it) => {
                    const linkUrl = (it.fileita && String(it.fileita).trim())
                      ? (String(it.fileita).startsWith("/") || String(it.fileita).startsWith("http") ? it.fileita : `/uploads/${it.fileita}`)
                      : (it.filelink && String(it.filelink).trim() ? it.filelink : "");
                    const hasFile = Boolean(linkUrl);
                    return `
                      <tr class="hover:bg-emerald-50/30 transition">
                        <td class="px-5 py-3.5 whitespace-nowrap">
                          <span class="px-2.5 py-1 rounded-lg bg-emerald-50 border border-emerald-200 text-emerald-900 text-xs font-extrabold">${it._badge}</span>
                        </td>
                        <td class="px-4 py-3.5 text-slate-800 font-medium leading-relaxed">${it.topic}</td>
                        <td class="px-4 py-3.5 text-xs text-slate-500">${it._dep}</td>
                        <td class="px-5 py-3.5 text-right whitespace-nowrap">
                          ${hasFile
                            ? `<button onclick="openEvidence(${it.id}, '${linkUrl.replace(/'/g, "\\'")}')" class="inline-flex items-center gap-1.5 px-3.5 py-1.5 rounded-xl btn-3d-sky text-sm font-bold"><span>เปิดเอกสาร</span><span class="px-1.5 py-0.5 rounded-md bg-sky-100 text-sky-900 text-xs font-extrabold">${it.download_count || 0}</span></button>`
                            : `<span class="px-3 py-1.5 rounded-xl bg-amber-50 text-amber-700 border border-amber-200/80 text-xs font-bold">รอแนบหลักฐาน</span>`}
                        </td>
                      </tr>`;
                  }).join("")
              }
            </tbody>
          </table>
        </div>
      </div>`;
    return;
  }

  container.innerHTML = groups
    .map((kpi) => `
      <div class="space-y-4">
        <!-- Clean KPI Section Heading -->
        <div class="flex flex-wrap items-center justify-between gap-2 px-1">
          <div class="flex items-center gap-3">
            <span class="px-3 py-1 rounded-xl hospital-bar-gradient text-white text-xs font-extrabold tracking-wide shadow-sm">
              ${kpi.moit_ref || "KPI"}
            </span>
            <h2 class="text-lg sm:text-xl font-extrabold text-emerald-950">${kpi.kpi}</h2>
          </div>
          <div class="flex items-center gap-2 text-xs">
            <span class="font-bold text-teal-800 bg-teal-50 border border-teal-200/80 px-3 py-1 rounded-full">
              ${kpi.main_dep || "คณะกรรมการ ITA"}
            </span>
            <span class="font-extrabold text-emerald-800 bg-emerald-50 border border-emerald-200/70 px-3 py-1 rounded-full">
              ${kpi.evidence_published}/${kpi.evidence_total} รายการ (${kpi.completion_pct}%)
            </span>
          </div>
        </div>

        <!-- MOIT Accordion Cards -->
        <div class="space-y-3">
          ${kpi.moits
            .map((moit) => {
              const isOpen = state.expandedMoits.has(moit.id);
              const moitCodeMatch = String(moit.moit || "").match(/^(MOIT\s*\d+)/i);
              const shortCode = moitCodeMatch ? moitCodeMatch[1] : "MOIT";
              const cleanTitle = String(moit.moit || "").replace(/^MOIT\s*\d+\s*/i, "");

              // Apply status filter on evidence rows
              const visibleItems = moit.items.filter((it) => {
                if (it.heading === "Y") return state.statusFilter === "all";
                const hasDoc = Boolean((it.fileita && String(it.fileita).trim()) || (it.filelink && String(it.filelink).trim()));
                if (state.statusFilter === "published") return hasDoc;
                if (state.statusFilter === "pending") return !hasDoc;
                return true;
              });

              return `
                <div id="moit-card-${moit.id}" class="min-card rounded-2xl overflow-hidden transition-all">
                  <button onclick="toggleMoit(${moit.id})"
                          class="w-full px-5 py-4 flex items-center justify-between gap-4 text-left hover:bg-emerald-50/40 transition">
                    <div class="flex items-start gap-3.5 min-w-0 flex-1">
                      <span class="px-2.5 py-1.5 rounded-xl bg-emerald-50 border border-emerald-200 text-emerald-900 text-xs font-extrabold shrink-0">
                        ${shortCode}
                      </span>
                      <div class="min-w-0 flex-1 space-y-1.5">
                        <div class="font-bold text-sm sm:text-base text-slate-900 leading-snug">${cleanTitle}</div>
                        <div class="flex flex-wrap items-center gap-3 text-xs">
                          <div class="w-28 h-1.5 bg-slate-100 rounded-full overflow-hidden">
                            <div class="h-full accent-gradient rounded-full" style="width:${moit.completion_pct}%"></div>
                          </div>
                          <span class="font-bold text-emerald-700">${moit.evidence_published}/${moit.evidence_total} เอกสาร</span>
                          <span class="text-slate-400">(${moit.completion_pct}%)</span>
                        </div>
                      </div>
                    </div>
                    <span class="w-8 h-8 rounded-xl bg-emerald-50 text-emerald-800 flex items-center justify-center text-sm font-extrabold shrink-0">
                      ${isOpen ? "−" : "+"}
                    </span>
                  </button>

                  ${isOpen ? `
                    <div class="border-t border-emerald-100/80 px-5 py-4 bg-[#fafdfb] space-y-2">
                      ${visibleItems.length === 0
                        ? `<div class="py-3 text-xs text-slate-400 text-center">ไม่มีรายการในสถานะที่เลือก</div>`
                        : visibleItems.map((it) => {
                            if (it.heading === "Y") {
                              return `
                                <div class="pt-3 pb-1 text-xs font-extrabold text-emerald-950 flex items-center gap-2">
                                  <span class="w-1.5 h-4 rounded-full bg-amber-500"></span>
                                  <span>${it.topic}</span>
                                </div>`;
                            }
                            const linkUrl = (it.fileita && String(it.fileita).trim())
                              ? (String(it.fileita).startsWith("/") || String(it.fileita).startsWith("http") ? it.fileita : `/uploads/${it.fileita}`)
                              : (it.filelink && String(it.filelink).trim() ? it.filelink : "");
                            const hasFile = Boolean(linkUrl);

                            return `
                              <div class="py-3 px-4 rounded-xl bg-white border border-slate-100 hover:border-emerald-300 flex flex-col sm:flex-row sm:items-center justify-between gap-3 transition">
                                <div class="text-xs sm:text-sm text-slate-700 flex items-start gap-2.5 flex-1 min-w-0 leading-relaxed">
                                  <span class="mt-2 w-2 h-2 rounded-full shrink-0 ${hasFile ? "bg-emerald-500" : "bg-amber-400"}"></span>
                                  <span>${it.topic}</span>
                                </div>
                                <div class="shrink-0 flex items-center gap-2 self-end sm:self-center">
                                  ${hasFile ? `
                                    <button onclick="openEvidence(${it.id}, '${linkUrl.replace(/'/g, "\\'")}')"
                                            class="inline-flex items-center gap-2 px-4 py-2 rounded-xl btn-3d-sky text-sm font-bold whitespace-nowrap">
                                      <svg class="w-4 h-4 text-sky-700 shrink-0" fill="none" stroke="currentColor" stroke-width="2.2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M12 10v6m0 0l-3-3m3 3l3-3m2 8H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/></svg>
                                      <span>เปิดเอกสาร</span>
                                      <span class="px-1.5 py-0.5 rounded-md bg-sky-100 text-sky-900 text-xs font-extrabold">${it.download_count || 0}</span>
                                    </button>
                                  ` : `
                                    <span class="px-3 py-1.5 rounded-xl bg-amber-50 text-amber-700 border border-amber-200/80 text-[11px] font-bold whitespace-nowrap">
                                      รอแนบหลักฐาน
                                    </span>
                                  `}
                                </div>
                              </div>`;
                          }).join("")
                      }
                    </div>
                  ` : ""}
                </div>`;
            })
            .join("")}
        </div>
      </div>`)
    .join("");
}

// Render Executive Analytics Progress Cards
function renderAnalytics() {
  const container = document.getElementById("analyticsBars");
  const groups    = state.payload?.data || [];

  container.innerHTML = groups
    .map((k) => `
      <div class="min-card rounded-2xl p-5 space-y-3">
        <div class="flex items-start justify-between gap-2">
          <div>
            <span class="text-[11px] font-extrabold text-emerald-800 bg-emerald-100 px-2.5 py-0.5 rounded-full">${k.moit_ref || "KPI"}</span>
            <h3 class="font-bold text-sm text-emerald-950 mt-1.5">${k.kpi}</h3>
          </div>
          <span class="text-lg font-extrabold text-emerald-700">${k.completion_pct}%</span>
        </div>
        <div class="h-2.5 bg-slate-100 rounded-full overflow-hidden border border-slate-200/70">
          <div class="h-full accent-gradient rounded-full transition-all duration-500" style="width:${k.completion_pct}%"></div>
        </div>
        <div class="flex items-center justify-between text-xs text-slate-500">
          <span>${k.main_dep || "คณะกรรมการ ITA"}</span>
          <span class="font-semibold text-emerald-800">เผยแพร่ ${k.evidence_published} / ${k.evidence_total} รายการ</span>
        </div>
      </div>`)
    .join("");
}

// Render 3 Interactive Chart.js Analytics Charts (KPI Bar, Year Trend, Status Doughnut)
function renderCharts() {
  if (typeof Chart === "undefined" || !state.payload) return;
  const groups = state.payload.data || [];
  const years  = state.payload.year_comparison || [];
  const stats  = state.payload.stats || {};

  // Destroy previous instances cleanly before re-drawing
  Object.keys(chartInstances).forEach((k) => {
    if (chartInstances[k]) {
      chartInstances[k].destroy();
      chartInstances[k] = null;
    }
  });

  const barCtx = document.getElementById("chartKpiBar");
  if (barCtx) {
    chartInstances.bar = new Chart(barCtx, {
      type: "bar",
      data: {
        labels: groups.map((g, i) => g.moit_ref || `KPI ${i + 1}`),
        datasets: [
          {
            label: "เผยแพร่แล้ว",
            data: groups.map((g) => g.evidence_published),
            backgroundColor: "#059669",
            borderRadius: 6,
          },
          {
            label: "รอเอกสาร",
            data: groups.map((g) => Math.max(0, g.evidence_total - g.evidence_published)),
            backgroundColor: "#fcd34d",
            borderRadius: 6,
          },
        ],
      },
      options: {
        responsive: true,
        maintainAspectRatio: false,
        plugins: { legend: { position: "bottom" } },
        scales: { x: { stacked: true }, y: { stacked: true, beginAtZero: true } },
      },
    });
  }

  const trendCtx = document.getElementById("chartYearTrend");
  if (trendCtx) {
    chartInstances.trend = new Chart(trendCtx, {
      type: "bar",
      data: {
        labels: years.map((y) => `พ.ศ. ${y.year_th}`),
        datasets: [
          {
            label: "เผยแพร่แล้ว (รายการ)",
            data: years.map((y) => y.published),
            backgroundColor: "#0d9488",
            borderRadius: 8,
          },
          {
            label: "รายการทั้งหมด",
            data: years.map((y) => y.total),
            backgroundColor: "#cbd5e1",
            borderRadius: 8,
          },
        ],
      },
      options: {
        responsive: true,
        maintainAspectRatio: false,
        plugins: { legend: { position: "bottom" } },
        scales: { y: { beginAtZero: true } },
      },
    });
  }

  const dCtx = document.getElementById("chartStatusDoughnut");
  if (dCtx) {
    const pub  = Number(stats.published_count || 0);
    const pend = Math.max(0, Number(stats.total_evidence || 0) - pub);
    chartInstances.doughnut = new Chart(dCtx, {
      type: "doughnut",
      data: {
        labels: ["เผยแพร่แล้ว", "รอเอกสาร"],
        datasets: [
          {
            data: [pub, pend],
            backgroundColor: ["#059669", "#f59e0b"],
            borderWidth: 0,
          },
        ],
      },
      options: {
        responsive: true,
        maintainAspectRatio: false,
        cutout: "66%",
        plugins: { legend: { position: "bottom" } },
      },
    });
  }
}

// Debounced Smart Search listener
let searchDebounce;
document.getElementById("smartSearch").addEventListener("input", (e) => {
  clearTimeout(searchDebounce);
  searchDebounce = setTimeout(() => {
    state.query = e.target.value.trim();
    fetchPortal();
  }, 220);
});

// Auto-focus smart search if navigated from Admin "ค้นหาเอกสาร ITA"
if (new URLSearchParams(window.location.search).get("focus") === "search") {
  setTimeout(() => {
    const el = document.getElementById("smartSearch");
    if (el) {
      el.focus();
      el.scrollIntoView({ behavior: "smooth", block: "center" });
    }
  }, 300);
}

// Initial load
fetchPortal();
