<?php
/** Trang hỗ trợ cài đặt CHỈ cho localhost. Xóa trước khi đưa lên hosting. */
declare(strict_types=1);
$remote = $_SERVER['REMOTE_ADDR'] ?? '';
if (!in_array($remote, ['127.0.0.1', '::1'], true)) {
    http_response_code(403);
    exit('Trang kiểm tra chỉ cho phép truy cập localhost.');
}
require_once __DIR__ . '/config.php';
$checks = [
    ['PHP', PHP_VERSION, version_compare(PHP_VERSION, '8.0', '>=')],
    ['PDO MySQL', extension_loaded('pdo_mysql') ? 'Đã bật' : 'Chưa bật', extension_loaded('pdo_mysql')],
    ['PHP Session', extension_loaded('session') ? 'Đã bật' : 'Chưa bật', extension_loaded('session')],
    ['cURL (cho AI thật)', extension_loaded('curl') ? 'Đã bật' : 'Chưa bật — demo vẫn chạy', extension_loaded('curl') || trim((string)$settings['ai_api_key']) === ''],
];
$error = '';
try {
    $pdo = db();
    foreach (['users','conversations','messages','context_logs'] as $table) {
        $st = $pdo->query('SELECT COUNT(*) FROM `' . $table . '`');
        $checks[] = ['Bảng ' . $table, number_format((int)$st->fetchColumn(), 0, ',', '.') . ' dòng', true];
    }
    $st=$pdo->prepare('SELECT id FROM users WHERE email=?');
    $st->execute(['demo@contextai.local']);
    $demoExists = (bool)$st->fetch();
    $checks[] = ['Tài khoản demo', $demoExists?'Đã tồn tại':'Không tìm thấy', $demoExists];
} catch (Throwable $e) {
    $error = 'Không thể truy cập đầy đủ database. Hãy bật Apache & MySQL, import database.sql và kiểm tra config.php/config.local.php.';
    error_log('[ContextAI check] ' . $e->getMessage());
}
function e(string $s): string { return htmlspecialchars($s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); }
?><!doctype html><html lang="vi"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>ContextAI - Kiểm tra cấu hình</title>
<style>body{background:#f4f7ff;font:15px Arial,sans-serif;color:#273859;margin:0;padding:34px}main{max-width:700px;margin:0 auto;background:white;padding:30px;border-radius:16px;box-shadow:0 6px 30px #172b5c12}h1{color:#4765cf}table{border-collapse:collapse;width:100%}th,td{text-align:left;border-bottom:1px solid #e7edf7;padding:13px}b.ok{color:#12815d}b.bad{color:#c34d59}.notice{background:#fff0f2;color:#b44d59;padding:13px;border-radius:9px;margin:16px 0}.hint{color:#6e7b95;line-height:1.8}a{color:#4b65c4}</style></head><body><main><h1>◈ ContextAI · Kiểm tra môi trường</h1><p class="hint">Chỉ có thể mở từ <code>localhost</code>. Không hiển thị mật khẩu MySQL hoặc API key.</p>
<?php if ($error): ?><p class="notice"><?=e($error)?></p><?php endif; ?>
<table><thead><tr><th>Thành phần</th><th>Kết quả</th></tr></thead><tbody><?php foreach ($checks as [$name,$value,$ok]):?><tr><td><?=e((string)$name)?></td><td><b class="<?=$ok?'ok':'bad'?>"><?=e((string)$value)?></b></td></tr><?php endforeach;?></tbody></table>
<p class="hint">Nếu đủ cấu hình: <a href="index.php">Mở ContextAI</a>. Tài khoản mẫu: <code>demo@contextai.local</code> / <code>demo123</code>.</p><p class="hint">Hãy xóa file <code>kiem_tra_database.php</code> khi triển khai trực tuyến.</p></main></body></html>
