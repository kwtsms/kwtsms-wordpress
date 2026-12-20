# Changelog

All notable changes to this project will be documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/),
and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [Unreleased]
- New: order SMS is sent in the customer's language (WPML, Polylang, or the customer's profile language).
- New: SMS for custom order statuses added by other plugins, off by default, with English and Arabic templates.
- Arabic: Sender ID wording matches the kwtSMS portal.
- Bug fixes.
- Readme: External Services now names what is sent to each service and when.
- Plugin colours now come from theme variables; the light look is unchanged, and the public phone-verification pop-up and checkout box follow the visitor's dark mode.

## [3.6.4] - 2026-12-12
- Bug fixes.

## [3.6.3] - 2026-11-11
- New: login setting for users without a phone number.
- New: SMS login can be limited to confirmed phone numbers.
- Bug fixes.

## [3.6.2] - 2026-11-11
- Bug fixes.

## [3.6.1] - 2026-11-07
- Changed: the WooCommerce On-Hold SMS now says the order is waiting for payment confirmation.
- Added: admin screens in Arabic.
- Added: compatible with WooCommerce up to 11.2.
- Bug fixes.

## [3.6.0] - 2026-11-05
- Added: checkout phone verification works with the WooCommerce Checkout block.
- Added: a separate checkout SMS template in English and Arabic.
- Bug fixes.

## [3.5.2] - 2026-03-25
- Bug fixes.

## [3.5.1] - 2026-03-22
- Added: Clear Log button on the debug log tab.
- Removed: Elementor Pro Forms and Gravity Forms integrations.
- Bug fixes.

## [3.3.3] - 2026-03-13
- Bug fixes.

## [3.3.2] - 2026-03-13
- Added: phone number checks for 70+ countries.
- Bug fixes.

## [3.3.1] - 2026-03-13
- Bug fixes.

## [3.3.0] - 2026-03-12
- Added: WooCommerce HPOS compatibility.
- Added: OTP for Cash on Delivery orders only.
- Added: stock alert, new product and back-in-stock SMS.
- Added: instant new order SMS.
- Added: multivendor SMS for Dokan, WCFM and WC Vendors.
- Added: cart abandonment SMS with recovery stats.

## [3.2.0] - 2026-03-11
- Added: admin site alerts by SMS.
- Added: trusted devices for 2FA, phone verification at registration, proxy and VPN detection, IP allow and block lists.

## [3.0.4] - 2026-03-09
- Bug fixes.

## [3.0.3] - 2026-03-08
- Bug fixes and improvements.

## [3.0.2] - 2026-03-07
- Bug fixes.

## [3.0.1] - 2026-03-06
- Bug fixes.

## [3.0.0] - 2026-03-05
- Initial public release: 2FA and passwordless SMS login, OTP password reset, WooCommerce order SMS and checkout
  verification, Contact Form 7, WPForms and Ninja Forms, English and Arabic.
