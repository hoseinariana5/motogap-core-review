<?php
/**
 * نقطه ورود ماژول Comparison Engine
 *
 * @package MotoGap
 */

defined( 'ABSPATH' ) || exit;

require_once __DIR__ . '/class-motogap-comparison-engine.php';

$engine = MotoGap_Comparison_Engine::instance();

// باطل‌سازی کش در صورت اعلام تغییر داده از سمت سایر ماژول‌ها.
add_action(
	'motogap_motorcycle_data_changed',
	static function () {
		MotoGap_Comparison_Engine::instance()->flush_cache();
	}
);
