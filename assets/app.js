'use strict';

const pendingRequests = new Map();
const state = { user: null, csrf: '', activeId: 0, aiMode: 'demo', page: 'dashboard', busy: false };
const pageNames = { dashboard:'Tổng quan',chat:'Trò chuyện AI',history:'Lịch sử hội thoại',context:'Quản lý ngữ cảnh',session:'Trạng thái Session',guide:'Giới thiệu đề tài' };
const $ = (id) => document.getElementById(id);
const escapeHTML = (s) => String(s ?? '').replace(/[&<>"']/g, ch => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[ch]));
const niceTime = (s) => { if (!s) return '—'; const d = new Date(String(s).replace(' ','T')); return Number.isNaN(d.getTime()) ? String(s) : new Intl.DateTimeFormat('vi-VN',{dateStyle:'short',timeStyle:'short'}).format(d); };
const countFmt = (n) => new Intl.NumberFormat('vi-VN').format(Number(n) || 0);
const iconAvatar = (s) => String(s || 'U').trim().charAt(0).toUpperCase();
function toast(msg, error=false) {
  const box=$('toast'); box.textContent=msg; box.className='toast show'+(error?' error':'');
  clearTimeout(toast._timer); toast._timer=setTimeout(()=>box.classList.remove('show'),4000);
}
async function api(action, data, query='') {
  const isPost = data !== undefined;
  const response = await fetch(`api.php?action=${encodeURIComponent(action)}${query}`, {
    method:isPost?'POST':'GET',credentials:'same-origin',cache:'no-store',
    headers: isPost ? {'Content-Type':'application/json','X-CSRF-Token':state.csrf} : {},
    body: isPost ? JSON.stringify(data) : undefined
  });
  let res;
  try { res=await response.json(); } catch { throw new Error('Máy chủ trả về dữ liệu không đúng định dạng. Kiểm tra đường dẫn localhost và PHP.'); }
  if (!res.success) {
    if (['UNAUTHORIZED','SESSION_EXPIRED','CSRF_ERROR'].includes(res.code)) {
      state.user=null;state.activeId=0;pendingRequests.clear();
      try { const fresh=await fetch('api.php?action=auth_status',{credentials:'same-origin',cache:'no-store'}).then(r=>r.json()); state.csrf=fresh.csrf_token||''; } catch { state.csrf=''; }
      showAuth('login',res.message);
    }
    const e = new Error(res.message||'Có lỗi xảy ra.'); e.code=res.code; throw e;
  }
  return res;
}
function safeRun(fn) { Promise.resolve().then(fn).catch(e => { toast(e.message,true); if ($('pageContent')) $('pageContent').insertAdjacentHTML('afterbegin',`<div class="notice error-notice">${escapeHTML(e.message)}</div>`); }); }
function showAuth(mode='login', issue='') {
  $('appShell').hidden=true; $('authScreen').hidden=false;
  const registration=mode==='register';
  $('authScreen').innerHTML=`<div class="auth-glow"></div><div class="auth-wrap"><section class="auth-intro">
    <div class="hero-brand"><span>✦</span> ContextAI</div><div class="eyebrow light">ĐỒ ÁN CHỦ ĐỀ 17</div>
    <h1>Ngữ cảnh liền mạch.<br><em>Cuộc trò chuyện thông minh.</em></h1>
    <p>Khám phá cách PHP Session và MySQL phối hợp để quản lý trạng thái người dùng, lưu lịch sử và kiểm soát cửa sổ ngữ cảnh của AI.</p>
    <div class="auth-feature"><span>✓</span> Đăng nhập &amp; quản lý Session</div><div class="auth-feature"><span>✓</span> Lưu hội thoại trong MySQL</div><div class="auth-feature"><span>✓</span> Context Window dạng sliding window</div>
    </section><section class="auth-card"><div class="auth-card-mark">✦</div><span class="eyebrow">CHÀO MỪNG ĐẾN CONTEXTAI</span>
    <h2>${registration?'Tạo tài khoản':'Đăng nhập hệ thống'}</h2><p>${registration?'Tạo không gian lưu hội thoại riêng của bạn.':'Tiếp tục khám phá ứng dụng quản lý hội thoại.'}</p>
    ${issue?`<div class="notice error-notice">${escapeHTML(issue)}</div>`:''}
    <form id="authForm">${registration?`<label>Họ và tên<input name="full_name" maxlength="100" autocomplete="name" placeholder="Nhập họ và tên" required></label>`:''}
      <label>Địa chỉ Email<input name="email" type="email" autocomplete="email" placeholder="email@example.com" required></label>
      <label>Mật khẩu<input name="password" type="password" minlength="6" autocomplete="${registration?'new-password':'current-password'}" placeholder="Nhập mật khẩu" required></label>
      <button type="submit" class="primary-btn full">${registration?'Đăng ký ngay':'Đăng nhập'} <span>→</span></button>
    </form><div class="auth-switch">${registration?'Đã có tài khoản?':'Chưa có tài khoản?'} <button id="switchAuth">${registration?'Đăng nhập':'Đăng ký'}</button></div>
    <div class="demo-box"><b>◈ Tài khoản demo có sẵn</b><span>Email: <strong>demo@contextai.local</strong></span><span>Mật khẩu: <strong>demo123</strong></span><button id="fillDemo" type="button">Điền tài khoản mẫu ↗</button></div>
  </section></div>`;
  $('switchAuth').onclick=()=>showAuth(registration?'login':'register');
  $('fillDemo').onclick=()=>{ if(registration){showAuth('login');} $('authForm').elements.email.value='demo@contextai.local'; $('authForm').elements.password.value='demo123';};
  $('authForm').onsubmit=async(e)=>{
    e.preventDefault(); const submit=e.currentTarget.querySelector('[type=submit]'); submit.disabled=true;
    try { const d=Object.fromEntries(new FormData(e.currentTarget)); const res=await api(registration?'register':'login',d);
      state.user=res.user; state.csrf=res.csrf_token; state.activeId=0; pendingRequests.clear(); openApp(); toast(res.message);
    } catch (err) { toast(err.message,true); } finally {submit.disabled=false;}
  };
}
function openApp() {
  $('authScreen').hidden=true; $('appShell').hidden=false;
  $('sideAvatar').textContent=iconAvatar(state.user.full_name);$('topAvatar').textContent=iconAvatar(state.user.full_name);
  $('sideName').textContent=state.user.full_name;$('sideEmail').textContent=state.user.email;
  $('modeChip').textContent=state.aiMode==='ai'?'✦ AI thật đã cấu hình':'◌ Chế độ demo';
  $('modeChip').classList.toggle('real',state.aiMode==='ai');
  setPage('dashboard');
}
function setPage(page) {
  if(!state.user || !pageNames[page]) return;
  state.page=page;
  $('pageTitle').textContent=pageNames[page];$('breadcrumbTitle').textContent=pageNames[page];
  document.querySelectorAll('.nav-item').forEach(b=>b.classList.toggle('active',b.dataset.page===page));
  $('sidebar').classList.remove('open');
  $('pageContent').innerHTML='<div class="loading-panel">Đang tải dữ liệu...</div>';
  const renders={dashboard:loadDashboard,chat:loadChat,history:loadHistory,context:loadContext,session:loadSession,guide:loadGuide};
  safeRun(renders[page]);
}
function statCard(icon,label,val,foot,shade='blue') {
  return `<article class="stat-card"><div class="stat-heading"><span>${escapeHTML(label)}</span><div class="stat-icon ${shade}">${icon}</div></div><strong>${countFmt(val)}</strong><small>${escapeHTML(foot)}</small></article>`;
}
function convCard(c, type='full') {
  const n=Number(c.message_count)||0;
  return `<div class="conversation-card" data-id="${Number(c.id)}"><div class="conversation-icon">◈</div><div class="conversation-info"><strong>${escapeHTML(c.title)}</strong>
    <p>${escapeHTML(c.preview || 'Chưa có tin nhắn — mở để bắt đầu trò chuyện.')}</p><small>${niceTime(c.updated_at)} · ${countFmt(n)} tin nhắn</small></div>
    <div class="conversation-actions"><button class="small-btn open-conv" data-id="${Number(c.id)}">Mở ↗</button>
    ${type==='full'?`<button class="icon-small rename-conv" data-id="${Number(c.id)}" title="Đổi tên">✎</button><button class="icon-small danger-text delete-conv" data-id="${Number(c.id)}" title="Xóa">✕</button>`:''}</div></div>`;
}
async function loadDashboard() {
  const res=await api('dashboard'); if(state.page!=='dashboard')return;
  const stats=res.stats||{};
  $('pageContent').innerHTML=`<div class="welcome-banner"><div><div class="eyebrow light">WORKSPACE / TỔNG QUAN</div><h2>Chào mừng, ${escapeHTML(state.user.full_name)} 👋</h2><p>Quản lý các cuộc trò chuyện và theo dõi cách AI sử dụng ngữ cảnh.</p><button class="white-btn" id="dashboardNew">＋ Bắt đầu hội thoại mới</button></div><div class="welcome-orbit"><div class="orbit outer"></div><div class="orbit inner"></div><div class="orbit-core">✦</div><span class="orbit-dot dot-one"></span><span class="orbit-dot dot-two"></span></div></div>
    <div class="stats-grid">${statCard('◈','Cuộc trò chuyện',stats.conversations,'Đã lưu trong MySQL')}${statCard('☰','Tổng tin nhắn',stats.messages,'Gồm người dùng và trợ lý','green')}${statCard('◎','Lần tạo ngữ cảnh',stats.context_requests,'Bản ghi theo dõi cửa sổ','orange')}${statCard('◉','Session đang chọn',stats.active_conversation_id?'1':'0',stats.active_conversation_id?'Hội thoại #'+stats.active_conversation_id:'Chưa chọn hội thoại','purple')}</div>
    <div class="dashboard-grid"><section class="panel"><div class="panel-heading"><div><h3>Hội thoại gần đây</h3><p>Lịch sử được lưu riêng cho mỗi tài khoản</p></div><button class="text-link" id="viewAll">Xem tất cả ↗</button></div>
    <div class="conversation-list">${res.conversations.length?res.conversations.map(c=>convCard(c,'brief')).join(''):'<div class="empty-state">Chưa có cuộc trò chuyện. Hãy tạo cuộc trò chuyện đầu tiên!</div>'}</div></section>
    <section class="panel learning-panel"><div class="panel-heading"><div><h3>Luồng hoạt động</h3><p>Cốt lõi của đề tài 17</p></div></div><div class="step-item"><span>01</span><div><b>PHP Session</b><p>Nhớ người dùng và cuộc trò chuyện đang mở.</p></div></div><div class="step-item"><span>02</span><div><b>MySQL Database</b><p>Lưu tin nhắn, ghi nhớ và lịch sử dài hạn.</p></div></div><div class="step-item"><span>03</span><div><b>Context Window</b><p>Chọn các tin nhắn mới nhất trong ngân sách token ước tính.</p></div></div><div class="info-strip">${state.aiMode==='ai'?'✦ Đã cấu hình AI; kết nối được kiểm tra khi gửi tin.':'🧪 Hiện ở chế độ demo: không giả lập rằng AI thật đã trả lời.'}</div></section></div>`;
  $('dashboardNew').onclick=()=>safeRun(createConversation);
  $('viewAll').onclick=()=>setPage('history'); bindOpenButtons();
}
async function createConversation() {
  const res=await api('create_conversation',{}); state.activeId=Number(res.active_conversation_id); setPage('chat');
}
async function chooseConversation(id) {
  const res=await api('select_conversation',{conversation_id:id}); state.activeId=Number(res.active_conversation_id); setPage('chat');
}
function bindOpenButtons() {document.querySelectorAll('.open-conv').forEach(el=>el.onclick=()=>safeRun(()=>chooseConversation(Number(el.dataset.id))));}
async function loadHistory() {
  const res=await api('conversations');if(state.page!=='history')return;
  $('pageContent').innerHTML=`<div class="section-lead"><div><h2>Lịch sử hội thoại</h2><p>Toàn bộ dữ liệu lưu trong MySQL, không mất khi đóng trình duyệt hoặc đăng xuất.</p></div><button class="primary-btn" id="historyNew">＋ Hội thoại mới</button></div>
    <section class="panel"><div class="table-toolbar"><div><h3>Danh sách cuộc trò chuyện <span class="counter">${res.conversations.length}</span></h3></div><input id="historySearch" class="search-input" placeholder="Tìm theo tiêu đề..." aria-label="Tìm hội thoại"></div>
    <div id="historyList" class="conversation-list spaced">${res.conversations.length?res.conversations.map(c=>convCard(c)).join(''):'<div class="empty-state">Chưa có dữ liệu hội thoại.</div>'}</div></section>`;
  $('historyNew').onclick=()=>safeRun(createConversation);
  $('historySearch').oninput=()=>{
    const q=$('historySearch').value.trim().toLocaleLowerCase('vi-VN');
    document.querySelectorAll('#historyList .conversation-card').forEach(card=>{
      const title=card.querySelector('.conversation-info strong').textContent.toLocaleLowerCase('vi-VN');
      card.hidden=!title.includes(q);
    });
  };
  bindOpenButtons();
  document.querySelectorAll('.rename-conv').forEach(btn=>btn.onclick=()=>safeRun(async()=>{
    const id=Number(btn.dataset.id);const current=res.conversations.find(c=>Number(c.id)===id);
    const title=window.prompt('Tên mới của cuộc trò chuyện:',current?.title||'');if(title===null)return;
    await api('rename_conversation',{conversation_id:id,title:title.trim()});toast('Đã đổi tên.');setPage('history');
  }));
  document.querySelectorAll('.delete-conv').forEach(btn=>btn.onclick=()=>safeRun(async()=>{
    const id=Number(btn.dataset.id);if(!window.confirm('Xóa vĩnh viễn cuộc trò chuyện này và toàn bộ tin nhắn?'))return;
    await api('delete_conversation',{conversation_id:id});if(state.activeId===id)state.activeId=0;toast('Đã xóa.');setPage('history');
  }));
}
function messageHTML(m) {
  const user=m.role==='user';
  const mode=m.response_mode==='demo'?' · Demo':m.response_mode==='sample'?' · Dữ liệu mẫu':m.response_mode==='ai'?' · AI':'';
  return `<article class="message-row ${user?'mine':''}" data-msg-id="${Number(m.id)}"><div class="message-avatar ${user?'user':'bot'}">${user?escapeHTML(iconAvatar(state.user.full_name)):'✦'}</div>
    <div class="message-stack"><div class="message-meta">${user?'Bạn':'ContextAI'+mode}<span>${niceTime(m.created_at)}</span></div><div class="message-bubble">${escapeHTML(m.content)}</div></div></article>`;
}
async function ensureSelected() {
  if(state.activeId) return true;
  const res=await api('conversations');
  if(res.conversations.length) { const id=Number(res.conversations[0].id);const chosen=await api('select_conversation',{conversation_id:id}); state.activeId=Number(chosen.active_conversation_id);return true; }
  return false;
}
function renderContextMini(c) {
  const pct=Math.min(100,Math.round(100*(c.used_tokens+c.output_reserve)/c.budget_tokens));
  return `<div class="context-meter"><div class="context-meter-head"><b>Ngân sách ngữ cảnh</b><span>${pct}%</span></div><div class="progress"><div style="width:${pct}%"></div></div><div class="meter-sub"><span>${countFmt(c.used_tokens)} đầu vào + ${countFmt(c.output_reserve)} dự trù / ${countFmt(c.budget_tokens)} token ước tính</span></div></div>
  <div class="mini-stat"><span>Tin nhắn trong khung</span><strong>${countFmt(c.included_count)} / ${countFmt(c.total_count)}</strong></div><div class="mini-stat"><span>Tin nhắn đã loại</span><strong>${countFmt(c.dropped_count)}</strong></div><div class="mini-stat"><span>Ghi nhớ ghim</span><strong>${countFmt(c.memory_tokens)} token ước tính</strong></div><div class="mini-stat"><span>Trích lược tự động</span><strong>${countFmt(c.summary_message_ids.length)} tin</strong></div><div class="mini-stat"><span>Tin bị rút gọn</span><strong>${countFmt(c.truncated_count)}</strong></div>`;
}
async function loadChat() {
  const exists=await ensureSelected();if(state.page!=='chat')return;
  if(!exists){
    $('pageContent').innerHTML=`<div class="chat-empty panel"><div class="empty-art">✦</div><h2>Cuộc trò chuyện bắt đầu từ đây</h2><p>Tạo cuộc trò chuyện mới để thử quản lý ngữ cảnh bằng PHP Session &amp; MySQL.</p><button id="startChat" class="primary-btn">＋ Bắt đầu trò chuyện</button></div>`;
    $('startChat').onclick=()=>safeRun(createConversation);return;
  }
  const id=state.activeId;
  const [mr, cr]=await Promise.all([api('messages',undefined,`&conversation_id=${id}`),api('context_preview',undefined,`&conversation_id=${id}`)]);
  if(state.page!=='chat'||state.activeId!==id)return;
  const c=mr.conversation, msgs=mr.messages;
  $('pageContent').innerHTML=`<div class="chat-topline"><div><h2>${escapeHTML(c.title)}</h2><p>Hội thoại #${id} · Nội dung được lưu trong MySQL</p></div><div class="toolbar-right"><button id="chatContext" class="secondary-btn">◎ Xem ngữ cảnh</button><button id="newChat" class="primary-btn">＋ Chat mới</button></div></div>
    <div class="chat-layout"><section class="chat-card"><div class="chat-card-head"><div class="chat-status-icon">✦</div><div><b>ContextAI Assistant</b><small>${state.aiMode==='ai'?'AI đã được cấu hình':'Demo minh họa quản lý hội thoại'}</small></div><span class="chat-online">● ${state.aiMode==='ai'?'AI':'DEMO'}</span></div>
    <div class="messages" id="messagesBox">${mr.has_more?'<div class="older-wrap"><button id="loadOlder" class="secondary-btn">↑ Tải tin nhắn cũ hơn</button></div>':''}
      ${msgs.length?msgs.map(messageHTML).join(''):'<div class="chat-welcome"><span>✦</span><h3>Xin chào! Bạn muốn trao đổi điều gì?</h3><p>Mỗi tin nhắn sẽ được ghi vào MySQL. Ngữ cảnh được chọn khi bạn gửi câu hỏi.</p></div>'}</div>
    <div class="compose-wrap"><form id="chatForm" class="compose-form"><textarea id="chatInput" placeholder="Nhập tin nhắn... (Enter để gửi, Shift+Enter để xuống dòng)" maxlength="1600" rows="2" required></textarea><button type="submit" class="send-btn" aria-label="Gửi tin nhắn">➤</button></form><div class="compose-caption"><span>Tối đa 1.600 ký tự / tin nhắn</span><span>${state.aiMode==='ai'?'Yêu cầu sẽ được gửi đến nhà cung cấp AI':'Mô phỏng, không gọi AI thật'}</span></div></div>
    </section><aside class="chat-side"><section class="panel context-side-panel"><div class="panel-heading"><div><h3>◉ Context Monitor</h3><p>Xem trước cửa sổ trượt</p></div></div>${renderContextMini(cr.context)}<button class="secondary-btn full" id="adjustContext">Điều chỉnh ngữ cảnh →</button></section>
    <section class="panel tip-panel"><span class="tip-mark">✧</span><h3>State &amp; Session</h3><p>Session nhớ hội thoại đang chọn. MySQL lưu tất cả tin nhắn, kể cả những tin đã nằm ngoài cửa sổ ngữ cảnh.</p><button class="text-link" id="sessionLink">Xem Session ↗</button></section></aside></div>`;
  const box=$('messagesBox');box.scrollTop=box.scrollHeight;
  $('chatContext').onclick=$('adjustContext').onclick=()=>setPage('context');
  $('newChat').onclick=()=>safeRun(createConversation);
  $('sessionLink').onclick=()=>setPage('session');
  if(mr.has_more)$('loadOlder').onclick=()=>safeRun(()=>loadOlderMessages(id));
  $('chatForm').onsubmit=(e)=>{e.preventDefault();safeRun(sendChat);};
  $('chatInput').onkeydown=(e)=>{if(e.key==='Enter'&&!e.shiftKey){e.preventDefault();$('chatForm').requestSubmit();}};
  const pending=msgs.length?msgs[msgs.length-1]:null;
  if(pending?.role==='user') {
    const retry=document.createElement('button');retry.className='secondary-btn retry-btn';retry.textContent='↻ Thử tạo lại câu trả lời';
    retry.onclick=()=>safeRun(async()=>{retry.disabled=true;try{await api('retry_response',{conversation_id:id,message_id:Number(pending.id)});toast('Đã tạo phản hồi.');if(state.page==='chat'&&state.activeId===id)setPage('chat');}catch(e){toast(e.message,true);retry.disabled=false;}});
    box.appendChild(retry);box.scrollTop=box.scrollHeight; $('chatInput').disabled=true;$('chatForm').querySelector('button').disabled=true;
  }
}
async function loadOlderMessages(id) {
  const box=$('messagesBox');const first=box.querySelector('[data-msg-id]');if(!first)return;
  const res=await api('messages',undefined,`&conversation_id=${id}&before=${Number(first.dataset.msgId)}`);
  if(state.page!=='chat'||state.activeId!==id)return;
  const oldHeight=box.scrollHeight;
  first.insertAdjacentHTML('beforebegin',res.messages.map(messageHTML).join(''));
  const button=$('loadOlder');if(button&&!res.has_more)button.closest('.older-wrap').remove();
  box.scrollTop=box.scrollHeight-oldHeight;
}
async function sendChat() {
  if(state.busy)return;
  const box=$('chatInput');const message=box?.value.trim();if(!message)return;
  const id=state.activeId;const owner=state.user?.id;const old=pendingRequests.get(id);const requestId=old?.message===message?old.requestId:crypto.randomUUID();pendingRequests.set(id,{message,requestId});
  const stillHere=()=>state.user?.id===owner&&state.page==='chat'&&state.activeId===id;
  state.busy=true;const send=$('chatForm').querySelector('button[type=submit]');send.disabled=true;
  box.disabled=true; const original=box.value; box.value='';
  try {
    await api('send_message',{conversation_id:id,message,request_id:requestId});pendingRequests.delete(id);if(stillHere())setPage('chat');
  } catch(e) {
    toast(e.message,true);
    if(['AI_ERROR','PENDING_REPLY'].includes(e.code)){pendingRequests.delete(id);if(stillHere())setPage('chat');}else if(stillHere()){box.value=original;box.disabled=false;send.disabled=false;}
  }finally{state.busy=false;}
}
async function loadContext() {
  const exists=await ensureSelected();if(state.page!=='context')return;
  if(!exists){ $('pageContent').innerHTML='<section class="panel empty-state">Chưa có hội thoại. Hãy tạo một cuộc trò chuyện trong mục Trò chuyện AI.</section>';return; }
  const id=state.activeId;const res=await api('context_preview',undefined,`&conversation_id=${id}`);
  if(state.page!=='context'||state.activeId!==id)return;
  const {conversation:c,context:w,last_log:log}=res;
  const keep=new Set(w.messages.map(m=>Number(m.id)));
  const blocks=w.messages.length?w.messages.map((m,i)=>`<div class="context-msg"><span class="context-order">${String(i+1).padStart(2,'0')}</span><span class="role-tag ${m.role==='user'?'user-tag':''}">${m.role==='user'?'USER':'ASSISTANT'}</span><div><b>${escapeHTML(textSliceFront(m.content,100))}</b><small>#${Number(m.id)} · ${countFmt(m.tokens_estimated)} token ước tính</small></div><span class="included-badge">${m.truncated?'Đã rút gọn':'✓ Được giữ'}</span></div>`).join(''):'<div class="empty-state">Chưa có tin nhắn trong cửa sổ.</div>';
  $('pageContent').innerHTML=`<div class="section-lead"><div><h2>Quản lý Context Window</h2><p>Chọn phần hội thoại gần nhất phù hợp ngân sách token ước tính. Tin cũ không bị xóa khỏi MySQL.</p></div><button class="secondary-btn" id="backChat">← Trở lại chat</button></div>
    <div class="stats-grid context-stats">${statCard('◎','Tổng trong cửa sổ',w.included_count,'Tin nhắn được chọn')}${statCard('⌁','Đã bỏ khỏi khung',w.dropped_count,'Dữ liệu gốc vẫn còn','orange')}${statCard('▥','Dung lượng đã dùng',w.used_tokens,'Đầu vào ước tính, gồm system prompt','green')}${statCard('▤','Ngân sách',w.budget_tokens,'Giới hạn tự thiết lập','purple')}</div>
    <div class="context-grid"><section class="panel"><div class="panel-heading"><div><h3>Thiết lập ngữ cảnh</h3><p>Áp dụng cho hội thoại “${escapeHTML(c.title)}”</p></div></div>
    <form id="contextForm"><label class="form-label" for="memoryInput">Ghi nhớ cố định (pinned memory)</label><textarea id="memoryInput" class="field-control" maxlength="800" rows="5" placeholder="Ví dụ: Tôi đang làm đồ án PHP, hãy trả lời bằng tiếng Việt...">${escapeHTML(c.pinned_memory)}</textarea>
    <p class="field-hint">Ghi nhớ này sẽ luôn đi cùng cửa sổ, có thể dùng cho sở thích, mục tiêu hoặc tóm tắt thủ công. Tối đa 800 byte UTF-8.</p>
    <label class="form-label" for="budgetSelect">Giới hạn ngữ cảnh</label><select id="budgetSelect" class="field-control">${[3000,4000,5000,6000,7000,8000,9000,10000,11000,12000].map(n=>`<option value="${n}" ${n===Number(c.context_budget_tokens)?'selected':''}>${countFmt(n)} token ước tính</option>`).join('')}</select>
    <div class="context-form-note"><b>Lưu ý quan trọng:</b> Đây là ngân sách <strong>token ước tính bảo thủ</strong> theo byte UTF-8 và phần đệm giao thức, có tính system prompt, ghi nhớ, trích lược và dự trù 1.024 token đầu ra. Số token thật được ghi nhận từ API khi có.</div>
    <button type="submit" class="primary-btn">Lưu thiết lập</button></form></section>
    <section class="panel"><div class="panel-heading"><div><h3>Cửa sổ hiện tại</h3><p>Sliding window · Ưu tiên tin mới nhất</p></div><span class="window-label">${countFmt(w.included_count)} / ${countFmt(w.total_count)}</span></div>
    ${renderContextMini(w)}<div class="context-messages">${blocks}</div><h3>Trích lược lịch sử tự động</h3><div class="context-form-note" style="white-space:pre-wrap;overflow-wrap:anywhere">${escapeHTML(w.summary||'Chưa cần hoặc chưa đủ ngân sách để trích lược.')}</div><p class="field-hint">Trích đoạn từ tối đa 500 tin gần nhất, không phải bản tóm tắt ngữ nghĩa. ${countFmt(w.unloaded_count)} tin cũ hơn vẫn nằm trong MySQL.</p>
    <p class="field-hint">${w.dropped_count?`Có ${countFmt(w.dropped_count)} tin cũ nằm ngoài cửa sổ. Bạn vẫn có thể đọc chúng ở lịch sử hội thoại.`:'Hiện chưa có tin nhắn nào nằm ngoài cửa sổ.'}</p></section></div>
    <section class="panel log-panel"><div class="panel-heading"><div><h3>Bản ghi lần tạo phản hồi gần nhất</h3><p>Snapshot được lưu riêng trong bảng context_logs</p></div></div>
    ${log?`<div class="log-summary"><span>Thời gian: <b>${niceTime(log.created_at)}</b></span><span>Đã dùng: <b>${countFmt(log.used_tokens)} / ${countFmt(log.budget_tokens)} token ước tính đầu vào / tổng ngân sách</b></span><span>Bao gồm: <b>${countFmt(log.included_count)} tin</b></span><span>Đã loại: <b>${countFmt(log.dropped_count)} tin</b></span><span>Kết quả: <b>${log.response_mode==='failed'?'Gọi AI thất bại':log.response_mode==='demo'?'Mô phỏng':'AI thật'}</b></span></div>`:'<div class="empty-state">Chưa có lần gửi nào trong cuộc trò chuyện này.</div>'}
    ${log?`<p class="field-hint">Token API thực tế: ${log.actual_input_tokens===null?'—':countFmt(log.actual_input_tokens)} đầu vào / ${log.actual_output_tokens===null?'—':countFmt(log.actual_output_tokens)} đầu ra.</p><details><summary>Xem chính xác snapshot đã chọn</summary><pre style="white-space:pre-wrap;overflow-wrap:anywhere">${escapeHTML(JSON.stringify(log.snapshot,null,2))}</pre></details>`:''}<p class="field-hint">Bản xem trước phía trên có thể khác snapshot lần gửi cuối: bản xem trước đã bao gồm phản hồi mới của trợ lý hoặc thiết lập vừa chỉnh.</p></section>`;
  $('backChat').onclick=()=>setPage('chat');
  $('contextForm').onsubmit=(e)=>{e.preventDefault();safeRun(async()=>{
    if(new TextEncoder().encode($('memoryInput').value.trim()).length>800)throw new Error('Ghi nhớ tối đa 800 byte UTF-8.');
    await api('save_context',{conversation_id:id,pinned_memory:$('memoryInput').value,context_budget_tokens:Number($('budgetSelect').value)});
    toast('Đã lưu thiết lập ngữ cảnh.');setPage('context');
  });};
}
function textSliceFront(text,n){return [...String(text||'')].slice(0,n).join('')+( [...String(text||'')].length>n?'…':'');}
async function loadSession(){
  const res=await api('session_info');if(state.page!=='session')return;const s=res.session;
  $('pageContent').innerHTML=`<div class="section-lead"><div><h2>Trạng thái phiên đăng nhập</h2><p>Minh họa dữ liệu tạm thời được PHP Session duy trì giữa các lần tải trang.</p></div><span class="active-chip">● Phiên đang hoạt động</span></div>
    <div class="session-grid"><section class="panel"><div class="panel-heading"><h3>Thông tin PHP Session</h3></div>
    <div class="session-row"><span>Trạng thái đăng nhập</span><b>Đã xác thực</b></div><div class="session-row"><span>Tên Session</span><code>${escapeHTML(s.session_name)}</code></div>
    <div class="session-row"><span>Tài khoản</span><b>${escapeHTML(s.user_name)}</b></div><div class="session-row"><span>Thời điểm bắt đầu</span><b>${escapeHTML(s.started_at)}</b></div>
    <div class="session-row"><span>Hội thoại đang chọn</span><b>${s.active_conversation_id?'#'+Number(s.active_conversation_id):'Chưa có'}</b></div>
    <div class="session-row"><span>Hết hạn dự kiến</span><b>${escapeHTML(s.expires_at)}</b></div><div class="session-row"><span>Giờ máy chủ</span><b>${escapeHTML(s.server_time)}</b></div>
    <button id="refreshSession" class="secondary-btn">↻ Làm mới dữ liệu</button></section>
    <section class="panel"><div class="panel-heading"><h3>Luồng quản lý trạng thái</h3></div><div class="session-flow"><div><b>1. Trình duyệt</b><small>Gửi cookie Session ID (HttpOnly)</small></div><span>↓</span><div><b>2. PHP Session</b><small>Nhớ user_id và active_conversation_id</small></div><span>↓</span><div><b>3. MySQL</b><small>Kiểm tra chủ sở hữu, tải lịch sử tin nhắn</small></div><span>↓</span><div><b>4. Context Window</b><small>Chọn tin gần nhất trong ngân sách token ước tính</small></div></div></section></div>
    <section class="panel bottom-note"><h3>Khác nhau giữa Session và MySQL?</h3><p><b>PHP Session</b> là trạng thái của phiên đăng nhập, có thể mất khi đăng xuất/hết hạn. <b>MySQL</b> là bộ lưu trữ bền vững: tin nhắn và ghi nhớ vẫn tồn tại khi đăng nhập lại. Hệ thống chỉ lưu user ID và hội thoại đang chọn trong Session, không lưu toàn bộ lịch sử ở đó.</p></section>`;
  $('refreshSession').onclick=()=>setPage('session');
}
function loadGuide(){
  if(state.page!=='guide')return;
  $('pageContent').innerHTML=`<div class="section-lead"><div><h2>Đồ án Chủ đề 17</h2><p>Quản lý State &amp; Session trong ứng dụng Web AI với PHP Session &amp; MySQL.</p></div></div>
  <div class="guide-grid"><section class="panel"><div class="guide-icon">①</div><h3>State trong ứng dụng Web</h3><p>HTTP vốn không ghi nhớ trạng thái giữa các request. Ứng dụng dùng PHP Session để xác định ai đang đăng nhập và hội thoại nào đang được chọn.</p></section>
  <section class="panel"><div class="guide-icon">②</div><h3>MySQL lưu giữ hội thoại</h3><p>Các bảng users, conversations, messages và context_logs lưu dữ liệu có quan hệ. Khi đổi trình duyệt hoặc đăng nhập lại, lịch sử vẫn được tải theo tài khoản.</p></section>
  <section class="panel"><div class="guide-icon">③</div><h3>Sliding Context Window</h3><p>Khi gửi tin nhắn, PHP duyệt từ tin mới về tin cũ, giữ các nội dung vừa khít ngân sách token ước tính. Ghi nhớ ghim được cộng vào ngân sách và vẫn đi theo yêu cầu.</p></section>
  <section class="panel"><div class="guide-icon">④</div><h3>Chế độ demo và AI thật</h3><p>Chưa có API key: hệ thống trả về phản hồi mô phỏng được đánh dấu rõ ràng. Khi cấu hình API key ở phía máy chủ, hệ thống gửi nội dung đã chọn cho API AI.</p></section></div>
  <section class="panel bottom-note"><h3>Gợi ý kiểm thử để thuyết trình</h3><ol class="guide-list"><li>Đăng nhập bằng tài khoản demo và tạo cuộc trò chuyện.</li><li>Gửi nhiều tin nhắn, quan sát tin nhắn xuất hiện trong MySQL.</li><li>Chỉnh Context Window xuống 3.000 token ước tính, nhập tin đủ dài để thấy tin cũ bị loại khỏi cửa sổ.</li><li>Thêm ghi nhớ cố định, xem bộ đếm token ước tính thay đổi.</li><li>Đăng xuất rồi đăng nhập lại: lịch sử vẫn còn, nhưng phiên đăng nhập đã được tạo mới.</li></ol></section>`;
}
async function initialize() {
  try { const res=await api('auth_status');state.csrf=res.csrf_token;state.user=res.user;state.activeId=Number(res.active_conversation_id)||0;state.aiMode=res.ai_mode||'demo';
    if(state.user) openApp();else showAuth();
  }catch(e){ showAuth('login',e.message+' Hãy xem file BAT_DAU_TAI_DAY.txt để cài đặt.'); }
}
document.querySelectorAll('.nav-item').forEach(b=>b.onclick=()=>setPage(b.dataset.page));
$('menuButton').onclick=()=>$('sidebar').classList.toggle('open');
$('logoutButton').onclick=()=>safeRun(async()=>{const res=await api('logout',{});state.user=null;state.activeId=0;pendingRequests.clear();state.csrf=res.csrf_token;showAuth('login');toast(res.message);});
initialize();
