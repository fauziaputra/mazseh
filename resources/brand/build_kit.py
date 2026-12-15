"""Build the MAZSEH logo kit masters: symbol, small cut, wordmark, lockups, colour variants."""
import os
import sys
from fontTools.ttLib import TTFont
from fontTools.pens.svgPathPen import SVGPathPen
from fontTools.pens.transformPen import TransformPen

OUT = sys.argv[1]
os.makedirs(OUT, exist_ok=True)

NAVY, ORANGE, WHITE, BLACK = '#0f172a', '#f97316', '#ffffff', '#000000'
SL = 0.25  # 14.04 deg slant, same as the site's italic wordmark
f = lambda v: f'{round(v, 2):g}'


# ---------- symbol (tag), drawn upright then slanted ----------
def tag_paths(m_width=88, hole_r=11, hole_y=120, R=18, S=20, dx=8.7):
    sk = lambda x, y: (x - SL * (y - 128) + dx, y)
    P = lambda x, y: '{} {}'.format(*map(f, sk(x, y)))
    k = 0.5523 * 18
    h = 0.7071
    t = 0.414 * S
    kk = 0.2652 * S
    kt = 0.5523 * R
    pa, pb = (170 - t, 70), (170 + t * h, 70 + t * h)
    q1, q2 = (228 - R * h, 128 - R * h), (228 - R * h, 128 + R * h)
    pc, pd = (170 + t * h, 186 - t * h), (170 - t, 186)
    body = (f'M{P(46,70)}L{P(*pa)}C{P(pa[0]+kk,70)} {P(pb[0]-kk*h,pb[1]-kk*h)} {P(*pb)}'
            f'L{P(*q1)}C{P(q1[0]+kt*h,q1[1]+kt*h)} {P(q2[0]+kt*h,q2[1]-kt*h)} {P(*q2)}'
            f'L{P(*pc)}C{P(pc[0]-kk*h,pc[1]+kk*h)} {P(pd[0]+kk,186)} {P(*pd)}L{P(46,186)}'
            f'C{P(46-k,186)} {P(28,168+k)} {P(28,168)}L{P(28,88)}C{P(28,88-k)} {P(46-k,70)} {P(46,70)}Z')
    hx = 194 - SL * (hole_y - 128) + dx
    hole = (f'M{f(hx)} {f(hole_y-hole_r)}A{hole_r} {hole_r} 0 1 0 {f(hx)} {f(hole_y+hole_r)}'
            f'A{hole_r} {hole_r} 0 1 0 {f(hx)} {f(hole_y-hole_r)}Z')
    base = [(48, 48), (92, 48), (128, 128), (164, 48), (208, 48), (208, 208), (164, 208), (164, 104),
            (128, 184), (92, 104), (92, 208), (48, 208)]
    s = m_width / 160
    cx = 100 + (m_width - 88) * 0.18
    M = 'M' + 'L'.join(P(cx + (x - 128) * s, 128 + (y - 128) * s) for x, y in base) + 'Z'
    return body + hole + M


SYMBOL = tag_paths()
SYMBOL_SMALL = tag_paths(m_width=100, hole_r=14, hole_y=118)
SYM_BOX = (22, 66, 214, 124)  # x, y, w, h of the tag inside its 256 canvas (with 4 unit bleed)

# ---------- wordmark from Inter 850 (OFL), slanted like the site ----------
font = TTFont(os.path.join(os.path.dirname(__file__), 'inter-850.ttf'))
gs = font.getGlyphSet()
cmap = font.getBestCmap()
UPM = font['head'].unitsPerEm
CAP = font['OS/2'].sCapHeight
TRACK = -0.0556 * UPM  # letter-spacing -1.5px at 27px, as on the site


def word(text, x0, baseline, cap_px):
    s = cap_px / CAP
    paths, x = [], 0.0
    for ch in text:
        g = cmap[ord(ch)]
        pen = SVGPathPen(gs, ntos=lambda v: f(v))
        tp = TransformPen(pen, (s, 0, SL * s, -s, x0 + x * s, baseline))
        gs[g].draw(tp)
        paths.append(pen.getCommands())
        x += gs[g].width + TRACK
    width = (x - TRACK) * s + SL * cap_px
    return paths, width


def svg(w, h, body, title='MAZSEH'):
    return (f'<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 {f(w)} {f(h)}" role="img" aria-label="{title}">'
            f'<title>{title}</title>{body}</svg>\n')


def symbol_svg(fill, d=SYMBOL):
    return svg(256, 256, f'<path fill="{fill}" fill-rule="evenodd" d="{d}"/>')


def horizontal(tag_fill, maz_fill, seh_fill):
    sx, sy, sw, sh = SYM_BOX
    cap = sh * 0.62
    gap = sh * 0.17
    base_y = sy + (sh + cap) / 2
    letters, width = word('MAZSEH', sw + gap, base_y - sy, cap)
    total_w = sw + gap + width
    tag = f'<path fill="{tag_fill}" fill-rule="evenodd" transform="translate({-sx} {-sy})" d="{SYMBOL}"/>'
    maz = f'<path fill="{maz_fill}" d="{"".join(letters[:3])}"/>'
    seh = f'<path fill="{seh_fill}" d="{"".join(letters[3:])}"/>'
    return svg(total_w, sh, tag + maz + seh), total_w, sh


def stacked(tag_fill, maz_fill, seh_fill):
    sx, sy, sw, sh = SYM_BOX
    cap = sh * 0.5
    letters, width = word('MAZSEH', 0, 0, cap)
    W = max(sw, width)
    gap = sh * 0.28
    tag = f'<path fill="{tag_fill}" fill-rule="evenodd" transform="translate({f((W - sw) / 2 - sx)} {-sy})" d="{SYMBOL}"/>'
    ty = sh + gap + cap
    tx = (W - width) / 2
    maz = f'<path fill="{maz_fill}" transform="translate({f(tx)} {f(ty)})" d="{"".join(letters[:3])}"/>'
    seh = f'<path fill="{seh_fill}" transform="translate({f(tx)} {f(ty)})" d="{"".join(letters[3:])}"/>'
    return svg(W, ty + 2, tag + maz + seh)


files = {
    'mazseh-symbol.svg': symbol_svg(ORANGE),
    'mazseh-symbol-black.svg': symbol_svg(BLACK),
    'mazseh-symbol-white.svg': symbol_svg(WHITE),
    'mazseh-symbol-small.svg': symbol_svg(ORANGE, SYMBOL_SMALL),
    'mazseh-symbol-small-black.svg': symbol_svg(BLACK, SYMBOL_SMALL),
    'mazseh-logo-horizontal.svg': horizontal(ORANGE, NAVY, ORANGE)[0],
    'mazseh-logo-horizontal-dark.svg': horizontal(ORANGE, WHITE, ORANGE)[0],
    'mazseh-logo-horizontal-black.svg': horizontal(BLACK, BLACK, BLACK)[0],
    'mazseh-logo-horizontal-white.svg': horizontal(WHITE, WHITE, WHITE)[0],
    'mazseh-logo-stacked.svg': stacked(ORANGE, NAVY, ORANGE),
    'mazseh-logo-stacked-dark.svg': stacked(ORANGE, WHITE, ORANGE),
}
for name, content in files.items():
    open(os.path.join(OUT, name), 'w', encoding='utf-8').write(content)
_, w, h = horizontal(ORANGE, NAVY, ORANGE)
print('horizontal ratio', round(w / h, 3), 'files', len(files))
