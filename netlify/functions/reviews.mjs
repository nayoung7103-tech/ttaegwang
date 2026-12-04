// 실제 사우나 후기 API — Netlify Functions + Netlify Blobs (무료)
// GET  /api/reviews            → 사우나별 요약 { id: { n, sum, fac: { hot: 3, ... } } }
// GET  /api/reviews?id=인허가번호 → 그 사우나 후기 목록 (숨김 처리된 후기 제외)
// POST /api/reviews  { id, stars, text, fac[], tags[], nick, price, hp } → 후기 저장 (price: 성인 1회 입장료, 선택)
// POST /api/reviews  { action:'report', id, rid }                      → 신고 (3번 신고되면 자동 숨김)
// 문제 후기는 Netlify 대시보드 > 프로젝트 > Blobs > reviews 에서 직접 지우거나 hidden:true 로 바꿀 수 있어요.
import { getStore } from "@netlify/blobs";

const FAC = ["hot", "cold", "dry", "wet", "scrub", "snack", "jjim", "sleep", "egg", "park"];
const ID_RE = /^[0-9A-Za-z-]{6,40}$/;
const json = (d, s = 200) => new Response(JSON.stringify(d), { status: s, headers: { "content-type": "application/json; charset=utf-8", "cache-control": "no-store" } });
const clean = (s, n) => String(s ?? "").replace(/[\u0000-\u001f<>]/g, " ").replace(/\s+/g, " ").trim().slice(0, n);

export default async (req) => {
  const store = getStore({ name: "reviews", consistency: "strong" });
  const url = new URL(req.url);

  if (req.method === "GET") {
    const id = url.searchParams.get("id");
    if (id) {
      if (!ID_RE.test(id)) return json({ error: "bad id" }, 400);
      const list = (await store.get("r/" + id, { type: "json" })) || [];
      return json(list.filter((r) => !r.hidden).map(({ reports, ip, ...r }) => r));
    }
    return json((await store.get("_summary", { type: "json" })) || {});
  }

  if (req.method !== "POST") return json({ error: "method" }, 405);
  let b;
  try { b = await req.json(); } catch { return json({ error: "bad json" }, 400); }
  const id = String(b.id || "");
  if (!ID_RE.test(id)) return json({ error: "bad id" }, 400);
  const key = "r/" + id;
  const list = (await store.get(key, { type: "json" })) || [];

  if (b.action === "report") {
    const r = list.find((x) => x.rid === b.rid);
    if (!r) return json({ error: "not found" }, 404);
    r.reports = (r.reports || 0) + 1;
    if (r.reports >= 3 && !r.hidden) { r.hidden = true; await rebuild(store, id, list); }
    await store.setJSON(key, list);
    return json({ ok: true });
  }

  if (b.hp) return json({ ok: true }); // 스팸 봇용 숨은 칸
  const stars = Math.round(Number(b.stars));
  const text = clean(b.text, 500);
  if (!(stars >= 1 && stars <= 5)) return json({ error: "별점을 골라 주세요" }, 400);
  if (text.length < 10) return json({ error: "후기를 10자 이상 써 주세요" }, 400);
  const fac = [...new Set((Array.isArray(b.fac) ? b.fac : []).filter((f) => FAC.includes(f)))];
  const tags = [...new Set((Array.isArray(b.tags) ? b.tags : []).map((t) => clean(t, 20)).filter(Boolean))].slice(0, 8);
  const nick = clean(b.nick, 12) || "광내러 온 손님";
  const p = Math.round(Number(String(b.price ?? "").replace(/[^0-9]/g, "")));
  const price = p >= 1000 && p <= 200000 ? p : null;
  if (list.length >= 2000) return json({ error: "후기가 너무 많아요" }, 429);
  const r = { rid: crypto.randomUUID().slice(0, 12), stars, text, fac, tags, nick, price, at: new Date().toISOString(), first: !list.some((x) => !x.hidden) };
  list.push(r);
  await store.setJSON(key, list);
  await rebuild(store, id, list);
  const { reports, ...out } = r;
  return json({ ok: true, review: out });
};

async function rebuild(store, id, list) {
  const sum = (await store.get("_summary", { type: "json" })) || {};
  const shown = list.filter((r) => !r.hidden);
  if (!shown.length) delete sum[id];
  else {
    const fac = {};
    shown.forEach((r) => (r.fac || []).forEach((f) => (fac[f] = (fac[f] || 0) + 1)));
    const pr = shown.filter((r) => r.price).slice(-20).map((r) => r.price); // 최근 20개 제보 가격
    sum[id] = { n: shown.length, sum: shown.reduce((a, r) => a + r.stars, 0), fac, pr };
  }
  await store.setJSON("_summary", sum);
}

export const config = { path: "/api/reviews" };
