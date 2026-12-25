<?php
/**
 * Year in review (3.31.217): the button on the Dashboard that leads to the card in My Profile. A plain link; the script only hides it once
 * tapped, for the Back button. Styles: assets/css/app-home.css.
 *
 * @var string $url
 * @var int $year
 */
if (!defined('ABSPATH')) exit;
?>
<a class="wfo-yr-fab" href="<?php echo esc_url($url); ?>"><span aria-hidden="true">🏅</span><?php echo esc_html(sprintf(/* translators: %d: a year */ __('See your %d', 'workforce-one'), $year)); ?></a><script>(function(a){a.addEventListener('click',function(){setTimeout(function(){a.hidden=true;},400);});})(document.querySelector('.wfo-yr-fab'));</script>
