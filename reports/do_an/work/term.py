import re, sys, textwrap
from PIL import Image, ImageDraw, ImageFont
F = ImageFont.truetype("C:/Windows/Fonts/consola.ttf", 20)
FB = ImageFont.truetype("C:/Windows/Fonts/consolab.ttf", 20)
W_CH = 118
def render(lines, out, title="", boxes=()):
    rows = []  # (text, boxed)
    for ln in lines:
        ln = ln.replace("C:\\Users\\tttho", "…").replace("C:/Users/tttho", "…").replace("\\Users\\tttho", "…")
        wrapped = textwrap.wrap(ln, W_CH, subsequent_indent="    ", drop_whitespace=False) or [""]
        hit = any(re.search(b, ln) for b in boxes)
        rows += [(w, hit) for w in wrapped]
    lh = 28; pad = 18; top = 46
    cw = F.getlength("M")
    w = int(cw * W_CH + pad * 2); h = top + lh * len(rows) + pad
    im = Image.new("RGB", (w, h), "#1e1e1e"); d = ImageDraw.Draw(im)
    d.rectangle([0, 0, w, 34], fill="#333333")
    for i, c in enumerate(["#ff5f56", "#ffbd2e", "#27c93f"]): d.ellipse([14 + i * 26, 10, 28 + i * 26, 24], fill=c)
    d.text((110, 6), title, font=F, fill="#cccccc")
    y = top
    for t, hit in rows:
        d.text((pad, y), t, font=F, fill="#e6e6e6")
        if hit: d.rectangle([pad - 6, y - 3, w - pad + 6, y + lh - 5], outline="#E00000", width=3)
        y += lh
    im.save(out)
