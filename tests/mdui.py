import asyncio
from playwright.async_api import async_playwright
async def main():
    async with async_playwright() as p:
        b=await p.chromium.launch(); pg=await b.new_page(viewport={'width':1280,'height':900})
        await pg.goto('http://localhost:8080/wp-login.php'); await pg.fill('#user_login','saksbehandler'); await pg.fill('#user_pass','passord123'); await pg.click('#wp-submit'); await pg.wait_for_load_state('networkidle')
        await pg.goto('http://localhost:8080/skolestaben/#sak-58'); await pg.wait_for_selector('.sks-resultat')
        el=pg.locator('.sks-resultat'); await el.screenshot(path='md-nedlasting.png')
        print(await pg.eval_on_selector_all('.sks-nedlastingspar a.sks-lenkeknapp','e=>e.length'), await pg.eval_on_selector_all('text=Last ned Markdown','e=>e.length'))
        await b.close()
asyncio.run(main())
