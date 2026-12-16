import asyncio
from playwright.async_api import async_playwright
B='http://localhost:8080'
async def main():
    async with async_playwright() as p:
        b=await p.chromium.launch(); pg=await b.new_page(viewport={'width':1280,'height':900})
        feil=[]; pg.on('pageerror', lambda e: feil.append(str(e)))
        await pg.goto(B+'/wp-login.php'); await pg.fill('#user_login','admin'); await pg.fill('#user_pass','passord123'); await pg.click('#wp-submit'); await pg.wait_for_load_state('networkidle')
        await pg.goto(B+'/wp-admin/options-general.php?page=virtuell-skolestab')
        await pg.click('#sks-test'); await pg.wait_for_timeout(4000)
        print('test:', await pg.inner_text('#sks-test-svar'))
        await pg.select_option('select[name="sks_innstillinger[tenkning_radgiver]"]','low')
        await pg.click('#submit'); await pg.wait_for_load_state('networkidle')
        print('lagret radgiver:', await pg.eval_on_selector('select[name="sks_innstillinger[tenkning_radgiver]"]','e=>e.value'), '| skolesjef:', await pg.eval_on_selector('select[name="sks_innstillinger[tenkning_skolesjef]"]','e=>e.value'))
        print('gemini-tekst borte:', 'Egne innstillinger' not in await pg.content(), 'API-nøkkel' not in await pg.inner_text('#wpbody'))
        await pg.screenshot(path='admin-v15.png', full_page=True)
        print('feil', feil)
        await b.close()
asyncio.run(main())
