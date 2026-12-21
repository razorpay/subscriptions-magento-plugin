
# Change Log

## [Unreleased]

### Security
- Subscription details and invoice history are now available only to the owning signed-in customer (Strix #17799, `ISS-3965174`).
- Customer subscription actions now verify ownership before canceling, pausing, or resuming subscriptions, including mass actions (Strix #17791).
- Webhook signature verification now fails closed: it refuses when the Razorpay webhook secret is unset or the `X-Razorpay-Signature` header is missing, instead of computing the HMAC with an empty key (Strix #17830, `ISS-3985280`).
- A webhook-supplied payment is verified against the Razorpay API before the order is approved — it must belong to the subscription, be authorized or captured, not refunded, and cover the order total.
- The signature is now verified over the raw request body. Re-encoding the decoded payload changed `/` to `\/` and similar, so a genuine `subscription.charged` webhook could not be verified.
- Note: this is the 3.x fix. Moving to `razorpay/magento` 4.x is a separate change.
- A subscription plan must now belong to the product being added to the cart. `plan_id` is caller-supplied, and the plan lookup filtered only on `entity_id` and `plan_status`, so the cheapest plan's price could be applied to any product (Strix #17852, `ISS-3985281`). The add is now refused when the plan's `magento_product_id` does not match the cart item, or the product is not subscription-enabled. The same binding is re-checked in `Helper\Subscription::fetchPlanId()` before the Razorpay subscription is created.

## [1.0.0] - 2021-12-29

### Added

- Initial Release.