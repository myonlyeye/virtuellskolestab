import requests, re, json, time, threading, sys
B='http://localhost:8080'
s=requests.Session()
s.post(B+'/wp-login.php', data={'log':'saksbehandler','pwd':'passord123','testcookie':'1'}, cookies={'wordpress_test_cookie':'WP Cookie check'}, allow_redirects=False)
k=json.loads(re.search(r'window\.sksKonfig = (\{.*?\});', s.get(B+'/skolestaben/').text).group(1))
H={'X-WP-Nonce':k['nonce']}; R=k['rot']
print('stoppEtterPlan', k['stoppEtterPlan'], 'kurs i konfig:', 'kurs' in k)
filer=[('dokumenter[]',('notat-kommunedirektor.docx',open('notat-kommunedirektor.docx','rb'))),('dokumenter[]',('soknad Montessori.pdf',open('soknad Montessori.pdf','rb')))]
d={'tittel':'Søknad om Fjellbygda montessoriskole','oppdrag':'Skriv uttalelse til Udir.','leveranse':'Uttalelse','mottaker':'Kommunestyret','kommune':'Fjellbygda','malform':'bokmål','klarsprak':'1','personvern':'1','godkjenn_plan':'1'}
sak=s.post(R+'saker', headers=H, data=d, files=filer).json(); sid=sak['id']
igang=set(); las=threading.Lock()
def kjor(n):
    rr=s.post(R+f'saker/{sid}/kjor', headers=H, json={'oppgave':n})
    with las: igang.discard(n)
def driv(til):
    while True:
        st=s.get(R+f'saker/{sid}', headers=H).json()
        if til(st): return st
        opp={o['nokkel']:o for f in st['faser'] for o in f['oppgaver']}
        feil=[(n,opp[n]['feil']) for n in st['neste'] if opp[n]['status']=='feil']
        if feil: return st
        for n in [n for n in st['neste'] if opp[n]['status']=='venter' and n not in igang]:
            with las: igang.add(n)
            threading.Thread(target=kjor,args=(n,)).start()
        time.sleep(0.5)
st=driv(lambda st: st['venter_pa']=='plan')
print('1 venter:', st['venter_pa'], '| fase:', st['fase'])
print('  spørsmål:', st['plan']['sporsmal'])
print('  rådgivere:', [r['rolle'] for r in st['plan']['radgivere']])
r=s.post(R+f'saker/{sid}/plan', headers=H, json={'handling':'ny-plan','svar':['Hovedutvalg for oppvekst',''],'kommentar':'Ta med barns beste.'})
print('2 ny plan:', r.status_code, r.json()['fase'])
st=driv(lambda st: st['venter_pa']=='plan')
print('  nye spørsmål:', st['plan']['sporsmal'], '| dialog:', [d2['type'] for d2 in st['dialog']])
rad=[{'rolle':r['rolle'],'oppdrag':r['oppdrag']} for r in st['plan']['radgivere'] if r['rolle']!='radgiver-skolefaglig']
for r2 in rad:
    if r2['rolle']=='radgiver-juss': r2['oppdrag']='Vurder bare privatskolelova § 2-1.'
rad.append({'rolle':'radgiver-personvern','oppdrag':''})
r=s.post(R+f'saker/{sid}/plan', headers=H, json={'handling':'godkjenn','radgivere':rad,'svar':[],'kommentar':''})
print('3 godkjent:', r.status_code, r.json()['fase'], [x['rolle'] for x in r.json()['plan']['radgivere']])
st=driv(lambda st: st['ferdig'] and not st['endring_pagar'])
print('4 ferdig:', st['fase'], '| versjoner', [v['nr'] for v in st['versjoner']])
ap=s.get(R+f'saker/{sid}/tekst', headers=H, params={'fil':'arbeidsplan.md'}).json()['tekst']
print('  arbeidsplan har avklaringer:', '## Avklaringer fra saksbehandleren' in ap, '| godkjenning:', re.search(r'## Godkjenning\n\n(.*)', ap).group(1))
r=s.post(R+f'saker/{sid}/endring', headers=H, json={'instruks':'Gjør vurderingen kortere og ta ut alternativene.','klarsprak':False})
print('5 endring bedt:', r.status_code, r.json()['fase'], r.json()['neste'])
r2=s.post(R+f'saker/{sid}/endring', headers=H, json={'instruks':'En til','klarsprak':False}); print('  dobbel endring avvist:', r2.status_code, r2.json().get('message','')[:60])
st=driv(lambda st: st['ferdig'] and not st['endring_pagar'])
print('  fase:', st['fase'], '| versjoner', [(v['nr'],v['type'],v['gjeldende']) for v in st['versjoner']])
print('  endret dokument:', 'konsekvensene for Fjellbygda skule veier tyngre' in st['dokument'], '| alternativer borte:', '### Alternativer' not in st['dokument'])
print('  nedlastinger:', [f['etikett'] for f in st['utfiler']])
v1=s.get(st['versjoner'][0]['word']); print('6 word v1:', v1.status_code, v1.headers.get('Content-Disposition'), len(v1.content))
print('  tekst v1 har alternativer:', '### Alternativer' in s.get(R+f'saker/{sid}/tekst', headers=H, params={'fil':'versjoner/v1.md'}).json()['tekst'])
r=s.post(R+f'saker/{sid}/versjoner/1/gjenopprett', headers=H); st=r.json()
print('7 gjenopprettet:', r.status_code, [(v['nr'],v['type']) for v in st['versjoner']], '| alternativer tilbake:', '### Alternativer' in st['dokument'])
json.dump({'sid':sid}, open('flyt-sak.json','w'))
