'use strict';

const app = document.querySelector('#app');
const dialog = document.querySelector('#dialog');
const toasts = document.querySelector('#toasts');
const supportPopup = document.createElement('dialog');
supportPopup.id = 'support-popup';
supportPopup.className = 'support-popup';
supportPopup.setAttribute('aria-labelledby', 'support-popup-title');
document.body.append(supportPopup);
const pageTitles = {home:'补办首页', apply:'提交申请', applications:'我的申请', messages:'消息通知',
  support:'在线客服', admin:'审核工作台', 'admin-support':'客服会话'};
const routes = new Set(Object.keys(pageTitles));
const isAdminPage = current => current === 'admin' || current === 'admin-support';
const marks = {
  headset:'<path d="M3 14v-2a9 9 0 1 1 18 0v2m0 3a4 4 0 0 1-4 4h-3"/><rect x="3" y="12" width="4" height="6" rx="2"/><rect x="17" y="12" width="4" height="6" rx="2"/>',
  card:'<rect x="2.5" y="5" width="19" height="14" rx="3"/><path d="M2.5 10h19m-14 5h4m3 0h1"/>',
  grid:'<rect x="3" y="3" width="7" height="7" rx="1.3"/><rect x="14" y="3" width="7" height="7" rx="1.3"/><rect x="3" y="14" width="7" height="7" rx="1.3"/><rect x="14" y="14" width="7" height="7" rx="1.3"/>',
  file:'<path d="M13 3H6a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V10zM13 3v5a2 2 0 0 0 2 2h5M8 14h8m-8 3h6"/>',
  edit:'<path d="M12 4H6a2 2 0 0 0-2 2v12a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2v-6M11 13l1-4 6-6a2.1 2.1 0 0 1 3 3l-6 6z"/>',
  bell:'<path d="M6 9a6 6 0 0 1 12 0c0 6 2 7 2 8H4c0-1 2-2 2-8m4 11a2 2 0 0 0 4 0"/>',
  shield:'<path d="m12 3 8 3v5c0 5.4-3.4 8.4-8 10-4.6-1.6-8-4.6-8-10V6z"/><path d="m9 12 2 2 4-4"/>',
  building:'<path d="M3 21h18M5 9v12m14-12v12M3 9l9-6 9 6M9 12h1m4 0h1m-6 4h1m4 0h1"/>',
  clock:'<circle cx="12" cy="12" r="8.5"/><path d="M12 7.5V12l3 2"/>',
  arrow:'<path d="M4 12h15m-6-6 6 6-6 6"/>',
  chev:'<path d="m9 6 6 6-6 6"/>',
  down:'<path d="m6 9 6 6 6-6"/>',
  back:'<path d="M20 12H5m6-6-6 6 6 6"/>',
  user:'<circle cx="12" cy="8" r="3.5"/><path d="M4.5 20v-1a5 5 0 0 1 5-5h5a5 5 0 0 1 5 5v1"/>',
  calendar:'<rect x="3" y="5" width="18" height="16" rx="2"/><path d="M8 3v4m8-4v4M3 10h18m-13 4h2m4 0h2m-8 3h2"/>',
  pin:'<path d="M19 10c0 5-7 10-7 10S5 15 5 10a7 7 0 1 1 14 0Z"/><circle cx="12" cy="10" r="2"/>',
  check:'<path d="m5 12 4.5 4.5L19 7"/>',
  checkCircle:'<circle cx="12" cy="12" r="9"/><path d="m8 12 2.5 2.5L16 9"/>',
  help:'<circle cx="12" cy="12" r="9"/><path d="M9 9a3 3 0 0 1 6 0c0 2-3 2.5-3 4m0 3h.01"/>',
  info:'<circle cx="12" cy="12" r="9"/><path d="M12 11v5m0-8h.01"/>',
  spark:'<path d="M12 2v5m0 10v5M2 12h5m10 0h5M5 5l3.5 3.5m7 7L19 19M19 5l-3.5 3.5m-7 7L5 19"/>',
  exit:'<path d="M10 4H5a2 2 0 0 0-2 2v12a2 2 0 0 0 2 2h5m-1-8h12m-4-4 4 4-4 4"/>',
  external:'<path d="M13 5h6v6m0-6-8 8m7 1v4a1 1 0 0 1-1 1H6a1 1 0 0 1-1-1V7a1 1 0 0 1 1-1h4"/>',
  close:'<path d="m6 6 12 12M18 6 6 18"/>',
  lock:'<rect x="5" y="10" width="14" height="11" rx="2"/><path d="M8 10V7a4 4 0 1 1 8 0v3m-4 4v3"/>',
  eye:'<path d="M2.5 12s3.5-6 9.5-6 9.5 6 9.5 6-3.5 6-9.5 6-9.5-6-9.5-6Z"/><circle cx="12" cy="12" r="2.5"/>',
  inbox:'<path d="m3 13 3-8h12l3 8v5a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2zM3 13h5l2 3h4l2-3h5"/>',
  list:'<rect x="5" y="5" width="14" height="16" rx="2"/><path d="M9 5V3h6v2M9 11h6m-6 4h6m-6 3h3"/>',
  search:'<circle cx="10.8" cy="10.8" r="5.8"/><path d="m15.1 15.1 4.4 4.4"/>',
  refresh:'<path d="M20 7v5h-5m5-1a8 8 0 1 0-1 6"/>',
  diamond:'<path d="m12 3 9 9-9 9-9-9zM12 8v5m0 3h.01"/>',
  heart:'<path d="M12 20S3.5 15 3.5 8.8A4.3 4.3 0 0 1 12 7a4.3 4.3 0 0 1 8.5 1.8C20.5 15 12 20 12 20Z"/>',
};
const statusLabel = {pending:'待审核', approved:'待安排取卡', rejected:'审核未通过', scheduled:'待领取', completed:'已完成', withdrawn:'已撤回', closed:'逾期关闭', overdue:'逾期未领'};
const hearts = [
  ['红心', '服务同学', '流程公开，在线申请少跑腿。', 'heart', 'red', 'apply'],
  ['仁心', '照顾难处', '找到旧卡可撤回，赶不上可申请改期。', 'calendar', 'sage', 'applications'],
  ['恒心', '跟进每单', '审核有进度，改期和办结有通知。', 'clock', 'blue', 'messages'],
  ['匠心', '领卡有据', '窗口核验交付，办结后可查回执。', 'shield', 'amber', 'applications'],
  ['创心', '听取建议', '办结后可评价，并查看后台回复。', 'spark', 'violet', 'applications'],
];
function applicationReason(a) {
  return a.phone ? (reasonLabel[a.reason] || a.reason) : a.description;
}
const reasonLabel = {lost:'饭卡遗失', damaged:'饭卡损坏', other:'其他原因'};
const dateCN = new Intl.DateTimeFormat('zh-CN', {timeZone:'Asia/Shanghai', month:'long', day:'numeric', weekday:'long'});
const localMinute = new Intl.DateTimeFormat('sv-SE', {timeZone:'Asia/Shanghai', year:'numeric', month:'2-digit', day:'2-digit', hour:'2-digit', minute:'2-digit', hourCycle:'h23'});
const demoSite = location.pathname.startsWith('/demo/');
const studentExamples = {className:'如：计算机223', name:'如：张晓雨', studentNo:'如：225609309'};
const singleApplicationRule = '同一时间只能办理一份申请。';
const initialPath = /\/admin\/?$/.test(location.pathname) ? 'admin' : 'home';
let user = null;
let demo = false;
let dashboard = {applications:[], notifications:[], unread:0};
let board = {applications:[], counts:{}};
let filters = {status:'', q:''};
let ticket = 0;
let selectedApp = null;
let toastTimer;
let lastFocused = null;

function icon(name, size = 20) {
  return `<svg class="icon" aria-hidden="true" width="${size}" height="${size}" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round">${marks[name] || ''}</svg>`;
}
function h(value) {
  return String(value ?? '').replace(/[&<>"']/g, ch => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'})[ch]);
}
function stamp(value) {
  return value ? h(String(value).replace('T', ' ').slice(0, 16)) : '—';
}
function statusMark(status) {
  return `<span class="badge ${Object.hasOwn(statusLabel, status) ? status : ''}"><i></i>${h(statusLabel[status] || '未知状态')}</span>`;
}
function currentStatus(a) { return a.overdue ? 'overdue' : a.status; }
function isActive(a) { return ['pending', 'approved', 'scheduled'].includes(a.status); }
function page() {
  const name = location.hash.slice(1);
  return routes.has(name) ? name : initialPath;
}
function route(name) {
  if (location.hash === `#${name}`) { refresh(); return; }
  location.hash = name;
}
function flash(message, error = false) {
  clearTimeout(toastTimer);
  toasts.innerHTML = `<div class="toast ${error ? 'danger' : ''}">${icon(error ? 'info' : 'checkCircle', 19)}<span>${h(message)}</span></div>`;
  toastTimer = setTimeout(() => { toasts.innerHTML = ''; }, 3900);
}
async function request(path, body) {
  const options = {headers:{Accept:'application/json'}, credentials:'same-origin'};
  if (body !== undefined) {
    options.method = 'POST';
    options.headers['Content-Type'] = 'application/json';
    options.body = JSON.stringify(body);
  }
  // Route through phpStudy's PHP entry without depending on a rewrite rule.
  const [endpoint, query = ''] = path.split('?', 2);
  const params = new URLSearchParams(query);
  params.set('route', endpoint);
  let res;
  try { res = await fetch(`${demoSite ? '/demo' : ''}/api.php?${params}`, options); }
  catch { throw new Error('无法连接服务，请检查平台是否正在运行。'); }
  let data;
  try { data = await res.json(); } catch { throw new Error('服务返回的数据无法读取，请刷新后重试。'); }
  if (!res.ok) {
    const err = new Error(data.error || '操作失败，请稍后重试。');
    err.status = res.status;
    throw err;
  }
  return data;
}
function modal(content) {
  if (!dialog.open) lastFocused = document.activeElement;
  dialog.innerHTML = content;
  if (!dialog.open) dialog.showModal();
  else (dialog.querySelector('[autofocus]') || dialog.querySelector('.modal-x'))?.focus();
}
function closeModal() { if (dialog.open) dialog.close(); }
dialog.addEventListener('close', () => { if (!dialog.open) { if (lastFocused?.isConnected) lastFocused.focus(); selectedApp = null; } });
dialog.addEventListener('click', e => { if (e.target === dialog) { const r = dialog.getBoundingClientRect(); if (e.clientX < r.left || e.clientX > r.right || e.clientY < r.top || e.clientY > r.bottom) closeModal(); } });
function modalHead(title, sub, kind = 'card') {
  return `<header class="modal-header"><span class="tile-icon sage">${icon(kind, 22)}</span><div><h2 id="dialog-title">${h(title)}</h2>${sub ? `<p>${h(sub)}</p>` : ''}</div><button type="button" class="icon-btn modal-x" data-act="close" aria-label="关闭">${icon('close', 20)}</button></header>`;
}
function accountLogin(role) {
  const admin = role === 'admin';
  const title = admin ? '管理员登录' : '学生登录';
  modal(`${modalHead(title, admin ? '进入饭卡补办管理后台' : '使用联院学号进入学生服务', 'shield')}
    <form class="modal-body stack" id="login-form" data-role="${role}">
      <label class="field"><span>${admin ? '管理员账号' : '联院学号'}</span><input name="username" autocomplete="username" maxlength="64" autocapitalize="off" required autofocus></label>
      <label class="field"><span>密码</span><div class="password"><input name="password" type="password" autocomplete="current-password" maxlength="128" required><button type="button" class="icon-btn" data-act="password" aria-label="显示密码" aria-pressed="false">${icon('eye', 18)}</button></div></label>
      <p class="form-error" role="alert" hidden></p>
      <button class="btn primary" type="submit">${title} ${icon('arrow', 17)}</button>
      ${demoSite ? `<button class="btn secondary" type="button" data-act="fill-demo">填入${admin ? '管理员' : '学生'}演示账号</button>` : ''}
      ${admin ? '' : '<button type="button" class="btn secondary" data-act="open-register">注册学生账号</button>'}
    </form>`);
}
function openRegistration() {
  const note = demoSite ? '演示环境，请填写虚构的学号和姓名。' : '使用真实联院学号注册，以便窗口核验。';
  modal(`${modalHead('学生注册', note, 'edit')}
    <form class="modal-body stack" id="register-form">
      <div class="field"><label for="register-student-no">联院学号</label><input id="register-student-no" name="student_no" autocomplete="username" minlength="4" maxlength="32" pattern="[A-Za-z0-9]{4,32}" autocapitalize="off" spellcheck="false" placeholder="${studentExamples.studentNo}" aria-describedby="student-no-format" required autofocus><small id="student-no-format">仅限 4 至 32 位英文字母或数字。</small></div>
      <label class="field"><span>姓名</span><input name="name" autocomplete="name" maxlength="120" placeholder="${studentExamples.name}" required></label>
      <label class="field"><span>班级</span><input name="class_name" maxlength="100" placeholder="${studentExamples.className}" required></label>
      <label class="field"><span>设置密码</span><input name="password" type="password" autocomplete="new-password" minlength="8" maxlength="128" placeholder="至少 8 个字符" required></label>
      <label class="field"><span>确认密码</span><input name="confirm_password" type="password" autocomplete="new-password" minlength="8" maxlength="128" required></label>
      <p class="form-error" role="alert" hidden></p>
      <div class="operation-actions"><button type="button" class="btn secondary" data-act="open-student-login">已有账号，去登录</button><button class="btn primary" type="submit">注册并登录 ${icon('arrow', 16)}</button></div>
    </form>`);
}
function navItem(name, text, glyph, active, count = 0) {
  return `<a class="nav-item ${active ? 'active' : ''}" href="#${name}" ${active ? 'aria-current="page"' : ''}>${icon(glyph, 20)}<span>${text}</span>${count ? `<b class="nav-badge">${count > 99 ? '99+' : count}</b>` : ''}</a>`;
}
function layout(content, current) {
  const inAdmin = isAdminPage(current);
  const who = user ? `${h(user.name)}` : '';
  const title = pageTitles[current];
  const showSupportEntry = !inAdmin && current !== 'support';
  return `<div class="shell${inAdmin ? ' is-admin' : ''}${showSupportEntry ? ' has-support-entry' : ''}">
    <aside class="sidebar" aria-label="站点导航">
      <a class="brand" href="#${inAdmin && user?.role === 'admin' ? 'admin' : 'home'}"><img src="/school-logo.png" alt="校徽" class="brand-logo" width="40" height="40"><span><strong>饭卡通</strong><small>${inAdmin ? '饭卡补办管理后台' : '校园饭卡补办平台'}</small></span></a>
      <div class="sidebar-main"><p class="side-label">${inAdmin ? '管理工具' : '服务导航'}</p>
      <nav class="nav-items" aria-label="${inAdmin ? '管理工具' : '学生服务'}">${inAdmin ? [
        navItem('admin', '审核工作台', 'grid', current==='admin'),
        navItem('admin-support', '客服会话', 'inbox', current==='admin-support')
      ].join('') : [navItem('home','补办首页','grid',current==='home'),navItem('apply','提交申请','edit',current==='apply'),navItem('applications','我的申请','file',current==='applications'),navItem('messages','消息通知','bell',current==='messages',dashboard.unread)].join('')}</nav></div>
      <div class="sidebar-bottom"><a class="admin-link" href="#${inAdmin ? 'home' : 'admin'}">${icon(inAdmin ? 'back' : 'shield', 18)}<span>${inAdmin ? '返回学生端' : '管理后台'}</span>${icon('chev',14)}</a></div>
    </aside>
    <div class="workspace">
      <header class="topbar"><a class="mobile-switch" href="#${inAdmin ? 'home' : 'admin'}" aria-label="${inAdmin ? '返回学生端' : '管理后台'}">${icon(inAdmin ? 'back' : 'shield', 17)}<span>${inAdmin ? '学生端' : '后台'}</span></a><div class="breadcrumb"><strong>${current === 'home' ? '校园饭卡' : title}</strong></div><div class="top-actions">
        ${demo ? '<span class="demo-pill"><i></i>演示环境</span>' : ''}
        ${user ? `${user.role === 'student' ? `<a class="icon-btn top-bell" href="#messages" aria-label="消息通知${dashboard.unread ? `，${dashboard.unread} 条未读` : ''}">${icon('bell', 20)}${dashboard.unread ? '<i></i>' : ''}</a>` : ''}<span class="divider"></span><div class="account"><div class="avatar">${h(user.name?.slice(0,1) || '用')}</div><div class="account-label"><strong>${who}</strong><small>${user.role === 'admin' ? '系统管理员' : '学生账号'}</small></div></div><button type="button" class="icon-btn logout" data-act="logout" aria-label="退出登录" title="退出登录">${icon('exit', 19)}</button>` : inAdmin ? `<button type="button" class="btn login-btn" data-act="open-login">${icon('shield',17)}<span>管理员登录</span></button>` : '<button type="button" class="btn login-btn" data-act="open-student-login">学生登录</button>'}
      </div></header>
      <main class="content" id="main-content" tabindex="-1">${content}
        <footer class="footer"><span>校园饭卡在线补办平台</span><span>${demo ? '毕业设计演示 · 请勿填写真实个人信息' : '校园一卡通 · 补办服务'}</span></footer>
      </main>
    </div>
    ${showSupportEntry ? `<button type="button" class="support-fab" data-act="support-toggle" aria-haspopup="dialog" aria-controls="support-popup" aria-expanded="${supportPopup.open}"><span class="tile-icon">${icon('headset',16)}</span><span>联系客服</span></button>` : ''}
  </div>`;
}
function heading(kicker, title, description, action = '') {
  return `<div class="page-heading"><div><span class="eyebrow">${h(kicker)}</span><h1>${h(title)}</h1><p>${h(description)}</p></div>${action}</div>`;
}
function empty(glyph, title, text, action = '') {
  return `<div class="empty"><span class="tile-icon sage">${icon(glyph, 24)}</span><h3>${h(title)}</h3><p>${h(text)}</p>${action}</div>`;
}
function studentLoginPrompt() {
  return `<section class="panel">${empty('shield','请先登录学生账号','登录后可提交补办申请、查询进度和查看通知。',
    '<div class="operation-actions"><button type="button" class="btn primary" data-act="open-student-login">学生登录</button><button type="button" class="btn secondary" data-act="open-register">注册学生账号</button></div>')}</section>`;
}
function adminLoginPrompt() {
  return `<section class="panel">${empty('shield', '请先登录管理后台', '仅授权管理员可查看和处理补办申请。',
    `<div class="operation-actions"><button class="btn primary" type="button" data-act="open-login">管理员登录 ${icon('arrow', 16)}</button>${demoSite ? '' : '<a class="btn secondary" href="/demo/admin/">体验管理员演示</a>'}</div>`)}</section>`;
}
function themePanel() {
  return `<section class="panel hearts-panel" aria-labelledby="hearts-title">
    <div class="section-head"><div><h2 id="hearts-title">服务理念</h2><p>将「五心」育人理念融入补办服务细节</p></div><a class="theme-source" rel="noopener noreferrer" target="_blank" href="https://js.ifeng.com/c/8wDitETE6n4">了解更多 ${icon('external',12)}</a></div>
    <ul class="heart-grid">${hearts.map(([title,focus,description,glyph,tone,dest])=>`<li><a class="heart-entry" href="#${dest}"><div><h3>${title}<small>${focus}</small></h3><p>${description}</p></div></a></li>`).join('')}</ul>
  </section>`;
}
function home() {
  const active = user?.role === 'student' ? dashboard.applications.find(isActive) : null;
  const flow = [
    ['01','edit','线上提交','学生登录后，核对账号资料并填写补办理由。','sage'],
    ['02','shield','后台审核','收到审核结果；未通过时可查看原因。','blue'],
    ['03','calendar','安排取卡','查阅时间和地点；赶不上可申请改期。','amber'],
    ['04','checkCircle','窗口领卡','现场核验交付后，可查回执并评价。','sage'],
  ];
  return `<div class="home-intro"><div><h1>${user?.role === 'student' ? `你好，${h(user.name)}` : '饭卡补办服务'}</h1><p>线上提交和审核，按通知到窗口领卡。</p></div><span class="date-tag">${h(dateCN.format(new Date()))}</span></div>
    <section class="panel hero" aria-labelledby="hero-title"><div class="hero-copy"><div class="hero-tag"><img src="/school-logo.png" alt="" class="hero-emblem" width="22" height="22"> 张家港分院 · 饭卡补办</div><h2 id="hero-title">在线补办饭卡</h2><p>用联院学号注册并登录后，即可申请补办、查看进度。</p><a href="#${active ? 'applications' : 'apply'}" class="btn primary hero-btn">${active ? '查看我的补办进度' : '开始补办申请'} ${icon('chev',16)}</a></div><img src="/card-art.svg?v=blue1" alt="" class="hero-art" width="384" height="224" fetchpriority="high"></section>
    ${active ? `<section class="panel active-strip"><span class="tile-icon ${active.overdue ? 'amber' : 'sage'}">${icon(active.status==='scheduled'?'calendar':'list',21)}</span><div><strong>${active.overdue ? '已错过取卡时间' : active.status==='scheduled' ? '取卡时间已安排' : '你有一份申请正在办理'}</strong><p>${active.overdue ? '仍需补办，可打开申请详情申请改期。' : active.status==='scheduled' ? `${stamp(active.pickup_at)} · ${h(active.pickup_location)}` : `申请编号 ${h(active.number)} · ${h(statusLabel[active.status])}`}</p></div><button class="btn secondary" data-act="detail" data-id="${h(active.id)}" type="button">查看详情 ${icon('chev',16)}</button></section>` : ''}
    <div class="home-grid"><section class="panel flow-panel" aria-labelledby="flow-title"><div class="section-head"><h2 id="flow-title">补办流程</h2><span class="section-meta">4 个步骤</span></div><ol class="flow-grid">${flow.map(([num,glyph,title,text,tone])=>`<li class="flow-step"><span class="tile-icon ${tone}">${icon(glyph,20)}</span><div><h3>${title}</h3><p>${text}</p></div><span class="step-num">${num}</span></li>`).join('')}</ol></section>
    <div class="home-aside"><section class="panel shortcut-panel" aria-labelledby="shortcuts-title"><div class="section-head"><h2 id="shortcuts-title">服务入口</h2></div><a class="shortcut" href="#applications"><span class="tile-icon blue">${icon('file',18)}</span><span>查询补办进度</span>${icon('chev',15)}</a><a class="shortcut" href="#messages"><span class="tile-icon sage">${icon('bell',18)}</span><span>消息通知</span>${user?.role === 'student' && dashboard.unread ? `<b class="unread-counter">${dashboard.unread > 99 ? '99+' : dashboard.unread}</b>` : ''}${icon('chev',15)}</a>${demoSite ? '' : `<a class="shortcut" href="/demo/"><span class="tile-icon blue">${icon('grid',18)}</span><span>体验演示</span>${icon('chev',15)}</a>`}</section>
    <section class="tips-panel" aria-labelledby="tips-title"><h2 id="tips-title">办理须知</h2><p>${singleApplicationRule}取卡时间和地点以站内通知为准，领卡时请出示学生证等有效证件。</p></section></div></div>
    ${themePanel()}`;
}
function applyView() {
  const student = user?.role === 'student' ? user : null;
  const intro = heading('REPLACEMENT REQUEST', '申请补办饭卡', '登录后核对账号资料，填写补办理由即可提交。');
  if (!student) return intro + studentLoginPrompt();
  return intro + `<div class="apply-grid"><section class="panel form-panel"><form id="apply-form">
    <div class="form-block stack">
      <label class="field"><span>班级</span><input readonly value="${h(student.class_name)}" placeholder="${studentExamples.className}"></label>
      <label class="field"><span>姓名</span><input readonly value="${h(student.name)}" placeholder="${studentExamples.name}"></label>
      <label class="field"><span>联院学号</span><input readonly value="${h(student.username)}" placeholder="${studentExamples.studentNo}"></label>
      <div class="field"><label for="apply-description">补办理由</label><textarea id="apply-description" name="description" rows="4" data-character-limit="500" aria-describedby="apply-description-count" placeholder="例如：饭卡在食堂遗失，需要补办。" required></textarea><small class="character-count" id="apply-description-count">0 / 500</small></div>
      <p class="form-error" role="alert" hidden></p></div>
      <div class="form-footer"><a class="btn secondary" href="#home">返回首页</a><button class="btn primary" type="submit">提交申请 ${icon('arrow',17)}</button></div>
    </form></section><aside class="panel apply-help"><span class="tile-icon sage">${icon('info',22)}</span><h2>如何查看进度？</h2><p>提交后在「我的申请」查看审核结果、取卡安排或申请改期。</p><a href="#applications" class="text-link">我的申请 ${icon('arrow',16)}</a><p class="apply-rule">${singleApplicationRule}</p></aside></div>`;
}
function legacyClaimForm() {
  return `<details class="receipt-switch"><summary>用旧查询码关联以前的申请</summary>
    <form id="claim-form" class="form-block stack">
      <label class="field"><span>旧查询码</span><input name="code" type="text" required minlength="32" maxlength="32" pattern="[0-9a-fA-F]{32}" autocomplete="off" autocapitalize="off" spellcheck="false" placeholder="输入旧申请的 32 位查询码"></label>
      <p class="form-error" role="alert" hidden></p>
      <div><button class="btn primary" type="submit">关联旧申请</button></div>
    </form></details>`;
}
function applicationsView() {
  const top = heading('MY APPLICATIONS','我的申请','查看本账号的历次补办记录、审核进度与取卡安排。', user?.role==='student' ? `<a class="btn primary" href="#apply">${icon('edit',18)} 提交申请</a>` : '');
  if (user?.role !== 'student') return top + studentLoginPrompt();
  const claim = legacyClaimForm();
  if (!dashboard.applications.length) return top + claim + `<section class="panel">${empty('file','还没有补办记录','提交后，可在此查看审核与取卡进度。','<a href="#apply" class="btn primary">开始补办</a>')}</section>`;
  return top + claim + `<section class="applications-list" aria-label="补办记录">${dashboard.applications.map(a=>`<article class="panel application-card"><div class="application-main"><span class="tile-icon sage">${icon('card',23)}</span><div><h2>${h(a.phone ? (reasonLabel[a.reason] || '饭卡补办') : '饭卡补办')}</h2><p class="mono">${h(a.number)}</p></div>${statusMark(currentStatus(a))}</div><div class="application-other"><div><small>提交时间</small><strong>${stamp(a.created_at)}</strong></div>${a.pickup_at ? `<div><small>取卡时间</small><strong>${stamp(a.pickup_at)}</strong></div>` : ''}<button class="btn secondary" type="button" data-act="detail" data-id="${h(a.id)}">查看详情 ${icon('chev',16)}</button></div></article>`).join('')}</section>`;
}
function messagesView() {
  const top = heading('NOTIFICATIONS','消息通知', user?.role === 'student' ? (dashboard.unread ? `有 ${dashboard.unread} 条未读消息。审核结果、预约和改期会在这里通知。` : '审核结果、取卡安排和改期消息都会发送到这里。') : '接收审核结果、取卡安排和改期消息。', user?.role === 'student' ? `<button type="button" class="btn secondary" data-act="read-all" ${dashboard.unread ? '' : 'disabled'}>${icon('check',18)} 全部标为已读</button>` : '');
  if (user?.role !== 'student') return top + studentLoginPrompt();
  return top + `<section class="panel messages-panel" aria-label="通知列表">${dashboard.notifications.length ? dashboard.notifications.map(n=>`<article class="message-row ${n.read_at ? '' : 'unread'}"><span class="tile-icon ${n.read_at ? 'muted' : 'sage'}">${icon('bell',20)}</span><div class="message-copy"><h2>${h(n.title)}${n.read_at ? '' : '<span class="sr-only">（未读）</span>'}</h2><p>${h(n.body)}</p></div><div class="message-meta"><time datetime="${h(n.created_at)}" title="${stamp(n.created_at)}">${n.created_at ? stamp(n.created_at).slice(5) : '—'}</time>${n.application_id ? `<button type="button" class="btn secondary small message-action" data-act="detail" data-id="${h(n.application_id)}" data-message="${h(n.id)}"><span>查看申请</span>${icon('chev',15)}</button>` : n.read_at ? '' : `<button type="button" class="btn secondary small message-action" data-act="read-one" data-id="${h(n.id)}"><span>标为已读</span>${icon('chev',15)}</button>`}</div></article>`).join('') : empty('inbox','暂无消息','有新的办理结果时，消息会出现在这里。')}</section>`;
}
const support = {selected:null, inboxPage:1, reading:false, generation:0};

function supportComposer(label, placeholder, compact) {
  const id = compact ? 'support-popup-send' : 'support-send';
  return `<form id="${id}" class="support-compose">
    <div class="field"><label for="${id}-body">${label}</label><textarea id="${id}-body" name="body" rows="2" data-character-limit="1000" aria-describedby="${id}-count" placeholder="${placeholder}" required disabled></textarea><small class="character-count" id="${id}-count">0 / 1000</small></div>
    <p class="form-error" role="alert" hidden></p>
    <div class="support-actions"><span>请勿发送身份证号、密码或完整查询码。</span>
      <button type="submit" class="btn primary" disabled>发送${icon('arrow',16)}</button></div>
  </form>`;
}
function supportThread(admin, compact = false) {
  const heading = `<h2 class="support-thread-title"${compact ? ' id="support-popup-title"' : ''}>${admin ? '访客会话' : '饭卡补办客服'}</h2>`;
  const actions = compact
    ? `<div class="support-popup-actions"><button type="button" class="icon-btn" data-act="support-refresh" title="刷新" aria-label="刷新聊天记录">${icon('refresh',17)}</button><button type="button" class="icon-btn" data-act="support-close" aria-label="关闭客服窗口" autofocus>${icon('close',19)}</button></div>`
    : '<button type="button" class="btn secondary small" data-act="support-refresh">刷新</button>';
  return `<section class="panel support-thread" aria-label="客服对话">
    <div class="support-thread-head">${compact ? `<span class="tile-icon">${icon('headset',18)}</span>` : ''}<div class="support-heading">${heading}${admin ? '' : '<p class="support-mode" role="status" hidden></p>'}</div>${actions}</div>
    <p class="support-state" role="status">正在连接…</p>
    <div class="support-history" role="log" aria-label="聊天记录"></div>
    ${admin ? '' : '<div class="support-tools" hidden><div class="support-quick" aria-label="常见问题"></div><button type="button" class="btn secondary small support-handoff" data-act="support-transfer">转人工</button></div>'}
    ${supportComposer(admin ? '回复内容' : '咨询内容', admin ? '输入要发送给访客的回复' : compact ? '输入关于饭卡补办的问题' : '例如：安排的取卡时间和课程冲突，怎么改期？', compact)}
  </section>`;
}
function activeSupportThread(current = page()) {
  if (current === 'support' || current === 'admin-support') return app.querySelector('.support-thread');
  return supportPopup.open && !isAdminPage(current) ? supportPopup.querySelector('.support-thread') : null;
}
function fitSupportPopup() {
  if (!supportPopup.open || !window.visualViewport) return;
  const viewport = window.visualViewport;
  const covered = Math.max(0, document.documentElement.clientHeight - viewport.height - viewport.offsetTop);
  supportPopup.style.setProperty('--support-visible-height', `${viewport.height}px`);
  supportPopup.style.setProperty('--support-keyboard-gap', `${covered}px`);
  supportPopup.classList.toggle('keyboard-visible', covered > 120);
}
function closeSupportPopup(restoreFocus = true) {
  if (!supportPopup.open) return;
  supportPopup.close();
  resetSupportRead();
  const trigger = app.querySelector('[data-act="support-toggle"]');
  trigger?.setAttribute('aria-expanded','false');
  if (restoreFocus) trigger?.focus({preventScroll:true});
}
function openSupportPopup(trigger) {
  if (!supportPopup.firstElementChild) supportPopup.innerHTML = supportThread(false, true);
  supportPopup.show();
  trigger.setAttribute('aria-expanded','true');
  fitSupportPopup();
  resetSupportRead();
  loadSupport();
}
function supportView() {
  return heading('学生服务','在线客服','常见问题由机器人先回答，复杂问题可以转人工。使用同一浏览器回来即可继续查看回复。') + supportThread(false);
}
function adminSupportView() {
  const top = heading('管理后台','客服会话','学生留言会出现在这里，待回复的会话排在前面。');
  if (user?.role !== 'admin') return top + adminLoginPrompt();
  return top + `<div class="support-desk">
    <section class="panel support-inbox" aria-label="会话列表">
      <div class="support-thread-head"><h2>访客会话</h2></div>
      <div id="support-inbox-list"></div>
      <div class="support-pages"><button type="button" class="btn secondary small" data-act="support-page" data-id="-1" disabled>上一页</button>
        <span id="support-page-number">第 1 页</span>
        <button type="button" class="btn secondary small" data-act="support-page" data-id="1" disabled>下一页</button></div>
    </section>${supportThread(true)}</div>`;
}

function updateSupportMode(root, data) {
  const mode = root.querySelector('.support-mode');
  const labels = {bot:'机器人客服', waiting:'已转人工，等待回复', human:'人工客服'};
  const label = labels[data.mode] || '人工客服';
  if (mode.textContent !== label) mode.textContent = label;
  mode.hidden = false;
  const tools = root.querySelector('.support-tools');
  tools.hidden = data.mode !== 'bot';
  if (tools.hidden) return;
  const quick = tools.querySelector('.support-quick');
  const questions = (data.questions || []).map(question =>
    `<button type="button" class="support-chip" data-act="support-question" data-question="${h(question)}">${h(question)}</button>`).join('');
  if (quick.dataset.questions !== questions) {
    quick.innerHTML = questions;
    quick.dataset.questions = questions;
  }
}
function drawSupportHistory(root, data, admin) {
  if (!admin) updateSupportMode(root, data);
  const log = root.querySelector('.support-history');
  const records = data.messages;
  const key = `${admin ? support.selected : 'visitor'}:${records.at(-1)?.id ?? ''}`;
  if (log.dataset.key === key) return;
  const moved = log.dataset.chat !== String(support.selected);
  const atBottom = log.scrollHeight - log.scrollTop - log.clientHeight < 60;
  const position = log.scrollTop;
  log.dataset.key = key;
  log.dataset.chat = String(support.selected);
  const earlier = data.has_older ? '<p class="support-empty">当前显示最近 100 条消息。</p>' : '';
  log.innerHTML = records.length ? earlier + records.map(record => {
    const staff = record.sender === 'staff';
    const bot = record.sender === 'bot';
    const mine = admin ? staff : !staff && !bot;
    const sender = bot ? '机器人' : staff ? '客服' : admin ? '访客' : '我';
    return `<article class="chat-message${mine ? ' mine' : ''}${bot ? ' bot' : ''}"><div><strong>${sender}</strong><time datetime="${h(record.created_at.replace(' ', 'T'))}">${stamp(record.created_at)}</time></div><p>${h(record.body)}</p></article>`;
  }).join('') : root.closest('.support-popup')
    ? '<p class="support-welcome">你好，我可以回答补办、查进度和改期等常见问题。需要进一步帮助时，可以点「转人工」。</p>'
    : `<p class="support-empty">${admin ? '请从列表选择一条会话。' : '可以先选一个常见问题，也可以直接输入你的问题。'}</p>`;
  log.scrollTop = moved || atBottom ? log.scrollHeight : position;
}

async function loadSupport() {
  const current = page();
  const admin = current === 'admin-support';
  const root = activeSupportThread(current);
  if (!root || (admin && user?.role !== 'admin')) return;
  if (support.reading) return;
  support.reading = true;
  const generation = support.generation;
  const active = () => activeSupportThread() === root && support.generation === generation;
  const state = root.querySelector('.support-state');
  const form = root.querySelector('.support-compose');
  try {
    if (admin) {
      const {conversations, has_next} = await request(`/api/admin/support?page=${support.inboxPage}`);
      if (!active()) return;
      const list = document.querySelector('#support-inbox-list');
      const content = conversations.map(chat => `<button type="button" class="support-chat-list-item" data-act="support-select" data-id="${h(chat.id)}" aria-pressed="${String(chat.id) === support.selected}"><span><strong>访客 ${h(chat.id)}</strong><small>${Number(chat.awaiting_reply) ? '待回复' : '已回复'}</small></span><p>${h(chat.preview)}</p><time>${stamp(chat.updated_at)}</time></button>`).join('') || '<p class="support-empty">暂无访客留言。</p>';
      // Avoid resetting keyboard focus and scroll when polling returns the same list.
      if (list.dataset.rendered !== content) { list.innerHTML = content; list.dataset.rendered = content; }
      document.querySelector('#support-page-number').textContent = `第 ${support.inboxPage} 页`;
      document.querySelector('[data-act="support-page"][data-id="-1"]').disabled = support.inboxPage <= 1;
      document.querySelector('[data-act="support-page"][data-id="1"]').disabled = !has_next;
    }
    const data = admin && !support.selected ? {messages:[],has_older:false}
      : await request(admin ? `/api/admin/support/${support.selected}` : '/api/support');
    if (!active()) return;
    drawSupportHistory(root, data, admin);
    root.querySelector('.support-thread-title').textContent = admin && support.selected ? `访客 ${support.selected}` : admin ? '会话详情' : '饭卡补办客服';
    if (state.textContent) state.textContent = '';
    if (!submitting) {
      form.elements.body.disabled = admin && !support.selected;
      form.querySelector('[type=submit]').disabled = admin && !support.selected;
    }
  } catch (err) {
    if (!active()) return;
    if (admin && [401,403].includes(err.status)) {
      support.selected = null;
      user = null;
      render(current);
      flash('请重新登录管理后台。', true);
    } else state.textContent = err.message;
  } finally {
    if (support.generation === generation) support.reading = false;
  }
}

function resetSupportRead() {
  support.generation++;
  support.reading = false;
}

function adminTask(a) {
  if (a.reschedule?.status === 'pending') return '处理改期';
  if (a.overdue) return '处理逾期';
  if (a.feedback && !a.feedback.replied_at) return '查看评价';
  return ({pending:'去审核', approved:'安排取卡', scheduled:'处理领取'}[a.status] || '查看详情');
}
function adminView() {
  const top = heading('CARD SERVICE ADMIN','饭卡补办工作台','审核申请、安排取卡，并跟进改期、逾期和学生反馈。', user?.role === 'admin' ? '<button class="btn secondary" type="button" data-act="refresh">'+icon('refresh',18)+' 刷新列表</button>' : '');
  if (user?.role !== 'admin') return top + adminLoginPrompt();
  const tiles = [['pending','待审核','clock','amber'],['reschedule_pending','待处理改期','calendar','blue'],['overdue','逾期未领','diamond','red'],['feedback_pending','待回复评价','heart','violet']];
  const choices = [['','全部'],['pending','待审核'],['approved','待安排'],['scheduled','待领取'],['reschedule_pending','待处理改期'],['overdue','逾期未领'],['completed','已完成'],['feedback_pending','待回复评价'],['rejected','未通过'],['withdrawn','已撤回'],['closed','逾期关闭']];
  return top + `<section class="stats" aria-label="申请统计">${tiles.map(([id,label,glyph,tone])=>`<button class="panel stat" type="button" data-act="filter" data-status="${id==='all'?'':id}"><span class="tile-icon ${tone}">${icon(glyph,22)}</span><span><small>${label}</small><strong>${h(board.counts[id] ?? 0)}</strong></span>${icon('chev',17)}</button>`).join('')}</section><section class="panel admin-panel" aria-labelledby="admin-list-title"><div class="admin-toolbar"><div><h2 id="admin-list-title">补办申请列表</h2><p>按状态筛选，或搜索学生信息与申请编号。</p></div><form id="search-form" class="search-form" role="search"><label class="search-field">${icon('search',18)}<input aria-label="搜索学号、姓名或申请编号" name="q" type="search" maxlength="80" value="${h(filters.q)}" placeholder="学号、姓名或申请编号"></label><button type="submit" class="btn secondary">搜索</button>${filters.q ? '<button type="button" class="btn secondary" data-act="clear-search">清除</button>' : ''}</form></div><div class="filter-row" aria-label="按状态筛选">${choices.map(([v,t])=>`<button type="button" class="filter ${v===filters.status?'selected':''}" aria-pressed="${v===filters.status}" data-act="filter" data-status="${v}">${t} <span>${h(board.counts[v || 'all'] ?? 0)}</span></button>`).join('')}</div>
    ${board.applications.length ? `<div class="table-wrap"><table><thead><tr><th>申请编号</th><th>学生</th><th>补办理由</th><th>提交时间</th><th>状态</th><th>操作</th></tr></thead><tbody>${board.applications.map(a=>`<tr><td class="mono">${h(a.number)}</td><td><strong>${h(a.student_name)}</strong><small class="mono">${h(a.student_no)}</small><small>${h(a.class_name)}</small></td><td class="reason-cell">${h(applicationReason(a))}</td><td class="mono">${stamp(a.created_at)}</td><td>${statusMark(currentStatus(a))}</td><td><button class="text-link" type="button" data-act="detail" data-id="${h(a.id)}">${adminTask(a)} ${icon('chev',16)}</button></td></tr>`).join('')}</tbody></table></div>` : empty('search','没有符合条件的申请','请更换筛选条件或搜索关键词。')}
    <div class="table-footer">当前显示 ${board.applications.length} 条申请</div></section>`;
}
function serviceForm(a, op, summary, label, action, {help = '', optional = false, danger = false} = {}) {
  return `<details class="service-action"><summary>${h(summary)} ${icon('down',16)}</summary><form class="stack service-form" data-id="${h(a.id)}" data-operation="${op}">
    ${help ? `<p class="action-hint">${h(help)}</p>` : ''}
    <label class="field"><span>${h(label)}${optional ? ' <small>选填</small>' : ''}</span><textarea name="note" rows="2" maxlength="500" ${optional ? '' : 'required'}></textarea></label>
    <p class="form-error" role="alert" hidden></p><div class="operation-actions"><button class="btn ${danger ? 'caution' : 'primary'}" type="submit">${h(action)}</button></div>
    </form></details>`;
}
function rescheduleView(a) {
  const r = a.reschedule;
  if (!r) return '';
  const labels = {pending:'等待管理员处理', accepted:'已安排新时间', declined:'未同意改期', cancelled:'随申请办结关闭'};
  return `<section class="service-card"><div class="service-head"><h3>改期申请</h3><span class="badge ${r.status==='pending'?'pending':r.status==='declined'?'rejected':'completed'}">${h(labels[r.status] || r.status)}</span></div><p>${h(r.note)}</p>${r.response ? `<p><strong>后台答复：</strong>${h(r.response)}</p>` : ''}<small>申请于 ${stamp(r.created_at)}</small></section>`;
}
function receiptView(a) {
  const r = a.receipt;
  if (!r) return '';
  return `<section class="receipt-card"><div class="receipt-top"><span class="tile-icon sage">${icon('checkCircle',22)}</span><div><span class="receipt-theme">电子凭证</span><h3>领取回执</h3></div><span class="badge completed"><i></i>已领卡</span></div><dl><div><dt>回执编号</dt><dd class="mono">${h(r.number)}</dd></div><div><dt>领取时间</dt><dd>${stamp(r.collected_at)} · 北京时间</dd></div><div><dt>领取窗口</dt><dd>${h(r.location)}</dd></div></dl></section>`;
}
function feedbackView(a) {
  if (a.status !== 'completed') return '';
  const f = a.feedback;
  if (f) return `<section class="service-card feedback-card"><div class="service-head"><h3>服务评价</h3><span class="badge completed">${h(f.rating)} / 5 分</span></div>${f.comment ? `<p>${h(f.comment)}</p>` : ''}<small>评价于 ${stamp(f.created_at)}</small>${f.replied_at ? `<p class="service-reply"><strong>后台回复：</strong>${h(f.reply)}</p>` : user?.role === 'admin' ? serviceForm(a,'respond-feedback','回复学生评价','回复内容','发送回复') : '<p class="action-hint">管理员回复后，平台会发送站内通知。</p>'}</section>`;
  if (user?.role !== 'student') return '';
  return `<details class="service-action"><summary>评价本次服务 <span class="optional-label">选填</span> ${icon('down',16)}</summary><form class="stack service-form" data-id="${h(a.id)}" data-operation="feedback">
    <fieldset><legend>本次办理满意度</legend><div class="ratings">${[1,2,3,4,5].map(n=>`<label class="reason-option"><input type="radio" name="rating" value="${n}" ${n===1?'required':''}><span>${n} 分</span></label>`).join('')}</div></fieldset>
    <label class="field"><span>意见与建议 <small>选填</small></span><textarea name="comment" rows="2" maxlength="500" placeholder="哪些地方做得好，还有什么可以改进？"></textarea></label>
    <p class="form-error" role="alert" hidden></p><div class="operation-actions"><button class="btn primary" type="submit">提交评价</button></div></form></details>`;
}
function studentControls(a) {
  if (user?.role !== 'student') return '';
  if (a.status === 'pending') return serviceForm(a,'withdraw','找回旧卡？撤回申请','撤回说明','确认撤回',{help:'仅待审核时可撤回。撤回后原申请将保留为历史记录，需要时可重新申请。',optional:true,danger:true});
  if (a.status === 'scheduled' && a.reschedule?.status !== 'pending') return serviceForm(a,'request-reschedule','申请改期','改期原因和方便的时间','提交改期申请',{help:'新时间以后台通知为准，提交后无需重新申请补办。'});
  return '';
}
function controls(a) {
  if (user?.role !== 'admin') return '';
  if (a.status === 'pending') return `<section class="operation stack"><h3>审核申请</h3><form id="review-form" class="stack" data-id="${h(a.id)}"><label class="field"><span>审核说明 <small>审核未通过时必填</small></span><textarea name="note" rows="2" maxlength="500" placeholder="说明审核结果或需要补充的信息。"></textarea></label><p role="alert" class="form-error" hidden></p><div class="operation-actions"><button class="btn caution" name="decision" value="reject" type="submit">审核不通过</button><button class="btn primary" name="decision" value="approve" type="submit">${icon('check',17)} 审核通过</button></div></form></section>`;
  if (a.status === 'approved' || a.status === 'scheduled') {
    const now = localMinute.format(new Date(Date.now()+60000)).replace(' ','T');
    const scheduled = a.status === 'scheduled';
    const pending = a.reschedule?.status === 'pending';
    return `<section class="operation stack"><h3>${pending ? '为学生安排新的取卡时间' : scheduled ? '调整取卡安排' : '安排线下取卡'}</h3>${pending ? '<p class="action-hint">保存新安排即同意改期；也可在下方说明原因，不同意改期。</p>' : ''}<form id="schedule-form" class="stack" data-id="${h(a.id)}"><div class="schedule-grid"><label class="field"><span>取卡时间 <small>北京时间</small></span><input name="pickup_at" type="datetime-local" min="${h(now)}" value="${h(!a.overdue && !pending ? a.pickup_at?.slice(0,16) || '' : '')}" required></label><label class="field"><span>取卡地点</span><input name="pickup_location" maxlength="120" value="${h(a.pickup_location || '')}" placeholder="如：学生活动中心一楼 · 一卡通服务窗口" required></label></div><label class="field"><span>取卡备注 <small>选填</small></span><textarea name="pickup_note" rows="2" maxlength="500" placeholder="如：请携带学生证。">${h(a.pickup_note)}</textarea></label><p role="alert" class="form-error" hidden></p><div class="operation-actions">${scheduled && !pending ? '<button type="button" class="btn secondary" data-act="confirm-complete">确认学生已领卡</button>' : ''}<button type="submit" class="btn primary">${icon('bell',17)} ${pending ? '同意改期并通知' : scheduled ? '改期并通知' : '预约并通知'}</button></div></form></section>${pending ? serviceForm(a,'decline-reschedule','不同意改期','拒绝原因','确认不同意',{help:'原取卡安排保持不变，学生会收到说明。',danger:true}) : ''}${a.overdue ? serviceForm(a,'close','关闭逾期申请','关闭原因','关闭并通知',{help:'仅在确认学生未领卡且不再继续办理时关闭。关闭后学生可重新申请。',danger:true}) : ''}`;
  }
  return '';
}
function detailView(a) {
  selectedApp = a;
  const events = Array.isArray(a.events) ? a.events : [];
  modal(`${modalHead('补办申请详情', a.number, 'list')}<div class="modal-body detail-body"><div class="detail-state">${statusMark(currentStatus(a))}<span>提交于 ${stamp(a.created_at)}</span></div><dl class="details-grid"><div><dt>学生姓名</dt><dd>${h(a.student_name)}</dd></div><div><dt>联院学号</dt><dd class="mono">${h(a.student_no)}</dd></div><div><dt>班级</dt><dd>${h(a.class_name || '—')}</dd></div>${a.college ? `<div><dt>学院</dt><dd>${h(a.college)}</dd></div>` : ''}${a.phone ? `<div><dt>联系电话</dt><dd>${h(a.phone)}</dd></div>` : ''}<div class="wide"><dt>补办理由</dt><dd>${h(applicationReason(a))}</dd></div>${a.phone && a.description ? `<div class="wide"><dt>情况说明</dt><dd>${h(a.description)}</dd></div>` : ''}${a.review_note ? `<div class="wide"><dt>审核说明</dt><dd>${h(a.review_note)}</dd></div>` : ''}</dl>
    ${a.pickup_at ? `<div class="pickup-card"><span class="tile-icon sage">${icon('calendar',22)}</span><div><h3>线下取卡安排</h3><p>${stamp(a.pickup_at)} · 北京时间</p><p>${icon('pin',16)} ${h(a.pickup_location)}</p>${a.pickup_note ? `<p>${h(a.pickup_note)}</p>` : ''}</div></div>` : ''}
    ${a.overdue ? '<p class="overdue-hint">已超过约定取卡时间 24 小时。未领到卡的申请不会自动办结，可申请改期或由窗口处理。</p>' : ''}
    ${receiptView(a)}${rescheduleView(a)}${studentControls(a)}${controls(a)}${feedbackView(a)}
    <section class="timeline"><h3>办理记录</h3><ol>${events.map(e=>`<li><strong>${h(e.title || statusLabel[e.status])}</strong><time>${stamp(e.created_at)}</time>${e.note ? `<p>${h(e.note)}</p>` : ''}</li>`).join('')}</ol></section></div>`);
}
function formError(form, message) {
  const el = form.querySelector('.form-error');
  if (el) { el.textContent = message || ''; el.hidden = !message; }
  else if (message) flash(message, true);
}
function render(current) {
  const views = {home, apply:applyView, applications:applicationsView, messages:messagesView, support:supportView, admin:adminView, 'admin-support':adminSupportView};
  if (current === 'support' || isAdminPage(current)) closeSupportPopup(false);
  app.innerHTML = layout(views[current](), current);
  document.title = `${pageTitles[current]} · 校园饭卡`;
  if (!supportPopup.open) resetSupportRead();
  if (current === 'support' || current === 'admin-support') loadSupport();
}
async function refresh({openGate = false, focus = false} = {}) {
  const current = page(), id = ++ticket;
  try {
    if (current === 'admin' && user?.role === 'admin') {
      const params = new URLSearchParams();
      if (filters.status) params.set('status', filters.status);
      if (filters.q) params.set('q', filters.q);
      const data = await request(`/api/admin/applications?${params}`);
      if (id !== ticket) return;
      board = data;
    } else if (user?.role === 'student' && !isAdminPage(current) && current !== 'support') {
      const data = await request('/api/student/dashboard');
      if (id !== ticket) return;
      dashboard = data;
    }
  } catch (e) {
    if (id !== ticket) return;
    if (e.status === 401) {
      user = null;
      dashboard = {applications:[],notifications:[],unread:0};
      board = {applications:[],counts:{}};
      closeModal();
      flash(current === 'admin' ? '请重新登录管理后台。' : '学生登录已过期，请重新登录。', true);
    } else { flash(e.message, true); }
  }
  if (id !== ticket) return;
  render(current);
  if (focus) { document.querySelector('#main-content').focus({preventScroll:true}); window.scrollTo(0,0); }
  if (openGate && isAdminPage(current) && user?.role !== 'admin') accountLogin('admin');
}
function updateCharacterCount(textarea) {
  const limit = Number(textarea.dataset.characterLimit);
  const count = Array.from(textarea.value).length;
  const overLimit = count > limit;
  const counter = textarea.parentElement.querySelector('.character-count');
  counter.textContent = `${count} / ${limit}`;
  counter.classList.toggle('over-limit', overLimit);
  textarea.setCustomValidity(overLimit ? `内容不能超过 ${limit} 个字符。` : '');
}
function dataFrom(form) { return Object.fromEntries(new FormData(form)); }
let submitting = false;
async function updateSupportConversation(form, admin, endpoint, values, clearDraft) {
  const root = form.closest('.support-thread');
  resetSupportRead();
  const data = await request(endpoint, values);
  if (clearDraft && form.elements.body.value === values.body) {
    form.reset();
    updateCharacterCount(form.elements.body);
  }
  if (activeSupportThread() !== root) return;
  resetSupportRead();
  drawSupportHistory(root, data, admin);
  const log = root.querySelector('.support-history');
  log.scrollTop = log.scrollHeight;
  if (admin) loadSupport();
}
async function supportControl(button, transfer) {
  const form = button.closest('.support-thread').querySelector('.support-compose');
  if (submitting || form.elements.body.disabled) return;
  submitting = true;
  button.disabled = true;
  formError(form,'');
  try {
    await updateSupportConversation(form, false, transfer ? '/api/support/transfer' : '/api/support',
      transfer ? {} : {body:button.dataset.question}, false);
  } catch (err) {
    formError(form, err.message);
  } finally {
    button.disabled = false;
    submitting = false;
  }
}
async function onSubmit(e) {
  const form = e.target;
  if (!(form instanceof HTMLFormElement)) return;
  e.preventDefault();
  if (submitting) return;
  const values = dataFrom(form);
  if (form.id === 'search-form') { filters.q = values.q.trim(); await refresh(); return; }
  formError(form,'');
  const button = e.submitter || form.querySelector('[type=submit]');
  if (button) button.disabled = true;
  submitting = true;
  try {
    if (form.classList.contains('service-form')) {
      const {operation,id} = form.dataset;
      if (typeof values.note === 'string') values.note = values.note.trim();
      if (operation !== 'withdraw' && 'note' in values && !values.note) { formError(form,'请填写说明后再提交。'); return; }
      if (operation === 'feedback') values.rating = Number(values.rating);
      const {application} = await request(`/api/${user.role}/applications/${id}/${operation}`, values);
      flash(({withdraw:'已撤回，仍可重新申请。','request-reschedule':'改期申请已提交，请留意后台通知。',feedback:'评价已提交，谢谢你的建议。','decline-reschedule':'已处理改期请求，并通知学生。',close:'已关闭申请，并通知学生。','respond-feedback':'已回复评价，并通知学生。'})[operation] || '操作成功。');
      detailView(application);
      await refresh();
      return;
    }
    switch(form.id) {
      case 'login-form': case 'register-form': {
        const registering = form.id === 'register-form';
        const role = registering ? 'student' : form.dataset.role;
        let data;
        if (registering) {
          const {confirm_password, ...account} = values;
          if (account.password !== confirm_password) {
            formError(form,'两次输入的密码不一致。');
            break;
          }
          data = await request('/api/register', account);
        } else {
          data = await request('/api/login', {...values, username:values.username.trim(), role});
        }
        user = data.user;
        dashboard = {applications:[],notifications:[],unread:0};
        board = {applications:[],counts:{}};
        filters = {status:'',q:''};
        closeModal(); flash(registering ? '注册成功，已登录。' : '登录成功。');
        if (role === 'admin' && !isAdminPage(page())) route('admin');
        else await refresh();
        break;
      }
      case 'support-send': case 'support-popup-send': {
        const admin = form.id === 'support-send' && page() === 'admin-support';
        if (admin && !support.selected) break;
        const endpoint = admin ? `/api/admin/support/${support.selected}` : '/api/support';
        await updateSupportConversation(form, admin, endpoint, values, true);
        break;
      }
      case 'apply-form': {
        await request('/api/apply', values);
        flash('申请已提交，可在「我的申请」查看进度。'); route('applications'); break;
      }
      case 'claim-form': {
        await request('/api/student/claim', {code:values.code.trim()});
        flash('旧申请已关联到本账号。');
        await refresh();
        break;
      }
      case 'review-form': case 'schedule-form': case 'complete-form': {
        const op = form.id.split('-')[0];
        if (op === 'review') values.decision = button?.value || 'approve';
        if (op === 'review' && values.decision === 'reject' && !values.note.trim()) { formError(form,'审核不通过时，请填写审核说明。'); break; }
        const result = await request(`/api/admin/applications/${form.dataset.id}/${op}`, values);
        flash(op === 'complete' ? '已确认领卡，并发送站内通知。' : op === 'schedule' ? '取卡安排已保存，并发送站内通知。' : '审核结果已保存，并发送站内通知。');
        detailView(result.application);
        await refresh();
        break;
      }
    }
  } catch (err) {
    formError(form, err.message);
  } finally {
    if (button) button.disabled = false;
    submitting = false;
  }
}
async function onAction(e) {
  const btn = e.target.closest('[data-act]');
  if (!btn) return;
  const {act,id,message,status} = btn.dataset;
  try {
    switch(act) {
      case 'close': closeModal(); break;
      case 'open-login': accountLogin('admin'); break;
      case 'open-student-login': accountLogin('student'); break;
      case 'open-register': openRegistration(); break;
      case 'fill-demo': {
        const form = btn.closest('form');
        const admin = form.dataset.role === 'admin';
        form.elements.username.value = admin ? 'DemoAdmin' : '2024010101';
        form.elements.password.value = admin ? 'FenDemoA1!' : 'FenDemoS1!';
        form.elements.password.focus(); formError(form,''); break;
      }
      case 'password': {
        const input = btn.parentElement.querySelector('input');
        const show = input.type === 'password'; input.type = show ? 'text' : 'password';
        btn.setAttribute('aria-pressed', String(show)); btn.setAttribute('aria-label', show ? '隐藏密码' : '显示密码'); break;
      }
      case 'logout': {
        await request('/api/logout',{}); user = null;
        dashboard = {applications:[],notifications:[],unread:0}; board = {applications:[],counts:{}};
        filters = {status:'',q:''};
        support.selected = null; support.inboxPage = 1;
        flash('已退出登录。'); if (isAdminPage(page())) await refresh(); else route('home'); break;
      }
      case 'detail': {
        if (!user) { accountLogin(isAdminPage(page()) ? 'admin' : 'student'); break; }
        btn.disabled = true;
        const {application} = await request(`/api/${user.role}/applications/${id}`);
        detailView(application);
        if (message) { await request('/api/student/notifications/read',{id:Number(message)}); await refresh(); }
        break;
      }
      case 'read-all': case 'read-one': btn.disabled = true; await request('/api/student/notifications/read', id ? {id:Number(id)} : {}); await refresh(); break;
      case 'support-toggle':
        if (supportPopup.open) closeSupportPopup();
        else openSupportPopup(btn);
        break;
      case 'support-close': closeSupportPopup(); break;
      case 'support-question': await supportControl(btn, false); break;
      case 'support-transfer': await supportControl(btn, true); break;
      case 'support-refresh': await loadSupport(); break;
      case 'support-select': {
        if (submitting || id === support.selected) break;
        const form = document.querySelector('#support-send');
        if (form.elements.body.value.trim() && !window.confirm('切换会话会清除尚未发送的回复，继续切换吗？')) break;
        form.reset();
        updateCharacterCount(form.elements.body);
        formError(form,'');
        form.elements.body.disabled = true;
        form.querySelector('[type=submit]').disabled = true;
        const thread = form.closest('.support-thread');
        const history = thread.querySelector('.support-history');
        history.textContent = '';
        delete history.dataset.key;
        thread.querySelector('.support-state').textContent = '正在加载会话…';
        support.selected = id;
        resetSupportRead();
        await loadSupport();
        form.elements.body.focus();
        break;
      }
      case 'support-page':
        support.inboxPage += Number(id);
        resetSupportRead();
        await loadSupport();
        break;
      case 'filter': filters.status = status; await refresh(); break;
      case 'clear-search': filters.q = ''; await refresh(); break;
      case 'refresh': await refresh(); break;
      case 'confirm-complete': {
        const a = selectedApp;
        if (!a || a.status !== 'scheduled') return;
        modal(`${modalHead('确认学生已领卡', a.number, 'checkCircle')}<form id="complete-form" data-id="${h(a.id)}" class="modal-body stack"><p>请在核对学生身份并现场交付饭卡后确认。确认后申请将标记为已完成。</p><p class="form-error" role="alert" hidden></p><div class="operation-actions"><button type="button" class="btn secondary" data-act="back-detail">返回详情</button><button type="submit" class="btn primary">确认领卡</button></div></form>`); break;
      }
      case 'back-detail': if (selectedApp) detailView(selectedApp); break;
    }
  } catch (err) { flash(err.message, true); }
  finally { if (['detail','read-all','read-one'].includes(act) && btn.isConnected) btn.disabled = false; }
}
document.addEventListener('input', e => {
  if (e.target instanceof HTMLTextAreaElement && e.target.hasAttribute('data-character-limit')) {
    updateCharacterCount(e.target);
  }
});
app.addEventListener('submit', onSubmit);
dialog.addEventListener('submit', onSubmit);
app.addEventListener('click', onAction);
dialog.addEventListener('click', onAction);
supportPopup.addEventListener('submit', onSubmit);
supportPopup.addEventListener('click', onAction);
document.addEventListener('keydown', e => {
  if (e.key === 'Escape' && supportPopup.open && !dialog.open && !e.defaultPrevented) {
    e.preventDefault();
    closeSupportPopup();
  }
});
window.visualViewport?.addEventListener('resize', fitSupportPopup);
window.visualViewport?.addEventListener('scroll', fitSupportPopup);
document.querySelector('.skip-link').addEventListener('click', e => { const main = document.querySelector('#main-content'); if (main) { e.preventDefault(); main.focus(); } });
window.addEventListener('hashchange', () => { closeModal(); refresh({openGate:true, focus:true}); });
window.addEventListener('focus', () => { if (user?.role==='student' && !dialog.open && !supportPopup.open && ['home','applications','messages'].includes(page())) refresh(); });
setInterval(() => { if (user?.role==='student' && !document.hidden && !dialog.open && !supportPopup.open && ['home','messages'].includes(page()) && !app.contains(document.activeElement)) refresh(); }, 30000);
setInterval(() => { if (!document.hidden && !submitting) loadSupport(); }, 6000);
async function start() {
  try {
    const session = await request('/api/session'); user = session.user; demo = session.demo === true;
    await refresh();
  } catch (err) {
    app.innerHTML = `<div class="boot"><p>${h(err.message)}</p><button type="button" class="btn primary" id="retry">重新连接</button></div>`;
    app.querySelector('#retry').addEventListener('click', start, {once:true});
  }
}
start();
