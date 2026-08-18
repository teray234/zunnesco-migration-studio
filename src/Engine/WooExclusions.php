<?php
/**
 * Staging→prod push excludes orders/customers/carts/sessions/stock by default.
 *
 * @package Zunnesco\MigrationStudio
 */

namespace Zunnesco\MigrationStudio\Engine;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Woo commerce table patterns.
 */
class WooExclusions {

	/**
	 * @return array<int, string>
	 */
	public static function default_tables(): array {
		return array(
			'woocommerce_order_items',
			'woocommerce_order_itemmeta',
			'woocommerce_sessions',
			'woocommerce_downloadable_product_permissions',
			'woocommerce_api_keys',
			'woocommerce_log',
			'wc_orders',
			'wc_order_addresses',
			'wc_order_operational_data',
			'wc_order_meta',
			'wc_customer_lookup',
			'wc_order_stats',
			'wc_order_product_lookup',
			'wc_order_tax_lookup',
			'wc_order_coupon_lookup',
			'wc_reserved_stock',
			'woocommerce_shipping_zone_locations',
		);
	}

	public static function is_excluded( string $table, bool $overwrite_commerce = false ): bool {
		if ( $overwrite_commerce ) {
			return false;
		}
		$bare = preg_replace( '/^wp_\d+_|^wp_/', '', $table );
		$bare = (string) $bare;
		foreach ( self::default_tables() as $name ) {
			if ( $bare === $name || $table === $name ) {
				return true;
			}
		}
		if ( false !== strpos( $bare, 'woocommerce_order' ) || false !== strpos( $bare, 'wc_order' ) ) {
			return true;
		}
		if ( false !== strpos( $bare, 'woocommerce_session' ) || false !== strpos( $bare, 'wc_customer' ) ) {
			return true;
		}

		return false;
	}

	/**
	 * @param array<int, string> $tables
	 * @return array<int, string>
	 */
	public static function filter( array $tables, bool $overwrite_commerce = false ): array {
		$out = array();
		foreach ( $tables as $table ) {
			if ( ! self::is_excluded( (string) $table, $overwrite_commerce ) ) {
				$out[] = $table;
			}
		}

		return $out;
	}
}
