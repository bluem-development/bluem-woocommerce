# Signed iDEAL webhook verification

The checkout CI job posts synthetic signed XML to the WooCommerce iDEAL
webhook endpoint on its disposable WordPress site. It expects HTTP 200 with
body `OK`, the matching order to become `processing`, and another pending
order with a different transaction ID to remain pending. The private key is
generated in memory. The temporary public certificate is installed only in the
disposable plugin copy and restored after the request. This check does not
contact Bluem or prove that Bluem TEST delivers webhooks to your staging site.

## Real Bluem TEST smoke check

1. Use a disposable WooCommerce staging shop and a merchant explicitly
   authorized for Bluem TEST. Install the plugin package being verified and
   select its Test environment. Leave the packaged Bluem certificates intact.
2. In Bluem TEST, use the merchant's approved webhook configuration to point
   the iDEAL callback at that shop's public HTTPS WooCommerce API endpoint
   (`/?wc-api=bluem_payments_ideal_webhook` on a standard installation). Do not
   change a production merchant or use production credentials or real money.
3. Start an iDEAL test checkout and complete it successfully in the Bluem TEST
   flow. Do not follow the browser return to the shop: that separate callback
   can also change the order status.
4. Verify provider delivery, HTTP 200 with body `OK`, the matching WooCommerce
   order's `processing` status and the order note mentioning the webhook.
   Record the tested plugin/SDK versions and the result, not the XML payload,
   credentials or personal data. Remove any temporary endpoint configuration.
