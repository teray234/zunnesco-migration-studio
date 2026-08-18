<?php
/**
 * Search-replace fixtures. Serialized + JSON + malformed.
 *
 * @package Zunnesco\MigrationStudio
 */

return array(
	'valid' => array(
		'siteurl' => 'http://source.example.test',
		'widget'  => serialize(
			array(
				'title' => 'Hello',
				'url'   => 'http://source.example.test/about',
			)
		),
	),
	'json' => json_encode(
		array(
			'home' => 'http://source.example.test',
		)
	),
	'malformed' => 'a:1:{s:3:"url";s:99:"http://source.example.test"',
);
