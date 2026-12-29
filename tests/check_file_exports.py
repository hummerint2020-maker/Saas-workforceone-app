"""Every file to download keeps an iPhone in the app (3.31.210).

On an iPhone a file opened from the installed app replaces it, with no way back. assets/js/files.js opens it in the share sheet instead,
for the actions in Support\\Download::FILES. This finds every function that sends a file to save (Download::send(), or an
"attachment" header) and fails when it is not known here, or its action is not in FILES.

A new export: add its action to Download::FILES, and its function to SENDERS below.
Usage: python3 tests/check_file_exports.py
"""
import glob, os, re, sys

os.chdir(os.path.join(os.path.dirname(os.path.dirname(os.path.abspath(__file__))), 'workforce-one'))
# function that sends a file => the actions that reach it
SENDERS = {
    'schedule_pdf': ['ews_schedule_pdf'], 'employee_details_export': ['ews31_employee_details_export'], 'att_sample': ['ews31_att_sample'],
    'employees_template': ['ews31_employees_template'],
    'whatsapp_log_export': ['ews_whatsapp_log_export'], 'corrections_export': ['ews_corrections_export'], 'settings_overview_export': ['ews_settings_export'],
    'org_export': ['ews_org_export'], 'admin_time_csv': ['ews31_time_csv'], 'admin_requests_export': ['ews31_requests_export'], 'task_file': ['ews_task_file'],
    'payroll_send_pdf': ['ews_payroll_pdf', 'ews_payslip_pdf'], 'payroll_export': ['ews_payroll_export'], 'poll_export': ['ews_poll_export'],
    'announce_export_action': ['ews_announce_export'], 'report_xlsx': ['ews31_report_xlsx'], 'report_download': ['ews31_report_download'],
    'office_days_export': ['ews_office_days_export'],
    'dw_payout_pdf': ['ews_dw_payout_pdf'], 'dw_export': ['ews_dw_export'],
}
# A photo, shown by the page's own viewer (data-wfo-photo); saved only when it is a kind the browser cannot show.
SHOWN = {'correction_photo'}
FILE = re.compile(r'Download::send\(|Content-Disposition\s*:\s*attachment', re.I)
FN = re.compile(r'function\s+&?(\w+)\s*\(')
found, bad = set(), []
for p in sorted(glob.glob('includes/**/*.php', recursive=True) + glob.glob('src/**/*.php', recursive=True) + ['employee-schedule-manager.php']):
    if p.endswith('src/Support/Download.php'):
        continue
    s = open(p, encoding='utf-8').read()
    for m in FILE.finditer(s):
        before = [f for f in FN.finditer(s, 0, m.start()) if f[1]]
        name = before[-1][1] if before else '?'
        found.add(name)
        if name not in SENDERS and name not in SHOWN:
            bad.append('%s:%d %s() sends a file: add its action to Download::FILES and the function to SENDERS (else an iPhone is stuck on it)' % (p, s.count('\n', 0, m.start()) + 1, name))
listed = set(re.findall(r"'(\w+)'", re.search(r'const FILES = \[(.*?)\];', open('src/Support/Download.php', encoding='utf-8').read(), re.S)[1]))
known = {a for v in SENDERS.values() for a in v}
bad += ['%s is not in Download::FILES' % a for a in sorted(known - listed)] + ['%s is in Download::FILES and nothing sends it' % a for a in sorted(listed - known)]
bad += ['%s() no longer sends a file' % f for f in sorted((set(SENDERS) | SHOWN) - found)]
print('\n'.join(bad) if bad else 'OK: %d kinds of file, all of them open over the page on an iPhone' % len(listed))
sys.exit(1 if bad else 0)
