"""Ramadan working hours (owner, 2026-12-12; docs/tasks/ramadan-hours.md). Off by default.

The Feature Configuration card (off; on before Ramadan; during Ramadan), Schedule Configuration's Ramadan times per shift, the
employee's Sign In page with the "Ramadan hours" chip, the notification the day before, and the note on Auto Attendance.
ramadan.css is what the release ships for the new pieces (logical properties: the -rtl copy is the same file).
"""
import os, sys
sys.path.insert(0, os.path.dirname(os.path.abspath(__file__)))
from build import T, Lang, esc, icon, admin_page, app_page, write, gallery, Build

F = 'ramadan-hours'
CSS = 'ramadan.css'
APP_CSS = ['app-requests.css', 'app-time.css']
SUB = [('dash', ('لوحة التحكم', 'Dashboard')), ('emp', ('الموظفين', 'Employees')), ('sched', ('إعدادات الجداول', 'Schedule Configuration')),
       ('auto', ('الحضور التلقائي', 'Auto Attendance')), ('feat', ('إعدادات الميزات', 'Feature Configuration'))]

STYLE = """
.wfo-rm-period{display:flex;flex-wrap:wrap;align-items:center;gap:8px 14px;margin:14px 0 6px;padding:12px 14px;border-radius:10px;background:#f6f7fb;border:1px solid #e3e5ee}
.wfo-rm-period strong{font-size:15px}
.wfo-rm-tag{display:inline-flex;align-items:center;gap:6px;padding:3px 10px;border-radius:99px;font-size:12px;font-weight:600;background:#e9f0fb;color:#1d4f91}
.wfo-rm-tag.is-now{background:#e6f4ea;color:#1e6b3a}.wfo-rm-tag.is-warn{background:#fcf0d9;color:#7a4b00}
.wfo-rm-grid{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:12px 18px;margin:12px 0}
.wfo-rm-grid label{display:block;font-size:12px;font-weight:700;color:#344054}.wfo-rm-grid select{width:100%;margin-top:6px}
.wfo-rm-grid .description{display:block;margin-top:4px;font-size:12px;font-weight:400;color:#646970}
.wfo-rm-locked{display:flex;align-items:center;gap:6px;margin-top:8px;font-size:13px;color:#50575e}
.wfo-rm-people{margin:12px 0}.wfo-rm-people select[multiple]{width:100%;min-height:96px}
.wfo-rm-people .wfo-rm-dept{display:flex;flex-wrap:wrap;gap:8px;align-items:center;margin-top:8px}
.wfo-rm-shifts{width:100%;border-collapse:collapse;margin:10px 0}
.wfo-rm-shifts th,.wfo-rm-shifts td{padding:8px 10px;border-bottom:1px solid #f0f0f1;text-align:start;font-size:13px}
.wfo-rm-shifts .is-none{color:#8c8f94}
.wfo-rm-note{margin:8px 0 0;font-size:12px;color:#646970;line-height:1.6}
.wfo-rm-chip{display:inline-flex;align-items:center;gap:6px;margin-inline-start:8px;padding:2px 10px;border-radius:99px;font-size:12px;font-weight:700;background:#fff4d6;color:#7a4b00;vertical-align:middle}
.wfo-rm-cols th.is-rm,.wfo-rm-cols td.is-rm{background:#fffaf0}
@media (max-width:782px){.wfo-rm-grid{grid-template-columns:minmax(0,1fr)}}
"""


def switch(on):
    return '<label class="wfo-feature-status"><input type="checkbox" %s> %s</label>' % ('checked' if on else '', esc(T('مفعّلة', 'Enabled')))


def card(state):
    head = ('<div class="wfo-feature-head"><div><div class="wfo-feature-title">%s</div><div class="wfo-feature-desc">%s</div></div>%s</div>') % (
        esc(T('مواعيد رمضان', 'Ramadan working hours')),
        esc(T('في رمضان كل شيفت بيشتغل بمواعيد رمضان بتاعته. التأخير والانصراف المبكر بيتحسبوا منها، والشغل بعد معادها أوفرتايم لو فيه طلب متوافق عليه. قيمة الدقيقة في المرتب زي باقي السنة.',
              'In Ramadan each shift works its own Ramadan times. Lateness and early leave are measured from them; work after them is overtime when a request is approved. The pay minute value stays as the rest of the year.')),
        switch(state != 'off'))
    period = {
        'off': ('is-', T('رمضان 1448: الاثنين 8 فبراير – الاثنين 8 مارس 2027 · 29 يوم', 'Ramadan 1448: Mon 8 Feb – Mon 8 Mar 2027 · 29 days'), T('محسوبة (أم القرى)', 'calculated (Umm al-Qura)')),
        'before': ('is-warn', T('رمضان 1448: الاثنين 8 فبراير – الاثنين 8 مارس 2027 · 29 يوم', 'Ramadan 1448: Mon 8 Feb – Mon 8 Mar 2027 · 29 days'), T('يبدأ بعد 7 أيام: راجع التواريخ', 'Starts in 7 days: review the dates')),
        'during': ('is-now', T('رمضان 1448: الاثنين 8 فبراير – الاثنين 8 مارس 2027 · 29 يوم', 'Ramadan 1448: Mon 8 Feb – Mon 8 Mar 2027 · 29 days'), T('اليوم 12 من 29', 'Day 12 of 29')),
    }[state]
    body = '<div class="wfo-rm-period">%s<strong>%s</strong><span class="wfo-rm-tag %s">%s</span></div>' % (
        icon('calendar', 18, 2), esc(period[1]), period[0], esc(period[2]))
    if state == 'off':
        body += '<p class="wfo-rm-note">%s</p>' % esc(T('مقفولة: مفيش حاجة بتتغير. لما تشغّلها هتقدر تراجع التواريخ وتحدد المستثنين، وتحط مواعيد رمضان لكل شيفت في إعدادات الجداول.',
                                                        'Off: nothing changes. Once on, review the dates, choose who is excepted, and set each shift\'s Ramadan times in Schedule Configuration.'))
        return '<div class="wfo-feature-section">%s%s</div>' % (head, body)
    first_locked = state == 'during'
    opts = lambda days, sel: ''.join('<option%s>%s</option>' % (' selected' if d == sel else '', esc(d)) for d in days)
    firsts = [T('الأحد 7 فبراير', 'Sun 7 Feb'), T('الاثنين 8 فبراير', 'Mon 8 Feb'), T('الثلاثاء 9 فبراير', 'Tue 9 Feb')]
    lasts = [T('الأحد 7 مارس', 'Sun 7 Mar'), T('الاثنين 8 مارس', 'Mon 8 Mar'), T('الثلاثاء 9 مارس', 'Tue 9 Mar')]
    body += '<div class="wfo-rm-grid">'
    if first_locked:
        body += '<div><label>%s</label><div class="wfo-rm-locked">%s %s</div></div>' % (esc(T('أول يوم', 'First day')), icon('lock', 14, 2), esc(T('الاثنين 8 فبراير (بدأ، مينفعش يتغير)', 'Mon 8 Feb (started: it cannot change)')))
    else:
        body += '<label>%s<select>%s</select><span class="description">%s</span></label>' % (esc(T('أول يوم', 'First day')), opts(firsts, firsts[1]), esc(T('يوم قبل أو بعد المحسوب لو الرؤية اختلفت', 'A day either side of the calculation, if the sighting differs')))
    body += '<label>%s<select>%s</select><span class="description">%s</span></label>' % (esc(T('آخر يوم', 'Last day')), opts(lasts, lasts[1]), esc(T('رمضان 29 أو 30 يوم. التاني بيتحدد ليلة 29.', 'Ramadan is 29 or 30 days; which one is known on the evening of the 29th.')))
    body += '</div>'
    body += ('<div class="wfo-rm-people"><label><strong>%s</strong></label><select multiple><option selected>%s</option><option selected>%s</option><option>%s</option><option>%s</option></select>'
             '<div class="wfo-rm-dept"><select><option>%s</option></select><button type="button" class="button">%s</button><span class="description">%s</span></div></div>') % (
        esc(T('الكل بمواعيد رمضان، ما عدا:', 'Everyone has Ramadan hours, except:')),
        esc(T('جورج سمير', 'George Samir')), esc(T('مريم نبيل', 'Mariam Nabil')), esc(T('أحمد سعيد', 'Ahmed Saeed')), esc(T('سارة علي', 'Sara Ali')),
        esc(T('قسم الأمن', 'Security')), esc(T('ضيف ناس القسم', 'Add this department\'s people')),
        esc(T('التغيير بيبدأ من النهارده. المستثنين بيفضلوا للسنة الجاية لحد ما تشيلهم.', 'Changes count from today. People stay excepted next year until removed.')))
    body += ('<table class="wfo-rm-shifts"><thead><tr><th>%s</th><th>%s</th><th>%s</th></tr></thead><tbody>'
             '<tr><td>%s</td><td dir="ltr">9:00 – 17:00</td><td dir="ltr"><strong>9:00 – 15:00</strong></td></tr>'
             '<tr><td>%s</td><td dir="ltr">8:00 – 16:00</td><td dir="ltr"><strong>8:00 – 14:00</strong></td></tr>'
             '<tr><td>%s</td><td dir="ltr">22:00 – 06:00</td><td class="is-none">%s</td></tr></tbody></table>'
             '<p class="wfo-rm-note">%s <a href="#">%s</a></p>') % (
        esc(T('الشيفت', 'Shift')), esc(T('عادي', 'Normal')), esc(T('في رمضان', 'In Ramadan')),
        esc(T('الصباحي', 'Morning')), esc(T('المكتب', 'Office')), esc(T('الليلي', 'Night')), esc(T('زي العادي (مفيش مواعيد رمضان)', 'As normal (no Ramadan times)')),
        esc(T('مواعيد رمضان لكل شيفت بتتحط في', 'Each shift\'s Ramadan times are set in')), esc(T('إعدادات الجداول ← الشيفتات', 'Schedule Configuration → Shifts')))
    body += '<p class="wfo-rm-note">%s</p>' % esc(T('الموظفين بيوصلهم إشعار قبلها بيوم بمواعيدهم (وعلى الواتساب لو شغال)، ونفس الكلام قبل رجوع المواعيد العادية.',
                                                     'Employees are told the day before, with their own times (and on WhatsApp when it is on), and again the day before normal hours come back.'))
    return '<div class="wfo-feature-section">%s%s</div>' % (head, body)


def features(state):
    def make():
        body = '<div class="wrap"><h1>%s</h1><div class="wfo-features-shell" style="margin-top:18px">%s</div></div>' % (esc(T('إعدادات الميزات', 'Feature Configuration')), card(state))
        return admin_page(T('إعدادات الميزات', 'Feature Configuration'), body, SUB, 'feat', css_files=('admin-features.css',), feature_css=CSS)
    return make


def shifts():
    def make():
        rows = ''
        for name, s, e, rs, re_ in [(T('الصباحي', 'Morning'), '09:00', '17:00', '09:00', '15:00'), (T('المكتب', 'Office'), '08:00', '16:00', '08:00', '14:00'), (T('الليلي', 'Night'), '22:00', '06:00', '', '')]:
            rows += ('<tr><td><input type="text" value="%s"></td><td><input type="time" value="%s"></td><td><input type="time" value="%s"></td>'
                     '<td class="is-rm"><input type="time" value="%s"></td><td class="is-rm"><input type="time" value="%s"></td></tr>') % (esc(name), s, e, rs, re_)
        body = ('<div class="wrap"><h1>%s</h1><h2>%s</h2><p class="description">%s</p><table class="widefat wfo-rm-cols"><thead><tr><th>%s</th><th>%s</th><th>%s</th><th class="is-rm">%s</th><th class="is-rm">%s</th></tr></thead><tbody>%s</tbody></table>'
                '<p class="description">%s</p><p><button class="button button-primary">%s</button></p></div>') % (
            esc(T('إعدادات الجداول', 'Schedule Configuration')), esc(T('الشيفتات', 'Shifts')),
            esc(T('مواعيد رمضان شغالة: كل شيفت ليه مواعيد في رمضان (فاضي = زي العادي). التغيير بيبدأ من النهارده.', 'Ramadan hours are on: each shift has its Ramadan times (empty = as normal). Changes count from today.')),
            esc(T('الاسم', 'Name')), esc(T('البداية', 'Start')), esc(T('النهاية', 'End')), esc(T('بداية رمضان', 'Ramadan start')), esc(T('نهاية رمضان', 'Ramadan end')), rows,
            esc(T('العمودين دول بيظهروا بس وميزة مواعيد رمضان شغالة.', 'These two columns show only while Ramadan hours are on.')), esc(T('حفظ الشيفتات', 'Save shifts')))
        return admin_page(T('إعدادات الجداول', 'Schedule Configuration'), body, SUB, 'sched', feature_css=CSS)
    return make


def time_page():
    def make():
        chip = '<span class="wfo-rm-chip">%s%s</span>' % (icon('sun', 14, 2), esc(T('مواعيد رمضان', 'Ramadan hours')))
        body = ('<div class="ews-time-card wfo-clock"><section class="wfo-clock-hero is-out"><div class="wfo-clock-top"><span class="ews-time-date">%s</span>'
                '<span class="wfo-clock-shift"><span dir="ltr">9:00 AM – 3:00 PM</span>%s</span></div><div class="wfo-clock-face"><div class="wfo-clock-avatar"><span class="wfo-clock-photo wfo-clock-initials">%s</span></div>'
                '<div class="wfo-clock-who"><strong class="wfo-clock-name">%s</strong><span class="wfo-clock-meta">mona.adel</span></div>'
                '<div class="wfo-clock-time"><span>%s</span><strong dir="ltr">08:55 AM</strong></div></div>'
                '<div class="ews-time-actions"><button class="ews-time-btn in"><span>%s</span></button></div></section></div>') % (
            esc(T('الجمعة، 19 فبراير 2027', 'Friday, 19 February 2027')), chip, esc(T('مع', 'MA')), esc(T('منى عادل', 'Mona Adel')),
            esc(T('الآن', 'Now')), esc(T('تسجيل الحضور', 'Sign In')))
        return app_page(T('الحضور / الانصراف', 'Sign In / Out'), body, active='time', css_files=APP_CSS, feature_css=CSS)
    return make


def notice():
    def make():
        items = ''
        for t, m, when in [(T('مواعيد رمضان من بكرة', 'Ramadan hours from tomorrow'), T('من بكرة الاثنين 8 فبراير مواعيدك 9:00 – 15:00. رمضان كريم.', 'From tomorrow, Monday 8 February, your hours are 9:00 – 15:00. Ramadan Kareem.'), T('من ساعة', 'An hour ago')),
                           (T('المواعيد العادية راجعة', 'Normal hours are back'), T('من بعد العيد مواعيدك 9:00 – 17:00 زي الأول.', 'After Eid your hours are 9:00 – 17:00 again.'), T('9 مارس', '9 Mar'))]:
            items += '<li class="ews-notif"><div><strong>%s</strong><p>%s</p><small>%s</small></div></li>' % (esc(t), esc(m), esc(when))
        body = '<section class="ews-card"><h2>%s</h2><ul class="ews-notifs" style="list-style:none;margin:0;padding:0;display:grid;gap:12px">%s</ul></section>' % (esc(T('الإشعارات', 'Notifications')), items)
        return app_page(T('الإشعارات', 'Notifications'), body, active='notifications', css_files=APP_CSS, feature_css=CSS)
    return make


def auto_page():
    def make():
        body = ('<div class="wrap"><h1>%s</h1><div class="notice notice-warning inline"><p><strong>%s</strong> %s</p></div>'
                '<table class="widefat"><thead><tr><th>%s</th><th>%s</th><th>%s</th></tr></thead><tbody><tr><td>%s</td><td dir="ltr">09:00</td><td dir="ltr">17:00</td></tr></tbody></table></div>') % (
            esc(T('الحضور التلقائي', 'Auto Attendance')), esc(T('مواعيد رمضان شغالة:', 'Ramadan hours are on:')),
            esc(T('مواعيد القواعد دي ثابتة ومش بتتغير في رمضان. راجعها لو محتاج انصراف 3 بدل 5.', 'these rules have fixed times that do not change in Ramadan. Review them if Sign Out should be at 3 rather than 5.')),
            esc(T('القاعدة', 'Rule')), esc(T('حضور', 'Sign In')), esc(T('انصراف', 'Sign Out')), esc(T('فريق الأمن', 'Security team')))
        return admin_page(T('الحضور التلقائي', 'Auto Attendance'), body, SUB, 'auto', feature_css=CSS)
    return make


def write_css():
    d = os.path.join(Build.out, F)
    os.makedirs(d, exist_ok=True)
    for name in (CSS, CSS.replace('.css', '-rtl.css')):
        open(os.path.join(d, name), 'w').write(STYLE.strip() + '\n')


def build():
    write_css()
    for slug, make in (('card-off', features('off')), ('card-before', features('before')), ('card-during', features('during')),
                       ('shifts', shifts()), ('time', time_page()), ('notifications', notice()), ('auto', auto_page())):
        write(F, slug, make)
    gallery(F, 'Ramadan working hours', (
        '<p><b>Owner (2026-12-12):</b> each shift has its Ramadan times; dates from the Hijri calendar, a day either side; everyone with named '
        'exceptions; overtime as on any day; the pay minute value from the normal shift; employees told the day before. Off by default.</p>'), [
        ('Feature Configuration', '', [('card-off', 'Off: nothing changes (the next Ramadan shown)', 'desk'),
                                       ('card-before', 'On, 7 days before: review the dates, who is excepted, each shift\'s Ramadan times', 'desk'),
                                       ('card-during', 'During Ramadan: the first day can no longer move; the last day still can', 'desk')]),
        ('Schedule Configuration', '', [('shifts', 'Shifts: Ramadan start / end per shift (only while it is on)', 'desk')]),
        ('Employees', '', [('time', 'Sign In page: the day\'s times with "Ramadan hours"', 'phone'),
                           ('notifications', 'The notification the day before, and when normal hours come back', 'phone')]),
        ('Auto Attendance', '', [('auto', 'A note while Ramadan hours are on (the rules\' times stay as set)', 'desk')])])
