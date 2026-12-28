# Changelog

All notable changes to this project will be documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/),
and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [Unreleased]

## [3.8.0] - 2026-12-30
- New: a notice on the kwtSMS pages when kwtSMS refuses the saved API username or API password.
- Change: the checkout waits at most 5 seconds for kwtSMS when the service does not answer.
- Bug fixes.

## [3.7.0] - 2026-12-27
- New: order SMS is sent in the customer's language (WPML, Polylang, or the customer's profile language).
- New: SMS for custom order statuses added by other plugins, off by default, with English and Arabic templates.
- New: compatible with WooCommerce up to 11.4.
- New: clear messages for error codes ERR035 (daily international SMS limit), ERR036 (emoji not supported) and ERR037 (HTTPS required).
- Change: when login codes are required and the code SMS cannot be sent, the user is not logged in. The setting on the General page can allow it. If you are locked out, add define( 'KWTSMS_OTP_DISABLED', true ); to wp-config.php.
- Change: SMS History no longer shows one-time codes. Codes in old entries are masked once at the update; this cannot be undone.
- Change: at checkout, "Create an account" works together with the registration code.
- Change: Arabic texts use the same words as the kwtSMS account.
- Change: names in SMS are sent without links and are cut to 30 characters.
- Bug fixes.

## [3.6.5] - 2026-12-20
- New: the public phone-verification pop-up and checkout box follow the visitor's dark mode.
- Change: Arabic wording matches the kwtSMS portal.
- Bug fixes.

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
