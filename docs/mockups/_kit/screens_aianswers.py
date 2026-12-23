"""AI on reports: answers that say what stands out (3.31.201, docs/tasks/ai-answers.md).

What changes on screen in the Report Center's "Ask about the reports" box: the direct answer stands first, in bold, and up to three
short points under it say who or what stands out and how it compares with before. When the AI's words cannot be used, the plugin's
own sentences take their place, over the same table. Made-up names; today in the screens: Thursday 10 December 2026.
"""
import os, sys
sys.path.insert(0, os.path.dirname(os.path.abspath(__file__)))
from build import T, esc, icon, app_page, write, gallery, Build
from screens_aireports import report_head, MGR, RAIL
from screens_aireports2 import ask, table

F = 'ai-answers'
CSS = 'ai-answers.css'
STYLE = """
.wfo-ai-text.is-lead{font-size:15px;font-weight:600}
.wfo-ai-points{margin:0;padding:0;list-style:none;display:flex;flex-direction:column;gap:6px;max-width:75ch;font-size:14px;line-height:1.7;color:#1f2440}
.wfo-ai-points li{position:relative;margin:0;padding-inline-start:16px}
.wfo-ai-points li::before{content:"";position:absolute;inset-inline-start:2px;top:.72em;width:6px;height:6px;border-radius:50%;background:#5b3fd9}
"""


def answer(lead, points, tbl, own=False):
    label = T('حُجب شرح الذكاء الاصطناعي لأنه تضمّن رقماً غير موجود في التقرير. الكلام أعلاه والأرقام أدناه من البرنامج نفسه.',
              "The AI's explanation was withheld: it had a number that is not in the report. The words above and the numbers below are the plugin's own.") if own else \
        T('Gemini كتب الكلام ده من الأرقام دي. ممكن يغلط.', 'Written by Gemini from these numbers. It can be wrong.')
    ul = '<ul class="wfo-ai-points">%s</ul>' % ''.join('<li>%s</li>' % esc(p) for p in points) if points else ''
    return '<div class="wfo-ai-a%s"><p class="wfo-ai-text is-lead">%s</p>%s<p class="wfo-ai-label">%s %s</p>%s</div>' % (
        ' is-withheld' if own else '', esc(lead), ul, icon('alert' if own else 'sparkle', 14, 2), esc(label), tbl)


def totals():
    tbl = table([T('المقياس', 'Measure'), T('الفترة دي', 'This period')],
                [[esc(T('نسبة الحضور', 'Attendance rate')), '96%'], [esc(T('متأخر', 'Late')), '20'], [esc(T('غياب', 'Absent')), '8'], [esc(T('مدة التأخير', 'Time late')), esc(T('10 ساعات و15 دقيقة', '10 h 15 min'))]], num_cols=(1,))
    return [(T('نسبة الحضور الشهر ده كام؟', 'What is the attendance rate this month?'), answer(
        T('نسبة الحضور ٩٦٪ في ١–١٠ ديسمبر ٢٠٢٦، أقل من نفس الأيام في نوفمبر (٩٨٪).', 'Attendance is 96% in 1–10 December 2026, down from 98% in the same days of November.'),
        [T('العمليات أقل قسم (٩١٪)، والمخازن الأعلى (٩٨٪).', 'Operations is the lowest department (91%); Stores is the highest (98%).'),
         T('أضعف يوم كان الاتنين ٧ ديسمبر (٩١٪).', 'The weakest day was Monday 7 December (91%).'),
         T('التأخير ٢٠ مرة، مجموعها ١٠ ساعات و١٥ دقيقة.', 'There were 20 late arrivals, 10 h 15 min in all.')], tbl))]


def own():
    tbl = table([T('الموظف', 'Employee'), T('القسم', 'Department'), T('مرات التأخير', 'Late'), T('مدة التأخير', 'Time late')],
                [[esc(T('كريم ناجي', 'Karim Nagi')), esc(T('المبيعات', 'Sales')), '5', esc(T('4 ساعات و6 دقايق', '4 h 6 min'))],
                 [esc(T('عمر حسن', 'Omar Hassan')), esc(T('المبيعات', 'Sales')), '5', esc(T('ساعتين و7 دقايق', '2 h 7 min'))],
                 [esc(T('سارة عادل', 'Sara Adel')), esc(T('المبيعات', 'Sales')), '4', esc(T('ساعة و24 دقيقة', '1 h 24 min'))]], num_cols=(2, 3))
    return [(T('مين اتأخر أكتر من مرتين الشهر ده؟', 'Who was late more than twice this month?'), answer(
        T('٣ موظفين من ٢٣ اتأخروا أكتر من مرتين في الفترة ١–١٠ ديسمبر ٢٠٢٦.', '3 of 23 employees were late more than 2 times in 1–10 December 2026.'),
        [T('الأكتر: كريم ناجي (٥ مرات، ٤ ساعات و٦ دقايق)، عمر حسن (٥ مرات، ساعتين و٧ دقايق)، سارة عادل (٤ مرات، ساعة و٢٤ دقيقة).',
           'Most: Karim Nagi (5 times, 4 h 6 min), Omar Hassan (5 times, 2 h 7 min), Sara Adel (4 times, 1 h 24 min).'),
         T('واللي عنده غياب كمان: كريم ناجي (يوم واحد).', 'Also with absences: Karim Nagi (1 day).')], tbl, own=True))]


def page(qa):
    def make():
        return app_page(T('التقارير', 'Reports'), report_head() + ask(qa()), active='reports', feature_css=CSS, who=MGR, rail=RAIL)
    return make


def build():
    d = os.path.join(Build.out, F)
    os.makedirs(d, exist_ok=True)
    for name, base in ((CSS, 'ai-reports-2.css'), (CSS.replace('.css', '-rtl.css'), 'ai-reports-2-rtl.css')):
        prev = open(os.path.join(Build.out, 'ai-reports-2', base)).read()
        open(os.path.join(d, name), 'w').write(prev.rstrip() + '\n' + STYLE.strip() + '\n')
    write(F, 'answer-points', page(totals))
    write(F, 'answer-own', page(own))
    gallery(F, 'AI on reports: answers that say what stands out — mockups', (
        '<p>The direct answer first, then up to three short points (3.31.201, docs/tasks/ai-answers.md). Nothing else in the box changes.</p>'), [
        ('Report Center', '', [('answer-points', 'The answer, then what stands out', 'desk'),
                               ('answer-own', 'The AI\'s words could not be used: the plugin\'s own sentences', 'desk')])])
