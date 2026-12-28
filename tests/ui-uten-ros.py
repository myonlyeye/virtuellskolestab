# Nettlesertest: skjemaet har bare «Sak eller dokument» og «Samtal med staben», og en eldre ROS-sak
# vises med fargene i risikotabellen. Kjør eldre-ros.py først. Lagrer uten-ros-*.png.
import asyncio, json, re, requests, subprocess
from playwright.async_api import async_playwright
B='http://localhost:8080'
s=requests.Session()
s.post(B+'/wp-login.php', data={'log':'saksbehandler','pwd':'passord123','testcookie':'1'}, cookies={'wordpress_test_cookie':'WP Cookie check'}, allow_redirects=False)
k=json.loads(re.search(r'window\.sksKonfig = (\{.*?\});', s.get(B+'/skolestaben/').text).group(1))
saker=s.get(k['rot']+'saker', headers={'X-WP-Nonce':k['nonce']}).json()
ros=[x for x in saker if x['tittel'].startswith('ROS og DPIA')]
if ros:
    # Eldre-ros.py har gjenopprettet en versjon uten tabellen. Den legges inn igjen.
    subprocess.run(['php','gjor-til-eldre-ros.php',str(ros[0]['id'])],capture_output=True)
async def main():
    async with async_playwright() as p:
        b=await p.chromium.launch(executable_path='/opt/pw-browsers/chromium-1243/chrome-linux64/chrome')
        pg=await b.new_page(viewport={'width':1280,'height':900})
        feil=[]; pg.on('pageerror', lambda e: feil.append(str(e)))
        await pg.goto(B+'/wp-login.php'); await pg.fill('#user_login','saksbehandler'); await pg.fill('#user_pass','passord123'); await pg.click('#wp-submit'); await pg.wait_for_load_state('networkidle')
        await pg.goto(B+'/skolestaben/#ny-sak'); await pg.wait_for_selector('.sks-typer')
        typer=await pg.eval_on_selector_all('.sks-typevalg strong','e=>e.map(x=>x.textContent)')
        print('1 sakstyper:', typer)
        print('  ROS nevnt i skjemaet:', 'ROS' in await pg.inner_text('form'), '| verktøyfelt finnes:', await pg.locator('input[name=verktoy]').count() > 0)
        print('  vanlig sak: tittel synlig', await pg.is_visible('input[name=tittel]'), '| pragmatiker synlig', await pg.is_visible('select[name=pragmatiker]'))
        await pg.screenshot(path='uten-ros-1-skjema.png', full_page=True)
        await pg.click('text=Samtal med staben')
        print('2 samtale: spørsmålsfelt synlig', await pg.is_visible('textarea[name=samtale_forste]'), '| tittel skjult', not await pg.is_visible('input[name=tittel]'), '| knapp:', await pg.inner_text('button.sks-hoved'))
        await pg.click('text=Sak eller dokument')
        await pg.click('text=Velg rådgiverne selv')
        print('3 tilbake til sak: rådgivervalg synlig', await pg.is_visible('.sks-radgivervalg'), '| ingen avkrysset:', await pg.eval_on_selector_all('input[name=radgivere]:checked','e=>e.length') == 0)
        if ros:
            await pg.goto(B+'/skolestaben/#sak-%d' % ros[0]['id']); await pg.wait_for_selector('.sks-resultat')
            await pg.click('text=Forhåndsvis dokumentet'); await pg.wait_for_timeout(300)
            print('4 eldre ROS-sak: fargeceller', await pg.eval_on_selector_all('td.sks-risiko-hoy, td.sks-risiko-lav','e=>e.length'), '| nedlastinger', await pg.eval_on_selector_all('.sks-resultat a','e=>e.length'))
            await pg.screenshot(path='uten-ros-2-eldre-sak.png', full_page=True)
        else:
            print('4 fant ingen eldre ROS-sak; kjør eldre-ros.py først')
        print('JavaScript-feil:', feil)
        await b.close()
asyncio.run(main())
