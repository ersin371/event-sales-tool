<?php
/**
 * Plugin Name:       Event-Angebot
 * Description:       Verkaufstool fürs iPad: Event zusammenstellen, Preis berechnen, Angebot als PDF sichern.
 * Version:           1.3.0
 * Requires at least: 6.2
 * Requires PHP:      7.4
 * Update URI:        https://github.com/ersin371/event-sales-tool
 * Text Domain:       event-angebot
 */

namespace EventAngebot;

defined( 'ABSPATH' ) || exit;

const VERSION = '1.3.0';
const FILE    = __FILE__;
const DIR     = __DIR__;

require DIR . '/includes/class-money.php';
require DIR . '/includes/class-store.php';
require DIR . '/includes/class-quotes.php';
require DIR . '/includes/class-pdf.php';
require DIR . '/includes/class-calendar.php';
require DIR . '/includes/class-app.php';
require DIR . '/includes/class-test-link.php';
require DIR . '/includes/class-updater.php';

Quotes::init();
App::init();
Test_Link::init();
Updater::init();

if ( is_admin() ) {
	require DIR . '/includes/class-admin.php';
	Admin::init();
}

/**
 * Legt Rolle und Rechte an. Läuft bei der Aktivierung und nach jedem Update.
 */
function install() {
	add_role( 'ea_verkaeufer', 'Event-Verkäufer' );
	$seller = get_role( 'ea_verkaeufer' );
	if ( $seller ) {
		$seller->add_cap( 'read' );
		$seller->add_cap( 'ea_sell' );
	}
	$admin = get_role( 'administrator' );
	if ( $admin ) {
		$admin->add_cap( 'ea_sell' );
		$admin->add_cap( 'ea_manage' );
	}
	update_option( 'ea_version', VERSION );
}
register_activation_hook( FILE, __NAMESPACE__ . '\\install' );
add_action(
	'init',
	function () {
		if ( get_option( 'ea_version' ) !== VERSION ) {
			install();
		}
	}
);
