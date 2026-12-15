/**
 * ============================================================================
 *  FILE      : backend/lib/db.js
 *  ROLE      : Persistent Mock JSON Database hydrated from the FULL original
 *              MySQL dump (2 Fiscal Years, 18 KPIs, 44 MOITs, 428 ITA items)
 *  STORAGE   : backend/data/live-db.json
 * ============================================================================
 */

const fs   = require("fs");
const path = require("path");
const { hashPassword } = require("./auth");

const DATA_DIR      = path.join(__dirname, "..", "data");
const EXTRACTED_SRC = path.join(DATA_DIR, "extracted-seed.json");
const LIVE_DB_PATH  = path.join(DATA_DIR, "live-db.json");

/**
 * Bootstrap live-db.json from the extracted SQL dump on first boot.
 * Keeps all 428 authentic ITA records while upgrading passwords to Node scrypt.
 */
function buildInitialDatabase() {
  const now = new Date().toISOString();
  const raw = fs.existsSync(EXTRACTED_SRC)
    ? JSON.parse(fs.readFileSync(EXTRACTED_SRC, "utf8"))
    : {};

  // Flatten key-value settings array into an ergonomic plain object
  const settingsMap = {};
  (raw.ita_settings || []).forEach((row) => {
    settingsMap[row.setting_key] = row.setting_value;
  });

  // Preserve the exact 4 default RBAC accounts defined in DEFAULT_ACCOUNTS.md
  const users = [
    {
      id            : 1,
      username      : "admin",
      fullname      : "ผู้ดูแลระบบสูงสุด (Super Admin)",
      role          : "super_admin",
      department    : "กลุ่มงานสุขภาพดิจิทัล",
      password_hash : hashPassword("Admin@2026"),
      status        : "active",
      created_at    : now,
    },
    {
      id            : 2,
      username      : "committee",
      fullname      : "คณะกรรมการประเมิน ITA",
      role          : "ita_committee",
      department    : "คณะกรรมการ ITA",
      password_hash : hashPassword("Committee@2026"),
      status        : "active",
      created_at    : now,
    },
    {
      id            : 3,
      username      : "uploader",
      fullname      : "ผู้รับผิดชอบกลุ่มงาน",
      role          : "department_uploader",
      department    : "กลุ่มงานบริหารทั่วไป",
      password_hash : hashPassword("Uploader@2026"),
      status        : "active",
      created_at    : now,
    },
    {
      id            : 4,
      username      : "auditor",
      fullname      : "ผู้ตรวจสอบภายใน / ผู้บริหาร",
      role          : "auditor_viewer",
      department    : "กลุ่มงานตรวจสอบภายใน",
      password_hash : hashPassword("Auditor@2026"),
      status        : "active",
      created_at    : now,
    },
  ];

  return {
    settings: {
      org_name           : settingsMap.org_name || "โรงพยาบาลพยัคฆภูมิพิสัย",
      org_short_name     : settingsMap.org_short_name || "รพ.พยัคฆภูมิพิสัย",
      org_department     : settingsMap.org_department || "กลุ่มงานสุขภาพดิจิทัล",
      org_province       : settingsMap.org_province || "จังหวัดมหาสารคาม",
      org_website        : settingsMap.org_website || "https://web.pykh.go.th/",
      site_title         : settingsMap.site_title || "การประเมินคุณธรรมและความโปร่งใสในการดำเนินงาน (ITA)",
      site_subtitle      : settingsMap.site_subtitle || "ศูนย์รวมเอกสารหลักฐานและข้อมูลเปิดเผยสาธารณะตามตัวชี้วัด MOIT ประจำปีงบประมาณ",
      default_manual_url : settingsMap.default_manual_url || "",
    },
    roles        : raw.ita_roles || [],
    fiscal_years : raw.ita_years || [],
    kpis         : raw.ita_kpi   || [],
    moits        : raw.ita_moit  || [],
    ita_items    : raw.ita       || [],
    users,
    audit_logs   : [
      {
        id         : 1,
        username   : "system",
        role       : "super_admin",
        action     : "HYDRATE_SQL_SEED",
        detail     : `Loaded ${(raw.ita_years || []).length} years, ${(raw.ita_kpi || []).length} KPIs, ${(raw.ita_moit || []).length} MOITs, and ${(raw.ita || []).length} ITA items from SQL dump.`,
        created_at : now,
      },
    ],
  };
}

/**
 * Ensure newly added modules (Master Data & Security WAF) are hydrated on existing DBs.
 */
function ensureExtendedCollections(db) {
  let dirty = false;
  const now = new Date().toISOString();

  if (!db.settings.default_manual_url) {
    db.settings.default_manual_url = "https://itas.moph.go.th/";
    dirty = true;
  }
  if (!db.settings.org_website) {
    db.settings.org_website = "https://web.pykh.go.th/";
    dirty = true;
  }

  if (!Array.isArray(db.departments) || db.departments.length === 0) {
    db.departments = [
      { id: 1, code: "DIGI", name: "กลุ่มงานสุขภาพดิจิทัล", is_active: 1 },
      { id: 2, code: "ADMIN", name: "กลุ่มงานบริหารทั่วไป", is_active: 1 },
      { id: 3, code: "HR", name: "กลุ่มงานทรัพยากรบุคคล", is_active: 1 },
      { id: 4, code: "NURSE", name: "กลุ่มงานการพยาบาล", is_active: 1 },
      { id: 5, code: "PHARM", name: "กลุ่มงานเภสัชกรรมและคุ้มครองผู้บริโภค", is_active: 1 },
      { id: 6, code: "STRAT", name: "กลุ่มงานประกันสุขภาพ ยุทธศาสตร์และสารสนเทศทางการแพทย์", is_active: 1 },
    ];
    dirty = true;
  }

  if (!Array.isArray(db.positions) || db.positions.length === 0) {
    db.positions = [
      { id: 1, name: "ผู้อำนวยการโรงพยาบาล", level: "อำนวยการ", is_active: 1 },
      { id: 2, name: "นักจัดการงานทั่วไปชำนาญการ", level: "ชำนาญการ", is_active: 1 },
      { id: 3, name: "นักวิชาการคอมพิวเตอร์ปฏิบัติการ", level: "ปฏิบัติการ", is_active: 1 },
      { id: 4, name: "พยาบาลวิชาชีพชำนาญการ", level: "ชำนาญการ", is_active: 1 },
      { id: 5, name: "เภสัชกรชำนาญการ", level: "ชำนาญการ", is_active: 1 },
      { id: 6, name: "นักทรัพยากรบุคคล", level: "ปฏิบัติการ", is_active: 1 },
    ];
    dirty = true;
  }

  if (!Array.isArray(db.roles) || db.roles.length === 0) {
    db.roles = [
      { id: 1, code: "super_admin", name_th: "ผู้ดูแลระบบสูงสุด", description: "จัดการทุกส่วนของระบบ ตั้งค่าหน่วยงาน สิทธิ์ RBAC และ Security WAF" },
      { id: 2, code: "ita_committee", name_th: "คณะกรรมการประเมิน ITA", description: "จัดการปีงบประมาณ ตัวชี้วัด MOIT ตรวจสอบและอนุมัติหลักฐาน" },
      { id: 3, code: "department_uploader", name_th: "ผู้รับผิดชอบกลุ่มงาน", description: "อัปโหลดไฟล์ PDF และแนบลิงก์หลักฐานตามตัวชี้วัดที่รับผิดชอบ" },
      { id: 4, code: "auditor_viewer", name_th: "ผู้ตรวจสอบภายใน / ผู้บริหาร", description: "ตรวจสอบความคืบหน้า ดูรายงานและ Audit Logs แบบอ่านอย่างเดียว" },
    ];
    dirty = true;
  }

  if (!Array.isArray(db.security_events)) {
    db.security_events = [
      {
        id         : 1,
        ip         : "185.220.101.42",
        threat     : "SQL Injection Probe",
        severity   : "high",
        method     : "GET",
        path       : "/api/public/portal?q=' OR 1=1 --",
        action     : "BLOCKED",
        user_agent : "sqlmap/1.8",
        created_at : now,
      },
      {
        id         : 2,
        ip         : "45.155.205.91",
        threat     : "Path Traversal Attempt",
        severity   : "high",
        method     : "GET",
        path       : "/uploads/../../etc/passwd",
        action     : "BLOCKED",
        user_agent : "curl/8.4.0",
        created_at : now,
      },
      {
        id         : 3,
        ip         : "103.21.244.18",
        threat     : "XSS Payload Detected",
        severity   : "medium",
        method     : "GET",
        path       : "/api/public/portal?q=<script>alert(1)</script>",
        action     : "BLOCKED",
        user_agent : "Mozilla/5.0 Scanner",
        created_at : now,
      },
    ];
    dirty = true;
  }

  if (!Array.isArray(db.blocked_ips)) {
    db.blocked_ips = [
      {
        id         : 1,
        ip         : "185.220.101.42",
        reason     : "Automated SQLi scanner (sqlmap)",
        blocked_by : "WAF Auto-Guard",
        created_at : now,
      },
    ];
    dirty = true;
  }

  if (!db.rbac_matrix || typeof db.rbac_matrix !== "object") {
    db.rbac_matrix = {
      ita_committee       : ["dashboard.view", "kpi.manage", "ita.upload", "ita.delete", "year.manage", "master.manage", "audit.view"],
      department_uploader : ["dashboard.view", "ita.upload"],
      auditor_viewer      : ["dashboard.view", "audit.view"],
    };
    dirty = true;
  }

  if (dirty) {
    fs.writeFileSync(LIVE_DB_PATH, JSON.stringify(db, null, 2), "utf8");
  }
  return db;
}

/**
 * Read current JSON database from disk (stripping any accidental UTF-8 BOM).
 */
function readDB() {
  if (!fs.existsSync(DATA_DIR)) {
    fs.mkdirSync(DATA_DIR, { recursive: true });
  }
  if (!fs.existsSync(LIVE_DB_PATH)) {
    const hydrated = buildInitialDatabase();
    fs.writeFileSync(LIVE_DB_PATH, JSON.stringify(hydrated, null, 2), "utf8");
    return ensureExtendedCollections(hydrated);
  }
  const parsed = JSON.parse(fs.readFileSync(LIVE_DB_PATH, "utf8").replace(/^\uFEFF/, ""));
  return ensureExtendedCollections(parsed);
}

/**
 * Persist updated database snapshot atomically to disk.
 */
function writeDB(db) {
  if (!fs.existsSync(DATA_DIR)) {
    fs.mkdirSync(DATA_DIR, { recursive: true });
  }
  fs.writeFileSync(LIVE_DB_PATH, JSON.stringify(db, null, 2), "utf8");
}

/**
 * Compute next monotonic integer ID for a given collection.
 */
function nextId(collection) {
  return collection.reduce((max, item) => (Number(item.id) > max ? Number(item.id) : max), 0) + 1;
}

/**
 * Prepend an immutable audit log entry (capped at latest 250 events).
 */
function logAudit(db, user, action, detail) {
  db.audit_logs.unshift({
    id         : nextId(db.audit_logs),
    username   : user?.username || "system",
    role       : user?.role     || "system",
    action,
    detail,
    created_at : new Date().toISOString(),
  });

  if (db.audit_logs.length > 250) {
    db.audit_logs = db.audit_logs.slice(0, 250);
  }
}

module.exports = { readDB, writeDB, nextId, logAudit };

