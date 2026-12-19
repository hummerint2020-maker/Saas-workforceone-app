"""Feature Configuration 3.31.185 (layout C chosen 2026-12-10): the states C did not show (owner, 2026-12-11).

The classic page with its one-line offer, the tabs page (tabs as the 184 registry: owner's choice), a Save per card with its states
(unsaved, saved, a field in error), the confirmation inside the page (no browser dialog), a card changed by someone else, a card the
person may only view, and a phone. features-tabs.css is the release's admin-features-tabs.css (logical properties).
"""
import os, sys
sys.path.insert(0, os.path.dirname(os.path.abspath(__file__)))
from build import T, Lang, esc, icon, admin_page, write, gallery, Build

F = 'features-tabs'
CSS = 'features-tabs.css'
SUB = [('dash', ('لوحة التحكم', 'Dashboard')), ('emp', ('الموظفين', 'Employees')), ('att', ('تقرير الحضور', 'Sign In/Out Report')),
       ('hub', ('مركز الطلبات', 'Requests Hub')), ('feat', ('إعدادات الميزات', 'Feature Configuration'))]

STYLE = """
.fl-wrap{max-width:1000px}
.fl-offer{display:flex;flex-wrap:wrap;align-items:center;gap:10px 14px;margin:12px 0;padding:10px 14px;background:#f0f6fc;border:1px solid #c5d9ed;border-inline-start:4px solid #2271b1;border-radius:6px}
.fl-offer p{margin:0;flex:1 1 280px}
.fl-sum{display:flex;flex-wrap:wrap;align-items:center;gap:12px 18px;margin:14px 0 18px;padding:16px 20px;background:#fff;border:1px solid #dcdcde;border-radius:14px}
.fl-sum-big{font-size:22px;font-weight:700;color:#1d2327}.fl-sum-big small{font-size:13px;font-weight:500;color:#646970;margin-inline-start:6px}
.fl-sum-bar{flex:1 1 160px;height:8px;border-radius:99px;background:#eef0f3;overflow:hidden}.fl-sum-bar i{display:block;height:100%;background:#2271b1;border-radius:99px}
.fl-attn{display:flex;flex-wrap:wrap;gap:8px;flex-basis:100%}
.fl-chip{display:inline-flex;align-items:center;gap:6px;padding:5px 10px;border-radius:99px;font-size:12px;font-weight:600;text-decoration:none}
.fl-chip.is-warn{background:#fcf0d9;color:#7a4b00}.fl-chip.is-err{background:#fde7e7;color:#8a1f1f}
.fl-back{margin-inline-start:auto;font-size:12px}
.fl-tools{display:flex;flex-wrap:wrap;align-items:center;gap:10px;margin:0 0 14px}
.fl-search{flex:1 1 260px;display:flex;align-items:center;gap:8px;padding:0 12px;min-height:40px;background:#fff;border:1px solid #8c8f94;border-radius:8px}
.fl-search input{border:0!important;box-shadow:none!important;flex:1;min-height:36px;background:none}
.fl-tabs{display:flex;gap:4px;border-bottom:1px solid #c3c4c7;margin:0 0 16px;overflow-x:auto;scrollbar-width:thin}
.fl-tab{flex:none;padding:9px 14px;border:1px solid transparent;border-bottom:0;border-radius:8px 8px 0 0;color:#2c3338;text-decoration:none;font-weight:600;font-size:13px;margin-bottom:-1px;background:#f6f7f7;white-space:nowrap}
.fl-tab[aria-selected=true]{background:#fff;border-color:#c3c4c7;color:#1d2327}.fl-tab span{font-weight:500;color:#646970;margin-inline-start:4px}
.fl-tab .fl-dot{display:inline-block;width:7px;height:7px;border-radius:50%;background:#d63638;margin-inline-start:6px;vertical-align:middle}
.fl-tab .fl-unsaved{display:inline-block;width:7px;height:7px;border-radius:50%;background:#dba617;margin-inline-start:6px;vertical-align:middle}
.fl-card{background:#fff;border:1px solid #dcdcde;border-radius:14px;margin:0 0 12px}
.fl-card.is-dirty{border-color:#dba617}.fl-card.is-err{border-color:#d63638}
.fl-card-head{display:flex;align-items:flex-start;gap:16px;padding:18px 20px}
.fl-card-head h3{margin:0;font-size:16px}.fl-card-head p{margin:4px 0 0;color:#646970;font-size:13px;line-height:1.5}
.fl-card-head .fl-grow{flex:1;min-width:0}
.fl-switch{display:inline-flex;align-items:center;gap:8px;font-weight:600;white-space:nowrap}
.fl-toggle{width:38px;height:22px;border-radius:99px;background:#c3c4c7;position:relative;flex:none}.fl-toggle:after{content:"";position:absolute;top:3px;inset-inline-start:3px;width:16px;height:16px;border-radius:50%;background:#fff}
.fl-toggle.is-on{background:#2271b1}.fl-toggle.is-on:after{inset-inline-start:19px}
.fl-card-body{padding:0 20px 4px;display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:14px}
.fl-card-body label{display:block;font-size:12px;font-weight:700;color:#344054}.fl-card-body input,.fl-card-body select{width:100%;margin-top:6px;min-height:36px}
.fl-card-body [aria-invalid=true]{border-color:#d63638!important;box-shadow:0 0 0 1px #d63638!important}
.fl-field-err{display:block;margin-top:6px;color:#8a1f1f;font-size:12px;font-weight:600}
.fl-card-foot{position:sticky;bottom:0;z-index:2;display:flex;flex-wrap:wrap;align-items:center;justify-content:flex-end;gap:10px 12px;padding:12px 20px;margin-top:14px;border-top:1px solid #f0f0f1;background:#fbfbfc;border-radius:0 0 14px 14px}
.fl-state{margin-inline-end:auto;font-size:12px;color:#646970;display:inline-flex;align-items:center;gap:6px}
.fl-state.is-dirty{color:#7a4b00;font-weight:600}.fl-state.is-saved{color:#1e6b3a;font-weight:600}.fl-state.is-err{color:#8a1f1f;font-weight:600}
.fl-ro{border:0;margin:0;padding:0;min-width:0;opacity:.75}
.fl-ro-note{margin-inline-end:auto;display:inline-flex;align-items:center;gap:6px;font-size:12px;color:#50575e;font-weight:600}
.fl-stale{display:flex;flex-wrap:wrap;align-items:center;gap:8px 12px;margin:0 20px;padding:10px 12px;border-radius:8px;background:#fcf0d9;color:#7a4b00;font-size:13px}
.fl-stale p{margin:0;flex:1 1 240px}
.fl-dialog{border:0;border-radius:14px;padding:0;max-width:min(520px,calc(100vw - 32px));box-shadow:0 20px 60px rgba(0,0,0,.3)}
.fl-dialog::backdrop{background:rgba(29,35,39,.55)}
.fl-dialog h2{margin:0;padding:18px 20px 0;font-size:17px}
.fl-dialog .fl-dialog-body{padding:10px 20px 4px;color:#3c434a;font-size:13px;line-height:1.6}
.fl-dialog ul{margin:8px 0;padding-inline-start:18px;list-style:disc}
.fl-dialog .fl-dialog-foot{display:flex;flex-wrap:wrap;justify-content:flex-end;gap:10px;padding:14px 20px;border-top:1px solid #f0f0f1;margin-top:12px}
.button.fl-danger{background:#d63638;border-color:#d63638;color:#fff}
.fl-mock-dialog{position:fixed;inset:0;z-index:100000;display:flex;align-items:center;justify-content:center;background:rgba(29,35,39,.55)}
.fl-mock-dialog .fl-dialog{display:block;position:static;margin:0;background:#fff}
@media (max-width:782px){.fl-card-body{grid-template-columns:minmax(0,1fr)}.fl-card-head{flex-wrap:wrap}.fl-sum{padding:14px}.fl-card-foot .button{flex:1 1 auto}}
@media (prefers-reduced-motion:no-preference){.fl-card{transition:border-color .2s}}
"""

TABS = [('attendance', ('الحضور', 'Attendance'), 8, 6, False, False), ('requests', ('الطلبات والموافقات', 'Requests & approvals'), 8, 5, False, False),
        ('schedules', ('الجداول', 'Schedules'), 5, 2, False, False), ('app', ('التطبيق', 'The app'), 6, 4, True, False),
        ('people', ('الناس والتواصل', 'People & messages'), 5, 4, True, False), ('reports', ('التقارير والذكاء', 'Reports & AI'), 3, 2, False, False)]
ON, TOTAL = 23, 33


def summary(back=True):
    return ('<div class="fl-sum"><div class="fl-sum-big"><span dir="ltr">%d / %d</span><small>%s</small></div><div class="fl-sum-bar"><i style="width:%d%%"></i></div>'
            '<div class="fl-attn"><a class="fl-chip is-err" href="#">%s %s</a><a class="fl-chip is-warn" href="#">%s %s</a>%s</div></div>') % (
        ON, TOTAL, esc(T('ميزة شغالة', 'features on')), round(100 * ON / TOTAL),
        icon('alert', 14, 2), esc(T('واتساب: الرقم مفصول', 'WhatsApp: the number is disconnected')),
        icon('clock', 14, 2), esc(T('وضع الأوف لاين واقف: محتاج تصحيح الحضور', 'Offline Mode stopped: needs Attendance Corrections')),
        ('<a class="fl-back" href="#">%s</a>' % esc(T('ارجع للشكل القديم', 'Back to the classic layout'))) if back else '')


def tabs(current, unsaved=()):
    return '<div class="fl-tabs" role="tablist">' + ''.join(
        '<a class="fl-tab" role="tab" aria-selected="%s" href="#">%s <span dir="ltr">%d/%d</span>%s%s</a>' % (
            'true' if k == current else 'false', esc(T(*l)), on, n, '<i class="fl-dot" title="%s"></i>' % esc(T('محتاج انتباه', 'Needs attention')) if attn else '',
            '<i class="fl-unsaved" title="%s"></i>' % esc(T('فيه تعديلات ما اتحفظتش', 'Changes not saved')) if k in unsaved else '')
        for k, l, n, on, attn, _ in TABS) + '</div>'


def tools():
    return '<div class="fl-tools"><label class="fl-search">%s<input type="search" placeholder="%s"></label></div>' % (
        icon('search', 18, 2), esc(T('دوّر على ميزة… (عربي أو English)', 'Find a feature… (English or Arabic)')))


def toggle(on):
    return '<span class="fl-switch"><span class="fl-toggle%s"></span>%s</span>' % (' is-on' if on else '', esc(T('شغالة', 'On') if on else T('مقفولة', 'Off')))


def card(title, desc, on, fields='', state='', extra='', readonly=False, buttons=None):
    st = {'dirty': ('is-dirty', icon('edit', 14, 2), T('فيه تعديلات ما اتحفظتش', 'Changes not saved')),
          'saved': ('is-saved', icon('check', 14, 2.2), T('اتحفظ ✓ ‎10:42', 'Saved ✓ 10:42')),
          'err': ('is-err', icon('alert', 14, 2), T('ما اتحفظش حاجة في القسم ده. صلّح الخانة اللي بالأحمر.', 'Nothing in this section was saved. Fix the field in red.')),
          'stale': ('is-err', icon('alert', 14, 2), T('ما اتحفظش.', 'Not saved.'))}.get(state)
    if readonly:
        foot = '<div class="fl-card-foot"><span class="fl-ro-note">%s %s</span></div>' % (icon('lock', 14, 2), esc(T('عرض فقط: بيغيّره مدير الموقع بس', 'View only: a site administrator changes this')))
    else:
        btns = buttons or [T('حفظ القسم ده', 'Save this section')]
        foot = '<div class="fl-card-foot"><span class="fl-state %s" role="status">%s%s</span>%s</div>' % (
            st[0] if st else '', st[1] if st else '', esc(st[2]) if st else esc(T('محفوظ', 'Saved')),
            ''.join('<button class="button%s" type="button">%s</button>' % (' button-primary' if state in ('dirty', 'err', 'stale') and i == 0 else '', esc(b)) for i, b in enumerate(btns)))
    body = ('<div class="fl-card-body">%s</div>' % fields) if fields else ''
    if readonly:
        body = '<fieldset class="fl-ro" disabled>%s</fieldset>' % body
    cls = {'dirty': ' is-dirty', 'err': ' is-err', 'stale': ' is-err'}.get(state, '')
    return '<form class="fl-card%s"><div class="fl-card-head"><div class="fl-grow"><h3>%s</h3><p>%s</p></div>%s</div>%s%s%s</form>' % (
        cls, esc(title), esc(desc), toggle(on), extra, body, foot)


def num(label, value, err=None):
    if err:
        return '<label>%s<input type="number" value="%s" aria-invalid="true"><span class="fl-field-err">%s</span></label>' % (esc(label), value, esc(err))
    return '<label>%s<input type="number" value="%s"></label>' % (esc(label), value)


def page(body):
    return admin_page(T('إعدادات الميزات', 'Feature Configuration'), '<div class="fl-wrap"><h1>%s</h1>%s</div>' % (esc(T('إعدادات الميزات', 'Feature Configuration')), body),
                      SUB, 'feat', css_files=('admin-features.css',), feature_css=CSS)


def attendance_tab():
    return (card(T('تصحيح الحضور', 'Attendance Corrections'), T('الموظف يطلب تصحيح يوم نسي فيه الحضور أو الانصراف، والمدير يوافق.', 'An employee asks to fix a day with a missing Sign In / Out; the manager approves.'), True,
                 num(T('أقصى طلبات في الشهر', 'Most requests a month'), 4) + '<label>%s<select><option>HR</option></select></label>' % esc(T('الطلب لأكتر من الحد يروح لـ', 'Above the limit goes to')), 'dirty')
            + card(T('محاولات الحضور المرفوضة', 'Refused Sign In Attempts'), T('كل محاولة اترفضت بتتحفظ كدليل للمدير.', 'Every refused attempt is kept as evidence for the manager.'), True,
                   num(T('تتحفظ كام يوم', 'Kept for (days)'), 60) + num(T('تنبيه المدير بعد كام محاولة في اليوم', 'Tell the manager after (refusals a day)'), 3), 'saved')
            + card(T('الانصراف المبكر', 'Early Leave'), T('الموظف يطلب يمشي بدري، والمدير يوافق.', 'An employee asks to leave early; the manager approves.'), True,
                   num(T('أقصى طلبات في الشهر', 'Most requests a month'), 0, T('لازم من 1 لـ 31.', 'Must be 1 to 31.')) + num(T('أقصى ساعات في المرة', 'Most hours each time'), 2), 'err')
            + card(T('التحقق بالوش', 'Face Verification for Sign In'), T('الحضور محتاج فحص وش من الكاميرا.', 'Sign In needs a camera face check.'), False))


def classic_offer():
    def make():
        offer = ('<div class="fl-offer"><p>%s</p><button class="button button-primary" type="button">%s</button></div>') % (
            esc(T('فيه شكل جديد للصفحة دي: تابات وبحث وزرار حفظ لكل قسم.', 'A new layout of this page is ready: tabs, search and a Save per section.')),
            esc(T('جرّب الشكل الجديد', 'Switch to it')))
        old = ('<div class="ews-card"><h2>%s</h2><p>%s</p></div><p class="description">%s</p>') % (
            esc(T('المهام', 'Tasks')), esc(T('… الصفحة القديمة زي ما هي بالظبط …', '… the classic page, exactly as today …')),
            esc(T('زرار "حفظ" واحد تحت لكل الإعدادات (زي النهارده).', 'One "Save" at the bottom for every setting (as today).')))
        return page(offer + old)
    return make


def tabs_page():
    def make():
        return page(summary() + tools() + tabs('attendance', unsaved=('attendance',)) + attendance_tab())
    return make


def confirm_offline():
    def make():
        dlg = ('<div class="fl-mock-dialog"><div class="fl-dialog" role="dialog" aria-modal="true"><h2>%s</h2><div class="fl-dialog-body"><p>%s</p><ul><li>%s</li><li>%s</li></ul><p>%s</p></div>'
               '<div class="fl-dialog-foot"><button class="button" type="button">%s</button><button class="button fl-danger" type="button">%s</button></div></div></div>') % (
            esc(T('تقفل تصحيح الحضور؟', 'Turn off Attendance Corrections?')),
            esc(T('وضع الأوف لاين شغال ومحتاج تصحيح الحضور، فهيتقفل معاه:', 'Offline mode is on and needs Attendance Corrections, so it goes off too:')),
            esc(T('3 انصرافات مستنية من موبايلات أوف لاين هتتحفظ كمحاولات حضور', '3 Sign Outs waiting from offline phones are kept as Sign In attempts')),
            esc(T('2 موبايل متسجلين هيبطّلوا يشتغلوا أوف لاين', '2 phones set up stop working offline')),
            esc(T('ما فيش حاجة هتتمسح، وتقدر تشغّلهم تاني.', 'Nothing is deleted; you can turn them on again.')),
            esc(T('إلغاء', 'Cancel')), esc(T('اقفلهم', 'Turn them off')))
        return page(summary() + tools() + tabs('attendance', unsaved=('attendance',)) + attendance_tab() + dlg)
    return make


def confirm_requests():
    def make():
        dlg = ('<div class="fl-mock-dialog"><div class="fl-dialog" role="dialog" aria-modal="true"><h2>%s</h2><div class="fl-dialog-body"><p>%s</p><ul><li>%s</li></ul></div>'
               '<div class="fl-dialog-foot"><button class="button" type="button">%s</button><button class="button fl-danger" type="button">%s</button></div></div></div>') % (
            esc(T('تقفل "موافقاتي"؟', 'Turn off My approvals?')),
            esc(T('طلبات تغيير الجدول لـ HR محتاجة "موافقاتي"، فهتتقفل معاها:', 'Schedule change requests to HR need My approvals, so they go off too:')),
            esc(T('4 طلبات مستنية هتتقفل، ومديرينهم هيوصلهم إشعار', '4 waiting requests are closed and their managers told')),
            esc(T('إلغاء', 'Cancel')), esc(T('اقفلهم', 'Turn them off')))
        body = card(T('موافقاتي وطلباتي', 'My approvals and My requests'), T('صفحة الموافقات للمديرين وطلباتي للموظفين.', 'The approvals page for managers and My requests for employees.'), False, '', 'dirty')
        return page(summary() + tools() + tabs('requests', unsaved=('requests',)) + body + dlg)
    return make


def stale():
    def make():
        extra = ('<div class="fl-stale">%s<p>%s</p><button class="button" type="button">%s</button></div>') % (
            icon('alert', 16, 2), esc(T('حد تاني غيّر القسم ده من ساعة ما فتحت الصفحة (هبة، 10:40). ما اتحفظش حاجة عشان ما تمسحش شغله.',
                                        'Someone else changed this section since you opened the page. Nothing was saved, so their change is not overwritten.')),
            esc(T('اعرض القيم المحفوظة', 'Load the saved values')))
        body = card(T('الحد الأدنى للمكتب', 'Office minimum'), T('كل موظف لازم ييجي المكتب عدد أيام في الأسبوع.', 'Each employee comes to the office a number of days a week.'), True,
                    num(T('أيام في الأسبوع', 'Days a week'), 3) + num(T('تذكير يوم', 'Reminder day'), 4), 'stale', extra)
        return page(summary() + tools() + tabs('schedules', unsaved=('schedules',)) + body)
    return make


def readonly():
    def make():
        body = (card(T('شاشة مفيش نت', 'Installed App: Offline Screen'), T('الشاشة اللي بتظهر لما النت يقطع.', 'The screen shown when the internet is down.'), True,
                     '<label>%s<input type="text" value="%s"></label>' % (esc(T('العنوان', 'Title')), esc(T('مفيش نت', 'No internet'))), 'saved')
                + card(T('وضع الأوف لاين', 'Installed App: Offline Mode'), T('التطبيق يشتغل أوف لاين ويبعت البصمات لما النت يرجع.', 'The app works offline and sends presses when back online.'), True,
                       num(T('أقصى تأخير (ساعات)', 'Longest delay (hours)'), 72) + num(T('أقصى بصمات مستنية', 'Most presses waiting'), 8), readonly=True)
                + '<p class="description">%s</p>' % esc(T('تقفل شاشة مفيش نت وهو شغال؟ الحفظ بيترفض: "وضع الأوف لاين شغال؛ مدير الموقع بس اللي يقدر يقفل ده."',
                                                           'Turning the Offline Screen off while it is on is refused: "offline mode is on; only a site administrator can turn this off".')))
        return page(summary(back=False) + tools() + tabs('app') + body)
    return make


def phone():
    def make():
        return page(summary() + tools() + tabs('attendance', unsaved=('attendance',)) + attendance_tab())
    return make


def write_css():
    d = os.path.join(Build.out, F)
    os.makedirs(d, exist_ok=True)
    for name in (CSS, CSS.replace('.css', '-rtl.css')):
        open(os.path.join(d, name), 'w').write(STYLE.strip() + '\n')


def build():
    write_css()
    for slug, make in (('classic-offer', classic_offer()), ('tabs', tabs_page()), ('confirm-offline', confirm_offline()), ('confirm-requests', confirm_requests()),
                       ('stale', stale()), ('readonly', readonly()), ('phone', phone())):
        write(F, slug, make)
    gallery(F, 'Feature Configuration 3.31.185 — the states', (
        '<p><b>Owner (2026-12-11):</b> layout C, tabs as the code, a switch off by default, a Save per section with no reload. '
        'These are the states layout C did not show: the offer on the classic page, unsaved / saved / a field in error, the confirmation inside the page, '
        'a card changed by someone else, a card that is view-only, and a phone.</p>'), [
        ('Turning it on', '', [('classic-offer', 'The classic page (unchanged) with a one-line offer at the top', 'desk')]),
        ('The tabs page', '', [('tabs', 'Attendance tab: a card not saved yet, one saved, one with a field in error (nothing in it saved); the tab shows a yellow dot for unsaved changes', 'desk')]),
        ('Confirmations (inside the page, no browser box)', '', [
            ('confirm-offline', 'Turning off Attendance Corrections while offline mode is on (admin)', 'desk'),
            ('confirm-requests', 'Turning off My approvals while change requests to HR are waiting', 'desk')]),
        ('Two people, permissions', '', [
            ('stale', 'Someone else saved this section since the page opened: nothing is overwritten', 'desk'),
            ('readonly', 'Someone with Settings permission but not a site administrator: Offline Mode is view-only', 'desk')]),
        ('Phone', '', [('phone', 'Phone: the tabs scroll sideways, the Save bar stays at the bottom of the card', 'phone')])])
