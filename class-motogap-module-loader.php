<?php
/**
 * بارگذاری ماژول‌های داخلی MotoGap Core
 *
 * @package MotoGap
 */

defined( 'ABSPATH' ) || exit;

/**
 * شناسایی و بارگذاری امن ماژول‌های داخلی.
 *
 * مسیر ماژول‌ها: {plugin}/modules/{slug}/module.php
 * فقط ماژول‌های داخل پوشه داخلی افزونه بارگذاری می‌شوند.
 */
final class MotoGap_Module_Loader {

	/**
	 * مسیر پایه پوشه ماژول‌ها.
	 *
	 * @var string
	 */
	private $modules_dir;

	/**
	 * فهرست ماژول‌های بارگذاری‌شده (slug => true).
	 *
	 * @var array
	 */
	private $loaded = array();

	/**
	 * نمونه واحد.
	 *
	 * @var MotoGap_Module_Loader|null
	 */
	private static $instance = null;

	/**
	 * دریافت نمونه واحد.
	 *
	 * @return MotoGap_Module_Loader
	 */
	public static function instance() {
		if ( is_null( self::$instance ) ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	/**
	 * سازنده.
	 */
	private function __construct() {
		$this->modules_dir = MOTOGAP_CORE_PATH . 'modules';
	}

	/**
	 * اجرای شناسایی و بارگذاری ماژول‌ها.
	 */
	public function load_modules() {
		static $done = false;
		if ( $done ) {
			return;
		}

		if ( ! is_dir( $this->modules_dir ) ) {
			$done = true;
			return;
		}

		$slugs = $this->discover_modules();

		foreach ( $slugs as $slug ) {
			$this->load_module( $slug );
		}

		/**
		 * پس از بارگذاری ماژول‌های داخلی اجرا می‌شود (حداکثر یک‌بار در هر درخواست).
		 *
		 * @param MotoGap_Module_Loader $loader نمونه لودر.
		 */
		do_action( 'motogap_modules_loaded', $this );
		$done = true;
	}

	/**
	 * شناسایی ماژول‌های معتبر و مرتب‌سازی برای ترتیب قابل پیش‌بینی.
	 *
	 * @return string[] فهرست slugها.
	 */
	private function discover_modules() {
		$slugs = array();

		$entries = @scandir( $this->modules_dir );
		if ( ! is_array( $entries ) ) {
			return $slugs;
		}

		foreach ( $entries as $entry ) {
			if ( '.' === $entry || '..' === $entry ) {
				continue;
			}

			if ( ! $this->is_valid_slug( $entry ) ) {
				continue;
			}

			$path = $this->modules_dir . '/' . $entry;
			if ( ! is_dir( $path ) ) {
				continue;
			}

			$bootstrap = $path . '/module.php';
			if ( ! is_file( $bootstrap ) ) {
				continue;
			}

			$slugs[] = $entry;
		}

		sort( $slugs, SORT_STRING );

		return $slugs;
	}

	/**
	 * بارگذاری یک ماژول.
	 *
	 * @param string $slug شناسه ماژول.
	 * @return bool
	 */
	private function load_module( $slug ) {
		if ( isset( $this->loaded[ $slug ] ) ) {
			return true;
		}

		if ( ! $this->is_valid_slug( $slug ) ) {
			return false;
		}

		$bootstrap = $this->resolve_bootstrap_path( $slug );
		if ( null === $bootstrap ) {
			return false;
		}

		try {
			// phpcs:ignore WordPressVIPMinimum.Files.IncludingFile.UsingVariable
			include_once $bootstrap;
			$this->loaded[ $slug ] = true;

			/**
			 * پس از بارگذاری موفق یک ماژول.
			 *
			 * @param string $slug شناسه ماژول.
			 */
			do_action( 'motogap_module_loaded', $slug );

			return true;
		} catch ( \Throwable $e ) {
			// خطای یک ماژول نباید کل افزونه را متوقف کند.
			if ( defined( 'WP_DEBUG' ) && WP_DEBUG ) {
				// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
				error_log( sprintf( 'MotoGap module "%s" failed to load: %s', $slug, $e->getMessage() ) );
			}
			return false;
		}
	}

	/**
	 * ساخت و اعتبارسنجی مسیر فایل ورودی ماژول.
	 *
	 * مسیر باید داخل پوشه modules باشد.
	 *
	 * @param string $slug شناسه ماژول.
	 * @return string|null مسیر مطلق یا null.
	 */
	private function resolve_bootstrap_path( $slug ) {
		$base     = realpath( $this->modules_dir );
		$candidate = $this->modules_dir . '/' . $slug . '/module.php';
		$resolved = realpath( $candidate );

		if ( false === $base || false === $resolved ) {
			return null;
		}

		// محدود کردن به پوشه modules.
		if ( 0 !== strpos( $resolved, $base . DIRECTORY_SEPARATOR ) ) {
			return null;
		}

		if ( ! is_file( $resolved ) ) {
			return null;
		}

		return $resolved;
	}

	/**
	 * اعتبارسنجی نام ماژول (slug).
	 *
	 * فقط حروف کوچک، اعداد و خط تیره؛ بدون path traversal.
	 *
	 * @param string $slug نام.
	 * @return bool
	 */
	private function is_valid_slug( $slug ) {
		if ( ! is_string( $slug ) || '' === $slug ) {
			return false;
		}

		if ( strlen( $slug ) > 64 ) {
			return false;
		}

		// فقط a-z, 0-9 و -
		if ( ! preg_match( '/^[a-z0-9]+(?:-[a-z0-9]+)*$/', $slug ) ) {
			return false;
		}

		return true;
	}

	/**
	 * آیا ماژول بارگذاری شده است؟
	 *
	 * @param string $slug شناسه ماژول.
	 * @return bool
	 */
	public function is_loaded( $slug ) {
		return isset( $this->loaded[ $slug ] );
	}

	/**
	 * فهرست ماژول‌های بارگذاری‌شده.
	 *
	 * @return string[]
	 */
	public function get_loaded_modules() {
		return array_keys( $this->loaded );
	}

	/**
	 * جلوگیری از کلون.
	 */
	private function __clone() {}

	/**
	 * جلوگیری از unserialize.
	 */
	public function __wakeup() {
		throw new \Exception( 'Cannot unserialize singleton.' );
	}
}
