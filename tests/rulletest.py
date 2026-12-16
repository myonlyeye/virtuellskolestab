import asyncio, requests, re, json
from playwright.async_api import async_playwright
B='http://localhost:8080'
async def main():
    async with async_playwright() as p:
        b=await p.chromium.launch(); pg=await b.new_page(viewport={'width':1280,'height':900})
        await pg.goto(B+'/wp-login.php'); await pg.fill('#user_login','saksbehandler'); await pg.fill('#user_pass','passord123'); await pg.click('#wp-submit'); await pg.wait_for_load_state('networkidle')
        await pg.goto(B+'/skolestaben/#ny-sak'); await pg.wait_for_selector('input[name=tittel]')
        await pg.fill('input[name=tittel]','Rulletest'); await pg.fill('textarea[name=oppdrag]','Test av rulling.')
        await pg.uncheck('input[name=godkjenn_plan]'); await pg.check('input[name=personvern]')
        await pg.click('text=Gi skolesjefen oppdraget')
        # Vent til juristens notat er ferdig mens de andre arbeider.
        await pg.wait_for_selector('.sks-kort:has-text("Juss") summary:text-matches("^Les:")', timeout=90000)
        await pg.click('.sks-kort:has-text("Juss") summary:text-matches("^Les:")')
        await pg.wait_for_timeout(3000)
        print(await pg.evaluate('()=>Array.from(document.querySelectorAll(".sks-notat")).map(e=>[e.scrollHeight,e.clientHeight,e.textContent.slice(0,80)])'))
        print(await pg.evaluate('()=>Array.from(document.querySelectorAll("details[open] summary")).map(e=>e.textContent)'))
        await pg.screenshot(path='rulle-debug.png', full_page=True)
        await pg.wait_for_function('Array.from(document.querySelectorAll(".sks-notat")).some(e=>e.scrollHeight>e.clientHeight+100)', timeout=30000)
        await pg.evaluate('()=>{const e=Array.from(document.querySelectorAll(".sks-notat")).find(e=>e.scrollHeight>e.clientHeight+100); e.scrollTop=600}')
        await pg.evaluate('()=>{Array.from(document.querySelectorAll(".sks-notat")).forEach(e=>e.dataset.merket="1")}')
        for i in range(4):
            await pg.wait_for_timeout(2500)
            st = await pg.evaluate('()=>Array.from(document.querySelectorAll(".sks-notat")).map(e=>e.scrollTop).filter(Boolean).concat([0])[0]')
            kjorer = await pg.eval_on_selector_all('.sks-kort.sks-kjorer', 'e=>e.length')
            ny = await pg.evaluate('()=>!document.querySelector(".sks-notat[data-merket]")')
            print('tegnet på nytt:', ny, end=' | ')
            print(f'etter {2.5*(i+1):.1f} s: scrollTop={st}, kort som arbeider={kjorer}')
        await b.close()
asyncio.run(main())
