<?php
/**
 * کلاس مدیریت تنظیمات MotoGap Core
 *
 * @package MotoGap
 */

defined( 'ABSPATH' ) || exit;

/**
 * مدیریت مرکزی تنظیمات افزونه با استفاده از Options API وردپرس.
 *
 * ساختار ذخیره‌سازی:
 * - تنظیمات Core در option با کلید motogap_core_settings ذخیره می‌شود.
 * - ساختار برای تفکیک ماژول‌ها در آینده آماده است (گروه‌بندی با پیشوند).
 */
final class MotoGap_Settings {

	/**
	 * کلید option اصلی تنظیمات Core.
	 *
	 * @var string
	 */
	const OPTION_KEY = 'motogap_core_settings';

	/**
	 * پیشوند مجاز کلیدهای تنظیمات.
	 *
	 * @var string
	 */
	const KEY_PREFIX = 'motogap_';

	/**
	 * حداکثر تعداد عناصر مجاز در آرایه تخت.
	 *
	 * @var int
	 */
	const MAX_ARRAY_ITEMS = 50;

	/**
	 * حداکثر طول کلید آرایه.
	 *
	 * @var int
	 */
	const MAX_ARRAY_KEY_LENGTH = 64;

	/**
	 * نمونه واحد کلاس (Singleton).
	 *
	 * @var MotoGap_Settings|null
	 */
	private static $instance = null;

	/**
	 * کش داخلی تنظیمات بارگذاری‌شده.
	 *
	 * @var array|null
	 */
	private $settings = null;

	/**
	 * دریافت نمونه واحد کلاس.
	 *
	 * @return MotoGap_Settings
	 */
	public static function instance() {
		if ( is_null( self::$instance ) ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	/**
	 * سازنده خصوصی.
	 */
	private function __construct() {
		// عمداً خالی؛ بارگذاری تنبل انجام می‌شود.
	}

	/**
	 * بارگذاری تنظیمات از دیتابیس (تنبل).
	 *
	 * @return array
	 */
	private function load() {
		if ( null !== $this->settings ) {
			return $this->settings;
		}

		$stored = get_option( self::OPTION_KEY, array() );

		if ( ! is_array( $stored ) ) {
			$stored = array();
		}

		$this->settings = $stored;

		return $this->settings;
	}

	/**
	 * ذخیره تنظیمات در دیتابیس.
	 *
	 * ابتدا ذخیره‌سازی انجام می‌شود. کش داخلی فقط پس از موفقیت
	 * یا یکسان بودن مقدار ذخیره‌شده به‌روزرسانی می‌گردد.
	 *
	 * @param array $settings آرایه تنظیمات.
	 * @return bool
	 */
	private function persist( array $settings ) {
		$result = update_option( self::OPTION_KEY, $settings, false );

		// update_option در صورت یکسان بودن مقدار false برمی‌گرداند.
		// در این حالت نیز ذخیره‌سازی موفق تلقی می‌شود.
		if ( false === $result ) {
			$current = get_option( self::OPTION_KEY, null );
			if ( $current === $settings ) {
				// مقدار تغییری نکرده؛ موفقیت محسوب می‌شود.
				$this->settings = $settings;
				return true;
			}
			// شکست واقعی ذخیره‌سازی؛ کش را تغییر نده.
			return false;
		}

		// ذخیره‌سازی موفق.
		$this->settings = $settings;
		return true;
	}

	/**
	 * بررسی معتبر بودن کلید تنظیم.
	 *
	 * کلید باید با پیشوند مجاز شروع شود، فقط شامل حروف، اعداد، خط تیره و زیرخط باشد
	 * و طول معقولی داشته باشد.
	 *
	 * @param string $key کلید تنظیم.
	 * @return bool
	 */
	public function is_valid_key( $key ) {
		if ( ! is_string( $key ) || '' === $key ) {
			return false;
		}

		if ( 0 !== strpos( $key, self::KEY_PREFIX ) ) {
			return false;
		}

		// فقط a-z, 0-9, _ و -
		if ( ! preg_match( '/^[a-z0-9_\-]+$/', $key ) ) {
			return false;
		}

		if ( strlen( $key ) > 64 ) {
			return false;
		}

		return true;
	}

	/**
	 * بررسی معتبر بودن کلید داخل آرایه.
	 *
	 * @param mixed $key کلید.
	 * @return bool
	 */
	private function is_valid_array_key( $key ) {
		if ( is_int( $key ) ) {
			return $key >= 0;
		}

		if ( ! is_string( $key ) || '' === $key ) {
			return false;
		}

		if ( strlen( $key ) > self::MAX_ARRAY_KEY_LENGTH ) {
			return false;
		}

		// فقط حروف، اعداد، خط تیره و زیرخط.
		if ( ! preg_match( '/^[a-zA-Z0-9_\-]+$/', $key ) ) {
			return false;
		}

		return true;
	}

	/**
	 * پاک‌سازی و اعتبارسنجی مقدار تنظیم.
	 *
	 * فقط مقادیر اسکالر و آرایه‌های تخت پشتیبانی می‌شوند.
	 * آرایه‌های تو در تو، Object و Resource رد می‌شوند.
	 *
	 * @param mixed $value مقدار ورودی.
	 * @return mixed|null مقدار پاک‌سازی‌شده یا null در صورت نامعتبر بودن.
	 */
	public function sanitize_value( $value ) {
		// مقادیر اسکالر ساده مجاز هستند.
		if ( is_bool( $value ) || is_int( $value ) || is_float( $value ) ) {
			return $value;
		}

		if ( is_string( $value ) ) {
			// جلوگیری از ذخیره داده‌های بسیار بزرگ.
			if ( strlen( $value ) > 10000 ) {
				return null;
			}
			return sanitize_text_field( $value );
		}

		// فقط آرایه‌های تخت با مقادیر اسکالر.
		if ( is_array( $value ) ) {
			if ( count( $value ) > self::MAX_ARRAY_ITEMS ) {
				return null;
			}

			$clean = array();
			foreach ( $value as $k => $v ) {
				if ( ! $this->is_valid_array_key( $k ) ) {
					return null;
				}

				// رد کردن آرایه تو در تو، object و resource.
				if ( is_array( $v ) || is_object( $v ) || is_resource( $v ) ) {
					return null;
				}

				$sanitized = $this->sanitize_value( $v );
				if ( null === $sanitized && null !== $v ) {
					return null;
				}

				$clean[ $k ] = $sanitized;
			}
			return $clean;
		}

		// اشیاء، منابع و انواع دیگر پذیرفته نمی‌شوند.
		return null;
	}

	/**
	 * دریافت یک تنظیم.
	 *
	 * @param string $key     کلید تنظیم.
	 * @param mixed  $default مقدار پیش‌فرض در صورت نبود تنظیم.
	 * @return mixed
	 */
	public function get( $key, $default = null ) {
		if ( ! $this->is_valid_key( $key ) ) {
			return $default;
		}

		$settings = $this->load();

		if ( array_key_exists( $key, $settings ) ) {
			return $settings[ $key ];
		}

		return $default;
	}

	/**
	 * ثبت یا به‌روزرسانی یک تنظیم.
	 *
	 * فقط از مسیرهای داخلی و با کلید معتبر قابل فراخوانی است.
	 * این متد API عمومی بدون کنترل دسترسی ایجاد نمی‌کند.
	 *
	 * @param string $key   کلید تنظیم.
	 * @param mixed  $value مقدار.
	 * @return bool موفقیت عملیات.
	 */
	public function set( $key, $value ) {
		if ( ! $this->is_valid_key( $key ) ) {
			return false;
		}

		$sanitized = $this->sanitize_value( $value );

		if ( null === $sanitized && null !== $value ) {
			// مقدار نامعتبر بود.
			return false;
		}

		$settings         = $this->load();
		$settings[ $key ] = $sanitized;

		return $this->persist( $settings );
	}

	/**
	 * حذف یک تنظیم.
	 *
	 * @param string $key کلید تنظیم.
	 * @return bool
	 */
	public function delete( $key ) {
		if ( ! $this->is_valid_key( $key ) ) {
			return false;
		}

		$settings = $this->load();

		if ( ! array_key_exists( $key, $settings ) ) {
			return true;
		}

		unset( $settings[ $key ] );

		return $this->persist( $settings );
	}

	/**
	 * دریافت مجموعه تنظیمات.
	 *
	 * در صورت ارسال پیشوند، فقط کلیدهای شروع‌شده با آن پیشوند برگردانده می‌شوند.
	 * بدون پیشوند، کل مجموعه تنظیمات Core برگردانده می‌شود.
	 *
	 * @param string|null $prefix پیشوند اختیاری برای فیلتر.
	 * @return array
	 */
	public function get_all( $prefix = null ) {
		$settings = $this->load();

		if ( null === $prefix || '' === $prefix ) {
			return $settings;
		}

		if ( ! is_string( $prefix ) ) {
			return array();
		}

		$filtered = array();
		foreach ( $settings as $key => $value ) {
			if ( 0 === strpos( $key, $prefix ) ) {
				$filtered[ $key ] = $value;
			}
		}

		return $filtered;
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
