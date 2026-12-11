<?php
/** Cấu hình cơ bản. Thông tin riêng đặt trong config.local.php (không nén lên hosting công khai). */
declare(strict_types=1);
date_default_timezone_set('Asia/Ho_Chi_Minh');

$settings = [
    'db_host' => getenv('DB_HOST') ?: '127.0.0.1',
    'db_port' => (int)(getenv('DB_PORT') ?: 3306),
    'db_name' => getenv('DB_NAME') ?: 'context_ai_v2',
    'db_user' => getenv('DB_USER') ?: 'root',
    'db_password' => getenv('DB_PASSWORD') ?: '',
    'ai_api_key' => getenv('AI_API_KEY') ?: '',
    'ai_model' => getenv('AI_MODEL') ?: 'gpt-4o-mini',
];
$localConfig = __DIR__ . '/config.local.php';
if (is_file($localConfig)) {
    $local = require $localConfig;
    if (is_array($local)) {
        $settings = array_replace($settings, array_intersect_key($local, $settings));
    }
}

function db(): PDO
{
    static $pdo = null;
    global $settings;
    if ($pdo instanceof PDO) return $pdo;
    $dsn = sprintf('mysql:host=%s;port=%d;dbname=%s;charset=utf8mb4',
        $settings['db_host'], $settings['db_port'], $settings['db_name']);
    $pdo = new PDO($dsn, $settings['db_user'], $settings['db_password'], [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
        PDO::ATTR_TIMEOUT => 5,
    ]);
    return $pdo;
}
