=== Bluem ePayments, eMandates & iDIN for WordPress & WooCommerce===
Contributors: bluempaymentservices
Tags: Bluem,Payments,iDIN,iDEAL,eMandates
Requires at least: 6.0
Tested up to: 7.2
Requires PHP: 8.4
Stable tag: 1.6.13
License: GPLv3
License URI: http://www.gnu.org/licenses/gpl-3.0.html

Connect your website to Bluem’s ePayments, eMandates, iDIN Identity services, Age 18+ verification and IBAN-Name check.

== Description ==

The Bluem WordPress and WooCommerce integration allows you to connect your website to Bluem’s ePayments (betalen en betalingen ontvangen), eMandates (digitaal incasso machtigen), iDIN Identity services & age 18+ verification (identificeren, 18+ check) and IBAN-Name check (IBAN naam check).
Concretely, the plug-in delivers:

- a payment gateway to accept eMandate transactions within a WooCommerce-activated website
- a payment gateway to accept ePayment transactions within a WooCommerce-activated website
- a shortcode, namely [bluem_machtigingsformulier] that allows (guest) users to perform an eMandate transaction request from any post or page (no WooCommerce plug-in necessary). The response is stored within the user profile metadata
- a shortcode [bluem_identificatieformulier] that allows (guest) users to perform an iDIN eID request and store this information within the user profile metadata for further usage in third-party plugins or functions within your theme.
- an extensive settings page that allows for enabling/disabling and configuration of specific services

The plug-in also sends privacy-scrubbed technical error reports for Bluem code to Sentry. These reports contain technical exception and function information, but no customer, order, payment, request, or credential data. To disable this reporting, define `BLUEM_SENTRY_ENABLED` as `false` in `wp-config.php` before the plug-in is loaded.

To use these features, you need to register as a Bluem customer. For more information, please visit https://www.bluem.nl

== Installation ==

Installing this plugin can be done by using the following steps:

1. Download the plugin
1. Upload the ZIP file through the 'Plugins > Add New > Upload' screen in your WordPress dashboard
1. Activate the plugin through the 'Plugins' menu in WordPress
1. Activate the preferred modules from the 'Bluem > Settings' page.

== Usage ==
**Be sure to enable the desired modules from the Bluem > Settings page!**

Before you can start, you need to register as a Bluem customer. For more information, please visit https://www.bluem.nl

Ensure that the required information is filled in within the settings page. The Access Token for testing, the SenderID and the brandID have to be set properly. These details are given by your Bluem account manager.

You can change the environment from `Testing` to `Live (production)` as soon as you have a production token. Please ensure you have tested your configuration extensively.

=== Mandates ===
eMandates is utilized as a Payment Gateway within WooCommerce. Enable it as a module in Settings > bluem and as the gateway in WooCommerce > Settings > Payments

From that moment onwards you can utilize the gateway during checkout.

==== Green Mandate (CORE) ====
Keep 'Use Bluem Portal' for hosted bank selection. Bluem routes eligible customers to Green Mandate when available for your merchant account. The standalone shortcode also uses hosted selection. No extra shortcode attribute or Green Mandate switch is required.

With 'Select bank method' set to 'Use own checkout', both classic and block checkout list bunq, Knab, Van Lanschot, Revolut, N26 and Other bank (Andere bank) for CORE. ABN AMRO continues to use eMandate. The B2B checkout list remains ABN AMRO, ING and Rabobank.

==== Mandates shortcode ====
Activated if Mandates is activated as a module from the Settings > Bluem page.

Using this shortcode, it is possible to allow users to create a mandate separate from a WooCommerce context or usage. This can be used on the account information page to encourage people to already arrange this before proceeding on your site.
Shortcode: `[bluem_machtigingsformulier]`

The notice and submit button use the site's language by default. Set `notice` and `button_label` to override either label for a single embed. Each omitted attribute uses its translated default. Write the override in the language you want visitors to see. Both attributes accept plain text.

`[bluem_machtigingsformulier notice="Please authorize direct debit." button_label="Authorize direct debit"]`

Add CSS to your site's Additional CSS or child theme stylesheet. The form container uses `.bluem-mandate-form` and its submit button uses `.bluem-woocommerce-button-mandates`.

```
form.bluem-mandate-form {
    background: #f0f6fb;
}

.bluem-mandate-form input.bluem-woocommerce-button-mandates {
    background: #174a70;
    color: #fff;
}
```

It is possible to programmatically block display and functionality on your site based on the presence of a mandate for a user. Please contact us if you are interested in developing this in your site.

=== Payments ===
ePayments is utilized as a Payment Gateway within WooCommerce. Enable it as a module in Settings > bluem and as the gateway in WooCommerce > Settings > Payments

From that moment onwards you can utilize the gateway during checkout.

The Bluem ePayment and eMandate gateways support both WooCommerce's classic checkout and the Cart and Checkout Blocks checkout. Identity checks run at classic checkout and in the Checkout block.

= Can customers use itsme? =

Enable the iDIN module and enter the identity BrandID supplied by Bluem. The plugin sends the customer to Bluem without selecting a bank. Confirm with Bluem that itsme is enabled and offered for your brand, country and requested attributes. There is no separate itsme switch or guaranteed provider list. If the country cannot be determined, verification remains required. Disable the Netherlands-only IP filter if checks must also cover other countries.

Choose age-only, full identification, or full identification with a minimum age. Age-only checks require a positive response for your configured threshold. The default is 18. Confirm with Bluem which age thresholds your enabled providers support. Full verification with an age limit uses the birth date and requires permission to request it. Previous verifications without the applicable scenario and threshold need to be repeated. Keep the same browser session until you return to the shop. Exclude checkout and pages containing [bluem_identificatieformulier] from full-page caches and CDNs. Purge old cached copies after updating because forms contain session-specific tokens.

=== Identity ===

Available as automatic blocking for WooCommerce's checkout procedure and as shortcode (see next section).

If the user's identity and/or age is not yet verified, a prompt will be shown as soon as the user attempts to check out. In this prompt, a link to directly initiate the identification procedure will be present. As soon as the identification procedure has been completed successfully, the prompt will disappear and the checkout procedure can be followed. Any items in the cart will still be intact.

In the settings interface you can enable a check for Identity verification and additional Age verification based on a specific given age. This can only be enabled or disabled shop-wide at this moment. Do note: It is possible to disable the automatic check and implement your own blocking check based on specific conditions. Please contact us for instructions on how to do this.


==== Identity Shortcode ====
Activated if iDIN  is activated as a module from the Settings > Bluem page.

Using this shortcode, it is possible to allow users to identify separate from WooCommerce and a shop context. This can be used on the account information page to encourage people to verify their identities.
Shortcode: `[bluem_identificatieformulier]`

It is possible to programmatically block display and functionality on your site based on the verification status. Please contact us if you are interested in developing this in your site.

== Changelog ==
- 1.6.13: Added identity checks to the WooCommerce Checkout block and fixed verification redirects in classic checkout. Identity checks now validate the session, transaction and required report data before allowing checkout. Updated Bluem PHP to 2.7.9 for configurable age checks and more reliable IP filtering. Customers may need to verify again. Clear cached shortcode pages after updating and exclude them from shared caches.
- 1.6.12: Updated Bluem PHP to 2.7.7 for mandate bank validation and webhook acceptance reports. Improved Green Mandate bank selection and validation at checkout. Saved mandate results from verified notifications even when customers do not return to the shop. Fixed an error when opening orders linked to deleted Bluem requests.
- 1.6.11: Updated Bluem PHP to 2.7.6 for XML signature security. Removed PHP deprecations in payment request creation and handled empty eMandate checkout responses without an uncaught exception.
- 1.6.10: Security update: Bluem PHP 2.7.5 now requires a patched phpseclib (3.0.60 or newer) for XML signature verification.
- 1.6.9: Updated the Guzzle PSR-7 library to 2.13.8 and patched development dependencies. Added automated tests for signed iDEAL payment notifications.
- 1.6.8: Updated Bluem PHP to 2.7.4 and its XML signature verification library to a patched version. Verified compatibility with stable WordPress 7.2.
- 1.6.7: Tested with WordPress 7.2 RC3. Fixed a redirect warning after submitting the Bluem activation form. Localized the direct debit mandate shortcode and added optional notice and button labels and documented CSS selectors. Fixed the admin transaction list when the request type filter is missing or invalid. Aligned the version in diagnostics with the plugin version and updated development dependencies.
- 1.6.6: Improved mandate shortcode error reports and recovery from invalid input, API responses, configuration errors, and failed request persistence. Fixed duplicate mandate notifications and missing line numbers in support emails. Reduced memory used by dependency-version reporting. Updated development dependencies and automated dependency security checks.
- 1.6.5: Fixed admin status refresh so in-progress Bluem payment and mandate statuses keep WooCommerce orders in progress, and fixed request creation to return the correct request ID. Internal settings definitions and configuration assembly are now testable classes, with no change to their public behavior.
- 1.6.4: Reliably correlate eMandate callbacks with their matching WooCommerce order in both classic and HPOS storage, preventing a callback from updating a newer unrelated order. Added regression coverage for this callback sequence and updated Bluem PHP to support the new itsme BIC for iDIN identity requests.
- 1.6.2: Restored Bluem request details in the legacy WooCommerce order editor, made settings links reliable on WordPress installations in a subdirectory, and aligned the runtime plugin version with the released version. Expanded automated coverage for payment, mandate, identity, request-management, callback, permalink, and browser flows, and refactored internal request, settings, user, and support-report helpers without changing their public behavior.
- 1.6.1: Fixed several small bugs:
    - incorrect WooCommerce order matching for Bluem payment and eMandate callbacks when HPOS is disabled.
    - Fixed Bluem payment, mandate, identity, and integration callback URLs for sites using WordPress Plain permalinks.
- 1.6.0: Confirmed compatibility with WordPress 7.1, including activation, Bluem settings, classic and Blocks payment gateways, shortcode rendering, and WooCommerce HPOS order administration paths.
- 1.5.5: Prevented cookie header warnings by skipping cookie writes after headers are sent or during WP-Cron.
- 1.5.3: Fixed a PHP syntax error in the shared bank-based payment gateway.
- 1.5.2: Declared WooCommerce HPOS compatibility early during initialization and added automated coverage for HPOS and legacy order storage.
- 1.5.2: Added privacy-scrubbed Sentry error reporting for Bluem plugin errors and exceptions.
- 1.5.4: Rebased Sentry observability work onto master and added SenderID Sentry tagging.
- 1.5.1: Added a readable payment type to the Bluem request details shown on WooCommerce order pages.
- 1.5.1: Relaxed payment BrandID validation to support custom BrandIDs.
- 1.5.0: Added WooCommerce Cart and Checkout Blocks payment integrations for ePayments and eMandates, HPOS-compatible order correlation, callback hardening, and upgraded the Bluem PHP validation dependency.
- 1.4.3: Completed English and Dutch translation catalogs, compiled language files, and loaded the plugin text domain.
- 1.4.2: Fixed shortcode mandate callbacks to resolve entrance codes from database-backed request records, retained safe legacy fallbacks, guarded missing legacy request data, and treated the valid `New` status as in progress.
- 1.4.1: Updated Bluem PHP library to 2.6.1, enriched Bluem support error notifications with plugin/PHP/runtime context and trace details, and handled the valid payment status `New` as an in-progress callback state.
- 1.4.0: Updated to support latest WordPress and WooCommerce versions, added new features and improvements
    - PHP 8.4 minimum support
    - Updated dependencies and libraries
    - Improved stability and performance
    - Added new features for better user experience
    - Fully translated plugin and improved internationalization support
- 1.3.36: Fixed payments_callback issues
- 1.3.34: Fixed issue with Request viewing in admin interface
- 1.3.33: Improved performance & user experience of transaction requests table
- 1.3.32: Fixed payment callback status atomicity issue
- 1.3.31: Ensure rewrite rules are registered on init
- 1.3.30: Fixed eMandates return bug; improved error messages in UI
- 1.3.29: Callback URL fix for iDIN shortcode
- 1.3.28: Refactor SNS to ASN and update BIC list
- 1.3.27: Certificate update (yearly refresh)
- 1.3.26: Stability fixes and improvements for Contact Form integration
- 1.3.25: Added refresh rewrite rule tooling
- 1.3.24: Stability fixes and improvements for Contact Form integration
- 1.3.23: Stability fixes and improvements for redirection flows and language support
- 1.3.22: Further optimizations and security improvements
- 1.3.21: Further optimizations
- 1.3.20: General stability and code improvements to adhere to the standards
- 1.3.19: General stability and code improvements to adhere to the standards
- 1.3.18.0: Improved observability, removed unnecessary dependencies
- 1.3.17.15: Webhook certificate update (yearly refresh)
- 1.3.17.14: Stability fixes.
- 1.3.17.13: Stability fixes.
- 1.3.17.12: Stability fixes and improvements.
- 1.3.17.11: Stability fixes.
- 1.3.17.10: Updated eMandates BIC list in PHP library and webhook improvements.
- 1.3.17.9: Updated BIC list in PHP library. Some improvements.
- 1.3.17.8: Updated BIC list PHP library. Some improvements.
- 1.3.17.7: Updated PHP library for certificates.
- 1.3.17.6: Extra functionalities and improvements.
- 1.3.17.5: Added attribute to WooCommerce product to enable age verification per product.
- 1.3.17.4: Stability fixes.
- 1.3.17.3: Update Bluem PHP library.
- 1.3.17.2: Gravity Forms integration improvements.
- 1.3.17.1: Added extra fields for Gravity Forms eMandates integration.
- 1.3.17: Gravity Forms eMandates integration.
- 1.3.16.2: Stability fixes and improvements.
- 1.3.16.1: Stability fixes and improvements.
- 1.3.16: Added Sofort and Carte Bancaire payment methods.
- 1.3.15: Stability fixes and improvements.
- 1.3.14: Bugfix IPAPI.
- 1.3.13: Dependency PHP problem fixed.
- 1.3.12: Stability fixes.
- 1.3.11: Stability fixes.
- 1.3.10: Contact Form 7 eMandates integration.
- 1.3.9: Stability fixes and improvements.
- 1.3.8: Stability fixes and improvements.
- 1.3.7: Stability fixes. Instant eMandates for specific use-cases.
- 1.3.6: Improved redirects after transaction, eMandates for guests and requests view page in admin
- 1.3.5: Improved stability of core services, improved speed and layout
- 1.3.1: Added optional IP checking for country-filtering; improved stability
- 1.3.0: Stability fixes, guest identification checkout improved; added import and export function of configuration
- 1.2.19: Improved php library; added improved error handling and email reporting and prompts
- 1.2.15: Added customization options to the iDIN Dialogues; bug fixing
- 1.2.9: Fixed iDIN redirect problem; improved idin Message formatting; Added user profile Bluem transactions and added viewing of payload within transaction requests; stability fixes; layout fixes
- 1.2.8: Improved requests view page and general user interface
- 1.2.7: Added request logging in database with a clean new UI page; added redirect configuration for payments; moved iDIN check to the checkout page
- 1.2.6: Improved guest checkout identification blocking; improved cart url redirection in IDIN; Tested up to WordPress v5.7 and updated metadata to reflect this. Improved metadata management in user profile; woocommerce 5.1 compatibility
- 1.2.* Bugfixes
- 1.2: Updated layout references, added optional `bluem_checkout_check_idin_validated_filter`
- 1.1: Update and rename based on review for WordPress plugin approval (16th of Februari 2021)
- 1.0: Initial public release as plug-in: (3rd of February 2021): After several months of BETA, we are now ready to deliver this plug-in to the public through the WordPress plug-in archive.

Note: Please deactivate and delete any previous versions of this plug-in prior to 1.1 to prevent naming conflicts to occur. Your settings will remain stored.
== Screenshots ==

1. When configured, this is how the checkout procedure will look with either eMandates or Payments activated
2. This is the general settings page, showing the versatility of the plug-in.
3. This is the payment gateway settings page: the two possible gateways are automatically added and configurable from within WooCommerce.

== Support ==
If you have any questions, please reach out via email at pluginsupport@bluem.nl. We aim to respond within five working days.

Find out more information in the [User Manual](https://codexology.notion.site/Bluem-voor-WordPress-en-WooCommerce-Handleiding-9e2df5c5254a4b8f9cbd272fae641f5e) or on [bluem.nl](https://bluem.nl)
