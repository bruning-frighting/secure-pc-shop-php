"""Giải token {{F:stem}} (Hình) và Table: {#id} / {{T:id}} (Bảng) rồi gọi build_report.py."""
import re, subprocess, sys
src = open('reports/production/baocao.md', encoding='utf-8').read()
figs = [re.search(r'img/(\w+)\.png', m).group(1) for m in re.findall(r'^!\[[^\]]*\]\([^)]*\)', src, re.M)]
tbls = re.findall(r'^Table: \{#(\w+)\}', src, re.M)
def fig(m):
    if m.group(1) not in figs: raise SystemExit('hinh khong ton tai: ' + m.group(1))
    return f'Hình {figs.index(m.group(1)) + 1}'
src = re.sub(r'\{\{F:(\w+)\}\}', fig, src)
src = re.sub(r'\{\{T:(\w+)\}\}', lambda m: f'Bảng {tbls.index(m.group(1)) + 1}', src)
src = re.sub(r'^Table: \{#\w+\} ', 'Table: ', src, flags=re.M)
open('reports/production/bao_cao_production.md', 'w', encoding='utf-8').write(src)
