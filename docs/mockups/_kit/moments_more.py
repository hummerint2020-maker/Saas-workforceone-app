"""More "moments" for the occasions (owner 2026-11-09: "اعمل باقي المناسبات"): Valentine's Day, Eid al-Fitr, Eid al-Adha, New Year,
National day (Egypt). Each is a full-screen scene of about 6 seconds, once a day for each employee while that occasion is on; it never
takes a tap and stays under the tab bar; reduced motion shows the final picture, still. The CSS is appended to occasions.css."""
import math, random
from build import T, esc

CSS = r'''
/* ---- the moments for the other occasions (one generic frame, an art per occasion) */
.wfo-mo{position:fixed;inset:0;z-index:9985;pointer-events:none;display:grid;place-items:center;align-content:center;gap:6px;overflow:hidden;
background:var(--mo-bg);animation:wfo-bday-in .5s ease-out both,wfo-bday-out .7s ease-in 5.6s both}
.wfo-mo-art{position:relative;animation:wfo-bday-pop .8s cubic-bezier(.2,1.5,.4,1) .2s both}
.wfo-mo-ar{margin:8px 0 0;font-size:clamp(30px,10vw,48px);white-space:nowrap;font-weight:800;line-height:1.25;direction:rtl;text-align:center;padding-inline:12px;
background:var(--mo-gold);background-size:220% 100%;-webkit-background-clip:text;background-clip:text;color:transparent;
filter:drop-shadow(0 3px 10px var(--mo-glow));clip-path:inset(0 0 0 100%);animation:wfo-rm-write 1.3s ease-out 2.9s forwards,wfo-rm-shine 2s linear 4.2s 1 both}
.wfo-mo-en{display:flex;gap:.06em;justify-content:center;flex-wrap:wrap;direction:ltr;margin:8px 0 0;font-size:clamp(26px,8.6vw,42px);font-weight:900;
letter-spacing:.03em;color:var(--mo-ink);text-shadow:var(--mo-shadow)}
.wfo-mo-en .w{display:inline-flex;white-space:nowrap}
.wfo-mo-valentine .wfo-mo-en{font-size:clamp(20px,6.6vw,34px)}.wfo-mo-en .sp{inline-size:.35em}
.wfo-mo-en span{display:inline-block;opacity:0;animation:wfo-bday-letter .45s cubic-bezier(.2,1.6,.4,1) both}
.wfo-mo-sub{margin:0;font-size:16px;font-weight:600;color:var(--mo-sub);opacity:0;animation:wfo-bday-letter .5s ease-out 4.1s both;text-align:center;padding-inline:16px}
.wfo-mo .wfo-bday-burst i{animation-delay:2.8s}
/* rising things (hearts) */
.wfo-mo-rise i{position:absolute;inset-block-end:-60px;inset-inline-start:var(--x);inline-size:var(--s);block-size:var(--s);background:var(--m) center/contain no-repeat;
opacity:0;animation:wfo-mo-rise var(--t) ease-in var(--d) both}
@keyframes wfo-mo-rise{0%{opacity:0;transform:translateY(0) rotate(0)}15%{opacity:.95}100%{opacity:0;transform:translateY(-110vh) rotate(var(--r))}}
/* Valentine: the heart fills, then beats */
.wfo-mo-heart{inline-size:min(52vw,200px);animation:wfo-mo-beat .9s ease-in-out 2.2s 2}
@keyframes wfo-mo-beat{0%,100%{transform:scale(1)}30%{transform:scale(1.14)}50%{transform:scale(.97)}70%{transform:scale(1.08)}}
.wfo-mo-fill{animation:wfo-mo-fill 1.6s cubic-bezier(.4,0,.2,1) .7s both}
@keyframes wfo-mo-fill{from{transform:translateY(100%)}to{transform:translateY(0)}}
/* garlands that come down and swing (Eid) */
.wfo-mo-garland{position:absolute;inset:0 0 auto;block-size:46%;display:flex;justify-content:space-around;padding-inline:4%}
.wfo-mo-garland b{position:relative;display:block;inline-size:2px;block-size:var(--l);background:var(--mo-thread);transform-origin:50% 0;
animation:wfo-rm-drop 1.1s cubic-bezier(.3,1.25,.5,1) var(--d) both,wfo-rm-swing 2.2s ease-in-out calc(var(--d) + 1.1s) infinite alternate}
.wfo-mo-garland b::after{content:"";position:absolute;inset-block-start:100%;inset-inline-start:50%;inline-size:var(--s);block-size:var(--s);margin-inline-start:calc(var(--s) / -2);
background:var(--m) center/contain no-repeat;filter:drop-shadow(0 0 8px var(--mo-glow))}
.wfo-mo-crescent{inline-size:min(44vw,170px);filter:drop-shadow(0 0 22px var(--mo-glow))}
.wfo-mo-crescent .st{transform-box:fill-box;transform-origin:50% 50%;animation:wfo-mo-spin 1.4s ease-out 1.2s both}
@keyframes wfo-mo-spin{from{transform:scale(0) rotate(-180deg)}to{transform:none}}
/* New Year: 3, 2, 1, then the year; soft fireworks (no strobe) */
.wfo-mo-count{position:relative;block-size:150px;inline-size:220px;display:grid;place-items:center}
.wfo-mo-count span{position:absolute;font-size:110px;font-weight:900;color:#FFE7A3;text-shadow:0 0 30px rgba(245,196,81,.7);opacity:0;animation:wfo-mo-tick .62s ease-out var(--d) both}
@keyframes wfo-mo-tick{0%{opacity:0;transform:scale(2.2)}25%{opacity:1;transform:scale(1)}80%{opacity:1}100%{opacity:0;transform:scale(.6)}}
.wfo-mo-count .yr{font-size:84px;animation:wfo-mo-year .8s cubic-bezier(.2,1.5,.4,1) 2.15s both;background:linear-gradient(100deg,#C99A2E,#FFF6D0 45%,#F5C451 60%,#C99A2E);
-webkit-background-clip:text;background-clip:text;color:transparent}
@keyframes wfo-mo-year{from{opacity:0;transform:scale(.3)}to{opacity:1;transform:none}}
.wfo-mo-fw{position:absolute;inset-block-start:var(--y);inset-inline-start:var(--x)}
.wfo-mo-fw i{position:absolute;inline-size:7px;block-size:7px;border-radius:50%;background:var(--c);box-shadow:0 0 10px var(--c);opacity:0;
animation:wfo-mo-fw 1.5s cubic-bezier(.1,.8,.3,1) var(--d) both}
@keyframes wfo-mo-fw{0%{opacity:0;transform:rotate(var(--a)) translateX(0)}10%{opacity:1}100%{opacity:0;transform:rotate(var(--a)) translateX(var(--r)) translateY(26px)}}
/* National day: three bands that wave across */
.wfo-mo-bands{position:absolute;inset-inline:-20%;inset-block-start:16%;block-size:150px;opacity:0;animation:wfo-bday-in .8s ease-out .3s forwards}
.wfo-mo-bands{overflow:hidden;inset-inline:0}.wfo-mo-bands svg{display:block;inline-size:200%;block-size:100%;animation:wfo-mo-wave 3s linear infinite}
@keyframes wfo-mo-wave{from{transform:translateX(0)}to{transform:translateX(-50%)}}
[dir=rtl] .wfo-mo-bands svg{animation-name:wfo-mo-wave-rtl}@keyframes wfo-mo-wave-rtl{from{transform:translateX(0)}to{transform:translateX(50%)}}
/* Christmas: three layers of snow drifting down, the tree builds itself (trunk, three tiers, the garland), its lights come on one by one,
   a shooting star lands on top and glows, gifts pop up, snow settles; soft, no strobe */
.wfo-mo-sky i{position:absolute;inset-block-start:var(--y);inset-inline-start:var(--x);inline-size:var(--s);block-size:var(--s);border-radius:50%;
background:rgb(255,250,230);box-shadow:0 0 6px rgba(255,246,208,.8);opacity:0;animation:wfo-bday-in .6s ease-out var(--d) both,wfo-mo-twinkle 1.4s ease-in-out calc(var(--d) + .6s) infinite alternate}
.wfo-mo-snow{position:absolute;inset:0}
.wfo-mo-snow i{position:absolute;inset-block-start:-24px;inset-inline-start:var(--x);opacity:0;animation:wfo-mo-snow var(--t) linear var(--d) both}
.wfo-mo-snow b{display:block;inline-size:var(--s);block-size:var(--s);border-radius:50%;background:rgb(255,255,255);
animation:wfo-mo-sway var(--w) ease-in-out var(--d) infinite alternate}
.wfo-mo-snow.far b{opacity:.5}.wfo-mo-snow.near b{filter:blur(1.5px)}
@keyframes wfo-mo-snow{0%{opacity:0;transform:translate3d(0,0,0)}8%{opacity:var(--o)}90%{opacity:var(--o)}100%{opacity:0;transform:translate3d(0,105vh,0)}}
@keyframes wfo-mo-sway{from{transform:translateX(calc(var(--a) * -1))}to{transform:translateX(var(--a))}}
.wfo-mo-christmas .wfo-mo-art{animation:none}
.wfo-mo-tree{inline-size:min(52vw,210px);overflow:visible}
.wfo-mo-tree .trunk{animation:wfo-mo-grow .4s ease-out .25s both;transform-box:fill-box;transform-origin:50% 100%}
@keyframes wfo-mo-grow{from{transform:scaleY(0)}to{transform:none}}
.wfo-mo-tree .tier{animation:wfo-mo-tier .55s cubic-bezier(.3,1.4,.5,1) var(--d) both}
@keyframes wfo-mo-tier{from{opacity:0;transform:translateY(-46px)}to{opacity:1;transform:none}}
.wfo-mo-tree .garland{stroke-dasharray:240;animation:wfo-mo-draw .8s ease-out var(--d) both}
@keyframes wfo-mo-draw{from{stroke-dashoffset:240}to{stroke-dashoffset:0}}
.wfo-mo-tree .lt{opacity:.15;animation:wfo-mo-light .4s ease-out var(--d) both,wfo-mo-twinkle 1.5s ease-in-out calc(var(--d) + .4s) 2 alternate}
@keyframes wfo-mo-light{from{opacity:.15;transform:scale(.4)}to{opacity:1;transform:none}}
.wfo-mo-tree .lt{transform-box:fill-box;transform-origin:50% 50%}
@keyframes wfo-mo-twinkle{from{opacity:1}to{opacity:.5}}
.wfo-mo-tree .shoot{animation:wfo-mo-shoot .7s cubic-bezier(.3,.1,.3,1) 1.95s both}
@keyframes wfo-mo-shoot{0%{opacity:0;transform:translate(150px,-190px) scale(.35)}15%{opacity:1}100%{opacity:1;transform:none}}
.wfo-mo-tree .trail{opacity:0;animation:wfo-mo-trail .8s ease-out 1.95s both}
@keyframes wfo-mo-trail{0%{opacity:0}25%{opacity:.9}100%{opacity:0}}
.wfo-mo-tree .rays{transform-box:fill-box;transform-origin:50% 50%;opacity:0;animation:wfo-bday-in .6s ease-out 2.6s forwards,wfo-mo-rays 9s linear 2.6s infinite}
@keyframes wfo-mo-rays{to{transform:rotate(360deg)}}
.wfo-mo-tree .halo{opacity:0;animation:wfo-bday-in .8s ease-out 2.6s forwards}
.wfo-mo-tree .gift{transform-box:fill-box;transform-origin:50% 100%;animation:wfo-mo-gift .5s cubic-bezier(.2,1.6,.4,1) var(--d) both}
@keyframes wfo-mo-gift{from{opacity:0;transform:scale(0)}to{opacity:1;transform:none}}
.wfo-mo-tree .ground{transform-box:fill-box;transform-origin:50% 100%;animation:wfo-mo-settle 4s ease-out .8s both}
@keyframes wfo-mo-settle{from{transform:scaleY(.15);opacity:.3}to{transform:none;opacity:1}}
.wfo-mo-christmas .wfo-bday-burst i{border-radius:50%;inline-size:9px;block-size:9px;box-shadow:0 0 6px rgba(255,255,255,.7)}
@media (prefers-reduced-motion:reduce){.wfo-mo{animation:wfo-bday-out .3s ease-in 3s both}.wfo-mo *{animation:none!important;opacity:1!important}
.wfo-mo-ar{clip-path:none}.wfo-mo-rise,.wfo-mo-snow,.wfo-mo-tree .trail,.wfo-mo-fw,.wfo-mo .wfo-bday-burst,.wfo-mo-count span:not(.yr){display:none}.wfo-mo-fill{transform:none}}
'''


def letters(word, start=2.75, step=.07):
    out, i = [], 0
    for w in word.split(' '):
        out.append('<b class="w">%s</b>' % ''.join('<span style="animation-delay:%.2fs">%s</span>' % (start + (i + k) * step, ch) for k, ch in enumerate(w)))
        i += len(w) + 1
    return '<span class="sp"></span>'.join(out)


def burst(colors, n=24):
    out = ''
    for i in range(n):
        a = i * 2 * math.pi / n
        out += '<i style="background:%s;--bx:%dpx;--by:%dpx;--br:%ddeg"></i>' % (colors[i % len(colors)], int(170 * math.cos(a)), int(-40 - 160 * abs(math.sin(a)) if i % 2 else 140 * math.sin(a)), (i * 97) % 720)
    return '<div class="wfo-bday-burst">%s</div>' % out


def frame(key, style, inner, ar_title, en_title, sub, en_first=False):
    head = ('<p class="wfo-mo-en">%s</p>' % letters(en_title)) if en_first else ('<p class="wfo-mo-ar">%s</p>' % esc(ar_title))
    return '<div class="wfo-mo wfo-mo-%s" role="status" aria-label="%s" style="%s">%s%s<p class="wfo-mo-sub">%s</p></div>' % (
        key, esc(T(ar_title, en_title)), style, inner, head, esc(sub))


def valentine(svg, heart_shape):
    rnd = random.Random(3)
    rise = ''.join('<i style="--x:%d%%;--s:%dpx;--d:%.2fs;--t:%.1fs;--r:%ddeg"></i>' % (rnd.randint(2, 94), rnd.choice([18, 24, 30, 38]), rnd.random() * 3.2, 3.2 + rnd.random() * 1.8, rnd.randint(-40, 40)) for _ in range(22))
    heart = ('<svg class="wfo-mo-heart" viewBox="0 0 24 24" aria-hidden="true"><defs><clipPath id="vh"><path d="M12 21s-7.5-4.6-9.6-9.2C.9 8.4 2.9 4.5 6.6 4.5c2.2 0 3.6 1.2 5.4 3.2 1.8-2 3.2-3.2 5.4-3.2 3.7 0 5.7 3.9 4.2 7.3C19.5 16.4 12 21 12 21z"/></clipPath>'
             '<linearGradient id="vg" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="#FF6F91"/><stop offset="1" stop-color="#D81E5B"/></linearGradient></defs>'
             '<path d="M12 21s-7.5-4.6-9.6-9.2C.9 8.4 2.9 4.5 6.6 4.5c2.2 0 3.6 1.2 5.4 3.2 1.8-2 3.2-3.2 5.4-3.2 3.7 0 5.7 3.9 4.2 7.3C19.5 16.4 12 21 12 21z" fill="rgba(255,255,255,.18)" stroke="#fff" stroke-width=".7"/>'
             '<g clip-path="url(#vh)"><rect class="wfo-mo-fill" x="0" y="0" width="24" height="24" fill="url(#vg)"/></g>'
             '<path d="M7 8.5c-1 .4-1.6 1.4-1.6 2.4" stroke="#fff" stroke-opacity=".7" stroke-width=".8" fill="none" stroke-linecap="round"/></svg>')
    style = ("--mo-bg:radial-gradient(circle at 50% 40%,#FFD6E2 0%,#FF8FAB 55%,#E8436A 100%);--mo-ink:#fff;--mo-shadow:0 3px 0 #B0124A,0 8px 22px rgba(122,16,48,.4);"
             "--mo-sub:#fff;--mo-glow:rgba(255,255,255,.6);--mo-gold:linear-gradient(100deg,#fff 0%,#FFD1DC 40%,#fff 60%,#FFD1DC 100%)")
    inner = '<div class="wfo-mo-rise" aria-hidden="true" style=\'--m:%s\'>%s</div><div class="wfo-mo-art">%s</div>' % (svg(heart_shape % '#fff'), rise, heart)
    return frame('valentine', style, inner, 'عيد حب سعيد', "HAPPY VALENTINE'S DAY", T('عيد حب سعيد من فريق Workforce One', "Happy Valentine's Day from the Workforce One team"), en_first=True)


def eid(svg, key, crescent, star, extra, palette):
    bg, gold, glow, thread, title, sub_ar, sub_en, burst_colors = palette
    items = [crescent, star, extra, star, crescent, extra, star]
    garland = ''.join('<b style=\'--l:%dpx;--s:%dpx;--d:%.2fs;--m:%s\'></b>' % (l, sz, d, svg(items[i]))
                      for i, (l, sz, d) in enumerate([(60, 30, .3), (110, 24, .45), (80, 34, .6), (130, 22, .75), (70, 32, .9), (115, 26, 1.05), (85, 30, 1.2)]))
    big = ('<svg class="wfo-mo-crescent" viewBox="0 0 24 24" aria-hidden="true"><defs><linearGradient id="eg%s" x1="0" x2="1" y1="0" y2="1"><stop offset="0" stop-color="#FFF6D0"/><stop offset="1" stop-color="#F5C451"/></linearGradient></defs>'
           '<path fill="url(#eg%s)" d="M15.5 3.2A9 9 0 1 0 20.8 16 7.2 7.2 0 0 1 15.5 3.2z"/>'
           '<path class="st" fill="#FFF6D0" d="M17.5 6.5l.9 2.1 2.3.2-1.7 1.5.5 2.2-2-1.2-2 1.2.5-2.2-1.7-1.5 2.3-.2z"/></svg>') % (key, key)
    style = "--mo-bg:%s;--mo-gold:%s;--mo-glow:%s;--mo-thread:%s;--mo-sub:#FFF6D0" % (bg, gold, glow, thread)
    inner = '<div class="wfo-mo-garland" aria-hidden="true">%s</div><div class="wfo-mo-art">%s</div>%s' % (garland, big, burst(burst_colors))
    return frame(key, style, inner, title, title, T(sub_ar, sub_en))


def new_year():
    year = '2027'
    count = ''.join('<span style="--d:%.2fs">%s</span>' % (.4 + i * .6, n) for i, n in enumerate(['3', '2', '1'])) + '<span class="yr">%s</span>' % year
    fws = ''
    for (x, y, d, c) in [(22, 18, 2.2, '#F5C451'), (76, 14, 2.6, '#D6338A'), (50, 8, 3.0, '#C9D3E0'), (16, 46, 3.4, '#D6338A'), (82, 44, 3.8, '#F5C451')]:
        fws += '<div class="wfo-mo-fw" style="--x:%d%%;--y:%d%%" aria-hidden="true">%s</div>' % (x, y, ''.join(
            '<i style="--a:%ddeg;--r:%dpx;--d:%.2fs;--c:%s"></i>' % (k * 30, 60 + (k % 3) * 12, d, c) for k in range(12)))
    style = ("--mo-bg:radial-gradient(circle at 50% 30%,#3B1F5C 0%,#1E1035 55%,#0C0618 100%);--mo-ink:#FFE7A3;"
             "--mo-shadow:0 0 14px rgba(245,196,81,.6),0 3px 0 #6A2C91;--mo-sub:#E9DDF7;--mo-gold:linear-gradient(100deg,#C99A2E 0%,#FFE7A3 30%,#F5C451 50%,#FFF6D0 62%,#C99A2E 100%);--mo-glow:rgba(245,196,81,.55)")
    inner = fws + '<div class="wfo-mo-count" aria-hidden="true">%s</div>' % count + burst(['#F5C451', '#D6338A', '#C9D3E0', '#fff'])
    return frame('new_year', style, inner, 'سنة سعيدة', 'HAPPY NEW YEAR', T('سنة سعيدة من فريق Workforce One', 'A happy new year from the Workforce One team'), en_first=True)


def national():
    bands = ('<div class="wfo-mo-bands" aria-hidden="true"><svg viewBox="0 0 1400 150" preserveAspectRatio="none">'
             + ''.join('<path d="M0 %d %s V%d H0z" fill="%s"/>' % (
                 y, ' '.join('Q%d %d %d %d' % (x + 50, y - 18 if (x // 100) % 2 == 0 else y + 18, x + 100, y) for x in range(0, 1400, 100)), y + 50, c)
                 for y, c in [(0, '#CE1126'), (50, '#FFFFFF'), (100, '#1A1A1A')])
             + '</svg></div>')
    fws = ''
    for (x, y, d, c) in [(20, 62, 2.4, '#CE1126'), (80, 60, 2.8, '#FFFFFF'), (50, 72, 3.2, '#C9A227')]:
        fws += '<div class="wfo-mo-fw" style="--x:%d%%;--y:%d%%" aria-hidden="true">%s</div>' % (x, y, ''.join(
            '<i style="--a:%ddeg;--r:%dpx;--d:%.2fs;--c:%s"></i>' % (k * 30, 54 + (k % 3) * 12, d, c) for k in range(12)))
    style = ("--mo-bg:radial-gradient(circle at 50% 35%,#3a3a3a 0%,#1d1d1d 60%,#0d0d0d 100%);--mo-gold:linear-gradient(100deg,#CE1126 0%,#FF5A6E 35%,#FFFFFF 50%,#FF5A6E 65%,#CE1126 100%);"
             "--mo-glow:rgba(206,17,38,.55);--mo-sub:#F2F2F2")
    return frame('national', style, bands + fws + '<div style="block-size:150px"></div>', 'كل سنة ومصر بخير', 'Happy National Day',
                 T('من فريق Workforce One', 'From the Workforce One team'))

def christmas():
    rnd = random.Random(25)
    def layer(cls, n, sizes, t0, t1, o0, o1, sway):
        return '<div class="wfo-mo-snow %s" aria-hidden="true">%s</div>' % (cls, ''.join(
            '<i style="--x:%d%%;--d:%.2fs;--t:%.1fs;--o:%.2f"><b style="--s:%dpx;--w:%.1fs;--a:%dpx"></b></i>' % (
                rnd.randint(1, 98), rnd.random() * 3.4, t0 + rnd.random() * (t1 - t0), o0 + rnd.random() * (o1 - o0), rnd.choice(sizes), 1.4 + rnd.random() * 1.4, sway)
            for _ in range(n)))
    snow = layer('far', 22, [2, 3], 7.0, 9.0, .5, .7, 8) + layer('mid', 16, [4, 5], 5.0, 6.2, .7, .9, 14) + layer('near', 8, [8, 10], 3.6, 4.6, .8, .95, 22)
    sky = '<div class="wfo-mo-sky" aria-hidden="true">%s</div>' % ''.join(
        '<i style="--x:%d%%;--y:%d%%;--s:%dpx;--d:%.2fs"></i>' % (x, y, sz, d) for x, y, sz, d in
        [(8, 6, 3, .3), (22, 14, 2, .6), (36, 5, 3, .9), (64, 9, 2, .5), (78, 4, 3, 1.1), (90, 15, 2, .8), (14, 24, 2, 1.3), (84, 26, 3, 1.0), (50, 3, 2, 1.4)])
    lights = [(100, 82, '#FFD34D'), (88, 104, '#FF5A6E'), (112, 110, '#7FD3FF'), (92, 146, '#FFD34D'), (114, 152, '#9BE38A'), (78, 170, '#FF5A6E'),
              (100, 172, '#7FD3FF'), (124, 174, '#FFD34D'), (86, 196, '#9BE38A'), (112, 200, '#FF5A6E'), (70, 222, '#7FD3FF'), (96, 226, '#FFD34D'),
              (122, 226, '#9BE38A'), (140, 220, '#FF5A6E')]
    bulbs = ''.join('<circle class="lt" cx="%d" cy="%d" r="5" fill="%s" style="--d:%.2fs;filter:drop-shadow(0 0 5px %s)"/>' % (x, y, c, 1.55 + i * .07, c)
                    for i, (x, y, c) in enumerate(lights))
    gift = ('<g class="gift" style="--d:%.2fs"><rect x="%d" y="%d" width="%d" height="%d" rx="3" fill="%s"/><rect x="%d" y="%d" width="6" height="%d" fill="%s"/>'
            '<rect x="%d" y="%d" width="%d" height="6" rx="2" fill="%s"/><path d="M%d %dc-8-10-16-2-6 2M%d %dc8-10 16-2 6 2" fill="none" stroke="%s" stroke-width="3" stroke-linecap="round"/></g>')
    def g(d, x, y, w, h, box, rib):
        cx = x + w // 2
        return gift % (d, x, y, w, h, box, cx - 3, y, h, rib, x - 2, y - 4, w + 4, box, cx, y - 4, cx, y - 4, rib)
    gifts = g(2.25, 22, 236, 36, 28, '#C8102E', '#F5C451') + g(2.4, 150, 242, 30, 22, '#2B6CB0', '#FFF6D0') + g(2.55, 120, 248, 24, 16, '#F5C451', '#C8102E')
    tiers = ''.join('<path class="tier" style="--d:%.2fs" fill="url(#xg)" d="%s"/>' % (d, p) for d, p in [
        (.45, 'M100 150 156 236H44z'), (.7, 'M100 104 146 182H54z'), (.95, 'M100 58 134 130H66z')])
    garland = ''.join('<path class="garland" style="--d:%.2fs" fill="none" stroke="#F5C451" stroke-opacity=".6" stroke-width="2" d="%s"/>' % (d, p) for d, p in [
        (1.15, 'M77 116q23 11 46-1'), (1.3, 'M70 160q30 14 60-1'), (1.45, 'M67 206q33 16 66-1')])
    rays = ''.join('<rect x="99" y="2" width="2" height="11" rx="1" fill="#FFE7A3" fill-opacity=".4" transform="rotate(%d 100 40)"/>' % a for a in range(0, 360, 30))
    tree = ('<svg class="wfo-mo-tree" viewBox="0 0 200 270" aria-hidden="true">'
            '<defs><radialGradient id="xh" cx="50%" cy="50%" r="50%"><stop offset="0" stop-color="#FFE7A3" stop-opacity=".85"/><stop offset="1" stop-color="#F5C451" stop-opacity="0"/></radialGradient>'
            '<linearGradient id="xg" x1="0" x2="0" y1="0" y2="1"><stop offset="0" stop-color="#2E9E62"/><stop offset="1" stop-color="#145A37"/></linearGradient>'
            '<linearGradient id="xt" x1="1" x2="0" y1="0" y2="1"><stop offset="0" stop-color="#FFF6D0" stop-opacity="0"/><stop offset="1" stop-color="#FFE7A3"/></linearGradient></defs>'
            '<ellipse class="ground" cx="100" cy="262" rx="96" ry="9" fill="#EAF4FB"/>'
            '<rect class="trunk" x="89" y="232" width="22" height="28" rx="3" fill="#7A4A22"/>'
            + tiers + garland + bulbs + gifts +
            '<g class="rays">%s</g>' % rays +
            '<circle class="halo" cx="100" cy="40" r="30" fill="url(#xh)"/>'
            '<path class="trail" d="M250 -150 105 36" stroke="url(#xt)" stroke-width="4" stroke-linecap="round" fill="none"/>'
            '<path class="shoot" fill="#FFD34D" stroke="#FFF6D0" stroke-width="1.5" d="M100 22l5.3 11.6 12.7 1.2-9.6 8.5 2.8 12.5L100 49.4l-11.2 6.4 2.8-12.5-9.6-8.5 12.7-1.2z"/>'
            '</svg>')
    style = ("--mo-bg:radial-gradient(circle at 50% 35%,#1C4A6E 0%,#0E2A44 55%,#06131F 100%);--mo-ink:#FFF6D0;"
             "--mo-shadow:0 0 14px rgba(245,196,81,.55),0 3px 0 #8A0C20;--mo-sub:#DCEBF5;"
             "--mo-gold:linear-gradient(100deg,#C99A2E 0%,#FFE7A3 30%,#F5C451 50%,#FFF6D0 62%,#C99A2E 100%);--mo-glow:rgba(245,196,81,.55)")
    inner = sky + snow + '<div class="wfo-mo-art">%s</div>' % tree + burst(['#FFFFFF', '#DCEBF5', '#FFF6D0', '#BFDDF2'])
    return frame('christmas', style, inner, 'عيد ميلاد مجيد', 'MERRY CHRISTMAS', T('عيد ميلاد مجيد من فريق Workforce One', 'Merry Christmas from the Workforce One team'), en_first=True)
