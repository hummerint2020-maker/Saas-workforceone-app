#!/usr/bin/env python3
"""Writes direction-a.html, direction-b.html and direction-c.html: three more looks for Attendance Insights in the app's
style (owner, 2026-12-16), with the same sample morning as index.html. Shared CSS: insights.css; icons: icons.svg.html.
    python3 docs/mockups/attendance-insights/build_directions.py
"""
import os

HERE = os.path.dirname(os.path.abspath(__file__))
ICONS = open(os.path.join(HERE, 'icons.svg.html')).read()

EXTRA = """
.ring{--p:0;width:210px;height:210px;border-radius:50%;display:grid;place-items:center;flex:none;
  background:conic-gradient(var(--present) 0 calc(var(--on)*1%),var(--late) 0 calc((var(--on) + var(--lt))*1%),#E3E5EF 0 100%)}
.ring>div{width:160px;height:160px;border-radius:50%;background:var(--surface);display:grid;place-items:center;text-align:center}
.ring b{font-size:44px;line-height:1}.ring span{display:block;color:var(--muted);font-size:12.5px;margin-top:4px}
.phone .ring{width:170px;height:170px}.phone .ring>div{width:128px;height:128px}.phone .ring b{font-size:36px}
.flex{display:flex;gap:16px;align-items:center}
.flex .legend .st{flex:0 0 auto}
.arr{display:flex;align-items:flex-end;gap:8px;height:150px;padding-top:10px}
.arr div{flex:1;display:flex;flex-direction:column;align-items:center;gap:6px;font-size:11px;color:var(--muted)}
.arr i{display:block;width:100%;border-radius:8px 8px 4px 4px;background:var(--pri-soft)}
.arr i.on{background:var(--present)}.arr i.lt{background:var(--late)}.arr i.now{background:repeating-linear-gradient(45deg,#E3E5EF 0 6px,#F1F2F7 6px 12px)}
.heat{display:grid;grid-template-columns:120px repeat(5,1fr);gap:6px;font-size:12px;align-items:center}
.heat .h{font-weight:600;color:var(--muted);text-align:center}
.heat .h.t{color:var(--pri)}
.heat .c{height:38px;border-radius:10px;display:grid;place-items:center;font-weight:700}
.heat .k{font-weight:600;color:var(--ink-2);display:flex;align-items:center;gap:8px}
.heat .k i{width:10px;height:10px;border-radius:3px}
.kpis{display:grid;grid-template-columns:repeat(4,1fr);gap:12px;margin-bottom:16px}
.kpi{background:var(--surface);border-radius:18px;box-shadow:var(--shadow);padding:14px 16px}
.kpi small{color:var(--muted);font-size:12px;font-weight:600}
.kpi b{display:block;font-size:28px;margin-top:4px}
.kpi em{font-style:normal;font-size:12px;font-weight:600}
.teams{display:grid;grid-template-columns:repeat(2,1fr);gap:12px}
.team{background:var(--surface);border-radius:18px;box-shadow:var(--shadow);padding:16px}
.team .tt{display:flex;justify-content:space-between;align-items:baseline}
.team .tt b{font-size:15px}.team .tt span{font-size:12.5px;color:var(--muted)}
.team .meta{display:flex;gap:12px;font-size:12px;color:var(--ink-2);margin-top:10px;flex-wrap:wrap}
.team .meta span::before{content:"";display:inline-block;width:8px;height:8px;border-radius:2px;margin-inline-end:5px;background:var(--c)}
.attn{display:flex;flex-direction:column;gap:2px}
.attn h4{margin:12px 0 4px;font-size:12px;text-transform:uppercase;letter-spacing:.05em;color:var(--muted)}
.tabs{display:flex;gap:8px;flex-wrap:wrap;margin-bottom:14px}
.tab{display:inline-flex;align-items:center;gap:8px;padding:9px 14px;border-radius:999px;background:var(--surface);box-shadow:var(--shadow);font-size:13px;font-weight:600;color:var(--ink-2);white-space:nowrap}
.tab b{font-size:13px;padding:1px 8px;border-radius:999px;background:var(--surface-2)}
.tab.on{background:var(--pri);color:#fff}.tab.on b{background:rgba(255,255,255,.2)}
.ppl{width:100%;border-collapse:collapse;font-size:13px}
.ppl th{font-size:12px;font-weight:600;color:var(--muted);text-align:start;padding:10px 8px;border-bottom:1px solid var(--line)}
.ppl td{padding:11px 8px;border-bottom:1px solid var(--line)}
.ppl tr:last-child td{border-bottom:0}
.who{display:flex;align-items:center;gap:10px}.who b{display:block}.who small{color:var(--muted)}
.pill{display:inline-flex;align-items:center;gap:6px;font-size:12px;font-weight:700;padding:4px 10px;border-radius:999px}
.pill::before{content:"";width:7px;height:7px;border-radius:50%;background:currentColor}
.p-on{background:var(--office-soft);color:var(--present)}.p-late{background:var(--trip-soft);color:var(--late)}
.p-wait{background:#ECEEF5;color:#5F6584}.p-leave{background:var(--leave-soft);color:var(--leave)}
.strip{display:grid;grid-template-columns:repeat(5,1fr);gap:10px}
.dt{background:var(--surface-2);border-radius:14px;padding:10px 12px;font-size:12px}
.dt.today{background:#F1EEFE;outline:2px solid var(--pri)}
.dt b{display:block;font-size:13px}.dt small{color:var(--muted)}
.dt .stack{margin-top:8px}
.hscroll{display:flex;gap:8px;overflow:hidden}
.hscroll .dt{flex:0 0 96px}
.pc{background:var(--surface);border-radius:16px;padding:12px;display:flex;align-items:center;gap:10px;box-shadow:var(--shadow);margin-bottom:8px;font-size:13px}
.pc b{display:block}.pc small{color:var(--muted)}.pc .pill{margin-inline-start:auto}
"""

HEAD = """<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>Attendance Insights – {t}</title><link rel="stylesheet" href="insights.css"><style>{x}</style></head><body>{icons}<div class="sheet">
<h1>Direction {n}: {t}</h1><p>{p}</p>"""
TAIL = "</div></body></html>"


def hero(phone=False):
    if phone:
        return '<div class="hero"><div><small>WE Data · Workforce One</small><h2>Attendance Insights</h2></div><div class="me"><span class="av" style="width:38px;height:38px">AM</span></div></div>'
    return ('<div class="hero"><div><small>WE Data · Workforce One</small><h2>Attendance Insights</h2></div>'
            '<div class="me"><span><svg class="ico" style="width:20px;height:20px"><use href="#bell"/></svg></span><span class="av">AM</span></div></div>')


def datebar():
    return ('<div class="datebar"><div class="datenav"><button><svg class="ico"><use href="#l"/></svg></button><b>Wed, 16 Dec 2026<small>Week 13 – 17 Dec</small></b>'
            '<button><svg class="ico"><use href="#r"/></svg></button></div><span class="chip today">Today</span><span class="spacer"></span>'
            '<span class="chip"><svg class="ico"><use href="#team"/></svg>All teams ▾</span></div>')


def sticky(team=True):
    return ('<div class="sticky"><div class="datenav"><button><svg class="ico"><use href="#l"/></svg></button><b>Wed, 16 Dec</b><button><svg class="ico"><use href="#r"/></svg></button></div>'
            + ('<span class="chip" style="padding:10px 12px"><svg class="ico"><use href="#team"/></svg>All ▾</span>' if team else '') + '</div>')


TABBAR = ('<div class="tabbar"><div><svg class="ico" style="width:22px;height:22px"><use href="#home"/></svg>Dashboard</div><div><svg class="ico" style="width:22px;height:22px"><use href="#cal"/></svg>Schedule</div>'
          '<div><span class="clock"><svg class="ico" style="width:22px;height:22px"><use href="#clock"/></svg></span></div><div><svg class="ico" style="width:22px;height:22px"><use href="#leave"/></svg>Leave</div>'
          '<div class="on"><svg class="ico" style="width:22px;height:22px"><use href="#grid"/></svg>More</div></div>')


def phone(body, top=True):
    return '<div class="phone"><div class="screen"><div class="scroll"' + ('' if top else ' style="padding-top:44px"') + '>' + body + '</div>' + TABBAR + '</div></div>'


def stack(o, w, l, t=0):
    s = '<div class="stack"><i style="flex:%d;background:var(--office)"></i><i style="flex:%d;background:var(--wfh)"></i><i style="flex:%d;background:var(--leave)"></i>' % (o, w, l)
    return s + ('<i style="flex:%d;background:var(--trip)"></i>' % t if t else '') + '</div>'


WEEK = [('Sun', '13 Dec', 9, 11, 4, 1), ('Mon', '14 Dec', 10, 11, 4, 0), ('Tue', '15 Dec', 9, 13, 3, 0), ('Wed', '16 Dec', 11, 11, 3, 0), ('Thu', '17 Dec', 10, 13, 2, 0)]
PEOPLE = [('Lina Late', 'LL', 'Sales', 'Office', 'late', '09:42', '+42 min'), ('Ahmed Kamal', 'AK', 'Ops', 'Office', 'late', '09:18', '+18 min'),
          ('Mona Manager', 'MM', 'Ops', 'Office', 'wait', '—', 'starts 09:00'), ('Sara Adel', 'SA', 'Finance', 'Office', 'wait', '—', 'starts 10:00'),
          ('Ahmed Fouad', 'AF', 'Sales', 'WFH', 'on', '08:54', 'Home'), ('Sam Sales', 'SS', 'Sales', 'WFH', 'on', '08:58', 'Home'),
          ('Omar Nabil', 'ON', 'HR', 'Office', 'on', '08:47', 'Cairo HQ'), ('Nour Hany', 'NH', 'Finance', 'Office', 'leave', '—', 'Annual leave')]
PILL = {'on': ('p-on', 'On time'), 'late': ('p-late', 'Late'), 'wait': ('p-wait', 'Not yet'), 'leave': ('p-leave', 'On leave')}


def heat_cell(v, var):
    if not v:
        return '<div class="c" style="background:var(--surface-2);color:#B8BCCF">0</div>'
    a = min(1, 0.25 + v / 16)
    return '<div class="c" style="background:color-mix(in srgb,var(--%s) %d%%,#fff);color:%s">%d</div>' % (var, int(a * 55), 'var(--ink)', v)


# ---------------------------------------------------------------- A: Pulse
def direction_a():
    heat = '<div class="heat"><div></div>' + ''.join('<div class="h%s">%s<br><small>%s</small></div>' % (' t' if d[0] == 'Wed' else '', 'Today' if d[0] == 'Wed' else d[0], d[1]) for d in WEEK)
    for name, var, idx in (('Office', 'office', 2), ('WFH', 'wfh', 3), ('Leave', 'leave', 4), ('Business trip', 'trip', 5)):
        heat += '<div class="k"><i style="background:var(--%s)"></i>%s</div>' % (var, name) + ''.join(heat_cell(d[idx], var) for d in WEEK)
    heat += '</div>'
    arr = '<div class="arr">' + ''.join('<div><i class="%s" style="height:%dpx"></i>%s</div>' % (c, h, t) for t, h, c in
                                        (('7:30', 10, 'on'), ('8:00', 50, 'on'), ('8:30', 110, 'on'), ('9:00', 48, 'lt'), ('9:30', 22, 'lt'), ('10:00', 8, 'lt'), ('10:30', 40, 'now'))) + '</div>'
    ring = '<div class="ring" style="--on:68;--lt:14"><div><div><b>18</b><span>of 22 signed in</span></div></div></div>'
    legend = ('<div class="legend" style="flex-direction:column;gap:8px;flex:1">'
              '<a class="st"><i style="background:var(--present)"></i>On time<b>15</b></a><a class="st"><i style="background:var(--late)"></i>Late<b>3</b></a>'
              '<a class="st"><i style="background:var(--waiting)"></i>Not signed in yet<b>4</b></a><a class="st"><i style="background:var(--leave)"></i>On leave<b>3</b></a></div>')
    desk = ('<div><div class="label">Computer</div><div class="app desk">' + hero() + datebar() +
            '<div class="dgrid" style="grid-template-columns:1fr 1fr"><div class="card"><div class="head"><div><h3>Today</h3><div class="sub">Updated 10:30 · none absent, no missing sign-outs</div></div><button class="btn" title="Refresh">↻ Refresh</button></div>'
            '<div class="flex">' + ring + legend + '</div></div>'
            '<div class="card"><div class="head"><div><h3>When people arrived</h3><div class="sub">Sign-ins every 30 minutes · on time in green, late in orange (by each person&#39;s shift)</div></div></div>' + arr +
            '<div class="hint">Striped: 4 still expected. Tap a bar to see who.</div></div></div>'
            '<div class="card"><div class="head"><div><h3>This week</h3><div class="sub">Planned · darker means more people</div></div><button class="btn">Export</button></div>' + heat +
            '<div class="note">Fri and Sat are days off. Other, Absent and Not set are 0 all week.</div></div></div></div>')
    p1 = (hero(True) + sticky() + '<div class="card" style="text-align:center"><div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:10px;text-align:start"><div><h3>Today</h3><div class="sub">Updated 10:30</div></div><button class="btn">↻</button></div><div style="display:grid;place-items:center">' + ring + '</div>'
          '<div class="legend" style="margin-top:14px;text-align:start"><a class="st"><i style="background:var(--present)"></i>On time<b>15</b></a><a class="st"><i style="background:var(--late)"></i>Late<b>3</b></a>'
          '<a class="st"><i style="background:var(--waiting)"></i>Not yet<b>4</b></a><a class="st"><i style="background:var(--leave)"></i>Leave<b>3</b></a></div></div>')
    p2 = (sticky() + '<div class="card"><h3>When people arrived</h3><div class="sub">Every 30 minutes</div>' + arr.replace('height:150px', 'height:130px') + '</div>'
          '<div class="card"><h3>This week</h3><div class="sub">Planned</div><div class="days" style="margin-top:12px">' +
          ''.join('<div class="day%s"><b>%s<small>%s</small></b>%s<span class="tt">%d</span></div>' % (' today' if d[0] == 'Wed' else '', 'Today' if d[0] == 'Wed' else d[0], d[1], stack(d[2], d[3], d[4], d[5]), sum(d[2:])) for d in WEEK) + '</div></div>')
    caps = ('<div class="caps"><div class="cap"><b>The idea</b><ol><li>A ring answers "how is today going?" in one look.</li><li>"When people arrived" shows lateness as a pattern, not just a number.</li>'
            '<li>The week is a heat map: darker cells mean more people.</li><li>No timer: ↻ Refresh, and today updates by itself when you come back to the app after 5 minutes away.</li></ol></div><div class="cap"><b>Good for</b><ol><li>Managers who check once in the morning.</li><li>Spotting a late-arrival habit (for example every Sunday).</li></ol></div></div>')
    late = [('LL', 'Lina Late', 'Sales · Office', '09:42', '+42 min'), ('AK', 'Ahmed Kamal', 'Ops · Office', '09:18', '+18 min'), ('SS', 'Sam Sales', 'Sales · WFH', '09:09', '+9 min')]
    plist = ''.join('<div class="person"><span class="a">%s</span><div><b>%s</b><small>%s · signed in %s</small></div><span class="t">%s</span></div>' % r for r in late)
    panel = ('<div><div class="label">"Late" clicked: a panel on the side</div><div class="card panel" style="width:340px"><div class="head"><div><h3>Late today · 3</h3>'
             '<div class="sub">Wed 16 Dec · All teams · by each person\'s shift</div></div><button class="btn">✕</button></div>' + plist +
             '<div class="hint">Each name opens the employee\'s day. The same list opens from the orange part of the ring and from the orange bars.</div></div></div>')
    p3 = (sticky() + '<div class="card"><h3>Today</h3><div class="big" style="margin-top:10px"><b>18</b><span>of 22 signed in</span></div></div>'
          + '</div><div class="dim"></div><div class="bsheet"><div class="grab"></div><div class="head"><div><h3>Late today · 3</h3><div class="sub">Wed 16 Dec · by each person\'s shift</div></div></div>'
          + plist + '<div class="hint">Swipe down or tap outside to close.</div></div><div>')
    clicks = ('<div class="caps"><div class="cap"><b>What opens the list of people</b><ol><li>Each status: On time, Late, Not signed in yet, On leave.</li>'
              '<li>Each part of the ring (same lists as the statuses).</li><li>Each bar of the arrival chart: who signed in in those 30 minutes; the striped bar: who is still expected.</li>'
              '<li>Each cell of the week: the people planned that day in that category.</li></ol></div>'
              '<div class="cap"><b>How it opens</b><ol><li>Computer: a panel on the side; the page stays as it is behind it.</li><li>Phone: a sheet from the bottom; swipe down or tap outside to close.</li>'
              '<li>Each name opens that employee\'s day.</li><li>Only people the viewer may see (their department), as today.</li></ol></div></div>')
    return HEAD.format(n='A', t='Pulse', p='A ring for today, a chart of when people arrived, and the week as a heat map. Same sample morning as the first mockup.', x=EXTRA, icons=ICONS) + \
        '<div class="row" style="flex-wrap:nowrap">' + desk + panel + '</div>' + '<div class="label" style="margin-top:40px">Phone</div><div class="row">' + phone(p1) + phone(p2, False) + phone(p3, False) + '</div>' + caps + clicks + TAIL


# ---------------------------------------------------------------- B: Teams
def direction_b():
    kpis = ('<div class="kpis"><div class="kpi"><small>Signed in</small><b>18 / 22</b><em style="color:var(--present)">82%</em></div>'
            '<div class="kpi"><small>Late</small><b>3</b><em style="color:var(--late)">avg +23 min</em></div>'
            '<div class="kpi"><small>Not signed in yet</small><b>4</b><em style="color:var(--muted)">expected by 10:30</em></div>'
            '<div class="kpi"><small>On leave</small><b>3</b><em style="color:var(--leave)">1 back tomorrow</em></div></div>')
    teams = [('Sales', 6, 7, 1, 1, 3, 4), ('Operations', 5, 6, 1, 1, 4, 2), ('Finance', 4, 5, 1, 1, 2, 3), ('HR', 3, 4, 0, 0, 2, 2)]
    tc = '<div class="teams">' + ''.join(
        '<div class="team"><div class="tt"><b>%s</b><span>%d of %d in</span></div><div class="bar" style="margin:10px 0 0"><i style="width:%d%%;background:var(--present)"></i><i style="width:%d%%;background:var(--late)"></i></div>'
        '<div class="meta"><span style="--c:var(--late)">%d late</span><span style="--c:var(--waiting)">%d not yet</span><span style="--c:var(--office)">%d office</span><span style="--c:var(--wfh)">%d WFH</span></div></div>'
        % (n, a, b, (a - lt) * 100 // b, lt * 100 // b, lt, w, o, h) for n, a, b, lt, w, o, h in teams) + '</div>'
    attn = ('<div class="card"><div class="head"><div><h3>Needs attention</h3><div class="sub">Right now</div></div></div><div class="attn">'
            '<h4>Late · 3</h4>' + ''.join('<div class="person"><span class="a">%s</span><div><b>%s</b><small>%s · %s</small></div><span class="t">%s</span></div>' % (p[1], p[0], p[2], p[3], p[6]) for p in PEOPLE if p[4] == 'late') +
            '<div class="person"><span class="a">SS</span><div><b>Sam Sales</b><small>Sales · WFH</small></div><span class="t">+9 min</span></div>'
            '<h4>Not signed in yet · 4</h4>' + ''.join('<div class="person"><span class="a">%s</span><div><b>%s</b><small>%s · %s</small></div><span class="tag" style="background:#ECEEF5;color:var(--ink-2)">%s</span></div>' % (p[1], p[0], p[2], p[3], p[6]) for p in PEOPLE if p[4] == 'wait') +
            '<div class="hint">+2 more · Show all</div></div></div>')
    desk = ('<div class="label">Computer</div><div class="app desk">' + hero() + datebar() + kpis +
            '<div class="dgrid" style="grid-template-columns:1.5fr 1fr"><div><div class="label" style="margin:4px 0 10px">By team</div>' + tc +
            '<div class="card" style="margin-top:12px"><div class="head"><div><h3>This week</h3><div class="sub">Planned</div></div></div><div class="strip">' +
            ''.join('<div class="dt%s"><b>%s</b><small>%s · %d</small>%s</div>' % (' today' if d[0] == 'Wed' else '', 'Today' if d[0] == 'Wed' else d[0], d[1], sum(d[2:]), stack(d[2], d[3], d[4], d[5])) for d in WEEK) +
            '</div></div></div>' + attn + '</div></div>')
    p1 = (hero(True) + sticky() + '<div class="kpis" style="grid-template-columns:1fr 1fr;gap:8px">' + kpis[18:-6].replace('class="kpi"', 'class="kpi" style="padding:12px"') + '</div>'
          '<div class="card"><h3>Needs attention</h3><div class="attn">' + ''.join('<div class="person"><span class="a">%s</span><div><b>%s</b><small>%s</small></div><span class="t">%s</span></div>' % (p[1], p[0], p[2], p[6]) for p in PEOPLE if p[4] == 'late') + '</div></div>')
    p2 = sticky() + '<div class="label">By team</div><div class="teams" style="grid-template-columns:1fr">' + tc[19:]
    caps = ('<div class="caps"><div class="cap"><b>The idea</b><ol><li>Four numbers on top, then each team as a card with its own bar.</li><li>"Needs attention" names the people a manager should call now.</li>'
            '<li>The week shrinks to five small day tiles.</li></ol></div><div class="cap"><b>Good for</b><ol><li>HR and managers of several teams.</li><li>Acting on a name, not reading a table.</li></ol></div></div>')
    return HEAD.format(n='B', t='Teams', p='Four headline numbers, a card for each team, and a "Needs attention" list with names. Same sample morning.', x=EXTRA, icons=ICONS) + \
        desk + '<div class="label" style="margin-top:40px">Phone</div><div class="row">' + phone(p1) + phone(p2, False) + '</div>' + caps + TAIL


# ---------------------------------------------------------------- C: Live board
def direction_c():
    tabs = ('<div class="tabs"><span class="tab on">All <b>25</b></span><span class="tab">On time <b>15</b></span><span class="tab">Late <b>3</b></span>'
            '<span class="tab">Not yet <b>4</b></span><span class="tab">On leave <b>3</b></span></div>')
    rows = ''.join('<tr><td><div class="who"><span class="a" style="width:34px;height:34px;border-radius:999px;display:grid;place-items:center;font-size:12px;font-weight:700;background:var(--pri-soft);color:var(--pri)">%s</span><div><b>%s</b><small>%s</small></div></div></td>'
                   '<td><span class="n %s" style="min-width:0">%s</span></td><td><span class="pill %s">%s</span></td><td>%s</td><td style="color:var(--muted)">%s</td></tr>'
                   % (p[1], p[0], p[2], 'office' if p[3] == 'Office' else 'wfh', p[3], PILL[p[4]][0], PILL[p[4]][1], p[5], p[6]) for p in PEOPLE)
    desk = ('<div class="label">Computer</div><div class="app desk">' + hero() + datebar() +
            '<div class="card" style="margin-bottom:16px"><div class="flex" style="justify-content:space-between"><div class="big"><b>18</b><span>of 22 signed in · 3 on leave</span></div>'
            '<div style="flex:1;max-width:520px"><div class="bar" style="margin:0"><i style="width:68%;background:var(--present)"></i><i style="width:14%;background:var(--late)"></i></div></div></div></div>'
            '<div class="card" style="margin-bottom:16px"><div class="head"><div><h3>People today</h3><div class="sub">Sorted: needs attention first · search by name</div></div><span class="chip" style="box-shadow:none;border:1px solid var(--line)">Search…</span></div>' + tabs +
            '<table class="ppl"><thead><tr><th>Employee</th><th>Planned</th><th>Status</th><th>Signed in</th><th>Note</th></tr></thead><tbody>' + rows + '</tbody></table>'
            '<div class="hint">Showing 8 of 25 · Show all</div></div>'
            '<div class="card"><div class="head"><div><h3>This week</h3><div class="sub">Planned · tap a day to open it</div></div></div><div class="strip">' +
            ''.join('<div class="dt%s"><b>%s</b><small>%s · %d people</small>%s<div style="display:flex;gap:8px;margin-top:6px;font-size:11px;color:var(--ink-2)"><span>%d office</span><span>%d WFH</span><span>%d leave</span></div></div>'
                    % (' today' if d[0] == 'Wed' else '', 'Today' if d[0] == 'Wed' else d[0], d[1], sum(d[2:]), stack(d[2], d[3], d[4], d[5]), d[2], d[3], d[4]) for d in WEEK) + '</div></div></div>')
    cards = ''.join('<div class="pc"><span class="a" style="width:36px;height:36px;border-radius:999px;display:grid;place-items:center;font-size:12px;font-weight:700;background:var(--pri-soft);color:var(--pri)">%s</span>'
                    '<div><b>%s</b><small>%s · %s · %s</small></div><span class="pill %s">%s</span></div>' % (p[1], p[0], p[3], p[5], p[6], PILL[p[4]][0], PILL[p[4]][1]) for p in PEOPLE[:6])
    p1 = (hero(True) + sticky() + '<div class="card" style="padding:14px"><div class="big"><b>18</b><span>of 22 signed in</span></div><div class="bar"><i style="width:68%;background:var(--present)"></i><i style="width:14%;background:var(--late)"></i></div></div>'
          '<div class="tabs" style="flex-wrap:nowrap;overflow:hidden">' + tabs[18:-6] + '</div>' + cards)
    p2 = (sticky() + '<div class="label">This week</div><div class="hscroll">' +
          ''.join('<div class="dt%s"><b>%s</b><small>%s</small>%s<div style="font-size:11px;margin-top:6px;color:var(--ink-2)">%d people</div></div>' % (' today' if d[0] == 'Wed' else '', 'Today' if d[0] == 'Wed' else d[0], d[1], stack(d[2], d[3], d[4], d[5]), sum(d[2:])) for d in WEEK) +
          '</div><div class="card" style="margin-top:12px"><h3>Today · 16 Dec</h3><div class="plan" style="margin-top:10px"><a class="pl office" style="padding:10px"><div><b>11</b><span>Office</span></div></a>'
          '<a class="pl wfh" style="padding:10px"><div><b>11</b><span>WFH</span></div></a><a class="pl leave" style="padding:10px"><div><b>3</b><span>Leave</span></div></a></div></div>')
    caps = ('<div class="caps"><div class="cap"><b>The idea</b><ol><li>The people are the page: one list, filtered by status with the tabs on top.</li><li>Who needs attention comes first; search by name.</li>'
            '<li>The week is a row of day tiles under it.</li></ol></div><div class="cap"><b>Good for</b><ol><li>Small and medium companies where a manager knows everyone by name.</li><li>The phone: a list of cards reads well with one thumb.</li></ol></div></div>')
    return HEAD.format(n='C', t='Live board', p='One people list for today with status tabs, a progress line on top and the week as day tiles. Same sample morning.', x=EXTRA, icons=ICONS) + \
        desk + '<div class="label" style="margin-top:40px">Phone</div><div class="row">' + phone(p1) + phone(p2, False) + '</div>' + caps + TAIL


for name, fn in (('direction-a.html', direction_a), ('direction-b.html', direction_b), ('direction-c.html', direction_c)):
    open(os.path.join(HERE, name), 'w').write(fn())
print('ok')
