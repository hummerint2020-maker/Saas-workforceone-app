<?php
/** Test-only (tests/e2e_year_card.py copies it to mu-plugins and removes it): the day the Year in review card thinks it is. */
add_filter('ews_year_card_today', function ($today) { return get_option('wfo_test_year_card_today') ?: $today; });
