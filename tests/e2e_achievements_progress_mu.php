<?php
/** Test-only (tests/e2e_achievements_progress.py copies it to mu-plugins and removes it): the day the road to the next badge thinks it is. */
add_filter('ews_achievements_today', function ($today) { return get_option('wfo_test_achievements_today') ?: $today; });
