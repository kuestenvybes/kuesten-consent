"""macOS Safari smoke test. Local disposable fixture, no real tracker or WordPress account."""
from http.server import BaseHTTPRequestHandler, HTTPServer
from pathlib import Path
from urllib.parse import parse_qs
import subprocess, secrets, time, json
key=secrets.token_hex(8)
cookie='kvc_safari_'+key
track='kvc_measure_'+key
endpoint='/'+key
stages=['initial','reject','accept','revoke']
hits=[]
stage=0
class Page(BaseHTTPRequestHandler):
    def log_message(self,*a): pass
    def reply(self, body, mime='text/html'):
        self.send_response(200)
        self.send_header('Content-Type',mime+'; charset=utf-8')
        self.send_header('Cache-Control','no-store')
        self.end_headers()
        self.wfile.write(body.encode())
    def do_GET(self):
        if self.path in ['/runtime.js','/consent.js']:
            return self.reply((Path(__file__).resolve().parents[1]/'assets'/self.path[1:]).read_text(),'application/javascript')
        if self.path==endpoint+'/hit':
            hits.append(stage)
            return self.reply('ok')
        if self.path!=endpoint or stage>=4:return self.send_error(404)
        granted=stage==2
        config={'rules':{'test':{'allowed':granted,'essential':False,'hosts':['127.0.0.1'+endpoint+'/hit'],'cookies':[track]}},'measure':[],'cookiePrefixes':[],'endpoint':endpoint,'selfTest':True}
        self.reply(f"""<!doctype html><meta charset=utf-8><title>Küsten Consent · Safari</title>
        <script data-config='{json.dumps(config)}' src="/runtime.js"></script>
        <h1>Küsten Consent · Lokaler Safari-Test</h1>
        <div id="kvc-interface" data-event="test" data-prompt="1" data-cookie="{cookie}" data-previous="" data-cleanup="{{}}" data-age="30" data-path="/" data-endpoint="{endpoint}">
        <dialog><form><h2 id="kvc-title">Test</h2><div class="kvc-error"></div><div class="kvc-services"><input name="test" type="checkbox" {'checked' if granted else ''}></div>
        <button type="button" data-kvc-decision="reject">Ablehnen</button><button type="button" data-kvc-decision="accept">Annehmen</button></form></dialog></div>
        <script src="/consent.js"></script><script>
        (async()=>{{
            document.cookie="{track}=1; Max-Age=10; Path=/";
            const stored=document.cookie.split('; ').includes('{track}=1');
            const loaded=await fetch('{endpoint}/hit').then(r=>r.ok,()=>false);
            document.cookie="{track}=; Max-Age=0; Path=/";
            const result=await fetch('{endpoint}/check',{{method:'POST',body:JSON.stringify([stored,loaded])}});
            if (!result.ok) throw Error('Test failed');
            if ({stage}===3) {{
                document.cookie='{cookie}=; Max-Age=0; Path=/';
                document.querySelector('dialog').close();
                document.querySelector('h1').textContent='Safari · Vier lokale Prüfungen bestanden';
            }} else document.querySelector('[data-kvc-decision={"accept" if stage==1 else "reject"}]').click();
        }})()</script>""")
    def do_POST(self):
        global stage
        data=self.rfile.read(int(self.headers['content-length'])).decode()
        if self.path==endpoint+'/check':
            state=json.loads(data)
            print(stages[stage],state,flush=True)
            if state!=[stage==2]*2:return self.send_error(400)
            if stage==3:stage+=1
            return self.reply('ok')
        if self.path!=endpoint:return self.send_error(404)
        form=parse_qs(data)
        if form.get('action')!=['kvc_record'] or form.get('mode')!=['accept' if stage==1 else 'reject']:return self.send_error(400)
        stage+=1
        self.reply(json.dumps({'success':True,'data':{'token':secrets.token_hex(32)}}),'application/json')
with HTTPServer(('127.0.0.1',8919),Page) as server:
    server.timeout=1
    subprocess.run(['open','-a','Safari','http://127.0.0.1:8919'+endpoint],check=True)
    start=time.monotonic()
    while stage<4 and time.monotonic()-start<40: server.handle_request()
    assert stage==4 and hits==[2],(stage,hits)
