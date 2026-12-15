
(function (window, document) {
  'use strict';

  const basePath = (document.querySelector('meta[name="ita-base-path"]') || {}).content || '';
  const csrfToken = (document.querySelector('meta[name="csrf-token"]') || {}).content || '';

  const charts = {
    kpiBar: null,
    yearTrend: null,
    typeDoughnut: null,
  };
  let realtimeTimer = null;

  function refreshIcons() {
    if (window.lucide && typeof window.lucide.createIcons === 'function') {
      window.lucide.createIcons();
    }
  }

  function escapeHtml(str) {
    return String(str ?? '')
      .replace(/&/g, '&amp;')
      .replace(/</g, '&lt;')
      .replace(/>/g, '&gt;')
      .replace(/"/g, '&quot;')
      .replace(/'/g, '&#39;');
  }

  
  function toast(type, message, duration) {
    if (!window.Swal) return;
    const validType = ['success', 'error', 'warning', 'info'].includes(type) ? type : 'info';
    const ToastMixin = window.Swal.mixin({
      toast: true,
      position: 'bottom-end',
      showConfirmButton: false,
      timer: duration || 3200,
      timerProgressBar: true,
      customClass: { popup: 'ita-toast-popup' },
      didOpen: (el) => {
        el.addEventListener('mouseenter', window.Swal.stopTimer);
        el.addEventListener('mouseleave', window.Swal.resumeTimer);
      },
    });
    ToastMixin.fire({ icon: validType, title: message });
  }

  
  function confirmPost(options) {
    const opts = Object.assign(
      {
        title: 'ยืนยันการดำเนินการ?',
        text: 'ข้อมูลที่ลบจะไม่สามารถกู้คืนได้',
        confirmText: 'ยืนยัน',
        cancelText: 'ยกเลิก',
        icon: 'warning',
        action: '',
        fields: {},
      },
      options || {}
    );

    if (!window.Swal) {
      if (window.confirm(opts.title + '\n' + opts.text)) {
        submitHiddenPost(opts.action, opts.fields);
      }
      return;
    }

    window.Swal.fire({
      title: opts.title,
      text: opts.text,
      icon: opts.icon,
      showCancelButton: true,
      confirmButtonColor: '#dc2626',
      cancelButtonColor: '#64748b',
      confirmButtonText: opts.confirmText,
      cancelButtonText: opts.cancelText,
      reverseButtons: true,
      customClass: { popup: 'rounded-sm' },
    }).then((result) => {
      if (result.isConfirmed) {
        submitHiddenPost(opts.action, opts.fields);
      }
    });
  }

  function submitHiddenPost(actionUrl, fields) {
    const form = document.createElement('form');
    form.method = 'POST';
    form.action = actionUrl;
    form.style.display = 'none';

    const allFields = Object.assign({ _csrf: csrfToken }, fields || {});
    Object.keys(allFields).forEach((name) => {
      const input = document.createElement('input');
      input.type = 'hidden';
      input.name = name;
      input.value = allFields[name];
      form.appendChild(input);
    });

    document.body.appendChild(form);
    form.submit();
  }

  
  function initSidebar() {
    const toggleBtn = document.getElementById('itaMenuToggle');
    const closeMobileBtn = document.getElementById('sidebarCloseMobile');
    const backdrop = document.getElementById('itaSidebarBackdrop');

    function isMobile() {
      return window.innerWidth < 992;
    }

    if (toggleBtn) {
      toggleBtn.addEventListener('click', function () {
        if (isMobile()) {
          document.body.classList.toggle('sidebar-mobile-open');
        } else {
          document.body.classList.toggle('sidebar-collapsed');
          try {
            localStorage.setItem('ita_sidebar_collapsed', document.body.classList.contains('sidebar-collapsed') ? '1' : '0');
          } catch (e) {}
        }
      });
    }

    function closeMobile() {
      document.body.classList.remove('sidebar-mobile-open');
    }
    if (closeMobileBtn) closeMobileBtn.addEventListener('click', closeMobile);
    if (backdrop) backdrop.addEventListener('click', closeMobile);
    document.querySelectorAll('[data-ita-open-drawer="1"]').forEach(function (el) {
      el.addEventListener('click', function () {
        document.body.classList.toggle('sidebar-mobile-open');
      });
    });

    try {
      if (!isMobile() && localStorage.getItem('ita_sidebar_collapsed') === '1') {
        document.body.classList.add('sidebar-collapsed');
      }
    } catch (e) {}
  }

  
  function setSelectValue(elOrId, val) {
    const el = typeof elOrId === 'string' ? document.getElementById(elOrId) : elOrId;
    if (!el) return;
    const v = val === null || val === undefined ? '' : String(val);
    if (el.tomselect) {
      const ts = el.tomselect;
      if (v !== '' && !Object.prototype.hasOwnProperty.call(ts.options, v)) {
        ts.addOption({ value: v, text: v });
      }
      ts.setValue(v, true);
    } else {
      if (v !== '' && !Array.from(el.options).some((o) => String(o.value) === v)) {
        const opt = document.createElement('option');
        opt.value = v;
        opt.textContent = v;
        el.appendChild(opt);
      }
      el.value = v;
    }
  }

  function initSearchableSelects(root) {
    if (typeof window.TomSelect !== 'function') return;
    const scope = root || document;
    const selects = scope.querySelectorAll('select.ita-searchable-select, select.form-select:not([data-no-search="1"])');
    selects.forEach((el) => {
      if (el.tomselect) return;
      const allowClear = el.dataset.allowClear === '1';
      const plugins = ['dropdown_input'];
      if (allowClear) plugins.push('clear_button');

      const ts = new window.TomSelect(el, {
        plugins: plugins,
        allowEmptyOption: true,
        create: false,
        maxOptions: null,
        selectOnTab: true,
        searchField: ['text'],
        sortField: [{ field: '$order' }],
        placeholder: el.dataset.placeholder || 'พิมพ์เพื่อค้นหา...',
        render: {
          no_results: function (data) {
            return '<div class="no-results p-2 text-muted small">ไม่พบข้อมูลที่ตรงกับ "' + escapeHtml(data.input) + '"</div>';
          },
        },
      });

      const dropdownInput = ts.dropdown ? ts.dropdown.querySelector('.dropdown-input') : null;
      if (dropdownInput) {
        dropdownInput.setAttribute('placeholder', el.dataset.searchPlaceholder || 'พิมพ์คำค้นหา...');
        dropdownInput.setAttribute('autocomplete', 'off');
      }

      const parentModal = el.closest('.modal');
      if (parentModal) {
        parentModal.addEventListener('hide.bs.modal', function () {
          ts.close();
        });
      }

      if (el.dataset.autoSubmit === '1') {
        ts.on('change', function () {
          if (el.form) el.form.submit();
        });
      }
    });
  }

  
  async function loadDashboardStats(year) {
    const url = basePath + 'api/dashboard_stats.php?year=' + encodeURIComponent(year || '');
    try {
      const res = await fetch(url, { headers: { Accept: 'application/json' }, cache: 'no-store' });
      if (!res.ok) return;
      const json = await res.json();
      if (!json.success || !json.data) return;
      renderDashboardStats(json.data);
    } catch (e) {}
  }

  function setText(id, val) {
    const el = document.getElementById(id);
    if (el) el.textContent = val;
  }

  function renderDashboardStats(data) {
    const s = data.summary || {};
    setText('statKpiCount', Number(s.kpi_count || 0).toLocaleString('th-TH'));
    setText('statMoitCount', Number(s.moit_count || 0).toLocaleString('th-TH'));
    setText('statMoitCoverage', 'มีเอกสารครบ ' + (s.moit_coverage_pct ?? 0) + '%');
    setText('statFileCount', Number(s.file_count || 0).toLocaleString('th-TH'));
    setText('statTotalItems', Number(s.total_items || 0).toLocaleString('th-TH') + ' รายการทั้งหมด');
    setText('statLinkCount', Number(s.link_count || 0).toLocaleString('th-TH'));
    setText('statDownloadCount', Number(s.total_downloads || 0).toLocaleString('th-TH') + ' ครั้ง');
    setText('statLastUpdated', data.updated_at_th ? 'อัปเดต ' + data.updated_at_th : '');

    if (!window.Chart) return;
    if (window.ChartDataLabels && !window.Chart.registry.plugins.get('datalabels')) {
      window.Chart.register(window.ChartDataLabels);
    }
    window.Chart.defaults.font.family = "'Google Sans', 'Noto Sans Thai', sans-serif";
    window.Chart.defaults.color = '#334155';

    const kpiCanvas = document.getElementById('chartKpiBar');
    if (kpiCanvas && data.kpi_breakdown) {
      const labels = data.kpi_breakdown.map((x) => x.short_label);
      const filesData = data.kpi_breakdown.map((x) => Number(x.file_count));
      const linksData = data.kpi_breakdown.map((x) => Number(x.link_count));

      if (charts.kpiBar) {
        charts.kpiBar.data.labels = labels;
        charts.kpiBar.data.datasets[0].data = filesData;
        charts.kpiBar.data.datasets[1].data = linksData;
        charts.kpiBar.update('none');
      } else {
        charts.kpiBar = new window.Chart(kpiCanvas, {
          type: 'bar',
          data: {
            labels: labels,
            datasets: [
              { label: 'ไฟล์เอกสารแนบ', data: filesData, backgroundColor: '#1d4ed8', borderRadius: 4, maxBarThickness: 28 },
              { label: 'ลิงก์ / หัวข้อ', data: linksData, backgroundColor: '#3b82f6', borderRadius: 4, maxBarThickness: 28 },
            ],
          },
          options: {
            responsive: true,
            maintainAspectRatio: false,
            interaction: { mode: 'index', intersect: false },
            plugins: {
              legend: { position: 'top', align: 'end' },
              datalabels: {
                display: (ctx) => ctx.dataset.data[ctx.dataIndex] > 0,
                anchor: 'end',
                align: 'top',
                offset: 1,
                font: { size: 11, weight: '600' },
                color: '#334155',
              },
              tooltip: {
                callbacks: {
                  title: (items) => (data.kpi_breakdown[items[0].dataIndex] && data.kpi_breakdown[items[0].dataIndex].full_label) || items[0].label,
                },
              },
            },
            scales: {
              x: { grid: { display: false } },
              y: { beginAtZero: true, ticks: { precision: 0 }, grid: { color: '#e2e8f0' } },
            },
          },
        });
      }
    }

    const trendCanvas = document.getElementById('chartYearTrend');
    if (trendCanvas && data.year_trend) {
      const labels = data.year_trend.map((x) => 'ปี ' + x.year);
      const totals = data.year_trend.map((x) => Number(x.total_items));
      const files = data.year_trend.map((x) => Number(x.file_count));

      if (charts.yearTrend) {
        charts.yearTrend.data.labels = labels;
        charts.yearTrend.data.datasets[0].data = totals;
        charts.yearTrend.data.datasets[1].data = files;
        charts.yearTrend.update('none');
      } else {
        charts.yearTrend = new window.Chart(trendCanvas, {
          type: 'line',
          data: {
            labels: labels,
            datasets: [
              { label: 'รายการทั้งหมด', data: totals, borderColor: '#1e3a8a', backgroundColor: 'rgba(30, 58, 138, 0.10)', fill: true, tension: 0.35, pointRadius: 4, pointBackgroundColor: '#1e3a8a' },
              { label: 'ไฟล์เอกสาร', data: files, borderColor: '#1d4ed8', backgroundColor: 'rgba(29, 78, 216, 0.10)', fill: true, tension: 0.35, pointRadius: 4, pointBackgroundColor: '#1d4ed8' },
            ],
          },
          options: {
            responsive: true,
            maintainAspectRatio: false,
            plugins: {
              legend: { position: 'top', align: 'end' },
              datalabels: { align: 'top', offset: 4, font: { size: 11, weight: '600' } },
            },
            scales: {
              x: { grid: { display: false } },
              y: { beginAtZero: true, ticks: { precision: 0 }, grid: { color: '#e2e8f0' } },
            },
          },
        });
      }
    }

    const doughnutCanvas = document.getElementById('chartTypeDoughnut');
    if (doughnutCanvas && data.type_distribution) {
      const labels = data.type_distribution.map((x) => x.label);
      const values = data.type_distribution.map((x) => Number(x.count));
      const colors = ['#1d4ed8', '#0ea5e9', '#10b981', '#f59e0b', '#64748b'];

      if (charts.typeDoughnut) {
        charts.typeDoughnut.data.labels = labels;
        charts.typeDoughnut.data.datasets[0].data = values;
        charts.typeDoughnut.update('none');
      } else {
        charts.typeDoughnut = new window.Chart(doughnutCanvas, {
          type: 'doughnut',
          data: {
            labels: labels,
            datasets: [{ data: values, backgroundColor: colors, borderWidth: 2, borderColor: '#ffffff' }],
          },
          options: {
            responsive: true,
            maintainAspectRatio: false,
            cutout: '62%',
            plugins: {
              legend: { position: 'bottom', labels: { padding: 12, boxWidth: 12 } },
              datalabels: { display: (ctx) => ctx.dataset.data[ctx.dataIndex] > 0, color: '#ffffff', font: { size: 12, weight: '700' } },
            },
          },
        });
      }
    }
  }

  function startRealtimeDashboard(year) {
    if (!document.getElementById('chartKpiBar') && !document.getElementById('statKpiCount')) return;
    loadDashboardStats(year);
    if (realtimeTimer) clearInterval(realtimeTimer);
    realtimeTimer = setInterval(() => {
      if (!document.hidden) loadDashboardStats(year);
    }, 25000);

    const refreshBtn = document.getElementById('btnManualRefreshStats');
    if (refreshBtn) {
      refreshBtn.addEventListener('click', () => {
        loadDashboardStats(year);
        toast('info', 'อัปเดตข้อมูลล่าสุดเรียบร้อย');
      });
    }
  }

  
  function initSmartSearch() {
    const modalEl = document.getElementById('itaSmartSearchModal');
    const inputEl = document.getElementById('itaSmartSearchInput');
    const yearEl = document.getElementById('itaSmartSearchYear');
    const typeEl = document.getElementById('itaSmartSearchType');
    const clearBtn = document.getElementById('itaSmartSearchClear');
    const resultsEl = document.getElementById('itaSmartSearchResults');
    const countEl = document.getElementById('itaSmartSearchCount');

    if (!modalEl || !inputEl) return;

    let bsModal = null;
    let debounceTimer = null;

    function openSearch() {
      if (!bsModal && window.bootstrap) bsModal = new window.bootstrap.Modal(modalEl);
      if (bsModal) bsModal.show();
      setTimeout(() => inputEl.focus(), 200);
    }

    document.querySelectorAll('[data-ita-open-search="1"]').forEach((btn) => {
      btn.addEventListener('click', function (ev) {
        ev.preventDefault();
        openSearch();
      });
    });

    document.addEventListener('keydown', function (ev) {
      if ((ev.ctrlKey || ev.metaKey) && ev.key.toLowerCase() === 'k') {
        ev.preventDefault();
        openSearch();
      }
    });

    function highlightText(text, query) {
      const safe = escapeHtml(text);
      if (!query) return safe;
      const escapedQ = query.replace(/[.*+?^${}()|[\]\\]/g, '\\$&');
      return safe.replace(new RegExp('(' + escapedQ + ')', 'gi'), '<mark class="ita-search-mark">$1</mark>');
    }

    async function runSearch() {
      const q = inputEl.value.trim();
      const year = yearEl ? yearEl.value : '';
      const type = typeEl ? typeEl.value : 'all';

      if (q.length < 2 && year === '') {
        countEl.textContent = '';
        resultsEl.innerHTML =
          '<div class="text-center py-5 text-muted"><i data-lucide="file-search" style="width:40px;height:40px;opacity:.45" class="mb-2"></i><div class="fw-medium">พิมพ์อย่างน้อย 2 ตัวอักษร หรือเลือกปีงบประมาณเพื่อค้นหา</div></div>';
        refreshIcons();
        return;
      }

      resultsEl.innerHTML =
        '<div class="text-center py-4 text-muted"><div class="spinner-border spinner-border-sm text-primary me-2"></div>กำลังค้นหาข้อมูล...</div>';

      try {
        const params = new URLSearchParams({ q, year, type });
        const res = await fetch(basePath + 'api/smart_search.php?' + params.toString(), { headers: { Accept: 'application/json' } });
        const json = await res.json();
        if (!json.success) {
          resultsEl.innerHTML = '<div class="alert alert-danger rounded-sm">' + escapeHtml(json.message || 'ค้นหาไม่สำเร็จ') + '</div>';
          return;
        }

        const items = json.results || [];
        countEl.textContent = 'พบ ' + items.length + ' รายการ';

        if (items.length === 0) {
          resultsEl.innerHTML =
            '<div class="text-center py-5 text-muted"><i data-lucide="file-search" style="width:40px;height:40px;opacity:.45" class="mb-2"></i><div class="fw-medium">ไม่พบข้อมูลที่ตรงกับ "' +
            escapeHtml(q) +
            '"</div></div>';
          refreshIcons();
          return;
        }

        resultsEl.innerHTML = items
          .map((item) => {
            const badgeClass =
              item.kind === 'file' ? 'badge-soft-primary' : item.kind === 'link' ? 'badge-soft-info' : item.kind === 'moit' ? 'badge-soft-navy' : 'badge-soft-warning';
            const kindLabel =
              item.kind === 'file' ? 'ไฟล์เอกสาร' : item.kind === 'link' ? 'ลิงก์เผยแพร่' : item.kind === 'moit' ? 'หมวด MOIT' : item.kind === 'kpi' ? 'ตัวชี้วัด' : 'หัวข้อ';

            const actionHref = item.url ? (item.external ? item.url : basePath + item.url) : '#';
            const targetAttr = item.external || item.kind === 'file' ? ' target="_blank" rel="noopener noreferrer"' : '';

            return (
              '<a class="ita-search-result-item" href="' + escapeHtml(actionHref) + '"' + targetAttr + '>' +
              '<div class="flex-grow-1" style="min-width:0;">' +
              '<div class="ita-badge-group mb-1">' +
              '<span class="badge ' + badgeClass + '">' + kindLabel + '</span>' +
              '<span class="badge badge-soft-muted">ปี ' + escapeHtml(item.year || '-') + '</span>' +
              (item.subtitle ? '<span class="small text-muted text-truncate align-self-center">' + highlightText(item.subtitle, q) + '</span>' : '') +
              '</div>' +
              '<div class="fw-semibold text-dark">' + highlightText(item.title, q) + '</div>' +
              (item.meta ? '<div class="small text-muted mt-1">' + highlightText(item.meta, q) + '</div>' : '') +
              '</div>' +
              '<span class="btn btn-sm ita-btn-icon btn-soft-primary flex-shrink-0"><i data-lucide="' +
              (item.kind === 'file' ? 'download' : 'arrow-up-right') +
              '" style="width:15px;height:15px;"></i></span>' +
              '</a>'
            );
          })
          .join('');
        refreshIcons();
      } catch (e) {
        resultsEl.innerHTML = '<div class="alert alert-danger rounded-sm">ไม่สามารถเชื่อมต่อระบบค้นหาได้ในขณะนี้</div>';
      }
    }

    function scheduleSearch() {
      clearTimeout(debounceTimer);
      debounceTimer = setTimeout(runSearch, 240);
    }

    inputEl.addEventListener('input', scheduleSearch);
    if (yearEl) yearEl.addEventListener('change', runSearch);
    if (typeEl) typeEl.addEventListener('change', runSearch);
    if (clearBtn) {
      clearBtn.addEventListener('click', function () {
        inputEl.value = '';
        runSearch();
        inputEl.focus();
      });
    }
  }

  
  function initDropzones(root) {
    (root || document).querySelectorAll('.ita-dropzone').forEach((zone) => {
      if (zone.dataset.dzBound === '1') return;
      zone.dataset.dzBound = '1';
      const input = zone.querySelector('input[type="file"]');
      const label = zone.querySelector('[data-dropzone-filename]');
      if (!input) return;

      zone.addEventListener('click', (e) => {
        if (e.target !== input) input.click();
      });

      ['dragenter', 'dragover'].forEach((evt) => {
        zone.addEventListener(evt, (e) => {
          e.preventDefault();
          zone.classList.add('dragover');
        });
      });
      ['dragleave', 'drop'].forEach((evt) => {
        zone.addEventListener(evt, (e) => {
          e.preventDefault();
          zone.classList.remove('dragover');
        });
      });

      zone.addEventListener('drop', (e) => {
        if (e.dataTransfer && e.dataTransfer.files && e.dataTransfer.files.length > 0) {
          input.files = e.dataTransfer.files;
          input.dispatchEvent(new Event('change'));
        }
      });

      input.addEventListener('change', () => {
        if (input.files && input.files[0] && label) {
          const f = input.files[0];
          const sizeMb = (f.size / (1024 * 1024)).toFixed(2);
          label.innerHTML = '<span class="text-primary fw-semibold">' + escapeHtml(f.name) + '</span> <span class="text-muted">(' + sizeMb + ' MB)</span>';
        }
      });
    });
  }

  
  function initAdminWorkspace() {
    const root = document.getElementById('itaAdminWorkspaceRoot');
    const container = document.getElementById('itaAdminWorkspaceContainer');
    if (!root || !container) return;

    const kpiModalEl = document.getElementById('itaKpiModal');
    const moitModalEl = document.getElementById('itaMoitModal');
    const docModalEl = document.getElementById('itaDocModal');

    const kpiModal = kpiModalEl && window.bootstrap ? new window.bootstrap.Modal(kpiModalEl) : null;
    const moitModal = moitModalEl && window.bootstrap ? new window.bootstrap.Modal(moitModalEl) : null;
    const docModal = docModalEl && window.bootstrap ? new window.bootstrap.Modal(docModalEl) : null;

    function getOpenState() {
      const openKpis = new Set();
      const openMoits = new Set();
      container.querySelectorAll('[data-kpi-collapse].show').forEach((el) => openKpis.add(String(el.dataset.kpiCollapse)));
      container.querySelectorAll('[data-moit-collapse].show').forEach((el) => openMoits.add(String(el.dataset.moitCollapse)));
      return { openKpis, openMoits, scrollY: window.scrollY };
    }

    function restoreStateAndHighlight(state, active) {
      const targetKpis = new Set(state.openKpis);
      const targetMoits = new Set(state.openMoits);
      if (active && active.kpi_id) targetKpis.add(String(active.kpi_id));
      if (active && active.moit_id) targetMoits.add(String(active.moit_id));

      
      container.querySelectorAll('[data-kpi-collapse]').forEach((el) => {
        const id = String(el.dataset.kpiCollapse);
        const shouldOpen = targetKpis.has(id);
        el.classList.toggle('show', shouldOpen);
        const toggleBtn = container.querySelector('[data-bs-target="#adminKpi' + id + '"]');
        if (toggleBtn) toggleBtn.setAttribute('aria-expanded', shouldOpen ? 'true' : 'false');
      });

      container.querySelectorAll('[data-moit-collapse]').forEach((el) => {
        const id = String(el.dataset.moitCollapse);
        const shouldOpen = targetMoits.has(id);
        el.classList.toggle('show', shouldOpen);
        const toggleBtn = container.querySelector('[data-bs-target="#adminMoit' + id + '"]');
        if (toggleBtn) toggleBtn.setAttribute('aria-expanded', shouldOpen ? 'true' : 'false');
      });

      
      window.scrollTo({ top: state.scrollY, behavior: 'instant' });

      
      if (active && active.type && active.id) {
        const attr =
          active.type === 'kpi'
            ? '[data-kpi-item="' + active.id + '"]'
            : active.type === 'moit'
            ? '[data-moit-item="' + active.id + '"]'
            : '[data-ita-item="' + active.id + '"]';
        const targetEl = container.querySelector(attr);
        if (targetEl) {
          targetEl.classList.add('ita-active-highlight');
          setTimeout(() => targetEl.classList.remove('ita-active-highlight'), 3500);
        }
      }
    }

    function appendFilterFields(formData) {
      formData.append('_csrf', csrfToken);
      formData.append('filter_year', root.dataset.filterYear || '');
      formData.append('filter_dep', root.dataset.filterDep || '');
      formData.append('filter_kpi_id', root.dataset.filterKpiId || '0');
      formData.append('filter_view', root.dataset.filterView || 'accordion');
      formData.append('filter_page', root.dataset.filterPage || '1');
      formData.append('filter_per_page', root.dataset.filterPerPage || '25');
    }

    function syncSelectOptions(elOrId, items, mapFn) {
      const sel = typeof elOrId === 'string' ? document.getElementById(elOrId) : elOrId;
      if (!sel || !Array.isArray(items)) return;
      const mapped = items.map(mapFn);

      if (sel.tomselect) {
        const ts = sel.tomselect;
        const prevVal = String(ts.getValue() ?? '');
        ts.clear(true);
        ts.clearOptions();
        mapped.forEach((opt) => {
          ts.addOption({ value: String(opt.value), text: String(opt.text) });
        });
        ts.refreshOptions(false);
        if (prevVal !== '' && Object.prototype.hasOwnProperty.call(ts.options, prevVal)) {
          ts.setValue(prevVal, true);
        } else if (mapped.length > 0) {
          ts.setValue(String(mapped[0].value), true);
        }
      } else {
        const prevVal = sel.value;
        sel.innerHTML = mapped
          .map((opt) => '<option value="' + escapeHtml(opt.value) + '">' + escapeHtml(opt.text) + '</option>')
          .join('');
        if (prevVal && mapped.some((opt) => String(opt.value) === String(prevVal))) {
          sel.value = prevVal;
        }
      }
    }

    function syncKpiSelectOptions(kpisList) {
      syncSelectOptions('moitModalKpi', kpisList, (k) => ({
        value: k.id,
        text: k.text || k.kpi || '',
      }));
    }

    function syncMoitSelectOptions(moitsList) {
      syncSelectOptions('docModalMoit', moitsList, (m) => ({
        value: m.id,
        text: m.moit || '',
      }));
    }

    const docMoitEl = document.getElementById('docModalMoit');
    if (docMoitEl) {
      docMoitEl.addEventListener('change', function () {
        const subEl = document.getElementById('docModalSubtitle');
        if (!subEl) return;
        const selectedOpt = docMoitEl.options[docMoitEl.selectedIndex];
        if (selectedOpt) subEl.textContent = selectedOpt.text || '';
      });
    }

    async function sendCrudRequest(formData, submitBtn, modalInstance) {
      const prevState = getOpenState();
      appendFilterFields(formData);

      let origBtnHtml = '';
      if (submitBtn) {
        origBtnHtml = submitBtn.innerHTML;
        submitBtn.disabled = true;
        submitBtn.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span>กำลังบันทึก...';
      }

      try {
        const res = await fetch(basePath + 'api/ita_crud.php', {
          method: 'POST',
          headers: { Accept: 'application/json', 'X-CSRF-Token': csrfToken },
          body: formData,
        });
        const json = await res.json();
        if (!json.success) {
          toast('error', json.message || 'ไม่สามารถบันทึกข้อมูลได้');
          return;
        }

        if (modalInstance) modalInstance.hide();
        if (typeof json.html === 'string') {
          container.innerHTML = json.html;
          refreshIcons();
          restoreStateAndHighlight(prevState, json.active);
        }
        if (json.kpis_list) {
          syncKpiSelectOptions(json.kpis_list);
        }
        if (json.moits_list) {
          syncMoitSelectOptions(json.moits_list);
        }
        loadDashboardStats(root.dataset.filterYear || '');
        toast('success', json.message || 'บันทึกข้อมูลเรียบร้อย');
      } catch (err) {
        toast('error', 'เกิดข้อผิดพลาดในการเชื่อมต่อเซิร์ฟเวอร์');
      } finally {
        if (submitBtn) {
          submitBtn.disabled = false;
          submitBtn.innerHTML = origBtnHtml;
        }
      }
    }

    
    document.addEventListener('click', function (ev) {
      const modalTrigger = ev.target.closest('[data-ita-modal]');
      if (modalTrigger) {
        ev.preventDefault();
        const mode = modalTrigger.dataset.itaModal;

        if (mode === 'kpi-add' && kpiModal) {
          document.getElementById('kpiModalAction').value = 'kpi_create';
          document.getElementById('kpiModalId').value = '';
          document.getElementById('kpiModalTitle').textContent = 'เพิ่มตัวชี้วัด (KPI) ปีงบประมาณ ' + (modalTrigger.dataset.year || '');
          document.getElementById('kpiModalName').value = '';
          document.getElementById('kpiModalYear').value = modalTrigger.dataset.year || root.dataset.filterYear || '';
          document.getElementById('kpiModalRef').value = 'MOIT ';
          document.getElementById('kpiModalSort').value = '0';
          setSelectValue('kpiModalDep', 'คณะกรรมการ ITA');
          kpiModal.show();
          return;
        }

        if (mode === 'kpi-edit' && kpiModal) {
          const rec = JSON.parse(modalTrigger.dataset.record || '{}');
          document.getElementById('kpiModalAction').value = 'kpi_update';
          document.getElementById('kpiModalId').value = rec.id || '';
          document.getElementById('kpiModalTitle').textContent = 'แก้ไขตัวชี้วัด (KPI)';
          document.getElementById('kpiModalName').value = rec.kpi || '';
          document.getElementById('kpiModalYear').value = rec.year || root.dataset.filterYear || '';
          document.getElementById('kpiModalRef').value = rec.moit_ref || '';
          document.getElementById('kpiModalSort').value = rec.sort_order ?? 0;
          setSelectValue('kpiModalDep', rec.main_dep || '');
          kpiModal.show();
          return;
        }

        if (mode === 'moit-add' && moitModal) {
          document.getElementById('moitModalAction').value = 'moit_create';
          document.getElementById('moitModalId').value = '';
          document.getElementById('moitModalTitle').textContent = 'เพิ่มหมวดหมู่ MOIT';
          document.getElementById('moitModalYear').value = modalTrigger.dataset.year || root.dataset.filterYear || '';
          setSelectValue('moitModalKpi', modalTrigger.dataset.kpiId || '');
          document.getElementById('moitModalSort').value = '0';
          document.getElementById('moitModalName').value = '';
          moitModal.show();
          return;
        }

        if (mode === 'moit-edit' && moitModal) {
          const rec = JSON.parse(modalTrigger.dataset.record || '{}');
          document.getElementById('moitModalAction').value = 'moit_update';
          document.getElementById('moitModalId').value = rec.id || '';
          document.getElementById('moitModalTitle').textContent = 'แก้ไขหมวดหมู่ MOIT';
          document.getElementById('moitModalYear').value = rec.year || root.dataset.filterYear || '';
          setSelectValue('moitModalKpi', rec.kpi || '');
          document.getElementById('moitModalSort').value = rec.sort_order ?? 0;
          document.getElementById('moitModalName').value = rec.moit || '';
          moitModal.show();
          return;
        }

        if (mode === 'ita-add' && docModal) {
          document.getElementById('docModalAction').value = 'ita_create';
          document.getElementById('docModalId').value = '';
          document.getElementById('docModalKpiId').value = modalTrigger.dataset.kpiId || '';
          document.getElementById('docModalYear').value = modalTrigger.dataset.year || root.dataset.filterYear || '';
          document.getElementById('docModalTitle').textContent = 'อัปโหลดไฟล์ / เพิ่มรายการเอกสาร ITA';
          document.getElementById('docModalSubtitle').textContent = modalTrigger.dataset.moitName || '';
          setSelectValue('docModalMoit', modalTrigger.dataset.moitId || '');
          document.getElementById('docModalSort').value = modalTrigger.dataset.nextSort || '1';
          document.getElementById('docModalTopic').value = '';
          document.getElementById('docModalLink').value = '';
          setSelectValue('docModalHeading', 'N');
          document.getElementById('docModalFileInput').value = '';
          document.getElementById('docModalCurrentFileBox').classList.add('d-none');
          document.getElementById('docModalFileLabel').textContent = 'แนบไฟล์เอกสาร (PDF, Word, Excel, PowerPoint, รูปภาพ, ZIP สูงสุด 50 MB)';
          const dzLbl = document.querySelector('#docModalDropzone [data-dropzone-filename]');
          if (dzLbl) dzLbl.textContent = 'คลิกเพื่อเลือกไฟล์ หรือ ลากไฟล์มาวางที่นี่';
          docModal.show();
          return;
        }

        if (mode === 'ita-edit' && docModal) {
          const rec = JSON.parse(modalTrigger.dataset.record || '{}');
          document.getElementById('docModalAction').value = 'ita_update';
          document.getElementById('docModalId').value = rec.id || '';
          document.getElementById('docModalKpiId').value = rec.kpi_id || '';
          document.getElementById('docModalYear').value = rec.year || root.dataset.filterYear || '';
          document.getElementById('docModalTitle').textContent = 'แก้ไขรายการเอกสาร ITA';
          document.getElementById('docModalSubtitle').textContent = rec.moit_name || '';
          setSelectValue('docModalMoit', rec.moit || '');
          document.getElementById('docModalSort').value = rec.sort_code !== undefined ? rec.sort_code : (rec.sort_ita ?? '');
          document.getElementById('docModalTopic').value = rec.topic || '';
          document.getElementById('docModalLink').value = rec.filelink || '';
          setSelectValue('docModalHeading', rec.heading === 'Y' ? 'Y' : 'N');
          document.getElementById('docModalFileInput').value = '';

          const curBox = document.getElementById('docModalCurrentFileBox');
          if (rec.has_file) {
            curBox.classList.remove('d-none');
            document.getElementById('docModalCurrentFilename').textContent =
              (rec.filename || '') + (rec.file_size ? ' (' + rec.file_size + ')' : '');
            document.getElementById('docModalCurrentFileLink').href = basePath + 'download.php?id=' + rec.id;
            document.getElementById('docModalFileLabel').textContent = 'อัปโหลดไฟล์ใหม่เพื่อแทนที่ไฟล์เดิม (เว้นว่างหากต้องการใช้ไฟล์เดิม)';
          } else {
            curBox.classList.add('d-none');
            document.getElementById('docModalFileLabel').textContent = 'แนบไฟล์เอกสารเพิ่มเติม (สูงสุด 50 MB)';
          }
          const dzLbl = document.querySelector('#docModalDropzone [data-dropzone-filename]');
          if (dzLbl) dzLbl.textContent = 'คลิกเพื่อเลือกไฟล์ หรือ ลากไฟล์มาวางที่นี่';
          docModal.show();
          return;
        }
      }

      
      const delBtn = ev.target.closest('[data-ita-ajax-delete]');
      if (delBtn) {
        ev.preventDefault();
        const delAction = delBtn.dataset.itaAjaxDelete;
        const recId = delBtn.dataset.recordId;
        const title = delBtn.dataset.confirmTitle || 'ยืนยันการลบข้อมูล?';
        const text = delBtn.dataset.confirmText || 'ข้อมูลที่ลบจะไม่สามารถกู้คืนได้';

        const doDelete = () => {
          const fd = new FormData();
          fd.append('action', delAction);
          fd.append('id', recId);
          sendCrudRequest(fd, null, null);
        };

        if (window.Swal) {
          window.Swal.fire({
            title: title,
            text: text,
            icon: 'warning',
            showCancelButton: true,
            confirmButtonColor: '#dc2626',
            cancelButtonColor: '#64748b',
            confirmButtonText: 'ยืนยันลบ',
            cancelButtonText: 'ยกเลิก',
            reverseButtons: true,
            customClass: { popup: 'rounded-sm' },
          }).then((r) => {
            if (r.isConfirmed) doDelete();
          });
        } else if (window.confirm(title + '\n' + text)) {
          doDelete();
        }
      }
    });

    
    const kpiForm = document.getElementById('itaKpiForm');
    if (kpiForm) {
      kpiForm.addEventListener('submit', function (ev) {
        ev.preventDefault();
        sendCrudRequest(new FormData(kpiForm), document.getElementById('kpiModalSubmitBtn'), kpiModal);
      });
    }
    const moitForm = document.getElementById('itaMoitForm');
    if (moitForm) {
      moitForm.addEventListener('submit', function (ev) {
        ev.preventDefault();
        sendCrudRequest(new FormData(moitForm), document.getElementById('moitModalSubmitBtn'), moitModal);
      });
    }
    const docForm = document.getElementById('itaDocForm');
    if (docForm) {
      docForm.addEventListener('submit', function (ev) {
        ev.preventDefault();
        sendCrudRequest(new FormData(docForm), document.getElementById('docModalSubmitBtn'), docModal);
      });
    }

    
    const btnAutoSort = document.getElementById('btnAutoSortYear');
    if (btnAutoSort) {
      btnAutoSort.addEventListener('click', function () {
        const fd = new FormData();
        fd.append('action', 'auto_sort_year');
        sendCrudRequest(fd, btnAutoSort, null);
      });
    }

    const btnExp = document.getElementById('btnExpandAllAdmin');
    const btnCol = document.getElementById('btnCollapseAllAdmin');
    if (btnExp) {
      btnExp.addEventListener('click', function () {
        container.querySelectorAll('.collapse').forEach(function (el) {
          window.bootstrap.Collapse.getOrCreateInstance(el, { toggle: false }).show();
        });
      });
    }
    if (btnCol) {
      btnCol.addEventListener('click', function () {
        container.querySelectorAll('.collapse').forEach(function (el) {
          window.bootstrap.Collapse.getOrCreateInstance(el, { toggle: false }).hide();
        });
      });
    }
  }

  
  function jumpToMoit(kpiId, moitId) {
    if (kpiId) {
      const kpiCol = document.getElementById('collapseKpi' + kpiId) || document.getElementById('adminKpi' + kpiId);
      if (kpiCol && window.bootstrap) {
        window.bootstrap.Collapse.getOrCreateInstance(kpiCol, { toggle: false }).show();
      }
    }
    if (moitId) {
      const moitCol = document.getElementById('collapseMoit' + moitId) || document.getElementById('adminMoit' + moitId);
      if (moitCol && window.bootstrap) {
        window.bootstrap.Collapse.getOrCreateInstance(moitCol, { toggle: false }).show();
      }
      const moitCard = document.getElementById('moit-' + moitId) || document.querySelector('[data-moit-item="' + moitId + '"]');
      if (moitCard) {
        setTimeout(() => {
          moitCard.scrollIntoView({ behavior: 'smooth', block: 'center' });
          moitCard.classList.add('ita-active-highlight');
          setTimeout(() => moitCard.classList.remove('ita-active-highlight'), 2800);
        }, 140);
      }
    }
  }

  function copyTextToClipboard(text) {
    if (navigator.clipboard && navigator.clipboard.writeText) {
      navigator.clipboard.writeText(text).then(() => {
        toast('success', 'คัดลอกลิงก์อ้างอิงเรียบร้อย');
      }).catch(() => {
        toast('info', text);
      });
    } else {
      const ta = document.createElement('textarea');
      ta.value = text;
      ta.style.position = 'fixed';
      ta.style.opacity = '0';
      document.body.appendChild(ta);
      ta.select();
      try {
        document.execCommand('copy');
        toast('success', 'คัดลอกลิงก์อ้างอิงเรียบร้อย');
      } catch (e) {}
      document.body.removeChild(ta);
    }
  }

  function initNavigationHelpers() {
    document.addEventListener('click', function (ev) {
      const jumpBtn = ev.target.closest('[data-jump-moit]');
      if (jumpBtn) {
        ev.preventDefault();
        jumpToMoit(jumpBtn.dataset.jumpKpi, jumpBtn.dataset.jumpMoit);
        return;
      }

      const copyHashBtn = ev.target.closest('[data-copy-link]');
      if (copyHashBtn) {
        ev.preventDefault();
        ev.stopPropagation();
        const url = window.location.origin + window.location.pathname + window.location.search + copyHashBtn.dataset.copyLink;
        copyTextToClipboard(url);
        return;
      }

      const copyPubBtn = ev.target.closest('[data-copy-public-link]');
      if (copyPubBtn) {
        ev.preventDefault();
        ev.stopPropagation();
        const resolved = new URL(copyPubBtn.dataset.copyPublicLink, window.location.href).href;
        copyTextToClipboard(resolved);
      }
    });

    
    const hash = window.location.hash || '';
    if (hash.startsWith('#moit-')) {
      const mid = hash.replace('#moit-', '');
      const card = document.getElementById('moit-' + mid);
      if (card) {
        const kpiWrap = card.closest('[id^="collapseKpi"]');
        const kid = kpiWrap ? kpiWrap.id.replace('collapseKpi', '') : '';
        jumpToMoit(kid, mid);
      }
    } else if (hash.startsWith('#kpi-')) {
      const kid = hash.replace('#kpi-', '');
      const kpiCol = document.getElementById('collapseKpi' + kid);
      if (kpiCol && window.bootstrap) {
        window.bootstrap.Collapse.getOrCreateInstance(kpiCol, { toggle: false }).show();
      }
    }
  }

  
  function initDeclarativeActions() {
    document.addEventListener('click', function (ev) {
      const btn = ev.target.closest('[data-confirm-post]');
      if (!btn) return;
      ev.preventDefault();
      let fields = {};
      try {
        fields = JSON.parse(btn.dataset.fields || '{}');
      } catch (e) {}
      confirmPost({
        title: btn.dataset.confirmTitle || 'ยืนยันการดำเนินการ?',
        text: btn.dataset.confirmText || '',
        confirmText: btn.dataset.confirmBtn || 'ยืนยัน',
        action: btn.dataset.confirmPost,
        fields: fields,
      });
    });
  }

  function initCreditGuard() {
    const footer = document.querySelector('footer.ita-footer');
    if (!footer) return;
    const sel = '[data-ita-license="MIT"][data-ita-sig="0e952a955cb8a6b0"]';
    const orig = footer.querySelector(sel);
    if (!orig) return;
    const snapshot = orig.outerHTML;
    const expectedText = (orig.textContent || '').replace(/\s+/g, ' ').trim();
    const parent = orig.parentElement;
    if (!parent || typeof MutationObserver !== 'function') return;

    let restoring = false;
    const ensureIntact = function () {
      if (restoring) return;
      restoring = true;
      try {
        let el = parent.querySelector(sel);
        if (!el || (el.textContent || '').replace(/\s+/g, ' ').trim() !== expectedText) {
          if (el) el.remove();
          parent.insertAdjacentHTML('afterbegin', snapshot);
          refreshIcons();
          return;
        }
        const cs = window.getComputedStyle(el);
        if (cs.display === 'none' || cs.visibility === 'hidden' || parseFloat(cs.opacity) < 0.5) {
          el.style.setProperty('display', 'flex', 'important');
          el.style.setProperty('visibility', 'visible', 'important');
          el.style.setProperty('opacity', '1', 'important');
        }
      } finally {
        restoring = false;
      }
    };

    const obs = new MutationObserver(ensureIntact);
    obs.observe(parent, {
      childList: true,
      subtree: true,
      characterData: true,
      attributes: true,
      attributeFilter: ['style', 'class', 'hidden']
    });
  }

  function initModalAccessibilityFix() {
    document.addEventListener('hide.bs.modal', function (ev) {
      const modal = ev.target;
      const active = document.activeElement;
      if (modal && active && modal.contains(active) && typeof active.blur === 'function') {
        active.blur();
      }
    });
  }

  document.addEventListener('DOMContentLoaded', function () {
    refreshIcons();
    initSidebar();
    initSearchableSelects(document);
    initSmartSearch();
    initDropzones(document);
    initAdminWorkspace();
    initNavigationHelpers();
    initDeclarativeActions();
    initCreditGuard();
    initModalAccessibilityFix();

    const dashEl = document.querySelector('[data-ita-dashboard-year]');
    if (dashEl) {
      startRealtimeDashboard(dashEl.dataset.itaDashboardYear || '');
    }
  });

  window.ITAApp = {
    toast,
    confirmPost,
    submitHiddenPost,
    refreshIcons,
    initSearchableSelects,
    setSelectValue,
    loadDashboardStats,
    startRealtimeDashboard,
    csrfToken,
    basePath,
  };
})(window, document);
