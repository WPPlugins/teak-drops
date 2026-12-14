<?php
/**
 * PSR-4 style autoloader: Teak_Drops\Foo\Bar → includes/Foo/Bar.php
 *
 * @package Teak_Drops
 */

namespace Teak_Drops;

defined( 'ABSPATH' ) || exit;

final class Autoloader {

	public static function register() {
		spl_autoload_register( array( __CLASS__, 'load' ) );
	}

	public static function load( $class_name ) {
		$prefix = __NAMESPACE__ . '\\';
		if ( 0 !== strpos( $class_name, $prefix ) ) {
			return;
		}

		$relative = substr( $class_name, strlen( $prefix ) );
		$file     = __DIR__ . '/' . str_replace( '\\', '/', $relative ) . '.php';

		if ( is_readable( $file ) ) {
			require_once $file;
		}
	}
}
