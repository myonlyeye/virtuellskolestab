# Nettlesertest av kildekontrollen: skjemaet, en sak som stanses, og en egen kontroll. Lagrer kilder-ui-*.png.
import asyncio, os, glob
from playwright.async_api import async_playwright
B='http://localhost:8080'
krom=os.environ.get('CHROMIUM') or next(iter(sorted(glob.glob('/opt/pw-browsers/chromium-*/chrome-linux64/chrome'))), None)
async def main():
    async with async_playwright() as p:
        b=await p.chromium.launch(executable_path=krom); pg=await b.new_page(viewport={'width':1200,'height':900})
        feil=[]; pg.on('pageerror', lambda e: feil.append(str(e))); pg.on('dialog', lambda d: asyncio.ensure_future(d.accept()))
        await pg.goto(B+'/wp-login.php'); await pg.fill('#user_login','saksbehandler'); await pg.fill('#user_pass','passord123'); await pg.click('#wp-submit'); await pg.wait_for_load_state('load')
        async def skjema(): await pg.goto('about:blank'); await pg.goto(B+'/skolestaben/#ny-sak'); await pg.wait_for_selector('.sks-typer')
        await skjema(); kryss=pg.locator('input[name=kildekontroll]')
        print('1 skjema: valg', await pg.eval_on_selector_all('.sks-typevalg strong','e=>e.map(x=>x.textContent)'), '| kildekontroll krysset av:', await kryss.is_checked())
        await pg.screenshot(path='kilder-ui-1-skjema.png', full_page=True)
        open('kilder-stans-alltid','w').close()
        await pg.fill('input[name=tittel]','Sak som stanses'); await pg.fill('textarea[name=oppdrag]','Skriv uttalelse.'); await pg.uncheck('input[name=godkjenn_plan]'); await pg.check('input[name=personvern]'); await pg.click('button[type=submit]')
        await pg.wait_for_selector('.sks-kildestans', timeout=120000)
        await pg.click('text=Alle merknadene fra kildekontrolløren'); await pg.wait_for_selector('.sks-kildestans table')
        await pg.screenshot(path='kilder-ui-2-stanset.png', full_page=True)
        await pg.click('text=Rett og kontroller på nytt'); print('2 stanset: tomt råd gir', await pg.inner_text('.sks-kildestans .sks-varsel-feil'))
        await pg.click('text=Lag dokumentet likevel'); await pg.wait_for_selector('.sks-resultat', timeout=60000)
        print('  laget likevel:', 'du valgte å lage det likevel' in await pg.inner_text('.sks-melding-sjef'), '| avkryssing ved endring:', await pg.is_checked('input[name=endring_kildekontroll]'))
        os.remove('kilder-stans-alltid'); open('kilder-stans','w').close()
        await skjema(); await pg.click('text=Kontroller kilder'); print('3 egen kontroll: skjult', [n for n in ['tittel','kommune','frist','kildekontroll','klarsprak','godkjenn_plan','valgmodus'] if not await pg.locator(f'input[name={n}]').first.is_visible()])
        await pg.check('input[name=personvern]'); await pg.click('button[type=submit]'); print('  uten tekst:', await pg.inner_text('.sks-feilboks'))
        await pg.screenshot(path='kilder-ui-3-egen.png', full_page=True)
        await pg.fill('textarea[name=kontrolltekst]','# Om fådelt skole\n\nHansen (2021) viser at <b>alle</b> elever lærer mer.'); await pg.click('button[type=submit]')
        await pg.wait_for_selector('.sks-resultat', timeout=60000); print('  rapport:', await pg.inner_text('.sks-resultat > p'), '| tabellrader', await pg.locator('.sks-papir tbody tr, .sks-papir table tr').count())
        await pg.click('text=Bestillingen og dokumentene'); await pg.click('summary:has-text("Teksten som er kontrollert")'); await pg.wait_for_selector('text=lærer mer'); print('  HTML i teksten vises som tekst:', '<b>alle</b>' in await pg.inner_text('.sks-bestilling'))
        await pg.screenshot(path='kilder-ui-4-rapport.png', full_page=True)
        print('JavaScript-feil:', feil); await b.close()
try: asyncio.run(main())
finally:
    for f in ['kilder-stans','kilder-stans-alltid']: os.path.exists(f) and os.remove(f)
