const MAX_PLAYERS = 50;
const COOKIE_NAME = "nytclaw_admin";
const SESSION_SECONDS = 60 * 60 * 12;

function json(data, status = 200, headers = {}) {
  return new Response(JSON.stringify(data), {
    status,
    headers: { "content-type": "application/json; charset=utf-8", ...headers }
  });
}

function safeEqual(a, b) {
  if (a.length !== b.length) return false;
  let out = 0;
  for (let i = 0; i < a.length; i++) out |= a.charCodeAt(i) ^ b.charCodeAt(i);
  return out === 0;
}

function bytesToBase64Url(bytes) {
  let binary = "";
  for (const b of bytes) binary += String.fromCharCode(b);
  return btoa(binary).replace(/\+/g, "-").replace(/\//g, "_").replace(/=+$/g, "");
}

function base64UrlToBytes(value) {
  const base64 = value.replace(/-/g, "+").replace(/_/g, "/");
  const padded = base64 + "=".repeat((4 - base64.length % 4) % 4);
  const binary = atob(padded);
  return Uint8Array.from(binary, c => c.charCodeAt(0));
}

async function sign(value, secret) {
  const key = await crypto.subtle.importKey(
    "raw", new TextEncoder().encode(secret),
    { name: "HMAC", hash: "SHA-256" }, false, ["sign"]
  );
  const signature = await crypto.subtle.sign("HMAC", key, new TextEncoder().encode(value));
  return bytesToBase64Url(new Uint8Array(signature));
}

async function makeSession(secret) {
  const payload = bytesToBase64Url(new TextEncoder().encode(JSON.stringify({
    exp: Math.floor(Date.now() / 1000) + SESSION_SECONDS
  })));
  return `${payload}.${await sign(payload, secret)}`;
}

async function validSession(request, secret) {
  const cookie = request.headers.get("Cookie") || "";
  const part = cookie.split(";").map(v => v.trim()).find(v => v.startsWith(COOKIE_NAME + "="));
  if (!part) return false;
  const token = part.slice(COOKIE_NAME.length + 1);
  const [payload, signature] = token.split(".");
  if (!payload || !signature) return false;
  const expected = await sign(payload, secret);
  if (!safeEqual(signature, expected)) return false;
  try {
    const data = JSON.parse(new TextDecoder().decode(base64UrlToBytes(payload)));
    return Number.isInteger(data.exp) && data.exp > Math.floor(Date.now() / 1000);
  } catch {
    return false;
  }
}

function cookie(value, maxAge) {
  return `${COOKIE_NAME}=${value}; HttpOnly; Secure; SameSite=Strict; Path=/; Max-Age=${maxAge}`;
}

async function requireAdmin(request, env) {
  if (!env.SESSION_SECRET) return false;
  return validSession(request, env.SESSION_SECRET);
}

async function handleApi(request, env, url) {
  if (!env.DB) return json({ error: "Database is not configured. Ask the site administrator to connect D1." }, 503);

  if (url.pathname === "/api/register" && request.method === "POST") {
    let body;
    try { body = await request.json(); } catch { return json({ error: "Invalid request." }, 400); }

    const username = String(body.username || "").trim();
    const method = String(body.paymentMethod || "").trim();
    const reference = String(body.reference || "").trim();

    if (username.length < 2 || username.length > 40) {
      return json({ error: "Enter a Fortnite username between 2 and 40 characters." }, 400);
    }
    if (!["MTN MoMo", "Telecel Cash"].includes(method)) {
      return json({ error: "Choose a valid payment method." }, 400);
    }
    if (reference.length < 3 || reference.length > 80) {
      return json({ error: "Enter a valid transaction reference." }, 400);
    }

    try {
      const result = await env.DB.prepare(`
        INSERT INTO players (fortnite_username, payment_method, transaction_reference)
        SELECT ?, ?, ?
        WHERE (SELECT COUNT(*) FROM players) < ?
      `).bind(username, method, reference, MAX_PLAYERS).run();

      if (!result.success) return json({ error: "Registration could not be saved. Please try again." }, 500);
      if (result.meta.changes === 0) return json({ error: "The tournament is full. Registration is closed." }, 409);
      return json({ ok: true, message: "Registration received. Your place is pending until payment is manually verified." }, 201);
    } catch (error) {
      if (String(error).includes("UNIQUE")) {
        return json({ error: "That transaction reference has already been submitted." }, 409);
      }
      return json({ error: "Could not save registration. Please try again." }, 500);
    }
  }

  if (url.pathname === "/api/admin/login" && request.method === "POST") {
    if (!env.ADMIN_PASSWORD || !env.SESSION_SECRET) {
      return json({ error: "Admin secrets have not been configured in Cloudflare." }, 503);
    }
    let body;
    try { body = await request.json(); } catch { return json({ error: "Invalid request." }, 400); }
    const password = String(body.password || "");
    if (!safeEqual(password, env.ADMIN_PASSWORD)) return json({ error: "Incorrect password." }, 401);
    const token = await makeSession(env.SESSION_SECRET);
    return json({ ok: true }, 200, { "set-cookie": cookie(token, SESSION_SECONDS) });
  }

  if (url.pathname === "/api/admin/logout" && request.method === "POST") {
    return json({ ok: true }, 200, { "set-cookie": cookie("", 0) });
  }

  if (url.pathname.startsWith("/api/admin/")) {
    if (!(await requireAdmin(request, env))) return json({ error: "Please log in again." }, 401);

    if (url.pathname === "/api/admin/players" && request.method === "GET") {
      const { results } = await env.DB.prepare(`
        SELECT id, fortnite_username, payment_method, transaction_reference,
               payment_status, created_at
        FROM players ORDER BY id DESC
      `).all();
      const count = results.length;
      return json({ players: results, count, capacity: MAX_PLAYERS });
    }

    if (url.pathname === "/api/admin/status" && request.method === "POST") {
      let body;
      try { body = await request.json(); } catch { return json({ error: "Invalid request." }, 400); }
      const id = Number(body.id);
      const status = String(body.status || "");
      if (!Number.isInteger(id) || id < 1 || !["pending", "verified", "rejected"].includes(status)) {
        return json({ error: "Invalid player or status." }, 400);
      }
      const result = await env.DB.prepare(
        "UPDATE players SET payment_status = ? WHERE id = ?"
      ).bind(status, id).run();
      if (!result.meta.changes) return json({ error: "Player not found." }, 404);
      return json({ ok: true });
    }
  }

  return json({ error: "Not found." }, 404);
}

export default {
  async fetch(request, env) {
    const url = new URL(request.url);

    if (url.pathname.startsWith("/api/")) {
      if (request.method === "OPTIONS") {
        return new Response(null, { status: 204, headers: {
          "Allow": "GET, POST, OPTIONS"
        }});
      }
      return handleApi(request, env, url);
    }

    if (url.pathname === "/admin") {
      return env.ASSETS.fetch(new Request(new URL("/admin.html", request.url), request));
    }

    return env.ASSETS.fetch(request);
  }
};
