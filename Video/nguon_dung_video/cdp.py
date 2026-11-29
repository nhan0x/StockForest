"""Minimal Chrome DevTools driver over --remote-debugging-pipe (stdlib only)."""
import base64, fcntl, json, os, select, shutil, subprocess, time

CHROME = '/Applications/Google Chrome.app/Contents/MacOS/Google Chrome'
BASE = 'http://localhost:8123'

JS_LIB = r"""
window.__v = {
  vis(e){ const r=e.getBoundingClientRect(); const s=getComputedStyle(e);
    return r.width>1 && r.height>1 && s.visibility!=='hidden' && s.display!=='none' && s.opacity!=='0'; },
  norm(t){ return (t||'').replace(/\s+/g,' ').trim(); },
  all(spec){
    let root=[document];
    if(spec.within){ root=[...document.querySelectorAll(spec.within)].filter(e=>this.vis(e)); }
    if(spec.row!==undefined){ root=[...document.querySelectorAll('tr.fi-ta-row, tbody tr')].filter(e=>this.vis(e) && this.norm(e.innerText).includes(spec.row)).slice(0,1); }
    let out=[];
    for(const r of root){ out.push(...r.querySelectorAll(spec.css||'*')); }
    out=out.filter(e=>this.vis(e));
    if(spec.text!==undefined){
      out=out.filter(e=>{const t=this.norm(e.innerText||e.textContent); return spec.exact? t===spec.text : t.includes(spec.text);});
      out=out.filter(e=>!out.some(o=>o!==e && e.contains(o)));
    }
    if(spec.label){ out=out.filter(e=>this.norm(e.getAttribute('aria-label')||e.getAttribute('title')||'').includes(spec.label)); }
    return out;
  },
  one(spec){ const a=this.all(spec); const i=spec.nth||0; let e=a[i<0?a.length+i:i]; if(!e) return null;
    if(spec.closest){ e=e.closest(spec.closest)||e; } return e; },
  rect(spec){ const e=this.one(spec); if(!e) return null; const r=e.getBoundingClientRect();
    return {x:r.x,y:r.y,w:r.width,h:r.height}; },
  scroll(spec, block){ const e=this.one(spec); if(!e) return false; e.scrollIntoView({block:block||'center',inline:'nearest',behavior:'instant'}); return true; },
};
"""

class Browser:
    def __init__(self, workdir, width=1600, height=750, scale=1.2):
        profile = os.path.join(workdir, 'chrome-profile')
        shutil.rmtree(profile, ignore_errors=True)
        r_cmd, w_cmd = os.pipe(); r_evt, w_evt = os.pipe()
        hi_r = fcntl.fcntl(r_cmd, fcntl.F_DUPFD, 100); hi_w = fcntl.fcntl(w_evt, fcntl.F_DUPFD, 101)
        def pre():
            os.dup2(hi_r, 3); os.dup2(hi_w, 4)
        self.proc = subprocess.Popen([CHROME, '--headless=new', '--remote-debugging-pipe', f'--user-data-dir={profile}',
            '--no-first-run', '--no-default-browser-check', '--hide-scrollbars', '--disable-extensions',
            '--disable-background-networking', '--disable-sync', '--lang=vi', f'--window-size={width},{height}', 'about:blank'],
            preexec_fn=pre, close_fds=False, stdout=subprocess.DEVNULL, stderr=subprocess.DEVNULL)
        for fd in (r_cmd, w_evt, hi_r, hi_w): os.close(fd)
        self.w, self.r = w_cmd, r_evt
        self.buf = b''; self.mid = 0; self.sid = None
        self.width, self.height, self.scale = width, height, scale
        t = self.send('Target.getTargets')
        page = [x for x in t['targetInfos'] if x['type'] == 'page'][0]
        self.sid = self.send('Target.attachToTarget', {'targetId': page['targetId'], 'flatten': True})['sessionId']
        self.send('Page.enable'); self.send('Runtime.enable'); self.send('DOM.enable')
        self.send('Emulation.setDeviceMetricsOverride', {'width': width, 'height': height, 'deviceScaleFactor': scale, 'mobile': False})
        self.send('Emulation.setEmulatedMedia', {'features': [{'name': 'prefers-color-scheme', 'value': 'light'}]})
        self.send('Page.addScriptToEvaluateOnNewDocument', {'source': "try{localStorage.setItem('theme','light')}catch(e){}\n" + JS_LIB})

    def _read(self, timeout):
        end = time.time() + timeout
        while b'\0' not in self.buf:
            left = end - time.time()
            if left <= 0 or not select.select([self.r], [], [], left)[0]:
                raise TimeoutError('chrome pipe timeout')
            chunk = os.read(self.r, 1 << 20)
            if not chunk: raise RuntimeError('chrome closed')
            self.buf += chunk
        msg, self.buf = self.buf.split(b'\0', 1)
        return json.loads(msg)

    def send(self, method, params=None, timeout=30):
        self.mid += 1; mid = self.mid
        m = {'id': mid, 'method': method, 'params': params or {}}
        if self.sid and not method.startswith('Target.'): m['sessionId'] = self.sid
        data = json.dumps(m).encode() + b'\0'
        while data: data = data[os.write(self.w, data):]
        while True:
            got = self._read(timeout)
            if got.get('id') == mid:
                if 'error' in got: raise RuntimeError(f"{method}: {got['error']}")
                return got.get('result', {})

    def js(self, expr):
        r = self.send('Runtime.evaluate', {'expression': expr, 'returnByValue': True, 'awaitPromise': True})
        if 'exceptionDetails' in r: raise RuntimeError(r['exceptionDetails'].get('exception', {}).get('description', 'js error'))
        return r['result'].get('value')

    def settle(self, extra=0.7):
        time.sleep(0.35)
        for _ in range(80):
            if self.js("document.readyState==='complete' && !document.querySelector('.fi-loading-indicator.fi-visible')"): break
            time.sleep(0.15)
        time.sleep(extra)

    def goto(self, path):
        self.send('Page.navigate', {'url': BASE + path}); self.settle(1.2)

    def rect(self, spec): return self.js(f'__v.rect({json.dumps(spec)})')
    def count(self, spec): return self.js(f'__v.all({json.dumps(spec)}).length')
    def scroll(self, spec, block='center'):
        ok = self.js(f'__v.scroll({json.dumps(spec)}, {json.dumps(block)})'); time.sleep(0.35); return ok

    def mouse(self, kind, x, y, **kw):
        self.send('Input.dispatchMouseEvent', dict({'type': kind, 'x': x, 'y': y}, **kw))

    def hover(self, x, y):
        self.mouse('mouseMoved', x, y); time.sleep(0.5)

    def click_at(self, x, y):
        self.mouse('mouseMoved', x, y)
        self.mouse('mousePressed', x, y, button='left', clickCount=1)
        self.mouse('mouseReleased', x, y, button='left', clickCount=1)

    def park_mouse(self):
        self.mouse('mouseMoved', 2, self.height - 2); time.sleep(0.25)

    def set_files(self, css, paths):
        root = self.send('DOM.getDocument', {'depth': 1})['root']['nodeId']
        node = self.send('DOM.querySelector', {'nodeId': root, 'selector': css})['nodeId']
        self.send('DOM.setFileInputFiles', {'nodeId': node, 'files': paths})

    def shot(self, path):
        data = self.send('Page.captureScreenshot', {'format': 'png'})['data']
        open(path, 'wb').write(base64.b64decode(data))

    def close(self):
        try: self.send('Browser.close')
        except Exception: pass
        try: self.proc.wait(5)
        except Exception: self.proc.kill()
