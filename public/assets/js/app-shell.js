(()=>{
 const cow='<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M7 8 4 5 2 7l3 5v5a2 2 0 0 0 2 2h10a2 2 0 0 0 2-2v-5l3-5-2-2-3 3M7 8h10v4a5 5 0 0 1-10 0V8Zm2 10v3m6-3v3M9 11h.01M15 11h.01M10 14h4"/></svg>';
 const warning='<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M8 6h13M8 12h13M8 18h13M3 6h.01M3 12h.01M3 18h.01"/></svg>';
 const home='<svg viewBox="0 0 24 24" aria-hidden="true"><path d="m3 10 9-7 9 7v10a1 1 0 0 1-1 1h-5v-7h-6v7H4a1 1 0 0 1-1-1V10Z"/></svg>';
 const barn='<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M3 21V8l9-5 9 5v13M3 10h18M8 21v-7h8v7M6 6l-3-2m15 2 3-2"/></svg>';
 const links=[['/','Início',home],['/animais.php','Animais',cow],['/propriedade.php','Propriedade e câmeras',barn],['/ocorrencias.php','Manejo',warning]];
 const current=location.pathname;
 const shell=document.createElement('div');shell.className='app-shell';
 const top=document.createElement('header');top.className='app-topbar';
 const toggle=document.createElement('button');toggle.className='menu-toggle';toggle.type='button';toggle.setAttribute('aria-label','Abrir ou fechar menu');toggle.setAttribute('aria-expanded','true');toggle.innerHTML='<span></span><span></span><span></span>';
 const brand=document.createElement('a');brand.href='/';brand.className='app-brand';brand.innerHTML='<span class="marca-icone">A</span><strong>AgroVigia</strong>';
 const user=document.createElement('span');user.className='app-user';user.setAttribute('aria-label','Perfil');user.innerHTML='<svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="8" r="4"/><path d="M4 21a8 8 0 0 1 16 0"/></svg>';top.append(toggle,brand,user);
 const side=document.createElement('aside');side.className='app-sidebar';side.innerHTML='<a class="sidebar-brand" href="/"><span class="marca-icone">A</span><strong>AgroVigia</strong></a>';
 const nav=document.createElement('nav');nav.setAttribute('aria-label','Navegação principal');
 for(const [href,label,icon] of links){const a=document.createElement('a');a.href=href;a.className='sidebar-link'+(current===href?' ativo':'');a.innerHTML=`<span class="sidebar-icon">${icon}</span><span>${label}</span>`;nav.append(a);}
 side.append(nav);const content=document.createElement('div');content.className='app-content';
 const old=[...document.body.children];for(const node of old){if(node.tagName==='SCRIPT'&&node.src.endsWith('app-shell.js'))continue;if(node.tagName==='HEADER'&&node.classList.contains('topo'))continue;content.append(node);}
 shell.append(top,side,content);document.body.replaceChildren(shell);
 const setOpen=open=>{shell.classList.toggle('menu-fechado',!open);toggle.setAttribute('aria-expanded',String(open));try{localStorage.setItem('agrovigia-menu-aberto',String(open));}catch{}};
 let initial=true;try{initial=localStorage.getItem('agrovigia-menu-aberto')!=='false';}catch{}setOpen(initial);toggle.addEventListener('click',()=>setOpen(shell.classList.contains('menu-fechado')));
})();
