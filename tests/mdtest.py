import requests, re, json
B='http://localhost:8080'; s=requests.Session()
s.post(B+'/wp-login.php', data={'log':'saksbehandler','pwd':'passord123','testcookie':'1'}, cookies={'wordpress_test_cookie':'WP Cookie check'}, allow_redirects=False)
k=json.loads(re.search(r'window\.sksKonfig = (\{.*?\});', s.get(B+'/skolestaben/').text).group(1)); H={'X-WP-Nonce':k['nonce']}; R=k['rot']
sid=s.get(R+'saker',headers=H).json()[0]['id']; st=s.get(R+f'saker/{sid}',headers=H).json()
for f in st['utfiler']:
    if f.get('md'):
        r=s.get(f['md']['url']); print(f"{f['md']['navn']:45} {r.status_code} {r.headers.get('content-type')} {len(r.content)} | markører igjen: {'{{' in r.text or 'SIDESKIFT' in r.text}")
    else: print(f"{f['navn']:45} (ingen md)")
v=st['versjoner'][0]; r=s.get(v['markdown']); print('versjon', v['nr'], r.status_code, r.headers.get('content-disposition'), r.text[:50].replace('\n',' '))
r=s.get(R+f'saker/{sid}/last-ned', params={'fil':'bestilling.json'}); print('ikke tillatt fil:', r.status_code)
