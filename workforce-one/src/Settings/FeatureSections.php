<?php
namespace WorkforceOne\Settings;

if (!defined('ABSPATH')) exit;

/**
 * The sections of Feature Configuration (3.31.184, docs/tasks/features-safety.md): for each, the form fields it owns, who may save
 * it, the options it writes, and (for 3.31.185) its card and tab. A post that names a section is stripped to that section's fields
 * and saves only it; the page's full post (no section) saves everything as before.
 *
 * Pure: no WordPress calls.
 */
final class FeatureSections
{
    /** Tabs of the page (3.31.185). */
    public const TABS = ['attendance' => 'Attendance', 'requests' => 'Requests & approvals', 'schedules' => 'Schedules',
        'app' => 'The app', 'people' => 'People & messages', 'reports' => 'Reports & AI'];

    /** Who may save a section: settings = ews_manage_settings, admin = manage_options, week_lock = ews_week_lock_override, network = a super admin on a network. */
    public const CAPS = ['settings', 'admin', 'week_lock', 'network'];

    /** Fields every post carries besides the section's own. */
    public const FORM = ['_wpnonce', '_wp_http_referer', 'action', 'section', 'format', 'confirm_dependents', 'rev'];

    /** The classic page's hidden "*_present" fields at the top of its form (templates/admin/features.php); each belongs to one section. */
    public const PAGE_HIDDEN = ['corrections_present', 'daily_workers_present', 'office_minimum_present', 'week_lock_present', 'attendance_cards_present',
        'leave_type_present', 'att_page_cards_present', 'evidence_present', 'offline_present', 'org_present', 'my_approvals_present', 'app_api_present',
        'substitutes_present', 'advances_present', 'hr_letters_present', 'health_present', 'system_messages_present', 'skeleton_present', 'dark_mode_present', 'insights_pulse_present', 'attendance_compact_present', 'attendance_hide_days_present', 'requests_waiting_first_present', 'approvals_overdue_first_present'];

    /**
     * A refused save's section and the fields to mark (3.31.185: the page marks them in red). [] fields: nothing on the page to mark.
     * Every code FeatureSettings::errorMessage knows is here (unit test).
     */
    public const ERROR_FIELDS = [
        'om_min' => ['office_minimum', ['om_min']], 'om_day' => ['office_minimum', ['om_days']], 'om_team' => ['office_minimum', ['om_teams']],
        'om_statuses' => ['office_minimum', ['om_statuses']], 'om_time' => ['office_minimum', ['om_reminder_time']],
        'om_mgr_min' => ['office_minimum', ['om_mgr_min']], 'om_mgr_day' => ['office_minimum', ['om_mgr_days']], 'om_dept' => ['office_minimum', []],
        'wl_day' => ['week_lock', ['wl_cutoff_day']], 'wl_time' => ['week_lock', ['wl_cutoff_time']],
        'sc_reason_min' => ['schedule_change', ['sc_reason_min']], 'sc_max_days' => ['schedule_change', ['sc_max_days']],
        'sc_past_days' => ['schedule_change', ['sc_past_days']], 'sc_expire_days' => ['schedule_change', ['sc_expire_days']],
        'sc_statuses' => ['schedule_change', ['sc_statuses']], 'sc_my_approvals' => ['schedule_change', ['sc_enabled']],
        'occ_bad_key' => ['occasions', ['occ_active']], 'occ_bad_mode' => ['occasions', ['occ_mode']], 'occ_bad_date' => ['occasions', ['occ_until', 'occ_founded']],
        'occ_until_past' => ['occasions', ['occ_until']], 'occ_founded_future' => ['occasions', ['occ_founded']], 'occ_text_long' => ['occasions', ['occ_text']],
        'sp_days' => ['schedule_planner', ['sp_office_days']], 'sp_key' => ['schedule_planner', ['sp_gemini_key']], 'sp_sodium' => ['schedule_planner', ['sp_gemini_key']],
        'ai_provider' => ['ai_reports', ['ai_report_provider']], 'ai_groq_key' => ['ai_reports', ['ai_groq_key']], 'ai_groq_storage' => ['ai_reports', ['ai_groq_key']],
        'ai_groq_required' => ['ai_reports', ['ai_groq_key']], 'ai_limits' => ['ai_reports', ['ai_per_user_day', 'ai_site_day']], 'ai_hour' => ['ai_reports', ['ai_summary_hour']],
        'lf_months' => ['leave_files', ['lf_months']], 'lf_exposed' => ['leave_files', ['leave_files_enabled']], 'lf_table' => ['leave_files', []], 'an_table' => ['announcements', []], 'jr_table' => ['journey', []], 'od_table' => ['office_days', []], 'll_table' => ['leave_limits', []], 'll_proxy' => ['leave_limits', []],
        'offline_mode_needs' => ['offline_mode', ['offline_mode_enabled']], 'offline_mode_table' => ['offline_mode', []],
        'offline_mode_numbers' => ['offline_mode', ['offline_mode_delay', 'offline_mode_cap']],
        'wa_key' => ['whatsapp', ['wa_key']], 'wa_storage' => ['whatsapp', ['wa_key']], 'wa_required' => ['whatsapp', ['wa_key']], 'wa_account' => ['whatsapp', ['wa_account']],
        'wa_key_refused' => ['whatsapp', ['wa_key']], 'wa_scope' => ['whatsapp', ['wa_key']], 'wa_not_active' => ['whatsapp', ['wa_account']],
        'wa_unreachable' => ['whatsapp', []], 'wa_no_number' => ['whatsapp', []], 'wa_table' => ['whatsapp', []],
        'wa_approve_needs_wa' => ['whatsapp', ['wa_approve_leave']], 'wa_approve_limits' => ['whatsapp', ['wa_approve_max_days', 'wa_approve_daily', 'wa_approve_hours']],
        'wa_limits' => ['whatsapp', ['wa_person_daily', 'wa_person_hourly', 'wa_site_daily', 'wa_site_per_minute', 'wa_warmup_days', 'wa_warmup_daily', 'wa_notify_ttl_hours', 'wa_alert_failed_daily']],
        'wa_quiet' => ['whatsapp', ['wa_quiet_from', 'wa_quiet_until']],
        'early_leave_monthly' => ['early_leave', ['early_leave_monthly']],
        'ramadan_first' => ['ramadan', ['ramadan_first']], 'ramadan_last' => ['ramadan', ['ramadan_last']], 'ramadan_length' => ['ramadan', ['ramadan_first', 'ramadan_last']],
        'ramadan_started' => ['ramadan', ['ramadan_first', 'ramadan_last']], 'ramadan_busy' => ['ramadan', ['ramadan_enabled']],
        'nonce' => ['', []], 'section_unknown' => ['', []], 'section_forbidden' => ['', []], 'section_missing' => ['', []], 'section_confirm' => ['', []],
        'section_offline_admin' => ['', []], 'section_stale' => ['', []], 'uninstall_confirm' => ['uninstall', ['delete_data_confirm']],
    ];

    /**
     * Words the page's search finds a card by, besides its own text (3.31.185): its Arabic name and common words in both languages
     * (about 15 cards are English only, so in Arabic they are found by these).
     */
    public const SEARCH = [
        'tasks' => 'المهام مهمة تاسك tasks to-do', 'corrections' => 'تصحيح الحضور تصحيح نسيت البصمة corrections fix sign in out',
        'attendance_cards' => 'كروت الحضور attendance cards', 'leave_type' => 'نوع الإجازة الإجازات leave type',
        'attendance_compact' => 'صفحة الحضور ترتيب مختصر attendance page compact layout',
        'requests_waiting_first' => 'طلباتي المنتظر أولا my requests waiting first history balance',
        'approvals_overdue_first' => 'موافقاتي المتأخر أولا آخر قراراتي my approvals overdue first last decisions',
        'attendance_hide_days' => 'صفحة الحضور إخفاء صف الأيام تحديد الفرع attendance page hide row of days set branch', 'att_page_cards' => 'كروت صفحة الحضور attendance page cards', 'my_approvals' => 'موافقاتي طلباتي الموافقات الإجازات my approvals my requests leave return holidays',
        'hub_reports' => 'تقارير مركز الطلبات hub reports', 'advances' => 'السلف سلفة مرتب advances salary loan',
        'hr_letters' => 'خطابات HR خطاب شهادة letters certificate', 'occasions' => 'المناسبات عيد ميلاد تورتة occasions birthday cake founding',
        'app_api' => 'واجهة التطبيق API التطبيق app api refresh', 'health' => 'صحة النظام الأداء system health performance',
        'skeleton' => 'تحميل الصفحات هيكل skeleton loading', 'dark_mode' => 'الوضع الداكن الليلي dark mode night theme', 'insights_pulse' => 'مؤشرات الحضور الشكل الجديد attendance insights pulse ring', 'system_messages' => 'رسائل النظام system messages',
        'substitutes' => 'البدلاء بديل substitutes replacement', 'signin_attempts' => 'محاولات الحضور المرفوضة دليل refused sign in attempts evidence offline',
        'office_minimum' => 'الحد الأدنى للمكتب المكتب أقسام office minimum departments managers', 'ai_reports' => 'الذكاء الاصطناعي التقارير جيميني جروك ai reports gemini groq',
        'announcements' => 'إعلانات الشركة إعلان تعميم announcements news company notice',
        'journey' => 'رحلة الموظف موظف جديد أول يوم قائمة خطوات مغادرة موظف آخر يوم استقالة employee journey onboarding new hire first day checklist offboarding leaving last day',
        'office_days' => 'أيام المكتب تعويض تأخير تقرير ريبورت office days report owed make up',
        'leave_limits' => 'حد الغياب حد الإجازات أيام مقفولة عدد الغائبين إجازة leave limit most people away closed days blackout',
        'leave_files' => 'مرفقات الإجازات ملفات طبية leave attachments files medical', 'whatsapp' => 'واتساب واتس رسائل whatsapp messages notifications',
        'schedule_planner' => 'مخطط الجدول تخطيط الجدول جيميني schedule planner gemini', 'week_lock' => 'قفل الأسبوع قفل week lock cutoff',
        'schedule_change' => 'طلبات تغيير الجدول تغيير الجدول schedule change requests hr', 'daily_workers' => 'العمالة اليومية يومية daily workers',
        'presence' => 'طبقة التواجد التواجد QR كيو ار presence qr verification', 'breaks' => 'البريكات بريك استراحة breaks',
        'early_leave' => 'الانصراف المبكر انصراف بدري early leave', 'face' => 'التحقق بالوش الوش الوجه بصمة الوجه face verification photo',
        'offline_screen' => 'شاشة مفيش نت بدون نت أوف لاين offline screen no internet', 'offline_mode' => 'وضع الأوف لاين أوفلاين بدون نت offline mode',
        'org_chart' => 'الهيكل التنظيمي المديرين organization chart org رفع الموظفين إكسل import excel file', 'splash' => 'شاشة البداية سبلاش splash screen pwa logo',
        'recognition' => 'التقدير والشكر شكر تقدير recognition kudos', 'branches' => 'الفروع فرع branches locations',
        'overtime' => 'الأوفرتايم الوقت الإضافي تسجيل الحضور بدري overtime early sign in', 'confirm' => 'رسائل التأكيد تأكيد confirmation dialogs',
        'ramadan' => 'رمضان مواعيد رمضان الصيام هجري ramadan hours fasting hijri',
        'privacy' => 'الخصوصية الاحتفاظ بالبيانات الموقع privacy data retention location', 'uninstall' => 'مسح كل البيانات حذف البلجن delete all data uninstall',
    ];

    /** Field-name prefixes owned by one section (WhatsApp's limits are named after WhatsAppSettings::BOUNDS). */
    public const PREFIXES = ['wa_' => 'whatsapp'];

    /**
     * key => card (its id on the page), tab, label, fields (POST names; arrays by their base name), required (absent: the post is
     * refused, nothing is reset), cap, options (written by the section), audited (those with an Audit Log row of their own; the others
     * get a generic "before → after" row on a section save), dependents (another section that goes off with it: [section, own switch]).
     */
    private const ALL = [
        'tasks' => ['card' => 'ews-tasks', 'tab' => 'people', 'label' => 'Tasks', 'fields' => ['tasks_enabled'], 'required' => [],
            'options' => ['ews_feature_tasks']],
        'corrections' => ['card' => 'ews-corrections', 'tab' => 'attendance', 'label' => 'Attendance Corrections',
            'fields' => ['corrections_present', 'corrections_enabled'], 'required' => ['corrections_present'],
            'options' => ['ews_feature_corrections'], 'dependents' => [['offline_mode', 'corrections_enabled']]],
        'attendance_cards' => ['card' => 'ews-attendance-cards', 'tab' => 'attendance', 'label' => 'Attendance cards',
            'fields' => ['attendance_cards_present', 'attendance_cards_enabled'], 'required' => ['attendance_cards_present'],
            'options' => ['ews_feature_attendance_cards']],
        'leave_type' => ['card' => 'ews-leave-type', 'tab' => 'requests', 'label' => 'Leave type',
            'fields' => ['leave_type_present', 'leave_type_enabled'], 'required' => ['leave_type_present'],
            'options' => ['ews_feature_leave_type'], 'audited' => ['ews_feature_leave_type']],
        'att_page_cards' => ['card' => 'ews-attendance-page-cards', 'tab' => 'attendance', 'label' => 'Attendance page cards',
            'fields' => ['att_page_cards_present', 'att_page_cards'], 'required' => ['att_page_cards_present'],
            'options' => ['ews_attendance_page_cards'], 'audited' => ['ews_attendance_page_cards']],
        'attendance_compact' => ['card' => 'ews-attendance-compact', 'tab' => 'attendance', 'label' => 'Attendance page layout',
            'fields' => ['attendance_compact_present', 'attendance_compact_enabled'], 'required' => ['attendance_compact_present'],
            'options' => ['ews_feature_attendance_compact'], 'audited' => ['ews_feature_attendance_compact']],
        'attendance_hide_days' => ['card' => 'ews-attendance-hide-days', 'tab' => 'attendance', 'label' => 'Attendance page: row of days',
            'fields' => ['attendance_hide_days_present', 'attendance_hide_days_enabled'], 'required' => ['attendance_hide_days_present'],
            'options' => ['ews_feature_attendance_hide_days'], 'audited' => ['ews_feature_attendance_hide_days']],
        'my_approvals' => ['card' => 'ews-my-approvals', 'tab' => 'requests', 'label' => 'My approvals and My requests',
            'fields' => ['my_approvals_present', 'my_approvals_enabled', 'my_requests_leave_present', 'my_requests_leave_enabled', 'leave_page_enabled',
                'leave_return_present', 'leave_return_enabled', 'leave_holidays_present', 'leave_holidays_enabled',
                'my_requests_cx_balance_present', 'my_requests_cx_balance_enabled'],
            'required' => ['my_approvals_present'],
            'options' => ['ews_feature_my_approvals', 'ews_feature_my_requests_leave', 'ews_feature_leave_page', 'ews_feature_leave_return',
                'ews_feature_leave_holidays', 'ews_feature_my_requests_cx_balance'],
            'audited' => ['ews_feature_my_requests_leave', 'ews_feature_leave_page', 'ews_feature_leave_return', 'ews_feature_leave_holidays', 'ews_feature_my_requests_cx_balance'],
            'dependents' => [['schedule_change', 'my_approvals_enabled']]],
        'requests_waiting_first' => ['card' => 'ews-requests-waiting-first', 'tab' => 'requests', 'label' => 'My requests, waiting first',
            'fields' => ['requests_waiting_first_present', 'requests_waiting_first_enabled'], 'required' => ['requests_waiting_first_present'],
            'options' => ['ews_feature_requests_waiting_first'], 'audited' => ['ews_feature_requests_waiting_first']],
        'approvals_overdue_first' => ['card' => 'ews-approvals-overdue-first', 'tab' => 'requests', 'label' => 'My approvals, overdue first',
            'fields' => ['approvals_overdue_first_present', 'approvals_overdue_first_enabled'], 'required' => ['approvals_overdue_first_present'],
            'options' => ['ews_feature_approvals_overdue_first'], 'audited' => ['ews_feature_approvals_overdue_first']],
        'hub_reports' => ['card' => 'ews-hub-reports', 'tab' => 'requests', 'label' => 'Requests Hub reports',
            'fields' => ['hub_reports_present', 'hub_reports_enabled'], 'required' => ['hub_reports_present'],
            'options' => ['ews_feature_hub_reports'], 'audited' => ['ews_feature_hub_reports']],
        'advances' => ['card' => 'ews-advances', 'tab' => 'requests', 'label' => 'Salary advances',
            'fields' => ['advances_present', 'advances_enabled', 'advance_months_salary', 'advance_max_amount', 'advance_max_instalments',
                'advance_min_service', 'advance_max_moves', 'advance_one_open'],
            'required' => ['advances_present', 'advance_months_salary', 'advance_max_amount', 'advance_max_instalments', 'advance_min_service', 'advance_max_moves'],
            'options' => ['ews_feature_advances', 'ews_advance_settings']],
        'hr_letters' => ['card' => 'ews-hr-letters', 'tab' => 'requests', 'label' => 'HR letters',
            'fields' => ['hr_letters_present', 'hr_letters_enabled', 'hl_languages', 'hl_addressee_ar', 'hl_addressee_en', 'hl_currency_ar', 'hl_currency_en', 'hl_other', 'hl_one_open'],
            'required' => ['hr_letters_present', 'hl_addressee_ar', 'hl_addressee_en', 'hl_currency_ar', 'hl_currency_en'],
            'options' => ['ews_feature_hr_letters', 'ews_hr_letters']],
        'occasions' => ['card' => 'ews-occasions', 'tab' => 'people', 'label' => 'Occasions',
            'fields' => ['occasions_present', 'occasions_enabled', 'occ_active', 'occ_mode', 'occ_until', 'occ_founded', 'occ_kiosk', 'occ_birthdays',
                'occ_people', 'occ_cake_self', 'occ_cake_everyone', 'occ_text'],
            'required' => ['occasions_present', 'occ_mode'], 'options' => ['ews_feature_occasions', 'ews_occasions'],
            'audited' => ['ews_feature_occasions', 'ews_occasions']],
        'app_api' => ['card' => 'ews-app-api', 'tab' => 'app', 'label' => 'App API',
            'fields' => ['app_api_present', 'app_api_enabled', 'api_refresh_safe'], 'required' => ['app_api_present'],
            'options' => ['ews_feature_app_api', 'ews_feature_api_refresh_safe']],
        'health' => ['card' => 'ews-system-health', 'tab' => 'reports', 'label' => 'System health', 'cap' => 'network',
            'fields' => ['health_present', 'health_enabled', 'health_sample_rate', 'health_retention_days'],
            'required' => ['health_present', 'health_sample_rate', 'health_retention_days'],
            'options' => ['ews_feature_health', 'ews_health_sample_rate', 'ews_health_retention_days'], 'audited' => ['ews_feature_health']],
        'skeleton' => ['card' => 'ews-skeleton', 'tab' => 'app', 'label' => 'Page skeleton',
            'fields' => ['skeleton_present', 'skeleton_enabled'], 'required' => ['skeleton_present'],
            'options' => ['ews_feature_skeleton'], 'audited' => ['ews_feature_skeleton']],
        'insights_pulse' => ['card' => 'ews-insights-pulse', 'tab' => 'app', 'label' => 'Attendance Insights look',
            'fields' => ['insights_pulse_present', 'insights_pulse_enabled'], 'required' => ['insights_pulse_present'],
            'options' => ['ews_feature_insights_pulse'], 'audited' => ['ews_feature_insights_pulse']],
        'dark_mode' => ['card' => 'ews-dark-mode', 'tab' => 'app', 'label' => 'Dark mode',
            'fields' => ['dark_mode_present', 'dark_mode_enabled'], 'required' => ['dark_mode_present'],
            'options' => ['ews_feature_dark_mode'], 'audited' => ['ews_feature_dark_mode']],
        'system_messages' => ['card' => 'ews-system-messages', 'tab' => 'reports', 'label' => 'System messages',
            'fields' => ['system_messages_present', 'system_messages_enabled'], 'required' => ['system_messages_present'],
            'options' => ['ews_feature_system_messages'], 'audited' => ['ews_feature_system_messages']],
        'substitutes' => ['card' => 'ews-substitutes', 'tab' => 'requests', 'label' => 'Substitutes',
            'fields' => ['substitutes_present', 'substitutes_enabled', 'substitute_manager_decides', 'substitute_on_return', 'substitute_who', 'substitute_ask'],
            'required' => ['substitutes_present', 'substitute_on_return', 'substitute_who', 'substitute_ask'],
            'options' => ['ews_feature_substitutes', 'ews_substitute_settings']],
        'signin_attempts' => ['card' => 'ews-signin-attempts', 'tab' => 'attendance', 'label' => 'Refused Sign In Attempts',
            'fields' => ['evidence_present', 'evidence_attempts', 'evidence_attempt_days', 'evidence_alert'],
            'required' => ['evidence_present', 'evidence_attempt_days', 'evidence_alert'],
            'options' => ['ews_signin_evidence'], 'audited' => ['ews_signin_evidence']],
        'office_minimum' => ['card' => 'ews-office-minimum', 'tab' => 'schedules', 'label' => 'Office minimum',
            'fields' => ['office_minimum_present', 'office_minimum_enabled', 'om_dept_present', 'om_dept', 'om_dept_own', 'om_min', 'om_days', 'om_statuses',
                'om_teams', 'om_reminder', 'om_reminder_day', 'om_reminder_time', 'om_mgr_present', 'om_mgr', 'om_mgr_min', 'om_mgr_days'],
            'required' => ['office_minimum_present', 'om_min', 'om_reminder_day', 'om_reminder_time'],
            'options' => ['ews_office_minimum', 'ews_feature_office_minimum'], 'audited' => ['ews_office_minimum', 'ews_feature_office_minimum']],
        'ai_reports' => ['card' => 'ews-ai-reports', 'tab' => 'reports', 'label' => 'AI on reports', 'cap' => 'admin',
            'fields' => ['ai_reports_present', 'ai_report_provider', 'ai_groq_key', 'ai_groq_remove', 'ai_reports_enabled', 'ai_requests_enabled',
                'ai_schedule_enabled', 'ai_summary_enabled', 'ai_per_user_day', 'ai_site_day', 'ai_summary_hour'],
            'required' => ['ai_reports_present', 'ai_per_user_day', 'ai_site_day', 'ai_summary_hour'],
            'options' => ['ews_ai_groq_key', 'ews_ai_report_provider', 'ews_feature_ai_reports', 'ews_feature_ai_summary', 'ews_ai_reports'],
            'audited' => ['ews_ai_groq_key', 'ews_ai_report_provider', 'ews_feature_ai_reports', 'ews_feature_ai_summary', 'ews_ai_reports']],
        'leave_files' => ['card' => 'ews-leave-files', 'tab' => 'requests', 'label' => 'Leave attachments', 'cap' => 'admin',
            'fields' => ['leave_files_present', 'leave_files_enabled', 'lf_months'], 'required' => ['leave_files_present', 'lf_months'],
            'options' => ['ews_feature_leave_files', 'ews_leave_files'], 'audited' => ['ews_feature_leave_files', 'ews_leave_files']],
        // The most people away on one day, and closed days (3.31.226, docs/tasks/leave-limit.md). The lists are on the Leaves page.
        'leave_limits' => ['card' => 'ews-leave-limits', 'tab' => 'requests', 'label' => 'Leave limits and closed days',
            'fields' => ['leave_limits_present', 'leave_limits_enabled'], 'required' => ['leave_limits_present'],
            'options' => ['ews_feature_leave_limits'], 'audited' => ['ews_feature_leave_limits']],
        // Announcements (3.31.205, docs/tasks/announcements.md). Who may write one is on Roles & Permissions.
        'announcements' => ['card' => 'ews-announcements', 'tab' => 'people', 'label' => 'Announcements',
            'fields' => ['announcements_present', 'announcements_enabled'], 'required' => ['announcements_present'],
            'options' => ['ews_feature_announcements'], 'audited' => ['ews_feature_announcements']],
        // Employee journey (3.31.222, docs/tasks/employee-journey.md). The lists and who is who are in the app.
        'journey' => ['card' => 'ews-journey', 'tab' => 'people', 'label' => 'Employee journey',
            'fields' => ['journey_present', 'journey_enabled'], 'required' => ['journey_present'],
            'options' => ['ews_feature_journey'], 'audited' => ['ews_feature_journey']],
        // The office days report (3.31.220, docs/tasks/office-days.md). Who sees it is on Roles & Permissions.
        'office_days' => ['card' => 'ews-office-days', 'tab' => 'reports', 'label' => 'Office days report',
            'fields' => ['office_days_present', 'office_days_enabled'], 'required' => ['office_days_present'],
            'options' => ['ews_feature_office_days'], 'audited' => ['ews_feature_office_days']],
        'whatsapp' => ['card' => 'wfo-wa', 'tab' => 'people', 'label' => 'WhatsApp notifications', 'cap' => 'admin',
            'fields' => ['whatsapp_present', 'whatsapp_enabled'], 'required' => ['whatsapp_present'],
            'options' => ['ews_whatsapp_key', 'ews_whatsapp_gateway', 'ews_whatsapp_settings', 'ews_whatsapp_approvals', 'ews_whatsapp_lid', 'ews_feature_whatsapp'],
            'audited' => ['ews_whatsapp_key', 'ews_whatsapp_gateway', 'ews_whatsapp_settings', 'ews_whatsapp_approvals', 'ews_whatsapp_lid', 'ews_feature_whatsapp']],
        'schedule_planner' => ['card' => 'ews-schedule-planner', 'tab' => 'schedules', 'label' => 'Schedule planner', 'cap' => 'admin',
            'fields' => ['schedule_planner_present', 'schedule_planner_enabled', 'sp_office_days', 'sp_prefs', 'sp_rotation', 'planner_gemini_enabled', 'sp_gemini_key', 'sp_gemini_remove'],
            'required' => ['schedule_planner_present', 'sp_office_days'],
            'options' => ['ews_feature_schedule_planner', 'ews_schedule_planner', 'ews_feature_planner_gemini', 'ews_planner_gemini_key'],
            'audited' => ['ews_feature_schedule_planner', 'ews_schedule_planner', 'ews_feature_planner_gemini', 'ews_planner_gemini_key']],
        'week_lock' => ['card' => 'ews-week-lock', 'tab' => 'schedules', 'label' => 'Week lock', 'cap' => 'week_lock',
            'fields' => ['week_lock_present', 'week_lock_enabled', 'wl_cutoff_day', 'wl_cutoff_time', 'wl_notify', 'wl_banner_title_ar', 'wl_banner_text_ar', 'wl_banner_title_en', 'wl_banner_text_en'],
            'required' => ['week_lock_present', 'wl_cutoff_day', 'wl_cutoff_time'],
            'options' => ['ews_week_lock', 'ews_feature_week_lock'], 'audited' => ['ews_week_lock', 'ews_feature_week_lock'],
            'dependents' => [['schedule_change', 'week_lock_enabled']]],
        'schedule_change' => ['card' => 'ews-schedule-change', 'tab' => 'schedules', 'label' => 'Schedule change requests', 'cap' => 'week_lock',
            'fields' => ['sc_present', 'sc_enabled', 'sc_statuses', 'sc_allow_leave', 'sc_reason_min', 'sc_max_days', 'sc_past_days', 'sc_changed_day', 'sc_expire_days', 'sc_import', 'sc_notify_on_request'],
            'required' => ['sc_present', 'sc_reason_min', 'sc_max_days', 'sc_past_days', 'sc_expire_days', 'sc_changed_day'],
            'options' => ['ews_schedule_change', 'ews_feature_schedule_change'], 'audited' => ['ews_schedule_change', 'ews_feature_schedule_change']],
        // Ramadan working hours (3.31.186, docs/tasks/ramadan-hours.md). Each shift's Ramadan times are saved in Schedule Configuration.
        'ramadan' => ['card' => 'ews-ramadan', 'tab' => 'schedules', 'label' => 'Ramadan working hours',
            'fields' => ['ramadan_present', 'ramadan_enabled', 'ramadan_first', 'ramadan_last', 'ramadan_except_present', 'ramadan_except', 'ramadan_except_dept'],
            'required' => ['ramadan_present'], 'options' => ['ews_feature_ramadan', 'ews_ramadan'], 'audited' => ['ews_feature_ramadan', 'ews_ramadan']],
        'daily_workers' => ['card' => 'ews-daily-workers', 'tab' => 'schedules', 'label' => 'Daily Workers',
            'fields' => ['daily_workers_present', 'daily_workers_enabled'], 'required' => ['daily_workers_present'],
            'options' => ['ews_feature_daily_workers']],
        'presence' => ['card' => 'ews-presence', 'tab' => 'attendance', 'label' => 'Presence Layer',
            'fields' => ['presence_qr_signin', 'presence_verification', 'presence_request_minutes'], 'required' => [],
            'options' => ['ews_presence_qr_signin', 'ews_presence_verification', 'ews_presence_request_minutes']],
        'breaks' => ['card' => 'ews-breaks', 'tab' => 'attendance', 'label' => 'Break Management',
            'fields' => ['break_enabled', 'breaks_per_day', 'break_duration', 'break_escalation', 'break_escalation_admin_present', 'break_escalation_admin_enabled'],
            'required' => ['breaks_per_day', 'break_duration', 'break_escalation'],
            'options' => ['ews_feature_breaks', 'ews_breaks_per_day', 'ews_break_duration_minutes', 'ews_break_manager_alert_minutes', 'ews_feature_break_escalation_company_admin'],
            'audited' => ['ews_feature_break_escalation_company_admin']],
        'early_leave' => ['card' => 'ews-early-leave', 'tab' => 'attendance', 'label' => 'Early Leave',
            'fields' => ['early_leave_max', 'early_leave_monthly', 'early_leave_office_only', 'early_leave_self_shown', 'early_leave_self'],
            'required' => ['early_leave_max', 'early_leave_monthly'],
            'options' => ['ews_early_leave_max_minutes', 'ews_early_leave_monthly_minutes', 'ews_early_leave_office_only', 'ews_early_leave_self']],
        'face' => ['card' => 'ews-face', 'tab' => 'attendance', 'label' => 'Face Verification for Sign In',
            'fields' => ['face_signin_enabled', 'face_signin_settings', 'evidence_photo', 'evidence_photo_days', 'evidence_photo_viewers'], 'required' => ['face_signin_settings'],
            'options' => ['ews_feature_face_signin', 'ews_face_signin_settings', 'ews_signin_evidence'], 'audited' => ['ews_signin_evidence']],
        'offline_screen' => ['card' => 'ews-offline-screen', 'tab' => 'app', 'label' => 'Installed App: Offline Screen',
            'fields' => ['offline_present', 'offline_enabled', 'offline_timeout', 'offline_schedule', 'offline_keep_note', 'offline_texts'],
            'required' => ['offline_present', 'offline_timeout'], 'options' => ['ews_offline_screen'], 'audited' => ['ews_offline_screen'],
            'dependents' => [['offline_mode', 'offline_enabled']]],
        'offline_mode' => ['card' => 'ews-offline-mode', 'tab' => 'app', 'label' => 'Installed App: Offline Mode', 'cap' => 'admin',
            'fields' => ['offline_mode_present', 'offline_mode_enabled', 'offline_mode_delay', 'offline_mode_cap'], 'required' => ['offline_mode_present'],
            'options' => ['ews_offline_mode'], 'audited' => ['ews_offline_mode']],
        'org_chart' => ['card' => 'ews-org-chart', 'tab' => 'people', 'label' => 'Organization Chart',
            'fields' => ['org_present', 'org_enabled', 'org_audience', 'org_employee_view', 'org_wide_span', 'org_title_required', 'employee_accounts_present', 'employee_accounts_enabled', 'employee_import_present', 'employee_import_enabled'],
            'required' => ['org_present', 'org_audience', 'org_employee_view', 'org_wide_span'], 'options' => ['ews_org_chart', 'ews_feature_employee_accounts', 'ews_feature_employee_import'],
            'audited' => ['ews_org_chart', 'ews_feature_employee_accounts', 'ews_feature_employee_import']],
        'splash' => ['card' => 'ews-pwa-splash', 'tab' => 'app', 'label' => 'PWA Splash Screen',
            'fields' => ['pwa_splash'], 'required' => ['pwa_splash'], 'options' => ['ews_pwa_splash_settings']],
        'recognition' => ['card' => 'ews-recognition', 'tab' => 'people', 'label' => 'Recognition & Kudos',
            'fields' => ['recognition_enabled', 'recognition_allow_kudos', 'recognition_weekly_limit_mode', 'recognition_weekly_limit'],
            'required' => ['recognition_weekly_limit_mode', 'recognition_weekly_limit'],
            'options' => ['ews_feature_recognition', 'ews_recognition_allow_kudos', 'ews_recognition_weekly_limit_mode', 'ews_recognition_weekly_limit']],
        'branches' => ['card' => 'ews-branches', 'tab' => 'schedules', 'label' => 'Branches',
            'fields' => ['branch_mode', 'branch_allow_others', 'branch_kiosk_any', 'branch_show_branch', 'branch_manager_scope'], 'required' => ['branch_mode'],
            'options' => ['ews_branch_settings'], 'audited' => ['ews_branch_settings']],
        'overtime' => ['card' => 'ews-overtime', 'tab' => 'requests', 'label' => 'Overtime Requests', 'fields' => ['overtime_enabled', 'overtime_opens_present', 'overtime_opens_sign_in'], 'required' => ['overtime_opens_present'],
            'options' => ['ews_feature_overtime', 'ews_overtime_opens_sign_in']],
        'confirm' => ['card' => 'ews-confirm', 'tab' => 'app', 'label' => 'Confirmation Dialogs', 'fields' => ['confirm_global', 'confirm_actions'], 'required' => [],
            'options' => ['ews_confirm_global', 'ews_confirmation_actions']],
        'privacy' => ['card' => 'ews-privacy', 'tab' => 'reports', 'label' => 'Privacy & Data Retention',
            'fields' => ['location_retention_days', 'face_delete_inactive'], 'required' => ['location_retention_days'],
            'options' => ['ews_location_retention_days', 'ews_face_delete_inactive']],
        // Its own card for a site administrator (owner, 2026-12-11, 3.31.185); the classic page keeps it inside Privacy (its full post).
        'uninstall' => ['card' => 'ews-uninstall', 'tab' => 'reports', 'label' => 'Delete all data when the plugin is deleted', 'cap' => 'admin',
            'fields' => ['uninstall_present', 'delete_data_on_uninstall', 'delete_data_confirm'], 'required' => ['uninstall_present'],
            'options' => ['ews_delete_data_on_uninstall'], 'audited' => ['ews_delete_data_on_uninstall']],
    ];

    /** @return array<string,array<string,mixed>> every section, with its defaults filled in */
    public static function all(): array
    {
        $out = [];
        foreach (self::ALL as $k => $s) $out[$k] = $s + ['cap' => 'settings', 'audited' => [], 'dependents' => []];
        // Value fields whose absence would reset a setting to its default (review 3.31.184): a post without them is refused.
        // Arrays are named key by key ("base[key]").
        $out['whatsapp']['required'] = array_merge($out['whatsapp']['required'], array_map(function ($k) { return 'wa_' . $k; }, array_keys(\WorkforceOne\WhatsApp\WhatsAppSettings::BOUNDS)), ['wa_quiet_from', 'wa_quiet_until']);
        $out['offline_screen']['required'] = array_merge($out['offline_screen']['required'], array_map(function ($k) { return 'offline_texts[' . $k . ']'; }, array_keys(OfflineScreen::TEXTS)));
        $out['face']['required'] = array_map(function ($k) { return 'face_signin_settings[' . $k . ']'; }, array_merge(array_keys(FeatureSettings::FACE_FIELDS), ['detector_input_size']));
        $out['splash']['required'] = array_map(function ($k) { return 'pwa_splash[' . $k . ']'; }, array_values(array_diff(array_keys(FeatureSettings::SPLASH_DEFAULTS), ['enabled'])));
        return $out;
    }

    /**
     * A refused save's section and fields to mark.
     * @return array{section:string,fields:list<string>}
     */
    public static function errorFields(string $code): array
    {
        $e = self::ERROR_FIELDS[$code] ?? ['', []];
        return ['section' => $e[0], 'fields' => $e[1]];
    }

    /**
     * Each tab's sections on, sections with a switch, and whether one needs attention (the summary on top, 3.31.185).
     * @param array<string,array{on:?bool,attention:list<mixed>}> $states section => state (on null: no switch, not counted)
     * @return array<string,array{on:int,total:int,attention:bool}>
     */
    public static function tabCounts(array $states): array
    {
        $out = array_fill_keys(array_keys(self::TABS), ['on' => 0, 'total' => 0, 'attention' => false]);
        foreach (self::all() as $k => $s) {
            $st = $states[$k] ?? null;
            if (!$st) continue;
            if ($st['on'] !== null) { $out[$s['tab']]['total']++; if ($st['on']) $out[$s['tab']]['on']++; }
            if (!empty($st['attention'])) $out[$s['tab']]['attention'] = true;
        }
        return $out;
    }

    /** @return array<string,mixed>|null */
    public static function get(string $key): ?array
    {
        return self::all()[$key] ?? null;
    }

    /** The section that owns a POST field ('' = none). */
    public static function ownerOf(string $field): string
    {
        $base = strstr($field, '[', true);
        $base = $base === false ? $field : $base;
        foreach (self::all() as $k => $s) if (in_array($base, $s['fields'], true)) return $k;
        foreach (self::PREFIXES as $p => $k) if (strpos($base, $p) === 0) return $k;
        return '';
    }

    /**
     * The post reduced to the section's own fields (and the form's own), so nothing else in it is read or saved.
     * @param array<string,mixed> $post @return array<string,mixed>
     */
    public static function strip(array $post, string $key): array
    {
        $out = [];
        foreach ($post as $name => $value) {
            $name = (string) $name;
            if (in_array($name, self::FORM, true) || self::ownerOf($name) === $key) $out[$name] = $value;
        }
        return $out;
    }

    /** Required fields the post lacks: such a post would reset settings, so it is refused. @param array<string,mixed> $post @return list<string> */
    public static function missing(array $post, string $key): array
    {
        $s = self::get($key);
        return $s ? array_values(array_filter($s['required'], function ($f) use ($post) {
            if (preg_match('/^([a-z0-9_]+)\\[([a-z0-9_]+)\\]$/', $f, $m)) return !is_array($post[$m[1]] ?? null) || !array_key_exists($m[2], $post[$m[1]]);
            return !array_key_exists($f, $post);
        })) : [];
    }

    /**
     * The settings a section save changed, for the Audit Log: one row each, before → after, never a secret's value. Arrays are compared
     * key by key (dot paths). $label: option => display function for plain values.
     * @param array<string,mixed> $before @param array<string,mixed> $after @param callable(string,mixed):string $display
     * @param list<string> $secrets @return list<array{setting:string,before:string,after:string}>
     */
    public static function changes(array $before, array $after, callable $display, array $secrets = []): array
    {
        $out = [];
        foreach ($after as $name => $value) {
            $was = $before[$name] ?? null;
            if (in_array($name, $secrets, true)) {
                if ((string) $was !== (string) $value) $out[] = ['setting' => $name, 'before' => $was ? 'Set' : 'Not set', 'after' => $value ? ((string) $was !== '' ? 'Replaced' : 'Set') : 'Not set'];
                continue;
            }
            foreach (self::flat($name, $was) + array_fill_keys(array_keys(self::flat($name, $value)), null) as $path => $_) {
                $b = self::flat($name, $was)[$path] ?? null;
                $a = self::flat($name, $value)[$path] ?? null;
                if (self::same($b, $a)) continue;
                $out[] = ['setting' => $path, 'before' => $b === null ? '(none)' : (is_array($was) ? self::text($b) : $display($name, $b)),
                    'after' => $a === null ? '(none)' : (is_array($value) ? self::text($a) : $display($name, $a))];
            }
        }
        return $out;
    }

    /** @param mixed $v @return array<string,mixed> */
    private static function flat(string $prefix, $v): array
    {
        if (!is_array($v)) return [$prefix => $v];
        if ($v === []) return [];
        $list = array_keys($v) === range(0, count($v) - 1);
        if ($list && !array_filter($v, 'is_array')) { $s = array_map('strval', $v); sort($s); return [$prefix => implode(', ', $s)]; }
        $out = [];
        foreach ($v as $k => $x) $out += self::flat($prefix . '.' . $k, $x);
        return $out;
    }

    /** @param mixed $a @param mixed $b */
    private static function same($a, $b): bool
    {
        if (is_bool($a)) $a = (int) $a;
        if (is_bool($b)) $b = (int) $b;
        if (is_numeric($a) && is_numeric($b)) return abs((float) $a - (float) $b) < 1e-9;   // 0.5 and "0.50" are the same
        return $a === $b;
    }

    /** @param mixed $v */
    private static function text($v): string
    {
        $s = is_bool($v) ? ($v ? 'On' : 'Off') : (is_scalar($v) ? (string) $v : '');
        if ($s === '') return '(empty)';
        return strlen($s) > 120 ? substr($s, 0, 117) . '...' : $s;
    }
}
