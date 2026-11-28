<?php
/**
 * موتور مقایسه موتورسیکلت‌ها (Variant)
 *
 * @package MotoGap
 */

defined( 'ABSPATH' ) || exit;

/**
 * پردازش مقایسه بر اساس Motorcycle Database و مشخصات فنی.
 *
 * مقایسه‌ها ذخیره دائمی نمی‌شوند؛ خروجی در لحظه ساخته می‌شود.
 */
final class MotoGap_Comparison_Engine {

	/**
	 * حداکثر تعداد پیش‌فرض Variant در یک مقایسه.
	 *
	 * @var int
	 */
	const DEFAULT_MAX_ITEMS = 4;

	/**
	 * گروه کش.
	 *
	 * @var string
	 */
	const CACHE_GROUP = 'motogap_comparison';

	/**
	 * ترتیب ثابت گروه‌های مشخصات.
	 *
	 * @var string[]
	 */
	const GROUP_ORDER = array(
		'engine',
		'drivetrain',
		'dimensions',
		'chassis',
		'brakes',
		'wheels',
		'capacities',
		'features',
	);

	/**
	 * نمونه واحد.
	 *
	 * @var MotoGap_Comparison_Engine|null
	 */
	private static $instance = null;

	/**
	 * @return MotoGap_Comparison_Engine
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
	 * دسترسی به پایگاه موتورسیکلت.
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
	 * حداکثر تعداد قابل مقایسه (قابل تنظیم از Settings).
	 *
	 * @return int
	 */
	public function get_max_items() {
		$max = self::DEFAULT_MAX_ITEMS;

		if ( class_exists( 'MotoGap_Settings', false ) ) {
			$settings = MotoGap_Settings::instance();
			$stored   = $settings->get( 'motogap_comparison_max_items', self::DEFAULT_MAX_ITEMS );
			if ( is_int( $stored ) || ( is_string( $stored ) && ctype_digit( (string) $stored ) ) ) {
				$max = (int) $stored;
			}
		}

		return max( 2, min( 8, $max ) );
	}

	/**
	 * اعتبارسنجی و نرمال‌سازی فهرست شناسه Variantها.
	 *
	 * @param array $variant_ids شناسه‌ها.
	 * @return array{valid: string[], invalid: string[], errors: string[]}
	 */
	public function validate_variant_ids( array $variant_ids ) {
		$db = $this->db();
		$result = array(
			'valid'   => array(),
			'invalid' => array(),
			'errors'  => array(),
		);

		if ( null === $db ) {
			$result['errors'][] = 'motorcycle_database_unavailable';
			return $result;
		}

		$seen = array();
		$max  = $this->get_max_items();

		foreach ( $variant_ids as $id ) {
			if ( ! is_string( $id ) || '' === $id ) {
				$result['invalid'][] = is_scalar( $id ) ? (string) $id : '';
				continue;
			}

			if ( isset( $seen[ $id ] ) ) {
				continue;
			}
			$seen[ $id ] = true;

			$variant = $db->get_variant( $id );
			if ( null === $variant ) {
				$result['invalid'][] = $id;
				continue;
			}

			if ( count( $result['valid'] ) >= $max ) {
				$result['errors'][] = 'max_items_exceeded';
				break;
			}

			$result['valid'][] = $id;
		}

		if ( count( $result['valid'] ) < 2 && empty( $result['errors'] ) ) {
			$result['errors'][] = 'min_items_required';
		}

		return $result;
	}

	/**
	 * اطلاعات پایه یک Variant برای سربرگ مقایسه.
	 *
	 * @param string $variant_id شناسه.
	 * @return array|null
	 */
	public function get_variant_header( $variant_id ) {
		$db = $this->db();
		if ( null === $db || ! is_string( $variant_id ) || '' === $variant_id ) {
			return null;
		}

		$variant = $db->get_variant( $variant_id );
		if ( null === $variant ) {
			return null;
		}

		$model = null;
		$brand = null;

		if ( ! empty( $variant['model_id'] ) ) {
			$model = $db->get_model( $variant['model_id'] );
			if ( null !== $model && ! empty( $model['brand_id'] ) ) {
				$brand = $db->get_brand( $model['brand_id'] );
			}
		}

		return array(
			'variant_id'   => $variant['id'],
			'variant_name' => isset( $variant['name'] ) ? $variant['name'] : '',
			'model_id'     => null !== $model ? $model['id'] : '',
			'model_name'   => null !== $model ? $model['name'] : '',
			'brand_id'     => null !== $brand ? $brand['id'] : '',
			'brand_name'   => null !== $brand ? $brand['name'] : '',
		);
	}

	/**
	 * ساخت ساختار گروه‌بندی‌شده مشخصات برای چند Variant.
	 *
	 * @param string[] $variant_ids شناسه‌های معتبر.
	 * @return array
	 */
	public function get_grouped_specs( array $variant_ids ) {
		$db = $this->db();
		if ( null === $db ) {
			return array();
		}

		$schema = $db->get_spec_schema();

		// گروه‌بندی کلیدها با ترتیب ثابت schema داخل هر گروه.
		$keys_by_group = array();
		foreach ( $schema as $key => $meta ) {
			$group = isset( $meta['group'] ) ? $meta['group'] : 'other';
			if ( ! isset( $keys_by_group[ $group ] ) ) {
				$keys_by_group[ $group ] = array();
			}
			$keys_by_group[ $group ][] = $key;
		}

		// بارگذاری مشخصات هر variant.
		$specs_map = array();
		foreach ( $variant_ids as $vid ) {
			$raw = $db->get_variant_specs( $vid );
			$specs_map[ $vid ] = is_array( $raw ) ? $raw : array();
		}

		$groups = array();
		foreach ( self::GROUP_ORDER as $group ) {
			if ( empty( $keys_by_group[ $group ] ) ) {
				continue;
			}

			$rows = array();
			foreach ( $keys_by_group[ $group ] as $key ) {
				$meta = $schema[ $key ];
				$values = array();

				foreach ( $variant_ids as $vid ) {
					if ( isset( $specs_map[ $vid ][ $key ] ) && array_key_exists( 'value', $specs_map[ $vid ][ $key ] ) ) {
						$values[ $vid ] = $specs_map[ $vid ][ $key ]['value'];
					} else {
						// مشخصه ناموجود: null (متفاوت از صفر).
						$values[ $vid ] = null;
					}
				}

				$rows[] = array(
					'key'    => $key,
					'label'  => isset( $meta['label'] ) ? $meta['label'] : $key,
					'type'   => isset( $meta['type'] ) ? $meta['type'] : 'string',
					'unit'   => isset( $meta['unit'] ) ? $meta['unit'] : '',
					'values' => $values,
				);
			}

			$groups[] = array(
				'group' => $group,
				'rows'  => $rows,
			);
		}

		return $groups;
	}

	/**
	 * تشخیص تفاوت و شباهت در یک ردیف مقادیر.
	 *
	 * @param array $values نقشه variant_id => value.
	 * @return string same|different|partial|empty
	 */
	public function classify_row( array $values ) {
		$present = array();
		foreach ( $values as $v ) {
			if ( null !== $v ) {
				$present[] = $v;
			}
		}

		if ( empty( $present ) ) {
			return 'empty';
		}

		if ( count( $present ) < count( $values ) ) {
			// بعضی مقدار دارند، بعضی ندارند.
			$unique = array_unique( array_map( 'serialize', $present ) );
			return count( $unique ) <= 1 ? 'partial' : 'different';
		}

		$unique = array_unique( array_map( 'serialize', $present ) );
		return count( $unique ) <= 1 ? 'same' : 'different';
	}

	/**
	 * دریافت اطلاعات کامل یک مقایسه.
	 *
	 * @param array $variant_ids فهرست شناسه Variant.
	 * @return array|null
	 */
	public function get_comparison( array $variant_ids ) {
		$validation = $this->validate_variant_ids( $variant_ids );

		if ( ! empty( $validation['errors'] ) && empty( $validation['valid'] ) ) {
			return array(
				'success'  => false,
				'errors'   => $validation['errors'],
				'invalid'  => $validation['invalid'],
				'variants' => array(),
				'groups'   => array(),
			);
		}

		$ids = $validation['valid'];
		if ( count( $ids ) < 2 ) {
			return array(
				'success'  => false,
				'errors'   => array( 'min_items_required' ),
				'invalid'  => $validation['invalid'],
				'variants' => array(),
				'groups'   => array(),
			);
		}

		$cache_key = $this->cache_key( $ids );
		$cached    = wp_cache_get( $cache_key, self::CACHE_GROUP );
		if ( false !== $cached && is_array( $cached ) ) {
			return $cached;
		}

		$headers = array();
		foreach ( $ids as $id ) {
			$header = $this->get_variant_header( $id );
			if ( null !== $header ) {
				$headers[] = $header;
			}
		}

		$groups = $this->get_grouped_specs( $ids );

		// افزودن وضعیت تفاوت به هر ردیف.
		foreach ( $groups as $g_index => $group ) {
			foreach ( $group['rows'] as $r_index => $row ) {
				$groups[ $g_index ]['rows'][ $r_index ]['status'] = $this->classify_row( $row['values'] );
			}
		}

		$result = array(
			'success'  => true,
			'errors'   => $validation['errors'],
			'invalid'  => $validation['invalid'],
			'variants' => $headers,
			'groups'   => $groups,
			'max_items'=> $this->get_max_items(),
		);

		wp_cache_set( $cache_key, $result, self::CACHE_GROUP, 300 );

		return $result;
	}

	/**
	 * کلید کش بر اساس شناسه‌ها.
	 *
	 * @param string[] $ids شناسه‌ها.
	 * @return string
	 */
	private function cache_key( array $ids ) {
		// ترتیب ورودی در کلید حفظ می‌شود تا با ترتیب خروجی سازگار باشد.
		$version = (int) wp_cache_get( 'version', self::CACHE_GROUP );
		return 'cmp_' . md5( implode( '|', $ids ) ) . '_v' . $version;
	}

	/**
	 * باطل کردن کش مقایسه‌ها.
	 *
	 * می‌تواند پس از تغییر مشخصات فراخوانی شود.
	 */
	public function flush_cache() {
		$version = (int) wp_cache_get( 'version', self::CACHE_GROUP );
		wp_cache_set( 'version', $version + 1, self::CACHE_GROUP );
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
