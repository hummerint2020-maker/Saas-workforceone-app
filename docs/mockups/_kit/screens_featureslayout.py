"""Feature Configuration: three layouts for the owner to choose from (2026-12-10).

The page has 36 sections in one form with one Save: hard to find a feature, and one save checks and writes everything. Every layout
here has a Save per section (owner's choice) and a summary on top (owner's choice). They differ in how the sections are grouped:
  A: tabs by topic · B: one page, sections folded, with search and filters · C: tabs with a search across them.
features-layout.css is what the release would ship for the new pieces (logical properties: the -rtl copy is the same file).
"""
import os, sys
sys.path.insert(0, os.path.dirname(os.path.abspath(__file__)))
from build import T, Lang, esc, icon, admin_page, write, gallery, Build

F = 'features-layout'
CSS = 'features-layout.css'
SUB = [('dash', ('لوحة التحكم', 'Dashboard')), ('emp', ('الموظفين', 'Employees')), ('att', ('تقرير الحضور', 'Sign In/Out Report')),
       ('hub', ('مركز الطلبات', 'Requests Hub')), ('feat', ('إعدادات الميزات', 'Feature Configuration'))]

STYLE = """
.fl-wrap{max-width:1000px}
.fl-sum{display:flex;flex-wrap:wrap;align-items:center;gap:12px 18px;margin:14px 0 18px;padding:16px 20px;background:#fff;border:1px solid #dcdcde;border-radius:14px}
.fl-sum-big{font-size:22px;font-weight:700;color:#1d2327}.fl-sum-big small{font-size:13px;font-weight:500;color:#646970;margin-inline-start:6px}
.fl-sum-bar{flex:1 1 160px;height:8px;border-radius:99px;background:#eef0f3;overflow:hidden}.fl-sum-bar i{display:block;height:100%;width:50%;background:#2271b1;border-radius:99px}
.fl-attn{display:flex;flex-wrap:wrap;gap:8px;flex-basis:100%}
.fl-chip{display:inline-flex;align-items:center;gap:6px;padding:5px 10px;border-radius:99px;font-size:12px;font-weight:600;text-decoration:none}
.fl-chip.is-warn{background:#fcf0d9;color:#7a4b00}.fl-chip.is-err{background:#fde7e7;color:#8a1f1f}.fl-chip.is-ok{background:#e6f4ea;color:#1e6b3a}
.fl-chip.is-off{background:#f0f0f1;color:#50575e}
.fl-tabs{display:flex;flex-wrap:wrap;gap:4px;border-bottom:1px solid #c3c4c7;margin:0 0 16px}
.fl-tab{padding:9px 14px;border:1px solid transparent;border-bottom:0;border-radius:8px 8px 0 0;color:#2c3338;text-decoration:none;font-weight:600;font-size:13px;margin-bottom:-1px;background:#f6f7f7}
.fl-tab.is-on{background:#fff;border-color:#c3c4c7;color:#1d2327}.fl-tab span{font-weight:500;color:#646970;margin-inline-start:4px}
.fl-tab i{display:inline-block;width:7px;height:7px;border-radius:50%;background:#d63638;margin-inline-start:6px;vertical-align:middle}
.fl-tools{display:flex;flex-wrap:wrap;align-items:center;gap:10px;margin:0 0 14px}
.fl-search{flex:1 1 260px;display:flex;align-items:center;gap:8px;padding:0 12px;min-height:40px;background:#fff;border:1px solid #8c8f94;border-radius:8px}
.fl-search input{border:0!important;box-shadow:none!important;flex:1;min-height:36px;background:none}
.fl-filter{display:flex;gap:6px}.fl-filter a{padding:7px 12px;border-radius:99px;border:1px solid #c3c4c7;background:#fff;color:#2c3338;text-decoration:none;font-size:12px;font-weight:600}
.fl-filter a.is-on{background:#2271b1;border-color:#2271b1;color:#fff}
.fl-card{background:#fff;border:1px solid #dcdcde;border-radius:14px;margin:0 0 12px;overflow:hidden}
.fl-card-head{display:flex;align-items:flex-start;gap:16px;padding:18px 20px}
.fl-card-head h3{margin:0;font-size:16px}.fl-card-head p{margin:4px 0 0;color:#646970;font-size:13px;line-height:1.5}
.fl-card-head .fl-grow{flex:1;min-width:0}
.fl-switch{display:inline-flex;align-items:center;gap:8px;font-weight:600;white-space:nowrap}
.fl-toggle{width:38px;height:22px;border-radius:99px;background:#c3c4c7;position:relative;flex:none}.fl-toggle:after{content:"";position:absolute;top:3px;inset-inline-start:3px;width:16px;height:16px;border-radius:50%;background:#fff}
.fl-toggle.is-on{background:#2271b1}.fl-toggle.is-on:after{inset-inline-start:19px}
.fl-card-body{padding:0 20px 4px;display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:14px}
.fl-card-body label{display:block;font-size:12px;font-weight:700;color:#344054}.fl-card-body input,.fl-card-body select{width:100%;margin-top:6px;min-height:36px}
.fl-card-foot{display:flex;align-items:center;justify-content:flex-end;gap:12px;padding:12px 20px;margin-top:14px;border-top:1px solid #f0f0f1;background:#fbfbfc}
.fl-state{margin-inline-end:auto;font-size:12px;color:#646970;display:inline-flex;align-items:center;gap:6px}
.fl-state.is-dirty{color:#7a4b00;font-weight:600}.fl-state.is-saved{color:#1e6b3a;font-weight:600}.fl-state.is-err{color:#8a1f1f;font-weight:600}
.fl-row{display:flex;align-items:center;gap:14px;padding:14px 20px;border-bottom:1px solid #f0f0f1}.fl-row:last-child{border-bottom:0}
.fl-row b{flex:1;font-size:14px}.fl-row .fl-where{font-size:12px;color:#646970}
.fl-group{margin:22px 0 8px;font-size:12px;font-weight:700;letter-spacing:.04em;text-transform:uppercase;color:#646970}
.fl-results{margin:0 0 12px;font-size:13px;color:#50575e}
.fl-hl{background:#fff3c4;border-radius:3px;padding:0 2px}
"""

# Topics and their sections (the real 36, grouped).
TABS = [
    ('att', ('الحضور', 'Attendance'), [('تصحيح الحضور', 'Attendance Corrections', 1), ('محاولات الحضور المرفوضة', 'Refused Sign In Attempts', 1),
                                         ('التحقق بالوش', 'Face Verification', 0), ('طبقة التواجد', 'Presence Layer', 1), ('البريكات', 'Break Management', 1),
                                         ('الانصراف المبكر', 'Early Leave', 1), ('الفروع', 'Branches', 0), ('كروت الحضور', 'Attendance cards', 1), ('الحد الأدنى للمكتب', 'Office minimum', 0)]),
    ('req', ('الطلبات والموافقات', 'Requests & approvals'), [('موافقاتي وطلباتي', 'My approvals and My requests', 1), ('الإجازات', 'Vacation Requests', 1),
                                                          ('مرفقات الإجازات', 'Leave attachments', 0), ('الأوفرتايم', 'Overtime Requests', 1), ('السلف', 'Advances', 0),
                                                          ('خطابات HR', 'HR letters', 1), ('البدلاء', 'Substitutes', 0)]),
    ('sch', ('الجداول', 'Schedules'), [('مخطط الجدول', 'Schedule planner', 1), ('قفل الأسبوع', 'Week lock', 1), ('طلبات تغيير الجدول', 'Schedule change requests', 0),
                                       ('العمالة اليومية', 'Daily Workers', 0), ('المهام', 'Tasks', 1)]),
    ('app', ('التطبيق', 'The app'), [('شاشة مفيش نت', 'Offline Screen', 1), ('وضع الأوف لاين', 'Offline Mode', 0), ('شاشة البداية', 'Splash Screen', 1),
                                     ('واجهة التطبيق (API)', 'App API', 0), ('تحميل الصفحات', 'Page skeleton', 1), ('رسائل التأكيد', 'Confirmation Dialogs', 1)]),
    ('ppl', ('الناس والتواصل', 'People & messages'), [('الهيكل التنظيمي', 'Organization Chart', 1), ('التقدير والشكر', 'Recognition & Kudos', 1),
                                                      ('المناسبات', 'Occasions', 1), ('واتساب', 'WhatsApp', 1), ('رسائل النظام', 'System messages', 0)]),
    ('rep', ('التقارير والذكاء', 'Reports & AI'), [('تقارير المركز', 'Hub reports', 1), ('الذكاء الاصطناعي في التقارير', 'AI on reports', 1), ('صحة النظام', 'System health', 1),
                                                  ('الخصوصية', 'Privacy & data', 1)]),
]
TOTAL = sum(len(t[2]) for t in TABS)
ON = sum(s[2] for t in TABS for s in t[2])


def summary():
    pct = round(100 * ON / TOTAL)
    return ('<div class="fl-sum"><div class="fl-sum-big"><span dir="ltr">%d / %d</span><small>%s</small></div><div class="fl-sum-bar"><i style="width:%d%%"></i></div>'
            '<div class="fl-attn"><a class="fl-chip is-err" href="#">%s %s</a><a class="fl-chip is-warn" href="#">%s %s</a></div></div>') % (
        ON, TOTAL, esc(T('ميزة شغالة', 'features on')), pct,
        icon('alert', 14, 2), esc(T('واتساب: الرقم مفصول — افتح القسم', 'WhatsApp: the number is disconnected — open')),
        icon('clock', 14, 2), esc(T('وضع الأوف لاين واقف: محتاج تصحيح الحضور', 'Offline Mode stopped: needs Attendance Corrections')))


def toggle(on):
    return '<span class="fl-switch"><span class="fl-toggle%s"></span>%s</span>' % (' is-on' if on else '', esc(T('شغالة', 'On') if on else T('مقفولة', 'Off')))


def card(title, desc, on, fields='', state='', open_=True):
    st = {'dirty': ('is-dirty', icon('edit', 14, 2), T('فيه تعديلات ما اتحفظتش', 'Changes not saved')),
          'saved': ('is-saved', icon('check', 14, 2.2), T('اتحفظ من دقيقة', 'Saved a minute ago')),
          'err': ('is-err', icon('alert', 14, 2), T('الرقم لازم من 1 لـ 72. ما اتحفظش حاجة في القسم ده.', 'Must be 1 to 72. Nothing in this section was saved.'))}.get(state)
    foot = ('<div class="fl-card-foot"><span class="fl-state %s">%s%s</span><button class="button%s" type="button">%s</button></div>') % (
        st[0] if st else '', st[1] if st else '', esc(st[2]) if st else esc(T('محفوظ', 'Saved')),
        ' button-primary' if state in ('dirty', 'err') else '', esc(T('حفظ القسم ده', 'Save this section')))
    body = ('<div class="fl-card-body">%s</div>' % fields) if (fields and open_) else ''
    return '<section class="fl-card"><div class="fl-card-head"><div class="fl-grow"><h3>%s</h3><p>%s</p></div>%s</div>%s%s</section>' % (
        esc(title), esc(desc), toggle(on), body, foot if open_ else '')


def attendance_cards():
    f1 = ('<label>%s<input type="number" value="3"></label><label>%s<select><option>%s</option></select></label>') % (
        esc(T('أقصى طلبات في الشهر', 'Most requests a month')), esc(T('الطلب لأكتر من الحد يروح لـ', 'Above the limit goes to')), esc(T('HR', 'HR')))
    f2 = ('<label>%s<input type="number" value="60"></label><label>%s<input type="number" value="3"></label>') % (
        esc(T('تتحفظ كام يوم', 'Kept for (days)')), esc(T('تنبيه المدير بعد كام محاولة في اليوم', 'Tell the manager after (refusals a day)')))
    f3 = ('<label>%s<input type="number" value="99"></label><label>%s<input type="number" value="8"></label>') % (
        esc(T('أقصى تأخير للقبول التلقائي (ساعات)', 'Longest delay (hours)')), esc(T('قبول تلقائي في الشهر', 'Automatic a month')))
    return (card(T('تصحيح الحضور', 'Attendance Corrections'), T('الموظف يطلب تصحيح يوم نسي فيه الحضور أو الانصراف، والمدير يوافق.', 'An employee asks to fix a day with a missing Sign In / Out; the manager approves.'), True, f1, 'dirty')
            + card(T('محاولات الحضور المرفوضة', 'Refused Sign In Attempts'), T('كل محاولة اترفضت بتتحفظ كدليل للمدير.', 'Every refused attempt is kept as evidence for the manager.'), True, f2, 'saved')
            + card(T('التحقق بالوش', 'Face Verification'), T('الحضور محتاج فحص وش من الكاميرا.', 'Sign In needs a camera face check.'), False, '', '', open_=True)
            + card(T('وضع الأوف لاين', 'Offline Mode'), T('التطبيق يشتغل أوف لاين ويبعت البصمات لما النت يرجع.', 'The app works offline and sends presses when back online.'), True, f3, 'err'))


def layout_a():
    def make():
        tabs = ''.join('<a class="fl-tab%s" href="#">%s<span>%d/%d</span>%s</a>' % (
            ' is-on' if k == 'att' else '', esc(T(*l)), sum(x[2] for x in s), len(s), '<i></i>' if k in ('ppl', 'app') else '') for k, l, s in TABS)
        body = '<div class="fl-wrap"><h1>%s</h1>%s<nav class="fl-tabs">%s</nav>%s</div>' % (
            esc(T('إعدادات الميزات', 'Feature Configuration')), summary(), tabs, attendance_cards())
        return admin_page(T('إعدادات الميزات', 'Feature Configuration'), body, SUB, 'feat', css_files=('admin-features.css',), feature_css=CSS)
    return make


def layout_b():
    def make():
        tools = ('<div class="fl-tools"><label class="fl-search">%s<input type="search" placeholder="%s"></label><div class="fl-filter">'
                 '<a class="is-on" href="#">%s · %d</a><a href="#">%s · %d</a><a href="#">%s · %d</a><a href="#">%s · 2</a></div></div>') % (
            icon('search', 18, 2), esc(T('دوّر على ميزة…', 'Find a feature…')), esc(T('الكل', 'All')), TOTAL, esc(T('شغالة', 'On')), ON,
            esc(T('مقفولة', 'Off')), TOTAL - ON, esc(T('محتاجة انتباه', 'Needs attention')))
        rows = ''
        for k, l, secs in TABS[:3]:
            rows += '<div class="fl-group">%s</div><div class="fl-card">' % esc(T(*l))
            for i, (ar, en, on) in enumerate(secs):
                if k == 'att' and i == 0:
                    rows += '</div>' + card(T(ar, en), T('الموظف يطلب تصحيح يوم نسي فيه الحضور أو الانصراف، والمدير يوافق.', 'An employee asks to fix a day with a missing Sign In / Out; the manager approves.'), True,
                                            ('<label>%s<input type="number" value="3"></label><label>%s<select><option>HR</option></select></label>') % (
                                                esc(T('أقصى طلبات في الشهر', 'Most requests a month')), esc(T('الطلب لأكتر من الحد يروح لـ', 'Above the limit goes to'))), 'dirty') + '<div class="fl-card">'
                    continue
                rows += '<div class="fl-row"><b>%s</b>%s<span class="dashicons dashicons-arrow-down-alt2" aria-hidden="true"></span></div>' % (esc(T(ar, en)), toggle(on))
            rows += '</div>'
        body = '<div class="fl-wrap"><h1>%s</h1>%s%s%s<p class="description">%s</p></div>' % (
            esc(T('إعدادات الميزات', 'Feature Configuration')), summary(), tools, rows, esc(T('… وباقي الأقسام تحت (التطبيق، الناس، التقارير)', '… and the other groups below (the app, people, reports)')))
        return admin_page(T('إعدادات الميزات', 'Feature Configuration'), body, SUB, 'feat', css_files=('admin-features.css',), feature_css=CSS)
    return make


def layout_c():
    def make():
        tabs = ''.join('<a class="fl-tab%s" href="#">%s<span>%d/%d</span>%s</a>' % (
            '', esc(T(*l)), sum(x[2] for x in s), len(s), '<i></i>' if k in ('ppl', 'app') else '') for k, l, s in TABS)
        tools = '<div class="fl-tools"><label class="fl-search">%s<input type="search" value="%s"></label></div>' % (icon('search', 18, 2), esc(T('أوف', 'off')))
        res = '<p class="fl-results">%s</p>' % esc(T('3 نتايج في تابين: اضغط على أي نتيجة تفتح التاب بتاعها', '3 results in 2 tabs: open one to go to its tab'))
        hl = lambda a, b: T(a, b).replace(T('أوف', 'Off'), '<span class="fl-hl">%s</span>' % T('أوف', 'Off'))
        rows = '<div class="fl-card">' + ''.join('<div class="fl-row"><b>%s</b><span class="fl-where">%s</span>%s</div>' % (hl(a, b), esc(T(*w)), toggle(o)) for a, b, w, o in [
            ('شاشة مفيش نت (Offline)', 'Offline Screen', ('التطبيق', 'The app'), 1), ('وضع الأوف لاين', 'Offline Mode', ('التطبيق', 'The app'), 0),
            ('محاولات الحضور المرفوضة (Offline)', 'Refused Sign In Attempts (sent when back online)', ('الحضور', 'Attendance'), 1)]) + '</div>'
        body = '<div class="fl-wrap"><h1>%s</h1>%s%s<nav class="fl-tabs">%s</nav>%s%s</div>' % (
            esc(T('إعدادات الميزات', 'Feature Configuration')), summary(), tools, tabs, res, rows)
        return admin_page(T('إعدادات الميزات', 'Feature Configuration'), body, SUB, 'feat', css_files=('admin-features.css',), feature_css=CSS)
    return make


def write_css():
    d = os.path.join(Build.out, F)
    os.makedirs(d, exist_ok=True)
    for name in (CSS, CSS.replace('.css', '-rtl.css')):
        open(os.path.join(d, name), 'w').write(STYLE.strip() + '\n')


def build():
    write_css()
    write(F, 'layout-a', layout_a())
    write(F, 'layout-b', layout_b())
    write(F, 'layout-c', layout_c())
    gallery(F, 'Feature Configuration — three layouts', (
        '<p><b>Owner (2026-12-10):</b> the page is crowded (36 sections) and one Save writes everything. Every layout: a Save per section and a summary on top. '
        'Choose how the sections are grouped.</p>'), [
        ('Layouts', '', [('layout-a', 'A: tabs by topic (counts per tab; a red dot where something needs attention)', 'desk'),
                         ('layout-b', 'B: one page, folded sections, search and filters (All / On / Off / Needs attention)', 'desk'),
                         ('layout-c', 'C: tabs with a search across all of them (here: results for "off")', 'desk')])])
