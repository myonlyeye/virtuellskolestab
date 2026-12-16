from playwright.sync_api import sync_playwright
import json
with sync_playwright() as p:
    b=p.chromium.launch()
    pg=b.new_page(viewport={'width':1300,'height':1000})
    pg.route('**/*', lambda r: r.abort() if not r.request.url.startswith('file://') else r.continue_())
    feil=[]
    pg.on('pageerror', lambda e: feil.append(str(e)))
    pg.goto('file:///tmp/rosapp/app.html#innstillinger')
    pg.wait_for_timeout(800)
    pg.set_input_files('#imp','/tmp/rosapp/import.json')
    pg.wait_for_timeout(800)
    print('toast:', pg.inner_text('body')[:0] or '', [t for t in pg.locator('.toast, #toast').all_inner_texts()])
    pg.goto('file:///tmp/rosapp/app.html#oversikt'); pg.wait_for_timeout(500)
    pg.screenshot(path='/tmp/rosapp/1-oversikt.png')
    sid=list(json.load(open('/tmp/rosapp/import.json'))['systemer'])[0]
    pg.goto('file:///tmp/rosapp/app.html#s-'+sid); pg.wait_for_timeout(500)
    pg.screenshot(path='/tmp/rosapp/2-om.png', full_page=False)
    for steg in ['ros','rapport']:
        el=pg.locator(f'[data-step="{steg}"]')
        if el.count(): el.first.click(); pg.wait_for_timeout(500)
        pg.screenshot(path=f'/tmp/rosapp/3-{steg}.png', full_page=False)
    print('feil:', feil)
    b.close()
