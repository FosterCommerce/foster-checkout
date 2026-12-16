<?php

/**
 * Foster Checkout config.php
 *
 * A template for the Foster Checkout settings. It does nothing on its own.
 *
 * Copy it to `config/foster-checkout.php` and uncomment only what a developer needs to pin.
 * A key present here overrides that setting for every environment and shows it read-only in the
 * control panel. Only the keys named here are pinned; every sibling stays editable.
 *
 * A list, such as `priorityCountries`, is pinned whole rather than merged with the stored value.
 *
 * Once copied, the file is multi-environment aware in the same way as `general.php`.
 */

return [
	// How the checkout content edited in the control panel varies across sites.
	// 'none'     - one copy shared by every site
	// 'site'     - a copy per site
	// 'language' - sites speaking the same language share a copy
	// 'contentTranslationMethod' => 'site', // none|site|language

	// Plugin options
	// 'options' => [
	// Whether to serve the single-page checkout. Existing sites stay on multi-page until this is turned on.
	// 'enableSinglePageCheckout' => false, // true|false

	// Whether or not to enable CSS page transitions
	//(see https://developer.mozilla.org/en-US/docs/Web/API/View_Transitions_API#browser_compatibility for browser compatibility)
	// 'enablePageTransitions' => false, // true|false

	// Whether or not to show Avalara's corrected shipping address
	// (needs the AvaTax plugin with its own address validation turned on)
	// 'enableAddressVerification' => false, // true|false

	// Whether the checkout shows the newsletter checkbox. Klaviyo Connect, Mailchimp Connect, or a site module
	// listening for Checkout::EVENT_NEWSLETTER_SUBSCRIBE subscribes customers.
	// 'enableNewsletter' => false,

	// The list or audience the newsletter checkbox subscribes customers to. Name an env var to keep each
	// environment on its own list. Edited at Checkout -> Features unless it is set here.
	// 'newsletterListId' => '$NEWSLETTER_LIST_ID',

	// The text to display for the subscribe checkbox. Can also be a plain string, or a callable which returns a string
	// 'subscribe' => [
	// 'elementHandle' => '',
	// 'fieldHandle' => '',
	// ],

	// The field handle on the Order element that holds the payment due date.
	// When the due date is set, and the order is not fully paid, the order confirmation page shows the payment due date.
	// 'paymentDueDateFieldHandle' => null,
	// ],

	// Address suggestions as customers type
	// 'addressLookup' => [
	// Whether to suggest addresses on the shipping address
	// 'enabled' => false, // true|false

	// Which service the suggestions come from
	// 'provider' => 'google', // google|loqate

	// An env var name, so the key stays out of project config
	// 'apiKey' => '$FC_ADDRESS_LOOKUP_KEY',
	// ],

	// How line items are shown in the cart and at checkout
	// 'lineItems' => [
	// Width of a cart line item's image in pixels. Half that below 768 pixels wide, hidden below 640.
	// 'imageSize' => 150,

	// How an image fills its square box. 'contain' shows the whole image, 'cover' crops it to fill.
	// 'imageFit' => 'contain', // contain|cover

	// What transforms line item images. 'auto' uses Imager X when it is enabled and Small Pics is not, and Craft otherwise.
	// 'imageTransformer' => 'auto', // auto|craft|imager-x|smallpics

	// Params passed to Imager X or Small Pics with each line item image, such as a watermark.
	// Nested arrays, such as Imager X's `transformerParams`, can be set only in this file.
	// 'imageTransformConfig' => null,

	// Whether a line item with no image shows a "No Image" placeholder
	// 'enablePlaceholderImages' => false, // true|false

	// Whether each line item shows its SKU
	// 'showLineItemSku' => true, // true|false

	// Whether each line item names how many are left in stock
	// 'showLineItemStock' => true, // true|false

	// Whether line item options are shown at all. Gates the prefix and the rules below.
	// 'enableLineItemOptions' => true, // true|false

	// Options whose name starts with this are never shown. Empty shows every option.
	// 'hiddenLineItemOptionPrefix' => '_',

	// Characters to keep of an option value. Null shows the whole value.
	// 'lineItemOptionValueMaxLength' => null,
	// ],

	// Rewrites applied to a line item option, in order, each testing the option as it was stored.
	// Setting these here takes the rules screen away from the merchant.
	// 'lineItemOptionRules' => [
	// [
	// 'condition' => ['conditionRules' => [
	// ['class' => \fostercommerce\fostercheckout\conditions\OptionNameConditionRule::class, 'operator' => '=', 'value' => 'giftWrap'],
	// ]],
	// 'setName' => 'Gift wrap',
	// 'setValue' => 'Yes',
	// ],
	// ],
	// Branding Settings
	// 'branding' => [
	// The brand primary custom color in HEX color
	// 'color' => '#1F2937',

	// The background color of the header in HEX color
	// 'headerBgColor' => '#F3F3F3',

	// Color of anything drawn on the header bar, such as the cart link
	// 'headerTextColor' => '#1F2937',

	// The Google web font (https://fonts.google.com/) family name you want to use
	// 'font' => 'Rubik',

	// The relative path from the web root of the logo file
	// (ex. '/assets/images/logo.svg')
	// 'logo' => '',

	// Height of the logo in the header, in pixels
	// 'logoHeight' => 40,

	// The general component styles. Either 'rounded' (default) or 'flat'
	// 'style' => 'rounded',

	// Whether a field's label shows inside the field or above it
	// 'labelStyle' => 'floating', // floating|above

	// The first part of the text in the title meta tag.
	// Leave blank to use the Craft's siteName
	// 'title' => '',

	//  Array of paths to favicons for use in the cart/checkout
	// 'faviconConfig' => [
	// 'faviconIco' => '',
	// 'favicon32' => '',
	// 'favicon16' => '',
	// 'appleTouchIcon' => '',
	// 'maskIcon' => '',
	// 'maskIconColor' => '',
	// 'manifestUrl' => '',
	// 'msTileColor' => '',
	// 'themeColor' => '',
	// ],
	// ],

	// Path Settings
	// 'paths' => [
	// The site relative path to the account page, linked from the completed checkout steps
	// (ex. 'account')
	// 'account' => '',

	// The site relative path to where the cart should be accessible
	// (ex. 'cart')
	// 'cart' => '',

	// If true, use the cart template for the cart page, otherwise use the path only and let users define their own cart template.
	// 'useCartTemplate' => true, // true|false

	// The site relative path to where the checkout should be accessible
	// (ex. 'checkout')
	// 'checkout' => '',

	// The path the user should be taken to if they cancel the checkout process
	// (ex. '/')
	// 'cancel' => '',
	// ],

	// /*	Custom Includes
	// Paths to twig includes/partials in your templates directory which are injected into
	// the cart and checkout pages. These includes receive the following variables:
	// context : Either "cart" or "checkout"
	// location : Either "head" or "body"
	// step : See docs/dev-guide/custom-includes.md for the values
	// cart : The current Commerce cart/order
	// */
	// 'includes' => [
	// Relative path to the include in your template directory that is injected into the document <head>
	// 'head' => '',
	// Relative path to the include in your template directory that is injected before the end </body> tag
	// 'body' => '',
	// Relative path to the include rendered in its own container above the checkout summary
	// 'summary' => '',
	// ],

	// The handle of the field on Orders holding the note a customer leaves with their order
	// 'customerOrderNotesFieldHandle' => null,

	// Product Settings
	// 'products' => [
	// /*
	//  * Add for each product type using the product type handle, to define the field handles used for the
	//  * product and/or variant preview image to display in the cart view
	// 'shirts' => [
	// 'productImageHandle' => 'productPreviewImage',
	// 'variantImageHandle' => 'variantPreviewImage',
	// ]
	// */
	// ],
	// Products whose variants never ship, as a Commerce product condition. Their orders skip the
	// shipping address and method at checkout and count as not shippable for Commerce and Postie.
	// Build it at Checkout -> Addresses and copy the project config value, or leave it to the CP.
	// 'notShippableProducts' => [],

	// Payment Gateways: keyed by the payment gateway handle configured in Craft Commerce.
	// Which fields a gateway asks for is a field layout, edited at Checkout -> Gateways, not config.
	// A note can be a closure when it needs to be computed; otherwise it is edited at Checkout -> Notes & Links.
	// Example:
	// /*
	// 'myGatewayHandle' => [
	// What the checkout calls the gateway. Leave it out to use the gateway's own name.
	// 'label' => 'Secure payment',
	// How Stripe's payment element lists the payment methods. Stripe gateways only.
	// 'layout' => 'tabs', // tabs|accordion|auto
	// Whether the Stripe payment form includes Link and the methods marked "Powered by Link". Stripe gateways only.
	// 'enableLink' => true, // true|false
	// Stripe payment method types in the order the payment element lists them. Stripe gateways only.
	// 'paymentMethodOrder' => ['card', 'apple_pay', 'google_pay', 'affirm'],
	// Funding sources PayPal leaves off its buttons, and ones it adds. PayPal gateways only.
	// 'disableFunding' => ['paylater', 'credit'],
	// 'enableFunding' => ['venmo'],
	// Card brands PayPal's own card fields turn away. PayPal gateways only, and PayPal has deprecated it.
	// 'disableCard' => ['amex'],
	// The language PayPal's buttons use. Empty lets PayPal pick from the buyer's country. PayPal gateways only.
	// 'locale' => 'en_US',
	// PayPal SDK components to load. Empty loads PayPal's own default. PayPal gateways only.
	// 'components' => 'buttons,messages',
	// 'note' => static fn (array $context): string => 'Computed note',
	// ]
	// */
	// 'paymentGateways' => [],

	// Gateway handles available on an order totaling zero. Stripe, PayPal and Authorize.net handles are ignored.
	// 'zeroValueGatewayHandles' => [],

	// Country a new address starts on, as a two-letter code. Empty asks with nothing chosen.
	// 'defaultCountryCode' => '',

	// An array of country codes shown first in the country select dropdowns
	// 'priorityCountries' => [],

	// How many of the customer's saved addresses the checkout lists, most recently updated first.
	// Their primary address is always among them. Zero lists every address a customer has saved.
	// 'savedAddressLimit' => 10,

	// How the checkout lists saved addresses. 'list' shows a row for each, 'dropdown' a searchable dropdown,
	// and 'auto' a list until the checkout lists more than savedAddressDropdownThreshold.
	// 'savedAddressDisplay' => 'list', // list|dropdown|auto

	// The most saved addresses 'auto' still shows as a list
	// 'savedAddressDropdownThreshold' => 5,

	// Whether a signed-in customer paying with Stripe can choose a saved payment method, and save a new one.
	// 'enableSavedPaymentSources' => false, // true|false

	// How the checkout lists saved payment methods. 'address' follows savedAddressDisplay,
	// 'list' shows a row for each, and 'dropdown' a searchable dropdown.
	// 'savedPaymentSourceDisplay' => 'address', // address|list|dropdown

	// Move a cart the customer clears to the trash. Off, Commerce keeps it as an inactive cart.
	// 'deleteClearedCarts' => false, // true|false

	// Whether a cart with items shows Continue shopping under Checkout.
	// The link goes to paths.cancel.
	// 'showContinueShopping' => false, // true|false

	// Text of the Continue shopping link. Null shows "Continue shopping"
	// 'continueShoppingLabel' => null,

	// Handle of the address field holding a phone number, so its input asks for a phone keypad.
	// 'addressPhoneFieldHandle' => null,

	// Address fields to hide from checkout address forms, named by attribute or custom field handle.
	// A field the address layout marks required is always shown, since Craft needs it to validate
	// the address.
	// (ex. ['organization', 'organizationTaxId', 'addressNotes'])
	// 'hiddenAddressFields' => [],

	// Address fields to hide from the new billing address form as well, on top of the hidden list
	// (ex. ['phone', 'deliveryInstructions'])
	// 'hiddenBillingAddressFields' => [],

	// Additional address fields to require on a shipping address, and on a saved address a customer
	// edits, named by attribute or custom field handle. A hidden field is never required.
	// (ex. ['fullName'])
	// 'requiredAddressFields' => [],

	// The same for a new billing address
	// (ex. ['fullName'])
	// 'requiredBillingAddressFields' => [],

	// Whether checkout address forms include a third address line for the countries whose format uses one
	// 'showAddressLine3' => false, // true|false

	// Whether a customer editing one of their saved addresses at the checkout can name it
	// 'showAddressLabelField' => false, // true|false

	// Whether a saved address the customer named is shown by that name in the address choices. An
	// order's own addresses and the store location are left out
	// 'showAddressLabelInPreview' => false, // true|false

	// Whether a customer can choose the store location as the shipping address, for pickup
	// 'enableCustomerPickup' => false, // true|false

	// Text of the pickup choice. Null shows "Customer pickup"
	// 'customerPickupLabel' => null,

	// How the checkout shows pickup. 'choice' lists it among the shipping addresses, and 'radios'
	// shows it as a second option after "Ship to an address".
	// 'customerPickupDisplay' => 'choice', // choice|radios
];
