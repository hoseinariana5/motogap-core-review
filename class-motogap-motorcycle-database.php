<?php
/**
 * ماژول Motorcycle Database
 *
 * نگهداری سبک برند، مدل، variant و مشخصات فنی.
 *
 * @package MotoGap
 */

defined( 'ABSPATH' ) || exit;

/**
 * API داخلی پایگاه داده موتورسیکلت.
 *
 * ذخیره‌سازی: یک option وردپرس به‌صورت آرایه ساخت‌یافته.
 */
final class MotoGap_Motorcycle_Database {

	/**
	 * کلید option.
	 *
	 * @var string
	 */
	const OPTION_KEY = 'motogap_motorcycle_database';

	/**
	 * نمونه واحد.
	 *
	 * @var MotoGap_Motorcycle_Database|null
	 */
	private static $instance = null;

	/**
	 * کش داده.
	 *
	 * @var array|null
	 */
	private $data = null;

	/**
	 * دریافت نمونه.
	 *
	 * @return MotoGap_Motorcycle_Database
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
	 * اسکیمای مشخصات فنی پایه.
	 *
	 * group, type (int|float|string|bool), unit (اختیاری), label.
	 *
	 * @return array
	 */
	public function get_spec_schema() {
		return array(
			// موتور و پیشرانه
			'engine_displacement_cc' => array(
				'group' => 'engine',
				'type'  => 'int',
				'unit'  => 'cc',
				'label' => 'Displacement',
			),
			'engine_cylinders'       => array(
				'group' => 'engine',
				'type'  => 'int',
				'unit'  => '',
				'label' => 'Cylinders',
			),
			'engine_max_power_hp'    => array(
				'group' => 'engine',
				'type'  => 'float',
				'unit'  => 'hp',
				'label' => 'Max Power',
			),
			'engine_cooling'         => array(
				'group' => 'engine',
				'type'  => 'string',
				'unit'  => '',
				'label' => 'Cooling',
			),
			// انتقال قدرت
			'drivetrain_transmission' => array(
				'group' => 'drivetrain',
				'type'  => 'string',
				'unit'  => '',
				'label' => 'Transmission',
			),
			'drivetrain_drive_type'    => array(
				'group' => 'drivetrain',
				'type'  => 'string',
				'unit'  => '',
				'label' => 'Drive Type',
			),
			// ابعاد و وزن
			'dimensions_wet_weight_kg'  => array(
				'group' => 'dimensions',
				'type'  => 'float',
				'unit'  => 'kg',
				'label' => 'Wet Weight',
			),
			'dimensions_seat_height_mm' => array(
				'group' => 'dimensions',
				'type'  => 'int',
				'unit'  => 'mm',
				'label' => 'Seat Height',
			),
			// شاسی و تعلیق
			'chassis_frame_type' => array(
				'group' => 'chassis',
				'type'  => 'string',
				'unit'  => '',
				'label' => 'Frame Type',
			),
			// ترمز
			'brakes_abs' => array(
				'group' => 'brakes',
				'type'  => 'bool',
				'unit'  => '',
				'label' => 'ABS',
			),
			// چرخ و تایر
			'wheels_front_tire' => array(
				'group' => 'wheels',
				'type'  => 'string',
				'unit'  => '',
				'label' => 'Front Tire',
			),
			'wheels_rear_tire'  => array(
				'group' => 'wheels',
				'type'  => 'string',
				'unit'  => '',
				'label' => 'Rear Tire',
			),
			// ظرفیت‌ها
			'capacities_fuel_l' => array(
				'group' => 'capacities',
				'type'  => 'float',
				'unit'  => 'L',
				'label' => 'Fuel Capacity',
			),
			// امکانات و تجهیزات
			'features_ride_modes' => array(
				'group' => 'features',
				'type'  => 'bool',
				'unit'  => '',
				'label' => 'Ride Modes',
			),
		);
	}

	/**
	 * بارگذاری داده از دیتابیس.
	 *
	 * @return array
	 */
	private function load() {
		if ( null !== $this->data ) {
			return $this->data;
		}

		$stored = get_option( self::OPTION_KEY, null );

		if ( ! is_array( $stored ) ) {
			$stored = array(
				'brands'   => array(),
				'models'   => array(),
				'variants' => array(),
			);
		}

		foreach ( array( 'brands', 'models', 'variants' ) as $bucket ) {
			if ( ! isset( $stored[ $bucket ] ) || ! is_array( $stored[ $bucket ] ) ) {
				$stored[ $bucket ] = array();
			}
		}

		$this->data = $stored;
		return $this->data;
	}

	/**
	 * ذخیره داده.
	 *
	 * @param array $data داده کامل.
	 * @return bool
	 */
	private function persist( array $data ) {
		$result = update_option( self::OPTION_KEY, $data, false );

		if ( false === $result ) {
			$current = get_option( self::OPTION_KEY, null );
			if ( $current === $data ) {
				// مقدار تغییری نکرده؛ موفقیت بدون هوک.
				$this->data = $data;
				return true;
			}
			return false;
		}

		$this->data = $data;
		/**
		 * پس از تغییر موفق داده‌های موتورسیکلت.
		 */
		do_action( 'motogap_motorcycle_data_changed' );
		return true;
	}

	/**
	 * تولید شناسه یکتا داخل یک سطل.
	 *
	 * @param array $items فهرست موجود.
	 * @return string
	 */
	private function generate_id( array $items ) {
		do {
			$id = wp_generate_password( 12, false, false );
		} while ( isset( $items[ $id ] ) );

		return $id;
	}

	/**
	 * پاک‌سازی نام نمایشی.
	 *
	 * @param mixed $name نام.
	 * @return string|null
	 */
	private function sanitize_name( $name ) {
		if ( ! is_string( $name ) ) {
			return null;
		}
		$name = sanitize_text_field( $name );
		$name = trim( $name );
		if ( '' === $name || strlen( $name ) > 191 ) {
			return null;
		}
		return $name;
	}

	/**
	 * بررسی مجوز مدیریت.
	 *
	 * @return bool
	 */
	private function can_manage() {
		return current_user_can( 'manage_options' );
	}

	/**
	 * اعتبارسنجی و نرمال‌سازی مقدار مشخصه بر اساس اسکیما.
	 *
	 * مقدار خالی (null) با صفر اشتباه نمی‌شود.
	 *
	 * @param string $key   کلید مشخصه.
	 * @param mixed  $value مقدار.
	 * @return array|null آرایه با کلید value یا null در صورت نامعتبر.
	 */
	private function sanitize_spec_value( $key, $value ) {
		$schema = $this->get_spec_schema();
		if ( ! isset( $schema[ $key ] ) ) {
			return null;
		}

		$type = $schema[ $key ]['type'];

		// مقدار خالی صریح.
		if ( null === $value || '' === $value ) {
			return array( 'value' => null );
		}

		switch ( $type ) {
			case 'int':
				if ( is_string( $value ) && is_numeric( $value ) && (string) (int) $value === (string) ( 0 + $value ) ) {
					$value = (int) $value;
				}
				if ( is_float( $value ) ) {
					// جلوگیری از تبدیل بی‌صدای اعشار به صحیح.
					return null;
				}
				if ( ! is_int( $value ) ) {
					return null;
				}
				return array( 'value' => $value );

			case 'float':
				if ( is_string( $value ) && is_numeric( $value ) ) {
					$value = (float) $value;
				}
				if ( ! is_int( $value ) && ! is_float( $value ) ) {
					return null;
				}
				return array( 'value' => (float) $value );

			case 'bool':
				if ( is_bool( $value ) ) {
					return array( 'value' => $value );
				}
				if ( 1 === $value || '1' === $value || 'true' === $value ) {
					return array( 'value' => true );
				}
				if ( 0 === $value || '0' === $value || 'false' === $value ) {
					return array( 'value' => false );
				}
				return null;

			case 'string':
				if ( ! is_string( $value ) && ! is_numeric( $value ) ) {
					return null;
				}
				$value = sanitize_text_field( (string) $value );
				$value = trim( $value );
				if ( strlen( $value ) > 191 ) {
					return null;
				}
				return array( 'value' => $value );

			default:
				return null;
		}
	}

	/**
	 * پاک‌سازی منبع و یادداشت.
	 *
	 * @param mixed $text متن.
	 * @param int   $max  حداکثر طول.
	 * @return string
	 */
	private function sanitize_meta_text( $text, $max = 255 ) {
		if ( ! is_string( $text ) ) {
			return '';
		}
		$text = sanitize_text_field( $text );
		$text = trim( $text );
		if ( strlen( $text ) > $max ) {
			$text = substr( $text, 0, $max );
		}
		return $text;
	}

	// -------------------------------------------------------------------------
	// Brand API
	// -------------------------------------------------------------------------

	/**
	 * دریافت همه برندها.
	 *
	 * @return array
	 */
	public function get_brands() {
		$data = $this->load();
		return $data['brands'];
	}

	/**
	 * دریافت یک برند.
	 *
	 * @param string $id شناسه.
	 * @return array|null
	 */
	public function get_brand( $id ) {
		if ( ! is_string( $id ) || '' === $id ) {
			return null;
		}
		$data = $this->load();
		return isset( $data['brands'][ $id ] ) ? $data['brands'][ $id ] : null;
	}

	/**
	 * افزودن برند.
	 *
	 * @param string $name نام برند.
	 * @return string|false
	 */
	public function add_brand( $name ) {
		if ( ! $this->can_manage() ) {
			return false;
		}

		$name = $this->sanitize_name( $name );
		if ( null === $name ) {
			return false;
		}

		$data = $this->load();
		$id   = $this->generate_id( $data['brands'] );

		$data['brands'][ $id ] = array(
			'id'   => $id,
			'name' => $name,
		);

		return $this->persist( $data ) ? $id : false;
	}

	/**
	 * به‌روزرسانی برند.
	 *
	 * @param string $id   شناسه.
	 * @param string $name نام جدید.
	 * @return bool
	 */
	public function update_brand( $id, $name ) {
		if ( ! $this->can_manage() ) {
			return false;
		}

		if ( ! is_string( $id ) || '' === $id ) {
			return false;
		}

		$name = $this->sanitize_name( $name );
		if ( null === $name ) {
			return false;
		}

		$data = $this->load();
		if ( ! isset( $data['brands'][ $id ] ) ) {
			return false;
		}

		$data['brands'][ $id ]['name'] = $name;
		return $this->persist( $data );
	}

	/**
	 * حذف برند و وابسته‌ها.
	 *
	 * @param string $id شناسه برند.
	 * @return bool
	 */
	public function delete_brand( $id ) {
		if ( ! $this->can_manage() ) {
			return false;
		}

		if ( ! is_string( $id ) || '' === $id ) {
			return false;
		}

		$data = $this->load();
		if ( ! isset( $data['brands'][ $id ] ) ) {
			return false;
		}

		foreach ( $data['models'] as $model_id => $model ) {
			if ( isset( $model['brand_id'] ) && $model['brand_id'] === $id ) {
				foreach ( $data['variants'] as $variant_id => $variant ) {
					if ( isset( $variant['model_id'] ) && $variant['model_id'] === $model_id ) {
						unset( $data['variants'][ $variant_id ] );
					}
				}
				unset( $data['models'][ $model_id ] );
			}
		}

		unset( $data['brands'][ $id ] );
		return $this->persist( $data );
	}

	// -------------------------------------------------------------------------
	// Model API
	// -------------------------------------------------------------------------

	/**
	 * دریافت مدل‌ها.
	 *
	 * @param string|null $brand_id فیلتر برند.
	 * @return array
	 */
	public function get_models( $brand_id = null ) {
		$data   = $this->load();
		$models = $data['models'];

		if ( null === $brand_id ) {
			return $models;
		}

		if ( ! is_string( $brand_id ) || '' === $brand_id ) {
			return array();
		}

		$filtered = array();
		foreach ( $models as $id => $model ) {
			if ( isset( $model['brand_id'] ) && $model['brand_id'] === $brand_id ) {
				$filtered[ $id ] = $model;
			}
		}
		return $filtered;
	}

	/**
	 * دریافت یک مدل.
	 *
	 * @param string $id شناسه.
	 * @return array|null
	 */
	public function get_model( $id ) {
		if ( ! is_string( $id ) || '' === $id ) {
			return null;
		}
		$data = $this->load();
		return isset( $data['models'][ $id ] ) ? $data['models'][ $id ] : null;
	}

	/**
	 * افزودن مدل.
	 *
	 * @param string $brand_id شناسه برند.
	 * @param string $name     نام مدل.
	 * @return string|false
	 */
	public function add_model( $brand_id, $name ) {
		if ( ! $this->can_manage() ) {
			return false;
		}

		if ( ! is_string( $brand_id ) || '' === $brand_id ) {
			return false;
		}

		$name = $this->sanitize_name( $name );
		if ( null === $name ) {
			return false;
		}

		$data = $this->load();
		if ( ! isset( $data['brands'][ $brand_id ] ) ) {
			return false;
		}

		$id = $this->generate_id( $data['models'] );

		$data['models'][ $id ] = array(
			'id'       => $id,
			'brand_id' => $brand_id,
			'name'     => $name,
		);

		return $this->persist( $data ) ? $id : false;
	}

	/**
	 * به‌روزرسانی مدل.
	 *
	 * @param string      $id       شناسه.
	 * @param string      $name     نام.
	 * @param string|null $brand_id برند جدید.
	 * @return bool
	 */
	public function update_model( $id, $name, $brand_id = null ) {
		if ( ! $this->can_manage() ) {
			return false;
		}

		if ( ! is_string( $id ) || '' === $id ) {
			return false;
		}

		$name = $this->sanitize_name( $name );
		if ( null === $name ) {
			return false;
		}

		$data = $this->load();
		if ( ! isset( $data['models'][ $id ] ) ) {
			return false;
		}

		if ( null !== $brand_id ) {
			if ( ! is_string( $brand_id ) || ! isset( $data['brands'][ $brand_id ] ) ) {
				return false;
			}
			$data['models'][ $id ]['brand_id'] = $brand_id;
		}

		$data['models'][ $id ]['name'] = $name;
		return $this->persist( $data );
	}

	/**
	 * حذف مدل و variantهای وابسته.
	 *
	 * @param string $id شناسه.
	 * @return bool
	 */
	public function delete_model( $id ) {
		if ( ! $this->can_manage() ) {
			return false;
		}

		if ( ! is_string( $id ) || '' === $id ) {
			return false;
		}

		$data = $this->load();
		if ( ! isset( $data['models'][ $id ] ) ) {
			return false;
		}

		foreach ( $data['variants'] as $variant_id => $variant ) {
			if ( isset( $variant['model_id'] ) && $variant['model_id'] === $id ) {
				unset( $data['variants'][ $variant_id ] );
			}
		}

		unset( $data['models'][ $id ] );
		return $this->persist( $data );
	}

	// -------------------------------------------------------------------------
	// Variant API
	// -------------------------------------------------------------------------

	/**
	 * دریافت variantها.
	 *
	 * @param string|null $model_id فیلتر مدل.
	 * @return array
	 */
	public function get_variants( $model_id = null ) {
		$data     = $this->load();
		$variants = $data['variants'];

		if ( null === $model_id ) {
			return $variants;
		}

		if ( ! is_string( $model_id ) || '' === $model_id ) {
			return array();
		}

		$filtered = array();
		foreach ( $variants as $id => $variant ) {
			if ( isset( $variant['model_id'] ) && $variant['model_id'] === $model_id ) {
				$filtered[ $id ] = $variant;
			}
		}
		return $filtered;
	}

	/**
	 * دریافت یک variant.
	 *
	 * @param string $id شناسه.
	 * @return array|null
	 */
	public function get_variant( $id ) {
		if ( ! is_string( $id ) || '' === $id ) {
			return null;
		}
		$data = $this->load();
		return isset( $data['variants'][ $id ] ) ? $data['variants'][ $id ] : null;
	}

	/**
	 * افزودن variant.
	 *
	 * @param string $model_id شناسه مدل.
	 * @param string $name     نام.
	 * @return string|false
	 */
	public function add_variant( $model_id, $name ) {
		if ( ! $this->can_manage() ) {
			return false;
		}

		if ( ! is_string( $model_id ) || '' === $model_id ) {
			return false;
		}

		$name = $this->sanitize_name( $name );
		if ( null === $name ) {
			return false;
		}

		$data = $this->load();
		if ( ! isset( $data['models'][ $model_id ] ) ) {
			return false;
		}

		$id = $this->generate_id( $data['variants'] );

		$data['variants'][ $id ] = array(
			'id'       => $id,
			'model_id' => $model_id,
			'name'     => $name,
			'specs'    => array(),
		);

		return $this->persist( $data ) ? $id : false;
	}

	/**
	 * به‌روزرسانی variant.
	 *
	 * @param string      $id       شناسه.
	 * @param string      $name     نام.
	 * @param string|null $model_id مدل جدید.
	 * @return bool
	 */
	public function update_variant( $id, $name, $model_id = null ) {
		if ( ! $this->can_manage() ) {
			return false;
		}

		if ( ! is_string( $id ) || '' === $id ) {
			return false;
		}

		$name = $this->sanitize_name( $name );
		if ( null === $name ) {
			return false;
		}

		$data = $this->load();
		if ( ! isset( $data['variants'][ $id ] ) ) {
			return false;
		}

		if ( null !== $model_id ) {
			if ( ! is_string( $model_id ) || ! isset( $data['models'][ $model_id ] ) ) {
				return false;
			}
			$data['variants'][ $id ]['model_id'] = $model_id;
		}

		$data['variants'][ $id ]['name'] = $name;
		return $this->persist( $data );
	}

	/**
	 * حذف variant (به‌همراه مشخصات).
	 *
	 * @param string $id شناسه.
	 * @return bool
	 */
	public function delete_variant( $id ) {
		if ( ! $this->can_manage() ) {
			return false;
		}

		if ( ! is_string( $id ) || '' === $id ) {
			return false;
		}

		$data = $this->load();
		if ( ! isset( $data['variants'][ $id ] ) ) {
			return false;
		}

		unset( $data['variants'][ $id ] );
		return $this->persist( $data );
	}

	// -------------------------------------------------------------------------
	// Specs API (متصل به Variant)
	// -------------------------------------------------------------------------

	/**
	 * دریافت مشخصات یک variant.
	 *
	 * خروجی شامل value، source، note و در صورت امکان meta اسکیما است.
	 *
	 * @param string $variant_id شناسه variant.
	 * @return array|null null اگر variant وجود نداشته باشد.
	 */
	public function get_variant_specs( $variant_id ) {
		if ( ! is_string( $variant_id ) || '' === $variant_id ) {
			return null;
		}

		$data = $this->load();
		if ( ! isset( $data['variants'][ $variant_id ] ) ) {
			return null;
		}

		$raw    = isset( $data['variants'][ $variant_id ]['specs'] ) && is_array( $data['variants'][ $variant_id ]['specs'] )
			? $data['variants'][ $variant_id ]['specs']
			: array();
		$schema = $this->get_spec_schema();
		$result = array();

		foreach ( $raw as $key => $entry ) {
			if ( ! isset( $schema[ $key ] ) || ! is_array( $entry ) ) {
				continue;
			}
			$result[ $key ] = array(
				'value'  => array_key_exists( 'value', $entry ) ? $entry['value'] : null,
				'source' => isset( $entry['source'] ) ? $entry['source'] : '',
				'note'   => isset( $entry['note'] ) ? $entry['note'] : '',
				'group'  => $schema[ $key ]['group'],
				'type'   => $schema[ $key ]['type'],
				'unit'   => $schema[ $key ]['unit'],
				'label'  => $schema[ $key ]['label'],
			);
		}

		return $result;
	}

	/**
	 * ثبت یا به‌روزرسانی یک مشخصه.
	 *
	 * @param string $variant_id شناسه variant.
	 * @param string $key        کلید مشخصه (طبق اسکیما).
	 * @param mixed  $value      مقدار (null برای خالی بودن).
	 * @param string $source     منبع اطلاعات.
	 * @param string $note       یادداشت کوتاه.
	 * @return bool
	 */
	public function set_variant_spec( $variant_id, $key, $value, $source = '', $note = '' ) {
		if ( ! $this->can_manage() ) {
			return false;
		}

		if ( ! is_string( $variant_id ) || '' === $variant_id ) {
			return false;
		}

		if ( ! is_string( $key ) || '' === $key ) {
			return false;
		}

		$sanitized = $this->sanitize_spec_value( $key, $value );
		if ( null === $sanitized ) {
			return false;
		}

		$data = $this->load();
		if ( ! isset( $data['variants'][ $variant_id ] ) ) {
			return false;
		}

		if ( ! isset( $data['variants'][ $variant_id ]['specs'] ) || ! is_array( $data['variants'][ $variant_id ]['specs'] ) ) {
			$data['variants'][ $variant_id ]['specs'] = array();
		}

		$data['variants'][ $variant_id ]['specs'][ $key ] = array(
			'value'  => $sanitized['value'],
			'source' => $this->sanitize_meta_text( $source ),
			'note'   => $this->sanitize_meta_text( $note ),
		);

		return $this->persist( $data );
	}

	/**
	 * ثبت چند مشخصه به‌صورت یکجا.
	 *
	 * هر آیتم: key => value یا key => array( value, source, note )
	 *
	 * @param string $variant_id شناسه variant.
	 * @param array  $specs      فهرست مشخصات.
	 * @return bool
	 */
	public function set_variant_specs( $variant_id, array $specs ) {
		if ( ! $this->can_manage() ) {
			return false;
		}

		if ( ! is_string( $variant_id ) || '' === $variant_id ) {
			return false;
		}

		$data = $this->load();
		if ( ! isset( $data['variants'][ $variant_id ] ) ) {
			return false;
		}

		if ( ! isset( $data['variants'][ $variant_id ]['specs'] ) || ! is_array( $data['variants'][ $variant_id ]['specs'] ) ) {
			$data['variants'][ $variant_id ]['specs'] = array();
		}

		$changed = false;

		foreach ( $specs as $key => $entry ) {
			if ( ! is_string( $key ) ) {
				return false;
			}

			$value  = $entry;
			$source = '';
			$note   = '';

			if ( is_array( $entry ) ) {
				$value  = array_key_exists( 'value', $entry ) ? $entry['value'] : null;
				$source = isset( $entry['source'] ) ? $entry['source'] : '';
				$note   = isset( $entry['note'] ) ? $entry['note'] : '';
			}

			$sanitized = $this->sanitize_spec_value( $key, $value );
			if ( null === $sanitized ) {
				return false;
			}

			$data['variants'][ $variant_id ]['specs'][ $key ] = array(
				'value'  => $sanitized['value'],
				'source' => $this->sanitize_meta_text( $source ),
				'note'   => $this->sanitize_meta_text( $note ),
			);
			$changed = true;
		}

		if ( ! $changed ) {
			return true;
		}

		return $this->persist( $data );
	}

	/**
	 * حذف یک مشخصه از variant.
	 *
	 * @param string $variant_id شناسه.
	 * @param string $key        کلید مشخصه.
	 * @return bool
	 */
	public function delete_variant_spec( $variant_id, $key ) {
		if ( ! $this->can_manage() ) {
			return false;
		}

		if ( ! is_string( $variant_id ) || '' === $variant_id ) {
			return false;
		}

		if ( ! is_string( $key ) || '' === $key ) {
			return false;
		}

		$data = $this->load();
		if ( ! isset( $data['variants'][ $variant_id ] ) ) {
			return false;
		}

		if ( ! isset( $data['variants'][ $variant_id ]['specs'][ $key ] ) ) {
			return true;
		}

		unset( $data['variants'][ $variant_id ]['specs'][ $key ] );
		return $this->persist( $data );
	}

	/**
	 * پاک کردن همه مشخصات یک variant.
	 *
	 * @param string $variant_id شناسه.
	 * @return bool
	 */
	public function clear_variant_specs( $variant_id ) {
		if ( ! $this->can_manage() ) {
			return false;
		}

		if ( ! is_string( $variant_id ) || '' === $variant_id ) {
			return false;
		}

		$data = $this->load();
		if ( ! isset( $data['variants'][ $variant_id ] ) ) {
			return false;
		}

		$data['variants'][ $variant_id ]['specs'] = array();
		return $this->persist( $data );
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
