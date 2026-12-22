"""Phase 9.4: employee accounts by invitation, and break escalation to the company admin (docs/tasks/employee-accounts.md).

Two switches on the Features page, both off by default: with them off the Employees page and the break alerts are
exactly as today. accounts.css is what the release would ship for the new pieces (logical properties: the -rtl copy
is the same file).
"""
import os, sys
sys.path.insert(0, os.path.dirname(os.path.abspath(__file__)))
from build import T, esc, icon, admin_page, app_page, page_doc, write, gallery, Build
import build as _build

_build.ICONS.setdefault('mail', '<rect x="3" y="5" width="18" height="14" rx="2"/><path d="m3 7 9 6 9-6"/>')
_build.ICONS.setdefault('user', '<circle cx="12" cy="8" r="4"/><path d="M4 21a8 8 0 0 1 16 0"/>')
_build.ICONS.setdefault('bell', '<path d="M6 8a6 6 0 0 1 12 0c0 7 3 9 3 9H3s3-2 3-9"/><path d="M10 21a2 2 0 0 0 4 0"/>')
_build.ICONS.setdefault('pause', '<circle cx="12" cy="12" r="9"/><path d="M10 9v6M14 9v6"/>')

F = 'employee-accounts'
CSS = 'accounts.css'
SUB = [('dash', ('لوحة التحكم', 'Dashboard')), ('emp', ('الموظفين', 'Employees')), ('feat', ('إعدادات الميزات', 'Feature Configuration')),
       ('notif', ('إعدادات الإشعارات', 'Notification Settings'))]
STYLE = """/* Phase 9.4: the Account part of the Add Employee form, the Account column, the invitation email. Logical properties only. */
.ea-account{margin:14px 0;padding:14px 16px;border:1px solid #dcdcde;border-radius:10px;background:#fff;max-width:640px}
.ea-account h3{margin:0 0 6px;font-size:14px}
.ea-account .ea-choice{display:block;margin:6px 0;line-height:1.5}
.ea-account .ea-choice small{display:block;color:#646970;margin-inline-start:24px}
.ea-account .ea-more{margin:8px 0 0 0;padding:10px 12px;background:#f6f7f7;border-radius:8px}
.ea-note{display:flex;gap:8px;align-items:flex-start;margin:10px 0;padding:10px 12px;border-radius:8px;border:1px solid #c3c4c7;border-inline-start-width:4px;background:#fff;max-width:640px}
.ea-note p{margin:0;line-height:1.6}
.ea-note.is-info{border-inline-start-color:#72aee6;background:#f0f6fc}
.ea-note.is-warn{border-inline-start-color:#dba617;background:#fcf9e8}
.ea-note.is-bad{border-inline-start-color:#d63638;background:#fcf0f1}
.ea-note.is-ok{border-inline-start-color:#00a32a;background:#edfaef}
.ea-pill{display:inline-block;padding:2px 8px;border-radius:99px;font-size:12px;font-weight:600}
.ea-pill.is-ok{background:#e6f4ea;color:#1e6b3a}.ea-pill.is-wait{background:#f0f6fc;color:#135e96}
.ea-pill.is-bad{background:#fde7e7;color:#8a1f1f}.ea-pill.is-off{background:#f0f0f1;color:#50575e}
.ea-sub{display:block;color:#646970;font-size:12px;margin-top:3px}
.ea-mail{max-width:560px;margin:24px auto;background:#fff;border:1px solid #dcdcde;border-radius:12px;padding:28px;font:15px/1.7 system-ui,sans-serif;color:#1d2327}
.ea-mail h1{font-size:20px;margin:0 0 12px}.ea-mail .ea-btn{display:inline-block;margin:12px 0;padding:10px 18px;border-radius:8px;background:#2271b1;color:#fff;text-decoration:none;font-weight:600}
.ea-mail small{color:#646970}
.ea-feat{display:flex;gap:14px;align-items:flex-start;padding:16px 18px;background:#fff;border:1px solid #dcdcde;border-radius:12px;margin:0 0 12px;max-width:760px}
.ea-feat h3{margin:0;font-size:15px}.ea-feat p{margin:4px 0 0;color:#646970;line-height:1.5}
.ea-toggle{width:38px;height:22px;border-radius:99px;background:#c3c4c7;position:relative;flex:none;margin-top:2px}
.ea-toggle:after{content:"";position:absolute;top:3px;inset-inline-start:3px;width:16px;height:16px;border-radius:50%;background:#fff}
.ea-toggle.is-on{background:#2271b1}.ea-toggle.is-on:after{inset-inline-start:19px}
.ea-alert{display:flex;gap:12px;align-items:flex-start;padding:14px;border-radius:14px;background:#fff;box-shadow:0 2px 10px rgba(19,35,91,.08);margin:0 0 12px}
.ea-alert b{display:block}.ea-alert p{margin:4px 0 0;color:#50575e;line-height:1.5}.ea-alert time{font-size:12px;color:#8c8f94}
.ea-push{max-width:360px;margin:0 0 16px;padding:12px 14px;border-radius:14px;background:rgba(240,240,245,.95);box-shadow:0 4px 18px rgba(0,0,0,.12);font-size:14px}
.ea-push b{display:block}
"""


def note(tone, text, ic='info'):
    return '<div class="ea-note is-%s">%s<p>%s</p></div>' % (tone, icon(ic, 18, 2), text)


def base_fields(name=('أحمد سمير', 'Ahmed Samir'), email='ahmed.s@nile.example'):
    return ('<table class="form-table"><tr><th>%s</th><td><input type="text" class="regular-text" value="%s"></td></tr>'
            '<tr><th>%s</th><td><input type="email" class="regular-text" value="%s"></td></tr>'
            '<tr><th>%s</th><td><select><option>%s</option></select></td></tr></table>') % (
        esc(T('الاسم', 'Name')), esc(T(*name)), esc(T('الإيميل', 'Email')), esc(email), esc(T('القسم', 'Department')), esc(T('المبيعات', 'Sales')))


def account_box(selected='invite', extra=''):
    opts = [
        ('invite', T('ابعتله دعوة بالإيميل', 'Send an invitation by email'),
         T('بيوصله لينك يعمل منه كلمة السر بنفسه. اللينك شغال 24 ساعة.', 'They get a link to set their own password. The link works for 24 hours.')),
        ('password', T('اعمل كلمة سر دلوقتي', 'Set a password now'),
         T('تديله كلمة السر بنفسك. مش هتظهر تاني بعد الحفظ.', 'You give them the password yourself. It is not shown again after saving.')),
        ('existing', T('اربطه بمستخدم موجود', 'Link an existing user'), T('زي النهارده.', 'As today.')),
        ('none', T('من غير حساب دلوقتي', 'No account yet'), T('تقدر تبعت الدعوة بعدين من القائمة.', 'You can send the invitation later from the list.')),
    ]
    rows = ''.join('<label class="ea-choice"><input type="radio" name="mode"%s> <b>%s</b><small>%s</small></label>' % (
        ' checked' if k == selected else '', esc(t), esc(d)) for k, t, d in opts)
    more = ''
    if selected == 'invite':
        more = '<div class="ea-more">%s <input type="text" value="ahmed.samir"> <small>%s</small></div>' % (
            esc(T('اسم الدخول', 'Login name')), esc(T('حروف إنجليزي صغيرة وأرقام', 'lowercase letters and digits')))
    if selected == 'password':
        more = '<div class="ea-more">%s <input type="text" value="ahmed.samir"><br>%s <input type="password" value="xxxxxxxxxxxx"> <button type="button" class="button">%s</button></div>' % (
            esc(T('اسم الدخول', 'Login name')), esc(T('كلمة السر', 'Password')), esc(T('اقترح كلمة سر', 'Suggest one')))
    return '<div class="ea-account"><h3>%s %s</h3>%s%s%s</div>' % (icon('user', 16, 2), esc(T('الحساب', 'Account')), rows, more, extra)


def add_form(body_extra='', selected='invite', email='ahmed.s@nile.example', box_extra=''):
    body = '<h1>%s</h1>%s%s%s<p class="submit"><button class="button button-primary">%s</button></p>' % (
        esc(T('إضافة موظف', 'Add Employee')), body_extra, base_fields(email=email), account_box(selected, box_extra), esc(T('إضافة موظف', 'Add Employee')))
    return admin_page(T('الموظفين', 'Employees'), body, SUB, 'emp', feature_css=CSS)


def add_invite():
    return add_form()


def add_password():
    return add_form(selected='password')


def add_existing():
    box = note('info', esc(T('الإيميل ده بتاع مستخدم موجود على الموقع (mona.adel) ومش مربوط بأي موظف.', 'This email belongs to an existing user on the site (mona.adel), not linked to any employee.'))
               + '<br><label><input type="checkbox"> %s</label>' % esc(T('اربط الموظف بالمستخدم ده (كلمة السر والدور بتوعه مش هيتغيروا)', "Link the employee to this user (their password and role are not changed)")))
    return add_form(email='mona.adel@nile.example', box_extra=box)


def add_refusals():
    lines = ''.join(note('bad', esc(t), 'alert') for t in [
        T('الإيميل ده مربوط بموظف تاني (منى عادل). استخدم إيميل تاني.', 'This email is linked to another employee (Mona Adel). Use another email.'),
        T('الإيميل ده محجوز لحساب الدعم الفني. استخدم إيميل الموظف نفسه.', 'This email is reserved for the support account. Use the employee\'s own email.'),
        T('اسم الدخول ده مستخدم. جرّب اسم تاني.', 'That login name is taken. Try another.'),
        T('كلمة السر ضعيفة: 12 حرف على الأقل.', 'The password is too weak: at least 12 characters.'),
    ])
    return add_form(body_extra=lines, selected='password')


def status_cell(kind):
    return {
        'linked': '<span class="ea-pill is-ok">%s</span>' % esc(T('مربوط', 'Linked')),
        'accepted': '<span class="ea-pill is-ok">%s</span><span class="ea-sub">%s</span>' % (esc(T('قبل الدعوة', 'Accepted')), esc(T('دخل أول مرة امبارح', 'First sign-in yesterday'))),
        'sent': '<span class="ea-pill is-wait">%s</span><span class="ea-sub">%s</span>' % (esc(T('الدعوة اتبعتت', 'Invitation sent')), esc(T('من ساعتين، اللينك ينتهي بعد 22 ساعة', '2 h ago, the link expires in 22 h'))),
        'expired': '<span class="ea-pill is-bad">%s</span>' % esc(T('اللينك انتهى', 'Link expired')),
        'none': '<span class="ea-pill is-off">%s</span>' % esc(T('من غير حساب', 'No account')),
    }[kind]


def resend(email, label=('ابعت الدعوة تاني', 'Resend invitation')):
    return '<button type="button" class="button button-small">%s %s</button><span class="ea-sub">%s %s</span>' % (
        icon('mail', 14, 2), esc(T(*label)), esc(T('هتروح لـ', 'Goes to')), esc(email))


def employees_list():
    rows = [
        (T('منى عادل', 'Mona Adel'), 'mona.adel@nile.example', 'linked', ''),
        (T('عمر خالد', 'Omar Khaled'), 'omar.k@nile.example', 'accepted', ''),
        (T('أحمد سمير', 'Ahmed Samir'), 'ahmed.s@nile.example', 'sent', resend('ahmed.s@nile.example')),
        (T('سارة حسن', 'Sara Hassan'), 'sara.h@nile.example', 'expired', resend('sara.h@nile.example')),
        (T('كريم فتحي', 'Karim Fathy'), 'karim.f@nile.example', 'none', resend('karim.f@nile.example', ('ابعت دعوة', 'Send invitation'))),
    ]
    trs = ''.join('<tr><td><b>%s</b><span class="ea-sub">%s</span></td><td>%s</td><td>%s</td></tr>' % (esc(n), esc(e), status_cell(k), act) for n, e, k, act in rows)
    body = ('<h1 class="wp-heading-inline">%s</h1> <a href="#" class="page-title-action">%s</a><hr class="wp-header-end">'
            '<table class="widefat striped"><thead><tr><th>%s</th><th>%s</th><th></th></tr></thead><tbody>%s</tbody></table>'
            '<p class="description">%s</p>') % (
        esc(T('الموظفين', 'Employees')), esc(T('إضافة موظف', 'Add Employee')), esc(T('الموظف', 'Employee')), esc(T('الحساب', 'Account')), trs,
        esc(T('الدعوة الجديدة بتلغي اللينك القديم. دقيقة على الأقل بين كل إرسال، و5 مرات في اليوم.', 'A new invitation cancels the old link. At least a minute between sends, and 5 a day.')))
    return admin_page(T('الموظفين', 'Employees'), body, SUB, 'emp', feature_css=CSS)


def messages():
    body = '<h1>%s</h1>' % esc(T('الموظفين', 'Employees'))
    body += note('ok', esc(T('أحمد سمير اتضاف، والدعوة اتبعتت لـ ahmed.s@nile.example.', 'Ahmed Samir was added, and the invitation was sent to ahmed.s@nile.example.')), 'mail')
    body += note('warn', esc(T('أحمد سمير اتضاف، بس إيميل الدعوة ما اتبعتش. اتأكد إن الموقع بيبعت إيميلات، وبعدين اضغط «ابعت الدعوة تاني».',
                               'Ahmed Samir was added, but the invitation email failed. Check that the site can send email, then press "Resend invitation".')), 'alert')
    body += note('bad', esc(T('الباقة بتسمح بـ 25 موظف نشط، فما اتعملش حساب ولا موظف. أرشف موظف، أو اطلب ترقية الباقة.',
                              'Your plan allows 25 active employees, so no account and no employee were made. Archive an employee, or ask to upgrade the plan.')), 'alert')
    body += note('warn', esc(T('الإجراء ده متوقف دلوقتي لأن الاشتراك في التشغيل المحدود.', 'This action is paused while the subscription is in limited mode.')), 'pause')
    body += note('bad', esc(T('لسه باعتين دعوة من أقل من دقيقة. استنى شوية وجرّب تاني.', 'An invitation was sent less than a minute ago. Wait a little and try again.')), 'alert')
    return admin_page(T('الموظفين', 'Employees'), body, SUB, 'emp', feature_css=CSS)


def invite_email():
    body = ('<body style="background:#f6f7fb;margin:0;padding:1px"><div class="ea-mail"><h1>%s</h1><p>%s</p><p>%s</p><a class="ea-btn" href="#">%s</a>'
            '<p><small>%s</small></p><p><small>%s</small></p></div></body>') % (
        esc(T('أهلًا أحمد', 'Hello Ahmed')),
        esc(T('شركة النيل للمقاولات عملتلك حساب في Workforce One عشان تسجّل حضورك وانصرافك وتقدّم طلباتك.',
              'Nile Contracting has made you a Workforce One account to sign in and out and send your requests.')),
        esc(T('اسم الدخول بتاعك: ahmed.samir', 'Your login name: ahmed.samir')),
        esc(T('اعمل كلمة السر', 'Set your password')),
        esc(T('اللينك شغال 24 ساعة. لو انتهى، اطلب من الأدمن يبعته تاني.', 'The link works for 24 hours. If it has expired, ask your admin to send it again.')),
        esc(T('لو مش متوقع الإيميل ده، تجاهله.', 'If you did not expect this email, ignore it.')))
    sheets = '<style>%s</style>' % STYLE
    return page_doc(T('دعوة', 'Invitation'), sheets, body)


def features():
    def row(on, title, desc):
        return '<div class="ea-feat"><span class="ea-toggle%s"></span><div><h3>%s</h3><p>%s</p></div></div>' % (' is-on' if on else '', esc(title), esc(desc))
    body = '<h1>%s</h1>' % esc(T('إعدادات الميزات', 'Feature Configuration'))
    body += row(False, T('حسابات الموظفين بالدعوة', 'Employee accounts by invitation'),
                T('لما تضيف موظف تقدر تعمله حساب: دعوة بالإيميل أو كلمة سر. مقفولة: إضافة الموظفين زي النهارده (ربط بمستخدم موجود).',
                  'When you add an employee you can make their account: an email invitation or a password. Off: adding employees is as today (link an existing user).'))
    body += row(False, T('تنبيه البريك الطويل يوصل لأدمن الشركة', 'Long-break alerts reach the company admin'),
                T('التنبيه بيوصل لأدمن الشركة (في التطبيق وعلى الموبايل) بدل حساب الدعم الفني. مقفولة: زي النهارده.',
                  'The alert reaches the company admin (in the app and on the phone) instead of the support account. Off: as today.'))
    return admin_page(T('إعدادات الميزات', 'Feature Configuration'), body, SUB, 'feat', feature_css=CSS)


def app_escalation():
    push = '<div class="ea-push"><b>%s</b>%s</div>' % (esc(T('تنبيه بريك طويل', 'Extended Break Alert')),
                                                     esc(T('عمر خالد في البريك من 45 دقيقة (المسموح 30).', 'Omar Khaled has been on break for 45 minutes (30 allowed).')))
    alert = '<div class="ea-alert">%s<div><b>%s</b><p>%s</p><time>%s</time></div></div>' % (
        icon('bell', 22, 2), esc(T('تنبيه بريك طويل', 'Extended Break Alert')),
        esc(T('عمر خالد في البريك من 45 دقيقة (المسموح 30).', 'Omar Khaled has been on break for 45 minutes (30 allowed).')), esc(T('من دقيقتين', '2 min ago')))
    return app_page(T('الإشعارات', 'Notifications'), push + alert, active='dashboard', feature_css=CSS, who=('هدى منصور', 'Hoda Mansour'))


def notif_settings():
    body = '<h1>%s</h1>' % esc(T('إعدادات الإشعارات', 'Notification Settings'))
    body += ('<table class="form-table"><tr><th>%s</th><td>%s<p class="description">%s</p></td></tr></table>') % (
        esc(T('تنبيه البريك الطويل', 'Extended break alert')), esc(T('بعد 15 دقيقة زيادة عن المسموح', '15 minutes past the allowed break')),
        esc(T('بيوصل لـ: أدمن الشركة (هدى منصور)، والمديرين والمشرفين. حساب الدعم الفني مش بيوصله.',
              'Goes to: the company admin (Hoda Mansour), managers and supervisors. The support account does not get it.')))
    return admin_page(T('إعدادات الإشعارات', 'Notification Settings'), body, SUB, 'notif', feature_css=CSS)


def build():
    path = os.path.join(Build.out, F)
    os.makedirs(path, exist_ok=True)
    open(os.path.join(path, CSS), 'w').write(STYLE)
    open(os.path.join(path, CSS.replace('.css', '-rtl.css')), 'w').write(STYLE)
    screens = [('ea-add-invite', add_invite), ('ea-add-password', add_password), ('ea-add-existing', add_existing), ('ea-add-refusals', add_refusals),
               ('ea-list', employees_list), ('ea-messages', messages), ('ea-email', invite_email), ('ea-features', features),
               ('ea-app-escalation', app_escalation), ('ea-notif-settings', notif_settings)]
    for slug, make in screens:
        write(F, slug, make)
    D, P = 'desk', 'phone'
    gallery(F, 'Phase 9.4: employee accounts and break alerts for the company admin — mockups', (
        '<p>Two switches on the Features page, both <b>off</b> by default; with them off nothing changes. '
        '<b>Accounts</b>: when the company admin adds an employee, they can send an email invitation (the employee sets their own password), '
        'set a password, link an existing user as today, or add the account later. '
        '<b>Break alerts</b>: a long break reaches the company admin, and no longer the support account (Ahmed) on hosted sites.</p>'), [
        ('Adding an employee', '', [('ea-add-invite', 'Account: send an invitation (default)', D), ('ea-add-password', 'Account: set a password now', D),
                                    ('ea-add-existing', 'The email belongs to an existing user', D), ('ea-add-refusals', 'Refusals', D)]),
        ('The employee list', '', [('ea-list', 'Account column and Resend', D), ('ea-messages', 'Messages after saving', D)]),
        ('The invitation', '', [('ea-email', 'The email the employee gets', D)]),
        ('Switches and break alerts', '', [('ea-features', 'Features page: two new switches', D), ('ea-notif-settings', 'Who gets the long-break alert', D),
                                           ('ea-app-escalation', 'The company admin gets the alert', P)]),
    ])
