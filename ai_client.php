<?php
declare(strict_types=1);
require_once __DIR__ . '/context_window.php';
/** Local demonstration uses only selected context, never the complete DB. It is not an LLM. */
function generateReply(array $context, array $settings): array {
    $key=trim((string)($settings['ai_api_key']??''));
    if ($key==='') {
        $latest=''; $previous=[];
        foreach ($context['messages'] as $m) if ($m['role']==='user') { if ($latest!=='') $previous[]=$latest; $latest=$m['content']; }
        $name=null;
        // Only explicit name declarations; no name guessed from other text.
        $summaryUserLines=array_values(array_filter(explode("\n",$context['summary']),fn($line)=>preg_match('/^#\d+ Bạn: /u',$line)));
        $isQuestion=(bool)(preg_match('/(?:tên|name)/iu',$latest) && preg_match('/(?:gì|nhớ|what|who|không\?|khong\?)/iu',$latest));
        foreach (array_merge($summaryUserLines,[$context['memory']],$previous,$isQuestion?[]:[$latest]) as $source) {
            if (preg_match_all('/(?:tôi tên là|mình tên là|tui tên là|tên tôi là|my name is)\s+([\p{L}\p{M}][\p{L}\p{M} \-]{0,65})(?=[.!?\n,;]|$)/iu',$source,$matches)) { foreach($matches[1] as $candidate) if (!preg_match('/^(gì|ai|what|who|bao nhiêu)$/iu',trim($candidate))) $name=trim($candidate); }
        }
        if ($isQuestion) $answer=$name!==null?"Theo ngữ cảnh đang có, tên bạn là {$name}.":'Không tìm thấy tên của bạn trong ngữ cảnh đang có.';
        elseif ($name!==null && preg_match('/(?:tên là|tên tôi là|my name is)/iu',$latest)) $answer="Đã nhận thông tin tên: {$name}. Hãy thử hỏi lại ở lượt tiếp theo.";
        else $answer='Đã nhận: '.fitExcerpt($latest,180).'. Thử nhập “Tôi tên là An.” rồi hỏi “Bạn có nhớ tên tôi không?”.';
        return ['mode'=>'demo','text'=>"DEMO CỤC BỘ — đối chiếu theo quy tắc, KHÔNG phải mô hình AI.\n\n{$answer}\n\nNgữ cảnh: {$context['included_count']}/{$context['total_count']} tin trực tiếp; {$context['dropped_count']} tin ngoài khung; ".count($context['summary_message_ids']).' tin có trích lược.','input_tokens'=>null,'output_tokens'=>null];
    }
    if (!function_exists('curl_init')) throw new RuntimeException('PHP chưa bật extension cURL.');
    $payload=json_encode(['model'=>(string)$settings['ai_model'],'messages'=>contextPayload($context),'max_completion_tokens'=>OUTPUT_RESERVE],JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR);
    $curl=curl_init('https://api.openai.com/v1/chat/completions');
    curl_setopt_array($curl,[CURLOPT_RETURNTRANSFER=>true,CURLOPT_POST=>true,CURLOPT_POSTFIELDS=>$payload,CURLOPT_HTTPHEADER=>['Content-Type: application/json','Authorization: Bearer '.$key],CURLOPT_CONNECTTIMEOUT=>8,CURLOPT_TIMEOUT=>40]);
    try { $response=curl_exec($curl); $status=(int)curl_getinfo($curl,CURLINFO_HTTP_CODE); } finally { curl_close($curl); }
    if ($response===false) throw new RuntimeException('Không kết nối được dịch vụ AI.');
    $json=json_decode($response,true);
    if ($status<200 || $status>=300 || !is_array($json)) throw new RuntimeException('Dịch vụ AI trả lỗi HTTP '.$status.'. Kiểm tra API key, model và hạn mức.');
    $text=$json['choices'][0]['message']['content']??null;
    if (!is_string($text)||trim($text)==='') throw new RuntimeException('AI chưa trả về văn bản.');
    return ['text'=>textSlice(trim($text),0,20000),'mode'=>'ai','input_tokens'=>isset($json['usage']['prompt_tokens'])?(int)$json['usage']['prompt_tokens']:null,'output_tokens'=>isset($json['usage']['completion_tokens'])?(int)$json['usage']['completion_tokens']:null];
}
