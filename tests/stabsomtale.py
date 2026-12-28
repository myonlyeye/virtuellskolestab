# Det ferdige dokumentet skal ikke vise til de virtuelle rådgiverne. Testen sjekker gjenkjenningen,
# at regelen er med i instruksen, at skolesjefen får setningene i utkastet tilbake til retting, og at
# saksbehandleren får beskjed når staben fortsatt er nevnt. Flagget «nevner-radgivere» får attrappen
# til å bryte regelen, både i utkastet og i det ferdige dokumentet.
import requests, re, json, time, threading, subprocess, os
subprocess.run(['php','stabsomtale.php'],check=True)
B='http://localhost:8080'; s=requests.Session()
s.post(B+'/wp-login.php', data={'log':'saksbehandler','pwd':'passord123','testcookie':'1'}, cookies={'wordpress_test_cookie':'WP Cookie check'}, allow_redirects=False)
k=json.loads(re.search(r'window\.sksKonfig = (\{.*?\});', s.get(B+'/skolestaben/').text).group(1))
H={'X-WP-Nonce':k['nonce']}; R=k['rot']; MERKE='Se over før saken sendes ut'
def driv(sid):
    igang=set(); las=threading.Lock()
    def kjor(n):
        s.post(R+f'saker/{sid}/kjor', headers=H, json={'oppgave':n})
        with las: igang.discard(n)
    while True:
        st=s.get(R+f'saker/{sid}', headers=H).json()
        if st['ferdig'] and not st['endring_pagar']: return st
        opp={o['nokkel']:o for f in st['faser'] for o in f['oppgaver']}
        assert not [n for n in st['neste'] if opp[n]['status']=='feil'], 'et steg feilet'
        for n in [n for n in st['neste'] if opp[n]['status']=='venter' and n not in igang]:
            with las: igang.add(n)
            threading.Thread(target=kjor,args=(n,)).start()
        time.sleep(0.5)
def ny_sak():
    d={'tittel':'Stabsomtale','oppdrag':'Skriv uttalelse.','leveranse':'Uttalelse','kommune':'Fjellbygda','personvern':'1','godkjenn_plan':'0'}
    sid=s.post(R+'saker', headers=H, data=d).json()['id']
    return sid, driv(sid)
try:
    open('nevner-radgivere','w').close()
    sid,st=ny_sak()
    instruks=open('siste-revisjon.txt').read()
    assert '## Vurderingene i dokumentet er kommunens egne' in instruks, 'regelen mangler i instruksen'
    i=instruks.find('### Setninger som ser ut til å vise til staben'); assert i>0
    print('2 setningen fra utkastet er sendt til retting:', '> Juridisk rådgiver anbefaler at kommunen er varsom.' in instruks[i:])
    print('3 beskjed til saksbehandleren:', st['melding'].count(MERKE)==1, '|', st['melding'].split(MERKE)[1][-110:].strip().replace('\n',' '))
    st=s.post(R+f'saker/{sid}/versjoner/1/gjenopprett', headers=H).json()
    print('4 beskjeden står én gang også etter gjenoppretting:', st['melding'].count(MERKE)==1)
    assert st['melding'].count(MERKE)==1
    s.post(R+f'saker/{sid}/endring', headers=H, json={'instruks':'Legg til mer om skyss.','klarsprak':True}); st=driv(sid)
    for navn in ['endring','klarsprak']:
        t=open(f'siste-{navn}.txt').read(); i=t.find('### Setninger som ser ut til å vise til staben')
        print(f'  setningen er sendt til retting i steget {navn}:', i>0 and 'har påpekt at elevene må høres' in t[i:]); assert i>0
finally:
    os.path.exists('nevner-radgivere') and os.remove('nevner-radgivere')
sid,st=ny_sak()
print('5 vanlig sak uten omtale: ingen beskjed', MERKE not in st['melding'], '| ingen liste i instruksen', '### Setninger som ser ut' not in open('siste-revisjon.txt').read())
assert MERKE not in st['melding']
