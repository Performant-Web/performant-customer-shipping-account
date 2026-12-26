<?php
/**
 * The Store API's route exception, for PHPStan only. Never loaded at runtime.
 *
 * @package Performant\CustomerShippingAccount
 */

namespace Automattic\WooCommerce\StoreApi\Exceptions;

if ( ! class_exists( RouteException::class ) ) {
	/**
	 * Stub of WooCommerce's exception.
	 */
	class RouteException extends \Exception {
		/**
		 * @param string $error_code       Error code.
		 * @param string $message          Message.
		 * @param int    $http_status_code HTTP status.
		 */
		public function __construct( string $error_code, string $message, int $http_status_code = 400 ) {
			parent::__construct( $message, $http_status_code );
		}
	}
}
