<?php
/**
 * کلاس اصلی افزونه MotoGap Core
 *
 * @package MotoGap
 */

defined( 'ABSPATH' ) || exit;

/**
 * کلاس Singleton اصلی افزونه.
 */
final class MotoGap_Core {

	/**
	 * نسخه افزونه.
	 *
	 * @var string
	 */
	public $version = MOTOGAP_CORE_VERSION;

	/**
	 * نمونه واحد کلاس (Singleton).
	 *
	 * @var MotoGap_Core|null
	 */
	private static $instance = null;

	/**
	 * نمونه Settings Manager.
	 *
	 * @var MotoGap_Settings|null
	 */
	private $settings = null;

	/**
	 * نمونه Module Loader.
	 *
	 * @var MotoGap_Module_Loader|null
	 */
	private $module_loader = null;

	/**
	 * دریافت نمونه واحد کلاس.
	 *
	 * @return MotoGap_Core
	 */
	public static function instance() {
		if ( is_null( self::$instance ) ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	/**
	 * سازنده کلاس.
	 */
	private function __construct() {
		$this->includes();
		$this->define_hooks();
	}

	/**
	 * بارگذاری فایل‌های وابسته.
	 */
	private function includes() {
		require_once MOTOGAP_CORE_PATH . 'includes/class-motogap-settings.php';
		require_once MOTOGAP_CORE_PATH . 'includes/class-motogap-module-loader.php';
	}

	/**
	 * تعریف هوک‌های اصلی.
	 */
	private function define_hooks() {
		// بارگذاری فایل‌های ترجمه
		add_action( 'init', array( $this, 'load_textdomain' ) );

		// بارگذاری ماژول‌های داخلی پس از آماده شدن هسته
		add_action( 'plugins_loaded', array( $this, 'load_modules' ), 20 );
	}

	/**
	 * بارگذاری فایل‌های زبان (i18n).
	 */
	public function load_textdomain() {
		load_plugin_textdomain(
			'motogap-core',
			false,
			dirname( MOTOGAP_CORE_BASENAME ) . '/languages'
		);
	}

	/**
	 * بارگذاری ماژول‌های داخلی.
	 */
	public function load_modules() {
		$this->modules()->load_modules();
	}

	/**
	 * دسترسی به Settings Manager.
	 *
	 * @return MotoGap_Settings
	 */
	public function settings() {
		if ( is_null( $this->settings ) ) {
			$this->settings = MotoGap_Settings::instance();
		}
		return $this->settings;
	}

	/**
	 * دسترسی به Module Loader.
	 *
	 * @return MotoGap_Module_Loader
	 */
	public function modules() {
		if ( is_null( $this->module_loader ) ) {
			$this->module_loader = MotoGap_Module_Loader::instance();
		}
		return $this->module_loader;
	}

	/**
	 * جلوگیری از کلون کردن.
	 */
	private function __clone() {}

	/**
	 * جلوگیری از unserialize.
	 */
	public function __wakeup() {
		throw new \Exception( 'Cannot unserialize singleton.' );
	}
}
