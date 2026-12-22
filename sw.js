// MATE Testversion: App-Hülle offline verfügbar, neue Versionen werden beim nächsten Öffnen geladen
const CACHE="mate-202612221800";
const SHELL=["./","index.html","manifest.webmanifest","icons/icon-192.png","icons/icon-512.png","icons/favicon.svg","icons/apple-touch-icon.png"];
self.addEventListener("install",e=>{e.waitUntil(caches.open(CACHE).then(c=>Promise.all(SHELL.map(u=>c.add(new Request(u,{cache:"no-cache"})).catch(()=>{})))).then(()=>self.skipWaiting()))});
self.addEventListener("activate",e=>{e.waitUntil(caches.keys().then(ks=>Promise.all(ks.filter(k=>k!==CACHE&&k!=="mate-push").map(k=>caches.delete(k)))).then(()=>self.clients.claim()))});
self.addEventListener("fetch",e=>{const r=e.request;if(r.method!=="GET")return;const u=new URL(r.url);if(u.origin!==self.location.origin||u.pathname.endsWith("version.json")||u.pathname.includes("/api/")||/\/office\.(html|php)$/.test(u.pathname))return; // Schnittstelle nie zwischenspeichern (Daten, Dateien)

  if(r.mode==="navigate"||u.pathname.endsWith("index.html")){ // zuerst Netz, damit Updates sofort ankommen
    e.respondWith(fetch(r,{cache:"no-cache"}).then(res=>{const c=res.clone();caches.open(CACHE).then(x=>x.put("index.html",c));return res}).catch(()=>caches.match("index.html")));return}
  e.respondWith(caches.match(r).then(hit=>{const net=fetch(r).then(res=>{if(res.ok||res.type==="opaque"){const c=res.clone();caches.open(CACHE).then(x=>x.put(r,c))}return res}).catch(()=>hit);return hit||net}))});

// Meldung am Nachmittag (20. 12. 2026): Das Signal vom Push-Dienst ist leer. Den Text holt das Gerät hier selbst von MATE,
// mit seinem Geräteschlüssel (Cache „mate-push“, gesetzt von mate-server.js), auch wenn die Anmeldung abgelaufen ist.
self.addEventListener("push",e=>{e.waitUntil((async()=>{let m=[];try{let g="";try{const c=await caches.open("mate-push");const r=await c.match("geraet");if(r)g=await r.text()}catch(x){}
  const r=await fetch("api/push/neu",{credentials:"same-origin",cache:"no-store",headers:g?{"X-Mate-Geraet":g}:{}});if(r.ok)m=(await r.json()).meldungen||[]}catch(x){}
  const body=m.length?String(m[0].text||"Es gibt Neues in MATE."):"Es gibt Neues in MATE.";const link=m.length&&m[0].link?String(m[0].link):"";
  await self.registration.showNotification("MATE",{body,icon:"icons/icon-192.png",badge:"icons/icon-192.png",tag:"mate",renotify:true,data:{link}})})())});
self.addEventListener("notificationclick",e=>{e.notification.close();const l=e.notification.data&&e.notification.data.link;const ziel=new URL("./"+(l&&/^[a-z]+\/[\w-]+$/.test(l)?"#"+l:""),self.registration.scope).href;
  e.waitUntil(self.clients.matchAll({type:"window",includeUncontrolled:true}).then(cs=>{const c=cs.find(x=>"focus" in x);if(c){if(c.navigate)c.navigate(ziel).catch(()=>{});return c.focus()}return self.clients.openWindow(ziel)}))});
