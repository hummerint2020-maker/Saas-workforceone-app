"""AI on reports: better instructions (owner, 2026-12-12; design and answers in docs/tasks/ai-prompts.md).

What changes on screen in the Report Center's "Ask about the reports" box:
- the answer starts with the main number, in Egyptian Arabic with Arabic-Indic digits; dates and durations written by the plugin;
- the results table shows durations in words ("ساعتين و١٥ دقيقة") instead of raw minutes;
- a zero result is one plain sentence;
- a period with Ramadan days: one sentence in the answer, and a note under the table written by the plugin;
- a Franco-Arabic question is answered in Arabic;
- an unclear question gets one clarifying question; a name matching several people gets buttons (in scope only, at most 5);
- a question the reports cannot answer gets a suggestion that fills the question box.
Today in the screens: Thursday 10 December 2026.
"""
import os, sys
sys.path.insert(0, os.path.dirname(os.path.abspath(__file__)))
from build import T, esc, icon, app_page, write, gallery, Build
from screens_aireports import report_head, MGR, RAIL
from screens_aireports2 import ask, table, tag

F = 'ai-prompts'
CSS = 'ai-prompts.css'

STYLE = """
.wfo-ai-rm-note{display:flex;gap:8px;align-items:flex-start;margin:10px 0 0;padding:9px 12px;border-radius:10px;background:#fffaf0;border:1px solid #f5d9a8;color:#7a2e0e;font-size:12.5px;line-height:1.6}
.wfo-ai-clarify{margin:8px 0 0;padding:12px 14px;border-radius:12px;background:#f4f6fb;border:1px solid #dfe4f0}
.wfo-ai-clarify .wfo-ai-text{margin:0 0 4px;font-weight:600}
.wfo-ai-choices{display:flex;flex-wrap:wrap;gap:8px;margin-top:10px}
.wfo-ai-choices button{display:inline-flex;align-items:center;gap:6px;padding:7px 12px;border-radius:99px;border:1px solid #c9d2e6;background:#fff;font:inherit;font-size:13px;cursor:pointer}
.wfo-ai-choices button span{color:#667085;font-size:12px}
.wfo-ai-try{display:flex;flex-wrap:wrap;align-items:center;gap:8px;margin-top:10px;font-size:13px;color:#475467}
.wfo-ai-try button{padding:6px 12px;border-radius:99px;border:1px dashed #98a2b3;background:#fff;font:inherit;font-size:13px;cursor:pointer}
.wfo-ai-filled{outline:2px solid #b2ccff}
"""


def answer(text, tbl='', note='', foot='', link=''):
    rm = ('<p class="wfo-ai-rm-note">%s %s</p>' % (icon('sun', 14, 2), esc(note))) if note else ''
    tail = ('<div class="wfo-ai-foot"><span>%s</span><a href="#" class="ews-btn">%s %s</a></div>' % (esc(foot), esc(link), icon('arrow', 14, 2))) if foot else ''
    return ('<div class="wfo-ai-a"><p class="wfo-ai-text">%s</p><p class="wfo-ai-label">%s %s</p>%s%s%s</div>') % (
        esc(text), icon('sparkle', 14, 2), esc(T('Gemini كتب الكلام ده من الأرقام دي. ممكن يغلط.', 'Written by Gemini from these numbers. It can be wrong.')),
        tbl, rm, tail)


def clarify(text, choices=None, hint=''):
    ch = ''
    if choices:
        ch = '<div class="wfo-ai-choices">%s</div>' % ''.join('<button type="button">%s <span>· %s</span></button>' % (esc(a), esc(b)) for a, b in choices)
    h = ('<p class="wfo-ai-label">%s</p>' % esc(hint)) if hint else ''
    return '<div class="wfo-ai-a wfo-ai-clarify"><p class="wfo-ai-text">%s</p>%s%s</div>' % (esc(text), ch, h)


def suggestion(text, try_q):
    return ('<div class="wfo-ai-a is-refused"><p class="wfo-ai-text">%s</p><div class="wfo-ai-try">%s <button type="button">%s</button></div></div>') % (
        esc(text), esc(T('جرّب:', 'Try:')), esc(try_q))


# ---------------------------------------------------------------- the answers
def late_last_week():
    q = T('مين اتأخر الأسبوع اللي فات؟', 'Who was late last week?')
    a = T('٤ موظفين اتأخروا الأسبوع اللي فات (٣–٧ ديسمبر). أكترهم عمر حسن: ٣ مرات، مجموعها ساعة و١٠ دقايق. وبعده ليلى سمير مرتين، ٢٥ دقيقة.',
          '4 employees were late last week (3–7 December). The most was Omar Hassan: 3 times, 1 h 10 min in all. Next, Laila Samir twice, 25 min.')
    tbl = table([T('الموظف', 'Employee'), T('مرات التأخير', 'Times late'), T('مدة التأخير', 'Time late')],
                [[esc(T('عمر حسن', 'Omar Hassan')), T('٣', '3'), esc(T('ساعة و١٠ دقايق', '1 h 10 min'))],
                 [esc(T('ليلى سمير', 'Laila Samir')), T('٢', '2'), esc(T('٢٥ دقيقة', '25 min'))],
                 [esc(T('كريم عادل', 'Karim Adel')), T('١', '1'), esc(T('١٥ دقيقة', '15 min'))],
                 [esc(T('سارة نبيل', 'Sara Nabil')), T('١', '1'), esc(T('٥ دقايق', '5 min'))]], num_cols=(1, 2))
    return [(q, answer(a, tbl, foot=T('٤ من ٤', '4 of 4'), link=T('افتح التقرير', 'Open the report')))]


def zero():
    q = T('مين اتأخر النهارده؟', 'Who was late today?')
    a = T('محدش اتأخر النهارده.', 'Nobody was late today.')
    q2 = T('مين مسجلش انصراف امبارح؟', 'Who missed a sign-out yesterday?')
    a2 = T('كل الموظفين سجلوا انصراف امبارح.', 'Everyone signed out yesterday.')
    return [(q, answer(a)), (q2, answer(a2))]


def ramadan():
    q = T('إجمالي التأخير الشهر اللي فات قد إيه؟', 'How much lateness was there last month?')
    a = T('إجمالي التأخير في مارس ٢٠٢٧ كان ١٨ ساعة و٤٠ دقيقة، في ٥٢ مرة. الشهر فيه ٧ أيام شغل في رمضان، والتأخير فيها محسوب من مواعيد رمضان.',
          'Total lateness in March 2027 was 18 h 40 min, over 52 times. The month has 7 working days in Ramadan, where lateness is counted from the Ramadan hours.')
    tbl = table([T('المقياس', 'Measure'), T('القيمة', 'Value')],
                [[esc(T('مرات التأخير', 'Times late')), T('٥٢', '52')], [esc(T('مدة التأخير', 'Time late')), esc(T('١٨ ساعة و٤٠ دقيقة', '18 h 40 min'))],
                 [esc(T('نسبة الحضور', 'Attendance rate')), T('٩٤٪', '94%')]], num_cols=(1,))
    note = T('الفترة فيها ٧ أيام شغل في رمضان: التأخير والانصراف المبكر فيها محسوبين من مواعيد رمضان، للي عندهم مواعيد رمضان.',
             'The period has 7 Ramadan working days: lateness and early leave on them are counted from the Ramadan hours, where they apply.')
    return [(q, answer(a, tbl, note=note))]


def franco():
    q = 'meen et2akhar aktar men 3 marrat el shahr da?'
    a = T('٢ اتأخروا أكتر من ٣ مرات الشهر ده (١–١٠ ديسمبر): عمر حسن ٥ مرات، وكريم عادل ٤ مرات.',
          '2 were late more than 3 times this month (1–10 December): Omar Hassan 5 times and Karim Adel 4 times.')
    tbl = table([T('الموظف', 'Employee'), T('مرات التأخير', 'Times late'), T('مدة التأخير', 'Time late')],
                [[esc(T('عمر حسن', 'Omar Hassan')), T('٥', '5'), esc(T('ساعتين و٥ دقايق', '2 h 5 min'))],
                 [esc(T('كريم عادل', 'Karim Adel')), T('٤', '4'), esc(T('ساعة', '1 h'))]], num_cols=(1, 2))
    return [(q, answer(a, tbl))]


def clarify_period():
    q = T('مين غاب يوم الخميس؟', 'Who was absent on Thursday?')
    c = T('تقصد الخميس اللي فات (٣ ديسمبر)، ولا النهارده الخميس ١٠ ديسمبر؟', 'Do you mean last Thursday (3 December), or today, Thursday 10 December?')
    return [(q, clarify(c, hint=T('رد في الخانة تحت.', 'Reply in the box below.')))]


def clarify_name():
    q = T('أحمد اتأخر كام مرة الشهر ده؟', 'How many times was Ahmed late this month?')
    c = T('فيه ٣ موظفين في قسمك اسمهم «أحمد». تقصد مين؟', '3 employees in your department are called "Ahmed". Which one?')
    ch = [(T('أحمد سامي', 'Ahmed Samy'), T('المبيعات', 'Sales')), (T('أحمد فؤاد', 'Ahmed Fouad'), T('المبيعات', 'Sales')),
          (T('أحمد عبد الله', 'Ahmed Abdallah'), T('المبيعات · فريق القاهرة', 'Sales · Cairo team'))]
    q2 = T('محمد غاب كام يوم؟', 'How many days was Mohamed absent?')
    c2 = T('فيه ٨ موظفين اسمهم «محمد». اكتب الاسم كامل.', '8 employees are called "Mohamed". Write the full name.')
    return [(q, clarify(c, ch, T('مش هيتحسب سؤال جديد.', 'This does not count as a new question.'))), (q2, clarify(c2))]


def suggest():
    q = T('ليه المبيعات دايمًا بيتأخروا؟', 'Why is Sales always late?')
    a = T('مقدرش أعرف السبب من التقارير. بس أقدر أقولك مين اتأخر وقد إيه.', 'I can\'t tell the reason from the reports, but I can tell you who was late and by how much.')
    t = T('مين في المبيعات اتأخر أكتر من ٣ مرات الشهر ده؟', 'Who in Sales was late more than 3 times this month?')
    return [(q, suggestion(a, t))]


def page(qa):
    def make():
        return app_page(T('التقارير', 'Reports'), report_head() + ask(qa()) + '<div class="wfo-ai-ghost">%s</div>' % esc(T('… باقي التقرير زي ما هو', '… the rest of the report as today')),
                        active='reports', feature_css=CSS, who=MGR, rail=RAIL)
    return make


def phone():
    def make():
        return app_page(T('التقارير', 'Reports'), ask(clarify_name()), active='reports', feature_css=CSS, who=MGR, rail=RAIL)
    return make


def write_css():
    d = os.path.join(Build.out, F)
    os.makedirs(d, exist_ok=True)
    base_dir = os.path.join(Build.out, 'ai-reports-2')
    for name, base in ((CSS, 'ai-reports-2.css'), (CSS.replace('.css', '-rtl.css'), 'ai-reports-2-rtl.css')):
        prev = open(os.path.join(base_dir, base)).read() if os.path.exists(os.path.join(base_dir, base)) else ''
        open(os.path.join(d, name), 'w').write(prev.rstrip() + '\n' + STYLE.strip() + '\n')


def build():
    write_css()
    D, P = 'desk', 'phone'
    for slug, make in (('ask-answer-first', page(late_last_week)), ('ask-zero', page(zero)), ('ask-ramadan', page(ramadan)),
                       ('ask-franco', page(franco)), ('ask-clarify-period', page(clarify_period)), ('ask-clarify-name', page(clarify_name)),
                       ('ask-suggestion', page(suggest)), ('ask-phone', phone())):
        write(F, slug, make)
    gallery(F, 'AI on reports: better instructions — mockups', (
        '<p><b>Owner (2026-12-12):</b> one release, part of the existing AI switches. Answers in Egyptian Arabic with Arabic-Indic digits; '
        'the first sentence gives the main number; dates and durations written by the plugin (the table too: durations in words); a zero '
        'result in one sentence; a Ramadan note under the table; Franco-Arabic answered in Arabic; one clarifying question when a question '
        'is unclear; several people with the same name: buttons (in scope only, at most 5; a choice is not a new question); no period means '
        'this month; a suggestion fills the question box.</p>'), [
        ('Report Center', '', [('ask-answer-first', 'The answer starts with the number; durations in words in the table', D),
                               ('ask-zero', 'A zero result: one plain sentence', D),
                               ('ask-ramadan', 'A period with Ramadan days: a sentence and a note under the table', D),
                               ('ask-franco', 'A Franco-Arabic question, answered in Arabic', D),
                               ('ask-clarify-period', 'An unclear day: one clarifying question', D),
                               ('ask-clarify-name', 'Several people with the same name: buttons; more than 5: write the full name', D),
                               ('ask-suggestion', 'A question the reports cannot answer: a suggestion that fills the box', D),
                               ('ask-phone', 'The name buttons on a phone', P)])])
