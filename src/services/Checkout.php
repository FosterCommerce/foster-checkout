<?php

namespace fostercommerce\fostercheckout\services;

use Craft;
use craft\base\Element;
use craft\base\FieldInterface;
use craft\base\FieldLayoutElement;
use craft\commerce\base\Gateway;
use craft\commerce\base\GatewayInterface;
use craft\commerce\behaviors\CustomerBehavior;
use craft\commerce\elements\Order;
use craft\commerce\elements\Product;
use craft\commerce\elements\Variant;
use craft\commerce\gateways\Manual;
use craft\commerce\helpers\Currency;
use craft\commerce\models\LineItem;
use craft\commerce\models\OrderAdjustment;
use craft\commerce\models\PaymentSource;
use craft\commerce\models\ShippingMethodOption;
use craft\commerce\models\Transaction;
use craft\commerce\Plugin as Commerce;
use craft\commerce\records\Transaction as TransactionRecord;
use craft\db\Query;
use craft\elements\Address;
use craft\elements\Asset;
use craft\elements\db\AssetQuery;
use craft\elements\User;
use craft\fieldlayoutelements\addresses\AddressField;
use craft\fieldlayoutelements\addresses\CountryCodeField;
use craft\fieldlayoutelements\addresses\LabelField;
use craft\fieldlayoutelements\addresses\OrganizationField;
use craft\fieldlayoutelements\addresses\OrganizationTaxIdField;
use craft\fieldlayoutelements\BaseField;
use craft\fieldlayoutelements\CustomField;
use craft\fieldlayoutelements\FullNameField;
use craft\helpers\App;
use craft\helpers\ArrayHelper;
use craft\helpers\DateTimeHelper;
use craft\helpers\Db;
use craft\helpers\Json;
use craft\helpers\StringHelper;
use craft\web\Request as WebRequest;
use DateTime;
use fostercommerce\advanceddiscounts\Plugin as AdvancedDiscounts;
use fostercommerce\advanceddiscounts\variables\AdvancedDiscountsVariable;
use fostercommerce\fostercheckout\db\Table;
use fostercommerce\fostercheckout\events\DefineCheckoutContactEvent;
use fostercommerce\fostercheckout\events\DefineLineItemQtyEditableEvent;
use fostercommerce\fostercheckout\events\DefinePartialPaymentEvent;
use fostercommerce\fostercheckout\events\DefinePaymentBlockEvent;
use fostercommerce\fostercheckout\events\DefinePaymentFormParamsEvent;
use fostercommerce\fostercheckout\events\DefineSavedPaymentSourcesEvent;
use fostercommerce\fostercheckout\events\DefineShippingAddressesEvent;
use fostercommerce\fostercheckout\events\DefineShippingMethodNoteEvent;
use fostercommerce\fostercheckout\events\NewsletterSubscribeEvent;
use fostercommerce\fostercheckout\FosterCheckout;
use fostercommerce\fostercheckout\helpers\CheckoutAddressFormatter;
use fostercommerce\fostercheckout\models\DeliveryDate;
use fostercommerce\fostercheckout\models\LineItemOptionRule;
use fostercommerce\fostercheckout\models\OrderReceipt;
use fostercommerce\fostercheckout\models\PaymentGatewayConfig;
use fostercommerce\fostercheckout\models\ReceiptPayment;
use fostercommerce\fostercheckout\models\Settings;
use fostercommerce\fostercheckout\models\ValueConfig;
use fostercommerce\klaviyoconnect\Plugin as KlaviyoConnect;
use fostercommerce\netterms\enums\EntryStatus;
use fostercommerce\netterms\gateways\NetTerms;
use GuzzleHttp\Exception\GuzzleException;
use Illuminate\Support\Collection;
use KlaviyoAPI\ApiException;
use Money\Money;
use Throwable;
use verbb\giftvoucher\elements\Code;
use verbb\giftvoucher\GiftVoucher;
use verbb\giftvoucher\records\Code as CodeRecord;
use verbb\giftvoucher\records\Reservation;
use verbb\giftvoucher\services\Reservations;
use yii\base\Component;
use yii\base\InvalidConfigException;
use yii\db\Exception as DbException;

/**
 * Checkout service
 *
 * @phpstan-import-type RenderableField from CheckoutFieldLayouts
 * @phpstan-import-type RenderableUiElement from CheckoutFieldLayouts
 * @phpstan-import-type MolliePaymentMethod from MolliePaymentMethods
 * @phpstan-type AddressFormElement array{type: string, required: bool, width: int, field: ?RenderableField}
 * @phpstan-type LinksTable array<array-key, array{text: non-empty-string, url: non-empty-string}>
 * @phpstan-type CheckoutShippingMethod array{handle: string, name: string, description: string, note: string, price: float, priceAsCurrency: string}
 * @phpstan-type CheckoutTotals array{
 *     itemsAsCurrency: string,
 *     shipping: float,
 *     shippingAsCurrency: string,
 *     taxAsCurrency: string,
 *     total: float,
 *     totalAsCurrency: string,
 *     outstandingBalanceAsCurrency: string,
 *     currency: string,
 *     discounts: list<array{name: string, amountAsCurrency: string}>,
 *     afterTaxDiscounts: list<array{name: string, amountAsCurrency: string}>,
 *     otherAdjustments: list<array{name: string, amountAsCurrency: string}>,
 *     vouchers: list<array{name: string, amountAsCurrency: string, appliedAmountAsCurrency: string}>,
 *     partialPayments: list<array{gatewayId: int, transactionId: int|null, name: string, amountAsCurrency: string}>
 * }
 * @phpstan-type CheckoutLineItemTotals array{
 *     discountNames: list<string>,
 *     originalTotalAsCurrency: string,
 *     priceAsCurrency: string,
 *     hasDiscount: bool
 * }
 * @phpstan-type CheckoutLiveState array{
 *     shippingMethods: list<CheckoutShippingMethod>,
 *     shippingMethodHandle: string,
 *     totals: CheckoutTotals,
 *     lineItemTotals: array<int, CheckoutLineItemTotals>,
 *     addressLabels: array<int, string>,
 *     addressLines: array<int, array{heading: string, hint: string}>,
 *     shippingPreview: string,
 *     customerPickup: bool,
 *     couponName: ?string,
 *     couponMessages: list<string>,
 *     paymentBlock: ?string,
 *     partialPaymentsHtml: string,
 *     paymentNeedsRefresh: bool,
 *     molliePaymentMethods: array<int, list<MolliePaymentMethod>>,
 *     couponCodeError?: string
 * }
 */
class Checkout extends Component
{
	/**
	 * @event DefinePartialPaymentEvent The event that is triggered when setting the amount and labels of a partial payment step.
	 *
	 * ```php
	 * use fostercommerce\fostercheckout\events\DefinePartialPaymentEvent;
	 * use fostercommerce\fostercheckout\services\Checkout;
	 * use yii\base\Event;
	 *
	 * Event::on(
	 *     Checkout::class,
	 *     Checkout::EVENT_DEFINE_PARTIAL_PAYMENT,
	 *     function (DefinePartialPaymentEvent $event) {
	 *         $event->amount = 100.00;
	 *         $event->summaryLabel = 'Account credit';
	 *     }
	 * );
	 * ```
	 *
	 * @since 2.1.0
	 */
	public const string EVENT_DEFINE_PARTIAL_PAYMENT = 'definePartialPayment';

	/**
	 * @event DefineCheckoutContactEvent The event that is triggered when naming the contact shown at checkout.
	 *
	 * ```php
	 * use fostercommerce\fostercheckout\events\DefineCheckoutContactEvent;
	 * use fostercommerce\fostercheckout\services\Checkout;
	 * use yii\base\Event;
	 *
	 * Event::on(
	 *     Checkout::class,
	 *     Checkout::EVENT_DEFINE_CONTACT,
	 *     function (DefineCheckoutContactEvent $event) {
	 *         $event->value = $event->order->getCustomer()?->fullName;
	 *     }
	 * );
	 * ```
	 *
	 * @since 1.1.0
	 */
	public const string EVENT_DEFINE_CONTACT = 'defineContact';

	/**
	 * @event DefinePaymentBlockEvent The event that is triggered when deciding whether an order can be paid at checkout.
	 *
	 * ```php
	 * use fostercommerce\fostercheckout\events\DefinePaymentBlockEvent;
	 * use fostercommerce\fostercheckout\services\Checkout;
	 * use yii\base\Event;
	 *
	 * Event::on(
	 *     Checkout::class,
	 *     Checkout::EVENT_DEFINE_PAYMENT_BLOCK,
	 *     function (DefinePaymentBlockEvent $event) {
	 *         if ($event->order->getCustomer()?->isCredentialed === false) {
	 *             $event->reason = 'Activate your account before paying.';
	 *         }
	 *     }
	 * );
	 * ```
	 *
	 * @since 1.4.1
	 */
	public const string EVENT_DEFINE_PAYMENT_BLOCK = 'definePaymentBlock';

	/**
	 * @event DefineShippingMethodNoteEvent The event that is triggered for each shipping method the checkout lists.
	 *
	 * ```php
	 * use fostercommerce\fostercheckout\events\DefineShippingMethodNoteEvent;
	 * use fostercommerce\fostercheckout\services\Checkout;
	 * use yii\base\Event;
	 *
	 * Event::on(
	 *     Checkout::class,
	 *     Checkout::EVENT_DEFINE_SHIPPING_METHOD_NOTE,
	 *     function (DefineShippingMethodNoteEvent $event) {
	 *         if ($event->shippingMethodOption->getHandle() === 'pickup') {
	 *             $event->note = 'Ready the next business day.';
	 *         }
	 *     }
	 * );
	 * ```
	 *
	 * @since 2.1.0
	 */
	public const string EVENT_DEFINE_SHIPPING_METHOD_NOTE = 'defineShippingMethodNote';

	/**
	 * @event DefinePaymentFormParamsEvent The event that is triggered before a gateway's payment form is rendered.
	 *
	 * ```php
	 * use craft\helpers\ArrayHelper;
	 * use fostercommerce\fostercheckout\events\DefinePaymentFormParamsEvent;
	 * use fostercommerce\fostercheckout\services\Checkout;
	 * use yii\base\Event;
	 *
	 * Event::on(
	 *     Checkout::class,
	 *     Checkout::EVENT_DEFINE_PAYMENT_FORM_PARAMS,
	 *     function (DefinePaymentFormParamsEvent $event) {
	 *         if ($event->gateway instanceof \craft\commerce\stripe\gateways\PaymentIntents) {
	 *             $event->params = ArrayHelper::merge($event->params, [
	 *                 'elementOptions' => ['wallets' => ['link' => 'never']],
	 *             ]);
	 *         }
	 *     }
	 * );
	 * ```
	 *
	 * @since 1.4.2
	 */
	public const string EVENT_DEFINE_PAYMENT_FORM_PARAMS = 'definePaymentFormParams';

	/**
	 * @event DefineSavedPaymentSourcesEvent The event that is triggered before the checkout lists the saved payment methods for a gateway.
	 *
	 * ```php
	 * use fostercommerce\fostercheckout\events\DefineSavedPaymentSourcesEvent;
	 * use fostercommerce\fostercheckout\services\Checkout;
	 * use yii\base\Event;
	 *
	 * Event::on(
	 *     Checkout::class,
	 *     Checkout::EVENT_DEFINE_SAVED_PAYMENT_SOURCES,
	 *     function (DefineSavedPaymentSourcesEvent $event) {
	 *         $event->canSave = false;
	 *     }
	 * );
	 * ```
	 *
	 * @since 2.1.0
	 */
	public const string EVENT_DEFINE_SAVED_PAYMENT_SOURCES = 'defineSavedPaymentSources';

	/**
	 * @event DefineShippingAddressesEvent The event that is triggered when the checkout lists saved addresses for shipping.
	 *
	 * Remove an address the order can't ship to. The billing list keeps it.
	 *
	 * ```php
	 * use craft\elements\Address;
	 * use fostercommerce\fostercheckout\events\DefineShippingAddressesEvent;
	 * use fostercommerce\fostercheckout\services\Checkout;
	 * use yii\base\Event;
	 *
	 * Event::on(
	 *     Checkout::class,
	 *     Checkout::EVENT_DEFINE_SHIPPING_ADDRESSES,
	 *     function (DefineShippingAddressesEvent $event) {
	 *         $event->addresses = array_filter(
	 *             $event->addresses,
	 *             fn (Address $address): bool => $address->countryCode === 'US',
	 *         );
	 *     }
	 * );
	 * ```
	 *
	 * @since 2.1.0
	 */
	public const string EVENT_DEFINE_SHIPPING_ADDRESSES = 'defineShippingAddresses';

	/**
	 * @event DefineLineItemQtyEditableEvent The event that is triggered for each line item the cart page lists.
	 *
	 * ```php
	 * use craft\commerce\enums\LineItemType;
	 * use fostercommerce\fostercheckout\events\DefineLineItemQtyEditableEvent;
	 * use fostercommerce\fostercheckout\services\Checkout;
	 * use verbb\events\elements\Ticket;
	 * use yii\base\Event;
	 *
	 * Event::on(
	 *     Checkout::class,
	 *     Checkout::EVENT_DEFINE_LINE_ITEM_QTY_EDITABLE,
	 *     function (DefineLineItemQtyEditableEvent $event) {
	 *         if ($event->lineItem->type !== LineItemType::Custom && $event->lineItem->getPurchasable() instanceof Ticket) {
	 *             $event->isQtyEditable = false;
	 *         }
	 *     }
	 * );
	 * ```
	 *
	 * @since 2.1.0
	 */
	public const string EVENT_DEFINE_LINE_ITEM_QTY_EDITABLE = 'defineLineItemQtyEditable';

	/**
	 * @event NewsletterSubscribeEvent The event that is triggered when a customer submits their email with the newsletter checkbox ticked.
	 *
	 * A site that runs its newsletter on a service other than Klaviyo or Mailchimp subscribes the customer here.
	 *
	 * ```php
	 * use fostercommerce\fostercheckout\events\NewsletterSubscribeEvent;
	 * use fostercommerce\fostercheckout\services\Checkout;
	 * use yii\base\Event;
	 *
	 * Event::on(
	 *     Checkout::class,
	 *     Checkout::EVENT_NEWSLETTER_SUBSCRIBE,
	 *     function (NewsletterSubscribeEvent $event) {
	 *         MyNewsletter::subscribe($event->listId, $event->email);
	 *         $event->handled = true;
	 *     }
	 * );
	 * ```
	 *
	 * @since 2.0.0
	 */
	public const string EVENT_NEWSLETTER_SUBSCRIBE = 'newsletterSubscribe';

	// Minutes after a checkout's last payment request before another checkout can take its hold
	// Net Terms is optional, so its CreditOrders constant can't be read here
	private const string NET_TERMS_REVERSAL_CODE = 'net-terms-reversal';

	private const int VOUCHER_HOLD_IDLE_MINUTES = 15;

	/**
	 * IDs of the orders completion was attempted on in this request, shared across the Twig variable's instances.
	 *
	 * @var list<int|null>
	 */
	private static array $completionAttempts = [];

	/**
	 * @var array<string, array<int, string>>|null
	 */
	private ?array $addressRequiredFields = null;

	/**
	 * @var array<string, array<int, string>>|null
	 */
	private ?array $addressUsedFields = null;

	/**
	 * @var ?array<string, string>
	 */
	private ?array $addressPostalCodeInputModes = null;

	/**
	 * @var array<int, array<int, Address>>
	 */
	private array $customerAddresses = [];

	/**
	 * @var array<string, bool>
	 */
	private array $addressAccess = [];

	/**
	 * @internal
	 * @since 2.1.0
	 */
	public function getPaymentRequests(): PaymentRequests
	{
		/** @var FosterCheckout $plugin */
		$plugin = FosterCheckout::getInstance();

		return $plugin->getPaymentRequests();
	}

	/**
	 * @internal
	 * @since 2.1.0
	 */
	public function getPartialPayments(): PartialPayments
	{
		/** @var FosterCheckout $plugin */
		$plugin = FosterCheckout::getInstance();

		return $plugin->getPartialPayments();
	}

	/**
	 * @return array<array-key, Gateway>
	 * @internal
	 * @since 2.1.0
	 */
	public function paymentGateways(Order $order): array
	{
		/** @var \Illuminate\Support\Collection<array-key, Gateway> $gateways */
		$gateways = $order->getAvailableGateways();

		return $gateways
			->reject(fn (Gateway $gateway): bool => $this->getPartialPayments()->configured($gateway))
			->all();
	}

	/**
	 * The contact shown at checkout.
	 *
	 * @since 1.1.0
	 */
	public function contact(Order $order): string
	{
		if (! $this->hasEventHandlers(self::EVENT_DEFINE_CONTACT)) {
			return (string) $order->email;
		}

		$defineContactEvent = new DefineCheckoutContactEvent([
			'order' => $order,
		]);

		$this->trigger(self::EVENT_DEFINE_CONTACT, $defineContactEvent);

		return $defineContactEvent->value ?? (string) $order->email;
	}

	/**
	 * Why the order cannot be paid at checkout, or null when it can. Shown in place of the payment form,
	 * and re-read on every single-page save so a reason the customer can fix clears as they fix it.
	 *
	 * @since 1.4.1
	 */
	public function paymentBlock(Order $order): ?string
	{
		if (! $this->hasEventHandlers(self::EVENT_DEFINE_PAYMENT_BLOCK)) {
			return null;
		}

		$definePaymentBlockEvent = new DefinePaymentBlockEvent([
			'order' => $order,
		]);

		$this->trigger(self::EVENT_DEFINE_PAYMENT_BLOCK, $definePaymentBlockEvent);

		return $definePaymentBlockEvent->reason;
	}

	/**
	 * Whether the cart page lets the customer change the line item's quantity.
	 *
	 * @since 2.1.0
	 */
	public function isLineItemQtyEditable(LineItem $lineItem): bool
	{
		if (! $this->hasEventHandlers(self::EVENT_DEFINE_LINE_ITEM_QTY_EDITABLE)) {
			return true;
		}

		$defineLineItemQtyEditableEvent = new DefineLineItemQtyEditableEvent([
			'lineItem' => $lineItem,
		]);

		$this->trigger(self::EVENT_DEFINE_LINE_ITEM_QTY_EDITABLE, $defineLineItemQtyEditableEvent);

		return $defineLineItemQtyEditableEvent->isQtyEditable;
	}

	/**
	 * The line shown under a shipping method, from its note under Notes & Links and any handler, or null.
	 *
	 * @since 2.1.0
	 */
	public function shippingMethodNote(Order $order, ShippingMethodOption $shippingMethodOption): ?string
	{
		$note = $this->note("shippingMethods.{$shippingMethodOption->getHandle()}", [
			'cart' => $order,
			'shippingMethod' => $shippingMethodOption,
		]);
		$note = $note !== null ? trim(strip_tags($note)) : '';
		$note = $note !== '' ? $note : null;

		if (! $this->hasEventHandlers(self::EVENT_DEFINE_SHIPPING_METHOD_NOTE)) {
			return $note;
		}

		$defineShippingMethodNoteEvent = new DefineShippingMethodNoteEvent([
			'order' => $order,
			'shippingMethodOption' => $shippingMethodOption,
			'note' => $note,
		]);

		$this->trigger(self::EVENT_DEFINE_SHIPPING_METHOD_NOTE, $defineShippingMethodNoteEvent);

		return $defineShippingMethodNoteEvent->note;
	}

	/**
	 * The parameters a gateway's payment form is rendered with, after any handler has changed them.
	 *
	 * @param array<string, mixed> $params
	 * @return array<string, mixed>
	 * @since 1.4.2
	 */
	public function paymentFormParams(Order $order, GatewayInterface $gateway, array $params): array
	{
		if (! $this->hasEventHandlers(self::EVENT_DEFINE_PAYMENT_FORM_PARAMS)) {
			return $params;
		}

		$definePaymentFormParamsEvent = new DefinePaymentFormParamsEvent([
			'order' => $order,
			'gateway' => $gateway,
			'params' => $params,
		]);

		$this->trigger(self::EVENT_DEFINE_PAYMENT_FORM_PARAMS, $definePaymentFormParamsEvent);

		return $definePaymentFormParamsEvent->params;
	}

	/**
	 * The order customer's saved payment methods for the gateway and the save checkbox flag, after any handler has run.
	 * Does not check the signed-in user or `enableSavedPaymentSources`.
	 *
	 * @param array<int, PaymentSource>|null $paymentSources the list handlers start from, in place of the customer's
	 * @since 2.1.0
	 */
	public function savedPaymentSources(Order $order, GatewayInterface $gateway, ?array $paymentSources = null): DefineSavedPaymentSourcesEvent
	{
		/** @var Commerce $commerce */
		$commerce = Commerce::getInstance();

		$defineSavedPaymentSourcesEvent = new DefineSavedPaymentSourcesEvent([
			'order' => $order,
			'gateway' => $gateway,
			'paymentSources' => $paymentSources ?? $commerce->getPaymentSources()->getAllPaymentSourcesByCustomerId($order->getCustomerId(), (int) $gateway->id)->all(),
		]);

		$this->trigger(self::EVENT_DEFINE_SAVED_PAYMENT_SOURCES, $defineSavedPaymentSourcesEvent);

		return $defineSavedPaymentSourcesEvent;
	}

	/**
	 * The gateway's Mollie payment methods for the order, before any payment form params handler has run.
	 *
	 * @return list<MolliePaymentMethod>
	 * @since 2.1.0
	 */
	public function molliePaymentMethods(Order $order, GatewayInterface $gateway): array
	{
		/** @var FosterCheckout $plugin */
		$plugin = FosterCheckout::getInstance();

		return $plugin->getMolliePaymentMethods()->forOrder($order, $gateway);
	}

	/**
	 * Whether the signed-in user may change the customer's saved addresses.
	 *
	 * @since 1.1.0
	 */
	public function canSaveAddresses(Order $order): bool
	{
		return $this->addressAccess($order, 'save');
	}

	/**
	 * Whether the signed-in user may ship to the customer's saved addresses.
	 *
	 * @since 1.1.0
	 */
	public function canViewAddresses(Order $order): bool
	{
		return $this->addressAccess($order, 'view');
	}

	/**
	 * The saved addresses the checkout lists for the customer, most recently updated first.
	 *
	 * Cut to `savedAddressLimit`, since a customer who has ordered for years can hold hundreds.
	 * The primary address is listed first whatever its age, since ordering by recency alone drops it.
	 * The addresses the order already uses follow, even past the limit.
	 *
	 * @return array<int, Address>
	 * @since 2.0.0
	 */
	public function customerAddresses(Order $order): array
	{
		$customer = $order->getCustomer();

		if (! $customer instanceof User || ! $this->canViewAddresses($order)) {
			return [];
		}

		// The billing and payment steps ask for the same list
		$customerId = (int) $customer->id;

		if (isset($this->customerAddresses[$customerId])) {
			return $this->withOrderAddresses($order, $customer, $this->customerAddresses[$customerId]);
		}

		$limit = $this->settings()->savedAddressLimit;

		/** @var array<int, Address> $addresses */
		$addresses = Address::find()
			->owner($customer)
			->fieldId(null)
			->orderBy([
				'dateUpdated' => SORT_DESC,
			])
			->limit($limit > 0 ? $limit : null)
			->all();

		$primaryAddress = $this->primaryAddress($customer);

		if ($primaryAddress instanceof Address) {
			$addresses = array_values(array_filter(
				$addresses,
				static fn (Address $address): bool => $address->id !== $primaryAddress->id
			));

			if ($limit > 0) {
				$addresses = array_slice($addresses, 0, $limit - 1);
			}

			$addresses = [$primaryAddress, ...$addresses];
		}

		$this->customerAddresses[$customerId] = $addresses;

		return $this->withOrderAddresses($order, $customer, $addresses);
	}

	/**
	 * The order customer's saved addresses that the shipping step lists, after any handler has run.
	 *
	 * @return array<int, Address>
	 * @since 2.1.0
	 */
	public function shippingAddresses(Order $order): array
	{
		$defineShippingAddressesEvent = new DefineShippingAddressesEvent([
			'order' => $order,
			'addresses' => $this->customerAddresses($order),
		]);

		$this->trigger(self::EVENT_DEFINE_SHIPPING_ADDRESSES, $defineShippingAddressesEvent);

		return array_values($defineShippingAddressesEvent->addresses);
	}

	/**
	 * The address attributes the checkout requires on this address, limited to those its form renders.
	 *
	 * @return list<string>
	 * @internal
	 */
	public function requiredAddressAttributes(Address $address, bool $isBilling): array
	{
		$settings = $this->settings();
		$hiddenAttributes = $isBilling
			? [...$settings->hiddenAddressFields, ...$settings->hiddenBillingAddressFields]
			: $settings->hiddenAddressFields;
		$requiredAttributes = $isBilling ? $settings->requiredBillingAddressFields : $settings->requiredAddressFields;

		// Match what the address form renders, since a rule on anything else can never be met
		$renderedAttributes = array_map(
			static fn (BaseField $layoutField): string => $layoutField->attribute(),
			$address->getFieldLayout()?->getVisibleElementsByType(BaseField::class, $address) ?? []
		);

		return array_values(array_diff(array_intersect($requiredAttributes, $renderedAttributes), $hiddenAttributes));
	}

	/**
	 * The saved addresses missing a field the checkout requires, so the checkout can ask for it before using one.
	 * A store can require a field after customers saved their addresses.
	 *
	 * @param array<int, Address> $addresses
	 * @return list<int>
	 * @since 2.1.0
	 */
	public function incompleteAddressIds(array $addresses, bool $forBilling = false): array
	{
		$incompleteAddressIds = [];

		foreach ($addresses as $address) {
			if ($this->isMissingRequiredField($address, $forBilling)) {
				$incompleteAddressIds[] = (int) $address->id;
			}
		}

		return $incompleteAddressIds;
	}

	/**
	 * The list or audience the newsletter checkbox subscribes customers to, which is set as an env var
	 * name more often than as the ID itself.
	 *
	 * @since 2.0.0
	 */
	public function newsletterListId(): ?string
	{
		$listId = trim((string) App::parseEnv($this->settings()->options->newsletterListId));

		return $listId === '' ? null : $listId;
	}

	/**
	 * Whether the checkout shows the newsletter checkbox for this order.
	 *
	 * @since 2.0.0
	 */
	public function offersNewsletter(Order $order): bool
	{
		if (! $this->settings()->options->enableNewsletter) {
			return false;
		}

		if (trim(strip_tags((string) $this->subscribeText())) === '') {
			return false;
		}

		// Require a list only for Klaviyo Connect, since an event handler can choose its own
		$hasSubscriber = $this->hasEventHandlers(self::EVENT_NEWSLETTER_SUBSCRIBE)
			|| ($this->klaviyoConnect() instanceof KlaviyoConnect && $this->newsletterListId() !== null);

		if (! $hasSubscriber) {
			return false;
		}

		// Leave out an order placed for another customer's account
		$user = Craft::$app->getUser()->getIdentity();

		return ! $user instanceof User || $user->email === $order->email;
	}

	/**
	 * Subscribe the customer to the newsletter, through an event handler or Klaviyo Connect.
	 *
	 * @since 2.0.0
	 */
	public function subscribeToNewsletter(Order $order, string $email): void
	{
		$newsletterSubscribeEvent = new NewsletterSubscribeEvent([
			'order' => $order,
			'email' => $email,
			'listId' => $this->newsletterListId(),
		]);
		$this->trigger(self::EVENT_NEWSLETTER_SUBSCRIBE, $newsletterSubscribeEvent);

		if ($newsletterSubscribeEvent->handled || $newsletterSubscribeEvent->listId === null) {
			return;
		}

		$klaviyoConnect = $this->klaviyoConnect();

		if (! $klaviyoConnect instanceof KlaviyoConnect) {
			return;
		}

		try {
			// Call the API directly, since addToLists() needs an existing Klaviyo profile
			$klaviyoConnect->api->subscribeProfileToList($newsletterSubscribeEvent->listId, [
				'email' => $email,
			]);
		} catch (ApiException|GuzzleException $klaviyoException) {
			// Log rather than throw, since the single-page checkout retries a failed sign-up on every save
			Craft::error("Unable to subscribe {$email} to Klaviyo list {$newsletterSubscribeEvent->listId}: {$klaviyoException->getMessage()}", __METHOD__);
		}
	}

	/**
	 * Record the order's confirmation view, returning false when the order already has one.
	 *
	 * @throws DbException
	 * @internal
	 * @since 2.1.0
	 */
	public function claimConfirmationView(Order $order): bool
	{
		return Db::upsert(Table::CONFIRMATION_VIEWS, [
			'orderId' => $order->id,
		], false) === 1;
	}

	/**
	 * Whether the stepped checkout skips its email step, since a signed-in customer has an email already.
	 *
	 * @since 2.0.0
	 */
	public function skipsEmailStep(Order $order): bool
	{
		return Craft::$app->getUser()->getIdentity() instanceof User && ! $this->offersNewsletter($order);
	}

	public function addressFormatter(): CheckoutAddressFormatter
	{
		return new CheckoutAddressFormatter();
	}

	/**
	 * Required address fields for every country the store sells to, keyed by country code.
	 *
	 * @return array<string, array<int, string>>
	 */
	public function addressRequiredFields(): array
	{
		if ($this->addressRequiredFields !== null) {
			return $this->addressRequiredFields;
		}

		$addressFormatRepository = Craft::$app->getAddresses()->getAddressFormatRepository();
		$requiredFields = [];

		foreach (array_keys($this->storeCountries()) as $countryCode) {
			// AddressField is a class of string constants, so these are the property names themselves.
			/** @var array<int, string> $countryRequiredFields */
			$countryRequiredFields = $addressFormatRepository->get($countryCode)->getRequiredFields();
			$requiredFields[$countryCode] = $countryRequiredFields;
		}

		return $this->addressRequiredFields = $requiredFields;
	}

	/**
	 * Address fields each country's format actually uses, keyed by country code.
	 *
	 * Read through the Addresses service rather than the format repository, so `EVENT_DEFINE_USED_FIELDS`
	 * applies, and this plugin adds the administrative area for GB through it.
	 *
	 * @return array<string, array<int, string>>
	 */
	public function addressUsedFields(): array
	{
		if ($this->addressUsedFields !== null) {
			return $this->addressUsedFields;
		}

		$addressesService = Craft::$app->getAddresses();
		$usedFields = [];

		foreach (array_keys($this->storeCountries()) as $countryCode) {
			$usedFields[$countryCode] = array_values($addressesService->getUsedFields($countryCode));
		}

		return $this->addressUsedFields = $usedFields;
	}

	/**
	 * The `inputmode` a country's postal code field takes, keyed by country code.
	 *
	 * Use `text` where a country's postal codes include letters, since a number pad has none.
	 * A number pad has no hyphen either, so a US ZIP+4 needs autofill, address lookup or verification.
	 *
	 * @return array<string, string>
	 * @since 2.0.0
	 */
	public function addressPostalCodeInputModes(): array
	{
		if ($this->addressPostalCodeInputModes !== null) {
			return $this->addressPostalCodeInputModes;
		}

		$addressFormatRepository = Craft::$app->getAddresses()->getAddressFormatRepository();
		$inputModes = [];

		foreach (array_keys($this->storeCountries()) as $countryCode) {
			$postalCodePattern = $addressFormatRepository->get($countryCode)->getPostalCodePattern();
			$inputModes[$countryCode] = $this->postalCodeAcceptsDigitsOnly($postalCodePattern) ? 'numeric' : 'text';
		}

		return $this->addressPostalCodeInputModes = $inputModes;
	}

	/**
	 * @return array<string, string>
	 * @throws InvalidConfigException when the store has no countries selected
	 */
	public function storeCountries(): array
	{
		/** @var Commerce $commerce */
		$commerce = Commerce::getInstance();
		$store = $commerce->getStores()->getCurrentStore();
		$countries = $store->getSettings()->getCountriesList();

		// Fail here rather than in the address form, which would render an empty country select
		if ($countries === []) {
			throw new InvalidConfigException(
				"The {$store->getName()} store has no countries selected, so checkout cannot build an address form. "
				. 'Choose them under Commerce, Store Management, General.'
			);
		}

		return $countries;
	}

	/**
	 * Copy the pickup location or a saved address the cart update named onto the order.
	 *
	 * Needed for an order filed under someone other than the signed-in user, since a posted address
	 * id is only resolved against the signed-in user's own book.
	 */
	public function applyCustomerAddresses(Order $order, WebRequest $request): void
	{
		$pickupChosen = $this->applyCustomerPickup($order, $request);
		$customerId = $order->getCustomer()?->id;

		// Leave both addresses alone when billing drives shipping, since that path resolves elsewhere
		if ($request->getBodyParam('shippingAddressSameAsBilling') || $customerId === null || ! $this->canViewAddresses($order)) {
			return;
		}

		if (! $pickupChosen) {
			$shippingAddress = $this->customerAddress($customerId, $request->getBodyParam('shippingAddressId'), $order->sourceShippingAddressId);

			if ($shippingAddress instanceof Address) {
				$order->sourceShippingAddressId = $shippingAddress->id;
				$this->bookAddressOntoOrder($order, $shippingAddress, 'shippingAddress');
			}
		}

		// A pickup order is billed to the customer, never to the store location
		if ($request->getBodyParam('billingAddressSameAsShipping') && ! $pickupChosen) {
			$this->mirrorShippingToBilling($order);

			return;
		}

		$billingAddress = $this->customerAddress($customerId, $request->getBodyParam('billingAddressId'), $order->sourceBillingAddressId);

		if ($billingAddress instanceof Address) {
			$order->sourceBillingAddressId = $billingAddress->id;
			$this->bookAddressOntoOrder($order, $billingAddress, 'billingAddress');
		}
	}

	/**
	 * Whether the checkout lists pickup at the order's store location. Off while the location is
	 * blank, since one always exists.
	 */
	public function customerPickupAvailable(Order $order): bool
	{
		if (! $this->settings()->enableCustomerPickup) {
			return false;
		}

		return trim((string) $this->pickupLocation($order)?->addressLine1) !== '';
	}

	public function customerPickupLabel(): string
	{
		$label = trim((string) $this->settings()->customerPickupLabel);

		return $label !== '' ? Craft::t('site', $label) : Craft::t('foster-checkout', 'address.customerPickup');
	}

	/**
	 * The store location, formatted the way a saved address is.
	 */
	public function customerPickupPreview(Order $order): string
	{
		return $this->addressPreview($this->pickupLocation($order));
	}

	/**
	 * Whether a cart has a payment recorded against it but is not a completed order.
	 *
	 * @internal
	 */
	public function isPaidButIncomplete(Order $order): bool
	{
		return ! $order->isCompleted
			&& $this->getPartialPayments()->authorizedAmount($order) === 0.0
			&& ! $this->getPartialPayments()->awaitingBalance($order)
			&& ($order->getTotalPaid() > 0 || $order->getTotalAuthorized() > 0);
	}

	/**
	 * Complete a cart that is paid but incomplete, returning whether it is now a completed order.
	 *
	 * @internal
	 */
	public function completePaidCart(Order $order): bool
	{
		// Attempt each order once per request, since a refused form post renders a page that asks again
		if (! in_array($order->id, self::$completionAttempts, true)) {
			self::$completionAttempts[] = $order->id;
			$this->attemptCompletion($order);
		}

		// Read the database, since Commerce marks the order completed in memory before the steps that can fail
		return Order::find()->id($order->id)->isCompleted(true)->exists();
	}

	/**
	 * Release gift voucher holds left by earlier payment attempts on the order, and holds other checkouts left idle on
	 * its codes or on the code being applied.
	 *
	 * @internal
	 * @since 2.1.0
	 */
	public function releaseStaleVoucherHolds(Order $order, ?string $codeKeyBeingApplied = null): void
	{
		// Skip Gift Voucher before 4.0.20, which has no holds
		if (! class_exists(Reservation::class)) {
			return;
		}

		/** @var GiftVoucher $giftVoucher */
		$giftVoucher = GiftVoucher::$plugin;
		$codeKeys = $giftVoucher->getCodeStorage()->getCodeKeys($order);

		if ($codeKeyBeingApplied !== null) {
			$codeKeys[] = $codeKeyBeingApplied;
		}

		$idleSince = $this->voucherHoldIdleSince();

		/** @var list<array{id: int|string, orderId: int|string|null}> $holds */
		$holds = Reservation::find()
			->select(['id', 'orderId'])
			->where([
				'status' => Reservations::STATUS_HELD,
			])
			->andWhere([
				'or',
				// Keep the order's recent hold without a transaction hash, since its gateway request is unanswered
				[
					'and',
					[
						'orderNumber' => $order->number,
					],
					[
						'or',
						['not', [
							'transactionHash' => null,
						]],
						['<', 'dateUpdated', $idleSince],
					],
				],
				[
					'and',
					[
						'codeId' => $this->voucherCodeIds($codeKeys),
					],
					['<', 'dateUpdated', $idleSince],
				],
			])
			->asArray()
			->all();

		foreach ($holds as $hold) {
			// Keep the hold of an order that is complete or being paid, so the voucher value is not spent twice
			if ($this->needsVoucherHold((int) $hold['orderId'])) {
				continue;
			}

			$giftVoucher->getReservations()->releaseReservation((int) $hold['id'], 'Released by Foster Checkout for a voucher change or payment on order ' . $order->number . '.');
		}
	}

	/**
	 * Minutes until the code has value for the order again, once other checkouts' recent holds on it go idle. Null when
	 * waiting would not make the code usable.
	 *
	 * @internal
	 * @since 2.1.0
	 */
	public function voucherHoldMinutesLeft(Order $order, string $codeKey): ?int
	{
		if (! class_exists(Reservation::class)) {
			return null;
		}

		/** @var GiftVoucher $giftVoucher */
		$giftVoucher = GiftVoucher::$plugin;
		$code = Code::findOne([
			'codeKey' => $codeKey,
		]);

		// Wait only on a code refused for its held balance, rather than one that is invalid or expired
		if (
			! $code instanceof Code
			|| ($code->expiryDate instanceof DateTime && $code->expiryDate->format('Ymd') < (new DateTime())->format('Ymd'))
			|| $giftVoucher->getReservations()->getAvailableAmount($code, $order) > 0
		) {
			return null;
		}

		/** @var list<array{orderId: int|string|null, dateUpdated: string}> $recentHolds */
		$recentHolds = Reservation::find()
			->select(['orderId', 'dateUpdated'])
			->where([
				'status' => Reservations::STATUS_HELD,
				'codeId' => $code->id,
			])
			->andWhere(['not', [
				'orderNumber' => $order->number,
			]])
			->andWhere(['>=', 'dateUpdated', $this->voucherHoldIdleSince()])
			->asArray()
			->all();

		$releasableUpdates = [];

		foreach ($recentHolds as $recentHold) {
			if (! $this->needsVoucherHold((int) $recentHold['orderId'])) {
				$releasableUpdates[] = $recentHold['dateUpdated'];
			}
		}

		if ($releasableUpdates === []) {
			return null;
		}

		/** @var DateTime $idleAt */
		$idleAt = DateTimeHelper::toDateTime(max($releasableUpdates));
		$idleAt->modify('+' . self::VOUCHER_HOLD_IDLE_MINUTES . ' minutes');

		return max(1, (int) ceil(($idleAt->getTimestamp() - time()) / 60));
	}

	/**
	 * Whether the order ships to the store location, since no pickup flag is stored on the order.
	 */
	public function isCustomerPickup(Order $order): bool
	{
		if (! $this->customerPickupAvailable($order)) {
			return false;
		}

		$shippingAddress = $order->getShippingAddress();
		$location = $this->pickupLocation($order);

		if (! $shippingAddress instanceof Address || ! $location instanceof Address) {
			return false;
		}

		foreach (['countryCode', 'postalCode', 'addressLine1'] as $attribute) {
			if ($this->comparableAddressPart($shippingAddress->{$attribute}) !== $this->comparableAddressPart($location->{$attribute})) {
				return false;
			}
		}

		return true;
	}

	public function content(): Content
	{
		/** @var FosterCheckout $plugin */
		$plugin = FosterCheckout::getInstance();

		return $plugin->getContent();
	}

	public function settings(): Settings
	{
		/** @var FosterCheckout $plugin */
		$plugin = FosterCheckout::getInstance();

		/** @var Settings $settings */
		$settings = $plugin->getSettings();

		return $settings;
	}

	/**
	 * The site template places the tag itself, so the URL is published rather than registered.
	 */
	public function jsBundle(): string
	{
		/** @var string $bundleUrl */
		$bundleUrl = Craft::$app->assetManager->getPublishedUrl(
			'@fostercheckout/web/assets/checkout/dist/js',
			true,
			'alpine.js'
		);

		return $bundleUrl;
	}

	public function tailwindBundle(): string
	{
		/** @var string $bundleUrl */
		$bundleUrl = Craft::$app->assetManager->getPublishedUrl(
			'@fostercheckout/web/assets/checkout/vendor',
			true,
			'tailwind-3.4.17.js'
		);

		return $bundleUrl;
	}

	/**
	 * @return ?LinksTable
	 */
	public function links(string $field): ?array
	{
		$links = $this->content()->get("links.{$field}");

		if (! is_array($links)) {
			return null;
		}

		// A row missing either column would render a link with no destination or no label
		$complete = array_filter(
			$links,
			static fn ($link): bool => is_array($link) && ($link['text'] ?? '') !== '' && ($link['url'] ?? '') !== ''
		);

		/** @var LinksTable $completeLinks */
		$completeLinks = array_values($complete);

		return $completeLinks;
	}

	/**
	 * Stored copy is rendered as a Twig template, so a note can reference the cart or order.
	 *
	 * @param array<non-empty-string, mixed> $context additional context to pass to the twig template
	 */
	public function note(string $field, array $context = []): ?string
	{
		$note = $this->content()->get("notes.{$field}");

		if (! is_string($note)) {
			return null;
		}

		return Craft::$app->getView()->renderString($note, $context);
	}

	/**
	 * Gets the line items image fields based on the products settings, variant first
	 *
	 * @return list<array{handle: string, level: string}>
	 */
	public function lineItemImageFields(string $productType): array
	{
		$products = $this->settings()->products;
		$productConfig = $products[$productType] ?? null;

		$fields = [];

		if ($productConfig?->variantImageHandle !== null) {
			$fields[] = [
				'handle' => $productConfig->variantImageHandle,
				'level' => 'variant',
			];
		}

		if ($productConfig?->productImageHandle !== null) {
			$fields[] = [
				'handle' => $productConfig->productImageHandle,
				'level' => 'product',
			];
		}

		return $fields;
	}

	/**
	 * Gets a line items image asset based on the config settings for the product type
	 *
	 * @throws InvalidConfigException
	 */
	public function lineItemImage(LineItem $lineItem): ?Asset
	{
		// A custom line item has no purchasable, and reading it throws
		if ($lineItem->purchasableId === null) {
			return null;
		}

		/** @var ?Variant $variant */
		$variant = $lineItem->getPurchasable();
		if (! $variant instanceof Variant) {
			return null;
		}

		/** @var Product $product */
		$product = $variant->getOwner();

		/** @var string $productTypeHandle */
		$productTypeHandle = $product->type->handle;

		// Use the product image when the variant field holds no asset
		foreach ($this->lineItemImageFields($productTypeHandle) as $fieldInfo) {
			/** @var AssetQuery<array-key, Asset> $query */
			$query = $fieldInfo['level'] === 'variant' ? $variant->{$fieldInfo['handle']} : $product->{$fieldInfo['handle']};

			/** @var ?Asset $image */
			$image = $query->one();

			if ($image !== null) {
				return $image;
			}
		}

		return null;
	}

	/**
	 * @return array<array-key, array{name: string, value: string}>
	 */
	public function getLineItemOptions(LineItem $lineItem): array
	{
		$lineItems = $this->settings()->lineItems;

		if (! $lineItems->enableLineItemOptions) {
			return [];
		}

		$hiddenPrefix = $lineItems->hiddenLineItemOptionPrefix;
		$maxLength = $lineItems->lineItemOptionValueMaxLength;
		$displayed = [];

		foreach ($lineItem->options as $optionName => $optionValue) {
			$optionName = (string) $optionName;

			if ($hiddenPrefix !== '' && str_starts_with($optionName, $hiddenPrefix)) {
				continue;
			}

			$rewritten = $this->rewriteOption(
				$optionName,
				is_scalar($optionValue) ? (string) $optionValue : '',
				$this->settings()->lineItemOptionRules
			);

			if ($maxLength !== null && $maxLength > 0) {
				$rewritten['value'] = StringHelper::safeTruncate($rewritten['value'], $maxLength, '…');
			}

			$displayed[] = $rewritten;
		}

		return $displayed;
	}

	public function getDeliveryDate(Order $order): false|DeliveryDate
	{
		$deliveryDateConfig = $this->settings()->options->deliveryDate;

		$context = [
			'order' => $order,
		];

		$display = $deliveryDateConfig->display->getValue($context);
		if (! is_bool($display)) {
			$display = filter_var($display, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);
		}

		if ($display === false) {
			return false;
		}

		$estimate = $deliveryDateConfig->estimate->getValue($context);
		if (is_string($estimate) || is_int($estimate)) {
			$intValue = filter_var($estimate, FILTER_VALIDATE_INT);
			if ($intValue !== false) {
				$estimate = $order->dateOrdered instanceof DateTime ? (clone $order->dateOrdered)->modify("+{$intValue} days") : null;
			}
		}

		return new DeliveryDate([
			'label' => $this->contentOrConfig('deliveryDateLabel', $deliveryDateConfig->label, $context),
			'message' => $this->contentOrConfig('deliveryDateMessage', $deliveryDateConfig->message, $context),
			'estimate' => $estimate,
		]);
	}

	public function getManualGatewayConfig(string $gateway): ?PaymentGatewayConfig
	{
		return $this->settings()->paymentGateways[$gateway] ?? null;
	}

	/**
	 * @return array<int, RenderableField|RenderableUiElement>
	 */
	public function gatewayFields(string $gatewayHandle, ?Order $order = null): array
	{
		/** @var FosterCheckout $plugin */
		$plugin = FosterCheckout::getInstance();

		return $plugin->getCheckoutFieldLayouts()->getRenderableFields($gatewayHandle, $order);
	}

	/**
	 * @return array<int, RenderableField|RenderableUiElement>
	 */
	public function checkoutFields(string $position, ?Order $order = null): array
	{
		/** @var FosterCheckout $plugin */
		$plugin = FosterCheckout::getInstance();

		return $plugin->getCheckoutFieldLayouts()->getRenderableCheckoutFields($position, $order);
	}

	/**
	 * Labels of a position's required fields the order has no value for.
	 *
	 * @return list<string>
	 */
	public function missingRequiredFields(string $position, ?Order $order = null): array
	{
		$missing = [];

		foreach ($this->checkoutFields($position, $order) as $field) {
			if (! array_key_exists('required', $field)) {
				continue;
			}

			if ($field['required'] && ($field['value'] === '' || $field['value'] === [])) {
				$missing[] = $field['label'];
			}
		}

		return $missing;
	}

	/**
	 * The address form, in the order and widths the address field layout sets.
	 *
	 * @param string $context The form's input prefix, `billingAddress` for the order's billing address
	 * @return array<int, AddressFormElement>
	 */
	public function addressFields(?Address $address = null, bool $includeLabel = false, string $context = ''): array
	{
		/** @var FosterCheckout $plugin */
		$plugin = FosterCheckout::getInstance();
		$layout = Craft::$app->getAddresses()->getFieldLayout();

		// Without an address there is nothing to test a visibility condition against, so list them all
		$layoutElements = $address instanceof Address
			? $layout->getVisibleElementsByType(FieldLayoutElement::class, $address)
			: $layout->getAllElements();

		$elements = [];
		$settings = $this->settings();
		$isBilling = $context === 'billingAddress';
		$hiddenAttributes = $isBilling
			? [...$settings->hiddenAddressFields, ...$settings->hiddenBillingAddressFields]
			: $settings->hiddenAddressFields;
		$requiredAttributes = $isBilling ? $settings->requiredBillingAddressFields : $settings->requiredAddressFields;

		foreach ($this->addressLayoutFields($layoutElements) as $type => $layoutElement) {
			$configurable = $this->isConfigurableAddressField($type, $layoutElement);
			$attribute = $layoutElement->attribute();

			if ($configurable && in_array($attribute, $hiddenAttributes, true)) {
				continue;
			}

			// Skip the label on an order address, since its title is overwritten on save
			if ($type === 'label' && (! $includeLabel || ! $settings->showAddressLabelField)) {
				continue;
			}

			$field = $layoutElement instanceof CustomField
				? $plugin->getCheckoutFieldLayouts()->renderableField($layoutElement)
				: null;

			// A custom field whose type has no storefront input has nothing to show the customer
			if ($type === 'custom' && $field === null) {
				continue;
			}

			// Set tel from the named handle, since Craft has no phone field type
			if ($field !== null && $field['handle'] === $settings->addressPhoneFieldHandle) {
				$field['type'] = 'tel';
			}

			$elements[] = [
				'type' => $type,
				'required' => $layoutElement->required
					|| ($configurable && in_array($attribute, $requiredAttributes, true)),
				'width' => $layoutElement->width,
				'field' => $field,
			];
		}

		return $elements;
	}

	/**
	 * The cart's gateways, including one limited to orders totaling zero while the total is above zero.
	 *
	 * @return Collection<array-key, mixed>
	 * @internal
	 */
	public function singlePageGateways(Order $cart): Collection
	{
		/** @var Commerce $commerce */
		$commerce = Commerce::getInstance();

		return $commerce->getGateways()->getAllCustomerEnabledGateways()
			->filter(function (mixed $gateway) use ($cart): bool {
				if (! $gateway instanceof Gateway) {
					return false;
				}

				// Check a zero-only gateway's other rules, since a voucher can bring the total to zero without a reload
				if ($gateway instanceof Manual && $gateway->getOnlyAllowForZeroPriceOrders()) {
					$gateway = clone $gateway;
					$gateway->setOnlyAllowForZeroPriceOrders(false);
				}

				return ! $this->getPartialPayments()->configured($gateway) && $gateway->availableForUseWithOrder($cart);
			});
	}

	/**
	 * @param array<non-empty-string, mixed> $context additional context to pass to the twig template
	 */
	public function gatewayNote(string $gatewayHandle, array $context = []): ?string
	{
		return $this->contentOrConfig(
			"gateways.{$gatewayHandle}",
			$this->getManualGatewayConfig($gatewayHandle)?->note,
			$context
		);
	}

	public function gatewayLabel(?Gateway $gateway): string
	{
		if (! $gateway instanceof Gateway) {
			return '';
		}

		$label = $this->getManualGatewayConfig((string) $gateway->handle)?->label ?? '';

		return Craft::t('site', $label === '' ? (string) $gateway->name : $label);
	}

	public function subscribeText(): ?string
	{
		return $this->contentOrConfig('subscribe', $this->settings()->options->subscribe);
	}

	/**
	 * Copy shown under the create account checkbox, such as what an account gets the customer.
	 *
	 * @since 2.0.0
	 */
	public function createAccountText(): ?string
	{
		return $this->contentOrConfig('createAccount', null);
	}

	/**
	 * Copy for a shipping method panel with no shipping methods.
	 *
	 * @since 1.4.2
	 */
	public function noShippingMethodsText(Order $cart): string
	{
		return $this->contentOrConfig('noShippingMethods', null, [
			'cart' => $cart,
		]) ?? Craft::t('foster-checkout', 'shipping.noMethodAvailable') . '.';
	}

	/**
	 * @return CheckoutLiveState
	 */
	public function checkoutLiveState(Order $cart): array
	{
		$shippingMethods = $this->checkoutShippingMethods($cart);
		$handles = array_column($shippingMethods, 'handle');
		$cartHandle = $cart->shippingMethodHandle ?? '';
		$shippingMethodHandle = $cartHandle !== '' && in_array($cartHandle, $handles, true)
			? $cartHandle
			: ($handles[0] ?? '');
		$addressLines = $this->checkoutAddressLines($cart);

		return [
			'shippingMethods' => $shippingMethods,
			'shippingMethodHandle' => $shippingMethodHandle,
			'totals' => $this->checkoutTotals($cart),
			'lineItemTotals' => $this->checkoutLineItemTotals($cart),
			'addressLabels' => array_map(static fn (array $lines): string => implode(', ', array_filter($lines)), $addressLines),
			'addressLines' => $addressLines,
			'shippingPreview' => $this->addressPreview($cart->getShippingAddress(), $cart->sourceShippingAddressId),
			'customerPickup' => $this->isCustomerPickup($cart),
			'couponName' => $this->couponName($cart),
			'couponMessages' => $this->couponMessages($cart),
			'paymentBlock' => $this->paymentBlock($cart),
			'paymentNeedsRefresh' => $this->getPartialPayments()->paymentNeedsRefresh($cart),
			'partialPaymentsHtml' => Craft::$app->getView()->renderTemplate('foster-checkout/_components/app/partial-payments', [
				'cart' => $cart,
				'singlePage' => true,
			], \craft\web\View::TEMPLATE_MODE_CP),
			'molliePaymentMethods' => $this->molliePaymentMethodLists($cart),
		];
	}

	/**
	 * Address fields an admin may hide or require at the checkout, as control panel options.
	 *
	 * @return array<int, array{label: string, value: string}>
	 */
	public function configurableAddressFields(): array
	{
		$options = [];
		$layoutElements = Craft::$app->getAddresses()->getFieldLayout()->getAllElements();

		foreach ($this->addressLayoutFields($layoutElements) as $type => $layoutElement) {
			if (! $this->isConfigurableAddressField($type, $layoutElement)) {
				continue;
			}

			$options[] = [
				'label' => $this->addressFieldLabel($type, $layoutElement),
				'value' => $layoutElement->attribute(),
			];
		}

		return $options;
	}

	/**
	 * The line items total, with any discount belonging to a single item already taken off.
	 */
	public function itemsTotal(Order $order): string
	{
		$teller = $order->getTeller();
		$lineItemDiscount = '0';

		foreach ($order->getAdjustments() ?? [] as $adjustment) {
			if ($adjustment->type === 'discount' && $adjustment->lineItemId) {
				$lineItemDiscount = $teller->add($lineItemDiscount, $adjustment->amount);
			}
		}

		return Currency::formatAsCurrency(
			$teller->add($order->getItemSubtotal(), $lineItemDiscount),
			$order->currency
		);
	}

	/**
	 * What a line item would have cost at its original price, before any sale.
	 */
	public function lineItemOriginalTotal(LineItem $lineItem): string
	{
		/** @var Order $order a line item in a cart always belongs to one */
		$order = $lineItem->getOrder();

		return Currency::formatAsCurrency(
			$order->getTeller()->multiply($lineItem->price, (string) $lineItem->qty),
			$order->currency
		);
	}

	/**
	 * Order-level discounts applied before tax, with same-named discounts merged into one row.
	 *
	 * @return list<array{name: string, amountAsCurrency: string}>
	 * @since 2.1.0
	 */
	public function orderDiscounts(Order $order): array
	{
		return $this->adjustmentRows($order, $this->orderDiscountsByTaxPosition($order)['beforeTax']);
	}

	/**
	 * Order-level discounts applied after tax, with same-named discounts merged into one row.
	 *
	 * @return list<array{name: string, amountAsCurrency: string}>
	 * @since 2.1.0
	 */
	public function afterTaxDiscounts(Order $order): array
	{
		return $this->adjustmentRows($order, $this->orderDiscountsByTaxPosition($order)['afterTax']);
	}

	/**
	 * Adjustments of a type the summary has no row of its own for, such as a fee from another plugin.
	 *
	 * @return list<array{name: string, amountAsCurrency: string}>
	 * @since 2.1.0
	 */
	public function otherAdjustments(Order $order): array
	{
		return $this->adjustmentRows($order, array_filter(
			$order->getAdjustments() ?? [],
			static fn (OrderAdjustment $adjustment): bool => ! $adjustment->included
				&& ! in_array($adjustment->type, ['shipping', 'tax', 'discount', 'voucher'], true),
		));
	}

	public function receipt(Order $order): OrderReceipt
	{
		$teller = $order->getTeller();
		$receipt = new OrderReceipt([
			'customerTotal' => $teller->convertToMoney($order->getTotalPrice()),
			'paid' => $teller->convertToMoney($order->getTotalPaid()),
		]);
		$transactions = collect($order->getTransactions())
			->filter(static fn (Transaction $transaction): bool => $transaction->status === TransactionRecord::STATUS_SUCCESS)
			->sortBy('id');

		foreach ($transactions as $transaction) {
			if (! in_array($transaction->type, [TransactionRecord::TYPE_PURCHASE, TransactionRecord::TYPE_CAPTURE, TransactionRecord::TYPE_AUTHORIZE], true)) {
				continue;
			}

			$gateway = $transaction->getGateway();
			$authorized = $transaction->type === TransactionRecord::TYPE_AUTHORIZE;
			if ($authorized && ($transactions->contains(static fn (Transaction $child): bool => $child->parentId === $transaction->id && $child->type === TransactionRecord::TYPE_CAPTURE)
				|| (PartialPayments::isPartialTransaction($transaction) && $gateway instanceof NetTerms && $gateway->getPartialAuthorization($transaction)?->status !== EntryStatus::Authorized))) {
				continue;
			}

			$amount = $teller->convertToMoney($transaction->amount);
			$refunded = $teller->convertToMoney(0);
			foreach ($transactions as $refund) {
				if ($refund->type === TransactionRecord::TYPE_REFUND && $refund->parentId === $transaction->id) {
					$refunded = $refunded->add($teller->convertToMoney($refund->amount));
				}
			}

			$coverage = $amount->subtract($refunded);
			if (! $coverage->isPositive()) {
				continue;
			}

			$partial = PartialPayments::isPartialTransaction($transaction);
			$label = $this->gatewayLabel($gateway);
			if ($partial && $gateway instanceof Gateway) {
				$definition = new DefinePartialPaymentEvent([
					'order' => $order,
					'gateway' => $gateway,
				]);
				$this->trigger(self::EVENT_DEFINE_PARTIAL_PAYMENT, $definition);
				$label = $definition->summaryLabel ?? $label;
			}

			$response = is_string($transaction->response) ? Json::decodeIfJson($transaction->response) : $transaction->response;
			$response = is_array($response) ? $response : [];
			$cardBrand = ArrayHelper::getValue($response, 'payment_method.card.display_brand')
				?? ArrayHelper::getValue($response, 'payment_method.card.brand')
				?? ArrayHelper::getValue($response, 'transactionResponse.accountType');
			$cardLast4 = ArrayHelper::getValue($response, 'payment_method.card.last4')
				?? ArrayHelper::getValue($response, 'transactionResponse.accountNumber');

			$payment = new ReceiptPayment([
				'transactionId' => (int) $transaction->id,
				'label' => $label,
				'amount' => $amount,
				'refunded' => $refunded,
				'coverage' => $coverage,
				'date' => $transaction->dateCreated,
				'authorized' => $authorized,
				'partial' => $partial,
				'applied' => $partial && $gateway instanceof NetTerms,
				'cardBrand' => is_string($cardBrand) ? $cardBrand : null,
				'cardLast4' => is_string($cardLast4) ? substr($cardLast4, -4) : null,
			]);
			$receipt->payments[] = $payment;

			// Keep a completed order's open authorization in its balance, matching Commerce
			if ($partial && ! ($authorized && $order->isCompleted)) {
				$receipt->partialPayments[] = $payment;
				$receipt->customerTotal = $receipt->customerTotal->subtract($coverage);

				if (! $authorized) {
					$receipt->paid = $receipt->paid->subtract($coverage);
				}
			}
		}

		$receipt->payments = collect($receipt->payments)
			->sortBy(static fn (ReceiptPayment $payment): int => $payment->applied ? 0 : 1)
			->values()
			->all();

		$receipt->balance = $receipt->customerTotal->subtract($receipt->paid);

		// Leave out Net Terms reversals, which return no money and leave the order owing again
		$refunded = $transactions
			->filter(static fn (Transaction $transaction): bool => $transaction->type === TransactionRecord::TYPE_REFUND && $transaction->code !== self::NET_TERMS_REVERSAL_CODE)
			->reduce(static fn (Money $total, Transaction $refund): Money => $total->add($teller->convertToMoney($refund->amount)), $teller->convertToMoney(0));
		$receipt->refundedInFull = ! $receipt->paid->isPositive()
			&& $refunded->greaterThanOrEqual($teller->convertToMoney($order->getTotalPrice()));

		return $receipt;
	}

	/**
	 * Gift Voucher snapshots the code element, whose description is translated and so cannot be parsed.
	 */
	public function voucherCode(OrderAdjustment $adjustment): ?string
	{
		$codeKey = $adjustment->sourceSnapshot['codeKey'] ?? null;

		return is_string($codeKey) && $codeKey !== '' ? $codeKey : null;
	}

	public function voucherLabel(OrderAdjustment $adjustment): string
	{
		return $this->voucherCode($adjustment) ?? Craft::t(FosterCheckout::HANDLE, 'voucher.fallbackLabel');
	}

	/**
	 * Name of the discount that owns the cart's coupon code.
	 *
	 * @since 1.2.0
	 */
	public function couponName(Order $cart): ?string
	{
		$couponCode = $cart->couponCode;
		if ($couponCode === null || $couponCode === '') {
			return null;
		}

		/** @var Commerce $commerce */
		$commerce = Commerce::getInstance();
		$discount = $commerce->getDiscounts()->getDiscountByCode($couponCode, $cart->storeId);
		if ($discount !== null) {
			return $discount->name;
		}

		if (! Craft::$app->getPlugins()->isPluginEnabled('advanced-discounts')) {
			return null;
		}

		/** @var AdvancedDiscounts $advancedDiscounts */
		$advancedDiscounts = AdvancedDiscounts::getInstance();

		return $advancedDiscounts->getDiscounts()->getDiscountByCode($couponCode)?->name;
	}

	/**
	 * Advanced Discounts' messages for the cart, such as why its coupon did not apply.
	 *
	 * @return list<string>
	 * @since 1.2.0
	 */
	public function couponMessages(Order $cart): array
	{
		if (! Craft::$app->getPlugins()->isPluginEnabled('advanced-discounts')) {
			return [];
		}

		return (new AdvancedDiscountsVariable())->getMessages($cart);
	}

	/**
	 * The one-line preview of an address.
	 *
	 * Pass the cart's `sourceShippingAddressId` or `sourceBillingAddressId` alongside an order address, so
	 * that it can be named after the address it was copied from.
	 */
	public function addressPreview(?Address $address, ?int $sourceAddressId = null): string
	{
		if (! $address instanceof Address) {
			return '';
		}

		return implode(', ', array_filter($this->addressOptionLines($address, $sourceAddressId)));
	}

	/**
	 * Saved addresses as options for the address dropdowns. The last is marked so a divider separates them
	 * from the choices that follow.
	 *
	 * @param array<int, Address> $addresses
	 * @return list<array{value: string, label: string, heading: string, hint: string, isLastPinned: bool}>
	 * @since 2.0.0
	 */
	public function savedAddressOptions(array $addresses): array
	{
		$options = [];
		$lastKey = array_key_last($addresses);

		foreach ($addresses as $key => $address) {
			$options[] = [
				'value' => (string) $address->id,
				'label' => $this->addressPreview($address),
				...$this->addressOptionLines($address),
				'isLastPinned' => $key === $lastKey,
			];
		}

		return $options;
	}

	private function isMissingRequiredField(Address $address, bool $forBilling): bool
	{
		$layout = $address->getFieldLayout();

		foreach ($this->requiredAddressAttributes($address, $forBilling) as $attribute) {
			$field = $layout?->getFieldByHandle($attribute);
			$isEmpty = $field instanceof FieldInterface
				? $field->isValueEmpty($address->getFieldValue($attribute), $address)
				: trim((string) $address->{$attribute}) === '';

			if ($isEmpty) {
				return true;
			}
		}

		// Validate a copy in the scenario an order uses, for fields Craft itself requires by country
		$copy = clone $address;
		$copy->setScenario(Element::SCENARIO_LIVE);
		$copy->validate();

		return array_diff(array_keys($copy->getErrors()), $this->requiredAddressAttributes($address, false)) !== [];
	}

	/**
	 * Each Mollie gateway's methods for the cart, keyed by gateway ID, after any payment form params handler has run.
	 *
	 * @return array<int, list<MolliePaymentMethod>>
	 */
	private function molliePaymentMethodLists(Order $cart): array
	{
		$gateways = $cart->getAvailableGateways();
		$paymentMethodLists = [];

		foreach ($gateways as $gateway) {
			if (! $gateway instanceof Gateway) {
				continue;
			}

			// Match the class exactly, as the payment templates do
			$gatewayClass = $gateway::class;

			if ($gatewayClass !== MolliePaymentMethods::GATEWAY_CLASS) {
				continue;
			}

			// Skip the request on a zero total, since Mollie gateways are hidden then
			$params = $this->paymentFormParams($cart, $gateway, [
				'paymentMethods' => $cart->getTotal() > 0 ? $this->molliePaymentMethods($cart, $gateway) : [],
			]);

			/** @var array<array-key, MolliePaymentMethod> $paymentMethods */
			$paymentMethods = $params['paymentMethods'] ?? [];

			// Reindex a handler's filtered list, which would otherwise encode as a JSON object
			$paymentMethodLists[(int) $gateway->id] = array_values($paymentMethods);
		}

		return $paymentMethodLists;
	}

	private function attemptCompletion(Order $order): void
	{
		$mutex = Craft::$app->getMutex();
		$lockName = 'order:' . $order->number;

		// Share the lock name of Commerce's update-cart and pay actions, so neither saves the order meanwhile
		$ownsLock = ! $mutex->isAcquired($lockName);
		if ($ownsLock && ! $mutex->acquire($lockName, 5)) {
			return;
		}

		try {
			/** @var Order|null $freshOrder */
			$freshOrder = Order::find()->id($order->id)->one();

			if ($freshOrder !== null && ! $freshOrder->isCompleted) {
				$freshOrder->updateOrderPaidInformation();
			}
		} catch (Throwable $throwable) {
			// Log rather than rethrow, so the page shows the paid-but-incomplete notice
			Craft::error(sprintf('Could not complete paid order %s: %s', $order->number, $throwable->getMessage()), __METHOD__);
		} finally {
			if ($ownsLock) {
				$mutex->release($lockName);
			}
		}
	}

	/**
	 * Whether the order is complete, or has a payment that can still complete it without the customer.
	 */
	private function needsVoucherHold(int $orderId): bool
	{
		if (Order::find()->id($orderId)->isCompleted(true)->exists()) {
			return true;
		}

		/** @var Commerce $commerce */
		$commerce = Commerce::getInstance();

		foreach ($commerce->getTransactions()->getAllTopLevelTransactionsByOrderId($orderId) as $transaction) {
			// Leave out redirect, unlike Gift Voucher, since mounting the Stripe card form saves one and every abandoned checkout would keep its hold.
			// A 3DS check idle past the cutoff can lose its hold in exchange. VoucherHoldTest covers this.
			if (in_array($transaction->status, [TransactionRecord::STATUS_PENDING, TransactionRecord::STATUS_PROCESSING, TransactionRecord::STATUS_SUCCESS], true)) {
				return true;
			}
		}

		return false;
	}

	/**
	 * The time before which a hold counts as idle, in the UTC format hold dates are stored in.
	 */
	private function voucherHoldIdleSince(): string
	{
		/** @var string $idleSince */
		$idleSince = Db::prepareDateForDb(new DateTime('-' . self::VOUCHER_HOLD_IDLE_MINUTES . ' minutes'));

		return $idleSince;
	}

	/**
	 * @param list<string> $codeKeys
	 * @return Query<array-key, mixed>
	 */
	private function voucherCodeIds(array $codeKeys): Query
	{
		return (new Query())
			->select(['id'])
			->from(CodeRecord::tableName())
			->where([
				'codeKey' => $codeKeys,
			]);
	}

	/**
	 * A saved address of the customer, when the order's source id does not already match.
	 */
	private function customerAddress(int $customerId, mixed $postedId, ?int $sourceId): ?Address
	{
		if (! is_numeric($postedId) || (int) $postedId === $sourceId) {
			return null;
		}

		/** @var ?Address $address */
		$address = Address::find()
			->id((int) $postedId)
			->ownerId($customerId)
			->one();

		return $address;
	}

	/**
	 * Copy the order's shipping address over its billing address.
	 *
	 * Copy rather than share, since an address the order names twice is duplicated on every save.
	 */
	private function mirrorShippingToBilling(Order $order): void
	{
		if ($order->sourceBillingAddressId === $order->sourceShippingAddressId && $order->hasMatchingAddresses()) {
			return;
		}

		$shippingAddress = $order->getShippingAddress();

		$order->sourceBillingAddressId = $order->sourceShippingAddressId;
		$order->setBillingAddress(
			$shippingAddress instanceof Address ? $this->duplicateOntoOrder($shippingAddress, $order) : null
		);
	}

	/**
	 * Whether a postal code pattern accepts digits alone, with regex escapes removed first so the `d`
	 * of `\d` does not count as a letter. A numeric keypad has no letter, space or hyphen key.
	 */
	private function postalCodeAcceptsDigitsOnly(?string $postalCodePattern): bool
	{
		if ($postalCodePattern === null || $postalCodePattern === '') {
			return false;
		}

		return preg_match('/[a-z \-]/i', (string) preg_replace('/\\\\./', '', $postalCodePattern)) === 0;
	}

	/**
	 * Add the saved addresses the order already uses, which `savedAddressLimit` can leave out.
	 * Without them the checkout has no option for an address the order still uses.
	 *
	 * @param array<int, Address> $addresses
	 * @return array<int, Address>
	 */
	private function withOrderAddresses(Order $order, User $customer, array $addresses): array
	{
		$listedIds = array_map(static fn (Address $address): ?int => $address->id, $addresses);
		$missingIds = array_values(array_diff(
			array_filter([$order->sourceShippingAddressId, $order->sourceBillingAddressId]),
			$listedIds
		));

		if ($missingIds === []) {
			return $addresses;
		}

		/** @var array<int, Address> $orderAddresses */
		$orderAddresses = Address::find()
			->owner($customer)
			->fieldId(null)
			->id($missingIds)
			->all();

		return [...$addresses, ...$orderAddresses];
	}

	/**
	 * The customer's primary shipping address, or their billing one where the store only asked for
	 * that.
	 *
	 * Read by id rather than through `getPrimaryShippingAddress()`, which loads every saved address
	 * to pick one out.
	 */
	private function primaryAddress(User $customer): ?Address
	{
		/** @var CustomerBehavior $customerBehavior */
		$customerBehavior = $customer;

		$primaryAddressId = $customerBehavior->getPrimaryShippingAddressId()
			?? $customerBehavior->getPrimaryBillingAddressId();

		if ($primaryAddressId === null) {
			return null;
		}

		/** @var ?Address $address */
		$address = Address::find()
			->owner($customer)
			->fieldId(null)
			->id($primaryAddressId)
			->one();

		return $address;
	}

	/**
	 * Craft resolves the owner with an element query, so each answer is kept for the request.
	 */
	private function addressAccess(Order $order, string $check): bool
	{
		$customer = $order->getCustomer();
		$user = Craft::$app->getUser()->getIdentity();

		if (! $customer instanceof User || ! $user instanceof User) {
			return false;
		}

		$cacheKey = "{$customer->id}:{$user->id}:{$check}";

		if (isset($this->addressAccess[$cacheKey])) {
			return $this->addressAccess[$cacheKey];
		}

		$address = new Address([
			'ownerId' => $customer->id,
		]);

		return $this->addressAccess[$cacheKey] = $check === 'save'
			? Craft::$app->getElements()->canSave($address, $user)
			: Craft::$app->getElements()->canView($address, $user);
	}

	/**
	 * Set the store location as the shipping address when pickup is chosen, and unset it when not.
	 */
	private function applyCustomerPickup(Order $order, WebRequest $request): bool
	{
		$postedPickup = $request->getBodyParam('shippingPickup');

		if ($postedPickup === null || ! $this->customerPickupAvailable($order)) {
			return false;
		}

		if (! $postedPickup) {
			// Only unset a location no posted address replaced, since those are applied before validation.
			// Keep the source id, so the address step reselects the invalid saved address.
			if ($this->isCustomerPickup($order) && ! $request->getBodyParam('shippingAddress')) {
				$order->setShippingAddress(null);
			}

			return false;
		}

		if ($this->isCustomerPickup($order)) {
			return true;
		}

		/** @var Address $location */
		$location = $this->pickupLocation($order);
		$collectorName = trim((string) $order->getCustomer()?->fullName);

		if ($collectorName === '') {
			$collectorName = trim((string) $order->getBillingAddress()?->fullName);
		}

		if ($collectorName === '') {
			$collectorName = $this->customerPickupLabel();
		}

		/** @var Address $pickupAddress */
		$pickupAddress = Craft::$app->getElements()->duplicateElement($location, [
			'primaryOwner' => $order,
			'owner' => $order,
			// The address names who collects, since the location cannot. The name parts are cleared so
			// the full name is split on save rather than kept beside the location's own.
			'fullName' => $collectorName,
			'firstName' => null,
			'lastName' => null,
		]);

		$order->sourceShippingAddressId = null;
		$order->setShippingAddress($pickupAddress);

		return true;
	}

	private function pickupLocation(Order $order): ?Address
	{
		return $order->getStore()->getSettings()->getLocationAddress();
	}

	private function comparableAddressPart(?string $addressPart): string
	{
		return StringHelper::toLowerCase(trim((string) $addressPart));
	}

	/**
	 * Copy a saved address onto the order, or report its errors, since duplicating an invalid element throws.
	 */
	private function bookAddressOntoOrder(Order $order, Address $address, string $attribute): void
	{
		if (! $address->validate()) {
			$order->addModelErrors($address, $attribute);

			return;
		}

		$duplicate = $this->duplicateOntoOrder($address, $order);

		if ($attribute === 'shippingAddress') {
			$order->setShippingAddress($duplicate);

			return;
		}

		$order->setBillingAddress($duplicate);
	}

	private function duplicateOntoOrder(Address $address, Order $order): Address
	{
		/** @var Address $duplicate */
		$duplicate = Craft::$app->getElements()->duplicateElement($address, [
			'primaryOwner' => $order,
			'owner' => $order,
		]);

		return $duplicate;
	}

	/**
	 * Every rule tests the stored name and value, so renaming in one rule cannot hide the option
	 * from a later one. Rules run top to bottom, so the last to set a field wins.
	 *
	 * @param list<LineItemOptionRule> $rules
	 * @return array{name: string, value: string}
	 */
	private function rewriteOption(string $optionName, string $optionValue, array $rules): array
	{
		$displayed = [
			'name' => $optionName,
			'value' => $optionValue,
		];

		foreach ($rules as $rule) {
			if (! $rule->getCondition()->matches($optionName, $optionValue)) {
				continue;
			}

			if ((string) $rule->setName !== '') {
				$displayed['name'] = (string) $rule->setName;
			}

			if ((string) $rule->setValue !== '') {
				$displayed['value'] = (string) $rule->setValue;
			}
		}

		return $displayed;
	}

	/**
	 * A native field is labelled by the plugin rather than by Craft, so the option an admin picks
	 * reads the same as the field the customer sees.
	 */
	private function addressFieldLabel(string $type, BaseField $layoutElement): string
	{
		$label = match ($type) {
			'country' => 'addressFields.countryLabel',
			'fullName' => 'addressFields.fullnameLabel',
			'organization' => 'addressFields.organizationLabel',
			'organizationTaxId' => 'addressFields.organizationTaxIdLabel',
			default => null,
		};

		return $label === null
			? (string) $layoutElement->label()
			: Craft::t(FosterCheckout::HANDLE, $label);
	}

	/**
	 * The layout's elements the storefront can render, keyed by the type it renders them as.
	 *
	 * @param array<int, FieldLayoutElement> $layoutElements
	 * @return \Generator<string, BaseField>
	 */
	private function addressLayoutFields(array $layoutElements): \Generator
	{
		foreach ($layoutElements as $layoutElement) {
			$type = $this->addressElementType($layoutElement);

			if ($type === null) {
				continue;
			}

			if (! $layoutElement instanceof BaseField) {
				continue;
			}

			yield $type => $layoutElement;
		}
	}

	/**
	 * Country and the address block are what an address needs to resolve at all, and a field the
	 * layout already marks required cannot be loosened without failing Craft's validation.
	 */
	private function isConfigurableAddressField(string $type, BaseField $layoutElement): bool
	{
		return ! in_array($type, ['address', 'country', 'label'], true) && ! $layoutElement->required;
	}

	/**
	 * Latitude and longitude are not something a customer types, so they are not rendered.
	 */
	private function addressElementType(FieldLayoutElement $layoutElement): ?string
	{
		return match (true) {
			$layoutElement instanceof LabelField => 'label',
			$layoutElement instanceof CountryCodeField => 'country',
			$layoutElement instanceof FullNameField => 'fullName',
			$layoutElement instanceof OrganizationTaxIdField => 'organizationTaxId',
			$layoutElement instanceof OrganizationField => 'organization',
			$layoutElement instanceof AddressField => 'address',
			$layoutElement instanceof CustomField => 'custom',
			default => null,
		};
	}

	/**
	 * The two dropdown lines of each of the customer's saved addresses, keyed by id.
	 *
	 * @return array<int, array{heading: string, hint: string}>
	 */
	private function checkoutAddressLines(Order $cart): array
	{
		if (! $this->canViewAddresses($cart)) {
			return [];
		}

		/** @var User $customer */
		$customer = $cart->getCustomer();
		$lines = [];

		foreach ($customer->getAddresses() as $address) {
			$lines[(int) $address->id] = $this->addressOptionLines($address);
		}

		return $lines;
	}

	/**
	 * An address as a dropdown option's two lines: its label (when shown) and recipient, then the formatted address.
	 *
	 * @return array{heading: string, hint: string}
	 */
	private function addressOptionLines(Address $address, ?int $sourceAddressId = null): array
	{
		$heading = implode(', ', array_filter([
			$this->previewLabel($address, $sourceAddressId),
			trim((string) $address->fullName),
		], static fn (string $part): bool => $part !== ''));
		$formatted = $this->addressFormatter()->format($address);

		if ($heading === '') {
			return [
				'heading' => $formatted,
				'hint' => '',
			];
		}

		return [
			'heading' => $heading,
			'hint' => $formatted,
		];
	}

	/**
	 * The name a customer gave an address.
	 */
	private function previewLabel(Address $address, ?int $sourceAddressId): string
	{
		if (! $this->settings()->showAddressLabelInPreview) {
			return '';
		}

		if ($address->getPrimaryOwner() instanceof User) {
			return trim((string) $address->title);
		}

		// An order's copy is titled "Shipping Address", and the store location was never named by a customer
		if ($sourceAddressId === null) {
			return '';
		}

		$sourceAddress = Craft::$app->getElements()->getElementById($sourceAddressId, Address::class);

		return $sourceAddress instanceof Address ? trim((string) $sourceAddress->title) : '';
	}

	/**
	 * @return list<CheckoutShippingMethod>
	 */
	private function checkoutShippingMethods(Order $cart): array
	{
		/** @var Commerce $commerce */
		$commerce = Commerce::getInstance();
		$methods = [];

		foreach ($cart->availableShippingMethodOptions as $handle => $method) {
			$rule = $commerce->getShippingMethods()->getMatchingShippingRule($cart, $method);
			$description = $rule?->getDescription() ?: '';

			$methods[] = [
				'handle' => (string) $handle,
				'name' => Craft::t('site', $method->name ?? (string) $handle),
				'description' => $description !== '' ? Craft::t('site', $description) : '',
				'note' => $this->shippingMethodNote($cart, $method) ?? '',
				'price' => (float) $method->price,
				'priceAsCurrency' => $method->priceAsCurrency,
			];
		}

		return $methods;
	}

	/**
	 * What a coupon changes about each line item, keyed by line item id.
	 *
	 * @return array<int, CheckoutLineItemTotals>
	 */
	private function checkoutLineItemTotals(Order $cart): array
	{
		// Group the discounts once, since each line item would otherwise read the order's whole list
		$discountNames = [];

		foreach ($cart->getAdjustments() ?? [] as $adjustment) {
			if ($adjustment->type === 'discount' && $adjustment->lineItemId) {
				$discountNames[$adjustment->lineItemId][] = $adjustment->name;
			}
		}

		$lineItemTotals = [];

		foreach ($cart->getLineItems() as $lineItem) {
			$hasDiscount = $lineItem->getDiscount() !== 0.0;

			$lineItemTotals[(int) $lineItem->id] = [
				'discountNames' => $discountNames[$lineItem->id] ?? [],
				'originalTotalAsCurrency' => $this->lineItemOriginalTotal($lineItem),
				'priceAsCurrency' => $hasDiscount ? $lineItem->totalAsCurrency : $lineItem->subtotalAsCurrency,
				'hasDiscount' => $hasDiscount,
			];
		}

		return $lineItemTotals;
	}

	/**
	 * @return CheckoutTotals
	 */
	private function checkoutTotals(Order $cart): array
	{
		$vouchers = [];

		foreach ($cart->getAdjustments() ?? [] as $adjustment) {
			if ($adjustment->type === 'voucher') {
				$vouchers[] = [
					'name' => $this->voucherLabel($adjustment),
					'amountAsCurrency' => $adjustment->amountAsCurrency,
					'appliedAmountAsCurrency' => Currency::formatAsCurrency(abs($adjustment->amount), $cart->currency),
				];
			}
		}

		$remainingAmount = $this->getPartialPayments()->remainingAmount($cart);

		return [
			'itemsAsCurrency' => $this->itemsTotal($cart),
			'shipping' => $cart->getTotalShippingCost(),
			'shippingAsCurrency' => $cart->totalShippingCostAsCurrency,
			'taxAsCurrency' => $cart->totalTaxAsCurrency,
			'total' => $remainingAmount,
			'totalAsCurrency' => Currency::formatAsCurrency($remainingAmount, $cart->currency),
			'outstandingBalanceAsCurrency' => Currency::formatAsCurrency($remainingAmount, $cart->currency),
			'currency' => (string) $cart->currency,
			'discounts' => $this->orderDiscounts($cart),
			'afterTaxDiscounts' => $this->afterTaxDiscounts($cart),
			'otherAdjustments' => $this->otherAdjustments($cart),
			'vouchers' => $vouchers,
			'partialPayments' => collect($this->getPartialPayments()->steps($cart))
				->filter(static fn (\fostercommerce\fostercheckout\models\PartialPaymentStep $step): bool => $step->applied > 0)
				->map(fn (\fostercommerce\fostercheckout\models\PartialPaymentStep $step): array => [
					'gatewayId' => (int) $step->gateway->id,
					'transactionId' => $step->transactionId,
					'name' => $step->summaryLabel,
					'amountAsCurrency' => Currency::formatAsCurrency(-$step->applied, $cart->currency),
				])->values()->all(),
		];
	}

	/**
	 * @return array{beforeTax: list<OrderAdjustment>, afterTax: list<OrderAdjustment>}
	 */
	private function orderDiscountsByTaxPosition(Order $order): array
	{
		$discounts = [
			'beforeTax' => [],
			'afterTax' => [],
		];
		$taxApplied = false;

		// Use the stored order, since adjusters that run after tax save their discounts after it
		foreach ($order->getAdjustments() ?? [] as $adjustment) {
			if ($adjustment->type === 'tax') {
				$taxApplied = true;
			}

			if ($adjustment->type === 'discount' && ! $adjustment->lineItemId) {
				$discounts[$taxApplied ? 'afterTax' : 'beforeTax'][] = $adjustment;
			}
		}

		return $discounts;
	}

	/**
	 * @param array<array-key, OrderAdjustment> $adjustments
	 * @return list<array{name: string, amountAsCurrency: string}>
	 */
	private function adjustmentRows(Order $order, array $adjustments): array
	{
		$teller = $order->getTeller();
		$amounts = [];

		foreach ($adjustments as $adjustment) {
			$amounts[$adjustment->name] = $teller->add($amounts[$adjustment->name] ?? '0', $adjustment->amount);
		}

		$rows = [];
		foreach ($amounts as $name => $amount) {
			$rows[] = [
				'name' => (string) $name,
				'amountAsCurrency' => Currency::formatAsCurrency((float) $amount, $order->currency),
			];
		}

		return $rows;
	}

	/**
	 * Reads copy from content storage, falling back to its config value.
	 *
	 * The fallback covers installs that have not run the migration, and values config can express
	 * but content cannot, such as a gateway note defined as a PHP closure.
	 *
	 * @param array<non-empty-string, mixed> $context additional context to pass to the twig template
	 */
	private function contentOrConfig(string $field, ?ValueConfig $configValue, array $context = []): ?string
	{
		$note = $this->note($field, $context);

		if ($note !== null && trim($note) !== '') {
			return $note;
		}

		return $configValue instanceof ValueConfig ? $configValue->toStringWithContext($context) : null;
	}

	/**
	 * Klaviyo Connect 7.3.0 or later, since earlier versions don't send the Started Checkout event the checkout dropped.
	 */
	private function klaviyoConnect(): ?KlaviyoConnect
	{
		$klaviyoConnect = Craft::$app->getPlugins()->getPlugin('klaviyoconnect');

		if (! $klaviyoConnect instanceof KlaviyoConnect || version_compare($klaviyoConnect->getVersion(), '7.3.0', '<')) {
			return null;
		}

		return $klaviyoConnect;
	}
}
