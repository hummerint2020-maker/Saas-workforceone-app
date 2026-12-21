"""Subscription page (licensing, phase 4: observe only). Design docs/tasks/licensing-observe.md §5 (Step 1 mockups).

The site checks in with Workforce One HQ every 12 hours (and from the Refresh button), keeps the signed licence and shows it
here. Nothing is enforced in this version: the band says so on every screen, limits above the plan and features that differ
are flagged only. The page exists only while WFO_HQ_URL is set in wp-config.php.
"""
from build import T, esc, icon, admin_page, write, gallery
import build as _build

_build.ICONS.setdefault('info', '<circle cx="12" cy="12" r="9"/><path d="M12 11v5M12 8h.01"/>')
_build.ICONS.setdefault('shield', '<path d="M12 3l8 3v6c0 4.5-3.4 8.3-8 9-4.6-.7-8-4.5-8-9V6z"/><path d="M9 12l2 2 4-4"/>')
_build.ICONS.setdefault('alert', '<path d="M12 3l10 18H2z"/><path d="M12 10v4M12 17h.01"/>')
_build.ICONS.setdefault('refresh', '<path d="M20 11a8 8 0 1 0-2.3 5.7"/><path d="M20 4v7h-7"/>')

F = 'subscription'
CSS = 'subscription.css'
SUB = [('dash', ('لوحة التحكم', 'Dashboard')), ('emp', ('الموظفين', 'Employees')), ('feat', ('إعدادات الميزات', 'Feature Configuration')),
       ('overview', ('نظرة عامة على الإعدادات', 'Settings Overview')), ('sub', ('الاشتراك', 'Subscription'))]
TABS = [('features', ('إعدادات الميزات', 'Feature Configuration')), ('roles', ('الأدوار والصلاحيات', 'Roles & Permissions')),
        ('overview', ('نظرة عامة على الإعدادات', 'Settings Overview')), ('sub', ('الاشتراك', 'Subscription')), ('audit', ('سجل التدقيق', 'Audit Log'))]

TONES = {
    'ok': ('shield', ('سليم', 'OK')),
    'warn': ('alert', ('مش متأكدين منه', 'Not verified')),
    'bad': ('alert', ('مرفوض', 'Refused')),
    'down': ('alert', ('HQ مش بيرد', 'Can\'t reach HQ')),
    'idle': ('info', ('ما اتفحصش لسه', 'Not checked yet')),
    'config': ('alert', ('الإعداد ناقص', 'Not configured')),
}


def nav():
    tabs = ''.join('<a href="#" class="nav-tab%s"%s>%s</a>' % (' nav-tab-active' if k == 'sub' else '', ' aria-current="page"' if k == 'sub' else '', esc(T(*l))) for k, l in TABS)
    return '<div class="wfo-admin-nav"><p class="wfo-admin-nav-section">%s</p><nav class="nav-tab-wrapper wp-clearfix">%s</nav></div>' % (esc(T('الإعدادات', 'Settings')), tabs)


def chip(tone):
    ic, label = TONES[tone]
    return '<span class="wfo-sub-chip is-%s">%s<span>%s</span></span>' % (tone, icon(ic, 16, 2), esc(T(*label)))


def rows(pairs):
    return '<dl class="wfo-sub-dl">%s</dl>' % ''.join('<dt>%s</dt><dd>%s</dd>' % (esc(k), v) for k, v in pairs)


def note(kind, text, extra=''):
    return '<div class="wfo-sub-note is-%s">%s<p>%s%s</p></div>' % (kind, icon('info' if kind == 'info' else 'alert', 18, 2), esc(text), extra)


def licence_card(stale=None):
    expired = stale == 'expired'
    head = T('آخر ترخيص سليم وصل من HQ', 'Last good licence from HQ')
    pairs = [
        (T('الوضع اللي HQ بيقوله', 'Mode HQ reports'), '<b>%s</b>' % esc(T('كامل', 'Full'))),
        (T('حالة الاشتراك', 'Subscription status'), esc(T('تجربة', 'Trial'))),
        (T('الباقة', 'Plan'), esc(T('Basic · النسخة 1', 'Basic · version 1'))),
        (T('الخطوة الجاية', 'Next step'), esc(T('محدود من الخميس 31 ديسمبر 2026، 10:00 م', 'Limited from Thu 31 Dec 2026, 10:00 PM'))),
        (T('صالح لحد', 'Valid until'), esc(T('الأحد 27 ديسمبر 2026، 2:14 م', 'Sun 27 Dec 2026, 2:14 PM')) + (' <span class="wfo-sub-tag is-bad">%s</span>' % esc(T('انتهى', 'Expired')) if expired else '')),
    ]
    return '<section class="wfo-sub-card"><h2>%s</h2>%s</section>' % (esc(head), rows(pairs))


def limits_card():
    items = [(T('الموظفين', 'Employees'), 25, 27), (T('العمالة اليومية', 'Daily workers'), 10, 4)]
    trs = ''
    for label, limit, now in items:
        over = now > limit
        trs += '<tr%s><td>%s</td><td class="num">%d</td><td class="num">%d</td><td>%s</td></tr>' % (
            ' class="is-over"' if over else '', esc(label), limit, now,
            ('<span class="wfo-sub-tag is-warn">%s</span>' % esc(T('أكتر من الباقة (مش مطبّق لسه)', 'Above the plan (not enforced yet)'))) if over else esc(T('جوّه الباقة', 'Within the plan')))
    feats = [(T('الواتساب', 'WhatsApp'), False, True), (T('البريكات', 'Breaks'), True, True), (T('تقارير الذكاء الاصطناعي', 'AI reports'), True, False)]
    ftrs = ''
    for label, plan, site in feats:
        diff = plan != site
        ftrs += '<tr%s><td>%s</td><td>%s</td><td>%s</td><td>%s</td></tr>' % (
            ' class="is-diff"' if diff else '', esc(label), esc(T('مسموح', 'Allowed') if plan else T('مقفول', 'Off')), esc(T('شغّال', 'On') if site else T('مقفول', 'Off')),
            ('<span class="wfo-sub-tag is-warn">%s</span>' % esc(T('مختلف (مش مطبّق لسه)', 'Differs (not enforced yet)'))) if diff else '')
    return ('<section class="wfo-sub-card"><h2>%s</h2><table class="widefat striped wfo-sub-table"><thead><tr><th>%s</th><th class="num">%s</th><th class="num">%s</th><th></th></tr></thead><tbody>%s</tbody></table>'
            '<h3>%s</h3><table class="widefat striped wfo-sub-table"><thead><tr><th>%s</th><th>%s</th><th>%s</th><th></th></tr></thead><tbody>%s</tbody></table>'
            '<p class="description">%s</p></section>') % (
        esc(T('الحدود والخواص', 'Limits and features')), esc(T('الحد', 'Limit')), esc(T('في الباقة', 'In the plan')), esc(T('عندك دلوقتي', 'On this site now')), trs,
        esc(T('الخواص', 'Features')), esc(T('الخاصية', 'Feature')), esc(T('في الباقة', 'In the plan')), esc(T('على الموقع', 'On this site')), ftrs,
        esc(T('بيظهر هنا بس الخواص اللي HQ بيتحكم فيها. باقي الـ 35 خاصية في نفس الوضع.', 'Only the features HQ controls are listed; the other 35 match.')))


def last_check(result, when, failures=0, extra=()):
    pairs = [(T('آخر محاولة', 'Last attempt'), esc(when)), (T('النتيجة', 'Result'), result), (T('مين طلبها', 'Started by'), esc(T('الجدولة (كل 12 ساعة)', 'Schedule (every 12 hours)')))]
    if failures:
        pairs.append((T('مرات فشل ورا بعض', 'Failures in a row'), esc(str(failures))))
    pairs += list(extra)
    pairs.append((T('اللي اتبعت لـ HQ', 'What was sent to HQ'), esc(T('27 موظف · 4 عمالة يومية · إصدار 3.31.197 · الوضع المطبّق: ولا حاجة', '27 employees · 4 daily workers · version 3.31.197 · mode applied: none'))))
    return '<section class="wfo-sub-card"><h2>%s</h2>%s</section>' % (esc(T('آخر فحص', 'Last check')), rows(pairs))


def technical(problems=(), kids=('2026a',), http=False):
    pairs = [(T('HQ', 'HQ'), '<code>hq.wfoneapp.com/wp-json/wfo-hq/v1/license/check</code>'),
             (T('مفتاح الترخيص', 'Licence key'), '<code>sw4452FD…</code> · %s' % esc(T('من ملف في المجلد الخاص', 'from a file in the private folder'))),
             (T('مفاتيح التوقيع المعروفة', 'Trusted signing keys'), esc(', '.join(kids)) if kids else esc(T('ولا واحد', 'None')))]
    if problems:
        pairs.append((T('مشاكل في الإعداد', 'Setup problems'), '<ul>%s</ul>' % ''.join('<li>%s</li>' % esc(p) for p in problems)))
    if http:
        pairs.append((T('وضع اختبار', 'Test mode'), '<span class="wfo-sub-tag is-bad">%s</span>' % esc(T('WFO_HQ_ALLOW_HTTP شغّال: للاختبار بس', 'WFO_HQ_ALLOW_HTTP is set: tests only'))))
    return '<details class="wfo-sub-tech"%s><summary>%s</summary>%s</details>' % (' open' if problems else '', esc(T('تفاصيل فنية', 'Technical details')), rows(pairs))


def page(tone, body, button=True, wait=None):
    btn = ''
    if button:
        btn = '<form class="wfo-sub-refresh" onsubmit="return false"><button type="submit" class="button button-secondary"%s>%s%s</button>%s</form>' % (
            ' disabled' if wait else '', icon('refresh', 16, 2), esc(T('اسأل HQ دلوقتي', 'Ask HQ now')), ('<span class="description">%s</span>' % esc(wait)) if wait else '')
    head = '<div class="wfo-sub-head"><h1>%s</h1>%s%s</div>' % (esc(T('الاشتراك', 'Subscription')), chip(tone), btn)
    band = note('info', T('للمتابعة فقط: لا شيء يُطبَّق في هذا الإصدار. الموقع شغّال زي ما هو مهما كان رد HQ.',
                          'For information only: nothing is enforced in this version. The site works as it does today whatever HQ answers.'))
    return admin_page(T('الاشتراك', 'Subscription'), nav() + '<div class="wfo-sub">%s%s%s</div>' % (head, band, body), SUB, 'sub', feature_css=CSS)


def ok():
    return page('ok', licence_card() + limits_card() + last_check(esc(T('سليم، الترخيص اتحقق منه', 'OK, the licence was verified')), T('النهارده 2:14 م', 'Today 2:14 PM')) + technical())


def unreachable():
    res = esc(T('HQ مش بيرد (الشبكة)', 'Can\'t reach HQ (network)'))
    extra = [(T('آخر ترخيص سليم', 'Last good licence'), esc(T('من يومين، الجمعة 2:14 م', '2 days ago, Fri 2:14 PM')))]
    body = note('warn', T('هنحاول تاني لوحدنا بعد نص ساعة، وبعدها كل 12 ساعة. مفيش حاجة اتقفلت.', 'We try again by ourselves in 30 minutes, then every 12 hours. Nothing was locked.'))
    return page('down', body + licence_card() + last_check(res, T('النهارده 2:15 م', 'Today 2:15 PM'), 3, extra) + technical())


def refused():
    body = note('bad', T('HQ رفض مفتاح الترخيص (ممكن يكون اتغيّر أو اتلغى). اطلب مفتاح جديد من إدارة Workforce One وحطّه في الملف الخاص.',
                         'HQ refused the licence key (it may have been replaced or revoked). Ask Workforce One for a new key and put it in the private file.'))
    return page('bad', body + licence_card('expired') + last_check(esc(T('مرفوض: المفتاح مش مقبول (401)', 'Refused: the key is not accepted (401)')), T('النهارده 2:14 م', 'Today 2:14 PM')) + technical())


def another_site():
    body = note('bad', T('المفتاح ده متربط بعنوان موقع تاني. لو الموقع نقل لعنوان جديد، إدارة Workforce One تقدر تفك الربط من HQ.',
                         'This key is tied to another site address. If the site moved, Workforce One can reset the binding on HQ.'))
    extra = [(T('العنوان اللي اتبعت', 'Address sent'), '<code>attendance.nile.com</code>')]
    return page('bad', body + last_check(esc(T('مرفوض: موقع تاني (403)', 'Refused: another site (403)')), T('النهارده 2:14 م', 'Today 2:14 PM'), 0, extra) + technical())


def never():
    body = '<section class="wfo-sub-card is-empty">%s<p>%s</p></section>' % (icon('info', 28, 1.6), esc(T(
        'الموقع اتربط بـ HQ بس لسه ما سألش. أول فحص بيحصل لوحده خلال ساعة، أو دوس «اسأل HQ دلوقتي».',
        'The site is set up for HQ but has not asked yet. The first check runs by itself within an hour, or press "Ask HQ now".')))
    return page('idle', body + technical())


def config():
    problems = [T('عنوان HQ لازم يبدأ بـ https://', 'The HQ address must start with https://'),
                T('مفتاح الترخيص مش بالشكل الصح (لازم 43 حرف)', 'The licence key is not in the right form (43 characters)')]
    body = note('bad', T('مش هنبعت حاجة لـ HQ لحد ما الإعداد يتصلّح في wp-config.php.', 'Nothing is sent to HQ until the setup is fixed in wp-config.php.'))
    return page('config', body + technical(problems, kids=(), http=True), button=False)


def unverified():
    body = note('warn', T('HQ رد، بس الإصدار ده من البلجن مايعرفش مفتاح التوقيع اللي استخدمه. حدّث البلجن لآخر إصدار.',
                          'HQ answered, but this version of the plugin does not know the signing key it used. Update the plugin to the latest version.'))
    return page('warn', body + last_check(esc(T('مش متأكدين منه: مفتاح توقيع مش معروف', 'Not verified: unknown signing key')), T('النهارده 2:14 م', 'Today 2:14 PM')) + technical(kids=()),
                wait=T('تقدر تسأل تاني بعد دقيقة', 'You can ask again in a minute'))


def build():
    screens = [('sub-ok', ok), ('sub-unreachable', unreachable), ('sub-refused', refused), ('sub-another-site', another_site),
               ('sub-never', never), ('sub-config', config), ('sub-unverified', unverified)]
    for slug, make in screens:
        write(F, slug, make)
    D = 'desk'
    gallery(F, 'Subscription (licensing, phase 4: observe only) — mockups', (
        '<p>The site checks in with Workforce One HQ every 12 hours and from the button, verifies the signed answer and shows it here. '
        '<b>Nothing is enforced in this version</b>: limits above the plan and features that differ are only flagged. '
        'The page and the menu item exist only while <code>WFO_HQ_URL</code> is set in wp-config.php; without it the site is exactly as today.</p>'), [
        ('Answers from HQ', '', [('sub-ok', 'OK: full, trial ends soon, one limit above the plan, one feature differs', D),
                                 ('sub-unreachable', 'HQ not answering: last good licence kept', D),
                                 ('sub-refused', 'Key refused (replaced or revoked on HQ)', D),
                                 ('sub-another-site', 'Key belongs to another site address', D),
                                 ('sub-unverified', 'Unknown signing key: update the plugin (button waits a minute)', D)]),
        ('Setup', '', [('sub-never', 'Set up, not checked yet', D), ('sub-config', 'Setup problems: nothing is sent', D)]),
    ])
