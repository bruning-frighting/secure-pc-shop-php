"""Helper vẽ sơ đồ bằng Pillow. Canvas rộng 1600 px. Dùng: d=Diagram(h,title); d.box(...); d.arrow(...); d.save(path)"""
from PIL import Image, ImageDraw, ImageFont
import math, textwrap
FN = "C:/Windows/Fonts/arial.ttf"; FB = "C:/Windows/Fonts/arialbd.ttf"
COL = {"n": ("#F4F6F8", "#4A5568"), "blue": ("#E3EEFB", "#2B6CB0"), "green": ("#E3F6E8", "#2F855A"),
       "red": ("#FDE8E8", "#C00000"), "amber": ("#FFF4DB", "#B7791F"), "grey": ("#ECECEC", "#718096")}
class Diagram:
    def __init__(s, h, title=None, w=1600):
        s.im = Image.new("RGB", (w, h), "white"); s.d = ImageDraw.Draw(s.im); s.w, s.h = w, h
        s.f = ImageFont.truetype(FN, 22); s.fb = ImageFont.truetype(FB, 22); s.fs = ImageFont.truetype(FN, 19)
        if title: s.d.text((w // 2, 24), title, font=ImageFont.truetype(FB, 28), fill="#1A202C", anchor="mm")
    def text(s, x, y, t, bold=False, small=False, fill="#1A202C", anchor="mm"):
        s.d.text((x, y), t, font=s.fb if bold else (s.fs if small else s.f), fill=fill, anchor=anchor)
    def box(s, x, y, w, h, text, c="n", title=None, wrap=None, small=False):
        fill, line = COL[c]
        s.d.rounded_rectangle([x, y, x + w, y + h], 10, fill=fill, outline=line, width=3 if c == "red" else 2)
        font = s.fs if small else s.f
        lines = []
        for part in text.split("\n"):
            lines += textwrap.wrap(part, wrap or max(8, int(w / (9.5 if small else 11)))) or [""]
        lh = 26 if not small else 23
        tot = lh * (len(lines) + (1 if title else 0)); yy = y + (h - tot) / 2 + lh / 2
        if title: s.d.text((x + w / 2, yy), title, font=s.fb, fill="#1A202C", anchor="mm"); yy += lh
        for l in lines: s.d.text((x + w / 2, yy), l, font=font, fill="#1A202C", anchor="mm"); yy += lh
        return (x, y, w, h)
    def arrow(s, p1, p2, c="#4A5568", label=None, dash=False, width=3):
        (x1, y1), (x2, y2) = p1, p2
        if dash:
            L = math.hypot(x2 - x1, y2 - y1); n = int(L // 14)
            for i in range(0, n, 2):
                a, b = i / n, min((i + 1) / n, 1)
                s.d.line([x1 + (x2 - x1) * a, y1 + (y2 - y1) * a, x1 + (x2 - x1) * b, y1 + (y2 - y1) * b], fill=c, width=width)
        else: s.d.line([p1, p2], fill=c, width=width)
        a = math.atan2(y2 - y1, x2 - x1)
        s.d.polygon([(x2, y2), (x2 - 14 * math.cos(a - .4), y2 - 14 * math.sin(a - .4)), (x2 - 14 * math.cos(a + .4), y2 - 14 * math.sin(a + .4))], fill=c)
        if label:
            mx, my = (x1 + x2) / 2, (y1 + y2) / 2
            tw = s.d.textlength(label, font=s.fs)
            s.d.rectangle([mx - tw / 2 - 4, my - 13, mx + tw / 2 + 4, my + 13], fill="white")
            s.d.text((mx, my), label, font=s.fs, fill="#2D3748", anchor="mm")
    def save(s, path): s.im.save(path)
