# Kildekontrollen i en sak og som egen sakstype. Flaggene kilder-* styrer hva attrappen svarer.
import requests, re, json, time, threading, subprocess, os, io, zipfile
print('1 uten modell'); subprocess.run(['php','kildekontroll.php'],check=True); subprocess.run(['php','kildekontroll.php','claude'],check=True)
B='http://localhost:8080'; s=requests.Session()
s.post(B+'/wp-login.php', data={'log':'saksbehandler','pwd':'passord123','testcookie':'1'}, cookies={'wordpress_test_cookie':'WP Cookie check'}, allow_redirects=False)
k=json.loads(re.search(r'window\.sksKonfig = (\{.*?\});', s.get(B+'/skolestaben/').text).group(1))
H={'X-WP-Nonce':k['nonce']}; R=k['rot']; MERKE='(ikke kontrollert mot kilde)'
FLAGG=['kilder-stans','kilder-stans-alltid','kilder-forbehold','kilder-ugyldig','avvis-apning']
def flagg(*navn):
    for f in FLAGG: os.path.exists(f) and os.remove(f)
    for n in navn: open(n,'w').close()
def driv(sid):
    igang=set(); las=threading.Lock()
    def kjor(n):
        s.post(R+f'saker/{sid}/kjor', headers=H, json={'oppgave':n})
        with las: igang.discard(n)
    while True:
        st=s.get(R+f'saker/{sid}', headers=H).json()
        opp={o['nokkel']:o for f in st['faser'] for o in f['oppgaver']}
        if (st['ferdig'] and not st['endring_pagar']) or st['venter_pa'] or any(opp[n]['status']=='feil' for n in st['neste']): return st
        for n in [n for n in st['neste'] if opp[n]['status']=='venter' and n not in igang]:
            with las: igang.add(n)
            threading.Thread(target=kjor,args=(n,)).start()
        time.sleep(0.4)
def ny(**mer):
    filer=mer.pop('filer',None)
    d={'tittel':'Kildesak','oppdrag':'Skriv uttalelse.','leveranse':'Uttalelse','kommune':'Fjellbygda','personvern':'1','godkjenn_plan':'0','kildekontroll':'1'}; d.update(mer)
    r=s.post(R+'saker', headers=H, data=d, files=filer); return r.json() if r.ok else r
steg=lambda st:[o['nokkel']+'='+o['status'] for f in st['faser'] if f['navn']=='kildekontroll' for o in f['oppgaver']]
tekst=lambda sid,f: s.get(R+f'saker/{sid}/tekst', headers=H, params={'fil':f}).json()['tekst']
def sjekk(navn, ok, info=''):
    print('  '+('ok   ' if ok else 'FEIL ')+navn, info); assert ok, navn
def logg(): return [json.loads(l) for l in open('mock-logg.jsonl')]
try:
    flagg(); print('2 uten avkryssing og uten feil')
    st=driv(ny(kildekontroll='0')['id']); sjekk('ingen kildekontroll når det ikke er krysset av', steg(st)==[] and st['kilder'] is None)
    st=driv(ny()['id']); sid=st['id']; sjekk('én runde når alt er bekreftet', steg(st)==['kildekontroll:1=ferdig'] and st['kilder']['konklusjon']=='klar')
    sjekk('modellen kunne åpne sider', [l for l in logg() if l.get('steg')=='kildekontroll'][-1]['apner'] and not [l for l in logg() if l.get('steg')=='radgiver'][-1]['apner'])
    n=tekst(sid,'notater/kontroll-kilder.md'); sjekk('notatet lister bare sider som ble åpnet', n.startswith('Konklusjon: Klar\n') and '](https://lovdata.no/lov/2003-07-04-84)' in n and 'stengt' not in n)
    sjekk('meldingen sier hva kontrollen er', st['melding'].count('**Kildekontrollen:**')==1 and 'kan overse feil' in st['melding'])
    sjekk('kildekontrolløren kan spørres', 'kontroll-kilder' in [r['rolle'] for r in st['samtale_roller']])
    r=s.post(R+f'saker/{sid}/sporsmal', headers=H, json={'rolle':'kontroll-kilder','sporsmal':'Hvor fant du elevtallet?'}).json(); sjekk('… og svarer', r['samtale'][-1]['status']=='ferdig', r['samtale'][-1].get('feil') or '')

    print('3 stans, retting og ny kontroll'); flagg('kilder-stans')
    st=driv(ny()['id']); sjekk('stegene kommer i rekkefølge', steg(st)==['kildekontroll:1=ferdig','kilderetting:1=ferdig','kildekontroll:2=ferdig'], steg(st))
    sjekk('ferdig etter retting', st['ferdig'] and st['kilder']['konklusjon']=='klar')
    sjekk('rettingen står i arbeidsplanen', 'Strøket henvisningen til Hansen' in tekst(st['id'],'arbeidsplan.md'))
    sjekk('runde 2 får merknadene fra runde 1', '## Merknadene dine fra forrige kontroll' in open('siste-kildekontroll.txt').read())

    print('4 forbehold'); flagg('kilder-forbehold','avvis-apning')
    st=driv(ny(klarsprak='1')['id']); sjekk('dokumentet leveres', st['ferdig'] and st['kilder']['konklusjon']=='forbehold')
    sjekk('opplysningen er merket én gang, også etter språkvasken', st['dokument'].count(MERKE)==1 and 'har 118 elever (GSI 2025/26) '+MERKE in st['dokument'])
    sjekk('meldingen sier hva som må kontrolleres', 'Siden krever innlogging' in st['melding'] and '1 av dem merket' in st['melding'])
    sjekk('uten støtte for åpning prøves det på nytt, og notatet sier fra', any(l['type']=='avviste-apning' for l in logg()) and 'Ingen. Opplysninger med kilder på nettet' in tekst(st['id'],'notater/kontroll-kilder.md'))

    print('5 fortsatt stanset etter tre kontroller'); flagg('kilder-stans-alltid')
    st=driv(ny()['id']); sid=st['id']; sjekk('saken venter på saksbehandleren', st['venter_pa']=='kilder' and not st['ferdig'] and st['neste']==[] and len(steg(st))==5, st['fase'])
    sjekk('ingen Word-filer er laget', st['utfiler']==[] and s.get(R+f'saker/{sid}/last-ned', headers=H, params={'fil':'ut/uttalelse.docx'}).status_code==404)
    sjekk('steget for dokumenter kan ikke tvinges fram', s.post(R+f'saker/{sid}/kjor', headers=H, json={'oppgave':'dokumenter'}).status_code==409)
    sjekk('ny runde krever råd', s.post(R+f'saker/{sid}/kilder', headers=H, json={'handling':'ny-runde','rad':' '}).status_code==409)
    st=s.post(R+f'saker/{sid}/kilder', headers=H, json={'handling':'ny-runde','rad':'Stryk hele avsnittet.'}).json(); sjekk('ny runde starter med retting', st['neste']==['kilderetting:3'])
    st=driv(sid); sjekk('rådet er sendt til skolesjefen, og saken stanser igjen', 'Stryk hele avsnittet.' in open('siste-kilderetting.txt').read() and st['venter_pa']=='kilder' and st['kilder']['runder']==4)
    st=s.post(R+f'saker/{sid}/kilder', headers=H, json={'handling':'slipp'}).json(); st=driv(sid)
    sjekk('dokumentet kan lages likevel, og meldingen sier det', st['ferdig'] and 'du valgte å lage det likevel' in st['melding'] and 'Hansen (2021) finnes ikke' in st['melding'])
    st=s.post(R+f'saker/{sid}/kilder', headers=H, json={'handling':'slipp'}); sjekk('valget kan ikke tas to ganger', st.status_code==409)

    print('6 endring av et ferdig dokument')
    s.post(R+f'saker/{sid}/endring', headers=H, json={'instruks':'Kortere.','kildekontroll':True}); st=driv(sid)
    sjekk('endringen leveres med beskjed om feilene', len(st['versjoner'])==2 and 'fant feil i den nye versjonen' in st['melding'])
    flagg('kilder-ugyldig'); s.post(R+f'saker/{sid}/endring', headers=H, json={'instruks':'Enda kortere.','kildekontroll':True}); st=driv(sid)
    sjekk('en kontroll som stopper, stopper ikke endringen', len(st['versjoner'])==3 and 'ikke kontrollert, fordi kontrollen stoppet' in st['melding'])
    flagg('kilder-stans-alltid'); s.post(R+f'saker/{sid}/endring', headers=H, json={'instruks':'Lengre.'}); st=driv(sid)
    sjekk('uten avkryssing kontrolleres ikke endringen', 'Kildekontrollen' not in st['melding'])

    print('7 egen kildekontroll'); flagg('kilder-stans')
    sjekk('tekst mangler', ny(sakstype='kildekontroll',tittel='').status_code==400)
    inn='Rundskriv om skyss\n\nIfølge <Udir> har 5 < 7 skoler tilbudet, "sitat" og \\ skråstrek.'
    st=driv(ny(sakstype='kildekontroll',tittel='',tekst=inn,oppdrag='')['id']); sid=st['id']
    sjekk('kontrollen ender med rapport, også når den finner feil', st['ferdig'] and st['kilder']['konklusjon']=='stanset' and st['tittel']=='Rundskriv om skyss' and st['dokument'].startswith('Konklusjon: Stanset'))
    sjekk('teksten er kontrollert ordrett og ikke endret', tekst(sid,'dokument.md').strip()==inn and inn in open('siste-kildekontroll.txt').read())
    w=s.get(st['utfiler'][0]['url']); sjekk('rapporten kan lastes ned som Word', 'Ikke funnet' in zipfile.ZipFile(io.BytesIO(w.content)).read('word/document.xml').decode())
    sjekk('ingen spørsmål eller endringer', st['samtale_roller']==[] and s.post(R+f'saker/{sid}/endring', headers=H, json={'instruks':'x'}).status_code==409)
    f=[('dokumenter[]',('notat-kommunedirektor.docx',open('notat-kommunedirektor.docx','rb')))]
    st=driv(ny(sakstype='kildekontroll',tittel='Notatet',kontrollfil='notat-kommunedirektor.docx',filer=f)['id']); sjekk('en opplastet fil kan kontrolleres', st['ferdig'] and '«notat-kommunedirektor.docx» blant sakens dokumenter' in open('siste-kildekontroll.txt').read())
    r=ny(sakstype='kildekontroll',kontrollfil='mangler.docx'); sjekk('en fil som mangler, gir feilmelding', r.status_code==400)
    flagg('kilder-ugyldig'); st=driv(ny(sakstype='kildekontroll',tekst='En tekst å kontrollere.')['id']); sjekk('svar uten konklusjon gir en feil som kan prøves på nytt', st['neste']==['kildekontroll:1'] and 'gyldig konklusjon' in st['faser'][0]['oppgaver'][0]['feil'])
finally:
    flagg()
