<?php
// Sao chép thành config.local.php nếu muốn dùng AI thật hoặc chỉnh MySQL.
// KHÔNG chia sẻ file chứa API key.
return [
    'db_host' => '127.0.0.1',
    'db_port' => 3306,
    'db_name' => 'context_ai_v2',
    'db_user' => 'root',
    'db_password' => '',
    'ai_api_key' => '', // Để trống: chế độ mô phỏng minh bạch.
    'ai_model' => 'gpt-4o-mini',
];
