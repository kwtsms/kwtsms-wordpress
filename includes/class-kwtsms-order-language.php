<?php
/**
 * Resolve the language an order SMS should be sent in.
 *
 * @package KwtSMS_OTP
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class KwtSMS_Order_Language
 *
 * Order of precedence: WPML order language, Polylang order language, the
 * customer's user locale, then the site direction (RTL means Arabic).
 */
class KwtSMS_Order_Language {

	/**
	 * Resolve the SMS template language for an order.
	 *
	 * @param WC_Order $order The order.
	 *
	 * @return string 'ar' or 'en'.
	 */
	public static function resolve( $order ) {
		$code = self::wpml_language( $order );
		if ( '' === $code ) {
			$code = self::polylang_language( $order );
		}
		if ( '' === $code ) {
			$code = self::user_locale( $order );
		}
		if ( '' !== $code ) {
			return self::to_template_lang( $code );
		}
		return ( function_exists( 'is_rtl' ) && is_rtl() ) ? 'ar' : 'en';
	}

	/**
	 * Map a language code or locale to a template language.
	 *
	 * @param string $code Language code or locale, for example ar, ar_KW, en_US.
	 *
	 * @return string 'ar' or 'en'.
	 */
	public static function to_template_lang( $code ) {
		return 0 === strpos( strtolower( (string) $code ), 'ar' ) ? 'ar' : 'en';
	}

	/**
	 * Order language stored by WPML / WooCommerce Multilingual.
	 *
	 * Reads the order meta through the order object so it works with HPOS;
	 * falls back to the WPML post-details filter for legacy post orders. Without
	 * WPML the meta is empty and the filter returns null, so nothing matches.
	 *
	 * @param WC_Order $order The order.
	 *
	 * @return string Language code, or empty string when WPML has none.
	 */
	private static function wpml_language( $order ) {
		$code = $order->get_meta( 'wpml_language', true );
		if ( is_string( $code ) && '' !== $code ) {
			return $code;
		}
		$details = apply_filters( 'wpml_post_language_details', null, $order->get_id() );
		if ( is_array( $details ) && ! empty( $details['language_code'] ) ) {
			return (string) $details['language_code'];
		}
		return '';
	}

	/**
	 * Order language stored by Polylang for WooCommerce.
	 *
	 * Uses the add-on's order data store (HPOS safe); free Polylang alone
	 * stores no order language, so pll_get_post_language() is only a fallback.
	 *
	 * @param WC_Order $order The order.
	 *
	 * @return string Locale, or empty string when Polylang has none.
	 */
	private static function polylang_language( $order ) {
		$locale = false;
		if ( class_exists( 'PLLWC_Data_Store' ) ) {
			$store = PLLWC_Data_Store::load( 'order_language' );
			if ( is_object( $store ) && method_exists( $store, 'get_language' ) ) {
				$locale = $store->get_language( $order->get_id(), 'locale' );
			}
		}
		if ( ! $locale && function_exists( 'pll_get_post_language' ) ) {
			$locale = pll_get_post_language( $order->get_id(), 'locale' );
		}
		return is_string( $locale ) ? $locale : '';
	}

	/**
	 * Locale of the order's customer account.
	 *
	 * @param WC_Order $order The order.
	 *
	 * @return string Locale, or empty string for guests.
	 */
	private static function user_locale( $order ) {
		$user_id = (int) $order->get_customer_id();
		if ( $user_id < 1 || ! function_exists( 'get_user_locale' ) ) {
			return '';
		}
		return (string) get_user_locale( $user_id );
	}
}
