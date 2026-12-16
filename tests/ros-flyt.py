import requests, re, json, time, threading, sys, zipfile, io
B='http://localhost:8080'
s=requests.Session()
s.post(B+'/wp-login.php', data={'log':'saksbehandler','pwd':'passord123','testcookie':'1'}, cookies={'wordpress_test_cookie':'WP Cookie check'}, allow_redirects=False)
k=json.loads(re.search(r'window\.sksKonfig = (\{.*?\});', s.get(B+'/skolestaben/').text).group(1))
H={'X-WP-Nonce':k['nonce']}; R=k['rot']
print('rosStab', k['rosStab'])
print('roller', [ (i,r['type']) for i,r in k['roller'].items() if 'person' in i or 'sikker' in i or 'kontroll' in i])
# Siste vanlige sak: kontrollører
saker=s.get(R+'saker',headers=H).json()
forrige=s.get(R+f"saker/{saker[0]['id']}",headers=H).json()
print('forrige sak kontroll:', [o['nokkel'] for f in forrige['faser'] if f['navn']=='kontroll' for o in f['oppgaver']])

open('/tmp/kommunens-mal.txt','w').write('KOMMUNENS DPIA-MAL\n\n1. Om behandlingen\n2. Risiko\n3. Tiltak\n')
filer=[('dokumenter[]',('databehandleravtale.docx',open('notat-kommunedirektor.docx','rb'))),('dokumenter[]',('kommunens-mal.txt',open('/tmp/kommunens-mal.txt','rb')))]
d={'sakstype':'ros-dpia','verktoy':'Lesesenteret Pluss','leverandor':'Lesesenteret AS','systemtype':'Digitalt læremiddel','oppdrag':'Lesetrening på mellomtrinnet.','brukere':'Elever og lærere på 5.–7. trinn','kjent':'Feide','kommune':'Fjellbygda','malform':'bokmål','personvern':'1','godkjenn_plan':'1','eksport':'1','mal':'kommunens-mal.txt','klarsprak':'1'}
sak=s.post(R+'saker', headers=H, data=d, files=filer).json(); sid=sak['id']
print('opprettet:', sak['tittel'], '|', sak['bestilling']['leveranse'], '| mal:', sak['bestilling']['mal'], '| rådgivere:', sak['bestilling']['radgivere'], '| pragmatiker:', sak['bestilling']['pragmatiker'])
print('faser:', [f['navn'] for f in sak['faser']])
igang=set(); las=threading.Lock()
def kjor(n):
    rr=s.post(R+f'saker/{sid}/kjor', headers=H, json={'oppgave':n})
    with las: igang.discard(n)
def driv(til):
    while True:
        st=s.get(R+f'saker/{sid}', headers=H).json()
        if til(st): return st
        opp={o['nokkel']:o for f in st['faser'] for o in f['oppgaver']}
        feil=[(n,opp[n]['feil']) for n in opp if opp[n]['status']=='feil']
        if feil: print('FEIL', feil); return st
        for n in [n for n in st['neste'] if opp[n]['status']=='venter' and n not in igang]:
            with las: igang.add(n)
            threading.Thread(target=kjor,args=(n,)).start()
        time.sleep(0.4)
st=driv(lambda st: st['venter_pa']=='plan')
print('plan: rådgivere', [r['rolle'] for r in st['plan']['radgivere']])
rad=[{'rolle':r['rolle'],'oppdrag':r['oppdrag']} for r in st['plan']['radgivere']]
r=s.post(R+f'saker/{sid}/plan', headers=H, json={'handling':'godkjenn','radgivere':rad,'svar':[],'kommentar':''})
st=driv(lambda st: st['ferdig'] and not st['endring_pagar'])
print('ferdig:', st['fase'])
print('faser:', [(f['navn'], [o['nokkel'] for o in f['oppgaver']]) for f in st['faser']])
print('filer:', [f['etikett'] for f in st['utfiler']])
open('/tmp/ros-dokument.md','w').write(st['dokument'])
for f in st['utfiler']:
    rr=s.get(f['url'])
    open('/tmp/'+f['navn'],'wb').write(rr.content)
    print('  ', f['navn'], rr.status_code, rr.headers.get('content-type'), len(rr.content))
print('ingen json-fil:', not any(f['navn'].endswith('.json') for f in st['utfiler']))
# Endring
r=s.post(R+f'saker/{sid}/endring', headers=H, json={'instruks':'Endre konklusjonen.','klarsprak':False})
st=driv(lambda st: st['ferdig'] and not st['endring_pagar'])
print('endring:', st['fase'], '| risikoer beholdt:', 'R6' in st['dokument'], '| ny konklusjon:', 'kan tas i bruk.' in st['dokument'], '| klarspråkfil borte:', not any('klarsprak' in f['navn'] for f in st['utfiler']))
r=s.post(R+f'saker/{sid}/versjoner/1/gjenopprett', headers=H)
st=r.json()
print('gjenopprett v1:', [v['nr'] for v in st['versjoner']], '| gammel konklusjon tilbake:', 'akseptabel når tiltakene' in st['dokument'])
json.dump(st,open('/tmp/ros-tilstand.json','w'),ensure_ascii=False)
