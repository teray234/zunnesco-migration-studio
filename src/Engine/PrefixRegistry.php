<?php
/**
 * Known Zunnesco constant prefixes. Warn on collision.
 *
 * @package Zunnesco\MigrationStudio
 */

namespace Zunnesco\MigrationStudio\Engine;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Prefix uniqueness against the suite. This product uses ZNMS_.
 */
class PrefixRegistry {

	/**
	 * @return array<string, string>
	 */
	public static function known(): array {
		return array(
			'ZAR'  => 'AI Router',
			'ZBP'  => 'Boilerplate',
			'ZNAB' => 'Mobile App Builder',
			'ZNAC' => 'Accounting',
			'ZNAN' => 'Analytics',
			'ZNAS' => 'Assets',
			'ZNCH' => 'Charts',
			'ZNDB' => 'Dashboard Builder',
			'ZNDC' => 'Documents',
			'ZNFA' => 'Facilities',
			'ZNFC' => 'FlowConnect',
			'ZNGB' => 'Gutenberg Block Maker',
			'ZNHM' => 'Hosting Manager',
			'ZNIM' => 'Integration Maker',
			'ZNMA' => 'Maps',
			'ZNMK' => 'Marketplace Maker',
			'ZNMM' => 'Mega Menu',
			'ZNMP' => 'Marketplace',
			'ZNMT' => 'Animation',
			'ZNPM' => 'Plugin Maker',
			'ZNRP' => 'Reports',
			'ZNSA' => 'WordPress SaaS Creator',
			'ZNSC' => 'Security',
			'ZNTH' => 'Theme Maker',
			'ZNWK' => 'Wiki',
		);
	}

	public static function ours(): string {
		return 'ZNMS_';
	}

	/**
	 * @return array{ok:bool,warning:string,collision:string}
	 */
	public static function check( string $prefix ): array {
		$key = strtoupper( (string) preg_replace( '/[^A-Za-z0-9]/', '', $prefix ) );
		$map = self::known();

		if ( 'ZNMS' === $key ) {
			return array(
				'ok'        => true,
				'warning'   => '',
				'collision' => '',
			);
		}

		if ( isset( $map[ $key ] ) ) {
			return array(
				'ok'        => false,
				'warning'   => sprintf( 'Prefix %s collides with Zunnesco %s. Choose a unique prefix.', $key, $map[ $key ] ),
				'collision' => $key,
			);
		}

		return array(
			'ok'        => true,
			'warning'   => '',
			'collision' => '',
		);
	}
}
