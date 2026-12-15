/**
 * ============================================================================
 * File: backend/scripts/extract-sql.js
 * Purpose: Parse the original MySQL dump (schema_clean_opensource.sql) and
 *          inspect/extract all real fiscal years, MOITs, KPIs, and evidence
 *          records into a clean JSON dataset for our Node.js Mock DB.
 * ============================================================================
 */

const fs = require("fs");
const path = require("path");

// Locate the original PHP project SQL dump
const SQL_PATH = path.join(
  __dirname,
  "..",
  "..",
  "public-ita-main",
  "database",
  "schema_clean_opensource.sql"
);

const sql = fs.readFileSync(SQL_PATH, "utf8");

// Match every INSERT INTO `table` (...) VALUES block
const insertHeaderRegex = /INSERT\s+(?:IGNORE\s+)?INTO\s+`?([a-zA-Z0-9_]+)`?\s*\(([^)]+)\)\s*VALUES/gi;
let match;
const foundTables = [];

while ((match = insertHeaderRegex.exec(sql)) !== null) {
  foundTables.push({
    table: match[1],
    columns: match[2]
      .split(",")
      .map((c) => c.replace(/[`\s]/g, ""))
      .filter(Boolean),
    startIdx: match.index + match[0].length,
  });
}

console.log(`Found ${foundTables.length} INSERT blocks:`);
foundTables.forEach((t, i) => {
  console.log(`  [${i + 1}] ${t.table} (${t.columns.length} cols): ${t.columns.join(", ")}`);
});

/**
 * Lightweight SQL tuple parser for VALUES (...), (...);
 * Handles escaped quotes (\') and commas inside single-quoted Thai strings.
 */
function parseSqlValues(block) {
  const rows = [];
  let i = 0;
  const len = block.length;

  while (i < len) {
    // Skip whitespace and commas until next tuple '('
    while (i < len && block[i] !== "(") {
      if (block[i] === ";") return rows;
      i++;
    }
    if (i >= len) break;
    i++; // consume '('

    const row = [];
    while (i < len) {
      while (i < len && /\s/.test(block[i])) i++;
      if (block[i] === "'") {
        // Parse single-quoted string
        i++;
        let str = "";
        while (i < len) {
          if (block[i] === "\\" && i + 1 < len) {
            const next = block[i + 1];
            str += next === "n" ? "\n" : next === "r" ? "" : next;
            i += 2;
          } else if (block[i] === "'" && block[i + 1] === "'") {
            str += "'";
            i += 2;
          } else if (block[i] === "'") {
            i++;
            break;
          } else {
            str += block[i++];
          }
        }
        row.push(str);
      } else {
        // Parse unquoted token (number or NULL)
        let tok = "";
        while (i < len && block[i] !== "," && block[i] !== ")") {
          tok += block[i++];
        }
        tok = tok.trim();
        row.push(tok.toUpperCase() === "NULL" ? null : isNaN(Number(tok)) ? tok : Number(tok));
      }

      while (i < len && /\s/.test(block[i])) i++;
      if (block[i] === ",") {
        i++;
      } else if (block[i] === ")") {
        i++;
        break;
      }
    }
    if (row.length > 0) rows.push(row);
  }
  return rows;
}

const extracted = {};
for (let idx = 0; idx < foundTables.length; idx++) {
  const cur = foundTables[idx];
  const endIdx = sql.indexOf(";\n", cur.startIdx);
  const block = sql.slice(cur.startIdx, endIdx === -1 ? cur.startIdx + 100000 : endIdx + 1);
  const rows = parseSqlValues(block);
  const mapped = rows.map((r) => {
    const obj = {};
    cur.columns.forEach((col, cIdx) => {
      obj[col] = r[cIdx] ?? null;
    });
    return obj;
  });
  extracted[cur.table] = (extracted[cur.table] || []).concat(mapped);
}

console.log("\nExtracted row counts:");
for (const [k, v] of Object.entries(extracted)) {
  console.log(`  - ${k}: ${v.length} rows`);
}

// Save extracted raw dump to backend/data/extracted-seed.json
const outDir = path.join(__dirname, "..", "data");
if (!fs.existsSync(outDir)) fs.mkdirSync(outDir, { recursive: true });
fs.writeFileSync(
  path.join(outDir, "extracted-seed.json"),
  JSON.stringify(extracted, null, 2),
  "utf8"
);
console.log("\nSaved backend/data/extracted-seed.json successfully!");

