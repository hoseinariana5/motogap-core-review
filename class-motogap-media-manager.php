<?php
/**
 * لایه مرکزی رسانه MotoGap
 *
 * @package MotoGap
 */

defined( 'ABSPATH' ) || exit;

/**
 * مدیریت سبک تصاویر و ویدئوهای خارجی روی API بومی وردپرس.
 */
final class MotoGap_Media_Manager {

	/**
	 * Meta کلید آدرس ویدئو.
	 *
	 * @var string
	 */
	const META_VIDEO_URL = '_motogap_video_url';

	/**
	 * Meta کلید پوستر ویدئو (attachment ID یا URL).
	 *
	 * @var string
	 */
	const META_VIDEO_POSTER = '_motogap_video_poster';

	/**
	 * نمونه واحد.
	 *
	 * @var MotoGap_Media_Manager|null
	 */
	private static $instance = null;

	/**
	 * @return MotoGap_Media_Manager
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
	 * دریافت HTML تصویر پیوست با تنظیمات واکنش‌گرا و lazy.
	 *
	 * @param int   $attachment_id شناسه رسانه.
	 * @param string|int[] $size اندازه (thumbnail, medium, large, full یا آرایه).
	 * @param array $args {
	 *     @type bool   $lazy     Lazy load (پیش‌فرض true).
	 *     @type string $class    کلاس‌های CSS اضافی.
	 *     @type string $alt      متن جایگزین (در صورت خالی از رسانه خوانده می‌شود).
	 *     @type array  $attr     ویژگی‌های اضافی img.
	 * }
	 * @return string HTML امن یا رشته خالی.
	 */
	public function get_image_html( $attachment_id, $size = 'large', $args = array() ) {
		$attachment_id = absint( $attachment_id );
		if ( $attachment_id <= 0 || ! wp_attachment_is_image( $attachment_id ) ) {
			return '';
		}

		$args = wp_parse_args(
			$args,
			array(
				'lazy'  => true,
				'class' => '',
				'alt'   => '',
				'attr'  => array(),
			)
		);

		$attr = is_array( $args['attr'] ) ? $args['attr'] : array();

		if ( ! empty( $args['class'] ) ) {
			$existing       = isset( $attr['class'] ) ? $attr['class'] . ' ' : '';
			$attr['class']  = trim( $existing . $args['class'] );
		}

		// جلوگیری از کشیدگی؛ نسبت تصویر حفظ می‌شود.
		$attr['style'] = isset( $attr['style'] ) ? $attr['style'] . ';height:auto;max-width:100%;' : 'height:auto;max-width:100%;';

		if ( ! empty( $args['alt'] ) ) {
			$attr['alt'] = sanitize_text_field( $args['alt'] );
		}

		if ( ! empty( $args['lazy'] ) ) {
			$attr['loading'] = 'lazy';
			$attr['decoding'] = 'async';
		} else {
			$attr['loading'] = 'eager';
			$attr['fetchpriority'] = 'high';
			$attr['decoding'] = 'async';
		}

		// wp_get_attachment_image از srcset/sizes و WebP (در صورت پشتیبانی) استفاده می‌کند.
		$html = wp_get_attachment_image( $attachment_id, $size, false, $attr );

		return is_string( $html ) ? $html : '';
	}

	/**
	 * دریافت اطلاعات ساخت‌یافته تصویر.
	 *
	 * @param int          $attachment_id شناسه.
	 * @param string|int[] $size          اندازه.
	 * @return array|null
	 */
	public function get_image_data( $attachment_id, $size = 'large' ) {
		$attachment_id = absint( $attachment_id );
		if ( $attachment_id <= 0 || ! wp_attachment_is_image( $attachment_id ) ) {
			return null;
		}

		$src = wp_get_attachment_image_src( $attachment_id, $size );
		if ( ! $src ) {
			return null;
		}

		$srcset = wp_get_attachment_image_srcset( $attachment_id, $size );
		$sizes  = wp_get_attachment_image_sizes( $attachment_id, $size );
		$alt    = get_post_meta( $attachment_id, '_wp_attachment_image_alt', true );

		return array(
			'id'     => $attachment_id,
			'url'    => esc_url_raw( $src[0] ),
			'width'  => (int) $src[1],
			'height' => (int) $src[2],
			'srcset' => is_string( $srcset ) ? $srcset : '',
			'sizes'  => is_string( $sizes ) ? $sizes : '',
			'alt'    => is_string( $alt ) ? $alt : '',
			'mime'   => get_post_mime_type( $attachment_id ),
		);
	}

	/**
	 * HTML تصویر شاخص پست.
	 *
	 * @param int          $post_id شناسه پست.
	 * @param string|int[] $size    اندازه.
	 * @param array        $args    آرگومان‌های get_image_html.
	 * @return string
	 */
	public function get_featured_image_html( $post_id, $size = 'large', $args = array() ) {
		$post_id = absint( $post_id );
		if ( $post_id <= 0 || ! has_post_thumbnail( $post_id ) ) {
			return '';
		}

		$thumb_id = (int) get_post_thumbnail_id( $post_id );
		return $this->get_image_html( $thumb_id, $size, $args );
	}

	/**
	 * داده تصویر شاخص پست.
	 *
	 * @param int          $post_id شناسه پست.
	 * @param string|int[] $size    اندازه.
	 * @return array|null
	 */
	public function get_featured_image_data( $post_id, $size = 'large' ) {
		$post_id = absint( $post_id );
		if ( $post_id <= 0 || ! has_post_thumbnail( $post_id ) ) {
			return null;
		}

		return $this->get_image_data( (int) get_post_thumbnail_id( $post_id ), $size );
	}

	/**
	 * اعتبارسنجی URL ویدئو (http/https).
	 *
	 * @param mixed $url آدرس.
	 * @return string|null
	 */
	public function sanitize_video_url( $url ) {
		if ( ! is_string( $url ) || '' === $url ) {
			return null;
		}

		$url = esc_url_raw( trim( $url ), array( 'http', 'https' ) );
		if ( empty( $url ) ) {
			return null;
		}

		return $url;
	}

	/**
	 * ثبت آدرس ویدئو برای پست.
	 *
	 * @param int    $post_id شناسه پست.
	 * @param string $url     آدرس ویدئو.
	 * @return bool
	 */
	public function set_video_url( $post_id, $url ) {
		$post_id = absint( $post_id );
		if ( $post_id <= 0 || ! current_user_can( 'edit_post', $post_id ) ) {
			return false;
		}

		// پاک کردن صریح فقط با رشته خالی.
		if ( is_string( $url ) && '' === trim( $url ) ) {
			delete_post_meta( $post_id, self::META_VIDEO_URL );
			return true;
		}

		$clean = $this->sanitize_video_url( $url );
		if ( null === $clean ) {
			// ورودی نامعتبر؛ مقدار قبلی حفظ می‌شود.
			return false;
		}

		$current = get_post_meta( $post_id, self::META_VIDEO_URL, true );
		if ( $current === $clean ) {
			return true;
		}

		$result = update_post_meta( $post_id, self::META_VIDEO_URL, $clean );
		if ( false === $result ) {
			return get_post_meta( $post_id, self::META_VIDEO_URL, true ) === $clean;
		}
		return true;
	}

	/**
	 * دریافت آدرس ویدئو.
	 *
	 * @param int $post_id شناسه پست.
	 * @return string
	 */
	public function get_video_url( $post_id ) {
		$post_id = absint( $post_id );
		if ( $post_id <= 0 ) {
			return '';
		}

		$url = get_post_meta( $post_id, self::META_VIDEO_URL, true );
		$clean = $this->sanitize_video_url( $url );
		return null !== $clean ? $clean : '';
	}

	/**
	 * ثبت پوستر ویدئو (attachment ID یا URL تصویر).
	 *
	 * @param int          $post_id شناسه پست.
	 * @param int|string   $poster  شناسه پیوست یا URL.
	 * @return bool
	 */
	public function set_video_poster( $post_id, $poster ) {
		$post_id = absint( $post_id );
		if ( $post_id <= 0 || ! current_user_can( 'edit_post', $post_id ) ) {
			return false;
		}

		// پاک کردن صریح.
		if ( null === $poster || '' === $poster || 0 === $poster || '0' === $poster ) {
			delete_post_meta( $post_id, self::META_VIDEO_POSTER );
			return true;
		}

		if ( is_numeric( $poster ) ) {
			$poster_id = absint( $poster );
			if ( $poster_id <= 0 || ! wp_attachment_is_image( $poster_id ) ) {
				return false;
			}
			// دسترسی: کاربر باید بتواند attachment را ویرایش کند یا نویسنده آن باشد.
			if ( ! current_user_can( 'edit_post', $poster_id ) && ! current_user_can( 'manage_options' ) ) {
				return false;
			}
			$current = get_post_meta( $post_id, self::META_VIDEO_POSTER, true );
			if ( (string) $current === (string) $poster_id ) {
				return true;
			}
			$result = update_post_meta( $post_id, self::META_VIDEO_POSTER, $poster_id );
			if ( false === $result ) {
				return (string) get_post_meta( $post_id, self::META_VIDEO_POSTER, true ) === (string) $poster_id;
			}
			return true;
		}

		if ( is_string( $poster ) ) {
			$url = esc_url_raw( trim( $poster ), array( 'http', 'https' ) );
			if ( empty( $url ) ) {
				return false;
			}
			$current = get_post_meta( $post_id, self::META_VIDEO_POSTER, true );
			if ( $current === $url ) {
				return true;
			}
			$result = update_post_meta( $post_id, self::META_VIDEO_POSTER, $url );
			if ( false === $result ) {
				return get_post_meta( $post_id, self::META_VIDEO_POSTER, true ) === $url;
			}
			return true;
		}

		return false;
	}

	/**
	 * دریافت داده پوستر ویدئو.
	 *
	 * @param int $post_id شناسه پست.
	 * @return array{type: string, value: int|string}|null
	 */
	public function get_video_poster( $post_id ) {
		$post_id = absint( $post_id );
		if ( $post_id <= 0 ) {
			return null;
		}

		$raw = get_post_meta( $post_id, self::META_VIDEO_POSTER, true );

		if ( is_numeric( $raw ) ) {
			$id = absint( $raw );
			if ( $id > 0 && wp_attachment_is_image( $id ) ) {
				return array(
					'type'  => 'attachment',
					'value' => $id,
				);
			}
			return null;
		}

		if ( is_string( $raw ) && '' !== $raw ) {
			$url = esc_url_raw( $raw, array( 'http', 'https' ) );
			if ( ! empty( $url ) ) {
				return array(
					'type'  => 'url',
					'value' => $url,
				);
			}
		}

		return null;
	}

	/**
	 * خروجی سبک ویدئو: پوستر + بارگذاری تعویقی (بدون iframe اولیه).
	 *
	 * فایل ویدئو دانلود یا ذخیره نمی‌شود.
	 *
	 * @param int   $post_id شناسه پست.
	 * @param array $args {
	 *     @type string $poster_size اندازه پوستر در صورت attachment.
	 *     @type string $class       کلاس ظرف.
	 * }
	 * @return string HTML
	 */
	public function get_video_placeholder_html( $post_id, $args = array() ) {
		$post_id = absint( $post_id );
		$url     = $this->get_video_url( $post_id );

		if ( '' === $url ) {
			return '';
		}

		$args = wp_parse_args(
			$args,
			array(
				'poster_size' => 'large',
				'class'       => 'motogap-video',
			)
		);

		$poster_html = '';
		$poster      = $this->get_video_poster( $post_id );

		if ( null !== $poster ) {
			if ( 'attachment' === $poster['type'] ) {
				$poster_html = $this->get_image_html(
					(int) $poster['value'],
					$args['poster_size'],
					array(
						'lazy'  => true,
						'class' => 'motogap-video__poster',
					)
				);
			} else {
				$poster_html = sprintf(
					'<img src="%s" alt="" class="motogap-video__poster" loading="lazy" decoding="async" style="height:auto;max-width:100%%;" />',
					esc_url( $poster['value'] )
				);
			}
		}

		if ( '' === $poster_html ) {
			$poster_html = '<div class="motogap-video__poster motogap-video__poster--empty" aria-hidden="true"></div>';
		}

		// فقط لینک و پوستر؛ iframe/پلیر تا تعامل کاربر در لایه قالب بارگذاری می‌شود.
		$html  = sprintf(
			'<div class="%s" data-motogap-video-url="%s">',
			esc_attr( $args['class'] ),
			esc_url( $url )
		);
		$html .= $poster_html;
		$html .= sprintf(
			'<a class="motogap-video__play" href="%s" rel="noopener noreferrer" target="_blank">%s</a>',
			esc_url( $url ),
			esc_html__( 'پخش ویدئو', 'motogap-core' )
		);
		$html .= '</div>';

		return $html;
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
