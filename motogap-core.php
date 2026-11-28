<?php
/**
 * Plugin Name:       MotoGap Core
 * Plugin URI:        https://motogap.ir
 * Description:       هسته اصلی افزونه موتوگپ — زیرساخت محتوا، موتورسیکلت، جست‌وجو و گاراژ کاربر.
 * Version:           0.11.2
 * Requires at least: 6.0
 * Requires PHP:      7.4
 * Author:            MotoGap Team
 * Author URI:        https://motogap.ir
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       motogap-core
 * Domain Path:       /languages
 * Update URI:        false
 *
 * @package MotoGap
 */

// جلوگیری از دسترسی مستقیم
defined( 'ABSPATH' ) || exit;

// تعریف ثابت‌های اصلی افزونه
define( 'MOTOGAP_CORE_VERSION', '0.11.2' );
define( 'MOTOGAP_CORE_FILE', __FILE__ );
define( 'MOTOGAP_CORE_PATH', plugin_dir_path( __FILE__ ) );
define( 'MOTOGAP_CORE_URL', plugin_dir_url( __FILE__ ) );
define( 'MOTOGAP_CORE_BASENAME', plugin_basename( __FILE__ ) );

/**
 * بررسی حداقل نسخه‌های مورد نیاز PHP و WordPress.
 *
 * @return bool
 */
function motogap_core_check_requirements() {
	$php_min = '7.4';
	$wp_min  = '6.0';

	if ( version_compare( PHP_VERSION, $php_min, '<' ) ) {
		add_action( 'admin_notices', function () use ( $php_min ) {
			printf(
				'<div class="notice notice-error"><p>%s</p></div>',
				esc_html(
					sprintf(
						/* translators: %s: Minimum PHP version */
						__( 'افزونه موتوگپ کور به PHP نسخه %s یا بالاتر نیاز دارد.', 'motogap-core' ),
						$php_min
					)
				)
			);
		} );
		return false;
	}

	global $wp_version;
	if ( version_compare( $wp_version, $wp_min, '<' ) ) {
		add_action( 'admin_notices', function () use ( $wp_min ) {
			printf(
				'<div class="notice notice-error"><p>%s</p></div>',
				esc_html(
					sprintf(
						/* translators: %s: Minimum WordPress version */
						__( 'افزونه موتوگپ کور به وردپرس نسخه %s یا بالاتر نیاز دارد.', 'motogap-core' ),
						$wp_min
					)
				)
			);
		} );
		return false;
	}

	return true;
}

/**
 * بارگذاری فایل‌های اصلی افزونه.
 */
function motogap_core_load() {
	// بارگذاری کلاس اصلی
	require_once MOTOGAP_CORE_PATH . 'includes/class-motogap-core.php';

	// مقداردهی اولیه
	MotoGap_Core::instance();
}

/**
 * هوک فعال‌سازی افزونه.
 */
function motogap_core_activate() {
	// ثبت کامل CPTها از کلاس Content Types؛ سپس یک‌بار flush.
	$types_file = MOTOGAP_CORE_PATH . 'modules/content-types/class-motogap-content-types.php';
	if ( is_readable( $types_file ) ) {
		require_once $types_file;
		if ( class_exists( 'MotoGap_Content_Types', false ) ) {
			MotoGap_Content_Types::instance()->register_post_types();
		}
	}

	// فقط در تغییر نسخه rewrite را به‌روز کن (فعال‌سازی یا ارتقا).
	if ( get_option( 'motogap_core_flush_rewrite' ) !== MOTOGAP_CORE_VERSION ) {
		flush_rewrite_rules( false );
		update_option( 'motogap_core_flush_rewrite', MOTOGAP_CORE_VERSION, false );
	}
}
register_activation_hook( __FILE__, 'motogap_core_activate' );

/**
 * هوک غیرفعال‌سازی افزونه.
 */
function motogap_core_deactivate() {
	// در این نسخه هیچ عملیات دیتابیسی یا rewrite انجام نمی‌شود.
}
register_deactivation_hook( __FILE__, 'motogap_core_deactivate' );

// شروع بارگذاری امن
if ( motogap_core_check_requirements() ) {
	// بارگذاری بعد از پلاگین‌ها لود شدند
	add_action( 'plugins_loaded', 'motogap_core_load', 5 );
	add_action( 'init', 'motogap_core_maybe_upgrade', 99 );
}

/**
 * ارتقای یک‌باره rewrite پس از به‌روزرسانی افزونه (بدون flush در هر درخواست تکراری).
 */
function motogap_core_maybe_upgrade() {
	if ( get_option( 'motogap_core_flush_rewrite' ) === MOTOGAP_CORE_VERSION ) {
		return;
	}
	if ( class_exists( 'MotoGap_Content_Types', false ) ) {
		MotoGap_Content_Types::instance()->register_post_types();
	}
	flush_rewrite_rules( false );
	update_option( 'motogap_core_flush_rewrite', MOTOGAP_CORE_VERSION, false );
}


