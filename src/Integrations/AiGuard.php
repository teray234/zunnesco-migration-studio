<?php
/**
 * AI is 501 unless zunnesco_ai() exists.
 * AI cannot execute or approve destructive ops. No credentials in prompts.
 *
 * @package Zunnesco\MigrationStudio
 */

namespace Zunnesco\MigrationStudio\Integrations;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Gates AI planner drafts. Execution stays human-confirmed.
 */
class AiGuard {

	public static function available(): bool {
		return function_exists( 'zunnesco_ai' );
	}

	/**
	 * @return array{ok:bool,status:int,error:string}
	 */
	public static function request(): array {
		if ( ! self::available() ) {
			return array(
				'ok'     => false,
				'status' => 501,
				'error'  => 'AI features require Zunnesco AI Router (zunnesco_ai). Planner drafts only.',
			);
		}

		return array(
			'ok'     => true,
			'status' => 200,
			'error'  => '',
		);
	}

	/**
	 * @return array{ok:bool,status:int,error:string,verified:bool}
	 */
	public static function may_start_migration(): array {
		return array(
			'ok'       => false,
			'status'   => 403,
			'verified' => false,
			'error'    => 'AI cannot start or approve a migration.',
		);
	}

	/**
	 * @return array{ok:bool,status:int,error:string}
	 */
	public static function may_destructive(): array {
		return array(
			'ok'     => false,
			'status' => 403,
			'error'  => 'AI cannot execute or approve restore, overwrite, cutover, or source cleanup.',
		);
	}

	/**
	 * @param array<string, mixed> $payload
	 * @return array<string, mixed>
	 */
	public static function sanitize_prompt( array $payload ): array {
		if ( class_exists( '\\Zunnesco\\MigrationStudio\\Engine\\Redactor' ) ) {
			return \Zunnesco\MigrationStudio\Engine\Redactor::strip_credentials( $payload );
		}

		return $payload;
	}
}
