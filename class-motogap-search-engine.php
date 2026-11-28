<?php
/**
 * موتور جست‌وجوی مرکزی MotoGap
 *
 * @package MotoGap
 */

defined( 'ABSPATH' ) || exit;

/**
 * جست‌وجوی سبک روی محتوا و Motorcycle Database.
 */
final class MotoGap_Search_Engine {

	/**
	 * حداکثر طول عبارت جست‌وجو.
	 *
	 * @var int
	 */
	const MAX_QUERY_LENGTH = 120;

	/**
	 * گروه کش.
	 *
	 * @var string
	 */
	const CACHE_GROUP = 'motogap_search';

	/**
	 * انواع محتوای قابل جست‌وجو.
	 *
	 * @var string[]
	 */
	const CONTENT_TYPES = array( 'motogap_news', 'motogap_video', 'motogap_review', 'motogap_education' );

	/**
	 * انواع موجودیت موتورسیکلت.
	 *
	 * @var string[]
	 */
	const ENTITY_TYPES = array( 'brand', 'model', 'variant' );

	/**
	 * نمونه واحد.
	 *
	 * @var MotoGap_Search_Engine|null
	 */
	private static $instance = null;

	/**
	 * @return MotoGap_Search_Engine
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
		add_action( 'save_post', array( $this, 'flush_cache' ) );
		add_action( 'deleted_post', array( $this, 'flush_cache' ) );
		add_action( 'motogap_motorcycle_data_changed', array( $this, 'flush_cache' ) );
	}

	/**
	 * نرمال‌سازی عبارت جست‌وجو (ی/ي، ک/ك، فاصله).
	 *
	 * @param mixed $query عبارت.
	 * @return string
	 */
	public function sanitize_query( $query ) {
		if ( ! is_string( $query ) ) {
			return '';
		}

		$query = wp_strip_all_tags( $query );
		$query = trim( $query );

		if ( '' === $query ) {
			return '';
		}

		// یکسان‌سازی حروف عربی/فارسی رایج.
		$map = array(
			'ي' => 'ی',
			'ك' => 'ک',
			'ة' => 'ه',
			'أ' => 'ا',
			'إ' => 'ا',
			'آ' => 'ا',
			'ؤ' => 'و',
			'ئ' => 'ی',
		);
		$query = strtr( $query, $map );

		// فاصله‌های اضافی.
		$query = preg_replace( '/\s+/u', ' ', $query );

		if ( strlen( $query ) > self::MAX_QUERY_LENGTH ) {
			$query = function_exists( 'mb_substr' )
				? mb_substr( $query, 0, self::MAX_QUERY_LENGTH )
				: substr( $query, 0, self::MAX_QUERY_LENGTH );
		}

		return trim( $query );
	}

	/**
	 * آیا عبارت برای جست‌وجو کافی است؟
	 *
	 * @param string $query عبارت نرمال‌شده.
	 * @return bool
	 */
	public function is_valid_query( $query ) {
		if ( ! is_string( $query ) || '' === $query ) {
			return false;
		}
		$len = function_exists( 'mb_strlen' ) ? mb_strlen( $query ) : strlen( $query );
		return $len >= 2;
	}

	/**
	 * نرمال‌سازی آرگومان‌های جست‌وجو.
	 *
	 * @param array $args آرگومان کاربر.
	 * @return array
	 */
	private function normalize_args( array $args ) {
		$defaults = array(
			'query'          => '',
			'types'          => array_merge( self::CONTENT_TYPES, self::ENTITY_TYPES ),
			'brand_id'       => '',
			'model_id'       => '',
			'posts_per_page' => 10,
			'paged'          => 1,
			'orderby'        => 'relevance', // relevance|date
		);

		$args = array_merge( $defaults, $args );
		$args['query'] = $this->sanitize_query( $args['query'] );

		if ( ! is_array( $args['types'] ) ) {
			$args['types'] = array( $args['types'] );
		}

		$allowed = array_merge( self::CONTENT_TYPES, self::ENTITY_TYPES );
		$args['types'] = array_values( array_intersect( $args['types'], $allowed ) );
		if ( empty( $args['types'] ) ) {
			$args['types'] = $allowed;
		}

		$args['brand_id'] = is_string( $args['brand_id'] ) ? $args['brand_id'] : '';
		$args['model_id'] = is_string( $args['model_id'] ) ? $args['model_id'] : '';
		$args['posts_per_page'] = max( 1, min( 50, absint( $args['posts_per_page'] ) ) );
		$args['paged'] = max( 1, absint( $args['paged'] ) );

		if ( ! in_array( $args['orderby'], array( 'relevance', 'date' ), true ) ) {
			$args['orderby'] = 'relevance';
		}

		return $args;
	}

	/**
	 * اجرای جست‌وجو.
	 *
	 * @param array $args آرگومان‌ها.
	 * @return array{items: array, total: int, pages: int, page: int, query: string}
	 */
	public function search( array $args = array() ) {
		$args = $this->normalize_args( $args );

		$empty = array(
			'items' => array(),
			'total' => 0,
			'pages' => 0,
			'page'  => $args['paged'],
			'query' => $args['query'],
		);

		if ( ! $this->is_valid_query( $args['query'] ) ) {
			return $empty;
		}

		$cache_key = $this->cache_key( $args );
		$cached    = wp_cache_get( $cache_key, self::CACHE_GROUP );
		if ( false !== $cached && is_array( $cached ) ) {
			return $cached;
		}

		$items = array();

		$content_types = array_values( array_intersect( $args['types'], self::CONTENT_TYPES ) );
		$entity_types  = array_values( array_intersect( $args['types'], self::ENTITY_TYPES ) );

		if ( ! empty( $content_types ) ) {
			$items = array_merge( $items, $this->search_content( $args['query'], $content_types, $args ) );
		}

		if ( ! empty( $entity_types ) ) {
			$items = array_merge( $items, $this->search_entities( $args['query'], $entity_types, $args ) );
		}

		// حذف تکراری بر اساس type+id.
		$items = $this->unique_items( $items );

		// مرتب‌سازی.
		$items = $this->sort_items( $items, $args['orderby'] );

		$total = count( $items );
		$pages = (int) ceil( $total / $args['posts_per_page'] );
		$offset = ( $args['paged'] - 1 ) * $args['posts_per_page'];
		$paged_items = array_slice( $items, $offset, $args['posts_per_page'] );

		$result = array(
			'items' => $paged_items,
			'total' => $total,
			'pages' => $pages,
			'page'  => $args['paged'],
			'query' => $args['query'],
		);

		wp_cache_set( $cache_key, $result, self::CACHE_GROUP, 180 );

		return $result;
	}

	/**
	 * جست‌وجو در CPTها.
	 *
	 * @param string   $query عبارت.
	 * @param string[] $types انواع پست.
	 * @param array    $args  آرگومان‌ها.
	 * @return array
	 */
	private function search_content( $query, array $types, array $args ) {
		$query_args = array(
			'post_type'           => $types,
			'post_status'         => 'publish',
			's'                   => $query,
			'posts_per_page'      => 100,
			'ignore_sticky_posts' => true,
			'no_found_rows'       => true,
			'fields'              => 'ids',
		);

		// فیلتر برند/مدل از طریق Content Relations در صورت وجود.
		if ( ( '' !== $args['brand_id'] || '' !== $args['model_id'] ) && class_exists( 'MotoGap_Content_Relations', false ) ) {
			$linked_ids = $this->get_post_ids_for_filters( $args['brand_id'], $args['model_id'], $types );
			if ( empty( $linked_ids ) ) {
				return array();
			}
			$query_args['post__in'] = $linked_ids;
		}

		$q = new WP_Query( $query_args );
		$items = array();

		foreach ( $q->posts as $post_id ) {
			$post_id = (int) $post_id;
			$post    = get_post( $post_id );
			if ( ! $post || 'publish' !== $post->post_status ) {
				continue;
			}

			$items[] = array(
				'type'      => $post->post_type,
				'id'        => $post_id,
				'title'     => get_the_title( $post ),
				'excerpt'   => get_the_excerpt( $post ),
				'url'       => get_permalink( $post ),
				'date'      => get_post_time( 'U', true, $post ),
				'relevance' => $this->score_text( $query, get_the_title( $post ) . ' ' . get_the_excerpt( $post ) ),
			);
		}

		return $items;
	}

	/**
	 * شناسه پست‌های مرتبط با برند/مدل (با وراثت در صورت امکان).
	 *
	 * @param string   $brand_id برند.
	 * @param string   $model_id مدل.
	 * @param string[] $types    انواع پست.
	 * @return int[]
	 */
	private function get_post_ids_for_filters( $brand_id, $model_id, array $types ) {
		$rel = MotoGap_Content_Relations::instance();
		$ids = array();

		$filter_args = array(
			'post_type'      => $types,
			'posts_per_page' => 100,
			'include_inherited' => true,
		);

		if ( '' !== $model_id ) {
			$result = $rel->get_content_for_model( $model_id, $filter_args );
			foreach ( $result['posts'] as $post ) {
				$ids[] = (int) $post->ID;
			}
		} elseif ( '' !== $brand_id ) {
			$result = $rel->get_content_for_brand( $brand_id, $filter_args );
			foreach ( $result['posts'] as $post ) {
				$ids[] = (int) $post->ID;
			}
		}

		return array_values( array_unique( array_filter( $ids ) ) );
	}

	/**
	 * جست‌وجو در برند / مدل / Variant.
	 *
	 * @param string   $query عبارت.
	 * @param string[] $types انواع موجودیت.
	 * @param array    $args  آرگومان‌ها.
	 * @return array
	 */
	private function search_entities( $query, array $types, array $args ) {
		if ( ! class_exists( 'MotoGap_Motorcycle_Database', false ) ) {
			return array();
		}

		$db    = MotoGap_Motorcycle_Database::instance();
		$items = array();
		$needle = $this->normalize_for_match( $query );

		if ( in_array( 'brand', $types, true ) ) {
			foreach ( $db->get_brands() as $brand ) {
				if ( '' !== $args['brand_id'] && $brand['id'] !== $args['brand_id'] ) {
					continue;
				}
				$name = isset( $brand['name'] ) ? $brand['name'] : '';
				if ( $this->text_matches( $needle, $name ) ) {
					$items[] = array(
						'type'      => 'brand',
						'id'        => $brand['id'],
						'title'     => $name,
						'excerpt'   => '',
						'url'       => '',
						'date'      => 0,
						'relevance' => $this->score_text( $query, $name ),
					);
				}
			}
		}

		if ( in_array( 'model', $types, true ) ) {
			$models = '' !== $args['brand_id']
				? $db->get_models( $args['brand_id'] )
				: $db->get_models();

			foreach ( $models as $model ) {
				if ( '' !== $args['model_id'] && $model['id'] !== $args['model_id'] ) {
					continue;
				}
				$name = isset( $model['name'] ) ? $model['name'] : '';
				if ( $this->text_matches( $needle, $name ) ) {
					$items[] = array(
						'type'      => 'model',
						'id'        => $model['id'],
						'title'     => $name,
						'excerpt'   => '',
						'url'       => '',
						'date'      => 0,
						'relevance' => $this->score_text( $query, $name ),
						'brand_id'  => isset( $model['brand_id'] ) ? $model['brand_id'] : '',
					);
				}
			}
		}

		if ( in_array( 'variant', $types, true ) ) {
			$variants = $db->get_variants();
			foreach ( $variants as $variant ) {
				if ( '' !== $args['model_id'] && ( ! isset( $variant['model_id'] ) || $variant['model_id'] !== $args['model_id'] ) ) {
					continue;
				}
				if ( '' !== $args['brand_id'] ) {
					$model = isset( $variant['model_id'] ) ? $db->get_model( $variant['model_id'] ) : null;
					if ( null === $model || ! isset( $model['brand_id'] ) || $model['brand_id'] !== $args['brand_id'] ) {
						continue;
					}
				}
				$name = isset( $variant['name'] ) ? $variant['name'] : '';
				if ( $this->text_matches( $needle, $name ) ) {
					$items[] = array(
						'type'      => 'variant',
						'id'        => $variant['id'],
						'title'     => $name,
						'excerpt'   => '',
						'url'       => '',
						'date'      => 0,
						'relevance' => $this->score_text( $query, $name ),
						'model_id'  => isset( $variant['model_id'] ) ? $variant['model_id'] : '',
					);
				}
			}
		}

		return $items;
	}

	/**
	 * نرمال‌سازی متن برای تطبیق.
	 *
	 * @param string $text متن.
	 * @return string
	 */
	private function normalize_for_match( $text ) {
		$text = $this->sanitize_query( $text );
		if ( function_exists( 'mb_strtolower' ) ) {
			return mb_strtolower( $text );
		}
		return strtolower( $text );
	}

	/**
	 * تطبیق زیررشته‌ای.
	 *
	 * @param string $needle   عبارت نرمال.
	 * @param string $haystack متن هدف.
	 * @return bool
	 */
	private function text_matches( $needle, $haystack ) {
		$haystack = $this->normalize_for_match( $haystack );
		if ( '' === $needle || '' === $haystack ) {
			return false;
		}
		if ( function_exists( 'mb_strpos' ) ) {
			return false !== mb_strpos( $haystack, $needle );
		}
		return false !== strpos( $haystack, $needle );
	}

	/**
	 * امتیاز ساده ارتباط.
	 *
	 * @param string $query عبارت.
	 * @param string $text  متن.
	 * @return int
	 */
	private function score_text( $query, $text ) {
		$q = $this->normalize_for_match( $query );
		$t = $this->normalize_for_match( $text );
		if ( '' === $q || '' === $t ) {
			return 0;
		}
		if ( $q === $t ) {
			return 100;
		}
		if ( 0 === ( function_exists( 'mb_strpos' ) ? mb_strpos( $t, $q ) : strpos( $t, $q ) ) ) {
			return 80;
		}
		if ( false !== ( function_exists( 'mb_strpos' ) ? mb_strpos( $t, $q ) : strpos( $t, $q ) ) ) {
			return 50;
		}
		return 0;
	}

	/**
	 * حذف نتایج تکراری.
	 *
	 * @param array $items نتایج.
	 * @return array
	 */
	private function unique_items( array $items ) {
		$seen   = array();
		$unique = array();
		foreach ( $items as $item ) {
			$key = $item['type'] . ':' . $item['id'];
			if ( isset( $seen[ $key ] ) ) {
				continue;
			}
			$seen[ $key ] = true;
			$unique[]     = $item;
		}
		return $unique;
	}

	/**
	 * مرتب‌سازی نتایج.
	 *
	 * @param array  $items   نتایج.
	 * @param string $orderby معیار.
	 * @return array
	 */
	private function sort_items( array $items, $orderby ) {
		usort(
			$items,
			static function ( $a, $b ) use ( $orderby ) {
				if ( 'date' === $orderby ) {
					$da = isset( $a['date'] ) ? (int) $a['date'] : 0;
					$db = isset( $b['date'] ) ? (int) $b['date'] : 0;
					if ( $da === $db ) {
						return 0;
					}
					return ( $da > $db ) ? -1 : 1;
				}

				$ra = isset( $a['relevance'] ) ? (int) $a['relevance'] : 0;
				$rb = isset( $b['relevance'] ) ? (int) $b['relevance'] : 0;
				if ( $ra === $rb ) {
					$da = isset( $a['date'] ) ? (int) $a['date'] : 0;
					$db = isset( $b['date'] ) ? (int) $b['date'] : 0;
					if ( $da === $db ) {
						return 0;
					}
					return ( $da > $db ) ? -1 : 1;
				}
				return ( $ra > $rb ) ? -1 : 1;
			}
		);

		return $items;
	}

	/**
	 * کلید کش.
	 *
	 * @param array $args آرگومان‌ها.
	 * @return string
	 */
	private function cache_key( array $args ) {
		$version = (int) wp_cache_get( 'version', self::CACHE_GROUP );
		return 's_' . md5( wp_json_encode( $args ) ) . '_v' . $version;
	}

	/**
	 * باطل کردن کش.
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
