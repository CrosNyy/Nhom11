<?php
declare(strict_types=1);
function sessionExpired(array $state, int $now, int $idle=1800, int $absolute=28800): bool {
    return isset($state['user_id']) && ($now-(int)($state['last_activity']??0)>=$idle || $now-(int)($state['created_at']??0)>=$absolute);
}
function resetSession(?int $userId=null): void {
    $_SESSION=[];
    if (!session_regenerate_id(true)) throw new RuntimeException('Không thể tạo phiên mới.');
    $_SESSION=['created_at'=>time(),'last_activity'=>time(),'csrf'=>bin2hex(random_bytes(24))];
    if ($userId!==null) $_SESSION['user_id']=$userId;
}
