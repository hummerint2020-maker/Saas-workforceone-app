#!/usr/bin/env python3
"""Rewrite literal colours in the app stylesheets as theme tokens (dark mode, 3.31.194).

Every literal becomes ``var(--wfo-<role>,<the same literal>)``. The role tokens are only defined
by the dark palette (Appearance::darkCssVars), so in the light theme the fallback - the original
colour - is what the browser uses, and the light look cannot change. Two exceptions, decided by
the owner: the default purple #5B3FD9 / #4B34B2 follows the brand (``--wfo-pri`` /
``--wfo-pri-dark``), and a literal equal to a light token that already exists (``--wfo-surface``
#FFF, ``--wfo-ink``, ``--wfo-muted``, ``--wfo-line``, ``--wfo-pri-soft``) uses that token; it
resolves to the same value.

Run from the repository root; it is idempotent (values already inside var() are left alone).
    python3 tests/tools/tokenize_colors.py workforce-one/assets/css/app-home.css ...
"""
import colorsys
import re
import sys

# The brand colour as text: in dark it is lightened (--wfo-pri-ink) so it reads on the dark cards; the brand colour
# itself stays the button colour. Not when already wrapped.
PRI_TEXT = re.compile(r'(?<!--wfo-pri-ink,)var\(--(?:wfo-pri|purple|purple2|blue)(?:,#[0-9a-fA-F]{3,6})?\)')
HEX = re.compile(r'#(?:[0-9a-fA-F]{6}|[0-9a-fA-F]{3})\b')
RULE = re.compile(r'([^{}]*)\{([^{}]*)\}')
DECL = re.compile(r'(^|;)(\s*)([a-zA-Z-]+)(\s*:\s*)([^;]*)')

# Literals that equal a token the light theme already defines (same value, so light is unchanged).
EXACT = {
    '5B3FD9': 'pri', '4B34B2': 'pri-dark', 'EBE8FA': 'pri-soft',
    '141A33': 'ink', '6A7090': 'muted', 'E8E9F2': 'line',
}
NAVY_INK = {'13235B', '1D2140', '1F2440', '1F2A44', '172033', '101828', '1D2939', '344054'}


def full(h):
    h = h.lstrip('#').upper()
    return ''.join(c * 2 for c in h) if len(h) == 3 else h


def rgb(h):
    h = full(h)
    return tuple(int(h[i:i + 2], 16) for i in (0, 2, 4))


def info(h):
    r, g, b = rgb(h)
    hh, ll, ss = colorsys.rgb_to_hls(r / 255, g / 255, b / 255)
    return hh * 360, ll, max(r, g, b) - min(r, g, b)


def hue_role(hue):
    if hue >= 330 or hue < 15:
        return 'bad'
    if hue < 60:
        return 'warn'
    if hue < 170:
        return 'ok'
    if hue < 250:
        return 'info'
    return 'violet'


def kind_of(prop):
    p = prop.lower()
    if p in ('color', 'caret-color', '-webkit-text-fill-color'):
        return 'text'
    if p.startswith('background'):
        return 'bg'
    if p.startswith('border') or p.startswith('outline') or p in ('box-shadow', 'stroke', 'column-rule', 'text-decoration-color'):
        return 'line'
    if p == 'fill':
        return 'fill'
    if p == 'accent-color':
        return 'accent'
    return None


def is_light(h):
    _, l, _ = info(h)
    return l >= 0.85


def role(kind, h, solid_bg):
    f = full(h)
    if f in ('5B3FD9', '4B34B2'):
        return EXACT[f]
    hue, l, chroma = info(h)
    neutral = chroma <= 16
    if kind == 'bg':
        if f == 'FFFFFF':
            return 'surface'
        if f == 'EBE8FA':
            return 'pri-soft'
        if l >= 0.9:
            return 'surface-2' if neutral else hue_role(hue) + '-soft'
        if l >= 0.8 and not neutral:
            return hue_role(hue) + '-soft'   # pale status fills (review 3.31.194: #FFE7B8, #FEF3C7)
        if l >= 0.8 and neutral:
            return 'line-strong'  # mid-grey fills: tracks, dividers, disabled
        return None
    if kind == 'line':
        if f == 'E8E9F2':
            return 'line'
        if f == 'FFFFFF':
            return 'surface'
        if f == 'EBE8FA':
            return 'pri-soft'
        if l >= 0.78 and not neutral:
            return hue_role(hue) + '-line'
        if l >= 0.86:
            return 'line-2'
        if l >= 0.75 and neutral:
            return 'line-strong'
        return None
    if kind == 'fill':
        if l >= 0.75 and neutral:
            return 'line-strong'
        return None
    if kind == 'text':
        if solid_bg or f == 'FFFFFF':
            return None
        if f in EXACT and f not in ('EBE8FA', 'E8E9F2'):
            return EXACT[f]
        if f in NAVY_INK:
            return 'ink-2'
        if chroma <= 48 or (l < 0.3 and chroma <= 72):
            if l < 0.32:
                return 'ink-2'
            if l < 0.85:
                return 'muted-2'
            return None
        if l < 0.62:
            return hue_role(hue)
        return None
    return None


def solid_background(body):
    """True when the rule paints a coloured/dark background, so its text colour must stay."""
    for m in re.finditer(r'background(?:-color)?\s*:\s*([^;]*)', body):
        v = m.group(1)
        if re.search(r'var\(--wfo-(pri|hero|hl|pri-dark)\b', v) or 'gradient' in v and not HEX.search(v):
            return True
        for c in HEX.findall(v):
            if not is_light(c):
                return True
        if re.search(r'rgba?\(\s*\d', v) and not re.search(r'rgba\(\s*255\s*,\s*255\s*,\s*255', v):
            return True
    return False


def replace_in_value(prop, value, solid):
    kind = kind_of(prop)
    if kind is None:
        return value
    out, i = [], 0
    # Skip literals already inside var(...)
    protected = [(m.start(), m.end()) for m in re.finditer(r'var\([^()]*(?:\([^()]*\)[^()]*)*\)', value)]
    for m in HEX.finditer(value):
        if any(a <= m.start() < b for a, b in protected):
            continue
        r = role(kind if kind != 'accent' else 'line', m.group(0), solid) if kind != 'accent' else (
            'pri' if full(m.group(0)) == '5B3FD9' else None)
        if not r:
            continue
        out.append(value[i:m.start()])
        out.append('var(--wfo-%s,%s)' % (r, m.group(0)))
        i = m.end()
    out.append(value[i:])
    return ''.join(out)


def transform(css):
    def rule(m):
        sel, body = m.group(1), m.group(2)
        if '/*' in body:
            return m.group(0)
        solid = solid_background(body)

        def decl(d):
            prop = d.group(3)
            if prop.startswith('--'):
                return d.group(0)
            value = replace_in_value(prop, d.group(5), solid)
            if kind_of(prop) in ('text', 'fill') or prop.lower() in ('stroke', 'text-decoration-color'):
                value = PRI_TEXT.sub(lambda v: 'var(--wfo-pri-ink,' + v.group(0) + ')', value)
            return d.group(1) + d.group(2) + prop + d.group(4) + value
        return sel + '{' + DECL.sub(decl, body) + '}'
    return RULE.sub(rule, css)


if __name__ == '__main__':
    for path in sys.argv[1:]:
        src = open(path, encoding='utf-8').read()
        dst = transform(src)
        if dst != src:
            open(path, 'w', encoding='utf-8').write(dst)
            print(path, len(HEX.findall(src)) - len(re.findall(r'(?<!,)#(?:[0-9a-fA-F]{6}|[0-9a-fA-F]{3})\b', dst)))
