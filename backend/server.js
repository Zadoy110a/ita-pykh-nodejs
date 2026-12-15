/**
 * ============================================================================
 *  FILE      : backend/server.js
 *  ROLE      : Standalone Node.js + Express REST API Server (Port 4000)
 *  ENDPOINTS :
 *    - Public  : /api/health, /api/public/portal, /api/public/download/:id,
 *                /api/public/export
 *    - Auth    : /api/auth/login, /api/auth/logout, /api/auth/me
 *    - Admin   : /api/admin/bootstrap, /api/admin/upload, /api/admin/years,
 *                /api/admin/kpis, /api/admin/moits, /api/admin/ita,
 *                /api/admin/users, /api/admin/settings
 * ============================================================================
 */

const express      = require("express");
const cors         = require("cors");
const cookieParser = require("cookie-parser");
const multer       = require("multer");
const path         = require("path");
const fs           = require("fs");

const { readDB, writeDB, nextId, logAudit } = require("./lib/db");
const {
  COOKIE_NAME,
  hashPassword,
  verifyPassword,
  signSession,
  verifyToken,
  requireRoles,
} = require("./lib/auth");

const app          = express();
const PORT         = process.env.PORT         || 4000;
const FRONTEND_URL = process.env.FRONTEND_URL || "http://localhost:3000";

// ----------------------------------------------------------------------------
// 1. GLOBAL MIDDLEWARES (CORS + JSON Parser + Cookies + Static Uploads)
// ----------------------------------------------------------------------------

// Allow frontend origin to exchange HttpOnly session cookies cleanly
app.use(
  cors({
    origin      : [FRONTEND_URL, "http://localhost:3000", "http://127.0.0.1:3000"],
    credentials : true,
  })
);
app.use(express.json({ limit: "15mb" }));
app.use(cookieParser());

// ----------------------------------------------------------------------------
// 1B. NODE.JS SECURITY WAF GUARD (Adapted from DetectGuard.php)
// ----------------------------------------------------------------------------
const WAF_PATTERNS = [
  { name: "SQL Injection Probe",    severity: "high",   re: /(\bunion\b.+\bselect\b|'\s*or\s*1\s*=\s*1|\bdrop\s+table\b|\bsleep\s*\()/i },
  { name: "XSS Payload Detected",   severity: "medium", re: /(<\s*script\b|javascript:|on(error|load)\s*=)/i },
  { name: "Path Traversal Attempt", severity: "high",   re: /(\.\.[\/\\]|\/etc\/passwd|win\.ini)/i },
];

app.use((req, res, next) => {
  if (req.path.startsWith("/api/admin/security")) return next();
  const db = readDB();
  const ip = String(req.headers["x-forwarded-for"] || req.socket.remoteAddress || "127.0.0.1").split(",")[0].trim();

  // Reject explicitly blocked IPs
  if (db.blocked_ips.some((b) => b.ip === ip)) {
    return res.status(403).json({ success: false, message: "Access denied by ITA Security Guard" });
  }

  // Inspect URL + query string for common web attack signatures
  const rawUrl = decodeURIComponent(req.originalUrl || "");
  for (const rule of WAF_PATTERNS) {
    if (rule.re.test(rawUrl)) {
      db.security_events.unshift({
        id         : nextId(db.security_events),
        ip,
        threat     : rule.name,
        severity   : rule.severity,
        method     : req.method,
        path       : rawUrl.slice(0, 180),
        action     : "BLOCKED",
        user_agent : String(req.headers["user-agent"] || "unknown").slice(0, 120),
        created_at : new Date().toISOString(),
      });
      db.security_events = db.security_events.slice(0, 100);
      writeDB(db);
      return res.status(403).json({ success: false, message: `Blocked by WAF: ${rule.name}` });
    }
  }
  return next();
});

// Ensure local upload directory exists and serve uploaded PDFs/images
const UPLOAD_DIR = path.join(__dirname, "uploads");
if (!fs.existsSync(UPLOAD_DIR)) {
  fs.mkdirSync(UPLOAD_DIR, { recursive: true });
}
app.use("/uploads", express.static(UPLOAD_DIR));

// Configure Multer disk storage with collision-proof filenames
const upload = multer({
  storage: multer.diskStorage({
    destination : (_req, _file, cb) => cb(null, UPLOAD_DIR),
    filename    : (_req, file, cb) => {
      const ext  = path.extname(file.originalname) || ".pdf";
      const slug = `${Date.now()}-${Math.random().toString(36).slice(2, 8)}${ext}`;
      cb(null, slug);
    },
  }),
});

// ----------------------------------------------------------------------------
// 2. HEALTH CHECK
// ----------------------------------------------------------------------------

app.get("/api/health", (_req, res) => {
  res.json({
    success : true,
    service : "ita-renovated-backend",
    port    : PORT,
    runtime : `Node ${process.version}`,
  });
});

// ----------------------------------------------------------------------------
// 3. PUBLIC ITA PORTAL API (Nested KPI -> MOIT -> ITA Evidence Tree)
// ----------------------------------------------------------------------------

app.get("/api/public/portal", (req, res) => {
  const db = readDB();

  // Resolve active fiscal year (defaults to year marked is_default === 1)
  const fallbackYear =
    db.fiscal_years.find((y) => Number(y.is_default) === 1)?.year_th ||
    db.fiscal_years[0]?.year_th ||
    "2570";

  const year      = String(req.query.year   || fallbackYear);
  const query     = String(req.query.q      || "").trim().toLowerCase();
  const kpiFilter = req.query.kpi_id ? Number(req.query.kpi_id) : null;
  const depFilter = String(req.query.dep    || "").trim();

  // Filter KPIs belonging to the requested fiscal year
  const yearKpis = db.kpis
    .filter((k) => String(k.year) === year)
    .sort((a, b) => Number(a.sort_order || 0) - Number(b.sort_order || 0));

  const departments = Array.from(
    new Set(yearKpis.map((k) => String(k.main_dep || "").trim()).filter(Boolean))
  );

  // Build hierarchical tree: KPI -> MOIT -> Evidence Items
  let totalMoits       = 0;
  let totalEvidence    = 0;
  let publishedCount   = 0;
  let totalDownloads   = 0;

  const tree = yearKpis
    .filter((k) => (!kpiFilter || Number(k.id) === kpiFilter) && (!depFilter || String(k.main_dep || "").trim() === depFilter))
    .map((kpi) => {
      const moits = db.moits
        .filter((m) => String(m.kpi) === String(kpi.id) && String(m.year) === year)
        .sort((a, b) => Number(a.sort_order || 0) - Number(b.sort_order || 0))
        .map((moit) => {
          const items = db.ita_items
            .filter((it) => Number(it.moit) === Number(moit.id) && String(it.year) === year)
            .sort((a, b) => Number(a.sort_ita || 0) - Number(b.sort_ita || 0));

          // Non-heading items represent uploadable evidence requirements
          const evidenceItems  = items.filter((it) => it.heading !== "Y");
          const uploadedItems  = evidenceItems.filter(
            (it) => Boolean(it.fileita && String(it.fileita).trim()) ||
                    Boolean(it.filelink && String(it.filelink).trim())
          );

          const moitDownloads = items.reduce((s, it) => s + Number(it.download_count || 0), 0);

          // Apply instant search filter across MOIT title & sub-topics
          const matchesQuery =
            !query ||
            String(moit.moit || "").toLowerCase().includes(query) ||
            String(kpi.kpi || "").toLowerCase().includes(query) ||
            String(kpi.main_dep || "").toLowerCase().includes(query) ||
            items.some((it) => String(it.topic || "").toLowerCase().includes(query));

          if (!matchesQuery) return null;

          totalMoits     += 1;
          totalEvidence  += evidenceItems.length;
          publishedCount += uploadedItems.length;
          totalDownloads += moitDownloads;

          return {
            ...moit,
            items,
            evidence_total     : evidenceItems.length,
            evidence_published : uploadedItems.length,
            completion_pct     : evidenceItems.length > 0
              ? Math.round((uploadedItems.length / evidenceItems.length) * 100)
              : 0,
          };
        })
        .filter(Boolean);

      const kpiTotal = moits.reduce((s, m) => s + m.evidence_total, 0);
      const kpiDone  = moits.reduce((s, m) => s + m.evidence_published, 0);

      return {
        ...kpi,
        moits,
        moit_count         : moits.length,
        evidence_total     : kpiTotal,
        evidence_published : kpiDone,
        completion_pct     : kpiTotal > 0 ? Math.round((kpiDone / kpiTotal) * 100) : 0,
      };
    })
    .filter((k) => k.moits.length > 0 || !query);

  const overallPct = totalEvidence > 0
    ? Math.round((publishedCount / totalEvidence) * 100)
    : 0;

  // Build MOIT Readiness Strip (quick-jump pills for all MOITs in the active year)
  const readinessStrip = tree.flatMap((k) =>
    k.moits.map((m) => {
      const match = String(m.moit || "").match(/^(MOIT\s*\d+)/i);
      return {
        id                 : m.id,
        kpi_id             : k.id,
        badge              : match ? match[1] : `MOIT #${m.id}`,
        title              : m.moit,
        evidence_total     : m.evidence_total,
        evidence_published : m.evidence_published,
        ready              : m.evidence_published > 0,
      };
    })
  );

  // Build 6 Most Recently Updated Published Documents for the active year
  const moitById = {};
  const kpiById  = {};
  yearKpis.forEach((k) => { kpiById[String(k.id)] = k; });
  db.moits.filter((m) => String(m.year) === year).forEach((m) => { moitById[String(m.id)] = m; });

  const recentDocs = db.ita_items
    .filter(
      (it) =>
        String(it.year) === year &&
        it.heading !== "Y" &&
        (Boolean(it.fileita && String(it.fileita).trim()) || Boolean(it.filelink && String(it.filelink).trim()))
    )
    .sort((a, b) => String(b.updated_at || b.stamp || "").localeCompare(String(a.updated_at || a.stamp || "")) || Number(b.id) - Number(a.id))
    .slice(0, 6)
    .map((it) => {
      const m = moitById[String(it.moit)];
      const k = m ? kpiById[String(m.kpi)] : null;
      const badgeMatch = String(m?.moit || "").match(/^(MOIT\s*\d+)/i);
      const hasFile = Boolean(it.fileita && String(it.fileita).trim());
      const url = hasFile
        ? (String(it.fileita).startsWith("/") || String(it.fileita).startsWith("http") ? it.fileita : `/uploads/${it.fileita}`)
        : String(it.filelink || "").trim();
      return {
        id           : it.id,
        moit_id      : Number(it.moit),
        moit_badge   : badgeMatch ? badgeMatch[1] : "MOIT",
        topic        : it.topic,
        updater_name : k?.main_dep || "คณะกรรมการ ITA",
        has_file     : hasFile,
        file_size    : it.file_size || "",
        url,
        updated_at   : it.updated_at || it.stamp || new Date().toISOString(),
      };
    });

  // Multi-year publication comparison for Analytics Trend Chart
  const yearComparison = db.fiscal_years.map((fy) => {
    const yItems = db.ita_items.filter((it) => String(it.year) === String(fy.year_th) && it.heading !== "Y");
    const yPub   = yItems.filter(
      (it) => Boolean(it.fileita && String(it.fileita).trim()) || Boolean(it.filelink && String(it.filelink).trim())
    );
    return {
      year_th   : fy.year_th,
      total     : yItems.length,
      published : yPub.length,
      pct       : yItems.length > 0 ? Math.round((yPub.length / yItems.length) * 100) : 0,
    };
  });

  res.json({
    success         : true,
    settings        : db.settings,
    fiscal_years    : db.fiscal_years,
    active_year     : year,
    latest_year     : fallbackYear,
    is_historical   : Number(year) < Number(fallbackYear),
    departments,
    readiness_strip : readinessStrip,
    recent_docs     : recentDocs,
    year_comparison : yearComparison,
    kpi_menu        : yearKpis.map((k) => ({
      id       : k.id,
      kpi      : k.kpi,
      moit_ref : k.moit_ref,
      main_dep : k.main_dep,
    })),
    stats: {
      total_kpis      : yearKpis.length,
      total_moits     : totalMoits,
      total_evidence  : totalEvidence,
      published_count : publishedCount,
      total_downloads : totalDownloads,
      completion_pct  : overallPct,
    },
    data: tree,
  });
});

// Increment download counter whenever a citizen opens an evidence document
app.post("/api/public/download/:id", (req, res) => {
  const id   = Number(req.params.id);
  const db   = readDB();
  const item = db.ita_items.find((it) => Number(it.id) === id);

  if (!item) {
    return res.status(404).json({ success: false, message: "Evidence item not found" });
  }

  item.download_count = Number(item.download_count || 0) + 1;
  writeDB(db);

  res.json({ success: true, download_count: item.download_count });
});

// Export entire fiscal year ITA matrix as Excel-friendly UTF-8 BOM CSV
app.get("/api/public/export", (req, res) => {
  const db   = readDB();
  const year = String(req.query.year || "2570");
  const rows = [
    ["Year", "KPI", "MOIT", "Code", "Topic", "Type", "File/Link", "Downloads"],
  ];

  db.kpis
    .filter((k) => String(k.year) === year)
    .forEach((k) => {
      db.moits
        .filter((m) => String(m.kpi) === String(k.id) && String(m.year) === year)
        .forEach((m) => {
          db.ita_items
            .filter((it) => Number(it.moit) === Number(m.id) && String(it.year) === year)
            .forEach((it) => {
              rows.push([
                year,
                k.kpi,
                m.moit,
                it.sort_code || "",
                it.topic || "",
                it.heading === "Y" ? "Section" : "Evidence",
                it.fileita || it.filelink || "Pending",
                String(it.download_count || 0),
              ]);
            });
        });
    });

  const csv =
    "\uFEFF" +
    rows
      .map((r) => r.map((v) => `"${String(v).replace(/"/g, '""')}"`).join(","))
      .join("\r\n");

  res.setHeader("Content-Type", "text/csv; charset=utf-8");
  res.setHeader("Content-Disposition", `attachment; filename="ITA-Report-${year}.csv"`);
  res.send(csv);
});

// ----------------------------------------------------------------------------
// 4. AUTHENTICATION ROUTES
// ----------------------------------------------------------------------------

app.post("/api/auth/login", (req, res) => {
  const { username, password } = req.body || {};
  const db   = readDB();
  const user = db.users.find(
    (u) => u.username === username && u.status === "active"
  );

  if (!user || !verifyPassword(password, user.password_hash)) {
    return res.status(401).json({
      success : false,
      message : "ชื่อผู้ใช้งานหรือรหัสผ่านไม่ถูกต้อง",
    });
  }

  const token = signSession(user);
  logAudit(db, user, "AUTH_LOGIN", `Signed in as ${user.role}`);
  writeDB(db);

  res.cookie(COOKIE_NAME, token, {
    httpOnly : true,
    sameSite : "lax",
    path     : "/",
    maxAge   : 1000 * 60 * 60 * 24 * 7,
  });

  res.json({
    success: true,
    user: {
      id         : user.id,
      username   : user.username,
      fullname   : user.fullname,
      role       : user.role,
      department : user.department,
    },
  });
});

app.post("/api/auth/logout", (_req, res) => {
  res.clearCookie(COOKIE_NAME, { path: "/" });
  res.json({ success: true });
});

app.get("/api/auth/me", (req, res) => {
  const session = verifyToken(req.cookies?.[COOKIE_NAME]);
  if (!session) return res.status(401).json({ authenticated: false, user: null });
  res.json({ authenticated: true, user: session });
});

// ----------------------------------------------------------------------------
// 5. ADMIN CONSOLE API (RBAC Protected)
// ----------------------------------------------------------------------------

// Hydrate admin workspace with all entities + recent audit trail
app.get("/api/admin/bootstrap", requireRoles(), (req, res) => {
  const db        = readDB();
  const safeUsers = db.users.map(({ password_hash: _pw, ...u }) => u);

  // Compute live server storage stats from backend/uploads/
  let fileCount  = 0;
  let totalBytes = 0;
  if (fs.existsSync(UPLOAD_DIR)) {
    fs.readdirSync(UPLOAD_DIR).forEach((fname) => {
      const st = fs.statSync(path.join(UPLOAD_DIR, fname));
      if (st.isFile()) {
        fileCount  += 1;
        totalBytes += st.size;
      }
    });
  }
  const dbRefCount = db.ita_items.filter((it) => Boolean(it.fileita && String(it.fileita).trim())).length;

  res.json({
    success         : true,
    user            : req.user,
    settings        : db.settings,
    storage_stats   : { file_count: fileCount, total_bytes: totalBytes, db_ref_count: dbRefCount },
    fiscal_years    : db.fiscal_years,
    kpis            : db.kpis,
    moits           : db.moits,
    ita_items       : db.ita_items,
    users           : safeUsers,
    departments     : db.departments || [],
    positions       : db.positions || [],
    roles           : db.roles || [],
    rbac_matrix     : db.rbac_matrix || {},
    security_events : (db.security_events || []).slice(0, 60),
    blocked_ips     : db.blocked_ips || [],
    audit_logs      : db.audit_logs.slice(0, 60),
  });
});

// Upload physical PDF / image evidence file
app.post(
  "/api/admin/upload",
  requireRoles(["super_admin", "ita_committee", "department_uploader"]),
  upload.single("file"),
  (req, res) => {
    if (!req.file) {
      return res.status(400).json({ success: false, message: "No file uploaded" });
    }

    const kb   = Math.max(1, Math.round(req.file.size / 1024));
    const size = kb >= 1024 ? `${(kb / 1024).toFixed(1)} MB` : `${kb} KB`;

    res.json({
      success       : true,
      url           : `/uploads/${req.file.filename}`,
      original_name : req.file.originalname,
      file_size     : size,
      file_type     : path.extname(req.file.originalname).replace(".", "").toUpperCase() || "FILE",
    });
  }
);

// Update an existing ITA evidence item (attach uploaded file or external link)
app.put(
  "/api/admin/ita/:id",
  requireRoles(["super_admin", "ita_committee", "department_uploader"]),
  (req, res) => {
    const id  = Number(req.params.id);
    const db  = readDB();
    const idx = db.ita_items.findIndex((it) => Number(it.id) === id);

    if (idx === -1) {
      return res.status(404).json({ success: false, message: "Item not found" });
    }

    db.ita_items[idx] = {
      ...db.ita_items[idx],
      topic      : req.body.topic      ?? db.ita_items[idx].topic,
      fileita    : req.body.fileita    ?? db.ita_items[idx].fileita,
      filelink   : req.body.filelink   ?? db.ita_items[idx].filelink,
      filetype   : req.body.filetype   ?? db.ita_items[idx].filetype,
      file_size  : req.body.file_size  ?? db.ita_items[idx].file_size,
      updated_by : req.user.username,
      updated_at : new Date().toISOString(),
    };

    logAudit(db, req.user, "UPDATE_EVIDENCE", `Updated ITA #${id}: ${db.ita_items[idx].topic}`);
    writeDB(db);

    res.json({ success: true, data: db.ita_items[idx] });
  }
);

// Create a brand new ITA evidence item under a MOIT
app.post(
  "/api/admin/ita",
  requireRoles(["super_admin", "ita_committee", "department_uploader"]),
  (req, res) => {
    const { moit, year, sort_code, topic, heading, fileita, filelink, filetype, file_size } = req.body || {};
    if (!moit || !topic) {
      return res.status(400).json({ success: false, message: "MOIT and topic are required" });
    }

    const db   = readDB();
    const item = {
      id             : nextId(db.ita_items),
      sort_ita       : db.ita_items.length + 1,
      sort_code      : String(sort_code || ""),
      topic          : String(topic).trim(),
      heading        : heading === "Y" ? "Y" : "N",
      moit           : Number(moit),
      fileita        : String(fileita  || ""),
      filename       : "",
      filetype       : String(filetype || (filelink ? "LINK" : fileita ? "PDF" : "")),
      file_size      : file_size || null,
      download_count : 0,
      status         : "Y",
      year           : String(year || "2570"),
      filelink       : String(filelink || ""),
      uploaded_by    : req.user.username,
      updated_by     : req.user.username,
      updated_at     : new Date().toISOString(),
    };

    db.ita_items.push(item);
    logAudit(db, req.user, "CREATE_EVIDENCE", `Added item '${item.topic}' to MOIT #${item.moit}`);
    writeDB(db);

    res.status(201).json({ success: true, data: item });
  }
);

// Delete an ITA evidence item
app.delete(
  "/api/admin/ita/:id",
  requireRoles(["super_admin", "ita_committee"]),
  (req, res) => {
    const id     = Number(req.params.id);
    const db     = readDB();
    const target = db.ita_items.find((it) => Number(it.id) === id);

    db.ita_items = db.ita_items.filter((it) => Number(it.id) !== id);
    logAudit(db, req.user, "DELETE_EVIDENCE", `Removed ITA #${id}: ${target?.topic || ""}`);
    writeDB(db);

    res.json({ success: true });
  }
);

// Add a new Fiscal Year (super_admin & ita_committee)
app.post(
  "/api/admin/years",
  requireRoles(["super_admin", "ita_committee"]),
  (req, res) => {
    const { year_th, description } = req.body || {};
    if (!year_th) return res.status(400).json({ success: false, message: "Fiscal year required" });

    const db = readDB();
    if (db.fiscal_years.some((y) => String(y.year_th) === String(year_th))) {
      return res.status(409).json({ success: false, message: "Fiscal year already exists" });
    }

    const item = {
      id          : nextId(db.fiscal_years),
      year        : String(Number(year_th) - 543),
      year_th     : String(year_th),
      status      : "Y",
      is_default  : 0,
      description : description || `ปีงบประมาณ พ.ศ. ${year_th}`,
    };

    db.fiscal_years.push(item);
    logAudit(db, req.user, "CREATE_YEAR", `Created fiscal year ${year_th}`);
    writeDB(db);

    res.status(201).json({ success: true, data: item });
  }
);

// Update organization settings (super_admin only)
app.put(
  "/api/admin/settings",
  requireRoles(["super_admin"]),
  (req, res) => {
    const db    = readDB();
    db.settings = { ...db.settings, ...req.body };
    logAudit(db, req.user, "UPDATE_SETTINGS", "Updated organization settings");
    writeDB(db);
    res.json({ success: true, data: db.settings });
  }
);

// Create a new RBAC staff user (super_admin only)
app.post(
  "/api/admin/users",
  requireRoles(["super_admin"]),
  (req, res) => {
    const { username, password, fullname, role, department } = req.body || {};
    if (!username || !password || !fullname) {
      return res.status(400).json({ success: false, message: "Missing required user fields" });
    }

    const db = readDB();
    if (db.users.some((u) => u.username === username)) {
      return res.status(409).json({ success: false, message: "Username already exists" });
    }

    const newUser = {
      id            : nextId(db.users),
      username      : String(username).trim(),
      fullname      : String(fullname).trim(),
      role          : role || "department_uploader",
      department    : String(department || "").trim(),
      password_hash : hashPassword(String(password)),
      status        : "active",
      created_at    : new Date().toISOString(),
    };

    db.users.push(newUser);
    logAudit(db, req.user, "CREATE_USER", `Created ${newUser.username} (${newUser.role})`);
    writeDB(db);

    const { password_hash: _pw, ...safe } = newUser;
    res.status(201).json({ success: true, data: safe });
  }
);

// Update an existing RBAC staff user (super_admin only)
app.put(
  "/api/admin/users/:id",
  requireRoles(["super_admin"]),
  (req, res) => {
    const id = Number(req.params.id);
    const { fullname, role, department, status, password } = req.body || {};
    const db   = readDB();
    const user = db.users.find((u) => Number(u.id) === id);
    if (!user) return res.status(404).json({ success: false, message: "User not found" });

    if (fullname   !== undefined) user.fullname   = String(fullname).trim();
    if (role       !== undefined) user.role       = String(role).trim();
    if (department !== undefined) user.department = String(department).trim();
    if (status     !== undefined) user.status     = String(status).trim();
    if (password   && String(password).trim().length >= 4) {
      user.password_hash = hashPassword(String(password).trim());
    }

    logAudit(db, req.user, "UPDATE_USER", `Updated ${user.username} (${user.role}, ${user.status})`);
    writeDB(db);

    const { password_hash: _pw, ...safe } = user;
    res.json({ success: true, data: safe });
  }
);

// Save RBAC Permission Matrix (super_admin only)
app.put(
  "/api/admin/rbac",
  requireRoles(["super_admin"]),
  (req, res) => {
    const db = readDB();
    db.rbac_matrix = {
      ita_committee       : Array.isArray(req.body?.ita_committee)       ? req.body.ita_committee       : [],
      department_uploader : Array.isArray(req.body?.department_uploader) ? req.body.department_uploader : [],
      auditor_viewer      : Array.isArray(req.body?.auditor_viewer)      ? req.body.auditor_viewer      : [],
    };
    logAudit(db, req.user, "UPDATE_RBAC_MATRIX", "Updated role-based permission matrix");
    writeDB(db);
    res.json({ success: true, data: db.rbac_matrix });
  }
);

// ----------------------------------------------------------------------------
// 5B. MASTER DATA API (Departments & Positions — ข้อมูลพื้นฐานหน่วยงาน)
// ----------------------------------------------------------------------------

app.post(
  "/api/admin/master/departments",
  requireRoles(["super_admin", "ita_committee"]),
  (req, res) => {
    const { code, name } = req.body || {};
    if (!name || !String(name).trim()) {
      return res.status(400).json({ success: false, message: "Department name required" });
    }
    const db   = readDB();
    const item = {
      id        : nextId(db.departments),
      code      : String(code || "DEPT").trim().toUpperCase(),
      name      : String(name).trim(),
      is_active : 1,
    };
    db.departments.push(item);
    logAudit(db, req.user, "CREATE_DEPT", `Added department: ${item.name}`);
    writeDB(db);
    res.status(201).json({ success: true, data: item });
  }
);

app.delete(
  "/api/admin/master/departments/:id",
  requireRoles(["super_admin"]),
  (req, res) => {
    const id = Number(req.params.id);
    const db = readDB();
    const target = db.departments.find((d) => Number(d.id) === id);
    db.departments = db.departments.filter((d) => Number(d.id) !== id);
    logAudit(db, req.user, "DELETE_DEPT", `Removed department: ${target?.name || id}`);
    writeDB(db);
    res.json({ success: true });
  }
);

app.post(
  "/api/admin/master/positions",
  requireRoles(["super_admin", "ita_committee"]),
  (req, res) => {
    const { name, level } = req.body || {};
    if (!name || !String(name).trim()) {
      return res.status(400).json({ success: false, message: "Position name required" });
    }
    const db   = readDB();
    const item = {
      id        : nextId(db.positions),
      name      : String(name).trim(),
      level     : String(level || "ปฏิบัติการ").trim(),
      is_active : 1,
    };
    db.positions.push(item);
    logAudit(db, req.user, "CREATE_POSITION", `Added position: ${item.name}`);
    writeDB(db);
    res.status(201).json({ success: true, data: item });
  }
);

app.delete(
  "/api/admin/master/positions/:id",
  requireRoles(["super_admin"]),
  (req, res) => {
    const id = Number(req.params.id);
    const db = readDB();
    const target = db.positions.find((p) => Number(p.id) === id);
    db.positions = db.positions.filter((p) => Number(p.id) !== id);
    logAudit(db, req.user, "DELETE_POSITION", `Removed position: ${target?.name || id}`);
    writeDB(db);
    res.json({ success: true });
  }
);

// ----------------------------------------------------------------------------
// 5C. SECURITY WAF MONITOR API (Adapted from detect_monitor.php)
// ----------------------------------------------------------------------------

app.post(
  "/api/admin/security/block",
  requireRoles(["super_admin"]),
  (req, res) => {
    const { ip, reason } = req.body || {};
    const cleanIp = String(ip || "").trim();
    if (!cleanIp) return res.status(400).json({ success: false, message: "IP address required" });

    const db = readDB();
    if (db.blocked_ips.some((b) => b.ip === cleanIp)) {
      return res.status(409).json({ success: false, message: "IP is already blocked" });
    }
    const item = {
      id         : nextId(db.blocked_ips),
      ip         : cleanIp,
      reason     : String(reason || "Manual admin block").trim(),
      blocked_by : req.user.username,
      created_at : new Date().toISOString(),
    };
    db.blocked_ips.unshift(item);
    logAudit(db, req.user, "SECURITY_BLOCK_IP", `Blocked IP ${cleanIp}`);
    writeDB(db);
    res.status(201).json({ success: true, data: item });
  }
);

app.delete(
  "/api/admin/security/block/:id",
  requireRoles(["super_admin"]),
  (req, res) => {
    const id = Number(req.params.id);
    const db = readDB();
    const target = db.blocked_ips.find((b) => Number(b.id) === id);
    db.blocked_ips = db.blocked_ips.filter((b) => Number(b.id) !== id);
    logAudit(db, req.user, "SECURITY_UNBLOCK_IP", `Unblocked IP ${target?.ip || id}`);
    writeDB(db);
    res.json({ success: true });
  }
);

app.post(
  "/api/admin/security/simulate",
  requireRoles(["super_admin", "ita_committee"]),
  (req, res) => {
    const db = readDB();
    const samples = [
      { threat: "SQL Injection Probe",    severity: "high",   path: "/api/public/portal?q=' UNION SELECT * FROM users --", ip: "198.51.100.24" },
      { threat: "XSS Payload Detected",   severity: "medium", path: "/api/public/portal?q=<script>alert('xss')</script>",  ip: "203.0.113.88" },
      { threat: "Path Traversal Attempt", severity: "high",   path: "/uploads/../../config/database.json",                 ip: "192.0.2.77" },
    ];
    const pick = samples[Math.floor(Math.random() * samples.length)];
    const evt  = {
      id         : nextId(db.security_events),
      ip         : pick.ip,
      threat     : pick.threat,
      severity   : pick.severity,
      method     : "GET",
      path       : pick.path,
      action     : "BLOCKED",
      user_agent : "ITA-WAF-SelfTest/1.0",
      created_at : new Date().toISOString(),
    };
    db.security_events.unshift(evt);
    logAudit(db, req.user, "SECURITY_TEST", `Simulated WAF detection: ${pick.threat}`);
    writeDB(db);
    res.status(201).json({ success: true, data: evt });
  }
);

app.delete(
  "/api/admin/security/events",
  requireRoles(["super_admin"]),
  (req, res) => {
    const db = readDB();
    db.security_events = [];
    logAudit(db, req.user, "SECURITY_CLEAR_LOGS", "Cleared security event logs");
    writeDB(db);
    res.json({ success: true });
  }
);

// ----------------------------------------------------------------------------
// 6. BOOT SERVER
// ----------------------------------------------------------------------------

app.listen(PORT, () => {
  console.log(`[BACKEND] Renovated ITA API listening on http://localhost:${PORT}`);
});

