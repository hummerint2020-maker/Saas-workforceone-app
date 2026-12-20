<?php
/**
 * The installable app's service worker (served at ?ews_pwa=sw for the whole site): offline copies
 * of the plugin's static files, push notifications and notification clicks.
 * Keep the output stable: phones compare it byte for byte to decide whether to update.
 *
 * @var array{cache:string,static:string[],icon:string,assets_path:string} $sw  Manifest::serviceWorker()
 * @var string $scope
 * @var string $home
 * @var string $push_url   admin-post.php (ews_push_resubscribe)
 * @var string $vapid_key  push server public key
 * @var array{url:string,timeout:int,paths:string[],post:string} $offline  offline screen (3.31.93): its page
 *      ('' = off), seconds to wait for an app page, the app pages' paths, and admin-post.php's path
 * @var array<string,mixed> $offline_mode  offline mode (3.31.183): copy_days, face_cache, face (files), face_path, press_url;
 *      [] = off, and then nothing below changes by a byte
 * @var bool $offline_mode_gone  turned off after being on: the phone removes what it kept, after sending the presses it still holds
 *      (the server keeps them as Sign In attempts). False on a site where it was never on: the output stays as before.
 */
if (!defined('ABSPATH')) exit;
?>
const CACHE=<?php echo wp_json_encode($sw['cache']); ?>;
const APP_SCOPE=<?php echo wp_json_encode($scope); ?>;
const STATIC_ASSETS=<?php echo wp_json_encode($sw['static']); ?>;
const HOME_URL=<?php echo wp_json_encode($home); ?>;
const ICON_URL=<?php echo wp_json_encode($sw['icon']); ?>;
const ASSETS_PATH=<?php echo wp_json_encode($sw['assets_path']); ?>;
const PUSH_URL=<?php echo wp_json_encode($push_url); ?>;
const VAPID_KEY=<?php echo wp_json_encode($vapid_key); ?>;
<?php if ($offline['url'] !== '') : ?>
const OFFLINE_URL=<?php echo wp_json_encode($offline['url']); ?>;
const OFFLINE_WAIT=<?php echo (int) $offline['timeout'] * 1000; ?>;
const APP_PATHS=<?php echo wp_json_encode($offline['paths']); ?>;
const POST_PATH=<?php echo wp_json_encode($offline['post']); ?>;
<?php endif; ?>
// The offline screen's page is kept with the files; failing to fetch it never stops the update.
const keepOffline=c=>typeof OFFLINE_URL==='undefined'?null:c.match(OFFLINE_URL).then(r=>r||c.add(OFFLINE_URL)).catch(()=>{});
self.addEventListener('install',e=>{e.waitUntil(caches.open(CACHE).then(c=>c.addAll(STATIC_ASSETS).then(()=>keepOffline(c))).then(()=>self.skipWaiting()));});
// Only this app's older caches are removed (3.31.92): other apps on the same site keep theirs.
self.addEventListener('activate',e=>{e.waitUntil(caches.keys().then(keys=>Promise.all(keys.filter(k=>k!==CACHE&&k.indexOf('employee-hub-v')===0).map(k=>caches.delete(k)))).then(()=>caches.open(CACHE)).then(keepOffline).then(()=>self.clients.claim()));});
<?php if ($offline['url'] !== '') : ?>
/* Offline screen (3.31.93): an app page that cannot be loaded shows the kept page instead of the
   browser's blank one. Opening a page: no network, a server error or no answer within OFFLINE_WAIT.
   A form sent to admin-post.php (Sign In / Out): no network or the server down (502/503/504) only,
   never a time limit, as the server may still record it. */
const offlinePage=()=>caches.open(CACHE).then(c=>c.match(OFFLINE_URL)).then(r=>r||Response.error());
const openPage=req=>new Promise(done=>{let over=false;const end=r=>{if(!over){over=true;clearTimeout(t);done(r);}};const t=setTimeout(()=>end(offlinePage()),OFFLINE_WAIT);fetch(req).then(r=>end(r.status>=500?offlinePage():r)).catch(()=>end(offlinePage()));});
const sendForm=req=>fetch(req).then(r=>[502,503,504].indexOf(r.status)>=0?offlinePage():r).catch(()=>offlinePage());
// An app page opened online also keeps the offline page, when an update could not fetch it (3.31.182, review: a phone updated while
// the network was weak had none until the next version).
<?php if (empty($offline_mode)) : ?>
self.addEventListener('fetch',e=>{if(e.request.mode!=='navigate')return;const u=new URL(e.request.url);if(u.origin!==self.location.origin)return;if(e.request.method==='GET'&&APP_PATHS.indexOf(u.pathname)>=0){e.respondWith(openPage(e.request));e.waitUntil(caches.open(CACHE).then(keepOffline));}else if(e.request.method==='POST'&&u.pathname===POST_PATH)e.respondWith(sendForm(e.request));});
<?php else : ?>
/* Offline mode (3.31.183, docs/tasks/offline-mode.md §4): the app's own pages are kept per person (only those the server marks with
   X-WFO-Offline-Copy, never money or approvals) and opened offline, read-only; another person, or nobody signed in, removes them.
   Presses kept offline are sent from here too (Background Sync on Android, or when the page asks). */
const OM=<?php echo wp_json_encode($offline_mode); ?>;
const META='wfo-meta',META_KEY='/__wfo/meta';
const metaGet=()=>caches.open(META).then(c=>c.match(META_KEY)).then(r=>r?r.json():{}).catch(()=>({}));
const metaSet=m=>caches.open(META).then(c=>c.put(META_KEY,new Response(JSON.stringify(m||{}),{headers:{'Content-Type':'application/json'}})));
const purgePages=()=>caches.keys().then(ks=>Promise.all(ks.filter(k=>k.indexOf('wfo-pages-')===0).map(k=>caches.delete(k))));
const pageKey=u=>{const k=new URL(u.origin+u.pathname);const v=u.searchParams.get('ews_view');if(v)k.searchParams.set('ews_view',v);return k.href;};
const savedCopy=req=>metaGet().then(m=>m.user&&!m.nopages?caches.open('wfo-pages-u'+m.user).then(c=>c.match(pageKey(new URL(req.url)))):null).then(r=>{if(!r)return null;const at=Number(r.headers.get('X-WFO-Saved'))||0;if(Date.now()-at>OM.copy_days*864e5)return null;return r.text().then(t=>new Response(t.replace('<!--wfo-offline-copy-->','<script>window.WFO_OFFLINE_COPY='+at+';</script>'),{headers:{'Content-Type':'text/html; charset=utf-8'}}));}).catch(()=>null);
const fallback=req=>savedCopy(req).then(r=>r||offlinePage());
const keepCopy=(req,res)=>{const user=res.headers.get('X-WFO-Offline-User');if(user===null)return Promise.resolve();return metaGet().then(m=>{const same=String(m.user||'')===user&&user!=='0';return (same?Promise.resolve(m):purgePages().then(()=>{const n=user==='0'?{}:{user:Number(user),nopages:0};return metaSet(n).then(()=>n);})).then(mm=>{if(!mm.user||mm.nopages||res.status!==200||res.headers.get('X-WFO-Offline-Copy')!=='1')return;return res.text().then(t=>caches.open('wfo-pages-u'+mm.user).then(c=>c.put(pageKey(new URL(req.url)),new Response(t,{headers:{'Content-Type':'text/html; charset=utf-8','X-WFO-Saved':String(Date.now())}}))));});}).catch(()=>{});};
const openPageOM=(req,keep)=>new Promise(done=>{let over=false;const end=r=>{if(!over){over=true;clearTimeout(t);done(r);}};const t=setTimeout(()=>end(fallback(req)),OFFLINE_WAIT);fetch(req).then(r=>{if(r.status>=500){keep();end(fallback(req));}else{keep(keepCopy(req,r.clone()));end(r);}}).catch(()=>{keep();end(fallback(req));});});
self.addEventListener('fetch',e=>{if(e.request.mode!=='navigate')return;const u=new URL(e.request.url);if(u.origin!==self.location.origin)return;if(e.request.method==='GET'&&APP_PATHS.indexOf(u.pathname)>=0){let keep;const kept=new Promise(k=>{keep=k;});e.respondWith(openPageOM(e.request,keep));e.waitUntil(Promise.all([caches.open(CACHE).then(keepOffline),kept]));}else if(e.request.method==='POST'&&u.pathname===POST_PATH)e.respondWith(sendForm(e.request));});
// Face Sign In offline: face-api and its models are kept (failing to fetch them never stops the update).
self.addEventListener('install',e=>{if(OM.face.length)e.waitUntil(caches.open(OM.face_cache).then(c=>c.addAll(OM.face)).catch(()=>{}));});
self.addEventListener('activate',e=>{e.waitUntil(caches.keys().then(ks=>Promise.all(ks.filter(k=>k.indexOf('wfo-face-v')===0&&(k!==OM.face_cache||!OM.face.length)).map(k=>caches.delete(k)))));});
// The phone's database (assets/js/offline-mode.js writes it): the keys and the presses waiting to send.
const idb=()=>new Promise((ok,no)=>{const r=indexedDB.open('wfo-offline',1);r.onupgradeneeded=()=>{const d=r.result;['keys','anchor','queue','session'].forEach(n=>{if(!d.objectStoreNames.contains(n))d.createObjectStore(n);});};r.onsuccess=()=>ok(r.result);r.onerror=()=>no(r.error);});
const ireq=r=>new Promise((ok,no)=>{r.onsuccess=()=>ok(r.result);r.onerror=()=>no(r.error);});
const ist=(n,m)=>idb().then(d=>d.transaction(n,m||'readonly').objectStore(n));
let flushing=null;
const wfoFlush=()=>flushing||(flushing=Promise.all([ist('queue').then(o=>ireq(o.getAll())),ist('keys').then(o=>ireq(o.get('k')))]).then(([q,k])=>{
  if(!q||!q.length||!k||!k.aes)return [];
  return Promise.all(q.map(p=>crypto.subtle.decrypt({name:'AES-GCM',iv:p.iv},k.aes,p.ct).then(b=>({payload:new TextDecoder().decode(b),sig:p.sig})).catch(()=>null))).then(list=>{
    list=list.filter(Boolean);if(!list.length)return [];
    return fetch(OM.press_url,{method:'POST',credentials:'include',headers:{'Content-Type':'application/json','X-WFO-Offline':'1'},body:JSON.stringify({presses:list,phone_upload_ms:Date.now()})})
      .then(r=>r.ok?r.json():null).then(j=>{const res=j&&j.results||[];return Promise.all(res.filter(x=>x.uuid&&x.outcome!=='in_progress').map(x=>ist('queue','readwrite').then(o=>ireq(o.delete(x.uuid))))).then(()=>res);});
  });
}).catch(()=>[]).then(res=>{flushing=null;return self.clients.matchAll({type:'window'}).then(cs=>{cs.forEach(c=>c.postMessage({type:'wfo-results',results:res}));return res;});}));
self.addEventListener('sync',e=>{if(e.tag==='wfo-presses')e.waitUntil(wfoFlush());});
self.addEventListener('message',e=>{const d=e.data||{};
  if(d.type==='wfo-flush')e.waitUntil(wfoFlush());
  else if(d.type==='wfo-purge')e.waitUntil(purgePages().then(()=>metaSet({})));
  else if(d.type==='wfo-session')e.waitUntil(metaGet().then(m=>{const n={user:Number(d.user)||0,nopages:d.nopages?1:0};return (String(m.user||'')!==String(n.user)||n.nopages?purgePages():Promise.resolve()).then(()=>metaSet(n.user?n:{}));}));
});
<?php endif; ?>
<?php endif; ?>
<?php if (empty($offline_mode)) : ?>
self.addEventListener('fetch',e=>{if(e.request.method!=='GET')return;const u=new URL(e.request.url);if(!/^https?:$/.test(u.protocol))return;if(!u.pathname.startsWith(ASSETS_PATH))return;if(!/\.(css|js|png|jpg|jpeg|gif|svg|ico|woff2?|ttf|eot)$/i.test(u.pathname))return;e.respondWith(caches.match(e.request).then(r=>r||fetch(e.request)));});
<?php else : ?>
// Offline mode: the files an app page uses are also kept as they are fetched, so a saved page opens with its look; the face files by path.
self.addEventListener('fetch',e=>{if(e.request.method!=='GET')return;const u=new URL(e.request.url);if(!/^https?:$/.test(u.protocol)||u.origin!==self.location.origin)return;const face=OM.face_path&&u.pathname.startsWith(OM.face_path);if(!face&&!(u.pathname.startsWith(ASSETS_PATH)||u.pathname.indexOf('/wp-includes/')>=0))return;if(!face&&!/\.(css|js|png|jpg|jpeg|gif|svg|ico|woff2?|ttf|eot)$/i.test(u.pathname))return;
  e.respondWith(caches.match(e.request,{ignoreSearch:!!face}).then(r=>r||fetch(e.request).then(res=>{if(res.ok&&res.type==='basic'){const c=res.clone();caches.open(face?OM.face_cache:CACHE).then(x=>x.put(e.request,c)).catch(()=>{});}return res;})));});
<?php endif; ?>
<?php if (!empty($offline_mode_gone)) : ?>
// Offline mode was turned off here (3.31.183, owner): the pages and face files it kept on this phone are removed, and presses it still
// holds are sent first (kept by the server as Sign In attempts, not attendance); then its database goes.
let wfoDone=false;
const wfoDrain=()=>wfoDone?Promise.resolve():new Promise(ok=>{let fresh=false;const r=indexedDB.open('wfo-offline');r.onupgradeneeded=()=>{fresh=true;r.transaction.abort();};r.onerror=()=>ok(null);r.onsuccess=()=>ok(fresh?null:r.result);}).then(d=>{
  if(!d){wfoDone=true;return;}
  const has=n=>d.objectStoreNames.contains(n);
  const all=(n,k)=>has(n)?new Promise(ok=>{const q=k?d.transaction(n).objectStore(n).get(k):d.transaction(n).objectStore(n).getAll();q.onsuccess=()=>ok(q.result);q.onerror=()=>ok(null);}):Promise.resolve(null);
  return Promise.all([all('queue'),all('keys','k')]).then(([q,k])=>{
    const gone=()=>{d.close();wfoDone=true;return new Promise(ok=>{const x=indexedDB.deleteDatabase('wfo-offline');x.onsuccess=x.onerror=x.onblocked=()=>ok();});};
    if(!q||!q.length||!k||!k.aes)return gone();
    return Promise.all(q.map(p=>crypto.subtle.decrypt({name:'AES-GCM',iv:p.iv},k.aes,p.ct).then(b=>({payload:new TextDecoder().decode(b),sig:p.sig})).catch(()=>null))).then(list=>{
      list=list.filter(Boolean);if(!list.length)return gone();
      return fetch(PUSH_URL+'?action=ews_offline_press',{method:'POST',credentials:'include',headers:{'Content-Type':'application/json','X-WFO-Offline':'1'},body:JSON.stringify({presses:list,phone_upload_ms:Date.now()})})
        .then(r=>{if(r.ok)return gone();d.close();});
    });
  });
}).catch(()=>{});
self.addEventListener('activate',e=>{e.waitUntil(caches.keys().then(ks=>Promise.all(ks.filter(k=>k.indexOf('wfo-pages-')===0||k.indexOf('wfo-face-v')===0||k==='wfo-meta').map(k=>caches.delete(k)))).then(wfoDrain).catch(()=>{}));});
self.addEventListener('sync',e=>{if(e.tag==='wfo-presses')e.waitUntil(wfoDrain());});
self.addEventListener('fetch',e=>{if(!wfoDone&&e.request.mode==='navigate')e.waitUntil(wfoDrain());});
<?php endif; ?>
self.addEventListener('push',e=>{let d={};try{d=e.data?e.data.json():{};}catch(x){d={body:e.data?e.data.text():'Workforce One notification'};}let title=d.title||'Workforce One';let opts={body:d.body||'You have a new notification.',icon:d.icon||ICON_URL,badge:d.badge||ICON_URL,data:{url:d.url||HOME_URL}};e.waitUntil(self.registration.showNotification(title,opts));});
// The push service replaced the subscription while the app was closed (3.31.87): subscribe again and tell
// the server, which recognises the device by its old endpoint. Without this, push stopped until the app was opened.
self.addEventListener('pushsubscriptionchange',e=>{const old=e.oldSubscription;const key=s=>{const p='='.repeat((4-s.length%4)%4),b=atob((s+p).replace(/-/g,'+').replace(/_/g,'/'));return Uint8Array.from(b,c=>c.charCodeAt(0));};e.waitUntil((e.newSubscription?Promise.resolve(e.newSubscription):(VAPID_KEY?self.registration.pushManager.subscribe({userVisibleOnly:true,applicationServerKey:key(VAPID_KEY)}):Promise.reject())).then(sub=>{if(!old||!old.endpoint)return;const b=new URLSearchParams();b.set('action','ews_push_resubscribe');b.set('old_endpoint',old.endpoint);b.set('subscription',JSON.stringify(sub.toJSON()));return fetch(PUSH_URL,{method:'POST',credentials:'include',body:b});}).catch(()=>{}));});
self.addEventListener('notificationclick',e=>{e.notification.close();const url=(e.notification.data&&e.notification.data.url)||HOME_URL;e.waitUntil(self.clients.matchAll({type:'window',includeUncontrolled:true}).then(clients=>{for(const client of clients){if(client.url.startsWith(self.location.origin)){if('navigate' in client){return client.navigate(url).then(()=>client.focus()).catch(()=>self.clients.openWindow(url));}return client.focus();}}return self.clients.openWindow(url);}).catch(()=>self.clients.openWindow(url)));});
