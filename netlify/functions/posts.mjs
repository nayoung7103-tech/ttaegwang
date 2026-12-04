// 광톡 글 API — Netlify Functions + Netlify Blobs (무료)
// GET  /api/posts                                   → 최근 글 목록 (숨김 제외, 최신순 300개)
// POST /api/posts { cat, title, body, tag, nick, hp } → 글 저장
// POST /api/posts { action:'like', pid, on }          → 좋아요 +1 / -1
// POST /api/posts { action:'report', pid }            → 신고 (3번 쌓이면 자동 숨김)
// 문제 글은 Netlify 대시보드 > 프로젝트 > Blobs > posts 에서 직접 지우거나 hidden:true 로 바꿀 수 있어요.
import { getStore } from "@netlify/blobs";

const CATS = ["사담", "꿀팁", "질문", "같이 가요"];
const json = (d, s = 200) => new Response(JSON.stringify(d), { status: s, headers: { "content-type": "application/json; charset=utf-8", "cache-control": "no-store" } });
const clean = (s, n) => String(s ?? "").replace(/[\u0000-\u0009\u000b-\u001f<>]/g, " ").replace(/[ \t]+/g, " ").replace(/\n{3,}/g, "\n\n").trim().slice(0, n);

export default async (req) => {
  const store = getStore({ name: "posts", consistency: "strong" });
  const list = (await store.get("all", { type: "json" })) || [];
  if (req.method === "GET") return json(list.filter((p) => !p.hidden).slice(-300).reverse().map(({ reports, ...p }) => p));
  if (req.method !== "POST") return json({ error: "method" }, 405);
  let b;
  try { b = await req.json(); } catch { return json({ error: "bad json" }, 400); }

  if (b.action === "like" || b.action === "report") {
    const p = list.find((x) => x.pid === b.pid);
    if (!p) return json({ error: "not found" }, 404);
    if (b.action === "like") p.likes = Math.max(0, (p.likes || 0) + (b.on === false ? -1 : 1));
    else { p.reports = (p.reports || 0) + 1; if (p.reports >= 3) p.hidden = true; }
    await store.setJSON("all", list);
    return json({ ok: true, likes: p.likes || 0 });
  }

  if (b.hp) return json({ ok: true }); // 스팸 봇용 숨은 칸
  const cat = CATS.includes(b.cat) ? b.cat : "사담";
  const title = clean(b.title, 40).replace(/\n/g, " ");
  const body = clean(b.body, 1000);
  if (!title) return json({ error: "제목을 입력해 주세요" }, 400);
  if (body.length < 5) return json({ error: "내용을 5자 이상 써 주세요" }, 400);
  if (list.length >= 5000) return json({ error: "글이 너무 많아요" }, 429);
  const p = { pid: crypto.randomUUID().slice(0, 12), cat, title, body, tag: clean(b.tag, 60).replace(/\n/g, " "), nick: clean(b.nick, 12).replace(/\n/g, " ") || "광내러 온 손님", likes: 0, at: new Date().toISOString() };
  list.push(p);
  await store.setJSON("all", list);
  return json({ ok: true, post: p });
};

export const config = { path: "/api/posts" };
