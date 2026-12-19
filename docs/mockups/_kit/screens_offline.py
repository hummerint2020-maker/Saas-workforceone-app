"""Offline mode: the installed app read offline + Sign In / Out offline (docs/tasks/offline-mode.md and the owner's answers §13).

Off by default, one switch (Features → Installed App). Needs the Offline screen and Attendance Corrections on (owner Q1). Saved pages:
Sign In, Dashboard, Schedule, My requests, Leave, My Profile, Notifications (Q9). A Sign In / Out pressed offline is kept on the phone,
sent when back online and accepted automatically when every check passes; otherwise it goes to the manager as a correction.

offline-mode.css is what the release would ship for the new components (logical properties, so its -rtl copy is identical).
"""
import os, sys
sys.path.insert(0, os.path.dirname(os.path.abspath(__file__)))
from build import T, Lang, esc, icon, admin_page, app_page, write, gallery, sheet, Build

F = 'offline-mode'
CSS = 'offline-mode.css'
APP_CSS = ['app-requests.css', 'app-time.css']
MGR = ('أحمد سمير', 'Ahmed Samir')
SUB = [('dash', ('لوحة التحكم', 'Dashboard')), ('emp', ('الموظفين', 'Employees')), ('att', ('تقرير الحضور', 'Sign In/Out Report')),
       ('hub', ('مركز الطلبات', 'Requests Hub')), ('feat', ('إعدادات الميزات', 'Feature Configuration'))]

STYLE = """
.wfo-om-bar{display:flex;align-items:center;gap:10px;padding:10px 14px;border-radius:14px;background:#F1F2F6;color:#3D4256;font-size:13px;margin-block-end:14px}
.wfo-om-bar b{color:#13235B}.wfo-om-bar.is-back{background:#E6F6EC;color:#1E6B3A}.wfo-om-bar .wfo-icon{flex:none}
.wfo-om-needs{display:inline-flex;align-items:center;gap:6px;font-size:12px;color:#7A7F92;margin-block-start:6px}
.wfo-om-off{opacity:.45;pointer-events:none;filter:grayscale(1)}
.wfo-om-chip{display:inline-flex;align-items:center;gap:6px;padding:6px 12px;border-radius:999px;background:#FFF4D6;color:#7A5200;font-size:12px;font-weight:600}
.wfo-om-list{list-style:none;margin:0;padding:0;display:grid;gap:10px}
.wfo-om-list li{display:flex;gap:12px;align-items:flex-start;padding:12px 14px;border-radius:16px;background:#fff;border:1px solid #E8E9F0}
.wfo-om-list li b{display:block;color:#13235B}.wfo-om-list li small{color:#6B7085}
.wfo-om-toast{display:flex;gap:10px;align-items:flex-start;padding:12px 14px;border-radius:16px;font-size:13px;line-height:1.6;border:1px solid}
.wfo-om-toast.is-ok{background:#E9F7EE;border-color:#BFE6CC;color:#1E6B3A}.wfo-om-toast.is-mgr{background:#FFF7E6;border-color:#F4D9A0;color:#7A5200}
.wfo-om-toast.is-no{background:#FDECEC;border-color:#F3C2C2;color:#8A1F1F}.wfo-om-toast b{display:block}
.wfo-om-stack{display:grid;gap:10px;margin-block-start:14px}
.wfo-om-dialog{position:fixed;inset:0;background:rgba(19,35,91,.35);display:flex;align-items:center;justify-content:center;padding:20px;z-index:50}
.wfo-om-dialog-card{background:#fff;border-radius:20px;padding:22px;max-width:360px;width:100%;box-shadow:0 20px 50px rgba(19,35,91,.25)}
.wfo-om-dialog-card h3{margin:0 0 8px;color:#13235B}.wfo-om-dialog-card p{margin:0 0 16px;color:#4A4F63;line-height:1.7}
.wfo-om-actions{display:flex;gap:10px;justify-content:flex-end}
.wfo-om-btn{border:0;border-radius:12px;padding:10px 16px;font:inherit;font-weight:600;cursor:pointer}
.wfo-om-btn.is-pri{background:#5B3FD9;color:#fff}.wfo-om-btn.is-soft{background:#F1F2F6;color:#3D4256}.wfo-om-btn.is-danger{background:#FDECEC;color:#B42318}
.wfo-om-card{background:#fff;border-radius:20px;padding:18px;border:1px solid #E8E9F0;margin-block-start:14px}
.wfo-om-card h2{font-size:16px;margin:0 0 4px;color:#13235B}.wfo-om-card p{margin:0;color:#5A5F73;font-size:13px;line-height:1.7}
.wfo-om-kv{display:grid;grid-template-columns:auto 1fr;gap:6px 14px;margin:12px 0;font-size:13px}.wfo-om-kv dt{color:#7A7F92}.wfo-om-kv dd{margin:0;color:#13235B;font-weight:600}
.wfo-om-badge{display:inline-flex;align-items:center;gap:4px;padding:2px 8px;border-radius:999px;background:#EEF0FF;color:#3B2FA0;font-size:11px;font-weight:700;vertical-align:middle}
.wfo-om-checks{list-style:none;margin:8px 0 0;padding:0;display:grid;gap:6px;font-size:13px}
.wfo-om-checks li{display:flex;gap:8px;align-items:center}.wfo-om-checks .is-ok{color:#1E6B3A}.wfo-om-checks .is-bad{color:#B42318}
.wfo-om-admin{max-width:820px}.wfo-om-admin .wfo-om-grid{display:flex;flex-wrap:wrap;gap:16px;margin:10px 0}
.wfo-om-admin .wfo-om-grid label{display:flex;flex-direction:column;gap:4px;font-weight:600}
.wfo-om-admin .wfo-om-risk{background:#FFF8E5;border-inline-start:4px solid #DBA617;padding:10px 12px;margin:10px 0}
.wfo-om-admin .notice-error{margin:10px 0}
"""


def write_css():
    d = os.path.join(Build.out, F)
    os.makedirs(d, exist_ok=True)
    for name in (CSS, CSS.replace('.css', '-rtl.css')):
        open(os.path.join(d, name), 'w').write(STYLE.strip() + '\n')


# ---------------------------------------------------------------- Feature Configuration

def features(state):
    """state: on | error (switched on while Attendance Corrections is off)"""
    def make():
        err = ''
        if state == 'error':
            err = '<div class="notice notice-error"><p>%s</p></div>' % esc(T(
                'وضع الأوف لاين محتاج "شاشة مفيش نت" و"تصحيح الحضور" يبقوا شغالين الأول. شغّل تصحيح الحضور وجرّب تاني.',
                'Offline mode needs the Offline screen and Attendance Corrections on first. Turn on Attendance Corrections and try again.'))
        chk = ' checked'
        block = ('<h2>%s</h2>%s<table class="form-table"><tr><th scope="row">%s</th><td><div class="wfo-om-admin">'
                 '<label><input type="checkbox"%s> <b>%s</b></label>'
                 '<p class="description">%s</p>'
                 '<div class="wfo-om-grid"><label>%s<input type="number" class="small-text" value="12" min="1" max="72"></label>'
                 '<label>%s<input type="number" class="small-text" value="8" min="0" max="31"></label></div>'
                 '<ul style="list-style:disc;padding-inline-start:20px">%s</ul>'
                 '<div class="wfo-om-risk">%s</div>'
                 '<p class="description">%s</p></div></td></tr></table>') % (
            esc(T('التطبيق المتثبت', 'Installed App')), err, esc(T('وضع الأوف لاين', 'Offline mode')), chk,
            esc(T('التطبيق يشتغل أوف لاين: يفتح الصفحات المحفوظة، ويسجّل الحضور والانصراف ويبعتهم لما النت يرجع',
                  'The app works offline: it opens saved pages, and keeps Sign In / Out to send them when back online')),
            esc(T('مقفول افتراضيًا. محتاج "شاشة مفيش نت" و"تصحيح الحضور" يبقوا شغالين.', 'Off by default. Needs the Offline screen and Attendance Corrections on.')),
            esc(T('أقصى تأخير للقبول التلقائي (ساعات)', 'Longest delay for automatic acceptance (hours)')),
            esc(T('قبول تلقائي لكل موظف في الشهر', 'Automatic acceptances per employee a month')),
            ''.join('<li>%s</li>' % esc(x) for x in [
                T('الصفحات المحفوظة: الرئيسية، الحضور، الجدول، طلباتي، الإجازات، ملفي، الإشعارات. مفيش صفحات فلوس أو أدمن.',
                  'Saved pages: Dashboard, Sign In, Schedule, My requests, Leave, My Profile, Notifications. No pay or admin pages.'),
                T('الضغطة أوف لاين بتتقبل تلقائي لو: الوقت متأكد منه، والموقع جوه المكان (للحضور)، وفحص الوش ناجح، ووصلت خلال المدة، وخلال ساعتين من آخر اتصال، والموظف تحت حد الشهر.',
                  'An offline press is accepted automatically when: its time is proven, the location is inside the place (Sign In), the face check passes, it arrives within the delay, within 2 hours of the last connection, and the employee is under the monthly limit.'),
                T('غير كده بتروح للمدير كطلب تصحيح عليه علامة "أوف لاين" ومعاه الأدلة.', 'Otherwise it goes to the manager as a correction marked "Offline", with the evidence.'),
                T('كل تسجيل أوف لاين مكتوب عليه "أوف لاين" في التقارير والـ CSV.', 'Every offline record is marked "Offline" in reports and the CSV.'),
                T('موبايل واحد لكل موظف: لو سجّل من موبايل جديد، القديم بيتلغي.', 'One phone per employee: a new phone replaces the old one.')]),
            esc(T('الموبايل اللي حد عدّل فيه بقصد ممكن يختار وقت الضغطة بين آخر اتصال ووصولها. الحدود دي والعلامة في التقارير بيخلوا ده ظاهر للمدير.',
                  'A deliberately modified phone can choose the press time between its last connection and its arrival. These limits and the mark in reports keep it visible to managers.')),
            esc(T('الكشك والـ QR محتاجين نت (مش في النسخة دي).', 'Kiosk and QR still need internet (not in this release).')))
        body = '<h1>%s</h1><div class="mock-ghost" style="opacity:.55;margin:10px 0">%s</div>%s' % (
            esc(T('إعدادات الميزات', 'Feature Configuration')), esc(T('… باقي الكروت زي ما هي، وشاشة "مفيش نت" شغالة', '… the other cards as today; the Offline screen is on')), block)
        return admin_page(T('إعدادات الميزات', 'Feature Configuration'), body, SUB, 'feat', feature_css=CSS)
    return make


# ---------------------------------------------------------------- employee: a saved page offline

def bar(back=False):
    if back:
        return '<div class="wfo-om-bar is-back">%s<span><b>%s</b> %s</span></div>' % (icon('check', 18, 2.2), esc(T('رجع النت', 'Back online')), esc(T('· بنحدّث الصفحة…', '· updating the page…')))
    return '<div class="wfo-om-bar">%s<span><b>%s</b> · %s</span></div>' % (
        icon('alert', 18, 2), esc(T('أوف لاين', 'Offline')), esc(T('آخر تحديث: الثلاثاء 9 ديسمبر، 2:32 م', 'last updated Tue 9 Dec, 2:32 PM')))


def saved_schedule():
    def make():
        days = [(T('الأربعاء 10', 'Wed 10'), T('مكتب · 9:00 – 17:00', 'Office · 9:00 – 17:00')), (T('الخميس 11', 'Thu 11'), T('من البيت', 'Work from home')),
                (T('الجمعة 12', 'Fri 12'), T('إجازة أسبوعية', 'Weekend')), (T('السبت 13', 'Sat 13'), T('مكتب · 9:00 – 17:00', 'Office · 9:00 – 17:00'))]
        lis = ''.join('<li>%s<div><b>%s</b><small>%s</small></div></li>' % (icon('calendar', 20, 2), esc(d), esc(s)) for d, s in days)
        btn = ('<div class="wfo-om-off" style="margin-block-start:14px"><button class="wfo-om-btn is-pri" type="button">%s</button></div>'
               '<span class="wfo-om-needs">%s%s</span>') % (esc(T('اطلب تبديل وردية', 'Ask for a shift swap')), icon('alert', 14, 2), esc(T('محتاج نت', 'Needs internet')))
        body = bar() + '<ul class="wfo-om-list">%s</ul>%s' % (lis, btn)
        return app_page(T('الجدول', 'Schedule'), body, active='schedule', css_files=APP_CSS, feature_css=CSS)
    return make


# ---------------------------------------------------------------- employee: Sign In offline

def time_card(state):
    btn = T('تسجيل الحضور', 'Sign In')
    chip = ''
    if state == 'saved':
        chip = '<span class="wfo-om-chip">%s%s</span>' % (icon('clock', 14, 2), esc(T('1 مستني يتبعت', '1 waiting to send')))
    return ('<div class="ews-time-card wfo-clock"><section class="wfo-clock-hero is-out"><div class="wfo-clock-top"><span class="ews-time-date">%s</span>'
            '<span class="wfo-clock-shift" dir="ltr">9:00 AM – 5:00 PM</span></div><div class="wfo-clock-face"><div class="wfo-clock-avatar"><span class="wfo-clock-photo wfo-clock-initials">%s</span></div>'
            '<div class="wfo-clock-who"><strong class="wfo-clock-name">%s</strong><span class="wfo-clock-meta">mona.adel</span>%s</div>'
            '<div class="wfo-clock-time"><span>%s</span><strong dir="ltr">08:55 AM</strong></div></div>'
            '<div class="ews-time-actions"><button class="ews-time-btn in"><span>%s</span></button></div></section></div>') % (
                esc(T('الأربعاء، 10 ديسمبر 2026', 'Wednesday, 10 December 2026')), esc(T('مع', 'MA')), esc(T('منى عادل', 'Mona Adel')), chip,
                esc(T('الآن', 'Now')), esc(btn))


def time_saved():
    def make():
        body = bar() + time_card('saved')
        sh = sheet(T('اتحفظ على الموبايل', 'Saved on this phone'), (
            '<dl class="wfo-om-kv" style="margin:0 0 10px"><dt>%s</dt><dd>%s</dd><dt>%s</dt><dd>%s</dd><dt>%s</dt><dd>%s</dd></dl>'
            '<p style="margin:0;color:#5A5F73;line-height:1.7">%s</p>') % (
                esc(T('الحضور', 'Sign In')), '08:55', esc(T('الموقع', 'Location')), esc(T('مكتب المعادي · دقة 18 م', 'Maadi office · 18 m accuracy')),
                esc(T('فحص الوش', 'Face check')), esc(T('اتعمل على الموبايل · هيتأكد لما يتبعت', 'Done on the phone · confirmed when sent')),
                esc(T('هيتبعت أول ما النت يرجع. لسه ما اتسجلش. على الآيفون: افتح التطبيق لما النت يرجع.',
                      'It will be sent when you are back online. It is not recorded yet. On iPhone: open the app when you are back online.'))),
            T('تمام', 'OK'), icon_name='check')
        return app_page(T('الحضور / الانصراف', 'Sign In / Out'), body + sh, active='time', css_files=APP_CSS, feature_css=CSS)
    return make


def time_back():
    def make():
        toasts = [('is-ok', icon('check', 18, 2.2), T('اتسجل حضورك الساعة 08:55 (أوف لاين)', 'Your Sign In at 08:55 was recorded (offline)'), T('كل الفحوص سليمة.', 'Every check passed.')),
                  ('is-mgr', icon('clock', 18, 2), T('حضورك الساعة 08:55 راح لمديرك يوافق عليه', 'Your Sign In at 08:55 was sent to your manager'),
                   T('السبب: دقة الموقع 240 م (الحد 100 م). هتلاقيه في طلباتي.', 'Reason: location accuracy 240 m (limit 100 m). It is in My requests.')),
                  ('is-no', icon('close', 18, 2.2), T('ما اتسجلش: يوم 6 ديسمبر مش يوم شغل ليك', 'Not recorded: 6 Dec is not a working day for you'),
                   T('نفس القاعدة اللي أون لاين.', 'The same rule as online.'))]
        st = ''.join('<div class="wfo-om-toast %s">%s<div><b>%s</b>%s</div></div>' % (c, i, esc(a), esc(b)) for c, i, a, b in toasts)
        note = '<p style="color:#7A7F92;font-size:12px;margin:10px 0 0">%s</p>' % esc(T('(تلات نتايج ممكنة، بتظهر واحدة لكل ضغطة.)', '(Three possible results; one shows for each press.)'))
        body = bar(back=True) + time_card('') + '<div class="wfo-om-stack">%s</div>%s' % (st, note)
        return app_page(T('الحضور / الانصراف', 'Sign In / Out'), body, active='time', css_files=APP_CSS, feature_css=CSS)
    return make


def logout_guard():
    def make():
        body = bar() + time_card('saved') + ('<div class="wfo-om-dialog"><div class="wfo-om-dialog-card"><h3>%s</h3><p>%s</p><div class="wfo-om-actions">'
                                             '<button class="wfo-om-btn is-danger" type="button">%s</button><button class="wfo-om-btn is-pri" type="button">%s</button></div></div></div>') % (
            esc(T('حضور لسه ما اتبعتش', 'A Sign In not sent yet')),
            esc(T('حضورك الساعة 08:55 لسه على الموبايل. لو خرجت دلوقتي هيضيع.', 'Your Sign In at 08:55 is still on this phone. If you log out now it is lost.')),
            esc(T('اخرج برضه', 'Log out anyway')), esc(T('خليني', 'Stay')))
        return app_page(T('الحضور / الانصراف', 'Sign In / Out'), body, active='time', css_files=APP_CSS, feature_css=CSS)
    return make


def profile_device():
    def make():
        card = ('<section class="wfo-om-card"><h2>%s</h2><p>%s</p><dl class="wfo-om-kv"><dt>%s</dt><dd>%s</dd><dt>%s</dt><dd>%s</dd><dt>%s</dt><dd>%s</dd></dl>'
                '<label style="display:flex;gap:8px;align-items:flex-start;font-size:13px"><input type="checkbox"> <span><b>%s</b><br><small style="color:#7A7F92">%s</small></span></label></section>') % (
            esc(T('الموبايل ده', 'This phone')), esc(T('ده الموبايل اللي بتسجّل منه أوف لاين.', 'This is the phone you sign in from offline.')),
            esc(T('الجهاز', 'Device')), esc(T('Chrome على Android · من 3 ديسمبر', 'Chrome on Android · since 3 Dec')),
            esc(T('صفحات محفوظة', 'Saved pages')), esc(T('7 · حوالي 1.4 MB', '7 · about 1.4 MB')),
            esc(T('التخزين', 'Storage')), esc(T('محمي من المسح', 'Protected from clearing')),
            esc(T('ما تحفظش صفحاتي على الموبايل ده', "Don't keep my pages on this phone")),
            esc(T('لو الموبايل مشترك. الحضور أوف لاين بيفضل شغال.', 'If the phone is shared. Offline Sign In keeps working.')))
        return app_page(T('ملفي', 'My Profile'), card, active='profile', css_files=APP_CSS, feature_css=CSS)
    return make


# ---------------------------------------------------------------- manager

def manager():
    def make():
        checks = [('is-ok', 'check', T('الوقت متأكد منه (نفس فتحة التطبيق، الساعة مظبوطة)', 'Time proven (same app session, clock consistent)')),
                  ('is-bad', 'close', T('دقة الموقع 240 م (الحد 100 م)', 'Location accuracy 240 m (limit 100 m)')),
                  ('is-ok', 'check', T('فحص الوش: متطابق', 'Face check: matched')),
                  ('is-ok', 'check', T('وصل بعد ساعة و17 دقيقة (الحد 12 ساعة)', 'Arrived after 1 h 17 min (limit 12 h)')),
                  ('is-ok', 'check', T('خلال ساعتين من آخر اتصال', 'Within 2 hours of the last connection'))]
        lis = ''.join('<li class="%s">%s%s</li>' % (c, icon(i, 16, 2.2), esc(t)) for c, i, t in checks)
        card = ('<section class="wfo-om-card"><h2>%s <span class="wfo-om-badge">%s%s</span></h2><p>%s</p>'
                '<p style="margin-block-start:10px;color:#13235B"><b>%s</b> %s</p>'
                '<dl class="wfo-om-kv"><dt>%s</dt><dd>08:55</dd><dt>%s</dt><dd>10:12</dd><dt>%s</dt><dd>%s</dd><dt>%s</dt><dd>%s</dd></dl>'
                '<ul class="wfo-om-checks">%s</ul>'
                '<div class="wfo-om-actions" style="margin-block-start:14px"><button class="wfo-om-btn is-danger" type="button">%s</button><button class="wfo-om-btn is-pri" type="button">%s</button></div></section>') % (
            esc(T('منى عادل', 'Mona Adel')), icon('clock', 12, 2.2), esc(T('أوف لاين', 'Offline')),
            esc(T('الأربعاء 10 ديسمبر · نسيت الحضور (أوف لاين) · منذ 5 دقايق', 'Wed 10 Dec · Sign In (offline) · 5 min ago')),
            esc(T('حضور أوف لاين للمراجعة:', 'Offline Sign In to review:')), esc(T('ما اتقبلش تلقائي لأن دقة الموقع ضعيفة.', 'not accepted automatically because the location was not precise.')),
            esc(T('وقت الضغطة', 'Pressed at')), esc(T('وصل للسيرفر', 'Reached the server')),
            esc(T('الموقع', 'Location')), esc(T('مكتب المعادي · 85 م من المركز', 'Maadi office · 85 m from the center')),
            esc(T('الجهاز', 'Device')), esc(T('Chrome على Android (المسجّل)', 'Chrome on Android (registered)')),
            lis, esc(T('رفض', 'Reject')), esc(T('موافقة', 'Approve')))
        rail = [('dashboard', 'home', ('الرئيسية', 'Dashboard')), ('time', 'clock', ('الحضور / الانصراف', 'Sign In / Out')), ('corrections', 'history', ('التصحيحات', 'Corrections')),
                ('attendance', 'attendance', ('الحضور', 'Attendance')), ('reports', 'reports', ('التقارير', 'Reports'))]
        return app_page(T('التصحيحات', 'Corrections'), card, active='corrections', css_files=APP_CSS, feature_css=CSS, who=MGR, rail=rail)
    return make


def report():
    def make():
        rows = [(T('منى عادل', 'Mona Adel'), '10 Dec', '08:55', '17:20', T('أوف لاين', 'Offline'), True),
                (T('كريم يوسف', 'Karim Youssef'), '10 Dec', '09:02', '17:05', T('التطبيق', 'App'), False),
                (T('سارة علي', 'Sara Ali'), '10 Dec', '08:47', '—', T('QR', 'QR'), False)]
        trs = ''.join('<tr><td>%s</td><td>%s</td><td dir="ltr">%s</td><td dir="ltr">%s</td><td>%s</td></tr>' % (
            esc(n), d, a, b, ('<span class="wfo-om-badge">%s</span> <a href="#">%s</a>' % (esc(s), esc(T('التفاصيل', 'Details')))) if off else esc(s)) for n, d, a, b, s, off in rows)
        body = ('<h1>%s</h1><table class="widefat striped"><thead><tr><th>%s</th><th>%s</th><th>%s</th><th>%s</th><th>%s</th></tr></thead><tbody>%s</tbody></table>'
                '<p class="description" style="margin-top:10px">%s</p>') % (
            esc(T('تقرير الحضور', 'Sign In/Out Report')), esc(T('الموظف', 'Employee')), esc(T('اليوم', 'Day')), esc(T('الحضور', 'Sign In')),
            esc(T('الانصراف', 'Sign Out')), esc(T('المصدر', 'Source')), trs,
            esc(T('"التفاصيل" بيعرض: وقت الضغطة، وقت الوصول، كل فحص، والموقع على الخريطة. والـ CSV فيه عمود المصدر.',
                  '"Details" shows the press time, the arrival time, each check and the map point. The CSV has the Source column.')))
        return admin_page(T('تقرير الحضور', 'Sign In/Out Report'), body, SUB, 'att', feature_css=CSS)
    return make


# ---------------------------------------------------------------- the offline mark: three looks for the owner (2026-12-10, "the grey strip looks bad")

LOOK_CSS = (
    '.om-a{display:inline-flex;align-items:center;gap:7px;margin-block-start:8px;padding:5px 11px;border-radius:999px;background:rgba(255,255,255,.14);'
    'color:#fff;font-size:12px;font-weight:600;line-height:1.3}.om-a i{width:8px;height:8px;border-radius:50%;background:#F5B544;box-shadow:0 0 0 3px rgba(245,181,68,.25)}'
    '.om-a span{opacity:.8;font-weight:500}'
    '.wfo-header{position:relative;z-index:1}.om-b{display:flex;align-items:center;justify-content:center;gap:8px;margin:-28px 22px 14px;padding:36px 14px 10px;border-radius:0 0 18px 18px;'
    'background:#FFF4D6;color:#7A5200;font-size:13px;position:relative;z-index:0}.om-b b{color:#5C3D00}'
    '.om-c{position:fixed;inset-inline:0;bottom:calc(96px + env(safe-area-inset-bottom,0px));margin:auto;width:max-content;max-width:calc(100% - 32px);display:flex;align-items:center;gap:8px;'
    'padding:9px 14px;border-radius:999px;background:rgba(19,35,91,.94);color:#fff;font-size:13px;box-shadow:0 10px 24px rgba(19,35,91,.28);z-index:40}'
    '.om-c span{opacity:.75}')


def look(kind):
    def make():
        when = T('آخر تحديث 8:23 م', 'updated 8:23 PM')
        off = T('أوف لاين', 'Offline')
        page = app_page(T('الحضور / الانصراف', 'Sign In / Out'), '<style>%s</style>' % LOOK_CSS + time_card(''), active='time', css_files=APP_CSS, feature_css=CSS)
        if kind == 'a':
            return page.replace('</h1>', '</h1><span class="om-a"><i></i>%s <span>· %s</span></span>' % (esc(off), esc(when)), 1)
        if kind == 'b':
            return page.replace('</header>', '</header><div class="om-b">%s<span><b>%s</b> · %s</span></div>' % (icon('alert', 16, 2), esc(off), esc(when)), 1)
        return page.replace('<nav class="wfo-tabbar">', '<div class="om-c">%s<b>%s</b><span>· %s</span></div><nav class="wfo-tabbar">' % (icon('alert', 16, 2), esc(off), esc(when)), 1)
    return make


def build():
    write_css()
    write(F, 'features', features('on'))
    write(F, 'features-error', features('error'))
    write(F, 'saved-schedule', saved_schedule())
    write(F, 'time-saved', time_saved())
    write(F, 'time-back', time_back())
    write(F, 'logout-guard', logout_guard())
    write(F, 'profile-device', profile_device())
    write(F, 'manager', manager())
    write(F, 'report', report())
    for k in 'abc':
        write(F, 'look-' + k, look(k))
    gallery(F, 'Offline mode — mockups', (
        '<p><b>Owner request (2026-12-10):</b> the installed app works offline. Read saved pages offline, and Sign In / Out offline sent when back online. '
        'Off by default; one switch; needs the Offline screen and Attendance Corrections. Automatic when every check passes; otherwise the manager decides.</p>'
        '<p>Design: <code>docs/tasks/offline-mode.md</code> and the owner\'s answers §13.</p>'), [
        ('Settings', '', [('features', 'Feature Configuration: offline mode on', 'desk'), ('features-error', 'Switched on while Attendance Corrections is off', 'desk')]),
        ('Employee', '', [('saved-schedule', 'A saved page offline (Schedule): "last updated", "Needs internet"', 'phone'),
                          ('time-saved', 'Sign In offline: saved on this phone, 1 waiting to send', 'phone'),
                          ('time-back', 'Back online: recorded, sent to the manager, or not recorded', 'phone'),
                          ('logout-guard', 'Logging out with a Sign In not sent', 'phone'),
                          ('profile-device', 'My Profile: this phone, "don\'t keep my pages"', 'phone')]),
        ('Manager and reports', '', [('manager', 'An offline Sign In to review, with every check', 'phone'),
                                     ('report', 'Sign In/Out Report: the Offline source and its details', 'desk')]),
        ('The offline mark (owner: choose one)', '', [('look-a', 'A: a small pill in the header', 'phone'), ('look-b', 'B: an amber strip under the header', 'phone'),
                                                      ('look-c', 'C: a floating chip above the menu (chosen by the owner)', 'phone')])])
