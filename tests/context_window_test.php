<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(403);exit;}
require_once dirname(__DIR__).'/context_window.php';
require_once dirname(__DIR__).'/ai_client.php';
require_once dirname(__DIR__).'/session_state.php';
$n=0;
function check(bool $condition,string $label):void {global $n; if(!$condition){fwrite(STDERR,"FAIL $label\n");exit(1);}echo 'PASS '.(++$n)." $label\n";}
function msg(int $id,string $role,string $content):array{return compact('id','role','content');}
function window(array $messages,int $budget=3000,string $memory=''):array{return buildContextWindow($messages,$memory,$budget);}
function demo(array $w):string{return generateReply($w,['ai_api_key'=>''])['text'];}
$w=window([]);check($w['included_count']===0&&$w['used_tokens']>0,'empty context includes system prompt');
$m=[msg(1,'user','Tôi tên là An.'),msg(2,'assistant','Chào An!'),msg(3,'user','Tên tôi là gì?')];$w=window($m);
check($w['included_count']===3&&$w['dropped_count']===0,'short history retained');
check(array_column($w['messages'],'id')===[1,2,3],'chronological order');
check(str_contains(demo($w),'tên bạn là An.'),'demo recalls name, not question word');
check(str_contains(demo(window([msg(1,'user','Tên tôi là gì?')])),'Không tìm thấy tên'),'unknown name not invented');
check(str_contains(demo($w),'KHÔNG phải mô hình AI'),'demo marked clearly');
$long=[msg(1,'user','Tôi tên là An.'),msg(2,'assistant',str_repeat('Việt Nam ',400)),msg(3,'user','Bạn có nhớ tên tôi không?')];$w=window($long);
check(end($w['messages'])['content']===$long[2]['content'],'current question preserved');
check($w['truncated_count']===1,'long previous response shortened');
check(in_array(1,$w['summary_message_ids'],true),'old name included in extractive summary');
check(str_contains(demo($w),'tên bạn là An.'),'demo recalls name from summary');
check($w['used_tokens']+$w['output_reserve']<=$w['budget_tokens'],'input and output fit total budget');
check($w['used_tokens']===inputEstimate(contextPayload($w)),'estimate matches actual payload structure');
check($w['dropped_count']+$w['included_count']===$w['total_count'],'message counts reconcile');
$w=window([msg(1,'user',str_repeat('🌟',1600))]);check($w['included_count']===1&&$w['truncated_count']===1,'oversized latest detected for API rejection');
check(preg_match('//u',$w['messages'][0]['content'])===1,'no invalid UTF-8 after truncation');
$w=window([msg(1,'user','Tên tôi là gì?')],3000,'Tôi tên là Bình.');check(str_contains(demo($w),'tên bạn là Bình.'),'pinned memory is available');
check(contextPayload($w)[1]['role']==='user','untrusted memory not promoted to system');
$w=buildContextWindow([msg(55,'user','hello')],'',3000,55);check($w['unloaded_count']===54&&$w['dropped_count']===54,'counts older unloaded database records');
check(window([],100)['budget_tokens']===3000&&window([],99999)['budget_tokens']===12000,'budget clamped');
check(textLength('Tiếng Việt ✦')===12,'Unicode text length');
check(!sessionExpired([],10000),'anonymous session not authenticated');
check(!sessionExpired(['user_id'=>1,'created_at'=>9000,'last_activity'=>9999],10000),'active session valid');
check(sessionExpired(['user_id'=>1,'created_at'=>7000,'last_activity'=>8200],10000),'idle expiry at boundary');
check(sessionExpired(['user_id'=>1,'created_at'=>1000,'last_activity'=>29799],29800),'absolute expiry at boundary');
check(str_contains(demo(window([msg(1,'user','Tôi tên là An.'),msg(2,'user','Tôi tên là Bình.'),msg(3,'user','Tên tôi là gì?')])),'tên bạn là Bình.'),'latest explicit name wins');
// Fixed seed randomized property tests exercise UTF-8, varied budgets, long messages and memory.
mt_srand(17);$ok=true;
for($i=0;$i<250;$i++){
 $a=[];for($j=1,$count=mt_rand(0,35);$j<=$count;$j++)$a[]=msg($j,$j%2?'user':'assistant',str_repeat(['A','Tiếng Việt ','🌟','字'][mt_rand(0,3)],mt_rand(1,1200)));
 $w=window($a,mt_rand(3,12)*1000,str_repeat('ữ',mt_rand(0,260)));
 $ids=array_column($w['messages'],'id');$expected=array_slice(array_column($a,'id'),count($a)-count($ids));
 $ok=$ok&&$ids===$expected&&$w['used_tokens']+OUTPUT_RESERVE<=$w['budget_tokens']&&$w['included_count']+$w['dropped_count']===count($a)&&preg_match('//u',$w['summary'])===1;
 foreach($w['messages'] as $m)$ok=$ok&&preg_match('//u',$m['content'])===1;
 if($a&&!$ids)$ok=false;
}
check($ok,'250 randomized window invariant cases');
echo "TOTAL $n checks passed.\n";
