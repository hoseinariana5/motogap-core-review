<?php
/**
 * ثبت انواع محتوای اختصاصی MotoGap
 *
 * @package MotoGap
 */

defined( 'ABSPATH' ) || exit;

/**
 * ثبت CPTهای news، video، review و education.
 */
final class MotoGap_Content_Types {

	/**
	 * شناسه‌های ثابت انواع محتوا.
	 *
	 * @var string[]
	 */
	const POST_TYPES = array( 'motogap_news', 'motogap_video', 'motogap_review', 'motogap_education' );

	/**
	 * نمونه واحد.
	 *
	 * @var MotoGap_Content_Types|null
	 */
	private static $instance = null;

	/**
	 * @return MotoGap_Content_Types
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
		add_action( 'init', array( $this, 'register_post_types' ) );
		add_action( 'init', array( $this, 'maybe_migrate_legacy_post_types' ), 20 );
	}

	/**
	 * تعریف برچسب‌ها و آرگومان‌های هر CPT.
	 *
	 * @return array
	 */
	private function get_definitions() {
		return array(
			'motogap_news'      => array(
				'labels' => array(
					'name'               => 'اخبار',
					'singular_name'      => 'خبر',
					'add_new'            => 'افزودن خبر',
					'add_new_item'       => 'افزودن خبر جدید',
					'edit_item'          => 'ویرایش خبر',
					'new_item'           => 'خبر جدید',
					'view_item'          => 'مشاهده خبر',
					'search_items'       => 'جست‌وجوی اخبار',
					'not_found'          => 'خبری یافت نشد.',
					'not_found_in_trash' => 'خبری در زباله‌دان نیست.',
					'all_items'          => 'همه اخبار',
					'menu_name'          => 'اخبار',
				),
				'slug'       => 'news',
				'menu_icon'  => 'dashicons-megaphone',
				'menu_position' => 21,
			),
			'motogap_video'     => array(
				'labels' => array(
					'name'               => 'ویدئوها',
					'singular_name'      => 'ویدئو',
					'add_new'            => 'افزودن ویدئو',
					'add_new_item'       => 'افزودن ویدئو جدید',
					'edit_item'          => 'ویرایش ویدئو',
					'new_item'           => 'ویدئو جدید',
					'view_item'          => 'مشاهده ویدئو',
					'search_items'       => 'جست‌وجوی ویدئوها',
					'not_found'          => 'ویدئویی یافت نشد.',
					'not_found_in_trash' => 'ویدئویی در زباله‌دان نیست.',
					'all_items'          => 'همه ویدئوها',
					'menu_name'          => 'ویدئوها',
				),
				'slug'       => 'video',
				'menu_icon'  => 'dashicons-video-alt3',
				'menu_position' => 22,
			),
			'motogap_review'    => array(
				'labels' => array(
					'name'               => 'بررسی‌ها',
					'singular_name'      => 'بررسی',
					'add_new'            => 'افزودن بررسی',
					'add_new_item'       => 'افزودن بررسی جدید',
					'edit_item'          => 'ویرایش بررسی',
					'new_item'           => 'بررسی جدید',
					'view_item'          => 'مشاهده بررسی',
					'search_items'       => 'جست‌وجوی بررسی‌ها',
					'not_found'          => 'بررسی‌ای یافت نشد.',
					'not_found_in_trash' => 'بررسی‌ای در زباله‌دان نیست.',
					'all_items'          => 'همه بررسی‌ها',
					'menu_name'          => 'بررسی‌ها',
				),
				'slug'       => 'review',
				'menu_icon'  => 'dashicons-star-filled',
				'menu_position' => 23,
			),
			'motogap_education' => array(
				'labels' => array(
					'name'               => 'آموزش‌ها',
					'singular_name'      => 'آموزش',
					'add_new'            => 'افزودن آموزش',
					'add_new_item'       => 'افزودن آموزش جدید',
					'edit_item'          => 'ویرایش آموزش',
					'new_item'           => 'آموزش جدید',
					'view_item'          => 'مشاهده آموزش',
					'search_items'       => 'جست‌وجوی آموزش‌ها',
					'not_found'          => 'آموزشی یافت نشد.',
					'not_found_in_trash' => 'آموزشی در زباله‌دان نیست.',
					'all_items'          => 'همه آموزش‌ها',
					'menu_name'          => 'آموزش‌ها',
				),
				'slug'       => 'education',
				'menu_icon'  => 'dashicons-welcome-learn-more',
				'menu_position' => 24,
			),
		);
	}

	/**
	 * ثبت Custom Post Typeها.
	 */
	public function register_post_types() {
		$definitions = $this->get_definitions();

		foreach ( $definitions as $post_type => $config ) {
			if ( post_type_exists( $post_type ) ) {
				continue;
			}

			$labels = $config['labels'];

			$args = array(
				'labels'              => $labels,
				'public'              => true,
				'publicly_queryable'  => true,
				'show_ui'             => true,
				'show_in_menu'        => true,
				'show_in_nav_menus'   => true,
				'show_in_admin_bar'   => true,
				'exclude_from_search' => false,
				'has_archive'         => true,
				'rewrite'             => array(
					'slug'       => $config['slug'],
					'with_front' => false,
				),
				'capability_type'     => 'post',
				'map_meta_cap'        => true,
				'hierarchical'        => false,
				'menu_position'       => $config['menu_position'],
				'menu_icon'           => $config['menu_icon'],
				'supports'            => array(
					'title',
					'editor',
					'thumbnail',
					'excerpt',
					'author',
					'revisions',
				),
				// REST فقط برای مدیریت با قابلیت‌های استاندارد پست.
				'show_in_rest'        => true,
			);

			register_post_type( $post_type, $args );
		}
	}

	/**
	 * فهرست شناسه‌های CPT.
	 *
	 * @return string[]
	 */

	/**
	 * مهاجرت یک‌باره پست‌های CPT قدیمی به شناسه‌های motogap_*.
	 *
	 * فقط اگر پست با نوع قدیمی وجود داشته باشد اجرا می‌شود.
	 */
	public function maybe_migrate_legacy_post_types() {
		if ( get_option( 'motogap_core_cpt_migrated' ) === '1' ) {
			return;
		}

		$map = array(
			'news'      => 'motogap_news',
			'video'     => 'motogap_video',
			'review'    => 'motogap_review',
			'education' => 'motogap_education',
		);

		global $wpdb;
		$need = false;
		foreach ( array_keys( $map ) as $legacy ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
			$count = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_type = %s", $legacy ) );
			if ( $count > 0 ) {
				$need = true;
				break;
			}
		}

		if ( ! $need ) {
			update_option( 'motogap_core_cpt_migrated', '1', false );
			return;
		}

		foreach ( $map as $legacy => $modern ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
			$wpdb->update(
				$wpdb->posts,
				array( 'post_type' => $modern ),
				array( 'post_type' => $legacy ),
				array( '%s' ),
				array( '%s' )
			);
		}

		update_option( 'motogap_core_cpt_migrated', '1', false );
		// یک‌بار rewrite پس از مهاجرت.
		update_option( 'motogap_core_flush_rewrite', '', false );
	}

	public function get_post_types() {
		return self::POST_TYPES;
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
