#!/usr/bin/env python3
"""
px → rem для адаптации под узкие экраны (1rem = 10px на десктопе, html { font-size: 62.5% }).
На телефонах корневой шрифт флюидный (style.css, @media max-width:480px: 9.28px → 8.16px), поэтому всё в rem
масштабируется вместе с сайтом, а px — нет. Десктоп после перевода не меняется.

Что НЕ трогаем:
  - значения |N| ≤ 2px (рамки/волоски), 0px;
  - PX заглавными (например, min-height:44PX — минимальная зона нажатия, которая не должна уменьшаться);
  - условия @media/@container/@supports (брейкпоинты остаются в px);
  - <script>…</script> (JS-строки), Blade-выражения {{ }} / {!! !!} / @php;
  - в .css — правила, селекторы которых не начинаются с заданных префиксов (--prefix).

Использование:
  python3 tools/px2rem.py FILE.blade.php [...]                 # <style> и style="…" целиком
  python3 tools/px2rem.py public/assets/style.css --prefix .ms- --prefix .podium-
  --dry  — только посчитать, что изменится
"""
import argparse
import re
import sys

PX = re.compile(r'(?<![\w.#-])(-?\d*\.?\d+)px\b')


def conv_value(m: re.Match) -> str:
    v = float(m.group(1))
    if abs(v) <= 2:
        return m.group(0)
    r = round(v / 10, 3)
    s = ('%f' % r).rstrip('0').rstrip('.')
    if s.startswith('0.'):
        s = s[1:]
    elif s.startswith('-0.'):
        s = '-' + s[2:]
    return s + 'rem'


def conv_css(css: str, prefixes=None) -> tuple[str, int]:
    """Перевод внутри CSS-текста. Условия @-правил не трогаем. prefixes — фильтр селекторов (для .css)."""
    # комментарии прячем (в них бывают фигурные скобки и «px» в пояснениях)
    comments = []
    def hide(m):
        comments.append(m.group(0)); return f'\x01{len(comments) - 1}\x01'
    css = re.sub(r'/\*.*?\*/', hide, css, flags=re.S)
    new, n = _conv_css(css, prefixes)
    return re.sub(r'\x01(\d+)\x01', lambda m: comments[int(m.group(1))], new), n


def _conv_css(css: str, prefixes=None) -> tuple[str, int]:
    # разбор: [prelude]{body} с вложенностью @media
    def process(text: str) -> tuple[str, int]:
        res, cnt, pos = [], 0, 0
        while pos < len(text):
            brace = text.find('{', pos)
            if brace == -1:
                res.append(text[pos:])
                break
            prelude = text[pos:brace]
            # найти парную закрывающую скобку
            depth, j = 1, brace + 1
            while j < len(text) and depth:
                if text[j] == '{':
                    depth += 1
                elif text[j] == '}':
                    depth -= 1
                j += 1
            body = text[brace + 1:j - 1]
            pstrip = prelude.strip()
            if pstrip.startswith('@media') or pstrip.startswith('@supports') or pstrip.startswith('@container'):
                inner, c = process(body)
                res.append(prelude + '{' + inner + '}')
                cnt += c
            elif pstrip.startswith('@keyframes') or pstrip.startswith('@-webkit-keyframes'):
                if prefixes is None or any(p.lstrip('.') in pstrip for p in prefixes):
                    inner = PX.sub(conv_value, body)
                    cnt += len(PX.findall(body)) - len(PX.findall(inner))
                    res.append(prelude + '{' + inner + '}')
                else:
                    res.append(prelude + '{' + body + '}')
            else:
                if prefixes is None or selector_matches(pstrip, prefixes):
                    new = PX.sub(conv_value, body)
                    cnt += len(PX.findall(body)) - len(PX.findall(new))
                    res.append(prelude + '{' + new + '}')
                else:
                    res.append(prelude + '{' + body + '}')
            pos = j
        return ''.join(res), cnt
    return process(css)


def selector_matches(sel: str, prefixes) -> bool:
    sel = re.sub(r'/\*.*?\*/', '', sel, flags=re.S)
    parts = [p.strip() for p in sel.split(',') if p.strip()]
    if not parts:
        return False
    def norm(p):
        p = re.sub(r'^(html(\.[\w-]+)*|body(\.[\w-]+)*)\s+', '', p)   # body.dark .x / html.is-app .x
        return p
    return all(any(norm(p).startswith(pr) for pr in prefixes) for p in parts)


def conv_blade(src: str) -> tuple[str, int]:
    total = 0
    # прячем <script> и Blade-выражения
    keep = []
    def stash(m):
        keep.append(m.group(0)); return f'\x00{len(keep) - 1}\x00'
    src2 = re.sub(r'<script\b.*?</script>', stash, src, flags=re.S | re.I)
    src2 = re.sub(r'@php\b.*?@endphp', stash, src2, flags=re.S)
    src2 = re.sub(r'\{\{.*?\}\}|\{!!.*?!!\}', stash, src2, flags=re.S)

    def style_block(m):
        nonlocal total
        new, c = conv_css(m.group(2))
        total += c
        return m.group(1) + new + m.group(3)
    src2 = re.sub(r'(<style\b[^>]*>)(.*?)(</style>)', style_block, src2, flags=re.S | re.I)

    def style_attr(m):
        nonlocal total
        body = m.group(2)
        new = PX.sub(conv_value, body)
        total += len(PX.findall(body)) - len(PX.findall(new))
        return m.group(1) + new + m.group(3)
    src2 = re.sub(r'(\sstyle=")([^"]*)(")', style_attr, src2)
    src2 = re.sub(r"(\sstyle=')([^']*)(')", style_attr, src2)

    # вернуть спрятанное (вложенные плейсхолдеры — несколько проходов)
    for _ in range(3):
        src2 = re.sub(r'\x00(\d+)\x00', lambda m: keep[int(m.group(1))], src2)
    return src2, total


def main():
    ap = argparse.ArgumentParser()
    ap.add_argument('files', nargs='+')
    ap.add_argument('--prefix', action='append', help='для .css: переводить только правила с такими префиксами селекторов')
    ap.add_argument('--dry', action='store_true')
    a = ap.parse_args()
    for f in a.files:
        src = open(f, encoding='utf-8').read()
        if f.endswith('.css'):
            new, n = conv_css(src, a.prefix)
        else:
            new, n = conv_blade(src)
        print(f'{n:5d}  {f}')
        if not a.dry and new != src:
            open(f, 'w', encoding='utf-8').write(new)


if __name__ == '__main__':
    sys.exit(main())
