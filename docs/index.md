# Foster Checkout documentation

A ready-made, best-practices cart and checkout for Craft Commerce.

## Where to go

**Getting started:** [a walkthrough](./getting-started.md) from install to a checkout your customers can use, and [upgrading](./upgrade.md) from an earlier version.

**User guide:**

- [Single-page checkout](./user-guide/single-page-checkout.md), running the checkout as one page
- [Notes and links](./user-guide/content.md), editing checkout copy, payment and shipping method notes, and footer links
- [Cart](./user-guide/cart.md), what **Delete this cart** and **Start a new cart** do with the cart, and where **Continue shopping** shows
- [Line items](./user-guide/line-items.md), the image, SKU and options a cart line shows, and rewriting option names and values
- [Checkout fields](./user-guide/checkout-fields.md), asking a customer for a detail the checkout does not collect
- [Address fields](./user-guide/address-fields.md), what the checkout asks for on an address, and address labels
- [Products that don’t require shipping](./user-guide/products-that-dont-require-shipping.md), skipping shipping for services and other unshippable products
- [Customer pickup](./user-guide/customer-pickup.md), listing the store location as a shipping address
- [Saved payment methods](./user-guide/saved-payment-methods.md), paying with a payment method the customer saved with Stripe
- [Payment requests](./user-guide/payment-requests.md), emailing a customer a link to pay a completed order's balance

**Dev guide:**

- [Custom includes](./dev-guide/custom-includes.md), injecting your own templates into every checkout page
- [Checkout for another customer](./dev-guide/checkout-for-another-customer.md), running the checkout for an account other than the signed-in user's
- [Blocking payment](./dev-guide/blocking-payment.md), hiding the payment form, with a reason your code sets
- [Payment form parameters](./dev-guide/payment-form-params.md), changing the parameters a gateway's payment form receives, per order
- [Order summary rows](./dev-guide/order-summary.md), building a custom summary whose rows match the checkout's

**Reference:**

- [Settings](./reference/settings.md), every setting, its default and what overrides what
- [Plugin integrations](./reference/integrations.md), what AvaTax, Gift Voucher, Klaviyo Connect, Mailchimp Connect, Postie, and others add
- [Permissions](./reference/permissions.md), what each permission grants

**Roadmap:** [ideas under consideration](./roadmap.md).
