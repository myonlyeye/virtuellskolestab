import requests, re, json, time, threading, os
B='http://localhost:8080'
s=requests.Session()
s.post(B+'/wp-login.php', data={'log':'saksbehandler','pwd':'passord123','testcookie':'1'}, cookies={'wordpress_test_cookie':'WP Cookie check'}, allow_redirects=False)
k=json.loads(re.search(r'window\.sksKonfig = (\{.*?\});', s.get(B+'/skolestaben/').text).group(1))
H={'X-WP-Nonce':k['nonce']}; R=k['rot']
sid=json.load(open('flyt-sak.json'))['sid']
st=s.get(R+f'saker/{sid}', headers=H).json()
print('1 roller:', [(r['rolle'],r['type']) for r in st['samtale_roller']], '| kan_sporre:', repr(st['kan_sporre']))
dok_for=st['dokument']; v_for=[v['nr'] for v in st['versjoner']]
t=time.time()
r=s.post(R+f'saker/{sid}/sporsmal', headers=H, json={'rolle':'skolesjef','sporsmal':'Hvorfor anbefaler du alternativ B?'})
print('2 skolesjef:', r.status_code, round(time.time()-t,1),'s')
st=r.json(); e=st['samtale'][-1]
print('  ', e['nr'], e['status'], e['versjon'], '|', e['svar'][:400].replace('\n',' '))
print('  dokument uendret:', st['dokument']==dok_for, '| versjoner uendret:', [v['nr'] for v in st['versjoner']]==v_for, '| fase:', st['fase'])
r=s.post(R+f'saker/{sid}/sporsmal', headers=H, json={'rolle':'radgiver-juss','sporsmal':'Er vedtakspunkt 2 innenfor kommunens myndighet?'})
e=r.json()['samtale'][-1]; print('3 juss:', r.status_code, e['nr'], '|', e['svar'][:300].replace('\n',' '))
r=s.post(R+f'saker/{sid}/sporsmal', headers=H, json={'rolle':'kontroll-motpartsleser','sporsmal':'Hva er det svakeste punktet nå?'})
e=r.json()['samtale'][-1]; print('4 motpart:', r.status_code, '|', e['svar'][:300].replace('\n',' '))
r=s.post(R+f'saker/{sid}/sporsmal', headers=H, json={'rolle':'radgiver-skolefaglig','sporsmal':'x'})
print('5 ukjent rolle:', r.status_code, r.json().get('message'))
r=s.post(R+f'saker/{sid}/sporsmal', headers=H, json={'rolle':'skolesjef','sporsmal':'  '})
print('6 tomt:', r.status_code, r.json().get('message'))
# Samtidighet: to spørsmål samtidig
res={}
def sp(n): res[n]=s.post(R+f'saker/{sid}/sporsmal', headers=H, json={'rolle':'skolesjef','sporsmal':'Samtidig '+n})
open('treg-sporsmal','w').close()
a=threading.Thread(target=sp,args=('A',)); a.start(); time.sleep(1.5)
mid=s.get(R+f'saker/{sid}', headers=H).json()
print('7 underveis:', [ (x['nr'],x['status']) for x in mid['samtale']], '| kan_sporre:', mid['kan_sporre'])
sp('B'); print('  samtidig B avvist:', res['B'].status_code, res['B'].json().get('message'))
r=s.post(R+f'saker/{sid}/endring', headers=H, json={'instruks':'x','klarsprak':False}); print('  endring mens spørsmål går:', r.status_code, r.json().get('fase', r.json().get('message')))
a.join(); os.remove('treg-sporsmal')
st=res['A'].json(); print('  A ferdig:', res['A'].status_code, st['samtale'][-1]['status'], '| endring_pagar:', st['endring_pagar'])
