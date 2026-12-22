<?php
namespace EventAngebot;

defined( 'ABSPATH' ) || exit;

$settings = Store::settings();
$logo     = $settings['logo'] ? wp_get_attachment_image_url( $settings['logo'], 'medium' ) : '';
$icon     = get_site_icon_url( 180 );
$asset    = function ( $file ) {
	return esc_url( plugins_url( 'assets/' . $file, FILE ) . '?v=' . VERSION );
};
?>
<!DOCTYPE html>
<html lang="de">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<meta name="robots" content="noindex, nofollow">
<meta name="referrer" content="same-origin">
<meta name="apple-mobile-web-app-capable" content="yes">
<meta name="mobile-web-app-capable" content="yes">
<meta name="apple-mobile-web-app-title" content="Angebot">
<meta name="format-detection" content="telephone=no">
<title>Event-Angebot</title>
<?php if ( $icon ) : ?>
<link rel="apple-touch-icon" href="<?php echo esc_url( $icon ); ?>">
<?php endif; ?>
<link rel="stylesheet" href="<?php echo $asset( 'app.css' ); ?>">
<style>:root{--brand:<?php echo esc_html( $settings['color'] ); ?>;--on-brand:<?php echo esc_html( Store::on_color( $settings['color'] ) ); ?>}</style>
</head>
<body>
<header class="top">
	<div class="brand">
		<?php if ( $logo ) : ?>
			<img src="<?php echo esc_url( $logo ); ?>" alt="<?php echo esc_attr( $settings['company'] ); ?>">
		<?php else : ?>
			<?php echo esc_html( $settings['company'] ); ?>
		<?php endif; ?>
	</div>
	<nav aria-label="Menü">
		<?php if ( empty( $config['test'] ) ) : ?>
		<button type="button" class="quiet" id="show-list">Gespeicherte Angebote</button>
		<?php endif; ?>
		<button type="button" class="quiet" id="restart">Neu beginnen</button>
		<?php if ( empty( $config['test'] ) ) : ?>
		<button type="button" class="quiet" id="logout">Abmelden</button>
		<?php endif; ?>
	</nav>
</header>
<p class="sample" id="sample" hidden></p>
<ol class="steps" id="steps"></ol>
<div class="layout" id="layout">
	<main id="main" tabindex="-1"></main>
	<aside class="slip" id="slip" aria-label="Zwischenstand"></aside>
</div>
<footer class="bar" id="bar">
	<button type="button" class="secondary" id="back">Zurück</button>
	<p class="bar-total" id="bar-total"></p>
	<button type="button" class="primary" id="next"></button>
</footer>
<noscript>Bitte JavaScript aktivieren.</noscript>
<script type="application/json" id="config"><?php echo wp_json_encode( $config, JSON_HEX_TAG | JSON_HEX_AMP ); ?></script>
<script src="<?php echo $asset( 'app.js' ); ?>"></script>
</body>
</html>
