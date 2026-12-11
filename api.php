<?php
/** API chính - Chủ đề 17: PHP Session + MySQL + Context Window */
declare(strict_types=1);
ini_set('display_errors', '0');
ini_set('session.use_strict_mode', '1');
ini_set('session.use_only_cookies', '1');
ini_set('session.gc_maxlifetime', '28800');
require_once __DIR__ . '/session_state.php';
session_name('CONTEXTAISESSIDV2');
session_set_cookie_params([
    'lifetime' => 0,
    'path' => '/',
    'secure' => !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off',
    'httponly' => true,
    'samesite' => 'Lax',
]);
session_start();
if (!isset($_SESSION['csrf'])) $_SESSION['csrf'] = bin2hex(random_bytes(24));
if (!isset($_SESSION['created_at'])) $_SESSION['created_at'] = time();
$expired = sessionExpired($_SESSION,time());
if ($expired) resetSession();
if (isset($_SESSION['user_id'])) $_SESSION['last_activity']=time();

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, no-cache, must-revalidate');
header('X-Content-Type-Options: nosniff');
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/context_window.php';
require_once __DIR__ . '/ai_client.php';

function reply(bool $ok, array $data = [], int $status = 200): void
{
    http_response_code($status);
    echo json_encode(['success' => $ok] + $data, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
    exit;
}
function fail(string $message, int $status = 400, string $code = 'INVALID_REQUEST'): void
{
    reply(false, ['message' => $message, 'code' => $code], $status);
}
function requirePost(): void
{
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') fail('Thao tác này yêu cầu POST.', 405);
    $header = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '';
    if (!is_string($header) || !hash_equals((string)$_SESSION['csrf'], $header)) {
        fail('Phiên bảo mật đã hết hạn. Tải lại trang rồi thử lại.', 403, 'CSRF_ERROR');
    }
}
function body(): array
{
    $json = file_get_contents('php://input', false, null, 0, 65537);
    if ($json === false || strlen($json)>65536) fail('Dữ liệu quá lớn.',413); 
    $data = json_decode($json ?: '{}', true);
    if (!is_array($data) || array_is_list($data) && $data!==[]) fail('Dữ liệu JSON không hợp lệ.');
    foreach ($data as $value) if (!is_scalar($value) && $value!==null) fail('Dữ liệu đầu vào không hợp lệ.');
    return $data;
}
function mustLogin(PDO $db): array
{
    if (empty($_SESSION['user_id'])) fail('Bạn chưa đăng nhập.', 401, 'UNAUTHORIZED');
    $stmt = $db->prepare('SELECT id, full_name, email, created_at FROM users WHERE id=?');
    $stmt->execute([(int)$_SESSION['user_id']]);
    $user = $stmt->fetch();
    if (!$user) {
        unset($_SESSION['user_id'], $_SESSION['active_conversation_id']);
        fail('Tài khoản không còn tồn tại. Vui lòng đăng nhập lại.', 401, 'UNAUTHORIZED');
    }
    if (!empty($_SESSION['active_conversation_id'])) {
        $st=$db->prepare('SELECT 1 FROM conversations WHERE id=? AND user_id=?');
        $st->execute([(int)$_SESSION['active_conversation_id'],(int)$user['id']]);
        if (!$st->fetchColumn()) unset($_SESSION['active_conversation_id']);
    }
    return $user;
}
function ownedConversation(PDO $db, int $userId, int $convId): array
{
    if ($convId <= 0) fail('Bạn cần chọn một cuộc trò chuyện.');
    $st = $db->prepare('SELECT id,user_id,title,pinned_memory,context_budget_tokens,created_at,updated_at FROM conversations WHERE id=? AND user_id=?');
    $st->execute([$convId, $userId]);
    $row = $st->fetch();
    if (!$row) fail('Không tìm thấy cuộc trò chuyện hoặc bạn không có quyền truy cập.', 404, 'NOT_FOUND');
    $row['id'] = (int)$row['id'];
    $row['context_budget_tokens'] = (int)$row['context_budget_tokens'];
    $row['pinned_memory'] = (string)($row['pinned_memory'] ?? '');
    return $row;
}
function requestedConversationId(array $data = []): int
{
    $id=$data['conversation_id'] ?? $_GET['conversation_id'] ?? 0;
    if (!is_scalar($id) || !ctype_digit((string)$id)) fail('ID hội thoại không hợp lệ.');
    return (int)$id;
}
function lockConversation(PDO $db, int $userId, int $id): array
{
    ownedConversation($db,$userId,$id);
    global $settings;
    $key='ctx:'.substr(hash('sha256',$settings['db_name'].':'.$id),0,55);
    $st=$db->prepare('SELECT GET_LOCK(?,0)'); $st->execute([$key]);
    if ((int)$st->fetchColumn()!==1) fail('Hội thoại đang xử lý. Hãy thử lại sau.',409,'CONVERSATION_BUSY');
    register_shutdown_function(static function() use ($db,$key) {
        try { if($db->inTransaction()) $db->rollBack(); $st=$db->prepare('SELECT RELEASE_LOCK(?)'); $st->execute([$key]); } catch(Throwable $e) { error_log('[ContextAI] Lock cleanup failed'); }
    });
    return ownedConversation($db,$userId,$id);
}
function listConversations(PDO $db, int $userId): array
{
    $st = $db->prepare('SELECT c.id,c.title,c.created_at,c.updated_at,c.context_budget_tokens, COUNT(m.id) AS message_count,
        (SELECT LEFT(m2.content,160) FROM messages m2 WHERE m2.conversation_id=c.id ORDER BY m2.id DESC LIMIT 1) AS preview
        FROM conversations c LEFT JOIN messages m ON m.conversation_id=c.id
        WHERE c.user_id=? GROUP BY c.id,c.title,c.created_at,c.updated_at,c.context_budget_tokens
        ORDER BY c.updated_at DESC,c.id DESC');
    $st->execute([$userId]);
    return $st->fetchAll();
}
function snapshotWindow(PDO $db, array $conv): array
{
    $st = $db->prepare('SELECT id,role,content,created_at,(SELECT COUNT(*) FROM messages WHERE conversation_id=?) AS total_count FROM messages WHERE conversation_id=? ORDER BY id DESC LIMIT 500');
    $st->execute([$conv['id'],$conv['id']]);
    $rows = array_reverse($st->fetchAll());
    $count = $rows ? (int)$rows[0]['total_count'] : 0;
    return buildContextWindow($rows, $conv['pinned_memory'], (int)$conv['context_budget_tokens'], $count);
}
function lastContextLog(PDO $db, int $conversationId): ?array
{
    $st = $db->prepare('SELECT id,included_count,dropped_count,used_tokens,budget_tokens,response_mode,created_at,snapshot_json,actual_input_tokens,actual_output_tokens
                        FROM context_logs WHERE conversation_id=? ORDER BY id DESC LIMIT 1');
    $st->execute([$conversationId]);
    
    $row=$st->fetch();
    if (!$row) return null;
    $row['snapshot']=json_decode($row['snapshot_json'],true); unset($row['snapshot_json']);
    return $row;
}
function generateForLastMessage(PDO $db, array $conv, array $settings, int $triggerId): array
{
    $window = snapshotWindow($db, $conv);
    if (!$window['included_count']) fail('Không có tin nhắn để tạo câu trả lời.');
    $last = $window['messages'][count($window['messages']) - 1];
    if ((int)$last['id'] !== $triggerId || $last['role'] !== 'user' || $last['truncated']) {
        fail('Tin nhắn chờ phản hồi không vừa ngân sách. Hãy tăng ngân sách rồi thử lại.',422,'CONTEXT_TOO_SMALL');
    }
    $ids = array_column($window['messages'], 'id');
    $stmt = $db->prepare('INSERT INTO context_logs (conversation_id,triggered_by_message_id,included_message_ids,included_count,dropped_count,used_tokens,budget_tokens,snapshot_json,response_mode)
                           VALUES (?,?,?,?,?,?,?,?,\'failed\')');
    $stmt->execute([$conv['id'], $triggerId, json_encode($ids), $window['included_count'],
        $window['dropped_count'], $window['used_tokens'], $window['budget_tokens'], json_encode($window,JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR)]);
    $logId = (int)$db->lastInsertId();

    // Đóng khóa session khi chờ AI để trình duyệt vẫn đọc dashboard được.
    session_write_close();
    set_time_limit(60);
    try {
        $generated = generateReply($window, $settings);
    } catch (Throwable $e) {
        error_log('[ContextAI] AI failed: ' . $e->getMessage());
        fail('Tin nhắn đã được lưu nhưng tạo phản hồi chưa thành công. '.($e instanceof RuntimeException ? $e->getMessage() : 'Hãy kiểm tra cấu hình AI.'), 502, 'AI_ERROR');
    }

    $db->beginTransaction();
    $st = $db->prepare('INSERT INTO messages(conversation_id,role,content,response_mode,reply_to) VALUES (?,\'assistant\',?,?,?)');
    $st->execute([$conv['id'], $generated['text'], $generated['mode'],$triggerId]);
    $replyId = (int)$db->lastInsertId();
    $db->prepare('UPDATE context_logs SET response_mode=?,actual_input_tokens=?,actual_output_tokens=? WHERE id=?')->execute([$generated['mode'],$generated['input_tokens'],$generated['output_tokens'], $logId]);
    $db->prepare('UPDATE conversations SET updated_at=NOW() WHERE id=?')->execute([$conv['id']]);
    $db->commit();
    return [
        'message' => ['id' => $replyId, 'role' => 'assistant', 'content' => $generated['text'],
                      'response_mode' => $generated['mode'], 'created_at' => date('Y-m-d H:i:s')],
        'mode' => $generated['mode'],
        'context' => $window,
    ];
}

try {
    $action = (string)($_GET['action'] ?? '');
    $method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
    $postActions = [
        'login','register','logout','create_conversation','select_conversation','rename_conversation',
        'delete_conversation','save_context','send_message','retry_response',
    ];
    if ($expired && $action!=='auth_status') fail('Phiên đăng nhập đã hết hạn.',401,'SESSION_EXPIRED');
    if (in_array($action, $postActions, true)) requirePost();
    if ($method !== 'GET' && $method !== 'POST') fail('Phương thức không được hỗ trợ.', 405);
    if ($action === 'auth_status') {
        $user = !empty($_SESSION['user_id']) ? mustLogin(db()) : null;
        reply(true, [
            'user' => $user,
            'csrf_token' => $_SESSION['csrf'],
            'active_conversation_id' => (int)($_SESSION['active_conversation_id'] ?? 0),
            'ai_mode' => trim((string)$settings['ai_api_key']) !== '' ? 'ai' : 'demo',
        ]);
    }
    if ($action === 'logout') {
        resetSession();
        reply(true, ['message'=>'Đã đăng xuất và xóa trạng thái phiên.','csrf_token'=>$_SESSION['csrf']]);
    }
    if (!in_array($action,['login','register'],true) && empty($_SESSION['user_id'])) fail('Bạn chưa đăng nhập.',401,'UNAUTHORIZED');
    $db=db();
    if ($action === 'register') {
        $data = body();
        $name = trim((string)($data['full_name'] ?? ''));
        $email = strtolower(trim((string)($data['email'] ?? '')));
        $password = (string)($data['password'] ?? '');
        if (textLength($name) < 2 || textLength($name) > 100) fail('Tên cần có 2–100 ký tự.');
        if (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 191) fail('Email không hợp lệ.');
        if (str_contains($password,"\0") || strlen($password) < 6 || strlen($password) > 72) fail('Mật khẩu phải có 6–72 ký tự (byte).');
        $st = $db->prepare('SELECT id FROM users WHERE email=?');
        $st->execute([$email]);
        if ($st->fetch()) fail('Email này đã được đăng ký.', 409);
        $st = $db->prepare('INSERT INTO users (full_name,email,password_hash) VALUES (?,?,?)');
        try { $st->execute([$name, $email, password_hash($password, PASSWORD_DEFAULT)]); } catch (PDOException $e) { if ((int)($e->errorInfo[1]??0)===1062) fail('Email này đã được đăng ký.',409); throw $e; }
        resetSession((int)$db->lastInsertId());
        $db->prepare('UPDATE users SET last_login_at=NOW() WHERE id=?')->execute([$_SESSION['user_id']]);
        reply(true, ['message' => 'Đăng ký thành công.', 'user' => mustLogin($db), 'csrf_token'=>$_SESSION['csrf']]);
    }
    if ($action === 'login') {
        $data = body();
        $email = strtolower(trim((string)($data['email'] ?? '')));
        $password = (string)($data['password'] ?? '');
        $tries = array_filter((array)($_SESSION['login_attempts'] ?? []), fn($x) => (int)$x > time() - 600);
        if (count($tries) >= 8) fail('Đăng nhập sai quá nhiều. Hãy thử lại sau 10 phút.', 429, 'RATE_LIMIT');
        $st = $db->prepare('SELECT id,password_hash FROM users WHERE email=?');
        $st->execute([$email]);
        $found = $st->fetch();
        if (!$found || strlen($password)>72 || str_contains($password,"\0") || !password_verify($password, (string)$found['password_hash'])) {
            $tries[] = time();
            $_SESSION['login_attempts'] = $tries;
            fail('Email hoặc mật khẩu chưa đúng.', 401);
        }
        resetSession((int)$found['id']);
        $db->prepare('UPDATE users SET last_login_at=NOW() WHERE id=?')->execute([$_SESSION['user_id']]);
        reply(true, ['message' => 'Đăng nhập thành công.', 'user' => mustLogin($db), 'csrf_token'=>$_SESSION['csrf']]);
    }

    $user = mustLogin($db);
    $userId = (int)$user['id'];
    switch ($action) {
        case 'dashboard':
            $st = $db->prepare('SELECT COUNT(*) FROM conversations WHERE user_id=?');
            $st->execute([$userId]); $convCount = (int)$st->fetchColumn();
            $st = $db->prepare('SELECT COUNT(*) FROM messages m JOIN conversations c ON c.id=m.conversation_id WHERE c.user_id=?');
            $st->execute([$userId]); $messageCount = (int)$st->fetchColumn();
            $st = $db->prepare('SELECT COUNT(*) FROM context_logs l JOIN conversations c ON c.id=l.conversation_id WHERE c.user_id=?');
            $st->execute([$userId]); $logCount = (int)$st->fetchColumn();
            reply(true, ['stats' => ['conversations' => $convCount, 'messages' => $messageCount, 'context_requests' => $logCount,
                                    'active_conversation_id' => (int)($_SESSION['active_conversation_id'] ?? 0)],
                         'conversations' => array_slice(listConversations($db, $userId), 0, 6)]);
        case 'session_info':
            reply(true, ['session' => [
                'logged_in' => true, 'session_name' => session_name(), 'user_name' => $user['full_name'],
                'started_at' => date('d/m/Y H:i:s', (int)$_SESSION['created_at']),
                'active_conversation_id' => (int)($_SESSION['active_conversation_id'] ?? 0),
                'server_time' => date('d/m/Y H:i:s'), 'expires_at'=>date('d/m/Y H:i:s',min((int)$_SESSION['created_at']+28800,(int)$_SESSION['last_activity']+1800)), 'idle_minutes'=>30,
            ], 'ai_mode' => trim((string)$settings['ai_api_key']) === '' ? 'demo' : 'ai']);
        case 'conversations':
            reply(true, ['conversations' => listConversations($db, $userId),
                         'active_conversation_id' => (int)($_SESSION['active_conversation_id'] ?? 0)]);
        case 'create_conversation':
            $data = body();
            $title = trim((string)($data['title'] ?? 'Cuộc trò chuyện mới'));
            $title = textSlice($title === '' ? 'Cuộc trò chuyện mới' : $title, 0, 140);
            $st = $db->prepare('INSERT INTO conversations(user_id,title) VALUES (?,?)');
            $st->execute([$userId, $title]);
            $id = (int)$db->lastInsertId();
            $_SESSION['active_conversation_id'] = $id;
            reply(true, ['conversation' => ownedConversation($db,$userId,$id), 'active_conversation_id' => $id]);
        case 'select_conversation':
            $data = body();
            $conv = ownedConversation($db, $userId, requestedConversationId($data));
            $_SESSION['active_conversation_id'] = $conv['id'];
            reply(true, ['conversation' => $conv, 'active_conversation_id' => $conv['id']]);
        case 'rename_conversation':
            $data = body();
            $conv = lockConversation($db, $userId, requestedConversationId($data));
            $title = trim((string)($data['title'] ?? ''));
            if ($title === '' || textLength($title) > 140) fail('Tên cuộc trò chuyện phải có 1–140 ký tự.');
            $db->prepare('UPDATE conversations SET title=? WHERE id=?')->execute([$title,$conv['id']]);
            reply(true, ['message' => 'Đã đổi tên cuộc trò chuyện.']);
        case 'delete_conversation':
            $data = body();
            $conv = lockConversation($db, $userId, requestedConversationId($data));
            $db->prepare('DELETE FROM conversations WHERE id=? AND user_id=?')->execute([$conv['id'],$userId]);
            if ((int)($_SESSION['active_conversation_id'] ?? 0) === $conv['id']) unset($_SESSION['active_conversation_id']);
            reply(true, ['message' => 'Đã xóa cuộc trò chuyện và các dữ liệu liên quan.']);
        case 'messages':
            $conv = ownedConversation($db, $userId, requestedConversationId());
            $before = (int)($_GET['before'] ?? 0);
            $limit = 80;
            $sql = 'SELECT id,role,content,response_mode,created_at FROM messages WHERE conversation_id=?';
            $params = [$conv['id']];
            if ($before > 0) { $sql .= ' AND id<?'; $params[] = $before; }
            $st = $db->prepare($sql . ' ORDER BY id DESC LIMIT 81');
            $st->execute($params);
            $rows = $st->fetchAll();
            $hasMore = count($rows) > $limit;
            $rows = array_slice($rows, 0, $limit);
            reply(true, ['conversation' => $conv, 'messages' => array_reverse($rows), 'has_more' => $hasMore]);
        case 'context_preview':
            $conv = ownedConversation($db, $userId, requestedConversationId());
            reply(true, ['conversation' => $conv, 'context' => snapshotWindow($db, $conv),
                         'last_log' => lastContextLog($db,$conv['id'])]);
        case 'save_context':
            $data = body();
            $conv = lockConversation($db, $userId, requestedConversationId($data));
            $memory = trim((string)($data['pinned_memory'] ?? ''));
            $budget = (int)($data['context_budget_tokens'] ?? 6000);
            if (strlen($memory) > 800) fail('Ghi nhớ cố định tối đa 800 byte UTF-8.');
            if ($budget < 3000 || $budget > 12000 || $budget % 1000 !== 0) fail('Giới hạn cửa sổ cần nằm trong 3.000–12.000 token ước tính, bước 1.000.');
            $db->prepare('UPDATE conversations SET pinned_memory=?, context_budget_tokens=? WHERE id=?')
               ->execute([$memory, $budget, $conv['id']]);
            reply(true, ['message' => 'Đã lưu ghi nhớ và giới hạn ngữ cảnh.', 'conversation' => ownedConversation($db,$userId,$conv['id'])]);
        case 'send_message':
            $data = body();
            $conv = lockConversation($db, $userId, requestedConversationId($data));
            $message = trim((string)($data['message'] ?? ''));
            $requestId=(string)($data['request_id']??'');
            if (!preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i',$requestId)) fail('Mã yêu cầu không hợp lệ.');
            $st=$db->prepare('SELECT id,content FROM messages WHERE conversation_id=? AND request_id=?');
            $st->execute([$conv['id'],$requestId]); $existing=$st->fetch();
            if ($existing) {
                if ($existing['content']!==$message) fail('Mã yêu cầu đã được sử dụng cho nội dung khác.',409);
                reply(true,['duplicate'=>true,'message_text'=>'Tin nhắn đã được lưu trước đó.']);
            }
            $st=$db->prepare('SELECT role FROM messages WHERE conversation_id=? ORDER BY id DESC LIMIT 1');
            $st->execute([$conv['id']]);
            if ($st->fetchColumn()==='user') fail('Hãy thử tạo lại phản hồi đang chờ trước khi gửi câu mới.',409,'PENDING_REPLY');
            if ($message === '' || textLength($message) > 1600) fail('Tin nhắn phải có 1–1.600 ký tự.');
            $single=buildContextWindow([['id'=>0,'role'=>'user','content'=>$message]],$conv['pinned_memory'],$conv['context_budget_tokens']);
            if (!$single['included_count'] || $single['truncated_count']) fail('Câu hỏi vượt ngân sách ngữ cảnh. Tăng ngân sách hoặc rút ngắn câu hỏi trước khi gửi.',422,'CONTEXT_TOO_SMALL');
            if (preg_match('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', $message)) fail('Tin nhắn chứa ký tự điều khiển không hợp lệ.');
            $sendTimes = array_values(array_filter((array)($_SESSION['send_times'] ?? []), fn($n) => (int)$n > time() - 60));
            if (count($sendTimes) >= 15) fail('Bạn đang gửi quá nhanh. Giới hạn 15 tin nhắn/phút.', 429, 'RATE_LIMIT');
            $sendTimes[] = time(); $_SESSION['send_times'] = $sendTimes;
            $st = $db->prepare('SELECT COUNT(*) FROM messages WHERE conversation_id=?');
            $st->execute([$conv['id']]); $emptyBefore = (int)$st->fetchColumn() === 0;
            $db->beginTransaction();
            $st = $db->prepare('INSERT INTO messages(conversation_id,role,content,response_mode,request_id) VALUES (?,\'user\',?,\'user\',?)');
            $st->execute([$conv['id'], $message,$requestId]);
            $triggerId = (int)$db->lastInsertId();
            if ($emptyBefore) {
                $newTitle = textSlice(preg_replace('/\s+/u', ' ', $message) ?? $message, 0, 55);
                $db->prepare('UPDATE conversations SET title=?,updated_at=NOW() WHERE id=?')->execute([$newTitle,$conv['id']]);
            } else {
                $db->prepare('UPDATE conversations SET updated_at=NOW() WHERE id=?')->execute([$conv['id']]);
            }
            $db->commit();
            $_SESSION['active_conversation_id'] = $conv['id'];
            $result = generateForLastMessage($db, $conv, $settings, $triggerId);
            reply(true, $result + ['message_text' => 'Đã lưu tin nhắn và phản hồi.']);
        case 'retry_response':
            $data = body();
            $conv = lockConversation($db, $userId, requestedConversationId($data));
            $st = $db->prepare('SELECT id,role FROM messages WHERE conversation_id=? ORDER BY id DESC LIMIT 1');
            $st->execute([$conv['id']]); $last = $st->fetch();
            if (!$last || $last['role'] !== 'user' || (int)($data['message_id']??0)!==(int)$last['id']) fail('Tin chờ phản hồi đã thay đổi. Hãy tải lại hội thoại.',409,'PENDING_CHANGED');
            $_SESSION['active_conversation_id'] = $conv['id'];
            $result = generateForLastMessage($db, $conv, $settings, (int)$last['id']);
            reply(true, $result);
        default: fail('Tác vụ API không tồn tại.', 404, 'NOT_FOUND');
    }
} catch (PDOException $e) {
    if (isset($db) && $db instanceof PDO && $db->inTransaction()) $db->rollBack();
    error_log('[ContextAI] Database failed: ' . $e->getMessage());
    $code = (int)($e->errorInfo[1] ?? 0);
    $detail = $e->getMessage();
    if (stripos($detail, 'could not find driver') !== false) {
        $msg = 'PHP chưa bật pdo_mysql. Hãy bật extension PDO MySQL trong XAMPP/WAMP.';
    } elseif ($code === 1049 || stripos($detail, 'Unknown database') !== false) {
        $msg = 'Chưa có database context_ai_v2. Import database.sql trong phpMyAdmin.';
    } elseif ($code === 1045 || stripos($detail, 'Access denied') !== false) {
        $msg = 'Sai tài khoản MySQL. Kiểm tra cấu hình config.php hoặc config.local.php.';
    } else {
        $msg = 'Không kết nối được MySQL hoặc database chưa đủ bảng. Kiểm tra Apache, MySQL và file database.sql.';
    }
    fail($msg, 500, 'DB_ERROR');
} catch (Throwable $e) {
    if (isset($db) && $db instanceof PDO && $db->inTransaction()) $db->rollBack();
    error_log('[ContextAI] Server error: ' . $e->getMessage());
    fail('Máy chủ gặp lỗi. Kiểm tra PHP error log để xem chi tiết.', 500, 'SERVER_ERROR');
}
