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
  support:'在线客服', admin:'审核工作台', 'admin-stats':'数据统计', 'admin-support':'客服会话', 'admin-logs':'管理员操作日志', 'admin-manage':'系统管理'};
const routes = new Set(Object.keys(pageTitles));
const isAdminPage = current => current === 'admin' || current.startsWith('admin-');
const marks = {
  chart:'<path d="M3 3v18h18M7 16v-5m5 5V5m5 11V8"/>',
  phone:'<path d="M7.7 3H4.8A1.8 1.8 0 0 0 3 5a18 18 0 0 0 16 16 1.8 1.8 0 0 0 2-1.8v-3a1.7 1.7 0 0 0-1.4-1.7l-3.4-.8a1.8 1.8 0 0 0-1.7.5l-1.4 1.4a15 15 0 0 1-4.7-4.7l1.4-1.4a1.8 1.8 0 0 0 .5-1.7l-.8-3.4A1.8 1.8 0 0 0 7.7 3Z"/>',
  megaphone:'<path d="M4 9h5l11-5v16L9 15H4a2 2 0 0 1-2-2v-2a2 2 0 0 1 2-2Zm5 0v6m-4 0 2 6h4l-2-6"/>',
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
const statusLabel = {pending:'待审核', approved:'待安排取卡', rejected:'审核未通过', scheduled:'待领取', completed:'已完成', withdrawn:'已撤回', closed:'已关闭', overdue:'逾期未领'};
const hearts = [
  ['红心', '服务同学', '线上申请，减少往返。', 'heart', 'red', 'apply'],
  ['仁心', '照顾难处', '审核前可撤回，取卡可改期。', 'calendar', 'sage', 'applications'],
  ['恒心', '跟进每单', '审核和改期结果及时通知。', 'clock', 'blue', 'messages'],
  ['匠心', '领卡有据', '窗口核验，领卡后可查回执。', 'shield', 'amber', 'applications'],
  ['创心', '听取建议', '领卡后可评价并查看回复。', 'spark', 'violet', 'applications'],
];
function applicationReason(a) {
  return a.phone ? (reasonLabel[a.reason] || a.reason) : a.description;
}
const reasonLabel = {lost:'饭卡遗失', damaged:'饭卡损坏', other:'其他原因'};
const localMinute = new Intl.DateTimeFormat('sv-SE', {timeZone:'Asia/Shanghai', year:'numeric', month:'2-digit', day:'2-digit', hour:'2-digit', minute:'2-digit', hourCycle:'h23'});
const demoSite = location.pathname.startsWith('/demo/');
const sessionSignal = demoSite ? 'card-demo-session-changed' : 'card-session-changed';
const studentExamples = {className:'如：计算机223', name:'如：张晓雨', studentNo:'如：225609309'};
const singleApplicationRule = '同一时间只能办理一份申请。';
const initialPath = /\/admin\/?$/.test(location.pathname) ? 'admin' : 'home';
let user = null;
let demo = false;
let rosterEnabled = false, registrationCodeRequired = true;
let dashboard = {applications:[], notifications:[], unread:0};
let board = {applications:[], counts:{}};
let filters = {status:'', q:'', page:1, size:20};
let metrics = null, period = 7;
const isSuper = () => user?.role === 'admin' && user.admin_role === 'super';
const roleTitle = () => isSuper() ? '超级管理员' : '审核管理员';
let ticket = 0;
let selectedApp = null;
let toastTimer;
let lastFocused = null;
let sessionRevision = 0;
let sessionReady = false;
let checkingSession = false;
let changingSession = null;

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
  if (res.status === 429) {
    const delay = Number(res.headers.get('Retry-After'));
    const wait = delay >= 60 ? `${Math.ceil(delay / 60)} 分钟` : delay > 0 ? `${delay} 秒` : '几秒';
    const err = new Error(`操作次数过多，请等待 ${wait} 后重试。`);
    err.status = 429;
    throw err;
  }
  let data;
  try { data = await res.json(); } catch { throw new Error('服务返回的数据无法读取，请刷新后重试。'); }
  if (!res.ok) {
    const err = new Error(data.error || '操作失败，请稍后重试。');
    err.status = res.status;
    throw err;
  }
  return data;
}
function announceSessionChange() {
  sessionRevision++;
  try { localStorage.setItem(sessionSignal, crypto.randomUUID()); } catch { /* Focus also verifies the session. */ }
}
async function checkSession(refreshStudent = false) {
  if (!sessionReady || changingSession || checkingSession) return;
  checkingSession = true;
  const revision = sessionRevision;
  try {
    const {user: currentUser} = await request('/api/session');
    if (revision !== sessionRevision || changingSession) return;
    if (currentUser?.id !== user?.id || currentUser?.role !== user?.role || currentUser?.admin_role !== user?.admin_role) {
      location.reload();
    } else if (refreshStudent && user?.role === 'student' && !dialog.open && !supportPopup.open
      && ['home','applications','messages'].includes(page())) {
      await refresh();
    }
  } catch { /* Existing pages handle their own request failures. */ }
  finally { checkingSession = false; }
}
function modal(content) {
  if (!dialog.open) lastFocused = document.activeElement;
  dialog.innerHTML = content;
  if (!dialog.open) dialog.showModal();
  else (dialog.querySelector('[autofocus]') || dialog.querySelector('.modal-x'))?.focus();
}
function closeModal() { if (dialog.open) dialog.close(); }
dialog.addEventListener('close', () => {
  if (dialog.open) return;
  dialog.replaceChildren();
  if (lastFocused?.isConnected) lastFocused.focus();
  selectedApp = null;
});
dialog.addEventListener('click', e => { if (e.target === dialog) { const r = dialog.getBoundingClientRect(); if (e.clientX < r.left || e.clientX > r.right || e.clientY < r.top || e.clientY > r.bottom) closeModal(); } });
function modalHead(title, sub, kind = 'card') {
  return `<header class="modal-header"><span class="tile-icon sage">${icon(kind, 22)}</span><div><h2 id="dialog-title">${h(title)}</h2>${sub ? `<p>${h(sub)}</p>` : ''}</div><button type="button" class="icon-btn modal-x" data-act="close" aria-label="关闭">${icon('close', 20)}</button></header>`;
}

const inlineError = '<p class="form-error" role="alert" hidden></p>';
const studentNumberInput = `<label class="field"><span>联院学号</span><input name="student_no" autocomplete="off" pattern="[A-Za-z0-9]{4,32}" maxlength="32" placeholder="${studentExamples.studentNo}" required autofocus></label>`;
function passwordDialog(reset) {
  const intro = reset ? '请携带学生证到补办窗口核验身份，领取 10 分钟内有效的一次性重置码。' : '修改后，所有设备都需要重新登录。';
  modal(`${modalHead(reset ? '找回学生密码' : '修改密码', intro, 'shield')}
    <form id="password-form" class="modal-body stack" data-mode="${reset ? 'reset' : 'change'}">
      ${reset ? studentNumberInput + `<label class="field"><span>重置码</span><input name="code" maxlength="16" pattern="[a-fA-F0-9]{16}" placeholder="输入窗口提供的 16 位重置码" autocomplete="one-time-code" required></label>`
        : '<label class="field"><span>当前密码</span><input name="current" type="password" autocomplete="current-password" maxlength="128" required autofocus></label>'}
      <label class="field"><span>新密码</span><input name="password" type="password" autocomplete="new-password" minlength="8" maxlength="128" placeholder="8 至 128 个字符" required></label>
      <label class="field"><span>确认新密码</span><input name="confirm_password" type="password" autocomplete="new-password" minlength="8" maxlength="128" required></label>
      ${inlineError}<button type="submit" class="btn primary">${reset ? '重置密码' : '确认修改'}</button>
      ${reset ? '<button type="button" class="text-link" data-act="open-student-login">返回学生登录</button>' : ''}
    </form>`);
}
function issueDialog(registration = false) {
  const label = registration ? '注册码' : '重置码';
  modal(`${modalHead('签发学生' + label, '请核对学生证上的学号、姓名和班级。重新签发后旧码立即失效。', 'shield')}
    <form id="issue-form" data-kind="${registration ? 'registration' : 'reset'}" class="modal-body stack" autocomplete="off">
      ${studentNumberInput}
      <label class="field"><span>学生姓名</span><input name="name" maxlength="120" required></label>
      <label class="field"><span>班级</span><input name="class_name" maxlength="100" required></label>
      <label class="field"><span>当前管理员密码</span><input type="password" name="current" autocomplete="current-password" maxlength="128" required></label>
      <label class="service-check"><input type="checkbox" name="verified" required>已当面核验学生本人及证件</label>
      ${inlineError}<button class="btn primary" type="submit">签发一次性${label}</button>
    </form>`);
}
let newsTicket = 0;
let managementTab = 'news', managePage = 1, managementData = null;
const newsStates = {draft:'草稿',published:'已发布',withdrawn:'已撤下'};
function listPager({page,total}, size, action) {
  const pages = Math.max(1, Math.ceil(total / size));
  return `<div class="service-pages"><span>共 ${total} 条</span>${pages > 1 ? `
    <button class="text-link" data-act="${action}" data-id="${page-1}" ${page<=1?'disabled':''}>上一页</button>
    <span>${page} / ${pages}</span>
    <button class="text-link" data-act="${action}" data-id="${page+1}" ${page>=pages?'disabled':''}>下一页</button>` : ''}</div>`;
}
async function loadHeadlines() {
  const slot = document.querySelector('#home-news');
  if (!slot) return;
  const revision = ++newsTicket;
  try {
    const news = await request('/api/announcements');
    if (!slot.isConnected || revision !== newsTicket) return;
    const first = news.items[0];
    slot.innerHTML = first ? `<section class="notice-strip" aria-label="校园公告">
      <strong>${icon('bell',18)} 校园公告</strong>
      <button type="button" data-act="public-news" data-id="${first.id}">${first.pinned ? '置顶 · ' : ''}${h(first.title)}</button>
      <time>${stamp(first.published_at).slice(0,10)}</time>
      <button class="text-link" type="button" data-act="public-news">全部公告 ${icon('chev',14)}</button></section>` : '';
  } catch { slot.innerHTML = '<button class="text-link" data-act="retry-news">公告加载失败，点击重试</button>'; }
}
async function showNews(pageNumber, selected) {
  const revision = ++newsTicket;
  const data = await request(`/api/announcements?page=${pageNumber}`);
  if (revision !== newsTicket || page() !== 'home' || (dialog.open && !dialog.querySelector('.news-list'))) return;
  modal(`${modalHead('校园公告', '按置顶和发布时间排序', 'bell')}
    <div class="modal-body news-list">
      ${data.items.map(item=>`<details ${String(item.id)===selected ? 'open' : ''}>
        <summary>${item.pinned ? '<b>置顶</b> ' : ''}${h(item.title)}<time>${stamp(item.published_at)}</time></summary>
        <p>${h(item.body)}</p></details>`).join('') || '<p>暂无已发布的公告。</p>'}
      ${listPager(data,10,'news-page')}
    </div>`);
}
function editNews(item = {}) {
  const live = item.status === 'published';
  modal(`${modalHead(item.id ? '编辑公告' : '新建公告', '发布后所有访客都能看到，请勿填写学生个人信息。', 'bell')}
    <form class="modal-body stack" id="news-form" data-id="${item.id || 0}" data-version="${item.version || 0}">
      <label class="field"><span>公告标题</span><input name="title" maxlength="60" placeholder="例如，周五取卡窗口开放时间调整" value="${h(item.title)}" required autofocus></label>
      <label class="field"><span>公告正文</span><textarea name="body" rows="7" data-character-limit="1000" maxlength="1000" required>${h(item.body)}</textarea><small class="character-count"></small></label>
      <label class="service-check"><input type="checkbox" name="pinned" ${item.pinned ? 'checked' : ''}>在首页置顶显示</label>
      ${inlineError}
      <div class="operation-actions">
        ${live ? '' : '<button type="submit" value="draft" class="btn secondary">保存草稿</button>'}
        <button type="submit" value="published" class="btn primary">${live ? '更新公告' : '发布公告'}</button>
      </div>
    </form>`);
  updateCharacterCount(dialog.querySelector('textarea'));
}
let logPage = 1, logFilter = {actor:'',action:''}, logData = null;

function auditList(data) {
  const select = (name, label, values) => `<select aria-label="${label}" name="${name}"><option value="">全部${label}</option>${values.map(v=>`<option ${logFilter[name]===v?'selected':''}>${h(v)}</option>`).join('')}</select>`;
  return `<form class="audit-filter" id="audit-filter">${select('actor','操作人',data.actors)}${select('action','操作类型',data.actions)}
    <div class="audit-actions"><button class="btn primary" type="submit">筛选</button>
      <button class="btn secondary" type="button" data-act="reset-logs">重置筛选</button></div></form>
    <div class="audit-row audit-label"><span>操作时间</span><span>操作人</span><span>操作类型</span><span>操作对象</span></div>
    ${data.items.map(row=>`<div class="audit-row"><time>${h(row.created_at.replace('T',' '))}</time><strong>${h(row.username)}</strong><span>${h(row.action)}</span><span>${h(row.target)}</span></div>`).join('') || empty('search','暂无记录','可调整筛选条件后重试。')}
    ${listPager(data,20,'log-page')}`;
}
function manageNews(data) {
  return `<div class="service-intro"><p>仅已发布的公告对学生和访客可见。</p><button type="button" data-act="edit-news" class="btn primary">${icon('edit',16)} 新建公告</button></div>
    ${data.items.map(item=>`<div class="news-row"><div>
      <small>${newsStates[item.status]}${item.pinned ? ' · 置顶' : ''}　#${item.id}　${stamp(item.updated_at)}</small>
      <h3>${h(item.title)}</h3></div><div class="operation-actions">
      <button class="text-link" data-act="edit-news" data-id="${item.id}">编辑</button>
      ${item.status==='published' ? `<button class="text-link" data-act="withdraw-news" data-id="${item.id}">撤下</button>` : ''}
      </div></div>`).join('') || empty('bell','暂无公告','可以先保存草稿，确认无误后再发布。')}
    ${listPager(data,10,'manage-page')}`;
}
function superAccessPrompt() {
  if (user?.role!=='admin') return adminLoginPrompt();
  return empty('shield','仅限超级管理员','请返回审核工作台处理申请。','<a class="btn secondary" href="#admin">返回工作台</a>');
}
function logView() {
  if (!isSuper()) return superAccessPrompt();
  const refreshButton = `<button type="button" class="btn secondary" data-act="refresh">${icon('refresh',16)} 刷新日志</button>`;
  return heading('AUDIT LOG','管理员操作日志','按时间从新到旧展示已完成的操作，时间为北京时间。',refreshButton) +
    `<section class="panel system-panel" aria-label="操作记录">${logData ? auditList(logData) : empty('info','日志加载失败','请刷新日志后重试。')}</section>`;
}
let accountFilter = {filter:'all',q:''};
function accountRole(row) {
  return row.self ? '超级管理员' : row.role === 'admin' ? '审核管理员' : '学生';
}
function accountList(data) {
  const filters = [['all','全部账号'],['blocked','已拦截账号'],['student','学生'],['admin','管理员']];
  return `<form class="account-tools" id="account-filter">
    <label class="field"><input aria-label="搜索账号、姓名或班级" name="q" type="search" placeholder="搜索账号、姓名或班级" maxlength="120" value="${h(accountFilter.q)}"></label>
    <select name="filter" aria-label="账号筛选">${filters.map(([k,t])=>`<option value="${k}" ${accountFilter.filter===k?'selected':''}>${t}</option>`).join('')}</select>
    <button class="btn primary" type="submit">查询</button>
    <button class="btn secondary" type="button" data-act="reset-accounts">重置</button>
  </form>
  <p class="account-note">学号、姓名和班级完全相同的账号已被拦截。删除前请先核对资料和补办记录。</p>
  <div class="account-row account-head"><span>登录账号</span><span>姓名与班级</span><span>身份</span><span>补办申请</span><span>操作</span></div>
  ${data.items.map(row=>`<article class="account-row">
    <div><strong class="mono">${h(row.username)}</strong>${row.blocked?'<small class="account-blocked">资料重复，已拦截</small>':''}</div>
    <div>${h(row.name)}<small>${h(row.class_name)}</small></div>
    <div>${accountRole(row)}</div>
    <div>${row.latest_id ? `<button type="button" class="text-link" data-act="detail" data-id="${h(row.active?.id || row.latest_id)}">${row.active ? h(statusLabel[row.active.status]) : '查看最近一份'}</button><small>共 ${h(row.application_count)} 份</small>` : row.role==='admin'?'—':'暂无申请'}</div>
    <div>${row.self ? '<small>当前账号</small>' : row.shared_demo ? '<small>公共体验账号</small>' : `<button type="button" class="btn small caution" data-act="delete-account" data-id="${h(row.id)}" aria-label="删除账号 ${h(row.username)}">删除账号</button>`}</div>
  </article>`).join('') || empty('info','没有符合条件的账号','请调整查询条件。')}
  ${listPager(data,10,'manage-page')}`;
}
function deleteAccountDialog(row) {
  if (!isSuper() || !row || row.self) return;
  modal(`${modalHead('确认删除账号',accountRole(row) + '　' + row.name,'shield')}
    <form class="modal-body stack" id="delete-account-form" data-id="${h(row.id)}" autocomplete="off">
      <p>将删除账号 <strong class="mono">${h(row.username)}</strong>，并立即退出所有设备。此操作无法撤销，历史申请、回执和操作日志会保留。</p>
      ${row.role==='student' ? '<p>如需重新注册，请重新领取注册码。新账号无法查看原账号的申请。</p>' : '<p>审核权限将同时撤销，原管理员账号名称保留在历史记录中。</p>'}
      ${row.active ? `<label class="service-check account-warning"><input type="checkbox" name="close_version" value="${h(row.active.version)}" required><span>同时关闭在办申请 <strong>${h(row.active.number)}</strong>（${h(statusLabel[row.active.status])}），取消待处理的改期请求。</span></label>` : ''}
      <label class="field"><span>输入要删除的完整账号进行确认</span><input name="confirmation" maxlength="64" required autofocus autocapitalize="off" spellcheck="false"></label>
      <label class="field"><span>当前超级管理员密码</span><input name="current" type="password" required maxlength="128" autocomplete="current-password"></label>
      ${inlineError}
      <div class="operation-actions"><button type="button" class="btn secondary" data-act="close">取消</button><button type="submit" class="btn caution">确认删除</button></div>
    </form>`);
}


function managementView() {
  if (!isSuper()) return superAccessPrompt();
  const tabs = [['news','公告管理'],['accounts','账号管理'],['registration','学生注册码'],['reset','学生密码重置']];
  const content = managementTab === 'registration' ? empty('shield','签发学生注册码','请先核验学生证件。注册码与学号、姓名和班级绑定，有效期 24 小时，仅限注册一次。重新签发会使该学号的旧码失效。',
    '<button type="button" class="btn primary" data-act="issue-registration">签发学生注册码</button>')
    : managementTab === 'reset' ? empty('shield','当面核验后签发重置码','请学生携带学生证到窗口办理。重置码仅显示一次，10 分钟内有效，使用后原登录会话全部失效。',
    '<button type="button" class="btn primary" data-act="issue-code">签发学生重置码</button>')
    : !managementData ? empty('info','加载失败','请刷新重试。') : managementTab === 'accounts' ? accountList(managementData) : manageNews(managementData);
  return heading('ADMINISTRATION','系统管理','超级管理员 · '+user.username,'<button class="btn secondary" data-act="refresh">刷新</button>') +
    `<section class="panel system-panel"><div class="system-tabs">${tabs.map(([key,label])=>`<button type="button" data-act="manage-tab" data-id="${key}" aria-pressed="${managementTab===key}">${label}</button>`).join('')}</div>${content}</section>`;
}

function accountLogin(role) {
  const admin = role === 'admin';
  const title = admin ? '管理员登录' : '学生登录';
  modal(`${modalHead(title, admin ? '进入饭卡补办管理后台' : '使用联院学号进入学生服务', 'shield')}
    <form class="modal-body stack" id="login-form" data-role="${role}">
      <label class="field"><span>${admin ? '管理员账号' : '联院学号'}</span><input id="${role}-login-username" name="username" autocomplete="section-${role} username" placeholder="${admin ? '输入管理员账号' : '输入联院学号'}" maxlength="64" autocapitalize="off" required autofocus></label>
      <label class="field"><span>密码</span><div class="password"><input id="${role}-login-password" name="password" type="password" autocomplete="section-${role} current-password" maxlength="128" required><button type="button" class="icon-btn" data-act="password" aria-label="显示密码" aria-pressed="false">${icon('eye', 18)}</button></div></label>
      <p class="form-error" role="alert" hidden></p>
      <button class="btn primary" type="submit">${title} ${icon('arrow', 17)}</button>
      ${demoSite ? `<button class="btn secondary" type="button" data-act="fill-demo">填入${admin ? '审核管理员' : '学生'}演示账号</button>` : ''}
      ${demoSite && admin ? '<small>演示超级管理员请手动输入专用账号和密码。</small>' : ''}
      ${admin || user ? '' : '<button type="button" class="text-link" data-act="forgot-password">忘记密码？</button>'}
      ${admin ? '' : '<button type="button" class="btn secondary" data-act="open-register">注册学生账号</button>'}
      <button type="button" class="text-link" data-act="${admin ? 'open-student-login' : 'open-login'}">${admin ? '切换到学生登录' : '切换到管理员登录'}</button>
    </form>`);
}
function openRegistration() {
  const note = !registrationCodeRequired ? (rosterEnabled ? '演示名单核验已开启，请使用名单中的虚构资料。' : '演示站可直接注册，请使用虚构资料。已领码的学号需填入注册码。')
    : rosterEnabled ? '请向学校管理员领取注册码，学号、姓名和班级须与学籍名单一致。'
    : '请持学生证向学校管理员领取一次性注册码，填写与领码时一致的资料。';
  modal(`${modalHead('学生注册', note, 'edit')}
    <form class="modal-body stack" id="register-form">
      <div class="field"><label for="register-student-no">联院学号</label><input id="register-student-no" name="student_no" autocomplete="username" minlength="4" maxlength="32" pattern="[A-Za-z0-9]{4,32}" autocapitalize="off" spellcheck="false" placeholder="${studentExamples.studentNo}" aria-describedby="student-no-format" required autofocus><small id="student-no-format">仅限 4 至 32 位英文字母或数字。</small></div>
      <label class="field"><span>姓名</span><input name="name" autocomplete="name" maxlength="120" placeholder="${studentExamples.name}" required></label>
      <label class="field"><span>班级</span><input name="class_name" maxlength="100" placeholder="${studentExamples.className}" required></label>
      <label class="field"><span>一次性注册码${registrationCodeRequired ? '' : '（未领码可留空）'}</span><input name="registration_code" autocomplete="one-time-code" spellcheck="false" autocapitalize="characters" pattern="[A-Fa-f0-9]{16}" maxlength="16" title="请输入 16 位注册码" placeholder="输入管理员发放的 16 位注册码" ${registrationCodeRequired ? 'required' : ''}><small>24 小时内有效，仅限本人注册一次。</small></label>
      <label class="field"><span>设置密码</span><input name="password" type="password" autocomplete="new-password" minlength="8" maxlength="128" placeholder="至少 8 个字符" required></label>
      <label class="field"><span>确认密码</span><input name="confirm_password" type="password" autocomplete="new-password" minlength="8" maxlength="128" required></label>
      <p class="form-error" role="alert" hidden></p>
      <div class="operation-actions"><button type="button" class="btn secondary" data-act="open-student-login">已有账号，去登录</button><button class="btn primary" type="submit">注册并登录 ${icon('arrow', 16)}</button></div>
    </form>`);
}
function navItem(name, text, glyph, active, count = 0) {
  return `<a class="nav-item ${active ? 'active' : ''}" href="#${name}" ${active ? 'aria-current="page"' : ''}>${icon(glyph, 20)}<span>${text}</span>${count ? `<b class="nav-badge">${count > 99 ? '99+' : count}</b>` : ''}</a>`;
}
function siteFooter() {
  const supportUrl = new URL(demoSite ? '/demo/#support' : '/#support', location.origin);
  return `<footer class="footer" aria-label="服务与联系">
    <div class="footer-inner">
      <section>
        <h2>${icon('phone',17)}服务热线</h2>
        <a href="tel:+8651258269935">0512-58269935</a>
        <p>学校充值中心</p>
      </section>
      <section>
        <h2>${icon('headset',17)}在线值班地址</h2>
        <a href="${h(supportUrl.href)}" target="_blank" rel="noopener noreferrer">${h(supportUrl.href)} ${icon('external',13)}</a>
        <p>${demo ? '演示环境，请勿填写真实个人信息' : '饭卡通在线客服，可转人工'}</p>
      </section>
      <section>
        <h2>${icon('pin',17)}学校地址</h2>
        <a href="https://zjgzzx.zjgedu.cn/" target="_blank" rel="noopener noreferrer">江苏省张家港中等专业学校 ${icon('external',13)}</a>
        <p>江苏省张家港市福新路2号</p>
      </section>
    </div>
  </footer>`;
}
function layout(content, current) {
  const inAdmin = isAdminPage(current);
  const who = user?.role === 'admin' ? roleTitle() : user ? h(user.name) : '';
  const showSupportEntry = !inAdmin && current !== 'support';
  return `<div class="shell">
    <header class="topbar"><div class="topbar-inner">
      <a class="brand" href="#${inAdmin ? 'admin' : 'home'}"><img src="/school-logo.png" alt="" class="brand-logo" width="42" height="42"><strong>饭卡通</strong></a>
      <nav class="nav-items" aria-label="${inAdmin ? '管理工具' : '学生服务'}">${inAdmin ? [
        navItem('admin', '审核工作台', 'grid', current==='admin'),
        navItem('admin-stats', '数据统计', 'chart', current==='admin-stats'),
        navItem('admin-support', '客服会话', 'inbox', current==='admin-support'),
        isSuper() ? navItem('admin-logs', '操作日志', 'file', current==='admin-logs') : '',
        isSuper() ? navItem('admin-manage', '系统管理', 'shield', current==='admin-manage') : ''
      ].join('') : [navItem('home','补办首页','grid',current==='home'),navItem('apply','提交申请','edit',current==='apply'),navItem('applications','我的申请','file',current==='applications'),navItem('messages','消息通知','bell',current==='messages',dashboard.unread)].join('')}
        ${showSupportEntry ? `<button type="button" class="support-fab" data-act="support-toggle" aria-label="联系客服" aria-haspopup="dialog" aria-controls="support-popup" aria-expanded="${supportPopup.open}">${icon('headset',21)}<span>联系客服</span></button>` : ''}
      </nav>
      <div class="top-actions">
        <a class="admin-link" href="#${inAdmin ? 'home' : 'admin'}">${icon(inAdmin ? 'back' : 'shield', 17)}<span>${inAdmin ? '返回学生端' : '管理后台'}</span></a>
        ${demo ? '<span class="demo-pill"><i></i>演示环境</span>' : ''}
        ${user ? `<div class="account"><div class="avatar">${h(user.name?.slice(0,1) || '用')}</div><strong>${who}</strong></div>${user.shared_demo ? '' : '<button type="button" class="text-link account-edit" data-act="change-password">修改密码</button>'}<button type="button" class="icon-btn logout" data-act="logout" aria-label="退出登录" title="退出登录">${icon('exit', 19)}</button>`
          : `<button type="button" class="btn primary login-btn" data-act="${inAdmin ? 'open-login' : 'open-student-login'}">${icon('user',17)}${inAdmin ? '管理员登录' : '学生登录'}</button>`}
      </div>
    </div></header>
    <main class="content" id="main-content" tabindex="-1">${content}</main>
    ${siteFooter()}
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
    <div class="section-head"><h2 id="hearts-title">五心服务</h2><a class="theme-source" rel="noopener noreferrer" target="_blank" href="https://js.ifeng.com/c/8wDitETE6n4">了解服务理念 ${icon('external',14)}</a></div>
    <ul class="heart-grid">${hearts.map(([title,focus,description,glyph,tone,dest])=>`<li><a class="heart-entry" href="#${dest}"><h3><span class="tile-icon ${tone}">${icon(glyph,18)}</span>${title}<small>${focus}</small></h3><p>${description}</p></a></li>`).join('')}</ul>
  </section>`;
}
function home() {
  const student = user?.role === 'student';
  const active = student && dashboard.applications.find(isActive);
  const flow = [
    ['edit','提交申请','核对资料，填写理由'],
    ['shield','等待审核','在线查看审核结果'],
    ['calendar','确认安排','查看取卡时间和地点'],
    ['card','到校领卡','携带证件到窗口领取'],
  ];
  const summary = !active ? (student ? '核对资料并填写补办理由，提交后可随时查看进度。' : '用联院学号登录，提交申请后按通知到校领卡。')
    : active.overdue ? '已错过取卡时间，仍需补办可在申请详情中申请改期。'
    : active.status === 'scheduled' ? `${stamp(active.pickup_at)} · ${h(active.pickup_location)}`
    : `申请编号 ${h(active.number)} · ${h(statusLabel[active.status])}`;
  return `<section class="hero" aria-labelledby="hero-title">
    <img src="/card-art.svg?v=campus1" alt="" class="hero-art" width="760" height="320" fetchpriority="high">
    <div class="hero-copy">
      <div class="hero-tag">${icon('building',18)} 张家港分院 <i></i> 学生服务</div>
      <h1 id="hero-title">${active ? '我的补办<span>进度</span>' : '校园饭卡<span>在线补办</span>'}</h1>
      <p>${summary}</p>
      <div class="hero-actions">${active
        ? `<button class="btn primary" data-act="detail" data-id="${h(active.id)}" type="button">查看申请详情 ${icon('arrow',18)}</button><a href="#messages" class="btn secondary">${icon('bell',18)} 消息通知</a>`
        : `<a href="#apply" class="btn primary">申请补办 ${icon('arrow',18)}</a><a href="#applications" class="btn secondary">${icon('search',19)} 查询进度</a>`}
      </div>
    </div>
  </section>
  <div id="home-news"></div>
  <div class="home-grid">
    <section class="panel flow-panel" aria-labelledby="flow-title">
      <div class="section-head"><h2 id="flow-title">补办流程</h2>${demoSite ? '' : `<a href="/demo/">体验演示 ${icon('external',14)}</a>`}</div>
      <ol class="flow-grid">${flow.map(([glyph,title,text],i)=>`<li class="flow-step"><span class="tile-icon">${icon(glyph,26)}<b>${i+1}</b></span><h3>${title}</h3><p>${text}</p></li>`).join('')}</ol>
    </section>
    <aside class="panel tips-panel" aria-labelledby="tips-title">
      <div class="section-head"><h2 id="tips-title">${icon('megaphone',21)} 办理须知</h2></div>
      <ul><li>${singleApplicationRule}</li><li>取卡时间和地点以<a href="#messages">站内通知</a>为准。</li><li>如需改期，请在<a href="#applications">我的申请</a>中提交。</li><li>领卡时请出示学生证等有效证件。</li></ul>
    </aside>
  </div>
  ${themePanel()}`;
}
function applyView() {
  const student = user?.role === 'student' ? user : null;
  const active = student && dashboard.applications.find(isActive);
  const intro = heading('REPLACEMENT REQUEST', '申请补办饭卡', active ? '请先查看正在办理的申请。' : '核对学生信息，填写补办理由。');
  if (!student) return intro + studentLoginPrompt();
  if (active) return intro + `<section class="panel">${empty('list','已有申请正在办理',singleApplicationRule,
    `<button class="btn primary" type="button" data-act="detail" data-id="${h(active.id)}">查看申请详情 ${icon('chev',16)}</button>`)}</section>`;
  return intro + `<div class="apply-grid"><section class="panel form-panel"><form id="apply-form">
    <div class="form-block stack">
      <div><div class="form-section-head">${icon('user',19)}<h2>学生信息</h2></div>
        <dl class="identity-grid"><div><dt>班级</dt><dd>${h(student.class_name)}</dd></div>
          <div><dt>姓名</dt><dd>${h(student.name)}</dd></div>
          <div><dt>联院学号</dt><dd>${h(student.username)}</dd></div></dl>
      </div>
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
const support = {selected:null, inboxPage:1, reading:false, generation:0, trigger:null};

function supportComposer(label, placeholder, compact) {
  const id = compact ? 'support-popup-send' : 'support-send';
  return `<form id="${id}" class="support-compose">
    <div class="field"><label for="${id}-body">${label}</label><textarea id="${id}-body" name="body" rows="2" data-character-limit="1000" aria-describedby="${id}-count" placeholder="${placeholder}" required disabled></textarea><small class="character-count" id="${id}-count">0 / 1000</small></div>
    <p class="form-error" role="alert" hidden></p>
    <label class="ai-opt" hidden><input type="checkbox" name="allow_ai">同意将本条问题发给 DeepSeek 辅助匹配解答，请勿填写个人信息</label>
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
function syncSupportTriggers() {
  app.querySelectorAll('[data-act="support-toggle"]').forEach(button => {
    button.setAttribute('aria-expanded', String(supportPopup.open));
  });
}
function closeSupportPopup(restoreFocus = true) {
  if (!supportPopup.open) return;
  supportPopup.close();
  resetSupportRead();
  syncSupportTriggers();
  const trigger = support.trigger?.isConnected ? support.trigger : app.querySelector('.support-fab');
  support.trigger = null;
  if (restoreFocus) trigger?.focus({preventScroll:true});
}
function openSupportPopup(trigger) {
  if (!supportPopup.firstElementChild) supportPopup.innerHTML = supportThread(false, true);
  supportPopup.show();
  support.trigger = trigger;
  syncSupportTriggers();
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
  const consent = root.querySelector('.ai-opt');
  consent.hidden = data.mode !== 'bot' || !data.ai_available;
  if (consent.hidden) consent.querySelector('input').checked = false;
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
    if (!active() || changingSession === 'logout') return;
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
const rosterHeader = '联院学号,姓名,班级';
const rosterEndpoint = '/api/admin/roster';

function rosterDialog({count, enabled, version}) {
  const template = encodeURIComponent('\ufeff' + rosterHeader + '\r\n');
  modal(`${modalHead('学籍名单', '名单核验是注册码之外的额外检查，不影响已有账号登录。', 'shield')}
    <form id="roster-form" class="modal-body stack" data-version="${version}" data-count="${count}">
      <div class="roster-summary">
        <strong>${count ? `已导入 ${count} 人` : '尚未导入名单'}</strong>
        <span>注册核验${enabled ? '已开启' : '未开启'}</span>
      </div>
      <p>开启后，联院学号、姓名和班级都与名单一致才能注册。${demo ? '演示站只能导入虚构资料，演示结束后请关闭核验。' : '请仅使用学校授权的完整名单。'}</p>
      <div class="roster-line"><label for="roster-file">导入完整名单</label>
        <a download="饭卡通-学籍名单模板.csv" href="data:text/csv;charset=utf-8,${template}">下载 CSV 模板</a>
      </div>
      <div class="field">
        <input type="file" name="file" id="roster-file" accept=".csv,text/csv" aria-describedby="roster-help">
        <small id="roster-help">请将学号列设为文本，另存为 CSV UTF-8。最多 2 万人。新名单会替换旧名单，核验开关保持不变。</small>
      </div>
      <label class="field"><span>当前管理员密码</span><input name="password" type="password" autocomplete="section-admin current-password" maxlength="128" required></label>
      <p class="form-error" role="alert" hidden></p>
      <div class="operation-actions">
        <button class="btn primary" type="submit" value="import" disabled>导入名单</button>
        ${count ? `<button class="btn secondary" type="submit" value="${enabled ? 'disable' : 'enable'}">${enabled ? '关闭' : '开启'}注册核验</button>` : ''}
      </div>
    </form>`);
  const form = dialog.querySelector('#roster-form');
  form.elements.file.addEventListener('change', () => {
    const chosen = form.elements.file.files.length > 0;
    form.querySelector('[value="import"]').disabled = !chosen;
    const toggle = form.querySelector('button.secondary');
    if (toggle) toggle.disabled = chosen;
    formError(form, '');
  });
}

async function readRosterFile(file) {
  if (!file?.size || file.size > 4 * 1024 * 1024) throw new Error('请选择 4 MB 以内的 CSV 文件。');
  let text;
  try { text = new TextDecoder('utf-8', {fatal:true}).decode(await file.arrayBuffer()); }
  catch { throw new Error('无法读取，请另存为 CSV UTF-8 格式。'); }
  const lines = text.trimEnd().split(/\r\n?|\n/);
  if (lines.length < 2 || lines.length > 20001) throw new Error('请填写 1 至 20000 名学生。');
  const ids = new Set(), rows = [];
  for (const [i,line] of lines.entries()) {
    if (line.length > 1024) throw new Error(`第 ${i+1} 行过长，请检查格式。`);
    // One record per line. Excel may quote fields and escape a quote by doubling it.
    const fields = [...(line + ',').matchAll(/(?:"((?:[^"]|"")*)"|([^",]*)),/gy)];
    if (fields.length !== 3 || fields[2].index + fields[2][0].length !== line.length + 1) {
      throw new Error(`第 ${i+1} 行需要三列，请按模板填写并去掉空行。`);
    }
    const row = fields.map(m => (m[1] ?? m[2]).replaceAll('""','"').trim());
    if (i === 0) {
      if (row.join(',') !== rosterHeader) throw new Error(`首行请按模板填写：${rosterHeader}。`);
      continue;
    }
    const number = row[0].toLowerCase();
    if (!/^[a-z0-9]{4,32}$/.test(number) || !row[1] || !row[2] || row[1].length > 240 || row[2].length > 200) {
      throw new Error(`第 ${i+1} 行信息有误，请检查联院学号、姓名和班级。`);
    }
    if (ids.has(number)) throw new Error(`第 ${i+1} 行学号重复，请修改后重新导入。`);
    ids.add(number);
    rows.push(row);
  }
  return rows;
}

async function saveRoster(form, button, values) {
  const action = button.value;
  const data = {action, version:Number(form.dataset.version), password:values.password};
  if (action !== 'import') {
    const notice = action === 'enable' ? '开启后，名单以外的学生将无法注册。' : '关闭后仍需注册码，但不再核对学籍名单。';
    if (!confirm(notice + '确认继续吗？')) return;
    const result = await request(rosterEndpoint, data);
    rosterDialog(result);
    flash(result.enabled ? '已开启注册核验。' : '已关闭注册核验。');
    return;
  }
  const rows = await readRosterFile(values.file);
  const prior = Number(form.dataset.count);
  if (!confirm(`已读取 ${rows.length} 人。${prior ? `将替换原有的 ${prior} 人名单。` : '导入后需单独开启注册核验。'}确认导入吗？`)) return;
  const {token} = await request(rosterEndpoint, {...data, total:rows.length});
  form.elements.file.disabled = true;
  form.elements.password.value = '';
  const encoder = new TextEncoder();
  let result;
  try {
    for (let offset = 0; offset < rows.length;) {
      if (!dialog.open || !form.isConnected) return;
      // Stay below the site's 16 KiB request limit even with multi-byte names.
      const chunk = [];
      let size = 0;
      while (offset + chunk.length < rows.length && chunk.length < 250) {
        const row = rows[offset + chunk.length];
        size += encoder.encode(JSON.stringify(row)).length + 1;
        if (size > 14000) break;
        chunk.push(row);
      }
      button.textContent = `正在导入 ${offset} / ${rows.length}`;
      result = await request(rosterEndpoint, {action:'rows', token, offset, rows:chunk});
      offset += chunk.length;
      // Leave room for normal page requests under the server's per-IP limit.
      if (offset < rows.length) await new Promise(resolve => setTimeout(resolve, 450));
    }
  } finally {
    button.textContent = '导入名单';
    form.elements.file.disabled = false;
  }
  if (dialog.open && form.isConnected) rosterDialog(result);
  flash(`已导入 ${result.count} 人。${result.enabled ? '新名单已生效。' : '注册核验尚未开启。'}`);
}

function modelDialog(state) {
  modal(`${modalHead('DeepSeek 客服设置', '仅超级管理员可更改', 'headset')}
    <form id="model-form" class="modal-body stack" autocomplete="off">
      ${demo ? '<p class="action-hint">此设置仅用于公开演示站。请使用独立的测试密钥，启用后访客调用可能产生费用。</p>' : ''}
      <div class="roster-summary"><strong>DeepSeek Flash</strong><span>${state.enabled ? '已启用' : '未启用'}</span></div>
      <p>常见问题优先由本站回答。学生勾选同意后，模型可根据本次提问匹配站内解答。复杂问题或服务故障会转人工。</p>
      ${state.ready ? `<label class="field"><span>${state.configured ? '更换密钥' : 'DeepSeek API Key'}</span>
        <input type="password" name="key" placeholder="sk-…" maxlength="183" autocomplete="new-password" spellcheck="false">
        <small>测试会发起一次模型请求，可能产生费用。启用后全站每 24 小时最多辅助 200 次。</small></label>`
        : '<p>服务器缺少客服运行环境，当前仅使用站内问答和人工客服。</p>'}
      <label class="field"><span>当前管理员密码</span><input type="password" name="password" required autocomplete="section-model current-password"></label>
      <p class="form-error" role="alert" hidden></p>
      <div class="operation-actions">
        ${state.ready ? '<button class="btn primary" type="submit" value="enable">测试并启用</button>' : ''}
        ${state.configured ? '<button class="btn caution" type="submit" value="disable">关闭并删除密钥</button>' : ''}
      </div>
    </form>`);
}

function applicationPager() {
  const {page:p=1, size=20, total=0, pages=1} = board.pagination || {};
  const index = (p-1)*size;
  const link = (target, label, disabled=false) => `<button type="button" class="btn small secondary" data-act="list-page" data-id="${target}"
    ${target===p ? 'aria-current="page"' : ''} ${disabled?'disabled':''}>${label}</button>`;
  const first = Math.max(1, Math.min(p-2,pages-4));
  const nums = Array.from({length:Math.min(pages,5)}, (_,i)=>link(first+i,first+i));
  return `<div class="table-footer pager">
    <span>${total ? `${index+1}–${Math.min(index+size,total)} 条，` : ''}共 ${total} 条</span>
    <label>每页 <select id="list-size">${[10,20,50].map(n=>`<option ${size===n?'selected':''}>${n}</option>`).join('')}</select> 条</label>
    <nav aria-label="申请列表翻页">${link(p-1,'上一页',p===1)}
      <span class="page-nums">${nums.join('')}</span><span>${p} / ${pages}</span>
      ${link(p+1,'下一页',p===pages)}</nav></div>`;
}

function trendChart(days) {
  const width = 620, height = 154, dx = width / (days.length-1);
  const max = Math.max(2,...days.flatMap(d=>[d.received,d.completed]));
  const ceiling = Math.ceil(max/2)*2;
  const y = v => height - v * height / ceiling;
  const points = key => days.map((d,i)=>`${i*dx},${y(d[key])}`).join(' ');
  const series = key => `<g class="line-${key}"><polyline points="${points(key)}" fill="none" stroke-width="3" stroke-linejoin="round"/>
    ${days.map((d,i)=>`<circle cx="${i*dx}" cy="${y(d[key])}" r="${period===7?4:2}" stroke-width="2" fill="white"/>`).join('')}</g>`;
  const labels = days.map((d,i)=>i===days.length-1 || i%(period===7?1:6)===0
    ? `<text x="${i*dx}" y="180" text-anchor="middle">${d.date.slice(5).replace('-','/')}</text>` : '').join('');
  return `<svg class="trend-chart" viewBox="-44 -14 692 204" role="img" aria-label="近${period}天申请和领卡数量，详细数字见下方每日数据">
    ${[0,ceiling/2,ceiling].map(v=>`<path stroke="#dce6f4" stroke-dasharray="5 4" d="M0 ${y(v)}h620"/><text x="-10" y="${y(v)+5}" text-anchor="end">${v}</text>`).join('')}
    ${series('received')}${series('completed')}${labels}
    ${days.map((d,i)=>`<rect x="${i*dx-Math.min(dx/2,22)}" y="-10" width="${Math.min(dx,44)}" height="176" fill="transparent"><title>${d.date}　申请 ${d.received}　领卡 ${d.completed}</title></rect>`).join('')}
  </svg>`;
}

function statisticsView() {
  const top = heading('SERVICE REPORT','数据统计', metrics ? `按北京时间统计，更新于 ${stamp(metrics.updated)}，不受列表筛选影响。` : '查看补办申请与办理情况。',
    user?.role === 'admin' ? `<button class="btn secondary" type="button" data-act="refresh">${icon('refresh',17)} 刷新数据</button>` : '');
  if (user?.role !== 'admin') return top + adminLoginPrompt();
  if (!metrics) return top + '<p>暂时无法读取统计，请刷新重试。</p>';
  const m = metrics, days = m.daily.slice(-period);
  const sum = key => days.reduce((n,d)=>n+d[key],0);
  const cards = [
    ['今日申请',m.today,'份','今日已领卡 '+days.at(-1).completed+' 份'],
    ['本月申请',m.month,'份','累计申请 '+m.total+' 份'],
    ['累计完成率',m.completion,'%','已领卡 '+m.states.completed+' 份 / 全部申请'],
    ['平均办理时长',m.hours,'小时','已领卡申请从提交到领取的用时'],
    ['学生满意度',m.satisfaction,'%','4 至 5 星占比 · '+m.ratings+' 条评价'+(m.score===null?'':` · 均分 ${m.score}`)]
  ];
  const states = ['pending','approved','scheduled','completed','rejected','withdrawn','closed'];
  return top + `<section class="metric-grid">${cards.map(([title,value,unit,note])=>`<div class="panel metric"><h2>${title}</h2><strong>${value??'—'}<small>${value===null?'':unit}</small></strong><p>${note}</p></div>`).join('')}</section>
    <div class="reports"><section class="panel report">
      <div class="report-head"><h2>补办趋势</h2><div>${[7,30].map(n=>`<button type="button" data-act="period" data-id="${n}" aria-pressed="${n===period}">近 ${n} 天</button>`).join('')}</div></div>
      <div class="report-legend"><span>提交申请 <b>${sum('received')}</b></span><span>完成领卡 <b>${sum('completed')}</b></span></div>
      ${trendChart(days)}
      <details class="daily"><summary>查看每日数据</summary><div><table><thead><tr><th>日期</th><th>申请</th><th>领卡</th></tr></thead><tbody>
      ${[...days].reverse().map(d=>`<tr><td>${d.date}</td><td>${d.received}</td><td>${d.completed}</td></tr>`).join('')}</tbody></table></div></details>
    </section><section class="panel report">
      <div class="report-head"><h2>申请状态分布</h2><span>累计 ${m.total} 份</span></div>
      <div class="state-bars">${states.map(k=>`<button type="button" data-act="state-list" data-status="${k}"><span>${statusLabel[k]}</span>
        <progress max="${m.total||1}" value="${m.states[k]}" aria-label="${statusLabel[k]}"></progress><b>${m.states[k]}</b></button>`).join('')}</div>
      <p>点击状态可查看对应申请</p></section></div>`;
}

function adminView() {
  const actions = user?.role === 'admin' ? `<div class="operation-actions">
    <button class="btn secondary" type="button" data-act="refresh">${icon('refresh',18)} 刷新列表</button>
    ${isSuper() ? `<button class="btn secondary" type="button" data-act="open-roster">学籍名单</button>
    <button class="btn secondary" type="button" data-act="open-model">客服设置</button>
    <button class="btn caution" type="button" data-act="confirm-clear-applications" ${board.counts.all ? '' : 'disabled'}>清空申请记录</button>` : ''}
  </div>` : '';
  const top = heading('CARD SERVICE ADMIN','饭卡补办工作台',user?.role==='admin' ? `${roleTitle()} · ${user.username}` : '审核申请、安排取卡，并跟进改期、逾期和学生反馈。',actions);
  if (user?.role !== 'admin') return top + adminLoginPrompt();
  const tiles = [['pending','待审核','clock','amber'],['reschedule_pending','待处理改期','calendar','blue'],['overdue','逾期未领','diamond','red'],['feedback_pending','待回复评价','heart','violet']];
  const choices = [['','全部'],['pending','待审核'],['approved','待安排'],['scheduled','待领取'],['reschedule_pending','待处理改期'],['overdue','逾期未领'],['completed','已完成'],['feedback_pending','待回复评价'],['rejected','未通过'],['withdrawn','已撤回'],['closed','已关闭']];
  return top + `<section class="stats" aria-label="申请统计">${tiles.map(([id,label,glyph,tone])=>`<button class="panel stat" type="button" data-act="filter" data-status="${id==='all'?'':id}"><span class="tile-icon ${tone}">${icon(glyph,22)}</span><span><small>${label}</small><strong>${h(board.counts[id] ?? 0)}</strong></span>${icon('chev',17)}</button>`).join('')}</section><section class="panel admin-panel" aria-labelledby="admin-list-title"><div class="admin-toolbar"><div><h2 id="admin-list-title">补办申请列表</h2><p>按状态筛选，或搜索学生信息与申请编号。</p></div><form id="search-form" class="search-form" role="search"><label class="search-field">${icon('search',18)}<input aria-label="搜索学号、姓名或申请编号" name="q" type="search" maxlength="80" value="${h(filters.q)}" placeholder="学号、姓名或申请编号"></label><button type="submit" class="btn secondary">搜索</button>${filters.q ? '<button type="button" class="btn secondary" data-act="clear-search">清除</button>' : ''}</form></div><div class="filter-row" aria-label="按状态筛选">${choices.map(([v,t])=>`<button type="button" class="filter ${v===filters.status?'selected':''}" aria-pressed="${v===filters.status}" data-act="filter" data-status="${v}">${t} <span>${h(board.counts[v || 'all'] ?? 0)}</span></button>`).join('')}</div>
    ${board.applications.length ? `<div class="table-wrap"><table><thead><tr><th>申请编号</th><th>学生</th><th>补办理由</th><th>提交时间</th><th>状态</th><th>操作</th></tr></thead><tbody>${board.applications.map(a=>`<tr><td class="mono">${h(a.number)}</td><td><strong>${h(a.student_name)}</strong><small class="mono">${h(a.student_no)}</small><small>${h(a.class_name)}</small></td><td class="reason-cell">${h(applicationReason(a))}</td><td class="mono">${stamp(a.created_at)}</td><td>${statusMark(currentStatus(a))}</td><td><button class="text-link" type="button" data-act="detail" data-id="${h(a.id)}">${adminTask(a)} ${icon('chev',16)}</button></td></tr>`).join('')}</tbody></table></div>` : empty('search','没有符合条件的申请','请更换筛选条件或搜索关键词。')}
    ${applicationPager()}</section>`;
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
  const views = {home, apply:applyView, applications:applicationsView, messages:messagesView, support:supportView, admin:adminView, 'admin-stats':statisticsView, 'admin-support':adminSupportView, 'admin-logs':logView, 'admin-manage':managementView};
  if (current === 'support' || isAdminPage(current)) closeSupportPopup(false);
  app.innerHTML = layout(views[current](), current);
  if (current === 'home') loadHeadlines();
  document.title = `${pageTitles[current]} · 饭卡通`;
  if (!supportPopup.open) resetSupportRead();
  if (current === 'support' || current === 'admin-support') loadSupport();
}
async function refresh({openGate = false, focus = false} = {}) {
  const current = page(), id = ++ticket;
  try {
    logData = null;
    if (current === 'admin-logs' && isSuper()) {
      const params = new URLSearchParams({page:logPage, ...logFilter});
      const data = await request(`/api/admin/logs?${params}`);
      if (id !== ticket) return;
      logData = data;
      logPage = data.page;
    } else if (current === 'admin-manage' && isSuper()) {
      managementData = null;
      if (managementTab === 'news' || managementTab === 'accounts') {
        const accounts = managementTab === 'accounts';
        const params = new URLSearchParams({page:managePage, ...(accounts ? accountFilter : {})});
        const data = await request(`/api/admin/${accounts?'accounts':'announcements'}?${params}`);
        if (id !== ticket) return;
        managementData = data;
        managePage = data.page;
      }
    } else if (current === 'admin-stats' && user?.role === 'admin') {
      const result = await request('/api/admin/statistics');
      if (id !== ticket) return;
      metrics = result;
    } else if (current === 'admin' && user?.role === 'admin') {
      const params = new URLSearchParams({page:filters.page, size:filters.size});
      if (filters.status) params.set('status', filters.status);
      if (filters.q) params.set('q', filters.q);
      const data = await request(`/api/admin/applications?${params}`);
      if (id !== ticket) return;
      board = data;
      filters.page = data.pagination?.page || 1;
    } else if (user?.role === 'student' && !isAdminPage(current) && current !== 'support') {
      const data = await request('/api/student/dashboard');
      if (id !== ticket) return;
      dashboard = data;
    }
  } catch (e) {
    if (id !== ticket || changingSession === 'logout') return;
    if (e.status === 401) {
      user = null;
      dashboard = {applications:[],notifications:[],unread:0};
      board = {applications:[],counts:{}};
      closeModal();
      flash(isAdminPage(current) ? '请重新登录管理后台。' : '学生登录已过期，请重新登录。', true);
    } else { flash(e.message, true); }
  }
  if (id !== ticket) return;
  render(current);
  if (focus) { document.querySelector('#main-content').focus({preventScroll:true}); window.scrollTo(0,0); }
  if (openGate && !user && ['apply','applications','messages'].includes(current)) accountLogin('student');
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
  if (submitting || changingSession) return;
  const values = dataFrom(form);
  if (form.id === 'account-filter') {
    accountFilter = {q:values.q.trim(),filter:values.filter};
    managePage = 1; await refresh(); return;
  }
  if (form.id === 'audit-filter') { logFilter = values; logPage = 1; await refresh(); return; }
  if (form.id === 'search-form') { filters.page = 1; filters.q = values.q.trim(); await refresh(); return; }
  formError(form,'');
  const button = e.submitter || form.querySelector('[type=submit]');
  if (button) button.disabled = true;
  submitting = true;
  const accountForm = ['login-form','register-form','password-form'].includes(form.id);
  if (accountForm) changingSession = 'login';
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
      case 'password-form': {
        const {confirm_password, ...payload} = values;
        if (payload.password !== confirm_password) { formError(form,'两次输入的新密码不一致。'); break; }
        const role = user?.role || 'student';
        await request('/api/password/' + form.dataset.mode, payload);
        user = null;
        dashboard = {applications:[],notifications:[],unread:0};
        board = {applications:[],counts:{}};
        managementData = metrics = null;
        announceSessionChange();
        await refresh();
        accountLogin(role);
        dialog.querySelector('.modal-header p').textContent = '密码已更新，请使用新密码登录。';
        break;
      }
      case 'issue-form': {
        const registration = form.dataset.kind === 'registration';
        const endpoint = registration ? '/api/admin/registration-code' : '/api/admin/reset-code';
        const {code, expires_at} = await request(endpoint, {...values, verified:!!values.verified});
        if (!form.isConnected || !dialog.open || !isSuper()) break;
        const instructions = registration
          ? `有效期至 ${expires_at}（北京时间）。学生在「学生注册」填写相同的学号、姓名和班级，输入此码完成注册。`
          : '10 分钟内有效，仅能使用一次。学生在登录页选择「忘记密码」后输入学号和重置码，自行设置新密码。';
        modal(`${modalHead(registration ? '注册码已签发' : '重置码已签发','请当面交给学生本人，关闭后无法再次查看。','shield')}
          <div class="modal-body stack"><output class="reset-secret">${h(code)}</output>
          <p>${h(instructions)}</p>
          <button type="button" class="btn primary" data-act="close">已交给本人，关闭</button></div>`);
        break;
      }
      case 'news-form': case 'withdraw-form': {
        const payload = {id:Number(form.dataset.id), version:Number(form.dataset.version), status:button.value};
        if (form.id === 'news-form') Object.assign(payload, values, {pinned:!!values.pinned});
        await request('/api/admin/announcements',payload);
        closeModal();
        flash(({draft:'草稿已保存。',published:'公告已发布到首页。',withdrawn:'已从首页撤下公告。'})[payload.status]);
        managePage = 1;
        await refresh();
        break;
      }
      case 'login-form': case 'register-form': {
        const registering = form.id === 'register-form';
        const role = registering ? 'student' : form.dataset.role;
        let data;
        if (registering) {
          const {confirm_password, ...account} = values;
          const fields = [account.student_no, account.name, account.class_name].map(v=>v.trim().toLowerCase());
          if (new Set(fields).size !== 3 || /[0-9]/.test(account.name)) {
            formError(form,'请分别填写学号、学生姓名和班级，姓名不能含数字。');
            break;
          }
          if (account.password !== confirm_password) {
            formError(form,'两次输入的密码不一致。');
            break;
          }
          data = await request('/api/register', account);
        } else {
          data = await request('/api/login', {...values, username:values.username.trim(), role});
        }
        user = data.user;
        announceSessionChange();
        dashboard = {applications:[],notifications:[],unread:0};
        board = {applications:[],counts:{}};
        filters = {status:'',q:'',page:1,size:20}; metrics = null;
        closeModal(); flash(registering ? '注册成功，已登录。' : '登录成功。');
        if (role === 'admin' && !isAdminPage(page())) route('admin');
        else if (role === 'student' && isAdminPage(page())) route('home');
        else await refresh();
        break;
      }
      case 'support-send': case 'support-popup-send': {
        const admin = form.id === 'support-send' && page() === 'admin-support';
        if (admin && !support.selected) break;
        const endpoint = admin ? `/api/admin/support/${support.selected}` : '/api/support';
        if (values.allow_ai) values.allow_ai = true;
        button.textContent = '发送中…';
        try { await updateSupportConversation(form, admin, endpoint, values, true); }
        finally { button.innerHTML = '发送' + icon('arrow',16); }
        break;
      }
      case 'apply-form': {
        await request('/api/apply', values);
        flash('申请已提交，可在「我的申请」查看进度。'); route('applications'); break;
      }
      case 'model-form': {
        const action = button.value;
        if (action === 'disable' && !confirm('确认停用 DeepSeek 并删除已保存的密钥？')) break;
        if (action === 'enable' && !values.key?.trim()) throw new Error('请填写 DeepSeek API Key。');
        const old = button.textContent;
        button.textContent = action === 'enable' ? '测试中…' : '关闭中…';
        try {
          const state = await request('/api/admin/model', {action,password:values.password,...(action==='enable'?{key:values.key.trim()}:{})});
          if (dialog.open && form.isConnected) modelDialog(state);
          flash(state.enabled ? '测试成功，已启用 DeepSeek 辅助匹配。' : '已停用 DeepSeek 并删除密钥。');
        } finally { form.reset(); button.textContent = old; }
        break;
      }
      case 'roster-form': {
        await saveRoster(form, button, values);
        break;
      }
      case 'delete-account-form': {
        if (!isSuper()) break;
        await request('/api/admin/accounts/delete',{id:Number(form.dataset.id),...values});
        if (form.isConnected) closeModal();
        flash(values.close_version ? '账号已删除，在办申请已关闭。' : '账号已删除。');
        await refresh();
        break;
      }
      case 'clear-applications-form': {
        const {cleared} = await request('/api/admin/applications/clear', {
          confirmation:values.confirmation, through:form.dataset.through, count:Number(form.dataset.count), password:values.password,
        });
        closeModal();
        filters = {status:'',q:'',page:1,size:20}; metrics = null;
        flash(cleared ? `已清空 ${cleared} 条申请记录。` : '这些申请记录已清空。');
        await refresh();
        break;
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
    const wrongLogin = form.id === 'login-form' && err.status === 401;
    formError(form, wrongLogin ? '请检查登录身份、账号和密码。可在下方切换登录身份。' : err.message);
  } finally {
    if (button) button.disabled = false;
    if (accountForm) changingSession = null;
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
      case 'forgot-password': passwordDialog(true); break;
      case 'change-password': passwordDialog(false); break;
      case 'issue-registration': issueDialog(true); break;
      case 'issue-code': issueDialog(); break;
      case 'retry-news': await loadHeadlines(); break;
      case 'public-news': await showNews(1,id); break;
      case 'news-page': await showNews(Number(id)); break;
      case 'log-page': logPage = Number(id); await refresh({focus:true}); break;
      case 'reset-logs': logFilter = {actor:'',action:''}; logPage = 1; await refresh(); break;
      case 'delete-account':
        if (managementTab === 'accounts') deleteAccountDialog(managementData?.items.find(row=>String(row.id)===id));
        break;
      case 'reset-accounts':
        accountFilter={filter:'all',q:''}; managePage=1; await refresh(); break;
      case 'manage-tab': managementTab = id; managePage = 1; await refresh(); break;
      case 'manage-page': managePage = Number(id); await refresh({focus:true}); break;
      case 'edit-news': case 'withdraw-news': {
        const item = managementData?.items.find(row=>String(row.id)===id);
        if (id && !item) break;
        if (act==='edit-news') editNews(item);
        else modal(`${modalHead('撤下公告','撤下后首页将不再显示，可以编辑后重新发布。','bell')}
          <form class="modal-body stack" id="withdraw-form" data-id="${item.id}" data-version="${item.version}">
          <p>${h(item.title)}</p>${inlineError}<div class="operation-actions">
          <button type="button" class="btn secondary" data-act="close">取消</button>
          <button type="submit" value="withdrawn" class="btn caution">确认撤下</button></div></form>`);
        break;
      }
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
        if (changingSession) break;
        btn.disabled = true;
        changingSession = 'logout';
        try {
          await request('/api/logout',{});
          announceSessionChange();
          const landing = (demoSite ? '/demo/' : '/') + (isAdminPage(page()) ? 'admin/' : '');
          if (location.pathname === landing) {
            history.replaceState(null, '', landing);
            location.reload();
          } else {
            location.replace(landing);
          }
        } catch (err) {
          btn.disabled = false;
          changingSession = null;
          throw err;
        }
        break;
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
      case 'period':
        period = Number(id); render('admin-stats');
        app.querySelector(`[data-act="period"][data-id="${id}"]`)?.focus({preventScroll:true}); break;
      case 'state-list':
        filters = {...filters,status,q:'',page:1}; route('admin'); break;
      case 'list-page':
        filters.page = Number(id); await refresh();
        app.querySelector('.admin-panel')?.scrollIntoView({block:'start'}); break;
      case 'filter': filters.page = 1; filters.status = status; await refresh(); break;
      case 'clear-search': filters.page = 1; filters.q = ''; await refresh(); break;
      case 'refresh': await refresh(); break;
      case 'open-model': {
        if (isSuper()) modelDialog(await request('/api/admin/model'));
        break;
      }
      case 'open-roster': {
        const status = await request(rosterEndpoint);
        if (user?.role === 'admin') rosterDialog(status);
        break;
      }
      case 'confirm-clear-applications': {
        const count = board.counts.all, through = board.clear_through;
        if (user?.role !== 'admin' || !count || !through) break;
        modal(`${modalHead('清空申请记录', '', 'info')}
          <form id="clear-applications-form" class="modal-body stack" data-through="${h(through)}" data-count="${h(count)}">
            <p>将永久删除当前站点的 <strong>${h(count)} 条补办申请</strong>及其办理记录、通知、改期和评价。操作包含所有状态，不受当前筛选影响。</p>
            <label class="field"><span>请输入「清空」确认</span><input name="confirmation" pattern="清空" maxlength="2" autocomplete="off" required autofocus></label>
            <label class="field"><span>管理员密码</span><input name="password" type="password" autocomplete="section-admin current-password" maxlength="128" required></label>
            <p class="form-error" role="alert" hidden></p>
            <div class="operation-actions"><button class="btn secondary" type="button" data-act="close">取消</button><button class="btn caution" type="submit">确认清空</button></div>
          </form>`);
        break;
      }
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
app.addEventListener('change', async e => {
  if (e.target.id !== 'list-size') return;
  filters.page = 1;
  filters.size = Number(e.target.value);
  await refresh();
  app.querySelector('.admin-panel')?.scrollIntoView({block:'start'});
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
window.addEventListener('focus', () => {
  checkSession(true);
  if (!dialog.open && user?.role !== 'student') loadHeadlines();
});
window.addEventListener('pageshow', e => { if (e.persisted) checkSession(); });
window.addEventListener('storage', e => {
  if (e.key === sessionSignal && !document.hidden) checkSession();
});
setInterval(() => {
  if (!document.hidden && !dialog.open && !user && page()==='home') loadHeadlines();
}, 60000);
setInterval(() => { if (user?.role==='student' && !document.hidden && !dialog.open && !supportPopup.open && ['home','messages'].includes(page()) && !app.contains(document.activeElement)) refresh(); }, 30000);
setInterval(() => { if (!document.hidden && !submitting) loadSupport(); }, 6000);
async function start() {
  try {
    const session = await request('/api/session'); user = session.user; demo = session.demo === true;
    rosterEnabled = session.roster_enabled === true;
    registrationCodeRequired = session.registration_code_required !== false;
    sessionReady = true;
    await refresh();
  } catch (err) {
    app.innerHTML = `<div class="boot"><p>${h(err.message)}</p><button type="button" class="btn primary" id="retry">重新连接</button></div>`;
    app.querySelector('#retry').addEventListener('click', start, {once:true});
  }
}
start();
