
# Change Log

## [Unreleased]

### Security
- Webhook signature verification now fails closed: it refuses when the Razorpay webhook secret is unset or the `X-Razorpay-Signature` header is missing, instead of computing the HMAC with an empty key (Strix #17830, `ISS-3985280`).
- A webhook-supplied payment is verified against the Razorpay API before the order is approved — it must belong to the subscription, be authorized or captured, not refunded, and cover the order total.
- The signature is now verified over the raw request body. Re-encoding the decoded payload changed `/` to `\/` and similar, so a genuine `subscription.charged` webhook could not be verified.
- Note: this is the 3.x fix. Moving to `razorpay/magento` 4.x is a separate change.

## [1.0.0] - 2021-12-29

### Added

- Initial Release.