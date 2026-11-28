<?php
/**
 * ارتباط محتوا با پایگاه داده موتورسیکلت
 *
 * @package MotoGap
 */

defined( 'ABSPATH' ) || exit;

/**
 * اتصال پست‌های وردپرس به برند / مدل / Variant.
 *
 * ارتباط‌ها فقط به‌صورت مستقیم در post meta ذخیره می‌شوند.
 * وراثت در زمان خواندن محاسبه می‌شود و تکراری ذخیره نمی‌گردد.
 */
final class MotoGap_Content_Relations {

	/**
	 * کلید post meta.
	 *
	 * @var string
	 */
	const META_KEY = '_motogap_motorcycle_links';

	/**
	 * گروه کش.
	 *
	 * @var string
	 */
	const CACHE_GROUP = 'motogap_content_relations';

	/**
	 * انواع پست پشتیبانی‌شده (CPTها ممکن است هنوز ثبت نشده باشند).
	 *
	 * @var string[]
	 */
	const SUPPORTED_POST_TYPES = array( 'motogap_news', 'motogap_video', 'motogap_review', 'motogap_education' );

	/**
	 * انواع موجودیت قابل اتصال.
	 *
	 * @var string[]
	 */
	const ENTITY_TYPES = array( 'brand', 'model', 'variant' );

	/**
	 * نمونه واحد.
	 *
	 * @var MotoGap_Content_Relations|null
	 */
	private static $instance = null;

	/**
	 * @return MotoGap_Content_Relations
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
		add_action( 'transition_post_status', array( $this, 'maybe_flush_on_status' ), 10, 3 );
		add_action( 'deleted_post', array( $this, 'flush_cache' ) );
		add_action( 'motogap_motorcycle_data_changed', array( $this, 'flush_cache' ) );
	}

	/**
	 * پاک‌سازی کش هنگام تغییر وضعیت پست‌های پشتیبانی‌شده.
	 *
	 * @param string  $new_status وضعیت جدید.
	 * @param string  $old_status وضعیت قبلی.
	 * @param WP_Post $post       پست.
	 */
	public function maybe_flush_on_status( $new_status, $old_status, $post ) {
		if ( $new_status === $old_status || ! $post instanceof \WP_Post ) {
			return;
		}
		if ( in_array( $post->post_type, self::SUPPORTED_POST_TYPES, true ) ) {
			$this->flush_cache();
		}
	}

	/**
	 * دسترسی به Motorcycle Database در صورت بارگذاری بودن ماژول.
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
	 * بررسی مجوز ویرایش پست.
	 *
	 * @param int $post_id شناسه پست.
	 * @return bool
	 */
	private function can_edit_post( $post_id ) {
		return current_user_can( 'edit_post', $post_id );
	}

	/**
	 * نرمال‌سازی شناسه پست.
	 *
	 * @param mixed $post_id شناسه.
	 * @return int
	 */
	private function normalize_post_id( $post_id ) {
		return absint( $post_id );
	}

	/**
	 * خواندن لینک‌های خام از meta.
	 *
	 * @param int $post_id شناسه پست.
	 * @return array{brands: string[], models: string[], variants: string[]}
	 */
	private function read_links( $post_id ) {
		$raw = get_post_meta( $post_id, self::META_KEY, true );

		$empty = array(
			'brands'   => array(),
			'models'   => array(),
			'variants' => array(),
		);

		if ( ! is_array( $raw ) ) {
			return $empty;
		}

		foreach ( array( 'brands', 'models', 'variants' ) as $bucket ) {
			if ( ! isset( $raw[ $bucket ] ) || ! is_array( $raw[ $bucket ] ) ) {
				$raw[ $bucket ] = array();
				continue;
			}
			$clean = array();
			foreach ( $raw[ $bucket ] as $id ) {
				if ( is_string( $id ) && '' !== $id ) {
					$clean[] = $id;
				}
			}
			$raw[ $bucket ] = array_values( array_unique( $clean ) );
		}

		return $raw;
	}

	/**
	 * نوشتن لینک‌ها در meta و باطل کردن کش.
	 *
	 * @param int   $post_id شناسه پست.
	 * @param array $links   ساختار لینک‌ها.
	 * @return bool
	 */
	private function write_links( $post_id, array $links ) {
		foreach ( array( 'brands', 'models', 'variants' ) as $bucket ) {
			if ( ! isset( $links[ $bucket ] ) || ! is_array( $links[ $bucket ] ) ) {
				$links[ $bucket ] = array();
			}
			$links[ $bucket ] = array_values( array_unique( $links[ $bucket ] ) );
		}

		$current = get_post_meta( $post_id, self::META_KEY, true );
		if ( is_array( $current ) ) {
			$same = true;
			foreach ( array( 'brands', 'models', 'variants' ) as $bucket ) {
				$a = isset( $current[ $bucket ] ) && is_array( $current[ $bucket ] ) ? array_values( $current[ $bucket ] ) : array();
				$b = $links[ $bucket ];
				if ( $a !== $b ) {
					$same = false;
					break;
				}
			}
			if ( $same ) {
				return true;
			}
		}

		$result = update_post_meta( $post_id, self::META_KEY, $links );
		// update_post_meta false می‌تواند به معنای عدم تغییر باشد.
		if ( false === $result ) {
			$after = get_post_meta( $post_id, self::META_KEY, true );
			if ( $after == $links ) { // phpcs:ignore Universal.Operators.StrictComparisons
				return true;
			}
			return false;
		}

		$this->flush_cache();
		return true;
	}

	/**
	 * باطل کردن کش گروه.
	 */
	public function flush_cache() {
		// wp_cache_flush_group در همه محیط‌ها نیست؛ از کلید نسخه‌ای استفاده می‌کنیم.
		$version = (int) wp_cache_get( 'version', self::CACHE_GROUP );
		wp_cache_set( 'version', $version + 1, self::CACHE_GROUP );
	}

	/**
	 * کلید کش با نسخه.
	 *
	 * @param string $key کلید پایه.
	 * @return string
	 */
	private function cache_key( $key ) {
		$version = (int) wp_cache_get( 'version', self::CACHE_GROUP );
		return $key . '_v' . $version;
	}

	/**
	 * اعتبارسنجی وجود موجودیت در Motorcycle Database.
	 *
	 * @param string $entity_type brand|model|variant.
	 * @param string $entity_id   شناسه.
	 * @return bool
	 */
	private function entity_exists( $entity_type, $entity_id ) {
		$db = $this->db();
		if ( null === $db ) {
			return false;
		}

		if ( ! is_string( $entity_id ) || '' === $entity_id ) {
			return false;
		}

		switch ( $entity_type ) {
			case 'brand':
				return null !== $db->get_brand( $entity_id );
			case 'model':
				return null !== $db->get_model( $entity_id );
			case 'variant':
				return null !== $db->get_variant( $entity_id );
			default:
				return false;
		}
	}

	/**
	 * نگاشت نوع موجودیت به کلید سطل.
	 *
	 * @param string $entity_type نوع.
	 * @return string|null
	 */
	private function bucket_for_type( $entity_type ) {
		$map = array(
			'brand'   => 'brands',
			'model'   => 'models',
			'variant' => 'variants',
		);
		return isset( $map[ $entity_type ] ) ? $map[ $entity_type ] : null;
	}

	/**
	 * ثبت ارتباط محتوا با یک موجودیت.
	 *
	 * @param int    $post_id     شناسه پست.
	 * @param string $entity_type brand|model|variant.
	 * @param string $entity_id   شناسه موجودیت.
	 * @return bool
	 */
	public function link( $post_id, $entity_type, $entity_id ) {
		$post_id = $this->normalize_post_id( $post_id );
		if ( $post_id <= 0 || ! $this->can_edit_post( $post_id ) ) {
			return false;
		}

		$post_type = get_post_type( $post_id );
		if ( ! in_array( $post_type, self::SUPPORTED_POST_TYPES, true ) ) {
			return false;
		}

		if ( ! in_array( $entity_type, self::ENTITY_TYPES, true ) ) {
			return false;
		}

		if ( ! $this->entity_exists( $entity_type, $entity_id ) ) {
			return false;
		}

		$bucket = $this->bucket_for_type( $entity_type );
		$links  = $this->read_links( $post_id );

		if ( in_array( $entity_id, $links[ $bucket ], true ) ) {
			return true;
		}

		$links[ $bucket ][] = $entity_id;
		return $this->write_links( $post_id, $links );
	}

	/**
	 * حذف ارتباط.
	 *
	 * @param int    $post_id     شناسه پست.
	 * @param string $entity_type brand|model|variant.
	 * @param string $entity_id   شناسه موجودیت.
	 * @return bool
	 */
	public function unlink( $post_id, $entity_type, $entity_id ) {
		$post_id = $this->normalize_post_id( $post_id );
		if ( $post_id <= 0 || ! $this->can_edit_post( $post_id ) ) {
			return false;
		}

		if ( ! in_array( $entity_type, self::ENTITY_TYPES, true ) ) {
			return false;
		}

		if ( ! is_string( $entity_id ) || '' === $entity_id ) {
			return false;
		}

		$bucket = $this->bucket_for_type( $entity_type );
		$links  = $this->read_links( $post_id );

		$pos = array_search( $entity_id, $links[ $bucket ], true );
		if ( false === $pos ) {
			return true;
		}

		unset( $links[ $bucket ][ $pos ] );
		$links[ $bucket ] = array_values( $links[ $bucket ] );
		return $this->write_links( $post_id, $links );
	}

	/**
	 * دریافت ارتباط‌های مستقیم یک محتوا.
	 *
	 * @param int $post_id شناسه پست.
	 * @return array{brands: string[], models: string[], variants: string[]}
	 */
	public function get_content_links( $post_id ) {
		$post_id = $this->normalize_post_id( $post_id );
		if ( $post_id <= 0 ) {
			return array(
				'brands'   => array(),
				'models'   => array(),
				'variants' => array(),
			);
		}
		return $this->read_links( $post_id );
	}

	/**
	 * آرگومان‌های مشترک دریافت محتوا.
	 *
	 * @param array $args ورودی کاربر.
	 * @return array
	 */
	private function normalize_query_args( array $args ) {
		$defaults = array(
			'post_type'      => self::SUPPORTED_POST_TYPES,
			'posts_per_page' => 10,
			'paged'          => 1,
			'post_status'    => 'publish',
			'include_inherited' => true,
		);

		$args = array_merge( $defaults, $args );

		if ( ! is_array( $args['post_type'] ) ) {
			$args['post_type'] = array( $args['post_type'] );
		}

		$args['post_type'] = array_values(
			array_intersect( $args['post_type'], self::SUPPORTED_POST_TYPES )
		);

		if ( empty( $args['post_type'] ) ) {
			$args['post_type'] = self::SUPPORTED_POST_TYPES;
		}

		$args['posts_per_page'] = max( 1, min( 100, absint( $args['posts_per_page'] ) ) );
		$args['paged']          = max( 1, absint( $args['paged'] ) );
		$args['include_inherited'] = ! empty( $args['include_inherited'] );

		// M-2: فقط publish برای کاربر عادی؛ وضعیت‌های دیگر نیازمند قابلیت خواندن خصوصی.
		$status = isset( $args['post_status'] ) ? $args['post_status'] : 'publish';
		if ( ! is_array( $status ) ) {
			$status = array( $status );
		}
		$allowed_status = array( 'publish' );
		if ( current_user_can( 'read_private_posts' ) ) {
			$allowed_status[] = 'private';
		}
		if ( current_user_can( 'edit_others_posts' ) ) {
			$allowed_status = array_merge( $allowed_status, array( 'draft', 'pending', 'future' ) );
		}
		$status = array_values( array_intersect( $status, array_unique( $allowed_status ) ) );
		if ( empty( $status ) ) {
			$status = array( 'publish' );
		}
		$args['post_status'] = $status;

		return $args;
	}

	/**
	 * جست‌وجوی پست‌ها بر اساس شناسه‌های موجودیت در meta.
	 *
	 * @param array $criteria  فهرست شرط‌ها: array( array( bucket, ids ), ... ).
	 * @param array $args      آرگومان کوئری.
	 * @return array{posts: WP_Post[], found: int}
	 */
	private function query_by_entity_ids( array $criteria, array $args ) {
		$meta_query = array( 'relation' => 'OR' );

		foreach ( $criteria as $item ) {
			$bucket = $item[0];
			$ids    = $item[1];
			if ( empty( $ids ) ) {
				continue;
			}
			foreach ( $ids as $id ) {
				$meta_query[] = array(
					'key'     => self::META_KEY,
					'value'   => '"' . $id . '"',
					'compare' => 'LIKE',
				);
			}
		}

		if ( count( $meta_query ) <= 1 ) {
			return array(
				'posts' => array(),
				'found' => 0,
			);
		}

		$query_args = array(
			'post_type'              => $args['post_type'],
			'post_status'            => $args['post_status'],
			'posts_per_page'         => $args['posts_per_page'],
			'paged'                  => $args['paged'],
			'meta_query'             => $meta_query,
			'ignore_sticky_posts'    => true,
			'no_found_rows'          => false,
			'update_post_meta_cache' => false,
			'update_post_term_cache' => false,
		);

		$query = new WP_Query( $query_args );

		return array(
			'posts' => $query->posts,
			'found' => (int) $query->found_posts,
		);
	}

	/**
	 * حذف پست‌های تکراری از نتایج.
	 *
	 * @param WP_Post[] $posts پست‌ها.
	 * @return WP_Post[]
	 */
	private function unique_posts( array $posts ) {
		$seen   = array();
		$unique = array();
		foreach ( $posts as $post ) {
			if ( ! isset( $post->ID ) ) {
				continue;
			}
			if ( isset( $seen[ $post->ID ] ) ) {
				continue;
			}
			$seen[ $post->ID ] = true;
			$unique[]          = $post;
		}
		return $unique;
	}

	/**
	 * محتواهای مرتبط با برند (فقط مستقیم).
	 *
	 * @param string $brand_id شناسه برند.
	 * @param array  $args     آرگومان‌ها.
	 * @return array{posts: WP_Post[], found: int}
	 */
	public function get_content_for_brand( $brand_id, array $args = array() ) {
		if ( ! is_string( $brand_id ) || '' === $brand_id ) {
			return array( 'posts' => array(), 'found' => 0 );
		}

		if ( ! $this->entity_exists( 'brand', $brand_id ) ) {
			return array( 'posts' => array(), 'found' => 0 );
		}

		$args = $this->normalize_query_args( $args );
		$ck   = $this->cache_key( 'brand_' . $brand_id . '_' . md5( wp_json_encode( $args ) ) );
		$cached = wp_cache_get( $ck, self::CACHE_GROUP );
		if ( false !== $cached ) {
			return $cached;
		}

		$result = $this->query_by_entity_ids(
			array( array( 'brands', array( $brand_id ) ) ),
			$args
		);

		wp_cache_set( $ck, $result, self::CACHE_GROUP, 300 );
		return $result;
	}

	/**
	 * محتواهای مرتبط با مدل (مستقیم + وراثتی از برند).
	 *
	 * @param string $model_id شناسه مدل.
	 * @param array  $args     آرگومان‌ها.
	 * @return array{posts: WP_Post[], found: int}
	 */
	public function get_content_for_model( $model_id, array $args = array() ) {
		if ( ! is_string( $model_id ) || '' === $model_id ) {
			return array( 'posts' => array(), 'found' => 0 );
		}

		$db = $this->db();
		if ( null === $db ) {
			return array( 'posts' => array(), 'found' => 0 );
		}

		$model = $db->get_model( $model_id );
		if ( null === $model ) {
			return array( 'posts' => array(), 'found' => 0 );
		}

		$args = $this->normalize_query_args( $args );
		$ck   = $this->cache_key( 'model_' . $model_id . '_' . md5( wp_json_encode( $args ) ) );
		$cached = wp_cache_get( $ck, self::CACHE_GROUP );
		if ( false !== $cached ) {
			return $cached;
		}

		$ids_brand = array();
		$ids_model = array( $model_id );

		if ( $args['include_inherited'] && ! empty( $model['brand_id'] ) ) {
			$ids_brand[] = $model['brand_id'];
		}

		$result = $this->query_by_entity_ids(
			array(
				array( 'models', $ids_model ),
				array( 'brands', $ids_brand ),
			),
			$args
		);

		$result['posts'] = $this->unique_posts( $result['posts'] );
		$result['found'] = count( $result['posts'] ) > 0 ? max( $result['found'], count( $result['posts'] ) ) : $result['found'];

		wp_cache_set( $ck, $result, self::CACHE_GROUP, 300 );
		return $result;
	}

	/**
	 * محتواهای مرتبط با Variant (مستقیم + مدل + برند).
	 *
	 * @param string $variant_id شناسه variant.
	 * @param array  $args       آرگومان‌ها.
	 * @return array{posts: WP_Post[], found: int}
	 */
	public function get_content_for_variant( $variant_id, array $args = array() ) {
		if ( ! is_string( $variant_id ) || '' === $variant_id ) {
			return array( 'posts' => array(), 'found' => 0 );
		}

		$db = $this->db();
		if ( null === $db ) {
			return array( 'posts' => array(), 'found' => 0 );
		}

		$variant = $db->get_variant( $variant_id );
		if ( null === $variant ) {
			return array( 'posts' => array(), 'found' => 0 );
		}

		$args = $this->normalize_query_args( $args );
		$ck   = $this->cache_key( 'variant_' . $variant_id . '_' . md5( wp_json_encode( $args ) ) );
		$cached = wp_cache_get( $ck, self::CACHE_GROUP );
		if ( false !== $cached ) {
			return $cached;
		}

		$ids_variant = array( $variant_id );
		$ids_model   = array();
		$ids_brand   = array();

		if ( $args['include_inherited'] && ! empty( $variant['model_id'] ) ) {
			$ids_model[] = $variant['model_id'];
			$model       = $db->get_model( $variant['model_id'] );
			if ( null !== $model && ! empty( $model['brand_id'] ) ) {
				$ids_brand[] = $model['brand_id'];
			}
		}

		$result = $this->query_by_entity_ids(
			array(
				array( 'variants', $ids_variant ),
				array( 'models', $ids_model ),
				array( 'brands', $ids_brand ),
			),
			$args
		);

		$result['posts'] = $this->unique_posts( $result['posts'] );

		wp_cache_set( $ck, $result, self::CACHE_GROUP, 300 );
		return $result;
	}

	/**
	 * انواع پست پشتیبانی‌شده.
	 *
	 * @return string[]
	 */
	public function get_supported_post_types() {
		return self::SUPPORTED_POST_TYPES;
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
