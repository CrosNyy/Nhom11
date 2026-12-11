<!DOCTYPE html>
<html lang="vi">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <meta name="theme-color" content="#132343">
  <title>ContextAI | Quản lý State &amp; Session</title>
  <link rel="stylesheet" href="assets/style.css?v=2.0.0">
</head>
<body>
  <div class="auth-screen" id="authScreen"><div class="auth-loading">Đang khởi tạo ứng dụng...</div></div>
  <div class="app-shell" id="appShell" hidden>
    <aside class="sidebar" id="sidebar">
      <div class="brand"><div class="brand-mark">✦</div><div><strong>Context<span>AI</span></strong><small>QUẢN LÝ STATE &amp; SESSION</small></div></div>
      <div class="workspace-pill"><span class="dot"></span> Workspace cá nhân</div>
      <div class="side-label">KHÔNG GIAN LÀM VIỆC</div>
      <nav aria-label="Điều hướng chính">
        <button class="nav-item active" data-page="dashboard"><span class="nav-icon">▦</span> Tổng quan</button>
        <button class="nav-item" data-page="chat"><span class="nav-icon">◈</span> Trò chuyện AI</button>
        <button class="nav-item" data-page="history"><span class="nav-icon">☷</span> Lịch sử hội thoại</button>
        <button class="nav-item" data-page="context"><span class="nav-icon">◎</span> Quản lý ngữ cảnh</button>
      </nav>
      <div class="side-label">HỆ THỐNG</div>
      <nav aria-label="Cài đặt và phiên">
        <button class="nav-item" data-page="session"><span class="nav-icon">▤</span> Trạng thái Session</button>
        <button class="nav-item" data-page="guide"><span class="nav-icon">ⓘ</span> Giới thiệu đề tài</button>
      </nav>
      <div class="sidebar-spacer"></div>
      <div class="side-info"><span class="side-info-icon">◉</span><div><b>PHP + MySQL</b><small>Context Window Management</small></div></div>
      <div class="user-panel"><div class="avatar" id="sideAvatar">U</div><div class="user-meta"><b id="sideName">Người dùng</b><small id="sideEmail">user@example.com</small></div></div>
    </aside>
    <main class="main-area">
      <header class="topbar">
        <div class="topbar-left"><button class="menu-button" id="menuButton" aria-label="Mở thanh điều hướng">☰</button>
          <div><div class="breadcrumb">ContextAI <span> / </span> <span id="breadcrumbTitle">Tổng quan</span></div><h1 id="pageTitle">Tổng quan</h1></div>
        </div>
        <div class="top-actions"><div class="mode-chip" id="modeChip">Đang kiểm tra chế độ</div><div class="top-avatar" id="topAvatar">U</div><button class="ghost-button" id="logoutButton">Đăng xuất</button></div>
      </header>
      <section class="content" id="pageContent"><div class="loading-panel">Đang tải dữ liệu...</div></section>
      <footer class="footer">© 2026 ContextAI · Đồ án Chủ đề 17 · PHP Session &amp; MySQL</footer>
    </main>
  </div>
  <div class="toast" id="toast" role="status" aria-live="polite"></div>
  <script src="assets/app.js?v=2.0.0" defer></script>
</body>
</html>
