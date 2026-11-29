"""Compose frames + Vietnamese narration from manifest.json into one MP4."""
import json, math, os, re, subprocess, sys, wave, hashlib
from concurrent.futures import ThreadPoolExecutor
from PIL import Image, ImageDraw, ImageFont

HERE = os.path.dirname(os.path.abspath(__file__))
W, H, SHOT_H, FPS, SR = 1920, 1080, 900, 30, 48000
SPF = SR // FPS
SCALE = 1.2
RED = (220, 38, 38)
AMBER = (245, 158, 11)
INK = (17, 24, 39)

FONT = '/System/Library/Fonts/Supplemental/Arial.ttf'
BOLD = '/System/Library/Fonts/Supplemental/Arial Bold.ttf'
def f(size, bold=False): return ImageFont.truetype(BOLD if bold else FONT, size)

# Only what the voice reads; captions keep the original text.
SPOKEN = [
    (r'StockForest', 'Stock Forest'),
    (r'2711-P1', 'hai bảy mười một, P một'),
    (r'DC-00(\d)', r'Đê xê \1'),
    (r'J&T', 'Gi và Ti'),
    (r'SKU', 'ét ca u'),
    (r'GĐ\s?(\d)', r'giai đoạn \1'),
    (r'(?<![\d/])(\d{1,2})/(11|10)(?![\d/])', r'\1 tháng \2'),
    (r'(\d)\s?ml\b', r'\1 mi li'),
    (r'\bDƯ\b', 'dư'), (r'\bTHIẾU\b', 'thiếu'), (r'\bTỔNG\b', 'tổng'),
    (r'\bXUẤT\b', 'xuất'),
    (r'\bAPI\b', 'ây pi ai'),
    (r'3x224', '3 nhân 224'), (r'3\*224', '3 nhân 224'),
    (r'→', ' đến '), (r'·', ', '), (r'&', ' và '), (r'[“”"]', ''),
]
def spoken(t):
    for a, b in SPOKEN: t = re.sub(a, b, t)
    return t

def run(cmd):
    p = subprocess.run(cmd, capture_output=True, text=True)
    if p.returncode: raise RuntimeError(' '.join(cmd) + '\n' + p.stderr[-2000:])
    return p.stdout

def tts(text, voice_rate):
    d = os.path.join(HERE, 'audio'); os.makedirs(d, exist_ok=True)
    key = hashlib.sha1(f'{voice_rate}|{spoken(text)}'.encode()).hexdigest()[:16]
    wav = os.path.join(d, key + '.wav')
    if not os.path.exists(wav):
        aiff = os.path.join(d, key + '.aiff')
        run(['say', '-v', 'Linh', '-r', str(voice_rate), '-o', aiff, spoken(text)])
        run(['ffmpeg', '-y', '-loglevel', 'error', '-i', aiff, '-ac', '1', '-ar', str(SR), '-c:a', 'pcm_s16le', wav])
        os.remove(aiff)
    with wave.open(wav) as w: data = w.readframes(w.getnframes())
    if len(data) < SR // 2: raise RuntimeError('empty narration: ' + text)
    return data

def wrap(draw, text, font, width):
    lines, cur = [], ''
    for word in text.split():
        t = (cur + ' ' + word).strip()
        if draw.textlength(t, font=font) <= width: cur = t
        else: lines.append(cur); cur = word
    if cur: lines.append(cur)
    return lines

def caption_band(img, chapter, text, progress):
    d = ImageDraw.Draw(img)
    d.rectangle([0, SHOT_H, W, H], fill=INK)
    d.rectangle([0, SHOT_H, W, SHOT_H + 4], fill=(55, 65, 81))
    d.rectangle([0, SHOT_H, int(W * progress), SHOT_H + 4], fill=AMBER)
    d.text((48, SHOT_H + 20), chapter, font=f(24, True), fill=AMBER)
    d.text((W - 48, SHOT_H + 20), 'BẢN PHÁC THẢO · DỮ LIỆU MẪU · CHƯA CÓ BACKEND', font=f(20), fill=(156, 163, 175), anchor='ra')
    size = 36
    while True:
        font = f(size); lines = wrap(d, text, font, W - 96)
        if len(lines) <= 2 or size <= 28: break
        size -= 2
    if len(lines) > 3: raise RuntimeError('caption too long: ' + text)
    y = SHOT_H + (62 if len(lines) == 3 else 72)
    for ln in lines:
        d.text((48, y), ln, font=font, fill=(255, 255, 255)); y += size + 12

def spotlight(shot, boxes, dim=True, tags=None, tagpos=None):
    img = shot.convert('RGBA')
    if not boxes: return img
    px = []
    for b in boxes:
        x0, y0 = b['x'] * SCALE - 8, b['y'] * SCALE - 8
        x1, y1 = (b['x'] + b['w']) * SCALE + 8, (b['y'] + b['h']) * SCALE + 8
        px.append([max(4, x0), max(4, y0), min(W - 4, x1), min(SHOT_H - 4, y1)])
    if dim:
        veil = Image.new('RGBA', img.size, (15, 23, 42, 92))
        hole = ImageDraw.Draw(veil)
        for r in px: hole.rounded_rectangle(r, 12, fill=(0, 0, 0, 0))
        img = Image.alpha_composite(img, veil)
    d = ImageDraw.Draw(img)
    for i, r in enumerate(px):
        d.rounded_rectangle(r, 12, outline=RED, width=5)
        if tags and i < len(tags) and tags[i]:
            if tagpos == 'left': cx, cy = r[0] - 28, (r[1] + r[3]) / 2
            elif tagpos == 'below': cx, cy = (r[0] + r[2]) / 2, r[3] + 28
            else: cx, cy = max(24, r[0]), max(24, r[1])
            d.ellipse([cx - 22, cy - 22, cx + 22, cy + 22], fill=RED, outline=(255, 255, 255), width=3)
            d.text((cx, cy), str(tags[i]), font=f(26, True), fill=(255, 255, 255), anchor='mm')
    return img

def cursor(img, x, y):
    pts = [(0, 0), (0, 34), (9, 26), (15, 40), (22, 37), (16, 24), (27, 24)]
    d = ImageDraw.Draw(img)
    d.polygon([(x + a + 2, y + b + 3) for a, b in pts], fill=(0, 0, 0, 90))
    d.polygon([(x + a, y + b) for a, b in pts], fill=(255, 255, 255), outline=(0, 0, 0))
    d.line([(x + a, y + b) for a, b in pts + [pts[0]]], fill=(0, 0, 0), width=2)

def card_frame(card):
    img = Image.new('RGBA', (W, H), INK)
    d = ImageDraw.Draw(img)
    d.rectangle([0, 0, 18, H], fill=AMBER)
    y = 150
    if card.get('kicker'):
        d.text((150, y), card['kicker'], font=f(32, True), fill=AMBER); y += 66
    for ln in wrap(d, card['title'], f(66, True), W - 300):
        d.text((150, y), ln, font=f(66, True), fill=(255, 255, 255)); y += 84
    y += 36
    for i, item in enumerate(card.get('items', []), 1):
        if card.get('numbered'):
            d.ellipse([150, y, 198, y + 48], fill=AMBER)
            d.text((174, y + 24), str(i), font=f(26, True), fill=INK, anchor='mm')
        else:
            d.ellipse([166, y + 17, 180, y + 31], fill=AMBER)
        for ln in wrap(d, item, f(36), W - 380):
            d.text((226, y + 3), ln, font=f(36), fill=(229, 231, 235)); y += 50
        y += 24
    if y > H - 40: raise RuntimeError('card overflows: ' + card['title'])
    return img

def build(out_path, voice_rate=200):
    man = json.load(open(os.path.join(HERE, 'manifest.json')))
    steps = man['steps']
    frames_dir = os.path.join(HERE, 'frames'); seg_dir = os.path.join(HERE, 'segments')
    for d in (frames_dir, seg_dir):
        os.makedirs(d, exist_ok=True)
        for n in os.listdir(d): os.remove(os.path.join(d, n))
    with ThreadPoolExecutor(4) as pool:
        list(pool.map(lambda t: tts(t, voice_rate), {s for st in steps for s in st['say']}))

    jobs, audio, chapters, srt = [], bytearray(), [], []
    total_frames = 0
    pos = [W * 0.55, SHOT_H * 0.6]
    last_chapter = None

    def add(png_list, nframes_list, pcm):
        nonlocal total_frames
        n = sum(nframes_list)
        need = n * SPF * 2
        audio.extend(pcm[:need] + b'\0' * max(0, need - len(pcm)))
        idx = len(jobs)
        jobs.append((idx, list(zip(png_list, nframes_list))))
        total_frames += n

    def save(img, name):
        p = os.path.join(frames_dir, name + '.png'); img.convert('RGB').save(p, compress_level=1); return p

    for si, st in enumerate(steps):
        progress = (si + 1) / len(steps)
        if st['chapter'] != last_chapter:
            chapters.append((total_frames / FPS, st['chapter'])); last_chapter = st['chapter']
        if st.get('card'):
            base = card_frame(st['card'])
        else:
            shot = Image.open(os.path.join(HERE, st['shot'])).convert('RGBA')
            lit = spotlight(shot, st.get('boxes', []), st.get('dim', True), st.get('tags'), st.get('tagpos'))
            base = Image.new('RGBA', (W, H), INK); base.paste(lit, (0, 0))
        for k, sentence in enumerate(st['say']):
            pcm = tts(sentence, voice_rate)
            dur = len(pcm) / 2 / SR + (0.55 if k == len(st['say']) - 1 else 0.28)
            if st.get('card') and k == len(st['say']) - 1: dur += 0.6
            n = math.ceil(dur * FPS)
            img = base.copy()
            if not st.get('card'): caption_band(img, st['chapter'], sentence, progress)
            t0 = total_frames / FPS
            add([save(img, f'{si:03d}_{k:02d}')], [n], pcm)
            srt.append((t0, total_frames / FPS, sentence))
        if st.get('click_box'):
            b = st['click_box']
            tx, ty = (b['x'] + b['w'] / 2) * SCALE, (b['y'] + b['h'] / 2) * SCALE
            shot = Image.open(os.path.join(HERE, st['shot'])).convert('RGBA')
            lit = spotlight(shot, [b], False)
            canvas = Image.new('RGBA', (W, H), INK); canvas.paste(lit, (0, 0))
            caption_band(canvas, st['chapter'], st.get('click_caption') or 'Bấm nút được khoanh đỏ.', progress)
            pngs, counts = [], []
            move = 22
            for i in range(1, move + 1):
                t = i / move; e = t * t * (3 - 2 * t)
                im = canvas.copy(); cursor(im, pos[0] + (tx - pos[0]) * e, pos[1] + (ty - pos[1]) * e)
                pngs.append(save(im, f'{si:03d}_c{i:02d}')); counts.append(1)
            for i in range(12):
                im = canvas.copy()
                ov = Image.new('RGBA', im.size, (0, 0, 0, 0)); od = ImageDraw.Draw(ov)
                rad = 10 + i * 5
                od.ellipse([tx - rad, ty - rad, tx + rad, ty + rad], outline=RED + (max(0, 255 - i * 20),), width=6)
                im = Image.alpha_composite(im, ov); cursor(im, tx, ty)
                pngs.append(save(im, f'{si:03d}_r{i:02d}')); counts.append(1)
            counts[-1] += 6
            add(pngs, counts, b'')
            pos = [tx, ty]

    def encode(job):
        idx, items = job
        lst = os.path.join(seg_dir, f'{idx:04d}.txt')
        seg = os.path.join(seg_dir, f'{idx:04d}.mp4')
        total = sum(n for _, n in items)
        if len(items) == 1:
            cmd = ['ffmpeg', '-y', '-loglevel', 'error', '-loop', '1', '-framerate', str(FPS), '-i', items[0][0]]
        else:
            with open(lst, 'w') as fh:
                for p, n in items: fh.write(f"file '{p}'\nduration {n / FPS:.6f}\n")
                fh.write(f"file '{items[-1][0]}'\n")
            cmd = ['ffmpeg', '-y', '-loglevel', 'error', '-f', 'concat', '-safe', '0', '-i', lst]
        cmd += ['-vf', f'fps={FPS},format=yuv420p', '-frames:v', str(total), '-c:v', 'libx264', '-preset', 'medium',
                '-crf', '20', '-g', '60', '-video_track_timescale', '15360', '-an', seg]
        run(cmd)
        return seg
    with ThreadPoolExecutor(4) as pool: segs = list(pool.map(encode, jobs))

    concat = os.path.join(seg_dir, 'all.txt')
    open(concat, 'w').write(''.join(f"file '{s}'\n" for s in segs))
    wav = os.path.join(HERE, 'narration.wav')
    with wave.open(wav, 'wb') as w:
        w.setnchannels(1); w.setsampwidth(2); w.setframerate(SR); w.writeframes(bytes(audio))
    total_s = total_frames / FPS
    meta = os.path.join(HERE, 'chapters.ffmeta')
    with open(meta, 'w') as fh:
        fh.write(';FFMETADATA1\ntitle=StockForest - Huong dan su dung (ban phac thao)\n')
        for i, (start, name) in enumerate(chapters):
            end = chapters[i + 1][0] if i + 1 < len(chapters) else total_s
            fh.write(f'[CHAPTER]\nTIMEBASE=1/1000\nSTART={int(start*1000)}\nEND={int(end*1000)}\ntitle={name}\n')
    os.makedirs(os.path.dirname(out_path), exist_ok=True)
    run(['ffmpeg', '-y', '-loglevel', 'error', '-f', 'concat', '-safe', '0', '-i', concat, '-i', wav, '-i', meta,
         '-map', '0:v', '-map', '1:a', '-map_metadata', '2', '-map_chapters', '2', '-c:v', 'copy',
         '-af', 'loudnorm=I=-16:TP=-1.5:LRA=11', '-ar', str(SR), '-c:a', 'aac', '-b:a', '128k', '-movflags', '+faststart', out_path])
    json.dump({'duration': total_s, 'chapters': chapters, 'captions': srt}, open(os.path.join(HERE, 'timeline.json'), 'w'), ensure_ascii=False, indent=1)
    print(f'duration {total_s:.1f}s, segments {len(segs)}, chapters {len(chapters)}')
    for start, name in chapters: print(f'{int(start//60):02d}:{int(start%60):02d}  {name}')

if __name__ == '__main__':
    build(sys.argv[1])
