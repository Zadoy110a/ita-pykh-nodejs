/**
 * ============================================================================
 *  FILE      : backend/lib/auth.js
 *  ROLE      : Zero-dependency Crypto Auth & 4-Tier RBAC Gatekeeper
 *  TECH      : Node.js built-in `crypto` (scrypt + HMAC-SHA256 + timingSafeEqual)
 *  ROLES     : super_admin | ita_committee | department_uploader | auditor_viewer
 * ============================================================================
 */

const crypto = require("crypto");

// Pull secret from env in production; fallback keeps local dev frictionless
const SESSION_SECRET = process.env.ITA_SECRET || "ita-emerald-violet-obsidian-2026";
const COOKIE_NAME    = "ita_v2_session";
const SESSION_TTL_MS = 1000 * 60 * 60 * 24 * 7; // 7 days before re-login is required

/**
 * Derive a salted 64-byte scrypt hash so raw passwords never touch disk.
 */
function hashPassword(plainPassword) {
  const salt    = crypto.randomBytes(16).toString("hex");
  const derived = crypto.scryptSync(String(plainPassword), salt, 64).toString("hex");
  return `${salt}:${derived}`;
}

/**
 * Constant-time password verification to neutralize timing side-channels.
 */
function verifyPassword(plainPassword, storedHash) {
  const [salt, expectedHex] = String(storedHash || "").split(":");
  if (!salt || !expectedHex) return false;

  const actualHex = crypto.scryptSync(String(plainPassword), salt, 64).toString("hex");
  return crypto.timingSafeEqual(
    Buffer.from(expectedHex, "hex"),
    Buffer.from(actualHex, "hex")
  );
}

/**
 * Mint a tamper-evident signed session token (base64url payload + HMAC).
 */
function signSession(user) {
  const payload = {
    id         : user.id,
    username   : user.username,
    fullname   : user.fullname,
    role       : user.role,
    department : user.department,
    exp        : Date.now() + SESSION_TTL_MS,
  };

  const encoded = Buffer.from(JSON.stringify(payload)).toString("base64url");
  const sig     = crypto.createHmac("sha256", SESSION_SECRET)
                        .update(encoded)
                        .digest("base64url");

  return `${encoded}.${sig}`;
}

/**
 * Validate token signature and expiry; returns decoded session or null.
 */
function verifyToken(token) {
  if (!token) return null;

  const parts = String(token).split(".");
  if (parts.length !== 2) return null;

  const [encoded, receivedSig] = parts;
  const expectedSig            = crypto.createHmac("sha256", SESSION_SECRET)
                                       .update(encoded)
                                       .digest("base64url");

  // Reject mismatched lengths before constant-time comparison
  if (receivedSig.length !== expectedSig.length) return null;
  if (!crypto.timingSafeEqual(Buffer.from(receivedSig), Buffer.from(expectedSig))) {
    return null;
  }

  try {
    const decoded = JSON.parse(Buffer.from(encoded, "base64url").toString("utf8"));
    return decoded.exp && decoded.exp > Date.now() ? decoded : null;
  } catch {
    return null;
  }
}

/**
 * Express RBAC Middleware factory.
 * Pass empty array to allow any authenticated role, or whitelist specific roles.
 */
function requireRoles(allowedRoles = []) {
  return (req, res, next) => {
    const session = verifyToken(req.cookies?.[COOKIE_NAME]);

    if (!session) {
      return res.status(401).json({
        success : false,
        message : "Authentication required — please sign in first.",
      });
    }

    if (allowedRoles.length > 0 && !allowedRoles.includes(session.role)) {
      return res.status(403).json({
        success : false,
        message : `Access denied for role '${session.role}'.`,
      });
    }

    // Attach verified identity onto request pipeline
    req.user = session;
    return next();
  };
}

module.exports = {
  COOKIE_NAME,
  hashPassword,
  verifyPassword,
  signSession,
  verifyToken,
  requireRoles,
};

