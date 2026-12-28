"""Skjemaet for en ny sak, en vanlig sak med språkvask fra start til slutt, og en eldre ROS-sak fra før versjon 1.9.0."""
import asyncio, os, re, subprocess
from playwright.async_api import async_playwright
B='http://localhost:8080'
async def main():
    async with async_playwright() as p:
        b = await p.chromium.launch(); pg = await b.new_page(viewport={'width':1280,'height':900})
        feil=[]
        pg.on('console', lambda m: feil.append(m.text) if m.type=='error' else None); pg.on('pageerror', lambda e: feil.append(str(e)))
        await pg.goto(B+'/wp-login.php'); await pg.fill('#user_login','saksbehandler'); await pg.fill('#user_pass','passord123'); await pg.click('#wp-submit'); await pg.wait_for_load_state('networkidle')
        await pg.goto(B+'/skolestaben/#ny-sak'); await pg.wait_for_selector('input[name=tittel]')
        print('sakstyper:', await pg.eval_on_selector_all('input[name=sakstype_valg]', 'e=>e.map(x=>x.value)'))
        await pg.screenshot(path='nysak-1-skjema.png', full_page=True)
        # Bytte fram og tilbake mellom sakstypene skal nullstille valget av rådgivere.
        await pg.click('text=Velg rådgiverne selv'); await pg.check('input[name=radgivere][value=radgiver-juss]')
        await pg.click('text=Samtal med staben')
        print('samtale: sakfelt skjult', not await pg.is_visible('input[name=tittel]'), '| knapp:', await pg.inner_text('button[type=submit].sks-hoved'))
        await pg.click('text=Sak eller dokument')
        print('sak igjen: avkrysset', await pg.eval_on_selector_all('input[name=radgivere]:checked', 'e=>e.map(x=>x.value)'), '| tittel synlig', await pg.is_visible('input[name=tittel]'))
        await pg.click('text=Gi skolesjefen oppdraget')
        print('mangler:', await pg.inner_text('.sks-feilboks'))
        await pg.fill('input[name=tittel]','Ny skoleskyss i Fjellbygda'); await pg.fill('textarea[name=oppdrag]','Utred ny ordning for skoleskyss.')
        await pg.check('input[name=klarsprak]'); await pg.check('input[name=personvern]')
        await pg.set_input_files('input[type=file]', ['notat-kommunedirektor.docx'])
        await pg.click('text=Gi skolesjefen oppdraget')
        await pg.wait_for_selector('.sks-godkjenning', timeout=60000)
        await pg.click('text=Godkjenn og sett i gang staben')
        await pg.wait_for_selector('.sks-resultat', timeout=240000); await pg.wait_for_timeout(800)
        print('fase:', await pg.inner_text('.sks-sakshode .sks-merke'))
        await pg.screenshot(path='nysak-2-ferdig.png', full_page=True)
        sid = subprocess.run(['php','gammel-ros-sak.php'], capture_output=True, text=True).stdout.strip()
        print('eldre ROS-sak:', sid)
        await pg.goto(B+'/skolestaben/?t=1#sak-'+sid); await pg.wait_for_selector('.sks-sakshode', timeout=20000); await pg.wait_for_timeout(1000)
        await pg.click('text=Forhåndsvis dokumentet'); await pg.click('text=Les: ferdig dokument'); await pg.wait_for_timeout(1500)
        tekst = await pg.inner_text('.sks-app')
        print('  åpnes:', tekst.count('Elever glemmer å logge ut') == 2, '| fargekoder borte:', '{{' not in tekst)
        await pg.screenshot(path='nysak-3-gammel-ros.png', full_page=True)
        print('feil:', feil)
        await b.close()
asyncio.run(main())
