# Sakstypen «ROS og DPIA» er fjernet i versjon 1.9.0. Testen sjekker at den ikke kan velges lenger,
# og at en ROS-sak laget før det fortsatt kan åpnes, endres, gjenopprettes og lastes ned.
import requests, re, json, time, threading, subprocess
B='http://localhost:8080'
s=requests.Session()
s.post(B+'/wp-login.php', data={'log':'saksbehandler','pwd':'passord123','testcookie':'1'}, cookies={'wordpress_test_cookie':'WP Cookie check'}, allow_redirects=False)
side=s.get(B+'/skolestaben/').text
k=json.loads(re.search(r'window\.sksKonfig = (\{.*?\});', side).group(1))
H={'X-WP-Nonce':k['nonce']}; R=k['rot']
print('1 konfig uten ROS:', 'rosStab' not in k and 'systemtyper' not in k)

# Et skjema som sendes slik ROS-skjemaet gjorde, blir avvist fordi tittel og oppdrag mangler.
d={'sakstype':'ros-dpia','verktoy':'Lesesenteret Pluss','leverandor':'Lesesenteret AS','brukere':'5.–7. trinn','kommune':'Fjellbygda','personvern':'1'}
r=s.post(R+'saker', headers=H, data=d)
print('2 ROS-skjema avvist:', r.status_code, r.json().get('message'))

# Med tittel og oppdrag blir det en vanlig sak.
d.update({'tittel':'Lesesenteret Pluss','oppdrag':'Skriv et notat om verktøyet.','leveranse':'Notat','godkjenn_plan':'0'})
sak=s.post(R+'saker', headers=H, data=d).json(); sid=sak['id']
print('3 vanlig sak i stedet:', sak['bestilling']['sakstype'], '|', sak['bestilling']['leveranse'], '| verktøyfelt lagret:', 'verktoy' in sak['bestilling'])

igang=set(); las=threading.Lock()
def kjor(n):
    s.post(R+f'saker/{sid}/kjor', headers=H, json={'oppgave':n})
    with las: igang.discard(n)
def driv(til):
    while True:
        st=s.get(R+f'saker/{sid}', headers=H).json()
        if til(st): return st
        opp={o['nokkel']:o for f in st['faser'] for o in f['oppgaver']}
        feil=[(n,opp[n]['feil']) for n in st['neste'] if opp[n]['status']=='feil']
        if feil: print('  FEIL:', feil); return st
        for n in [n for n in st['neste'] if opp[n]['status']=='venter' and n not in igang]:
            with las: igang.add(n)
            threading.Thread(target=kjor,args=(n,)).start()
        time.sleep(0.5)
st=driv(lambda st: st['ferdig'] and not st['endring_pagar'])
print('  ferdig:', st['ferdig'], '| kontrollører:', [o['nokkel'] for f in st['faser'] for o in f['oppgaver'] if o['nokkel'].startswith('kontroll')])

# Saken gjøres om til en ROS-sak fra før 1.9.0.
print(' ', subprocess.run(['php','gjor-til-eldre-ros.php',str(sid)],capture_output=True,text=True).stdout.strip())
r=s.get(R+f'saker/{sid}', headers=H); st=r.json()
print('4 eldre ROS-sak åpnes:', r.status_code, '| sakstype:', st['bestilling']['sakstype'], '| tabell med farger:', '{{hoy}}' in st['dokument'])

r=s.post(R+f'saker/{sid}/endring', headers=H, json={'instruks':'Gjør vurderingen kortere.','klarsprak':False})
print('5 endring bedt:', r.status_code)
st=driv(lambda st: st['ferdig'] and not st['endring_pagar'])
print('  versjoner:', [(v['nr'],v['type']) for v in st['versjoner']], '| nedlastinger:', [f['etikett'] for f in st['utfiler']])
eldre=[f for f in st['utfiler'] if 'leverandoren' in f['navn'] or 'pastander' in f['navn']]
print('  de eldre ROS-filene er med:', [(f['navn'], s.get(f['url']).status_code) for f in eldre])
for f in st['utfiler']:
    if f['navn'].endswith('.docx'):
        r=s.get(f['url']); print('  ', f['navn'], r.status_code, len(r.content))
        break

r=s.post(R+f'saker/{sid}/versjoner/1/gjenopprett', headers=H)
print('6 gjenopprettet:', r.status_code, [(v['nr'],v['type']) for v in r.json().get('versjoner',[])])
md=[f for f in r.json().get('utfiler',[]) if f.get('md')]
if md:
    t=s.get(md[0]['md']['url']).text; print('  markdown uten fargemarkører:', '{{' not in t)
