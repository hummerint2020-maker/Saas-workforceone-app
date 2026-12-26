<?php
/** Test-only (tests/e2e_achievements_month.py copies it to mu-plugins and removes it): the day it is for the full month badge, at any hour. */
add_filter('ews_achievements_today', function ($today) { return get_option('wfo_test_achievements_today') ?: $today; });
add_filter('ews_achievements_month_hour', function ($hour) { $h = get_option('wfo_test_month_hour'); return $h === false ? 0 : (int) $h; });
add_filter('ews_achievements_month_seconds', function ($s) { return get_option('wfo_test_month_stop') ? -1 : $s; });
