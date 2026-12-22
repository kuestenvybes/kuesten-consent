"""Loopback-only acceptance test for the disposable offline test shop."""
import urllib.request as u, urllib.parse as p, urllib.error, http.cookiejar, json, re, html
from pathlib import Path
assert Path('auth').is_file() and Path('pid').is_file()
jar=http.cookiejar.CookieJar()
class NoRedirect(u.HTTPRedirectHandler):
    def redirect_request(self,*args): return None
op=u.build_opener(u.ProxyHandler({}),u.HTTPCookieProcessor(jar),NoRedirect())
auth=Path('auth').read_text().strip()
def call(path,body=None,nonce=None):
    h={'X-KVC-Test':auth,'Host':'127.0.0.1:8899','User-Agent':'KVC-Test'}
    if nonce:h['Nonce']=nonce
    if isinstance(body,dict):body=json.dumps(body).encode();h['Content-Type']='application/json'
    if isinstance(body,bytes) and 'admin-ajax' in path:
        h.update({'X-KVC':'1','Origin':'http://127.0.0.1:8899'})
    try:
        r=op.open(u.Request('http://127.0.0.1:38179/'+path,body,h),timeout=50)
    except urllib.error.HTTPError as e:
        if e.code!=302: print('HTTP error',e.code)
        raise
    return r.read().decode(), r.headers
def choose(mode):
    data,h=call('?page_id=6')
    assert 'no-store' in h.get('Cache-Control',''),h.get('Cache-Control')
    attrs=re.search('id="kvc-interface"([^>]+)>',data)[1]
    d=dict(re.findall('data-([a-z]+)="([^"]*)"',attrs))
    names=re.findall('type="checkbox" name="([^"]+)"',data.split('id="kvc-interface"')[1].split('</form>')[0])
    assert 'google-analytics' in names,names
    form=dict(action='kvc_record',_ajax_nonce=d['nonce'],previous=d['previous'],event=d['event'],policy=d['version'],mode=mode,selection=json.dumps({n:mode=='custom' and n=='google-analytics' for n in names}))
    result=json.loads(call('wp-admin/admin-ajax.php',p.urlencode(form).encode())[0])
    assert result['success'],str(result)[:80]
    jar.set_cookie(http.cookiejar.Cookie(0,d['cookie'],result['data']['token'],None,False,'127.0.0.1',False,False,'/',True,False,None,True,None,None,{},False))
    data,h=call('?page_id=6')
    assert ('src="https://www.google-analytics.com/analytics.js"' in data)==(mode=='custom')
    assert 'src="https://www.youtube-nocookie.com/embed/fixture"' not in data
    assert ('google-analytics.com' in h.get('Content-Security-Policy',''))==(mode=='custom')
    assert 'no-store' in h.get('Cache-Control','')
    public,headers=call('')
    assert 'no-store' in headers.get('Cache-Control','')
    assert ('src="https://www.google-analytics.com/analytics.js"' in public)==(mode=='custom')
    assert ('google-analytics.com' in headers.get('Content-Security-Policy',''))==(mode=='custom')
    if Path('wp/wp-content/mu-plugins/loaded.php').exists():
        assert headers.get('X-Kvc-Loaded')==('ga' if mode=='custom' else 'none')
    assert 'kvc-runtime' in public
    print(mode,'public page, cart HTML, policy and cache OK')
def api(path,body=None,nonce=None):
    data,h=call('?rest_route=/wc/store/v1/'+path,body,nonce)
    return json.loads(data),h.get('Nonce')
choose('reject')
cart,token=api('cart')
cart,token=api('cart/add-item',{'id':int(Path('pid').read_text()),'quantity':1},token)
assert cart['items_count']==1
assert any(c.name.startswith('wp_woocommerce_session_') for c in jar)
choose('custom')
choose('reject')
cart,token=api('cart')
assert cart['items_count']==1,cart['items_count']
print('Cart retained, payment options',cart.get('payment_methods'))
address=dict(first_name='Test',last_name='Offline',address_1='Testweg 1',postcode='20095',city='Hamburg',country='DE',email='shop@example.invalid',phone='040000000')
checkout,token=api('checkout',dict(billing_address=address,shipping_address=address,payment_method='bacs',payment_data=[],create_account=False),token)
print('Order',checkout['order_id'],checkout['status'],checkout['payment_result']['payment_status'])
assert checkout['payment_result']['payment_status']=='success'
url=p.urlsplit(checkout['payment_result']['redirect_url'])
assert url.hostname=='127.0.0.1'
data,_=call(url.path.lstrip('/')+'?'+url.query)
assert 'woocommerce-order-received' in data or 'woocommerce-thankyou-order-received' in data
assert api('cart')[0]['items_count']==0
print('Return and empty cart OK')
Path('order-id').write_text(str(checkout['order_id']))
if Path('customer').exists():
    call('wp-login.php')
    try:
        call('wp-login.php',p.urlencode({'log':'kvc_local_customer','pwd':Path('customer').read_text(),'wp-submit':'Log In','testcookie':'1'}).encode())
    except urllib.error.HTTPError as error:
        if error.code!=302: raise
    assert any(c.name.startswith('wordpress_logged_in_') for c in jar)
    myaccount,_=call('?page_id=8')
    assert 'woocommerce-MyAccount-navigation' in myaccount and 'src="https://www.google-analytics.com/analytics.js"' not in myaccount
    print('Customer login and account after rejection OK')
