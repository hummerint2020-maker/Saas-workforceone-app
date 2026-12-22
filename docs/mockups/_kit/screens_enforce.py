"""Licensing, phase 5: the site applies the mode HQ sends (docs/tasks/licensing-enforce.md §8 mockups).

Four modes: full (as today), limited (sign in/out, breaks, viewing and exports keep working; changes and new requests pause),
blocked (a full-screen notice; admins keep the Subscription page and the exports) and setup (a new company being prepared).
Everything here exists only while WFO_HQ_URL and WFO_HQ_ENFORCE are set in wp-config.php.
"""
from build import T, esc, icon, admin_page, app_page, page_doc, css, write, gallery, Build
import build as _build
import screens_subscription as sub

_build.ICONS.setdefault('lock', '<rect x="5" y="11" width="14" height="10" rx="2"/><path d="M8 11V8a4 4 0 0 1 8 0v3"/>')
_build.ICONS.setdefault('pause', '<circle cx="12" cy="12" r="9"/><path d="M10 9v6M14 9v6"/>')
_build.ICONS.setdefault('download', '<path d="M12 4v11M7 10l5 5 5-5"/><path d="M5 20h14"/>')
_build.ICONS.setdefault('tools', '<path d="M14.7 6.3a4 4 0 0 0-5.4 5.4L3 18l3 3 6.3-6.3a4 4 0 0 0 5.4-5.4l-2.6 2.6-2.4-.6-.6-2.4z"/>')

F = 'subscription-enforce'
CSS = 'enforce.css'
EMP_SUB = [('dash', ('لوحة التحكم', 'Dashboard')), ('emp', ('الموظفين', 'Employees')), ('feat', ('إعدادات الميزات', 'Feature Configuration')),
           ('overview', ('نظرة عامة على الإعدادات', 'Settings Overview')), ('sub', ('الاشتراك', 'Subscription'))]


def bar(tone, text, link=None, ic='alert'):
    """The notice bar: one line, never dismissible, on plugin pages (wp-admin) and above the app content."""
    a = (' <a href="#">%s</a>' % esc(link)) if link else ''
    return '<div class="wfo-subbar is-%s" role="status">%s<p>%s%s</p></div>' % (tone, icon(ic, 18, 2), esc(text), a)


def refused_line(blocked=False):
    return '<div class="notice notice-warning wfo-subrefused"><p>%s%s</p></div>' % (icon('pause', 16, 2), esc(
        T('الإجراء ده متوقف دلوقتي لأن الاشتراك في التشغيل المحدود.', 'This action is paused while the subscription is in limited mode.') if not blocked else
        T('الإجراء ده متوقف لأن الاشتراك موقوف.', 'This action is paused while the subscription is suspended.')))


# ---------------------------------------------------------------- wp-admin

def employees_table():
    rows = [(T('منى عادل', 'Mona Adel'), T('محاسبة', 'Accounting')), (T('عمر خالد', 'Omar Khaled'), T('المبيعات', 'Sales')), (T('سارة حسن', 'Sara Hassan'), T('الموارد البشرية', 'HR'))]
    trs = ''.join('<tr><td><b>%s</b></td><td>%s</td><td>%s</td></tr>' % (esc(n), esc(d), esc(T('نشط', 'Active'))) for n, d in rows)
    return ('<h1 class="wp-heading-inline">%s</h1> <a href="#" class="page-title-action">%s</a><hr class="wp-header-end">'
            '<table class="widefat striped"><thead><tr><th>%s</th><th>%s</th><th>%s</th></tr></thead><tbody>%s</tbody></table>') % (
        esc(T('الموظفين', 'Employees')), esc(T('إضافة موظف', 'Add employee')), esc(T('الاسم', 'Name')), esc(T('القسم', 'Department')), esc(T('الحالة', 'Status')), trs)


def admin_limited():
    body = bar('warn', T('تشغيل محدود: الاشتراك مش مدفوع. الحضور والانصراف والبريكات والتصدير شغالين، والتعديلات متوقفة لحد الدفع. الموقع هيتوقف يوم الخميس 21 يناير 2027.',
                         'Limited mode: the subscription is not paid. Sign in/out, breaks and exports keep working; changes are paused until payment. The site will be suspended on Thu 21 Jan 2027.'),
               T('الاشتراك', 'Subscription'), 'pause')
    body += refused_line() + employees_table()
    return admin_page(T('الموظفين', 'Employees'), body, EMP_SUB, 'emp', feature_css=CSS)


def admin_due():
    body = bar('info', T('الدفعة متأخرة. التشغيل المحدود هيبدأ يوم الخميس 31 ديسمبر 2026 (بعد 5 أيام).', 'Payment is overdue. Limited mode starts on Thu 31 Dec 2026 (in 5 days).'),
               T('الاشتراك', 'Subscription'), 'info')
    body += bar('warn', T('عندك 27 موظف نشط، والباقة بتسمح بـ 25. الموظفين الحاليين شغالين عادي، والإضافة متوقفة.',
                          '27 active employees; your plan allows 25. Existing employees keep working; adding is paused.'))
    body += employees_table()
    return admin_page(T('الموظفين', 'Employees'), body, EMP_SUB, 'emp', feature_css=CSS)


def admin_unconfirmed():
    body = bar('warn', T('مش قادرين نتأكد من الاشتراك مع Workforce One من يوم السبت 12 ديسمبر. تشغيل محدود لحد أول فحص ناجح، والحضور شغال.',
                         'We could not confirm the subscription with Workforce One since Sat 12 Dec. Limited mode until the next successful check; attendance keeps working.'),
               T('اسأل HQ دلوقتي', 'Ask HQ now'), 'alert')
    body += employees_table()
    return admin_page(T('الموظفين', 'Employees'), body, EMP_SUB, 'emp', feature_css=CSS)


def seat_limit():
    form = ('<h1>%s</h1><div class="notice notice-error"><p>%s</p></div><table class="form-table"><tr><th>%s</th><td><input type="text" class="regular-text" value="%s"></td></tr>'
            '<tr><th>%s</th><td><input type="email" class="regular-text" value="ahmed.s@nile.example"></td></tr></table><p class="submit"><button class="button button-primary">%s</button></p>') % (
        esc(T('إضافة موظف', 'Add employee')),
        esc(T('الباقة بتسمح بـ 25 موظف نشط. أرشف موظف، أو اطلب ترقية الباقة.', 'Your plan allows 25 active employees. Archive an employee, or ask to upgrade the plan.')),
        esc(T('الاسم', 'Name')), esc(T('أحمد سمير', 'Ahmed Samir')), esc(T('الإيميل', 'Email')), esc(T('حفظ', 'Save')))
    form += '<p class="description">%s</p>' % esc(T('لو أدمن تاني بيضيف في نفس اللحظة: «حد تاني بيضيف موظف دلوقتي. جرّب تاني».',
                                                   'If another admin is adding at the same moment: "Someone else is adding an employee right now. Try again."'))
    return admin_page(T('إضافة موظف', 'Add employee'), form, EMP_SUB, 'emp', feature_css=CSS)


def features_locked():
    def row(title, desc, on, locked=False):
        state = '<span class="fl-toggle%s%s"></span>' % (' is-on' if on else '', ' is-locked' if locked else '')
        lock = ('<span class="wfo-sublock">%s%s</span>' % (icon('lock', 14, 2), esc(T('مش ضمن باقتك', 'Not included in your plan')))) if locked else ''
        return '<tr%s><th>%s<p class="description">%s</p></th><td>%s%s</td></tr>' % (' class="is-locked"' if locked else '', esc(title), esc(desc), state, lock)
    rows = (row(T('البريكات', 'Breaks'), T('الموظف يبدأ ويرجع من البريك', 'Employees start and end breaks'), True) +
            row(T('الواتساب', 'WhatsApp'), T('إشعارات وموافقات بالواتساب', 'Notifications and approvals by WhatsApp'), False, True) +
            row(T('المهام', 'Tasks'), T('مهام للموظفين ومتابعتها', 'Tasks for employees'), True))
    body = ('<h1>%s</h1><table class="form-table wfo-subfeat">%s</table><p class="description">%s</p><p class="submit"><button class="button button-primary">%s</button></p>') % (
        esc(T('إعدادات الميزات', 'Feature Configuration')), rows,
        esc(T('الميزة اللي مش ضمن الباقة بتتقفل، واختيارك محفوظ ويرجع لو الباقة اتغيّرت.', 'A feature outside your plan is turned off; your choice is kept and comes back if the plan changes.')),
        esc(T('حفظ', 'Save')))
    return admin_page(T('إعدادات الميزات', 'Feature Configuration'), body, EMP_SUB, 'feat', feature_css=CSS)


# ---------------------------------------------------------------- Subscription page additions

def applied_card(mode_word, tone, reason, since, nxt=None):
    pairs = [(T('الوضع المطبّق على الموقع', 'Applied on this site'), '<span class="wfo-sub-tag is-%s">%s</span>' % (tone, esc(mode_word))),
             (T('السبب', 'Why'), esc(reason)), (T('من', 'Since'), esc(since))]
    if nxt:
        pairs.append((T('اللي جاي', 'Next change'), esc(nxt)))
    return '<section class="wfo-sub-card wfo-sub-applied"><h2>%s</h2>%s</section>' % (esc(T('المطبّق دلوقتي', 'Applied now')), sub.rows(pairs))


def enforce_page(tone, body, band=None):
    head = '<div class="wfo-sub-head"><h1>%s</h1>%s<form class="wfo-sub-refresh" onsubmit="return false"><button type="submit" class="button button-secondary">%s%s</button></form></div>' % (
        esc(T('الاشتراك', 'Subscription')), sub.chip(tone), icon('refresh', 16, 2), esc(T('اسأل HQ دلوقتي', 'Ask HQ now')))
    return admin_page(T('الاشتراك', 'Subscription'), sub.nav() + '<div class="wfo-sub">%s%s%s</div>' % (head, band or '', body), sub.SUB, 'sub', feature_css=CSS)


def _page(tone, body, band=None):
    html = enforce_page(tone, body, band)
    return html.replace('</head>', '<link rel="stylesheet" href="%s">\n</head>' % ('../subscription/subscription-rtl.css' if _build.Lang.rtl() else '../subscription/subscription.css'), 1)


def limits_enforced():
    trs = ('<tr class="is-over"><td>%s</td><td class="num">25</td><td class="num">27</td><td><span class="wfo-sub-tag is-bad">%s</span></td></tr>'
           '<tr><td>%s</td><td class="num">10</td><td class="num">4</td><td>%s</td></tr>') % (
        esc(T('الموظفين', 'Employees')), esc(T('الإضافة متوقفة', 'Adding paused')), esc(T('العمالة اليومية', 'Daily workers')), esc(T('جوّه الباقة', 'Within the plan')))
    ftrs = '<tr class="is-diff"><td>%s</td><td>%s</td><td>%s</td><td><span class="wfo-sub-tag is-bad">%s</span></td></tr>' % (
        esc(T('الواتساب', 'WhatsApp')), esc(T('مش ضمن الباقة', 'Not in the plan')), esc(T('مقفولة (اختيارك محفوظ)', 'Off (your choice is kept)')), esc(T('مقفولة بالباقة', 'Locked by plan')))
    return ('<section class="wfo-sub-card"><h2>%s</h2><table class="widefat striped wfo-sub-table"><thead><tr><th>%s</th><th class="num">%s</th><th class="num">%s</th><th></th></tr></thead><tbody>%s</tbody></table>'
            '<h3>%s</h3><table class="widefat striped wfo-sub-table"><thead><tr><th>%s</th><th>%s</th><th>%s</th><th></th></tr></thead><tbody>%s</tbody></table></section>') % (
        esc(T('الحدود والخواص', 'Limits and features')), esc(T('الحد', 'Limit')), esc(T('في الباقة', 'In the plan')), esc(T('عندك دلوقتي', 'On this site now')), trs,
        esc(T('الخواص', 'Features')), esc(T('الخاصية', 'Feature')), esc(T('في الباقة', 'In the plan')), esc(T('على الموقع', 'On this site')), ftrs)


def sub_limited():
    card = applied_card(T('تشغيل محدود', 'Limited'), 'warn', T('الاشتراك مش مدفوع (HQ: متأخر في الدفع)', 'The subscription is not paid (HQ: payment overdue)'),
                        T('الخميس 31 ديسمبر 2026، 10:00 م', 'Thu 31 Dec 2026, 10:00 PM'), T('إيقاف يوم الخميس 21 يناير 2027 لو ما اتدفعش', 'Suspended on Thu 21 Jan 2027 if not paid'))
    return _page('warn', card + limits_enforced() + sub.technical())


def sub_observe():
    band = sub.note('info', T('للمتابعة بس: التطبيق مش شغّال على الموقع ده (WFO_HQ_ENFORCE مش متعرّف). لو كان شغّال كان هيطبّق: تشغيل محدود، لأن الاشتراك مش مدفوع.',
                              'Observing only: enforcement is not switched on for this site (WFO_HQ_ENFORCE is not set). If it were, it would apply: limited, because the subscription is not paid.'))
    return _page('ok', sub.licence_card() + sub.last_check(esc(T('سليم، الترخيص اتحقق منه', 'OK, the licence was verified')), T('النهارده 2:14 م', 'Today 2:14 PM')) + sub.technical(), band)


def sub_blocked():
    card = applied_card(T('موقوف', 'Suspended'), 'bad', T('الاشتراك موقوف من HQ', 'The subscription is suspended by HQ'), T('الخميس 21 يناير 2027', 'Thu 21 Jan 2027'))
    exports = [T('الموظفين', 'Employees'), T('الحضور والانصراف (CSV)', 'Sign in / out (CSV)'), T('الطلبات', 'Requests'), T('المرتبات', 'Payroll'), T('الإعدادات', 'Settings')]
    ex = '<section class="wfo-sub-card"><h2>%s</h2><p>%s</p><p class="wfo-subexports">%s</p></section>' % (
        esc(T('بياناتك', 'Your data')), esc(T('بياناتك محفوظة زي ما هي. تقدر تنزّل نسخة منها في أي وقت.', 'Your data is kept as it is. You can download a copy at any time.')),
        ''.join('<a class="button" href="#">%s%s</a>' % (icon('download', 16, 2), esc(e)) for e in exports))
    band = sub.note('bad', T('الموقع موقوف: الموظفين مش هيقدروا يدخلوا التطبيق ولا يسجّلوا حضور. لما الاشتراك يرجع، كل حاجة بترجع زي ما كانت.',
                             'The site is suspended: employees cannot open the app or sign in. When the subscription is back, everything returns as it was.'))
    return _page('bad', card + ex + sub.technical(), band)


def sub_setup():
    card = '<section class="wfo-sub-card is-empty">%s<p>%s</p></section>' % (icon('tools', 28, 1.6), esc(T(
        'الموقع بيتجهّز. أول ما HQ يأكّد الاشتراك، الموقع هيشتغل لوحده. تقدر تدوس «اسأل HQ دلوقتي».',
        'The site is being prepared. As soon as HQ confirms the subscription, the site starts by itself. You can press "Ask HQ now".')))
    return _page('idle', card + sub.technical())


# ---------------------------------------------------------------- the employee app and the kiosk

def app_home(extra, who=('منى عادل', 'Mona Adel')):
    card = ('<section class="ews-card wfo-subapp-card"><h2>%s</h2><p class="wfo-subapp-big">08:41</p><button class="ews-btn ews-btn-primary">%s</button></section>') % (
        esc(T('الحضور والانصراف', 'Sign In / Out')), esc(T('تسجيل حضور', 'Sign In')))
    return app_page(T('الرئيسية', 'Dashboard'), extra + card, active='dashboard', feature_css=CSS, who=who)


def app_limited_emp():
    return app_home(bar('info', T('بعض الخدمات متوقفة مؤقتًا. تسجيل الحضور والانصراف شغال عادي.', 'Some features are paused for now. Sign In / Out works as usual.'), ic='info'))


def app_limited_refused():
    return app_home(bar('info', T('بعض الخدمات متوقفة مؤقتًا. تسجيل الحضور والانصراف شغال عادي.', 'Some features are paused for now. Sign In / Out works as usual.'), ic='info')
                    + '<div class="wfo-subapp-refused">%s<span>%s</span></div>' % (icon('pause', 16, 2), esc(T('طلب الإجازة متوقف دلوقتي. كلّم الأدمن لو محتاج حاجة.', 'Leave requests are paused for now. Contact your admin if you need anything.'))))


def panel(kind):
    ic, title, text = {
        'blocked': ('lock', T('الاشتراك موقوف', 'Subscription suspended'), T('اشتراك الشركة في Workforce One موقوف. كلّم الأدمن عندكم.', "This company's Workforce One subscription is suspended. Please contact your administrator.")),
        'setup': ('tools', T('الموقع بيتجهّز', 'Being prepared'), T('موقع Workforce One بتاعكم بيتجهّز. جرّب تاني بعد شوية.', 'Your Workforce One site is being prepared. Please try again a little later.')),
    }[kind]
    sheets = '\n'.join([css('workforce-one.css'), css(CSS, plugin=False), '<link rel="stylesheet" href="%smock.css">' % Build.kit])
    body = ('<body class="wfo-fullscreen mock-app"><main class="wfo-subpanel is-%s"><div class="wfo-subpanel-box">%s<h1>%s</h1><p>%s</p>'
            '<p class="wfo-subpanel-foot">%s</p><a class="ews-btn" href="#">%s</a></div></main></body>') % (
        kind, icon(ic, 44, 1.6), esc(title), esc(text), esc(T('شركة النيل للمقاولات · Workforce One', 'Nile Contracting · Workforce One')), esc(T('تسجيل الخروج', 'Log out')))
    return page_doc(title, sheets, body)


def app_blocked():
    return panel('blocked')


def app_setup():
    return panel('setup')


def kiosk_blocked():
    sheets = '\n'.join(['<link rel="stylesheet" href="%scss/kiosk.css">' % Build.assets, css(CSS, plugin=False)])
    body = ('<body><main class="k wfo-subkiosk"><section class="k-card">%s<h1>%s</h1><p>%s</p></section></main></body>') % (
        icon('lock', 56, 1.6), esc(T('الجهاز ده متوقف', 'This kiosk is paused')),
        esc(T('اشتراك الشركة موقوف، فمش هيتسجّل حضور من هنا. كلّم الأدمن.', "The company's subscription is suspended, so no sign-ins are recorded here. Please contact your administrator.")))
    return page_doc('Kiosk', sheets, body)


def build():
    screens = [('enf-admin-limited', admin_limited), ('enf-admin-due', admin_due), ('enf-admin-unconfirmed', admin_unconfirmed),
               ('enf-seat-limit', seat_limit), ('enf-features-locked', features_locked),
               ('enf-sub-limited', sub_limited), ('enf-sub-observe', sub_observe), ('enf-sub-blocked', sub_blocked), ('enf-sub-setup', sub_setup),
               ('enf-app-limited', app_limited_emp), ('enf-app-refused', app_limited_refused), ('enf-app-blocked', app_blocked), ('enf-app-setup', app_setup),
               ('enf-kiosk-blocked', kiosk_blocked)]
    for slug, make in screens:
        write(F, slug, make)
    D, P = 'desk', 'phone'
    gallery(F, 'Subscription, phase 5: the site applies the mode — mockups', (
        '<p>The site now applies what HQ sends. <b>Limited</b>: sign in/out, breaks, viewing and exports keep working; changes and new requests pause. '
        '<b>Suspended</b>: employees see a notice; admins keep the Subscription page and their exports. <b>Setup</b>: a new company being prepared. '
        'An HQ outage never stops attendance. All of it only while <code>WFO_HQ_URL</code> and <code>WFO_HQ_ENFORCE</code> are set; without them the site is exactly as today.</p>'), [
        ('wp-admin', '', [('enf-admin-limited', 'Limited (unpaid), after a refused save', D), ('enf-admin-due', 'Payment overdue soon, and above the employee limit', D),
                          ('enf-admin-unconfirmed', 'HQ not reachable for 7 days: limited, attendance works', D),
                          ('enf-seat-limit', 'Adding an employee above the plan', D), ('enf-features-locked', 'A feature outside the plan', D)]),
        ('Subscription page', '', [('enf-sub-limited', 'Applied: limited, limits and features enforced', D), ('enf-sub-observe', 'Observing only: what it would apply', D),
                                   ('enf-sub-blocked', 'Suspended: data downloads stay', D), ('enf-sub-setup', 'Being prepared', D)]),
        ('Employee app and kiosk', '', [('enf-app-limited', 'Employee in limited mode', P), ('enf-app-refused', 'A paused request', P),
                                        ('enf-app-blocked', 'Suspended', P), ('enf-app-setup', 'Being prepared', P), ('enf-kiosk-blocked', 'Kiosk while suspended', D)]),
    ])
