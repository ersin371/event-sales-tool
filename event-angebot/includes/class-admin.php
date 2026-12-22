<?php
namespace EventAngebot;

defined( 'ABSPATH' ) || exit;

/** Preisliste, Einstellungen und Angebotsübersicht im WordPress-Backend. */
class Admin {

	const PARENT = 'edit.php?post_type=ea_quote';

	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'assets' ) );
		add_action( 'admin_post_ea_prices', array( __CLASS__, 'save_prices' ) );
		add_action( 'admin_post_ea_test_link', array( __CLASS__, 'save_test_link' ) );
		add_action( 'admin_post_ea_settings', array( __CLASS__, 'save_settings' ) );
		add_action( 'add_meta_boxes_ea_quote', array( __CLASS__, 'metabox' ) );
		add_filter( 'manage_ea_quote_posts_columns', array( __CLASS__, 'columns' ) );
		add_action( 'manage_ea_quote_posts_custom_column', array( __CLASS__, 'column' ), 10, 2 );
		add_filter( 'post_row_actions', array( __CLASS__, 'row_actions' ), 10, 2 );
		add_filter( 'display_post_states', array( __CLASS__, 'states' ), 10, 2 );
		add_filter( 'plugin_action_links_' . plugin_basename( FILE ), array( __CLASS__, 'plugin_links' ) );
	}

	public static function menu() {
		add_submenu_page( self::PARENT, 'Preise', 'Preise', 'ea_manage', 'ea-prices', array( __CLASS__, 'prices_page' ) );
		add_submenu_page( self::PARENT, 'Einstellungen', 'Einstellungen', 'ea_manage', 'ea-settings', array( __CLASS__, 'settings_page' ) );
	}

	private static function page_url( $page, $args = array() ) {
		return add_query_arg( array( 'page' => $page ) + $args, admin_url( self::PARENT ) );
	}

	public static function plugin_links( $links ) {
		array_unshift( $links, sprintf( '<a href="%s">Preise</a>', esc_url( self::page_url( 'ea-prices' ) ) ), sprintf( '<a href="%s">Einstellungen</a>', esc_url( self::page_url( 'ea-settings' ) ) ) );
		return $links;
	}

	public static function assets( $hook ) {
		if ( ! in_array( $hook, array( 'ea_quote_page_ea-prices', 'ea_quote_page_ea-settings' ), true ) ) {
			return;
		}
		wp_enqueue_style( 'ea-admin', plugins_url( 'assets/admin.css', FILE ), array(), VERSION );
		wp_enqueue_media();
		wp_enqueue_script( 'ea-admin', plugins_url( 'assets/admin.js', FILE ), array(), VERSION, true );
	}

	private static function app_button() {
		printf( '<a class="page-title-action" href="%s" target="_blank">Verkaufstool öffnen</a><hr class="wp-header-end">', esc_url( App::url() ) );
	}

	/* ---------- Preise ---------- */

	public static function prices_page() {
		$catalog         = Store::catalog();
		$catalog['base'] = Money::input( $catalog['base'] );
		foreach ( $catalog['categories'] as &$category ) {
			foreach ( $category['items'] as &$item ) {
				$item['price'] = Money::input( $item['price'] );
				$item['thumb'] = $item['image'] ? (string) wp_get_attachment_image_url( $item['image'], 'thumbnail' ) : '';
			}
			unset( $item );
		}
		unset( $category );
		?>
		<div class="wrap ea-wrap">
			<h1 class="wp-heading-inline">Preise</h1>
			<?php self::app_button(); ?>
			<?php if ( isset( $_GET['saved'] ) ) : ?>
				<div class="notice notice-success is-dismissible"><p>Preisliste gespeichert. Sie gilt ab sofort für neue Angebote.</p></div>
			<?php endif; ?>
			<?php if ( Store::is_sample() ) : ?>
				<div class="notice notice-warning"><p><strong>Das sind Beispielpreise.</strong> Trage deine eigenen Preise ein und speichere sie, bevor du ein Angebot an einen Kunden gibst.</p></div>
			<?php endif; ?>
			<?php if ( Store::needs_review() ) : ?>
				<div class="notice notice-warning"><p><strong>Preise gelten jetzt netto.</strong> Die Mehrwertsteuer wird am Ende dazugerechnet. Bitte Preise und Steuersätze prüfen und einmal speichern.</p></div>
			<?php endif; ?>
			<p>Alle Preise <strong>netto</strong> eintragen. Speisen haben in Österreich in der Regel 10 % MwSt., Getränke 20 %.</p>
			<form id="ea-prices" method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" novalidate>
				<input type="hidden" name="action" value="ea_prices">
				<input type="hidden" name="catalog">
				<?php wp_nonce_field( 'ea_prices' ); ?>
				<div class="ea-card">
					<label class="ea-base"><strong>Grundpreis</strong>
						<span class="ea-euro"><input type="text" inputmode="decimal" id="ea-base" autocomplete="off"> €</span>
						<span id="ea-base-tax"></span>
					</label>
					<p class="description">Fällt einmal pro Event an, unabhängig von der Personenanzahl.</p>
				</div>
				<div id="ea-categories"></div>
				<p><button type="button" class="button" id="ea-add-category">Kategorie hinzufügen</button></p>
				<p class="ea-error" role="alert" hidden></p>
				<p class="submit"><button type="submit" class="button button-primary button-large">Preise speichern</button></p>
			</form>
			<script type="application/json" id="ea-catalog"><?php echo wp_json_encode( $catalog, JSON_HEX_TAG | JSON_HEX_AMP ); ?></script>
		</div>
		<?php
	}

	public static function save_prices() {
		self::guard( 'ea_prices' );
		$catalog = Store::clean_catalog( json_decode( wp_unslash( $_POST['catalog'] ?? '' ), true ) );
		if ( is_wp_error( $catalog ) ) {
			wp_die( esc_html( $catalog->get_error_message() ), 'Nicht gespeichert', array( 'back_link' => true, 'response' => 400 ) );
		}
		update_option( 'ea_catalog', $catalog );
		wp_safe_redirect( self::page_url( 'ea-prices', array( 'saved' => 1 ) ) );
		exit;
	}

	private static function guard( $action ) {
		if ( ! current_user_can( 'ea_manage' ) ) {
			wp_die( 'Keine Berechtigung.', '', array( 'response' => 403 ) );
		}
		check_admin_referer( $action );
	}

	/* ---------- Einstellungen ---------- */

	public static function settings_page() {
		$s     = Store::settings();
		$logo  = $s['logo'] ? wp_get_attachment_image_url( $s['logo'], 'medium' ) : '';
		$token = (bool) get_option( 'ea_github_token' );
		$repo  = Updater::repo();
		?>
		<div class="wrap ea-wrap">
			<h1 class="wp-heading-inline">Einstellungen</h1>
			<?php self::app_button(); ?>
			<?php if ( isset( $_GET['saved'] ) ) : ?>
				<div class="notice notice-success is-dismissible"><p>Einstellungen gespeichert.</p></div>
			<?php endif; ?>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="ea_settings">
				<?php wp_nonce_field( 'ea_settings' ); ?>
				<h2>Firma und Aussehen</h2>
				<table class="form-table" role="presentation">
					<tr><th><label for="ea-company">Firmenname</label></th>
						<td><input type="text" class="regular-text" id="ea-company" name="company" value="<?php echo esc_attr( $s['company'] ); ?>"></td></tr>
					<tr><th><label for="ea-contact">Adresse und Kontakt</label></th>
						<td><textarea class="large-text" rows="4" id="ea-contact" name="contact"><?php echo esc_textarea( $s['contact'] ); ?></textarea>
						<p class="description">Steht in der Fußzeile des PDFs. Eine Angabe pro Zeile: Straße, Ort, Telefon, E-Mail, USt-IdNr.</p></td></tr>
					<tr><th>Logo</th>
						<td><div id="ea-logo"><img src="<?php echo esc_url( $logo ); ?>" alt="" <?php echo $logo ? '' : 'hidden'; ?>>
							<input type="hidden" name="logo" value="<?php echo (int) $s['logo']; ?>">
							<button type="button" class="button" data-pick>Logo auswählen</button>
							<button type="button" class="button-link button-link-delete" data-clear <?php echo $logo ? '' : 'hidden'; ?>>Entfernen</button></div>
						<p class="description">PNG oder JPG.</p></td></tr>
					<tr><th><label for="ea-color">Hausfarbe</label></th>
						<td><input type="color" id="ea-color" name="color" value="<?php echo esc_attr( $s['color'] ); ?>"></td></tr>
				</table>
				<h2>Texte im Angebot</h2>
				<table class="form-table" role="presentation">
					<tr><th><label for="ea-intro">Einleitung</label></th>
						<td><textarea class="large-text" rows="2" id="ea-intro" name="intro"><?php echo esc_textarea( $s['intro'] ); ?></textarea></td></tr>
					<tr><th><label for="ea-tax">Preishinweis</label></th>
						<td><input type="text" class="large-text" id="ea-tax" name="price_note" value="<?php echo esc_attr( $s['price_note'] ); ?>">
						<p class="description">Steht unter der Preistabelle. Die Mehrwertsteuer weist das PDF automatisch aus.</p></td></tr>
					<tr><th><label for="ea-closing">Schlusstext</label></th>
						<td><textarea class="large-text" rows="2" id="ea-closing" name="closing"><?php echo esc_textarea( $s['closing'] ); ?></textarea></td></tr>
					<tr><th><label for="ea-valid">Angebot gültig</label></th>
						<td><input class="small-text" type="number" min="1" max="365" id="ea-valid" name="valid_days" value="<?php echo (int) $s['valid_days']; ?>"> Tage</td></tr>
				</table>
				<h2>Google Kalender</h2>
				<table class="form-table" role="presentation">
					<tr><th><label for="ea-calendar">Privatadresse im iCal-Format</label></th>
						<td><input class="large-text" type="password" id="ea-calendar" name="calendar" autocomplete="off" placeholder="<?php echo Calendar::enabled() ? 'Hinterlegt, zum Ändern neu eingeben' : 'https://calendar.google.com/calendar/ical/…/basic.ics'; ?>">
						<?php if ( Calendar::enabled() ) : ?>
							<label><input type="checkbox" name="calendar_clear" value="1"> Kalender trennen</label>
						<?php endif; ?>
						<p class="description">Am Computer in Google Kalender: beim Event-Kalender auf die drei Punkte, „Einstellungen und Freigabe“, unten „Privatadresse im iCal-Format“ kopieren. Die Adresse wie ein Passwort behandeln.<br>Jeder Termin in diesem Kalender belegt seinen Tag. Das Tool warnt dann, sperrt aber nicht. Feiern, die vor 6 Uhr früh enden, belegen den Folgetag nicht.</p></td></tr>
					<?php if ( Calendar::enabled() ) : ?>
					<tr><th>Verbindung</th><td>
						<?php
						if ( isset( $_GET['calendar_check'] ) ) {
							echo esc_html( self::calendar_report() );
						} else {
							printf( '<a class="button" href="%s">Kalender prüfen</a>', esc_url( self::page_url( 'ea-settings', array( 'calendar_check' => 1 ) ) ) );
						}
						?>
					</td></tr>
					<?php endif; ?>
				</table>
				<h2>Updates über GitHub</h2>
				<table class="form-table" role="presentation">
					<tr><th>Repository</th><td><?php echo $repo ? '<code>' . esc_html( $repo ) . '</code>' : 'Noch nicht eingetragen'; ?></td></tr>
					<tr><th><label for="ea-token">Zugriffstoken</label></th>
						<td><input class="regular-text" type="password" id="ea-token" name="token" autocomplete="off" placeholder="<?php echo $token ? 'Hinterlegt, zum Ändern neu eingeben' : ''; ?>">
						<?php if ( $token ) : ?>
							<label><input type="checkbox" name="token_clear" value="1"> Token löschen</label>
						<?php endif; ?>
						<p class="description">Nur bei einem privaten Repository nötig. Leserecht auf „Contents“ genügt.</p></td></tr>
					<?php if ( $repo ) : ?>
					<tr><th>Verbindung</th><td>
						<?php
						if ( isset( $_GET['check'] ) ) {
							$latest = Updater::latest();
							echo is_wp_error( $latest ) ? esc_html( $latest->get_error_message() ) : esc_html( 'Verbindung steht. Neueste Version: ' . $latest['version'] . ', installiert: ' . VERSION );
						} else {
							printf( '<a class="button" href="%s">Verbindung prüfen</a>', esc_url( self::page_url( 'ea-settings', array( 'check' => 1 ) ) ) );
						}
						?>
					</td></tr>
					<?php endif; ?>
				</table>
				<?php submit_button( 'Einstellungen speichern' ); ?>
			</form>
			<?php self::test_link_box(); ?>
		</div>
		<?php
	}

	private static function test_link_box() {
		$link = Test_Link::current();
		?>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="ea-card" id="ea-test">
			<input type="hidden" name="action" value="ea_test_link">
			<?php wp_nonce_field( 'ea_test_link' ); ?>
			<h2>Test-Link ohne Anmeldung</h2>
			<p>Wer den Link hat, kann das Tool ausprobieren und <strong>sieht deine Preise</strong>. Es wird nichts gespeichert, der Kalender wird nicht abgefragt, und jedes PDF ist als „Testangebot, nicht gültig“ gekennzeichnet.</p>
			<?php if ( $link ) : ?>
				<p><input type="text" class="large-text" readonly id="ea-test-url" aria-label="Test-Link" value="<?php echo esc_attr( Test_Link::url() ); ?>"></p>
				<p>Gültig bis <?php echo esc_html( wp_date( 'd.m.Y, H:i', $link['expires'] ) ); ?> Uhr.</p>
				<p><button type="button" class="button button-primary" id="ea-test-copy">Link kopieren</button>
				<button type="submit" class="button" name="do" value="disable">Link abschalten</button></p>
			<?php else : ?>
				<p><label>Gültig für <select name="days"><option value="7">7 Tage</option><option value="14" selected>14 Tage</option><option value="30">30 Tage</option></select></label>
				<button type="submit" class="button" name="do" value="create">Test-Link erstellen</button></p>
			<?php endif; ?>
		</form>
		<?php
	}

	public static function save_test_link() {
		self::guard( 'ea_test_link' );
		if ( 'create' === ( $_POST['do'] ?? '' ) ) {
			Test_Link::create( min( 30, max( 1, absint( $_POST['days'] ?? 14 ) ) ) );
		} else {
			Test_Link::disable();
		}
		wp_safe_redirect( self::page_url( 'ea-settings' ) . '#ea-test' );
		exit;
	}

	private static function calendar_report() {
		delete_transient( Calendar::CACHE );
		$events = Calendar::events();
		if ( is_wp_error( $events ) ) {
			return 'Keine Verbindung: ' . $events->get_error_message();
		}
		$days = Calendar::busy_days( $events, wp_date( 'Y-m-d' ), wp_date( 'Y-m-d', time() + 2 * YEAR_IN_SECONDS ) );
		if ( ! $days ) {
			return 'Verbindung steht. In den nächsten zwei Jahren ist kein Tag belegt.';
		}
		$next = array_map(
			function ( $day ) {
				return mysql2date( 'd.m.Y', $day );
			},
			array_slice( $days, 0, 5 )
		);
		return sprintf( 'Verbindung steht. Belegte Tage in den nächsten zwei Jahren: %d. Die nächsten: %s', count( $days ), implode( ', ', $next ) );
	}

	public static function save_settings() {
		self::guard( 'ea_settings' );
		$in   = wp_unslash( $_POST );
		$logo = absint( $in['logo'] ?? 0 );
		if ( $logo && ! in_array( get_post_mime_type( $logo ), array( 'image/png', 'image/jpeg' ), true ) ) {
			wp_die( 'Das Logo muss eine PNG- oder JPG-Datei sein.', 'Nicht gespeichert', array( 'back_link' => true, 'response' => 400 ) );
		}
		$calendar = trim( (string) ( $in['calendar'] ?? '' ) );
		if ( '' !== $calendar && ! Calendar::valid_url( $calendar ) ) {
			wp_die( 'Das ist nicht die Privatadresse im iCal-Format. Sie beginnt mit https://calendar.google.com/calendar/ical/ und endet mit basic.ics.', 'Nicht gespeichert', array( 'back_link' => true, 'response' => 400 ) );
		}
		$color = strtolower( (string) sanitize_hex_color( $in['color'] ?? '' ) );
		update_option(
			'ea_settings',
			array(
				'company'    => sanitize_text_field( $in['company'] ?? '' ),
				'contact'    => sanitize_textarea_field( $in['contact'] ?? '' ),
				'logo'       => $logo,
				'color'      => 7 === strlen( $color ) ? $color : '#14505c',
				'valid_days' => min( 365, max( 1, absint( $in['valid_days'] ?? 30 ) ) ),
				'intro'      => sanitize_textarea_field( $in['intro'] ?? '' ),
				'price_note' => sanitize_text_field( $in['price_note'] ?? '' ),
				'tax_note'   => Store::settings()['tax_note'],
				'closing'    => sanitize_textarea_field( $in['closing'] ?? '' ),
			)
		);
		if ( ! empty( $in['calendar_clear'] ) ) {
			delete_option( 'ea_calendar_url' );
		} elseif ( $calendar ) {
			update_option( 'ea_calendar_url', $calendar, false );
		}
		delete_transient( Calendar::CACHE );
		$token = sanitize_text_field( $in['token'] ?? '' );
		if ( ! empty( $in['token_clear'] ) ) {
			delete_option( 'ea_github_token' );
		} elseif ( $token ) {
			update_option( 'ea_github_token', $token, false );
		}
		wp_safe_redirect( self::page_url( 'ea-settings', array( 'saved' => 1 ) ) );
		exit;
	}

	/* ---------- Angebote ---------- */

	public static function columns() {
		return array(
			'cb'         => '<input type="checkbox">',
			'title'      => 'Angebot',
			'ea_event'   => 'Event am',
			'ea_persons' => 'Personen',
			'ea_total'   => 'Gesamtpreis',
			'ea_seller'  => 'Verkäufer',
			'date'       => 'Erstellt',
		);
	}

	public static function column( $column, $id ) {
		$q = Quotes::get( $id );
		if ( ! $q ) {
			return;
		}
		$values = array(
			'ea_event'   => mysql2date( 'd.m.Y', $q['date'] ),
			'ea_persons' => number_format( $q['persons'], 0, ',', '.' ),
			'ea_total'   => Money::format( $q['total'] ),
			'ea_seller'  => $q['seller'],
		);
		echo esc_html( $values[ $column ] ?? '' );
	}

	public static function row_actions( $actions, $post ) {
		if ( Quotes::TYPE === $post->post_type ) {
			unset( $actions['inline hide-if-no-js'] );
			if ( 'trash' !== $post->post_status ) {
				$actions = array( 'ea_pdf' => sprintf( '<a href="%s">PDF herunterladen</a>', esc_url( App::pdf_url( $post->ID ) ) ) ) + $actions;
			}
		}
		return $actions;
	}

	public static function states( $states, $post ) {
		return Quotes::TYPE === $post->post_type ? array() : $states;
	}

	public static function metabox() {
		remove_meta_box( 'submitdiv', Quotes::TYPE, 'side' );
		remove_meta_box( 'slugdiv', Quotes::TYPE, 'normal' );
		add_meta_box( 'ea-quote', 'Angebot', array( __CLASS__, 'metabox_content' ), Quotes::TYPE, 'normal' );
	}

	public static function metabox_content( $post ) {
		$q = Quotes::get( $post->ID );
		if ( ! $q ) {
			echo 'Keine Daten vorhanden.';
			return;
		}
		$rows = array(
			'Nummer'      => $q['number'],
			'Kunde'       => implode( ', ', array_filter( array( $q['company'], $q['customer'], $q['phone'], $q['email'] ) ) ),
			'Anlass'      => $q['occasion'],
			'Event am'    => mysql2date( 'd.m.Y', $q['date'] ) . ( $q['time'] ? ', ' . $q['time'] . ' Uhr' : '' ),
			'Personen'    => $q['persons'],
			'Grundpreis'  => Money::format( $q['base'] ),
		);
		foreach ( $q['lines'] as $line ) {
			$rows[ $line['category'] . ': ' . $line['name'] ] = empty( $line['flat'] ) ? Money::format( $line['price'] ) . ' × ' . $q['persons'] . ' = ' . Money::format( $line['amount'] ) : Money::format( $line['amount'] ) . ' pauschal';
		}
		if ( isset( $q['taxes'] ) ) {
			$rows['Summe netto'] = Money::format( $q['net'] );
			foreach ( $q['taxes'] as $tax ) {
				$rows[ Money::rate( $tax['rate'] ) . ' MwSt.' ] = Money::format( $tax['amount'] );
			}
		}
		$rows['Gesamtpreis'] = Money::format( $q['total'] );
		$rows['Anmerkungen'] = $q['note'];
		echo '<table class="widefat striped"><tbody>';
		foreach ( array_filter( $rows ) as $label => $value ) {
			printf( '<tr><th scope="row">%s</th><td>%s</td></tr>', esc_html( $label ), nl2br( esc_html( $value ) ) );
		}
		printf( '</tbody></table><p><a class="button button-primary" href="%s">PDF herunterladen</a></p>', esc_url( App::pdf_url( $post->ID ) ) );
	}
}
