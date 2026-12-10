(()=>{
 const DB='agrovigia-offline-v1',VERSION=2,STORE='alertPacks',DAYS=7;let syncBusy=false;
 const openDb=()=>new Promise((resolve,reject)=>{const req=indexedDB.open(DB,VERSION);req.onupgradeneeded=()=>{const d=req.result;if(!d.objectStoreNames.contains('queue'))d.createObjectStore('queue',{keyPath:'id'});if(!d.objectStoreNames.contains('animals'))d.createObjectStore('animals',{keyPath:'identificacao'});if(!d.objectStoreNames.contains('meta'))d.createObjectStore('meta',{keyPath:'key'});if(!d.objectStoreNames.contains(STORE))d.createObjectStore(STORE,{keyPath:'id'});};req.onsuccess=()=>resolve(req.result);req.onerror=()=>reject(req.error);});
 const all=async()=>{const d=await openDb();return new Promise((resolve,reject)=>{const tx=d.transaction(STORE,'readonly'),r=tx.objectStore(STORE).getAll();r.onsuccess=()=>resolve(r.result);r.onerror=()=>reject(r.error);tx.oncomplete=()=>d.close();});};
 const get=async id=>{const d=await openDb();return new Promise((resolve,reject)=>{const tx=d.transaction(STORE,'readonly'),r=tx.objectStore(STORE).get(id);r.onsuccess=()=>resolve(r.result);r.onerror=()=>reject(r.error);tx.oncomplete=()=>d.close();});};
 const put=async p=>{const d=await openDb();return new Promise((resolve,reject)=>{const tx=d.transaction(STORE,'readwrite');tx.objectStore(STORE).put(p);tx.oncomplete=()=>{d.close();resolve();};tx.onerror=()=>{d.close();reject(tx.error);};});};
 const del=async id=>{const d=await openDb();return new Promise((resolve,reject)=>{const tx=d.transaction(STORE,'readwrite');tx.objectStore(STORE).delete(id);tx.oncomplete=()=>{d.close();resolve();};tx.onerror=()=>{d.close();reject(tx.error);};});};
 async function expirar(){const agora=Date.now();for(const p of await all())if(!p.manter&&p.expiraEm<=agora)await del(p.id);}
 async function baixar(){const state=document.getElementById('offline-sync-status');if(!state||!navigator.onLine||syncBusy)return;syncBusy=true;state.textContent='Atualizando alertas e preparando arquivos para acesso offline…';
  try{await expirar();const r=await fetch('/api/alertas_offline.php',{cache:'no-store',credentials:'same-origin'});if(!r.ok)throw Error();const {alertas=[]}=await r.json();let baixados=0,comparaveis=0;
   const imagem=async url=>{if(!url)return null;try{const rr=await fetch(url,{credentials:'same-origin'});if(!rr.ok||!rr.headers.get('content-type')?.startsWith('image/'))return null;return await rr.blob();}catch{return null;}};
   for(const a of alertas){const anterior=await get(a.id),foto=await imagem(a.foto)??(a.foto===anterior?.alerta.foto?anterior?.foto:null),refs=[];for(const url of a.referencias||[]){const blob=await imagem(url)??anterior?.referencias.find(ref=>ref.url===url)?.blob;if(blob)refs.push({url,blob});}
    const evidencias=[];for(const url of a.evidencias||[]){const blob=await imagem(url)??anterior?.evidencias?.find(item=>item.url===url)?.blob;if(blob)evidencias.push({url,blob});}
    if((a.foto&&!foto)||refs.length!==(a.referencias||[]).length||evidencias.length!==(a.evidencias||[]).length)throw Error('Pacote incompleto');
    await put({id:a.id,alerta:a,foto,evidencias,referencias:refs,baixadoEm:anterior?.baixadoEm||Date.now(),expiraEm:anterior?.manter?anterior.expiraEm:Date.now()+DAYS*86400000,manter:!!anterior?.manter});baixados++;if(a.animal&&refs.length)comparaveis++;
   }
   if(navigator.storage?.persist)navigator.storage.persist().catch(()=>{});
   const preparado=await comparacaoPreparada();
   state.className=preparado?'mensagem sucesso':'mensagem';
   state.textContent=preparado
    ? `${baixados} alerta(s) salvo(s). ${comparaveis} com referências para comparar fotos sem conexão.`
    : 'Alertas salvos neste aparelho. Aguarde a preparação da comparação offline em um endereço HTTPS.';
   window.dispatchEvent(new Event('agrovigia-pacotes-atualizados'));
  }catch{state.className='mensagem erro';state.textContent='Não foi possível baixar todos os pacotes offline. Confira a conexão e o espaço disponível no celular.';}finally{syncBusy=false;}
 }
 async function comparacaoPreparada(){
  if(!('caches' in window)||!navigator.serviceWorker?.controller)return false;
  try{return Boolean(await caches.match('/assets/comparacao/yolo11n-bovino-v1.onnx',{cacheName:'agrovigia-offline-v4'}));}
  catch{return false;}
 }
 function anexarAcoes(){document.querySelectorAll('[data-pacote-offline]').forEach(async el=>{if(el.dataset.offlineBound)return;el.dataset.offlineBound='sim';const id=el.dataset.pacoteOffline;const manter=document.createElement('button');manter.type='button';manter.className='botao-secundario';manter.textContent='Manter offline';const tirar=document.createElement('button');tirar.type='button';tirar.className='botao-texto';tirar.textContent='Remover do celular';const buttons=document.createElement('div');buttons.className='acoes-animal';buttons.append(manter,tirar);el.append(buttons);
   const refresh=async()=>{const p=await get(id);manter.textContent=p?.manter?'Mantido neste celular':'Manter offline';};await refresh();manter.addEventListener('click',async()=>{const p=await get(id);if(p){p.manter=!p.manter;if(p.manter)p.expiraEm=0;else p.expiraEm=Date.now()+DAYS*86400000;await put(p);await refresh();}});tirar.addEventListener('click',async()=>{await del(id);await refresh();});
  });}
 const mediaUrls=[];
 async function render(){const root=document.getElementById('lista-alertas-offline');if(!root)return;const status=document.getElementById('offline-cache-status');let packs;
  try{await expirar();packs=(await all()).sort((a,b)=>b.baixadoEm-a.baixadoEm);}
  catch{status.textContent='Não foi possível abrir os alertas armazenados neste navegador.';return;}
  for(const url of mediaUrls.splice(0))URL.revokeObjectURL(url);
  root.replaceChildren();status.hidden=Boolean(packs.length);
  if(!packs.length){status.textContent='Nenhum alerta disponível offline. Abra Alertas enquanto estiver conectado para baixar os pacotes.';return;}
  for(const p of packs){const card=document.createElement('article');card.className='painel alerta-cartao';const text=document.createElement('div');text.className='alerta-conteudo';const h=document.createElement('h2');h.textContent=p.alerta.titulo;const desc=document.createElement('p');desc.textContent=p.alerta.descricao;const local=document.createElement('p');local.textContent='Local: '+p.alerta.local;const expiry=document.createElement('p');expiry.className='ajuda';expiry.textContent=p.manter?'Mantido neste celular':`Disponível offline até ${new Date(p.expiraEm).toLocaleString('pt-BR')}`;text.append(h,desc,local);
   if(p.alerta.animal){const a=p.alerta.animal;const profile=document.createElement('p');profile.textContent=`Ficha: ${a.nome?a.nome+' · ':''}${a.identificacao}${a.raca?' · '+a.raca:''}${a.sexo?' · '+a.sexo:''}`;text.append(profile);}
   text.append(expiry);const actions=document.createElement('div');actions.className='acoes-animal';const pin=document.createElement('button');pin.type='button';pin.className='botao-secundario';pin.textContent=p.manter?'Desafixar':'Manter offline';pin.addEventListener('click',async()=>{p.manter=!p.manter;p.expiraEm=p.manter?0:Date.now()+DAYS*86400000;await put(p);render();});const remove=document.createElement('button');remove.type='button';remove.className='botao-texto';remove.textContent='Remover';remove.addEventListener('click',async()=>{await del(p.id);render();});actions.append(pin,remove);text.append(actions);
   window.agroVigiaAddComparison?.(text,p);
   const media=document.createElement('div');media.className='alerta-foto';
   const addImage=(blob,alt)=>{if(!(blob instanceof Blob)||!blob.type.startsWith('image/'))return;const img=document.createElement('img');img.className='foto-analise';img.alt=alt;img.src=URL.createObjectURL(blob);mediaUrls.push(img.src);media.append(img);};
   addImage(p.foto,'Imagem do alerta disponível offline');
   for(const item of p.evidencias||[])addImage(item.blob,'Evidência sintética da demonstração');
   for(const ref of p.referencias||[])addImage(ref.blob,'Foto de referência do animal');
   card.append(text,media);root.append(card);
  }
 }
 document.addEventListener('DOMContentLoaded',()=>{anexarAcoes();document.getElementById('abrir-offline-alertas')?.addEventListener('click',()=>location.href='/offline_alertas.php');if(navigator.onLine)baixar();if(document.getElementById('lista-alertas-offline'))render();window.addEventListener('agrovigia-pacotes-atualizados',render);setInterval(()=>{if(document.visibilityState==='visible')baixar();},30000);});
 window.addEventListener('online',baixar);
 window.addEventListener('agrovigia-atualizar-pacotes',baixar);
 navigator.serviceWorker?.addEventListener('controllerchange',baixar);
})();
