/**
 * ============================================================================
 *  FILE      : frontend/server.js
 *  ROLE      : Standalone Node.js Frontend Web Server (Port 3000)
 *  DESIGN    : Serves our minimal Green-White-Black-Purple UI and transparently
 *              proxies `/api/*` and `/uploads/*` to the Backend API (Port 4000).
 * ============================================================================
 */

const express                    = require("express");
const path                       = require("path");
const { createProxyMiddleware }  = require("http-proxy-middleware");

const app         = express();
const PORT        = process.env.PORT        || 3000;
const BACKEND_URL = process.env.BACKEND_URL || "http://localhost:4000";

// ----------------------------------------------------------------------------
// 1. REVERSE PROXY TO BACKEND API (Zero CORS friction + Cookie passthrough)
// ----------------------------------------------------------------------------

// Forward every `/api/*` call straight to the Node.js Backend on port 4000
app.use(
  createProxyMiddleware({
    target       : BACKEND_URL,
    changeOrigin : true,
    pathFilter   : ["/api/**", "/uploads/**"],
  })
);

// ----------------------------------------------------------------------------
// 2. STATIC ASSETS & ORIGINAL SVG LOGOS
// ----------------------------------------------------------------------------

const ORIG_ASSETS = path.join(__dirname, "..", "public-ita-main");
const PUBLIC_DIR  = path.join(__dirname, "public");

// Serve official organization and ITA SVG emblems directly from original source
app.get("/ita-logo.svg", (_req, res) => res.sendFile(path.join(ORIG_ASSETS, "ita-logo.svg")));
app.get("/org-logo.svg", (_req, res) => res.sendFile(path.join(ORIG_ASSETS, "org-logo.svg")));

// Serve static stylesheets, scripts, and HTML views
app.use(express.static(PUBLIC_DIR));

// Clean friendly routes without `.html` extensions
app.get("/",      (_req, res) => res.sendFile(path.join(PUBLIC_DIR, "index.html")));
app.get("/login", (_req, res) => res.sendFile(path.join(PUBLIC_DIR, "login.html")));
app.get("/admin", (_req, res) => res.sendFile(path.join(PUBLIC_DIR, "admin.html")));

// ----------------------------------------------------------------------------
// 3. BOOT FRONTEND SERVER
// ----------------------------------------------------------------------------

app.listen(PORT, () => {
  console.log(`[FRONTEND] Minimal ITA Portal running on http://localhost:${PORT} -> API ${BACKEND_URL}`);
});

