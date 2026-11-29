"""Drive the mockup in headless Chrome, screenshot every step, write manifest.json."""
import json, os, sys, time, zipfile
from cdp import Browser

HERE = os.path.dirname(os.path.abspath(__file__))
SHOTS = os.path.join(HERE, 'shots'); os.makedirs(SHOTS, exist_ok=True)
for n in os.listdir(SHOTS): os.remove(os.path.join(SHOTS, n))

b = Browser(HERE)
steps = []
CH = ['']

# ---------- element specs
def css(sel, text=None, **kw):
    d = {'css': sel, **kw}
    if text is not None: d['text'] = text
    return d
def side(t): return css('.fi-sidebar-item', t)
def group(t): return css('.fi-sidebar-group', t)
def hdr(t): return css('.fi-header button, .fi-header a', t)
def hdr_icon(t='Làm lại bản mẫu'): return css('.fi-header button', label=t)
def modal(): return css('.fi-modal-window')
def min_(sel, text=None, **kw): return css(sel, text, within='.fi-modal-window', **kw)
def mbtn(t, **kw): return min_('button', t, exact=True, **kw)
def mfield(label, **kw): return min_('.fi-fo-field', label, **kw)
def btn(t, **kw): return css('button, a', t, **kw)
def table(nth=0): return css('.fi-ta-ctn', nth=nth)
def row(t, **kw): return css('tr.fi-ta-row', t, **kw)
def cell_btn(rowtext, sel='button, a', **kw):
    return css(sel, within_row=rowtext, **kw)
def section(t): return css('.fi-section', t)
def field(label, **kw): return css('.fi-fo-field', label, **kw)

def need(spec):
    r = b.rect(spec)
    if not r:
        b.shot(os.path.join(HERE, 'fail.png'))
        raise SystemExit(f'NOT FOUND in chapter "{CH[0]}" after step {len(steps)}: {spec}')
    return r

def chapter(name): CH[0] = name; print('##', name, flush=True)

def card(title, items=(), say=(), kicker=None, numbered=False):
    steps.append({'chapter': CH[0], 'say': list(say), 'card': {'title': title, 'items': list(items), 'kicker': kicker, 'numbered': numbered}})

CLOSE_TOASTS = "document.querySelectorAll('.fi-no-notification-close-btn').forEach(e=>e.click())"
def clear_toasts():
    if b.js("!!document.querySelector('.fi-no-notification')"):
        b.js(CLOSE_TOASTS); time.sleep(0.9)

def snap(say, hl=(), tags=None, dim=True, click=None, click_caption=None, scroll=None, block='center', hover=None, wait=0.7, toast=False, tagpos=None, keep_focus=False):
    """Screenshot the current state; optionally click `click` afterwards."""
    if not toast: clear_toasts()
    else: time.sleep(1.0)  # let the notification finish sliding in
    if scroll:
        need(scroll); b.scroll(scroll, block)
        first = need(hl if isinstance(hl, dict) else hl[0]) if hl else need(scroll)
        if block != 'end' and first['y'] < 76:  # keep the target out from under the sticky top bar
            b.js(f"window.scrollBy(0, {first['y'] - 76})"); time.sleep(0.3)
    if hover:
        r = need(hover); b.hover(r['x'] + r['w'] / 2, r['y'] + r['h'] / 2); time.sleep(1.4)
    else:
        if not keep_focus: b.js("document.activeElement && document.activeElement.blur && document.activeElement.blur()")
        b.park_mouse()
    name = f'shots/{len(steps):03d}.png'
    b.shot(os.path.join(HERE, name))
    if toast:  # a sliding notification must be photographed and measured at rest
        time.sleep(0.8); b.shot(os.path.join(HERE, name))
    boxes = []
    for h in ([hl] if isinstance(hl, dict) else list(hl)):
        r = need(h)
        if r['y'] + r['h'] < 0 or r['y'] > b.height:
            raise SystemExit(f'OFFSCREEN in "{CH[0]}" step {len(steps)}: {h} {r}')
        if not toast and r['y'] < 66 and r['y'] + r['h'] > 120 and not b.count(modal()):
            r = dict(r, y=66, h=r['y'] + r['h'] - 66)
        boxes.append(r)
    st = {'chapter': CH[0], 'say': [say] if isinstance(say, str) else list(say), 'shot': name, 'boxes': boxes, 'tags': tags, 'tagpos': tagpos, 'dim': dim}
    steps.append(st)
    if click:
        r = need(click)
        if r['y'] < 0 or r['y'] + r['h'] > b.height:
            raise SystemExit(f'CLICK OFFSCREEN in "{CH[0]}" step {len(steps)}: {click} {r}')
        st['click_box'] = r
        st['click_caption'] = click_caption
        b.click_at(r['x'] + r['w'] / 2, r['y'] + r['h'] / 2)
        b.settle(wait)

def do(spec, wait=0.7, scroll=True):
    """Click without showing it in the video."""
    need(spec)
    if scroll: b.scroll(spec)
    r = need(spec); b.click_at(r['x'] + r['w'] / 2, r['y'] + r['h'] / 2); b.settle(wait)

def type_in(spec, text, wait=1.2):
    do(spec, 0.2)
    b.js(f"(()=>{{const e=__v.one({json.dumps(spec)}); e.focus(); if(e.select) e.select(); return true}})()")
    b.send('Input.insertText', {'text': text}); b.settle(wait)

def pick(select_spec, option):
    do(select_spec, 0.5)
    opt = css('.fi-select-input-option', option, exact=True)
    need(opt); b.js(f"__v.one({json.dumps(opt)}).scrollIntoView({{block:'nearest'}})"); time.sleep(0.3)
    do(opt, 0.6, scroll=False)
    if not b.js(f"[...document.querySelectorAll('button.fi-select-input-btn')].some(e=>__v.norm(e.innerText).includes({json.dumps(option)}))"):
        b.shot(os.path.join(HERE, 'fail.png')); raise SystemExit(f'option not selected: {option} in "{CH[0]}"')

def key(k, code, vk):
    for t in ('keyDown', 'keyUp'):
        b.send('Input.dispatchKeyEvent', {'type': t, 'key': k, 'code': code, 'windowsVirtualKeyCode': vk})
    b.settle(0.5)

def close_modal():
    for label in ('Huỷ thao tác', 'Đóng'):
        if b.count(mbtn(label)):
            do(mbtn(label), 0.8, scroll=False); return
    raise SystemExit('no close button in modal, chapter ' + CH[0])

def top(): b.js('window.scrollTo(0,0)'); time.sleep(0.3)
def go(path): b.goto(path)

# ---------- fake upload file (the draft never reads it)
UP = os.path.join(HERE, 'upload', 'salework_vi_du.xlsx'); os.makedirs(os.path.dirname(UP), exist_ok=True)
with zipfile.ZipFile(UP, 'w') as z:
    z.writestr('[Content_Types].xml', '<?xml version="1.0"?><Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"><Default Extension="xml" ContentType="application/xml"/><Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/></Types>')
    z.writestr('xl/workbook.xml', '<?xml version="1.0"?><workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><sheets/></workbook>')

def upload():
    b.set_files('input[type=file]', [UP])
    for _ in range(60):
        time.sleep(0.25)
        if b.js("document.body.innerText.includes('Tải lên thành công') || !!document.querySelector('.filepond--item[data-filepond-item-state=\"processing-complete\"]')"):
            b.settle(1.0); return
    b.shot(os.path.join(HERE, 'fail.png')); raise SystemExit('upload did not finish')

import chapters
chapters.run(sys.modules[__name__])

json.dump({'steps': steps}, open(os.path.join(HERE, 'manifest.json'), 'w'), ensure_ascii=False, indent=1)
b.close()
print('captured steps:', len(steps), 'sentences:', sum(len(s['say']) for s in steps), 'chars:', sum(len(x) for s in steps for x in s['say']))
