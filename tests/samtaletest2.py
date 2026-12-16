import requests, re, json, time, os
B='http://localhost:8080'
s=requests.Session()
s.post(B+'/wp-login.php', data={'log':'saksbehandler','pwd':'passord123','testcookie':'1'}, cookies={'wordpress_test_cookie':'WP Cookie check'}, allow_redirects=False)
k=json.loads(re.search(r'window\.sksKonfig = (\{.*?\});', s.get(B+'/skolestaben/').text).group(1))
H={'X-WP-Nonce':k['nonce']}; R=k['rot']
sid=json.load(open('flyt-sak.json'))['sid']
def ferdig():
    while True:
        st=s.get(R+f'saker/{sid}', headers=H).json()
        if not st['neste']: return st
        for n in st['neste']: s.post(R+f'saker/{sid}/kjor', headers=H, json={'oppgave':n})
st=ferdig(); print('0', st['fase'])
# Bruk som endring
r=s.post(R+f'saker/{sid}/endring', headers=H, json={'instruks':'Gjør endringene skolesjefen foreslår i svaret på spørsmål 1.','klarsprak':False,'samtale':[1]})
print('1 endring med samtale:', r.status_code)
st=ferdig()
lg=open('wp/wp-content/uploads/virtuell-skolestab/'+[d for d in os.listdir('wp/wp-content/uploads/virtuell-skolestab') if d.startswith(str(sid)+'-') or True][0]) if False else None
print('  fase:', st['fase'], '| siste versjon:', st['versjoner'][-1]['instruks'])
# Finn prompten i mock-loggen er ikke mulig; sjekk lagret endring i meta via tilstand? Bruk logg-fil:
# Nedlasting
r=s.get(st['samtale_md']); print('2 md:', r.status_code, r.headers.get('Content-Type'), r.headers.get('Content-Disposition'))
print(r.text[:500])
# Slett
r=s.delete(R+f'saker/{sid}/sporsmal/2', headers=H); print('3 slett 2:', r.status_code, [e['nr'] for e in r.json()['samtale']])
r=s.delete(R+f'saker/{sid}/sporsmal/99', headers=H); print('  slett ukjent:', r.status_code, r.json().get('message'))
# Feil
open('sporsmal-feil','w').close()
r=s.post(R+f'saker/{sid}/sporsmal', headers=H, json={'rolle':'skolesjef','sporsmal':'Dette feiler'}); os.remove('sporsmal-feil')
e=r.json()['samtale'][-1]; print('4 feil:', r.status_code, e['status'], e['feil'], '| kan_sporre:', repr(r.json()['kan_sporre']))
r=s.post(R+f'saker/{sid}/sporsmal', headers=H, json={'rolle':'skolesjef','sporsmal':'Dette virker'})
print('  nytt etter feil:', r.status_code, [(e['nr'],e['status']) for e in r.json()['samtale']])
print('5 bruk:', r.json()['bruk'])
