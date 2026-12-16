import asyncio, subprocess, json, requests
from playwright.async_api import async_playwright
B='http://localhost:8080'; R=B+'/wp-json/virtuell-skolestab/v1/'
def sett(gjester):
    subprocess.run(['php','-r','require "wp/wp-load.php"; $s=SKS_Innstillinger::alle(); $s["gjester"]=%d; update_option("sks_innstillinger",$s);' % gjester], check=True)
async def main():
    async with async_playwright() as p:
        b = await p.chromium.launch()
        # 1: av
        pg = await (await b.new_context()).new_page()
        await pg.goto(B+'/skolestaben/'); print('1 av:', (await pg.inner_text('.wp-block-virtuell-skolestab-skolestab')).strip()[:70])
        print('  REST uten innlogging:', requests.get(R+'saker').status_code)
        # 2: på
        sett(1)
        k1 = await b.new_context(accept_downloads=True); pg = await k1.new_page()
        feil=[]; pg.on('pageerror', lambda e: feil.append(str(e))); pg.on('console', lambda m: feil.append(m.text) if m.type=='error' else None)
        await pg.goto(B+'/skolestaben/'); await pg.wait_for_selector('.sks-gjestemelding')
        print('2 på:', await pg.inner_text('.sks-gjestemelding'))
        await pg.click('text=Ny sak til skolesjefen')
        await pg.fill('input[name=tittel]','Gjestesak'); await pg.fill('textarea[name=oppdrag]','Skriv et kort notat om skolestruktur.')
        await pg.set_input_files('input[type=file][multiple]', ['notat-kommunedirektor.docx','soknad Montessori.pdf']); await pg.check('input[name=personvern]')
        await pg.click('text=Gi skolesjefen oppdraget'); await pg.wait_for_selector('.sks-godkjenning', timeout=60000)
        await pg.click('text=Godkjenn og sett i gang staben'); await pg.wait_for_selector('.sks-resultat', timeout=180000)
        print('  ferdig:', await pg.inner_text('.sks-sakshode .sks-merke'))
        async with pg.expect_download() as d: await pg.click('.sks-nedlasting a >> nth=0')
        dl = await d.value; print('  lastet ned:', dl.suggested_filename)
        sak = int(pg.url.split('#sak-')[1])
        kaker = {c['name']: c for c in await k1.cookies()}
        c = kaker.get('sks_gjest'); print('  informasjonskapsel:', bool(c), 'httpOnly', c and c['httpOnly'], 'sameSite', c and c['sameSite'])
        # 3: annen nettleser
        pg2 = await (await b.new_context()).new_page()
        await pg2.goto(B+'/skolestaben/'); await pg2.wait_for_selector('.sks-tom, .sks-tabell')
        print('3 annen nettleser ser saker:', await pg2.locator('.sks-tabell tbody tr').count())
        print('  annen nettleser åpner saken (REST):', requests.get(R+f'saker/{sak}', cookies={'sks_gjest':'0'*40}).status_code)
        # 4: CSRF
        jar={'sks_gjest': c['value']}
        print('4 endring uten blokkfeltet:', requests.post(R+f'saker/{sak}/endring', cookies=jar, json={'instruks':'x'}).status_code,
              '| med feltet:', requests.post(R+f'saker/{sak}/endring', cookies=jar, headers={'X-SKS-Klient':'1'}, json={'instruks':'Kortere.'}).status_code)
        print('  innlogget saksbehandler ser gjestesaken:', end=' ')
        s=requests.Session(); s.post(B+'/wp-login.php', data={'log':'saksbehandler','pwd':'passord123','testcookie':'1'}, cookies={'wordpress_test_cookie':'WP Cookie check'}, allow_redirects=False)
        import re; n=json.loads(re.search(r'window\.sksKonfig = (\{.*?\});', s.get(B+'/skolestaben/').text).group(1))['nonce']
        print(s.get(R+f'saker/{sak}', headers={'X-WP-Nonce':n}).status_code)
        # 5: grense (2 per døgn, én brukt)
        for i in range(2):
            r = requests.post(R+'saker', cookies=jar, headers={'X-SKS-Klient':'1'}, data={'tittel':f'Grense {i}','oppdrag':'x','personvern':'1','godkjenn_plan':'0'})
            print(f'5 ny sak {i+2}:', r.status_code, r.json().get('message','ok')[:80])
        print('konsollfeil:', feil)
        await b.close()
asyncio.run(main())
