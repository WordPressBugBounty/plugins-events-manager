<?php
/**
 * The standalone checkout document, served by EM\Checkout::output_document() for a flow such as the booking checkout. It carries the site's head and footer hooks but not the theme's header, footer or stylesheets, so the checkout looks the same on every site. The flow's own template fills the body.
 *
 * @var bool $overlay whether the document is framed in an overlay over the page it came from
 * @var string $template the flow's template, found with em_locate_template()
 * @var array $template_args the variables the flow's template receives
 */
?>
<!doctype html>
<html <?php language_attributes(); ?> class="em-checkout-document<?php echo $overlay ? ' framed' : ''; ?>">
<head>
	<meta charset="<?php bloginfo( 'charset' ); ?>">
	<meta name="viewport" content="width=device-width, initial-scale=1">
	<?php if ( !function_exists( 'wp_robots' ) ) : ?>
	<meta name="robots" content="noindex, nofollow">
	<?php endif; ?>
	<?php if ( $overlay ) : ?>
	<base target="_top">
	<?php endif; ?>
	<?php if ( !current_theme_supports( 'title-tag' ) ) : ?>
	<title><?php echo esc_html( wp_get_document_title() ); ?></title>
	<?php endif; ?>
	<?php wp_head(); ?>
</head>
<body class="em-checkout-page<?php echo $overlay ? ' mode-overlay' : ''; ?>">
<?php em_locate_template( $template, true, $template_args ); ?>
<?php wp_footer(); ?>
</body>
</html>
