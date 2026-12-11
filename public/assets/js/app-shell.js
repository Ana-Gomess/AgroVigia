/* VisãoPecuaria — moldura do app: sidebar escura + barra superior.
   Injeta a navegação em todas as páginas e recolhe os nós do <body>
   dentro de .app-content (o <header class="topo"> antigo é descartado). */
(() => {
  const ico = (paths) => `<svg viewBox="0 0 24 24" aria-hidden="true">${paths}</svg>`;
  const folha = ico('<path d="M11 20A7 7 0 0 1 4 13c0-5 4-9 10-9 3 0 6 1 6 1s0 4-1 7c-1.5 4.5-5 8-8 8Z"/><path d="M4 21c4-6 8-10 13-12"/>');
  const icons = {
    painel: ico('<path d="M3 10.5 12 3l9 7.5V20a1 1 0 0 1-1 1h-5v-6h-6v6H4a1 1 0 0 1-1-1Z"/>'),
    vaca: ico('<path d="M8 8V5L5.5 2.5 2 6l3 5v6a2 2 0 0 0 2 2h10a2 2 0 0 0 2-2v-6l3-5-3.5-3.5L16 5v3"/><path d="M8 8h8v4a4 4 0 0 1-8 0Z"/><path d="M9 21v-3m6 3v-3M9.5 11h.01M14.5 11h.01M10 14.5h4"/>'),
    rebanho: ico('<circle cx="9" cy="8" r="3.2"/><path d="M3.5 20c.6-3 2.8-4.5 5.5-4.5S13.9 17 14.5 20"/><circle cx="17" cy="9" r="2.4"/><path d="M16 15.6c2.4.2 4 1.6 4.5 4.4"/>'),
    manejo: ico('<path d="M4 6h16M4 12h16M4 18h10"/><path d="m17 16 2 2 3.5-3.5"/>'),
    alerta: ico('<path d="M12 3 2.5 20h19Z"/><path d="M12 9.5V14M12 17h.01"/>'),
    foto: ico('<rect x="3" y="7" width="18" height="13" rx="2"/><circle cx="12" cy="13.5" r="3.5"/><path d="M8 7l1.5-2.5h5L16 7"/>'),
    identificar: ico('<circle cx="11" cy="11" r="6.5"/><path d="m20 20-3.8-3.8"/><path d="M11 8v3l2 2"/>'),
    propriedade: ico('<path d="M3 21V9l9-5 9 5v12"/><path d="M3 13h18M8 21v-6h8v6"/>'),
    camera: ico('<rect x="2.5" y="7" width="13" height="10" rx="2"/><path d="m15.5 10.5 6-3v9l-6-3"/>'),
    saude: ico('<path d="M12 20s-7-4.3-9.3-9A5.2 5.2 0 0 1 12 6a5.2 5.2 0 0 1 9.3 5C19 15.7 12 20 12 20Z"/><path d="M4 12h4l2-3 3 6 2-3h5"/>'),
    offline: ico('<path d="M5 12.5a10 10 0 0 1 14 0M8.5 15.8a5.5 5.5 0 0 1 7 0"/><path d="M12 19.5h.01"/><path d="M3 3l18 18"/>'),
  };

  // [href, rótulo, ícone, match: lista de caminhos que ativam este item]
  const grupos = [
    ['Navegação', [
      ['/', 'Painel', 'painel', ['/', '/index.php']],
      ['/animais.php', 'Animais', 'vaca', ['/animais.php', '/animal.php']],
      ['/rebanho.php', 'Rebanho', 'rebanho', ['/rebanho.php']],
      ['/ocorrencias.php', 'Manejo', 'manejo', ['/ocorrencias.php']],
      ['/alertas.php', 'Alertas', 'alerta', ['/alertas.php', '/offline_alertas.php']],
    ]],
    ['Ferramentas', [
      ['/identificacao.php', 'Identificação', 'identificar', ['/identificacao.php']],
      ['/propriedade.php', 'Propriedade e câmeras', 'propriedade', ['/propriedade.php', '/camera_simulada.php']],
      ['/camera_simulada.php', 'Câmera simulada', 'camera', ['/camera_simulada.php']],
      ['/saude_simulada.php', 'Saúde simulada', 'saude', ['/saude_simulada.php']],
    ]],
  ];

  const current = location.pathname;
  const shell = document.createElement('div');
  shell.className = 'app-shell';

  /* Sidebar */
  const side = document.createElement('aside');
  side.className = 'app-sidebar';
  side.innerHTML =
    `<a class="sidebar-brand" href="/"><span class="marca-icone">${folha}</span><strong>VisãoPecuaria</strong></a>`;

  for (const [rotulo, links] of grupos) {
    const titulo = document.createElement('p');
    titulo.className = 'sidebar-rotulo';
    titulo.textContent = rotulo;
    side.append(titulo);

    const nav = document.createElement('nav');
    nav.setAttribute('aria-label', rotulo);
    for (const [href, label, icon, matches] of links) {
      const a = document.createElement('a');
      a.href = href;
      a.title = label;
      a.setAttribute('aria-label', label);
      a.className = 'sidebar-link' + (matches.includes(current) ? ' ativo' : '');
      if (matches.includes(current)) a.setAttribute('aria-current', 'page');
      a.innerHTML = `<span class="sidebar-icon">${icons[icon]}</span><span>${label}</span>`;
      nav.append(a);
    }
    side.append(nav);
  }

  const conta = document.createElement('div');
  conta.className = 'sidebar-conta';
  conta.innerHTML = `
    <p class="sidebar-rotulo">Conta local</p>
    <a class="sidebar-conta-link" href="/configuracoes.php" aria-label="Configurações e cópia de segurança">
      <span class="conta-avatar" aria-hidden="true">${ico('<circle cx="12" cy="8" r="3.6"/><path d="M5 20a7 7 0 0 1 14 0"/>')}</span>
      <span><strong>Propriedade local</strong><small>Configurações e backup</small></span>
    </a>`;
  side.append(conta);

  /* Conteúdo + barra superior */
  const content = document.createElement('div');
  content.className = 'app-content';

  const top = document.createElement('header');
  top.className = 'app-topbar';
  const toggle = document.createElement('button');
  toggle.className = 'menu-toggle';
  toggle.type = 'button';
  toggle.setAttribute('aria-label', 'Abrir ou fechar menu');
  toggle.setAttribute('aria-expanded', 'true');
  toggle.innerHTML = '<span></span><span></span><span></span>';

  const brand = document.createElement('a');
  brand.href = '/';
  brand.className = 'app-brand';
  brand.innerHTML = `<span class="marca-icone">${folha}</span><strong>VisãoPecuaria</strong>`;

  const chip = document.createElement('span');
  chip.className = 'topbar-chip';
  chip.textContent = 'Uso local · sem login';

  const user = document.createElement('a');
  user.className = 'app-user';
  user.href = '/configuracoes.php';
  user.setAttribute('aria-label', 'Configurações');
  user.textContent = 'VP';

  top.append(toggle, brand, chip, user);
  content.append(top);

  const scrim = document.createElement('div');
  scrim.className = 'sidebar-scrim';
  scrim.setAttribute('aria-hidden', 'true');

  const old = [...document.body.children];
  for (const node of old) {
    if (node.tagName === 'SCRIPT' && node.src.endsWith('app-shell.js')) continue;
    if (node.tagName === 'HEADER' && node.classList.contains('topo')) continue;
    content.append(node);
  }

  shell.append(side, scrim, content);
  document.body.replaceChildren(shell);

  const ehMobile = () => window.matchMedia('(max-width: 900px)').matches;
  const setOpen = (open, persist = true) => {
    shell.classList.toggle('menu-fechado', !open);
    toggle.setAttribute('aria-expanded', String(open));
    if (persist) {
      try { localStorage.setItem('agrovigia-menu-aberto', String(open)); } catch {}
    }
  };

  let stored = null;
  try { stored = localStorage.getItem('agrovigia-menu-aberto'); } catch {}
  setOpen(ehMobile() ? false : stored !== 'false', false);

  toggle.addEventListener('click', () => setOpen(shell.classList.contains('menu-fechado')));
  scrim.addEventListener('click', () => setOpen(false, false));
  addEventListener('keydown', (event) => {
    if (event.key === 'Escape' && ehMobile()) setOpen(false, false);
  });
  addEventListener('resize', () => {
    if (!ehMobile() && stored !== 'false') setOpen(true, false);
  });
})();
