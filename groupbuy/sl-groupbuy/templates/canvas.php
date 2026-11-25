<?php
/**
 * The one template every Group Buy page renders through. No theme markup.
 */
defined( 'ABSPATH' ) || exit;
$slgb_route = slgb_current_route();
$slgb_lang  = slgb_lang();
$slgb_main  = slgb_render_route( $slgb_route ); // render first: it may set the deal context used by the head
?><!doctype html>
<html lang="<?php echo 'bn' === $slgb_lang ? 'bn' : 'en'; ?>">
<head>
<meta charset="<?php bloginfo( 'charset' ); ?>">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<link rel="preload" href="<?php echo esc_url( SLGB_URL . 'assets/fonts/' . ( 'bn' === $slgb_lang ? 'anek-bangla-bengali.woff2' : 'instrument-sans-latin-normal.woff2' ) ); ?>" as="font" type="font/woff2" crossorigin>
<?php echo slgb_head_tags(); // phpcs:ignore ?>
<link rel="icon" href="<?php echo esc_url( SLGB_URL . 'assets/img/icon.svg' ); ?>" type="image/svg+xml">
<?php wp_head(); ?>
</head>
<body class="gb-body<?php echo 'bn' === $slgb_lang ? ' gb-bn' : ''; ?> gb-r-<?php echo esc_attr( $slgb_route ); ?>">
<script>document.documentElement.classList.add('gb-js');if('IntersectionObserver'in window&&!matchMedia('(prefers-reduced-motion: reduce)').matches)document.documentElement.classList.add('gb-rv-on');</script>
<?php
echo slgb_r_header( $slgb_route ); // phpcs:ignore
echo '<main id="gb-main">' . $slgb_main . '</main>'; // phpcs:ignore
echo slgb_r_footer(); // phpcs:ignore
echo slgb_r_tabbar( $slgb_route ); // phpcs:ignore
?>
<div class="gb-sheet" id="gb-sheet" hidden><div class="gb-sheet__bg" data-close></div><div class="gb-sheet__p" role="dialog" aria-modal="true" aria-labelledby="gb-sheet-h" id="gb-sheet-p"></div></div>
<?php if ( ! is_user_logged_in() && slgb_social_providers() ) : ?><template id="gb-sl-tpl"><?php echo slgb_social_buttons(); // phpcs:ignore ?></template><?php endif; ?>
<div class="gb-toast" id="gb-toast" role="status" hidden></div>
<div class="gb-live" id="gb-live" aria-live="polite"></div>
<?php wp_footer(); ?>
</body>
</html>
