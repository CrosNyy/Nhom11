"""Run against local XAMPP, fresh v2 DB, no API key (DEMO). Uses only Python stdlib."""
import json, sys, uuid, urllib.request, urllib.error, http.cookiejar
BASE=(sys.argv[1] if len(sys.argv)>1 else 'http://localhost/ContextAI').rstrip('/')
class Client:
    def __init__(self):
        self.opener=urllib.request.build_opener(urllib.request.HTTPCookieProcessor(http.cookiejar.CookieJar())); self.csrf=''
    def call(self,action,data=None,status=200,query='',badcsrf=False):
        headers={'Content-Type':'application/json','X-CSRF-Token':'invalid' if badcsrf else self.csrf}
        req=urllib.request.Request(BASE+'/api.php?action='+action+query,data=None if data is None else json.dumps(data).encode(),headers=headers)
        try: resp=self.opener.open(req,timeout=65)
        except urllib.error.HTTPError as exc: resp=exc
        with resp:
            body=json.load(resp); assert resp.code==status,(action,resp.code,body)
        assert body['success']==(status<400),(action,body)
        if body.get('csrf_token'):self.csrf=body['csrf_token']
        print('PASS',action,status);return body

def main():
    a,b=Client(),Client();a.call('auth_status');a.call('dashboard',status=401)
    old=a.csrf; login={'email':'demo@contextai.local','password':'demo123'}
    a.call('login',login,badcsrf=True,status=403);a.call('login',login);assert a.csrf!=old
    a.call('session_info');c=a.call('create_conversation',{})['conversation']['id'];q='&conversation_id='+str(c)
    try:
        a.call('save_context',{'conversation_id':c,'pinned_memory':'','context_budget_tokens':3000})
        data={'conversation_id':c,'message':'Tôi tên là An.','request_id':str(uuid.uuid4())}
        a.call('send_message',data);assert a.call('send_message',data)['duplicate']
        response=a.call('send_message',{'conversation_id':c,'message':'Tên tôi là gì?','request_id':str(uuid.uuid4())});assert 'tên bạn là An.' in response['message']['content']
        m=a.call('messages',query=q)['messages'];assert [x['role'] for x in m]==['user','assistant','user','assistant']
        log=a.call('context_preview',query=q)['last_log'];assert log['response_mode']=='demo' and log['snapshot']['used_tokens']+log['snapshot']['output_reserve']<=log['budget_tokens']
        a.call('retry_response',{'conversation_id':c,'message_id':m[-2]['id']},status=409)
        a.call('send_message',{'conversation_id':c,'message':'🌟'*1600,'request_id':str(uuid.uuid4())},status=422)
        b.call('auth_status'); email='test-'+uuid.uuid4().hex+'@example.com';b.call('register',{'email':email,'full_name':'Integration Test','password':'Test123456'});b.call('messages',query=q,status=404);b.call('delete_conversation',{'conversation_id':c},status=404)
        a.call('logout',{});a.call('messages',query=q,status=401);a.call('login',login);assert len(a.call('messages',query=q)['messages'])==4
        a.call('rename_conversation',{'conversation_id':c,'title':'Integration test'})
    finally:
        a.call('delete_conversation',{'conversation_id':c});a.call('logout',{})
    print('ALL INTEGRATION CHECKS PASSED. Test registration remains in users table.')
if __name__=='__main__':main()
