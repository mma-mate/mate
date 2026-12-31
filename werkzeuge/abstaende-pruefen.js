#!/usr/bin/env node
/* Misst auf allen Seiten den Abstand zwischen den Blöcken (Handy und Computer) und vergleicht mit BAUSTEINE.md.
   node werkzeuge/abstaende-pruefen.js   (braucht Playwright) */
const pfad = require("path");
let pw; try { pw = require("playwright"); } catch (e) { pw = require("/opt/node-tools/node_modules/playwright"); }
const seite = "file://" + pfad.resolve(__dirname, "../index.html");
const TEXT = /^(p|div\.dr-infos)\b/, STEUER = /^(div\.(chips|umsch|field|sp-such)|nav\.abg-nav)\b/, GRUPPE = /^h2\.s?gruppe\b/, ZURUECK = /^(button\.crumb|p\.dr-pfad)\b/;

/* Der Abstand, der nach den Regeln zwischen a und b stehen muss */
function soll(a, b) {
  if (ZURUECK.test(a)) return 8;
  const text = (x) => TEXT.test(x) || x === "div.head ohne Titel";
  if (GRUPPE.test(b)) return a.startsWith("div.head") ? 24 : 32;
  if (text(a) && text(b)) return 8;
  if (text(a) || STEUER.test(a) || GRUPPE.test(a)) return 16;
  if (a.startsWith("div.head") && text(b)) return 16;
  return 24;
}

function messen() {
  const nm = (e) => { const k = [...e.classList].filter((c) => !c.startsWith("u-") && !/^nur(handy|pc)$/.test(c)); const n = e.tagName.toLowerCase() + (k.length ? "." + k.join(".") : ""); return e.classList.contains("head") && !e.querySelector("h1") ? "div.head ohne Titel" : n; };
  const w = document.querySelector("main .wrap"), aus = []; let v = null;
  /* Kästen untereinander in Spalten und Formularen: auch dort 24 */
  for (const g of w ? w.querySelectorAll(":scope>.grid2,.abg-zwei>.grid2,:scope>form.f") : []) {
    let o = null;
    for (const e of g.children) { const b = e.getBoundingClientRect(); if (!b.height) continue; const k = /panel/.test(e.className); if (o && k && b.top >= o.bottom - 1) aus.push(["Kasten", "Kasten in " + nm(g), Math.round(b.top - o.bottom)]); o = k ? b : null; }
  }
  for (const e of w ? w.children : []) {
    const b = e.getBoundingClientRect();
    if (!b.height || e.classList.contains("legal") || getComputedStyle(e).position === "fixed") continue;
    if (v) aus.push([v.n, nm(e), Math.round(b.top - v.u)]);
    v = { n: nm(e), u: b.bottom };
  }
  return aus;
}

function ansichten(r) {
  anmeldenAls(r === "schueler" ? ME_S : T1, r === "schueler" ? "schueler" : "lehrkraft");
  if (r === "admin") st.role = "admin";
  const S = ({ schueler: ["start", "aufgaben", "feedback", "termine", "tplan", "kurse", "profil", "hilfe"],
    lehrkraft: ["start", "aufgaben", "feedback", "termine", "tplan", "kurse", "karchiv", "kalle", "noten", "nliste", "nklasse", "kursneu", "datenraum", "drneu", "drbau", "dredit", "jit", "profil", "hilfe"],
    admin: ["start", "aoffen", "schueler", "lehrer", "archiv", "berechtigungen", "klassen", "faecher", "stundenplan", "schuljahr", "claude", "profil", "hilfe", "termine"] })[r].map((v) => [v, {}]);
  if (r === "admin") { S.push(["person", { u: ME_S.id }], ["person", { u: T1.id }], ["klasse", { kl: ME_S.klasse }], ["karten", { ids: [ME_S.id], zur: "person" }], ["recht", { seite: "impressum" }]); return S; }
  const ks = db.kurse.filter((k) => !k.archiv && (r === "schueler" ? k.schueler.includes(ME_S.id) : k.eigentuemer === T1.id)).slice(0, 2);
  for (const k of ks) { S.push(["kurs", { id: k.id }]); if (r === "lehrkraft") S.push(["nkurs", { id: k.id }], ["neu", { kurs: k.id }], ["sk", { kurs: k.id, u: k.schueler[0] }]); }
  if (r === "lehrkraft") { const eigen = (x) => ks.some((k) => k.id === x.kurs); for (const x of (db.nstunden || []).filter(eigen).slice(0, 2)) S.push(["nstunde", { id: x.id }]); for (const x of (db.nleist || []).filter(eigen).slice(0, 2)) S.push(["nleist", { id: x.id }]); }
  for (const a of db.aufgaben.filter((a) => ks.some((k) => k.id === a.kurs)).slice(0, 4)) { S.push(["aufgabe", { id: a.id }]); if (r === "lehrkraft") S.push(["abgabe", { id: a.id, u: K(a.kurs).schueler[0] }]); }
  for (const t of db.termine.slice(0, 2)) S.push(["termin", { id: t.id }]);
  if (r === "lehrkraft" && DR.d) { for (const x of DR.d.raeume.slice(0, 4)) S.push(["draum", { id: x.id }]); for (const x of DR.d.eintraege.slice(0, 2)) S.push(["drdok", { id: x.id }]); for (const x of (DR.d.ordner || []).slice(0, 1)) S.push(["drordner", { id: x.id }]); }
  /* Startseite aller anderen Konten, damit auch leere Zustände vorkommen */
  for (const u of db.users.filter((u) => u.aktiv !== false && (u.rolle === "s") === (r === "schueler") && u.id !== me().id).slice(0, 12)) for (const v of ["start", "aufgaben", "kurse"]) S.push([v, { als: u.id }]);
  return S;
}

(async () => {
  const b = await pw.chromium.launch(), falsch = {}; let n = 0;
  await Promise.all([390, 1280].flatMap((breite) => ["schueler", "lehrkraft", "admin"].map(async (r) => {
    const p = await (await b.newContext({ viewport: { width: breite, height: 900 } })).newPage();
    p.on("pageerror", (e) => { falsch["Skriptfehler " + e.message.slice(0, 100)] = [r]; });
    await p.clock.install({ time: new Date("2026-12-16T10:00:00") });
    await p.addInitScript(() => { localStorage.setItem("mate-intro", "1"); localStorage.setItem("mate-menuhint", "1"); });
    await p.goto(seite);
    let start = "";
    /* Kürzel aus einem eingelesenen Stundenplan, der Prototyp hat keine */
    await p.evaluate(() => { const D = spDaten(); D.lk = {}; db.users.filter((u) => u.rolle === "l").forEach((u, i) => { D.lk["K" + i] = u.id; }); D.lk.XX = ""; });
    for (const [v, pp] of await p.evaluate(ansichten, r)) for (let t = 0; t < 15; t++) {
      const reiter = await p.evaluate(([v, pp, r, t]) => { if (pp.als) anmeldenAls(U(pp.als), r); else if (r !== "admin" && me().id !== (r === "schueler" ? ME_S : T1).id) anmeldenAls(r === "schueler" ? ME_S : T1, r); if (r === "admin") st.role = "admin"; go(v, pp); const x = [...document.querySelectorAll("main [role=tab]")]; if (x[t]) x[t].click(); return x.length; }, [v, pp, r, t]);
      await p.clock.runFor(40); n++;
      /* Kommt statt der Seite nur die Startseite, wäre sie gar nicht geprüft */
      const inhalt = await p.evaluate(() => document.querySelector("main .wrap").textContent);
      if (v === "start" && !pp.als) start = inhalt; else if (inhalt === start) (falsch[`Seite „${v}“ zeigt nur die Startseite`] ||= []).push(r);
      for (const [x, y, d] of await p.evaluate(messen)) { const s = soll(x, y); if (Math.abs(d - s) > 1) (falsch[`${x} → ${y}: ${d} statt ${s}`] ||= []).push(`${r} ${v} Reiter ${t + 1}, ${breite} px`); }
      if (t + 1 >= reiter) break;
    }
  })));
  await b.close();
  for (const [k, l] of Object.entries(falsch)) console.log(`FEHLT  ${k}  (${l.length}×, z. B. ${l[0]})`);
  console.log(Object.keys(falsch).length ? `${Object.keys(falsch).length} Abstände passen nicht.` : `Alle Abstände passen (${n} Ansichten).`);
  process.exit(Object.keys(falsch).length ? 1 : 0);
})();
