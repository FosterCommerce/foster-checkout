# Release Notes for Foster Checkout

## Unreleased

### Added

- Added the `foster-checkout/_components/app/line-item-placeholder` template, which a site can override to replace the placeholder for a line item without an image.
- Added the “Enable saved payment methods” and “Saved payment method display” settings, which let a signed-in customer paying with Stripe choose a saved payment method or save a new one. Saved payment methods are off after updating.
- Added a loading placeholder to the Stripe payment form.
- Added the “Delete cleared carts” setting, which moves a cleared cart to the trash. The setting is off after updating.
- Added the `foster-checkout/cart/delete` action.
- Added the “Pickup display” setting, which can show customer pickup as a separate option after “Ship to an address” instead of as one of the address choices. “Pickup display” is “Address choice” after updating.
- Added the “Continue shopping link” setting, which shows “Continue shopping” after “Start a new cart” or “Delete this cart” on a cart with items, and the “Continue shopping text” setting for its text. “Continue shopping link” is off after updating.
- Added the `Checkout::EVENT_DEFINE_SAVED_PAYMENT_SOURCES` event, for changing which saved payment methods the checkout lists or hiding the save checkbox.
- Added `craft.fostercheckout.savedPaymentSources()`.
- Added `craft.fostercheckout.incompleteAddressIds()`. A saved address missing a required field now opens its edit form when selected, and can't be paid with until it's updated.
- Added the `Checkout::EVENT_DEFINE_SHIPPING_ADDRESSES` event and `craft.fostercheckout.shippingAddresses()`, for removing saved addresses from the shipping step.
- Added `craft.fostercheckout.orderDiscounts()`, `craft.fostercheckout.otherAdjustments()`, and `craft.fostercheckout.afterTaxDiscounts()`, for the rows of an order summary.
- Added the “Notes for each shipping method” setting, for a note shown under a shipping method's name.
- Added the `Checkout::EVENT_DEFINE_SHIPPING_METHOD_NOTE` event and `craft.fostercheckout.shippingMethodNote()`, for changing the line shown under a shipping method.
- Added the “Image transformer” and “Image transform params” settings, for choosing the transformer for line item images and the params sent with each image, such as a watermark. “Image transformer” is “Auto” after updating, which keeps the transformer used before.
- Added the `Checkout::EVENT_DEFINE_LINE_ITEM_QTY_EDITABLE` event and `craft.fostercheckout.isLineItemQtyEditable()`, for showing a line item's quantity on the cart page as text, with no stepper.
- Added the `firstView` variable to the head and body includes on the confirmation page.
- Added support for Mollie gateways, which show the Mollie account's payment methods at checkout, and `craft.fostercheckout.molliePaymentMethods()`. Foster Commerce hasn't tested Mollie support against a live Mollie account.
- Added a `data-fc-notice="discount"` attribute to Advanced Discounts messages, for restyling them from the head include.
- Added the “Use as a partial payment step” setting for Net Terms gateways, which lets a customer apply an amount from their account at checkout and pay the rest with another gateway. The setting is off after updating, and the step needs an amount from the `Checkout::EVENT_DEFINE_PARTIAL_PAYMENT` event.
- Added the `Checkout::EVENT_DEFINE_PARTIAL_PAYMENT` event, for setting a partial payment step's amount and labels.
- Added the `foster-checkout/partial-payment/apply`, `foster-checkout/partial-payment/remove` and `foster-checkout/partial-payment/complete` actions.
- Added the ability to email a customer a link to pay a completed order's balance.
- Added the `foster-checkout/payment-requests/send` action.

### Changed

- On a pickup order, the order confirmation page and the completed shipping step name the pickup label above the store location address.
- On phones, the multi-step checkout shows the order summary above the steps, as the single-page checkout does, with Advanced Discounts messages under it.
- Advanced Discounts messages now show at the top of the order summary, above the line items. On phones they show above the checkout form and the cart’s items.
- On phones, the single-page checkout no longer leaves a wide gap between the order summary and the contact information.
- On a pickup order, the billing step now shows the billing address form alone when the customer has no saved address, instead of a single “Use a different billing address” choice. Without “Same as shipping address”, the new address choice reads “New billing address”.
- “Pickup label” no longer shows in the control panel while “Enable customer pickup” is off.
- The order confirmation page now shows “Paid” and “Balance due” in the order summary, in place of “Total paid” and “Balance” under “Payment”. A negative balance shows as “Credit”, and an order refunded in full shows neither row. An open authorization from a partial payment step now counts toward a completed order’s balance, as in Commerce. Override them with the `summary.paid` and `summary.balanceDue` translation keys.
- The cart page’s “Clear the cart” link now reads “Delete this cart” or “Start a new cart”, based on the “Delete cleared carts” setting.
- Foster Checkout now requires Craft CMS 5.10.0 or later.
- “Logo height” now accepts heights from 12 pixels, down from 40.
- Order summary fields and the order note now save when the customer leaves a field or changes a choice, and no longer have a Save button.
- On the single-page checkout, a checkout field now saves even while its panel is incomplete.
- The single-page checkout no longer asks for a billing address on an order totaling zero, unless “Require Billing Address At Checkout” is on.
- The single-page checkout no longer preselects a gateway when more than one is available.
- The single-page checkout now selects the first shipping method in the same save as the shipping address, whatever “Auto Set Cart Shipping Method Option” says.
- Cart line items now show the percent or amount off from Advanced Discounts, such as “20% off” or “$5.00 off each”, instead of “Sale”.
- “Zero value gateways” no longer lists Stripe, PayPal, Authorize.net or Mollie gateways, and the checkout no longer uses them on an order totaling zero. If the list held only those gateways, add a Manual gateway to keep taking orders totaling zero.
- Saved address dropdowns now show each address on two lines.
- The cart page and multi-page checkout summaries now list each voucher as its own row, instead of a “Voucher/Gift cards applied” section.
- Foster Checkout now completes a cart with a paid or authorized payment that isn't a completed order when the customer opens the checkout or the built-in cart page, and blocks changes and further payments on that cart until the order completes.
- The cart and checkout pages, including the order confirmation page, now send no-cache headers, and Foster Checkout excludes them from Blitz's cache.
- The checkout now passes `order`, `submitButtonText` and `submitButtonClasses` to the payment form of gateways other than Stripe Payment Intents, PayPal, Mollie and Manual.
- The cart page no longer shows “Continue shopping” when the cart has items, unless “Continue shopping link” is on.
- “Placeholder images” now shows a built-in placeholder instead of an image from placehold.co.
- The cart and checkout summaries now show the discount code, order fields and order note above the totals.
- Cart line items now show their image and Remove link on phones, with the price under the title and Remove beside the quantity.
- The order confirmation page now lists each payment with its amount, date and any refund, and whether it was charged, authorized or applied, instead of only the last payment's card.

### Deprecated

- Deprecated the `lineItems.imagerXConfig` config setting and `LineItemConfig::$imagerXConfig`. Use `lineItems.imageTransformConfig` instead.

### Removed

- Removed `OptionConfig::$enableEstimatedShipping` and the unfinished `_components/app/estimated-shipping` template. Remove `options.enableEstimatedShipping` from `config/foster-checkout.php` if you set it there.
- Removed the hidden `orderEmail` input from the payment form.

### Fixed

- Fixed a bug where, after each save, the single-page checkout replaced the Stripe billing email a `Checkout::EVENT_DEFINE_PAYMENT_FORM_PARAMS` handler set for a signed-in customer.
- Fixed a bug where the checkout cleared an error the server reported for a field, such as the email, and showed only “Unable to update cart.” The error now shows once, under the field, until the customer changes the value. A panel's error box now shows only errors with no field to show them under, and only in the panel they belong to.
- Fixed a bug where a pickup cart stayed on the store location after the customer chose a new or incomplete shipping address.
- Fixed a bug where the cart page showed a refused cart change as if it were saved. The cart page now lists the reasons the change was refused.
- Fixed a bug where clicking a floating field label didn’t show the browser’s autofill options.
- Fixed a bug where the multi-page checkout could switch to the first available shipping method when the selected method's handle contained a hyphen.
- Fixed a bug where same-named order discounts showed as separate rows in the order summary.
- Fixed a bug where the order summary left out adjustments from other plugins and shipping on a cart with no shipping address, though both were in the total.
- Fixed a bug where discounts applied after tax showed above tax in the order summary.
- Fixed a bug where a saved checkout field or address value containing an apostrophe, quote or line break showed as empty and stopped the field working.
- Fixed a bug where opening a dropdown or leaving an unchanged order field on the single-page checkout could save the cart.
- Fixed a bug where leaving a line item's quantity field submitted the cart even when the quantity hadn't changed.
- Fixed a bug where paying with Stripe or PayPal on the single-page checkout could leave an order with no billing address, or an outdated one.
- Fixed an error that occurred on the cart page when the cart contained a custom line item.
- Fixed an error that could occur when paying with Stripe on the single-page checkout (“There is no shipping method selected for this order.”).
- Fixed a bug where saving a cart with many line items could be slow when “Products that don’t require shipping” had rules.
- Fixed an error that could occur on the single-page checkout when the customer chose another gateway while Stripe's payment form was loading.
- Fixed a bug where a checkbox checkout field with a box ticked could fail to save.
- Fixed a bug where the pay button on the single-page checkout could stay disabled after another panel saved while the customer was partway through a new billing address.
- Fixed a bug where the single-page checkout could complete an order totaling zero before the customer placed it.
- Fixed a bug where the single-page checkout reported a gift voucher code as failed after applying it.
- Fixed a bug where the single-page checkout asked a guest for their email address on page load or in the wrong panel.
- Fixed a bug where the single-page checkout marked only one panel as saved when autofill changed two panels.
- Fixed a bug where the single-page checkout did not list a payment method after a gift voucher brought the total to zero, until the customer reloaded the page.
- Fixed a bug where, after an unfinished payment, a payment could fail or a gift voucher code could report no amount left.
- Fixed an error that occurred when paying with Authorize.net if the billing or shipping address was longer than 60 characters.

## 2.0.0 - 2026-10-02

### Added

- Added support for Small Pics.
- Added **Default country**, **Phone field**, **Saved address limit**, **Saved address display**, and **Dropdown threshold** at **Checkout -> Addresses**.
- Added **Show the address label** at **Checkout -> Addresses**, which names a saved address by its label wherever the checkout lists it on one line.
- Added **Newsletter checkbox** at **Checkout -> Features**. It is off after updating.
- Added `Checkout::EVENT_NEWSLETTER_SUBSCRIBE`, for subscribing customers through a newsletter service other than Klaviyo, such as Mailchimp.
- Added **Summary include** at **Checkout -> General**, a template rendered above the checkout summary.
- Added **Header text color** and **Logo height** at **Checkout -> Appearance**.
- Added `craft.fostercheckout.newsletterListId()`, `craft.fostercheckout.customerAddresses()`, `craft.fostercheckout.addressPostalCodeInputModes()`, `craft.fostercheckout.offersNewsletter()`, `craft.fostercheckout.addressPreview()`, and `craft.fostercheckout.savedAddressOptions()`.
- Added **Image size** and **Image fit** at **Checkout -> Line Items**.
- Added **Create account description** at **Checkout -> Notes & Links**, shown under the create account checkbox.
- Added **Payment method layout**, **Payment method order**, and **Include Link** on a Stripe gateway at **Checkout -> Gateways**, choosing how its payment element lists payment methods, in what order, and whether it offers Link.
- Added **Hidden funding sources**, **Extra funding sources**, **Turned away card brands**, **Locale**, and **SDK components** on a PayPal gateway at **Checkout -> Gateways**.
- Added a “Did you mean …?” suggestion under the checkout email field for a mistyped domain, such as `gmial.com`.
- Added the newsletter checkbox for signed-in customers, in the contact panel or on the stepped checkout's email step.

### Changed

- The newsletter checkbox now subscribes customers through Klaviyo Connect 7.3.0 or later instead of Klaviyo Connect Plus.
- Renamed **Klaviyo list ID** at **Checkout -> Features** to **Newsletter list ID**, which now accepts an environment variable, and `options.klaviyoListId` to `options.newsletterListId`. A stored value or config file using the old key still works, and writes a warning to Craft's log.
- The checkout now offers at most 10 of a customer's saved addresses. Set **Saved address limit** to `0` to offer every one.
- Replaced the **Edit** link above the summary items with a cart link in the checkout header.
- Moved the contact step's sign-in link out of the panel heading and onto the email row.
- Renamed the **Content** screen to **Notes & Links** and the **Fields** screen to **Custom Fields**, and moved settings onto the screen for their area, such as address verification to **Checkout -> Addresses**.
- Moved **Placeholder images** to **Checkout -> Line Items**, and `options.enablePlaceholderImages` and `options.imagerXConfig` to `lineItems`. A config file using the old keys still works.
- Editing **Checkout layout** and **Page transitions** now needs **Manage checkout appearance**, and editing address verification, address suggestions, and **Placeholder images** needs **Manage checkout settings**, rather than **Manage checkout features**.
- Renamed `Checkout::lineItemImageField()` to `lineItemImageFields()`, which returns every configured image field for a product type, variant first.
- A line item with no variant image now falls back to the product image field, instead of showing no image.
- The voucher form now accepts gift voucher codes only, and posts to `foster-checkout/voucher/add-code`.
- A panel now says an email address is needed before the checkout can save a guest's cart, instead of leaving the panel unchanged.
- The newsletter checkbox now sits above the create account checkbox.
- **Return to cart** on the stepped checkout now sits below the steps, as on the single-page checkout, and shows on narrow screens.
- The billing address form now opens on its own when an order needs no shipping and the customer has no saved addresses, instead of behind a **Use a different billing address** choice.
- When **Use the built-in cart template** is off, **Checkout -> Line Items** now hides the settings only that template uses. A hidden setting keeps its stored value.
- The discount code heading no longer repeats the applied code, and a coupon's name is left out where it matches the code.
- The single-page checkout no longer names a lone payment method, and its form starts at the top of the panel.
- Payment method notes now show for every gateway, not only Manual gateways.
- **Checkout -> Gateways** offers a field layout on Manual gateways only, since only those render their fields at checkout.

### Removed

- Removed the Started Checkout events the cart and checkout sent to Klaviyo.
- Removed `craft.fostercheckout.klaviyoTrackingEnabled()`.
- Removed **Save for later** from **Checkout -> Line Items** and the cart, since its button had no action.
- Removed the checkout's login and register pages, and the **Account** note at **Checkout -> Notes & Links**. **Sign in** goes to Craft's `loginPath`.
- Removed the **Products** screen. **Preview image fields** moved to **Checkout -> Line Items**, and **Products that never ship**, now **Products that don’t require shipping**, moved to **Checkout -> Addresses**.
- Removed **Extra parameters** and the `paymentGateways.<handle>.params` setting. The plugin logs and ignores a `params` key.

### Fixed

- Fixed an error that occurred when a cart held a product that had since been moved to the trash.
- Fixed a bug where **Return to cart** on the stepped checkout's billing step opened the checkout instead of the cart.
- Fixed a bug where choosing an option in a searchable dropdown, such as the country, left its text selected.
- Fixed a bug where the stepped checkout's payment step showed extra space above the payment methods on a store without Gift Voucher.
- Fixed a bug where saving an address the store cannot ship to reported “Unable to update cart.” with no reason.
- Fixed a bug where the checkout listed a customer's saved addresses oldest first.
- Fixed a bug where the single-page checkout's billing choices did not update after the customer changed the shipping address.
- Fixed a bug where the single-page checkout showed an empty payment box until the customer's details were complete, when Stripe was the only payment method.
- Fixed a JavaScript error that could occur on the single-page checkout when the order total changed while Stripe's payment form was loading.
- Fixed a bug where the single-page checkout stopped showing PayPal's buttons when the shipping method changed during another save.
- Fixed a bug where the postal code field opened the wrong keyboard on a phone for the chosen country.
- Fixed a bug where the shipping method panel reported no shipping options, or was hidden on the single-page checkout, before an address was entered.
- Fixed a bug where the checkout accepted an email address ending in a one-letter domain, such as `name@example.c`, or one that Craft rejects, such as `name..last@example.com`.
- Fixed a bug where a signed-in customer on the stepped checkout could not pay while an email step field was required.
- Fixed a bug where the stepped checkout's newsletter checkbox did not subscribe the customer.
- Fixed a bug where a line item image set to fill its box was scaled up from an image that kept its own shape.
- Fixed a bug where one setting pinned in a config file disabled the other settings in its group at **Checkout -> General**.
- Fixed a bug where Stripe's payment element asked for a phone number the billing address already held.
- Fixed a bug where **Test the connection** for address suggestions returned to the wrong screen and discarded the API key on screen.
- Fixed a JavaScript error on the stepped checkout's payment step when PayPal was a payment method.
- Fixed a bug where the shipping address saved without a required custom address field, such as a phone number, leaving Commerce to reject the cart.
- Fixed a bug where a coupon code a guest submitted before entering an email was discarded without a message.
- Fixed a bug where a panel kept its error mark after a later save had cleared the message.
- Fixed a bug where the shipping address did not save when only a field that does not change the shipping rate was edited, such as the street or the name.
- Fixed a bug where a config file could name an unknown address suggestion provider without an error, leaving address suggestions unavailable.
- Fixed a bug where the single-page checkout showed no payment form when it offered one payment method and the cart totaled zero on load.
- Fixed a bug where the create account checkbox could not be turned on at the stepped checkout's email step.
- Fixed a JavaScript error that occurred when a coupon was applied.

## 1.5.0 - 2026-09-13

### Added

- Added a **Checkout -> Addresses** settings screen, which takes the priority countries, address field and address label settings from **General**.
- Added **Hidden billing address fields**, for address fields a store asks for on delivery but not on the address a card is billed to.
- Added **Required billing address fields**. **Required address fields** is now **Required shipping address fields** and applies to shipping addresses and saved address edits; an existing list is copied to the billing side on update.

### Changed

- The single-page checkout now re-reads the payment block after every save, so a reason the customer can fix on the page clears without a reload. The payment form mounts again when it clears.
- The multi-page payment step no longer repeats a “Payment method” heading under its “Payment” heading.

## 1.4.3 - 2026-09-12

### Fixed

- Fixed the single-page checkout not saving or re-quoting shipping when only a custom address field changed.
- Fixed a panel keeping an earlier save error after a later save succeeded.

## 1.4.2 - 2026-09-12

### Added

- Added a `Checkout::EVENT_DEFINE_PAYMENT_FORM_PARAMS` event, so a module can change what a gateway's payment form is rendered with for one order.
- Added a “No shipping methods message” at **Checkout -> Content**, shown in the shipping method panel when nothing can be quoted.

### Changed

- A gateway's **Extra parameters** now merge into the Stripe payment form as well, not only PayPal's.

### Fixed

- Fixed stray import lines inside two event docblocks.

## 1.4.1 - 2026-09-12

### Added

- Added a `Checkout::EVENT_DEFINE_PAYMENT_BLOCK` event and `craft.fostercheckout.paymentBlock(order)`, so a module can hide the payment form and show a reason instead.

### Fixed

- Fixed the new shipping address form rendering below the “Customer pickup” choice on both checkouts.
- Fixed the single-page checkout's error and coupon messages sitting flush against the panels below them.

## 1.4.0 - 2026-09-12

### Added

- Added an “Offer pickup at the store location” switch and a “Pickup label” at **Checkout -> General** (`enableCustomerPickup` and `customerPickupLabel` in config), which list the Commerce store location as a shipping address choice at both checkouts.
- Added `craft.fostercheckout.isCustomerPickup(order)` for templates and modules, and a `customerPickup` flag in the cart response’s checkout state.

### Fixed

- Fixed an error that could occur when a saved address that no longer validates was chosen at the checkout.

## 1.3.0 - 2026-09-12

### Added

- Added a “Products that never ship” condition at **Checkout -> Products**, also settable as `notShippableProducts` in config. Variants of a matching product count as not shippable for Commerce, Postie and other shipping plugins.

### Changed

- The single-page checkout no longer shows the shipping address panel, the shipping method panel, the “same as shipping address” option or the shipping row when nothing in the cart ships. The address panel stays when the store requires a shipping address.
- The multi-page address and shipping steps now redirect past themselves when nothing in the cart ships.
- Required checkout fields at the shipping address and shipping method positions are no longer enforced when that step does not render.
- Postie rates are now fetched on the multi-page shipping step, not only on the single-page checkout.

## 1.2.2 - 2026-09-10

### Fixed

- Fixed footer padding of all pages


## 1.2.1 - 2026-09-10

### Fixed

- Fixed a deprecation warning that was logged on every request, even when no config file set the removed `fields` gateway setting.

## 1.2.0 - 2026-09-10

### Added

- Added `craft.fostercheckout.couponName()` and `craft.fostercheckout.couponMessages()`.

### Changed

- Improved the single-page checkout to name the discount next to an applied coupon code, as the cart and multi-page checkout do.
- Improved Advanced Discounts messages on the single-page checkout to update as a coupon is applied or removed, without reloading the page.

### Fixed

- Fixed a bug where only the first Advanced Discounts message was shown.
- Fixed an error that could occur on the cart and checkout when the applied coupon was an Advanced Discounts code, or a Commerce code whose discount had since been disabled or deleted.
- Fixed an error that could occur on the payment step and the single-page checkout when the cart's gateway was no longer available to the order.

## 1.1.0 - 2026-09-10

> {warning} Checkout address forms no longer offer a third address line. Turn on “Show a third address line” under **Checkout -> General** to keep it. Values already stored in the third line still print in formatted addresses.

### Added

- Added checkout for an order whose customer is not the signed-in user, so the address book, saved addresses and the contact shown all follow the order's customer. See [checkout for another customer](https://github.com/FosterCommerce/foster-checkout/blob/main/docs/dev-guide/checkout-for-another-customer.md).
- Added `Checkout::EVENT_DEFINE_CONTACT` for naming the contact the checkout shows in place of the order's email.
- Added `craft.fostercheckout.contact()`, `craft.fostercheckout.gatewayLabel()`, `craft.fostercheckout.canViewAddresses()`, `craft.fostercheckout.canSaveAddresses()` and `craft.fostercheckout.klaviyoTrackingEnabled()`.
- Added `CheckoutFieldLayouts::EVENT_DEFINE_CHECKOUT_FIELDS` and `CheckoutFieldLayouts::EVENT_APPLY_CHECKOUT_FIELDS` for adding a checkout field your own code stores. See [contributed fields](https://github.com/FosterCommerce/foster-checkout/blob/main/docs/dev-guide/contributed-fields.md).
- Added a “Show the stock count” switch under **Checkout -> Line Items**. On by default.
- Added a “Show a third address line” switch under **Checkout -> General**. Off by default.
- Added a “Let customers name a saved address” switch under **Checkout -> General**. Off by default.
- Added a “Name shown to customers” field per gateway under **Checkout -> Gateways**. Blank uses the gateway's own name.

### Changed

- Applying or removing a coupon on the single-page checkout now updates the line item prices without reloading the page.
- The single-page checkout now rebuilds the Stripe payment form only when the order total changes, so it flickers less as a customer edits their address and starts fewer payment transactions.
- Klaviyo events are no longer sent when the signed-in user's email is not the order's.
- A gateway's name is now translated in the `site` category rather than `foster-checkout`.
- Checkout address forms no longer offer a third address line unless “Show a third address line” is on under **Checkout -> General**.
- The checkout now fails with an error naming the store when that store has no countries selected, in place of rendering an empty country dropdown.

### Fixed

- Fixed a bug where saving a settings screen could clear settings that were still editable, when another setting in the same group was set in `config/foster-checkout.php`.
- Fixed a bug where saving a payment gateway cleared its extra parameters, when they were set in `config/foster-checkout.php`.
- Fixed an error that could occur when saving an address, if a field named in “Required address fields” was no longer in the address field layout.
- Fixed an error that occurred when an address's country was not one the store sells to.
- Fixed a bug where an address saved at the checkout was filed under the signed-in user rather than the order's customer.
- Fixed a bug where a customer with no saved addresses could not reach the new address form on the single-page checkout.
- Fixed a bug where the new address form opened pre-filled with the saved address the cart was already using.
- Fixed a bug where turning “Show line item options” on set the hidden option prefix to `1`.
- Fixed a bug where picking a saved address was ignored, on an order filed under someone other than the signed-in user.
- Fixed a bug where “Same as shipping address” did not copy the shipping address, on an order filed under someone other than the signed-in user.
- Fixed a bug where picking a saved billing address on the single-page checkout was not saved until some later change.
- Fixed a bug where two of the three billing address choices could appear selected at once.
- Fixed a bug where a billing address changed after the payment form loaded was charged against the previous address.
- Fixed an error that could occur on the single-page checkout while a Stripe payment form was still loading.
- Fixed an error that occurred on the single-page checkout when PayPal Checkout was installed and another gateway was selected.

## 1.0.0 - 2026-09-04

### Added

- Initial release.
