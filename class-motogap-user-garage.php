<?php
/**
 * گاراژ موتورسیکلت کاربر
 *
 * @package MotoGap
 */

defined( 'ABSPATH' ) || exit;

/**
 * مدیریت موتورسیکلت‌های شخصی روی حساب وردپرس.
 *
 * ذخیره: user meta با کلید _motogap_garage
 */
final class MotoGap_User_Garage {

	/**
	 * کلید user meta.
	 *
	 * @var string
	 */
	const META_KEY = '_motogap_garage';

	/**
	 * حداکثر تعداد موتور در گاراژ هر کاربر.
	 *
	 * @var int
	 */
	const MAX_BIKES = 20;

	/**
	 * نمونه واحد.
	 *
	 * @var MotoGap_User_Garage|null
	 */
	private static $instance = null;

	/**
	 * @return MotoGap_User_Garage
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
	private function __construct() {}

	/**
	 * دسترسی به Motorcycle Database.
	 *
	 * @return MotoGap_Motorcycle_Database|null
	 */
	private function db() {
		if ( ! class_exists( 'MotoGap_Motorcycle_Database', false ) ) {
			return null;
		}
		return MotoGap_Motorcycle_Database::instance();
	}

	/**
	 * شناسه کاربر جاری یا مشخص‌شده.
	 *
	 * @param int $user_id شناسه (0 = جاری).
	 * @return int
	 */
	private function resolve_user_id( $user_id = 0 ) {
		$user_id = absint( $user_id );
		if ( $user_id > 0 ) {
			return $user_id;
		}
		return get_current_user_id();
	}

	/**
	 * آیا کاربر می‌تواند گاراژ این شناسه را ببیند/ویرایش کند؟
	 *
	 * @param int $user_id مالک.
	 * @return bool
	 */
	private function can_access( $user_id ) {
		$user_id = absint( $user_id );
		if ( $user_id <= 0 ) {
			return false;
		}

		$current = get_current_user_id();
		if ( $current <= 0 ) {
			return false;
		}

		if ( $current === $user_id ) {
			return true;
		}

		// مدیر می‌تواند برای پشتیبانی دسترسی داشته باشد.
		return current_user_can( 'manage_options' );
	}

	/**
	 * خواندن گاراژ خام.
	 *
	 * @param int $user_id شناسه کاربر.
	 * @return array
	 */
	private function read_garage( $user_id ) {
		$raw = get_user_meta( $user_id, self::META_KEY, true );
		if ( ! is_array( $raw ) ) {
			return array();
		}

		$clean = array();
		foreach ( $raw as $bike ) {
			if ( ! is_array( $bike ) || empty( $bike['id'] ) ) {
				continue;
			}
			$clean[ $bike['id'] ] = $bike;
		}
		return $clean;
	}

	/**
	 * ذخیره گاراژ.
	 *
	 * @param int   $user_id شناسه کاربر.
	 * @param array $garage  داده.
	 * @return bool
	 */
	private function write_garage( $user_id, array $garage ) {
		$current = get_user_meta( $user_id, self::META_KEY, true );
		if ( $current == $garage ) { // phpcs:ignore Universal.Operators.StrictComparisons
			return true;
		}
		$result = update_user_meta( $user_id, self::META_KEY, $garage );
		if ( false === $result ) {
			return get_user_meta( $user_id, self::META_KEY, true ) == $garage; // phpcs:ignore
		}
		return true;
	}

	/**
	 * تولید شناسه یکتا برای رکورد گاراژ.
	 *
	 * @param array $garage گاراژ فعلی.
	 * @return string
	 */
	private function generate_id( array $garage ) {
		do {
			$id = wp_generate_password( 12, false, false );
		} while ( isset( $garage[ $id ] ) );
		return $id;
	}

	/**
	 * اعتبارسنجی برند / مدل / Variant و ارتباط آن‌ها.
	 *
	 * @param string $brand_id   برند.
	 * @param string $model_id   مدل.
	 * @param string $variant_id variant (اختیاری).
	 * @return bool
	 */
	private function validate_hierarchy( $brand_id, $model_id, $variant_id = '' ) {
		$db = $this->db();
		if ( null === $db ) {
			return false;
		}

		if ( ! is_string( $brand_id ) || ! is_string( $model_id ) ) {
			return false;
		}

		$brand = $db->get_brand( $brand_id );
		$model = $db->get_model( $model_id );
		if ( null === $brand || null === $model ) {
			return false;
		}

		if ( ! isset( $model['brand_id'] ) || $model['brand_id'] !== $brand_id ) {
			return false;
		}

		if ( '' !== $variant_id && null !== $variant_id ) {
			if ( ! is_string( $variant_id ) ) {
				return false;
			}
			$variant = $db->get_variant( $variant_id );
			if ( null === $variant ) {
				return false;
			}
			if ( ! isset( $variant['model_id'] ) || $variant['model_id'] !== $model_id ) {
				return false;
			}
		}

		return true;
	}

	/**
	 * نرمال‌سازی فیلدهای اختیاری ورودی.
	 *
	 * @param array $input ورودی.
	 * @return array|null
	 */
	private function sanitize_optional_fields( array $input ) {
		$out = array(
			'year'       => null,
			'color'      => '',
			'image_id'   => 0,
		);

		if ( isset( $input['year'] ) && '' !== $input['year'] && null !== $input['year'] ) {
			$year = absint( $input['year'] );
			$current_year = (int) gmdate( 'Y' ) + 1;
			if ( $year < 1970 || $year > $current_year ) {
				return null;
			}
			$out['year'] = $year;
		}

		if ( isset( $input['color'] ) && is_string( $input['color'] ) ) {
			$color = sanitize_text_field( $input['color'] );
			$color = trim( $color );
			if ( strlen( $color ) > 64 ) {
				return null;
			}
			$out['color'] = $color;
		}

		if ( isset( $input['image_id'] ) ) {
			$image_id = absint( $input['image_id'] );
			if ( $image_id > 0 ) {
				if ( ! wp_attachment_is_image( $image_id ) ) {
					return null;
				}
				if ( ! current_user_can( 'edit_post', $image_id ) && ! current_user_can( 'manage_options' ) ) {
					return null;
				}
				$out['image_id'] = $image_id;
			}
		}

		return $out;
	}

	/**
	 * افزودن موتورسیکلت به گاراژ.
	 *
	 * @param array $data {
	 *     @type string $brand_id
	 *     @type string $model_id
	 *     @type string $variant_id اختیاری
	 *     @type int    $year اختیاری
	 *     @type string $color اختیاری
	 *     @type int    $image_id اختیاری
	 *     @type bool   $is_default اختیاری
	 * }
	 * @param int $user_id مالک (0 = جاری).
	 * @return string|false شناسه رکورد یا false.
	 */
	public function add_bike( array $data, $user_id = 0 ) {
		$user_id = $this->resolve_user_id( $user_id );
		if ( ! $this->can_access( $user_id ) ) {
			return false;
		}

		$brand_id   = isset( $data['brand_id'] ) ? $data['brand_id'] : '';
		$model_id   = isset( $data['model_id'] ) ? $data['model_id'] : '';
		$variant_id = isset( $data['variant_id'] ) ? $data['variant_id'] : '';

		if ( ! $this->validate_hierarchy( $brand_id, $model_id, $variant_id ) ) {
			return false;
		}

		$optional = $this->sanitize_optional_fields( $data );
		if ( null === $optional ) {
			return false;
		}

		$garage = $this->read_garage( $user_id );
		if ( count( $garage ) >= self::MAX_BIKES ) {
			return false;
		}

		// جلوگیری از رکورد کاملاً تکراری (همان brand/model/variant/year/color).
		foreach ( $garage as $existing ) {
			if (
				isset( $existing['brand_id'], $existing['model_id'] )
				&& $existing['brand_id'] === $brand_id
				&& $existing['model_id'] === $model_id
				&& ( isset( $existing['variant_id'] ) ? $existing['variant_id'] : '' ) === (string) $variant_id
				&& ( isset( $existing['year'] ) ? $existing['year'] : null ) === $optional['year']
				&& ( isset( $existing['color'] ) ? $existing['color'] : '' ) === $optional['color']
			) {
				return false;
			}
		}

		$id = $this->generate_id( $garage );
		$is_default = ! empty( $data['is_default'] ) || empty( $garage );

		if ( $is_default ) {
			foreach ( $garage as $bid => $bike ) {
				$garage[ $bid ]['is_default'] = false;
			}
		}

		$garage[ $id ] = array(
			'id'         => $id,
			'brand_id'   => $brand_id,
			'model_id'   => $model_id,
			'variant_id' => is_string( $variant_id ) ? $variant_id : '',
			'year'       => $optional['year'],
			'color'      => $optional['color'],
			'image_id'   => $optional['image_id'],
			'is_default' => (bool) $is_default,
			'created_at' => time(),
			'updated_at' => time(),
		);

		return $this->write_garage( $user_id, $garage ) ? $id : false;
	}

	/**
	 * ویرایش موتورسیکلت.
	 *
	 * @param string $bike_id شناسه رکورد.
	 * @param array  $data    فیلدها.
	 * @param int    $user_id مالک.
	 * @return bool
	 */
	public function update_bike( $bike_id, array $data, $user_id = 0 ) {
		$user_id = $this->resolve_user_id( $user_id );
		if ( ! $this->can_access( $user_id ) ) {
			return false;
		}

		if ( ! is_string( $bike_id ) || '' === $bike_id ) {
			return false;
		}

		$garage = $this->read_garage( $user_id );
		if ( ! isset( $garage[ $bike_id ] ) ) {
			return false;
		}

		$bike = $garage[ $bike_id ];

		$brand_id   = array_key_exists( 'brand_id', $data ) ? $data['brand_id'] : $bike['brand_id'];
		$model_id   = array_key_exists( 'model_id', $data ) ? $data['model_id'] : $bike['model_id'];
		$variant_id = array_key_exists( 'variant_id', $data ) ? $data['variant_id'] : $bike['variant_id'];

		if ( ! $this->validate_hierarchy( $brand_id, $model_id, $variant_id ) ) {
			return false;
		}

		// جلوگیری از تکراری شدن با رکورد دیگر پس از ویرایش.
		$year_for_dup = array_key_exists( 'year', $data ) ? ( isset( $data['year'] ) ? $data['year'] : null ) : ( isset( $bike['year'] ) ? $bike['year'] : null );
		$color_for_dup = array_key_exists( 'color', $data ) ? ( is_string( $data['color'] ) ? sanitize_text_field( $data['color'] ) : '' ) : ( isset( $bike['color'] ) ? $bike['color'] : '' );
		foreach ( $garage as $other_id => $existing ) {
			if ( $other_id === $bike_id ) {
				continue;
			}
			if (
				isset( $existing['brand_id'], $existing['model_id'] )
				&& $existing['brand_id'] === $brand_id
				&& $existing['model_id'] === $model_id
				&& ( isset( $existing['variant_id'] ) ? $existing['variant_id'] : '' ) === (string) $variant_id
				&& ( isset( $existing['year'] ) ? $existing['year'] : null ) == $year_for_dup
				&& ( isset( $existing['color'] ) ? $existing['color'] : '' ) === $color_for_dup
			) {
				return false;
			}
		}

		// فقط فیلدهای ارسال‌شده در optional اعتبارسنجی شوند.
		$partial = array();
		if ( array_key_exists( 'year', $data ) ) {
			$partial['year'] = $data['year'];
		} else {
			$partial['year'] = isset( $bike['year'] ) ? $bike['year'] : null;
		}
		if ( array_key_exists( 'color', $data ) ) {
			$partial['color'] = $data['color'];
		} else {
			$partial['color'] = isset( $bike['color'] ) ? $bike['color'] : '';
		}

		// تصویر فقط وقتی کلید ارسال شده بررسی شود.
		if ( array_key_exists( 'image_id', $data ) ) {
			$partial['image_id'] = $data['image_id'];
		}

		$optional = $this->sanitize_optional_fields( $partial );
		if ( null === $optional ) {
			return false;
		}

		$bike['brand_id']   = $brand_id;
		$bike['model_id']   = $model_id;
		$bike['variant_id'] = is_string( $variant_id ) ? $variant_id : '';
		$bike['year']       = array_key_exists( 'year', $data ) ? $optional['year'] : ( isset( $bike['year'] ) ? $bike['year'] : null );
		$bike['color']      = array_key_exists( 'color', $data ) ? $optional['color'] : ( isset( $bike['color'] ) ? $bike['color'] : '' );
		if ( array_key_exists( 'image_id', $data ) ) {
			$bike['image_id'] = $optional['image_id'];
		}
		$bike['updated_at'] = time();

		if ( array_key_exists( 'is_default', $data ) && $data['is_default'] ) {
			foreach ( $garage as $bid => $b ) {
				$garage[ $bid ]['is_default'] = false;
			}
			$bike['is_default'] = true;
		}

		$garage[ $bike_id ] = $bike;
		return $this->write_garage( $user_id, $garage );
	}

	/**
	 * حذف موتورسیکلت.
	 *
	 * @param string $bike_id شناسه.
	 * @param int    $user_id مالک.
	 * @return bool
	 */
	public function delete_bike( $bike_id, $user_id = 0 ) {
		$user_id = $this->resolve_user_id( $user_id );
		if ( ! $this->can_access( $user_id ) ) {
			return false;
		}

		if ( ! is_string( $bike_id ) || '' === $bike_id ) {
			return false;
		}

		$garage = $this->read_garage( $user_id );
		if ( ! isset( $garage[ $bike_id ] ) ) {
			return false;
		}

		$was_default = ! empty( $garage[ $bike_id ]['is_default'] );
		unset( $garage[ $bike_id ] );

		if ( $was_default && ! empty( $garage ) ) {
			$first = array_key_first( $garage );
			$garage[ $first ]['is_default'] = true;
		}

		return $this->write_garage( $user_id, $garage );
	}

	/**
	 * فهرست موتورسیکلت‌های کاربر.
	 *
	 * @param int $user_id مالک.
	 * @return array
	 */

	/**
	 * آماده‌سازی نمایش یک رکورد گاراژ بدون تغییر ذخیره‌شده.
	 *
	 * @param array                              $bike رکورد ذخیره‌شده.
	 * @param MotoGap_Motorcycle_Database|null $db   پایگاه.
	 * @return array|null null اگر برای خروجی عادی مناسب نباشد.
	 */
	private function present_bike( array $bike, $db ) {
		$brand_id   = isset( $bike['brand_id'] ) ? $bike['brand_id'] : '';
		$model_id   = isset( $bike['model_id'] ) ? $bike['model_id'] : '';
		$variant_id = isset( $bike['variant_id'] ) ? $bike['variant_id'] : '';

		$display = $bike;
		$display['is_valid'] = true;
		$display['warnings'] = array();

		if ( null === $db ) {
			$display['is_valid'] = false;
			$display['warnings'][] = 'database_unavailable';
			return $display;
		}

		// اگر variant هنوز معتبر است، brand/model را از سلسله‌مراتب فعلی استخراج کن (فقط در خروجی).
		if ( is_string( $variant_id ) && '' !== $variant_id ) {
			$variant = $db->get_variant( $variant_id );
			if ( null === $variant ) {
				$display['warnings'][] = 'variant_missing';
				// variant ذخیره‌شده را در خروجی خالی نشان بده ولی meta را ننویس.
				$display['variant_id'] = '';
				$variant_id = '';
			} else {
				if ( ! empty( $variant['model_id'] ) ) {
					$model_id = $variant['model_id'];
					$display['model_id'] = $model_id;
				}
			}
		}

		$model = ( is_string( $model_id ) && '' !== $model_id ) ? $db->get_model( $model_id ) : null;
		if ( null === $model ) {
			$display['is_valid'] = false;
			$display['warnings'][] = 'model_missing';
			return $display;
		}

		if ( ! empty( $model['brand_id'] ) ) {
			$display['brand_id'] = $model['brand_id'];
			$brand_id = $model['brand_id'];
		}

		$brand = $db->get_brand( $brand_id );
		if ( null === $brand ) {
			$display['is_valid'] = false;
			$display['warnings'][] = 'brand_missing';
			return $display;
		}

		// اگر variant خالی است و مدل معتبر، قابل نمایش است.
		if ( '' !== $variant_id ) {
			$variant = $db->get_variant( $variant_id );
			if ( null === $variant || ( isset( $variant['model_id'] ) && $variant['model_id'] !== $model_id ) ) {
				$display['warnings'][] = 'variant_mismatch';
				$display['variant_id'] = '';
			}
		}

		return $display;
	}

	public function get_bikes( $user_id = 0 ) {
		$user_id = $this->resolve_user_id( $user_id );
		if ( ! $this->can_access( $user_id ) ) {
			return array();
		}

		// فقط خواندن؛ هیچ write روی meta انجام نمی‌شود.
		$garage = $this->read_garage( $user_id );
		$db     = $this->db();
		$out    = array();

		foreach ( $garage as $id => $bike ) {
			$view = $this->present_bike( $bike, $db );
			if ( null === $view ) {
				continue;
			}
			$out[] = $view;
		}

		return $out;
	}

	/**
	 * دریافت یک موتورسیکلت.
	 *
	 * @param string $bike_id شناسه.
	 * @param int    $user_id مالک.
	 * @return array|null
	 */
	public function get_bike( $bike_id, $user_id = 0 ) {
		$user_id = $this->resolve_user_id( $user_id );
		if ( ! $this->can_access( $user_id ) ) {
			return null;
		}

		if ( ! is_string( $bike_id ) || '' === $bike_id ) {
			return null;
		}

		$garage = $this->read_garage( $user_id );
		if ( ! isset( $garage[ $bike_id ] ) ) {
			return null;
		}

		return $this->present_bike( $garage[ $bike_id ], $this->db() );
	}

	/**
	 * تعیین موتورسیکلت پیش‌فرض.
	 *
	 * @param string $bike_id شناسه.
	 * @param int    $user_id مالک.
	 * @return bool
	 */
	public function set_default_bike( $bike_id, $user_id = 0 ) {
		$user_id = $this->resolve_user_id( $user_id );
		if ( ! $this->can_access( $user_id ) ) {
			return false;
		}

		if ( ! is_string( $bike_id ) || '' === $bike_id ) {
			return false;
		}

		$garage = $this->read_garage( $user_id );
		if ( ! isset( $garage[ $bike_id ] ) ) {
			return false;
		}

		foreach ( $garage as $bid => $bike ) {
			$garage[ $bid ]['is_default'] = ( $bid === $bike_id );
		}

		return $this->write_garage( $user_id, $garage );
	}

	/**
	 * دریافت موتورسیکلت پیش‌فرض.
	 *
	 * @param int $user_id مالک.
	 * @return array|null
	 */
	public function get_default_bike( $user_id = 0 ) {
		$bikes = $this->get_bikes( $user_id );
		foreach ( $bikes as $bike ) {
			if ( ! empty( $bike['is_default'] ) ) {
				return $bike;
			}
		}
		return ! empty( $bikes ) ? $bikes[0] : null;
	}

	/**
	 * محتوای مرتبط با موتور پیش‌فرض کاربر (از طریق Content Relations).
	 *
	 * @param int   $user_id مالک.
	 * @param array $args    آرگومان‌های get_content_for_*.
	 * @return array{posts: array, found: int}
	 */
	public function get_related_content_for_default_bike( $user_id = 0, array $args = array() ) {
		$empty = array( 'posts' => array(), 'found' => 0 );

		if ( ! class_exists( 'MotoGap_Content_Relations', false ) ) {
			return $empty;
		}

		$bike = $this->get_default_bike( $user_id );
		if ( null === $bike ) {
			return $empty;
		}

		$rel = MotoGap_Content_Relations::instance();

		if ( ! empty( $bike['variant_id'] ) ) {
			return $rel->get_content_for_variant( $bike['variant_id'], $args );
		}

		if ( ! empty( $bike['model_id'] ) ) {
			return $rel->get_content_for_model( $bike['model_id'], $args );
		}

		if ( ! empty( $bike['brand_id'] ) ) {
			return $rel->get_content_for_brand( $bike['brand_id'], $args );
		}

		return $empty;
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
