import requests, re, json, time, threading, os
B='http://localhost:8080'; s=requests.Session()
s.post(B+'/wp-login.php', data={'log':'saksbehandler','pwd':'passord123','testcookie':'1'}, cookies={'wordpress_test_cookie':'WP Cookie check'}, allow_redirects=False)
k=json.loads(re.search(r'window\.sksKonfig = (\{.*?\});', s.get(B+'/skolestaben/').text).group(1))
H={'X-WP-Nonce':k['nonce']}; R=k['rot']
filer=[('dokumenter[]',('notat-kommunedirektor.docx',open('notat-kommunedirektor.docx','rb')))]
d={'sakstype':'samtale','tittel':'Ny ordning for leksehjelp','oppdrag':'Kommunestyret vil ha gratis leksehjelp på 5.–7. trinn fra høsten.','forste':'Hvilke modeller bør vi vurdere?','kommune':'Fjellbygda','malform':'bokmål','personvern':'1','radgivere':'radgiver-okonomi,radgiver-juss,radgiver-skolefaglig'}
st=s.post(R+'saker', headers=H, data=d, files=filer).json(); sid=st['id']
print('1 opprettet:', sid, '| fase:', st['fase'], '| neste:', st['neste'], '| faser:', st['faser'])
print('  roller:', [r['rolle'] for r in st['samtale_roller']])
igang=set(); las=threading.Lock()
def kjor(n):
    s.post(R+f'saker/{sid}/kjor', headers=H, json={'oppgave':n})
    with las: igang.discard(n)
def driv(prov=()):
    prov=set(prov); seen=[]
    while True:
        st=s.get(R+f'saker/{sid}', headers=H).json()
        so=st['samtale_oppgaver'] or {}
        start=[n for n in st['neste'] if n not in igang and (so.get(n,{}).get('status','venter')=='venter' or (n in prov and so.get(n,{}).get('status')=='feil'))]
        for n in start:
            prov.discard(n); seen.append(n)
            with las: igang.add(n)
            threading.Thread(target=kjor,args=(n,)).start()
        if not st['neste'] and not igang: return st, seen
        if any(so.get(n,{}).get('status')=='feil' for n in st['neste']) and not igang and not (set(st['neste'])&prov): return st, seen
        time.sleep(0.4)
t=time.time(); st,seen=driv()
e=st['samtale'][-1]
print('2 svar 1:', round(time.time()-t,1),'s | steg:', seen)
print('  ', e['status'], '| innspill:', [(i['rolle'], i['status'], (i['svar'] or '')[:40]) for i in e['innspill']])
print('  svar:', e['svar'][:150].replace('\n',' '), '| fase:', st['fase'], '| bruk:', st['bruk'])
# oppfølging uten stab
r=s.post(R+f'saker/{sid}/sporsmal', headers=H, json={'rolle':'skolesjef','sporsmal':'Et enkelt oppfølgingsspørsmål: hva med 4. trinn?'}); print('3 oppfølging:', r.status_code, r.json()['neste'])
st,seen=driv(); e=st['samtale'][-1]; print('  steg:', seen, '|', e['status'], e['innspill'], '|', e['svar'][:80])
print('  historikk med i vurderingen:', '## Samtalen så langt' in open('siste-samtale-vurder.txt').read())
# direkte
r=s.post(R+f'saker/{sid}/sporsmal', headers=H, json={'rolle':'kontroll-motpartsleser','sporsmal':'Hvordan vil en motpart lese dette?'}); 
st,seen=driv(); e=st['samtale'][-1]; print('4 direkte:', seen, e['status'], e['svar'][:90])
r=s.post(R+f'saker/{sid}/sporsmal', headers=H, json={'rolle':'radgiver-personal','sporsmal':'x'}); print('  ikke tillatt rolle:', r.status_code, r.json().get('message'))
# feil i innspill og nytt forsøk
open('samtale-feil-juss','w').close()
r=s.post(R+f'saker/{sid}/sporsmal', headers=H, json={'rolle':'skolesjef','sporsmal':'Hva koster det?'})
st,seen=driv(); e=st['samtale'][-1]; print('5 feil:', e['status'], e.get('feil'), e.get('feil_nokkel'), '| fase:', st['fase'], '| kan_sporre:', st['kan_sporre'])
os.remove('samtale-feil-juss')
st,seen=driv(prov=[e['feil_nokkel']]); e=st['samtale'][-1]; print('  etter nytt forsøk:', seen, e['status'], '|', e['svar'][:80])
# nedlasting
r=s.get(st['samtale_md']); print('6 md:', r.status_code, r.headers.get('Content-Disposition','')[:60]); print('   ', '## Innspillene fra staben' in r.text, r.text[:120].replace('\n',' | '))
# liste
print('7 i listen:', [(x['tittel'],x['leveranse'],x['fase']) for x in s.get(R+'saker', headers=H).json() if x['id']==sid])
# gjør til sak
d2={'tittel':'Ny ordning for leksehjelp','oppdrag':'Skriv saksframlegg om leksehjelp.','leveranse':'Saksframlegg','mottaker':'Kommunestyret','personvern':'1','godkjenn_plan':'1','fra_samtale':str(sid)}
r=s.post(R+'saker', headers=H, data=d2); ny=r.json(); print('8 ny sak:', r.status_code, ny.get('id'), '| dokumenter:', [x['navn'] for x in ny['dokumenter']], '| dialog:', [x['type'] for x in ny['dialog']])
print('   samtale i dialog:', ny['dialog'][0]['tekst'][:200].replace('\n',' | '))
json.dump({'sid':sid,'ny':ny['id']}, open('samtale-sak.json','w'))
