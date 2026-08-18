<?php
/**
 * Entitlements via SaaS Creator / shared licensing only.
 *
 * @package Zunnesco\MigrationStudio
 */

namespace Zunnesco\MigrationStudio\Integrations;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Optional suite licensing. Core does not invent a second license engine.
 */
class LicensingBridge {

	public static function available(): bool {
		return function_exists( 'zunnesco_licensing' ) || function_exists( 'zunnesco_license' ) || function_exists( 'zunnesco_saas_creator' );
	}

	public static function hook(): void {
		if ( function_exists( 'zunnesco_licensing' ) ) {
			zunnesco_licensing();
			return;
		}
		if ( function_exists( 'zunnesco_license' ) ) {
			zunnesco_license();
		}
	}
}
