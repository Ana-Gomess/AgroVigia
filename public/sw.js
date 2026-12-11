const CACHE='agrovigia-offline-v12';
const SHELL=[
  '/offline_alertas.php','/assets/css/style.css','/assets/js/app-shell.js',
  '/assets/js/alertas_offline.js','/assets/js/comparar_alerta.js','/assets/js/comparacao_local.mjs',
  '/assets/comparacao/ort.wasm.min.mjs','/assets/comparacao/ort-wasm-simd-threaded.mjs',
  '/assets/comparacao/ort-wasm-simd-threaded.wasm','/assets/comparacao/yolo11n-bovino-v1.onnx',
  '/manifest.webmanifest','/assets/icon.svg','/assets/icon-192.png','/assets/icon-512.png','/assets/icon-180.png'
];
self.addEventListener('install',event=>event.waitUntil(caches.open(CACHE).then(cache=>cache.addAll(SHELL.map(path=>new Request(path,{cache:'reload'})))).then(()=>self.skipWaiting())));
self.addEventListener('activate',event=>event.waitUntil(caches.keys().then(keys=>Promise.all(keys.filter(key=>key.startsWith('agrovigia-offline-')&&key!==CACHE).map(key=>caches.delete(key)))).then(()=>self.clients.claim())));
self.addEventListener('notificationclick',event=>{event.notification.close();event.waitUntil(self.clients.matchAll({type:'window',includeUncontrolled:true}).then(clients=>{for(const client of clients){if('focus'in client)return client.navigate('/alertas.php').then(()=>client.focus());}return self.clients.openWindow('/alertas.php');}));});
self.addEventListener('fetch',event=>{
  const request=event.request,url=new URL(request.url);
  if(url.origin!==location.origin||request.method!=='GET')return;
  if(request.mode==='navigate'){
    const fallback='/offline_alertas.php';
    const stored=()=>caches.match(fallback,{cacheName:CACHE});
    event.respondWith((async()=>{
      if(url.pathname==='/offline_alertas.php') {const page=await stored();if(page)return page;}
      try {return await fetch(request);}
      catch {return await stored()||new Response('Abra o VisãoPecuária offline para consultar dados previamente baixados.',{status:503,headers:{'Content-Type':'text/plain; charset=utf-8'}});}
    })());
    return;
  }
  if(SHELL.includes(url.pathname)){
    if(url.pathname==='/assets/css/style.css'||url.pathname==='/assets/js/app-shell.js'){
      event.respondWith(fetch(request).then(async response=>{
        if(response.ok){const cache=await caches.open(CACHE);await cache.put(url.pathname,response.clone());}
        return response;
      }).catch(()=>caches.match(url.pathname,{cacheName:CACHE})));
    }else event.respondWith(caches.match(url.pathname,{cacheName:CACHE}).then(cached=>cached||fetch(request)));
  }
});

function openDb(){return new Promise((resolve,reject)=>{const req=indexedDB.open('agrovigia-offline-v1',2);req.onupgradeneeded=()=>{const db=req.result;if(!db.objectStoreNames.contains('queue'))db.createObjectStore('queue',{keyPath:'id'});if(!db.objectStoreNames.contains('animals'))db.createObjectStore('animals',{keyPath:'identificacao'});if(!db.objectStoreNames.contains('meta'))db.createObjectStore('meta',{keyPath:'key'});if(!db.objectStoreNames.contains('alertPacks'))db.createObjectStore('alertPacks',{keyPath:'id'});};req.onsuccess=()=>resolve(req.result);req.onerror=()=>reject(req.error);});}
function all(store){return openDb().then(db=>new Promise((resolve,reject)=>{const tx=db.transaction(store,'readonly'),req=tx.objectStore(store).getAll();req.onsuccess=()=>resolve(req.result);req.onerror=()=>reject(req.error);tx.oncomplete=()=>db.close();}));}
function get(store,key){return openDb().then(db=>new Promise((resolve,reject)=>{const tx=db.transaction(store,'readonly'),req=tx.objectStore(store).get(key);req.onsuccess=()=>resolve(req.result);req.onerror=()=>reject(req.error);tx.oncomplete=()=>db.close();}));}
function put(store,value){return openDb().then(db=>new Promise((resolve,reject)=>{const tx=db.transaction(store,'readwrite');tx.objectStore(store).put(value);tx.oncomplete=()=>{db.close();resolve();};tx.onerror=()=>{db.close();reject(tx.error);};}));}
function del(store,key){return openDb().then(db=>new Promise((resolve,reject)=>{const tx=db.transaction(store,'readwrite');tx.objectStore(store).delete(key);tx.oncomplete=()=>{db.close();resolve();};tx.onerror=()=>{db.close();reject(tx.error);};}));}
async function syncQueue(){
  const token=await get('meta','csrf');if(!token?.value)return;
  const queue=(await all('queue')).sort((a,b)=>a.criadoEm-b.criadoEm);
  for(const item of queue){
    const response=await fetch('/api/offline.php?acao=sync',{method:'POST',credentials:'same-origin',headers:{'Content-Type':'application/json'},body:JSON.stringify({csrf:token.value,itens:[item]})});
    let result={};try{result=await response.json();}catch{}
    if(!response.ok)break;
    const state=result.resultados?.[0];
    if(state?.ok){await del('queue',item.id);if(item.tipo==='animal')await put('animals',{identificacao:item.dados.identificacao,nome:item.dados.nome||''});}
    else {item.erro=state?.mensagem||'Sincronização pendente.';await put('queue',item);}
  }
}
self.addEventListener('sync',event=>{if(event.tag==='agrovigia-sync')event.waitUntil(syncQueue());});
