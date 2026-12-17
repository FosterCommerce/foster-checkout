<?php

namespace fostercommerce\fostercheckout;

use CommerceGuys\Addressing\AddressFormat\AddressField;
use Craft;
use craft\base\FieldInterface;
use craft\base\Model;
use craft\base\Plugin;
use craft\commerce\base\Gateway;
use craft\commerce\controllers\BaseFrontEndController;
use craft\commerce\controllers\CartController;
use craft\commerce\controllers\PaymentsController;
use craft\commerce\elements\conditions\products\ProductCondition;
use craft\commerce\elements\Order;
use craft\commerce\elements\Product;
use craft\commerce\elements\Variant;
use craft\commerce\events\ModifyCartInfoEvent;
use craft\commerce\events\OrderNoticeEvent;
use craft\commerce\events\ProcessPaymentEvent;
use craft\commerce\events\PurchasableShippableEvent;
use craft\commerce\models\PaymentSource;
use craft\commerce\omnipay\events\SendPaymentRequestEvent;
use craft\commerce\Plugin as Commerce;
use craft\commerce\services\Payments;
use craft\commerce\services\Purchasables;
use craft\elements\Address;
use craft\elements\User;
use craft\events\CancelableEvent;
use craft\events\DefineAddressFieldLabelEvent;
use craft\events\DefineAddressFieldsEvent;
use craft\events\DefineAddressSubdivisionsEvent;
use craft\events\DefineRulesEvent;
use craft\events\ModelEvent as ElementModelEvent;
use craft\events\RegisterEmailMessagesEvent;
use craft\events\RegisterTemplateRootsEvent;
use craft\events\RegisterUserPermissionsEvent;
use craft\helpers\Html;
use craft\helpers\ProjectConfig as ProjectConfigHelper;
use craft\helpers\UrlHelper;
use craft\i18n\PhpMessageSource;
use craft\services\Addresses;
use craft\services\ProjectConfig;
use craft\services\SystemMessages;
use craft\services\UserPermissions;
use craft\web\Controller as WebController;
use craft\web\Request as WebRequest;
use craft\web\Response;
use craft\web\View;
use digitalpros\commerce\authorize\gateways\Gateway as AuthorizeGateway;
use fostercommerce\fostercheckout\controllers\CartController as FosterCheckoutCartController;
use fostercommerce\fostercheckout\controllers\VoucherController;
use fostercommerce\fostercheckout\models\Settings;
use fostercommerce\fostercheckout\plugin\Routes;
use fostercommerce\fostercheckout\plugin\Services;
use fostercommerce\fostercheckout\plugin\Variables;
use fostercommerce\fostercheckout\services\CheckoutFieldLayouts;
use fostercommerce\fostercheckout\services\PaymentRequests;
use SimpleXMLElement;
use verbb\giftvoucher\GiftVoucher;
use yii\base\ActionEvent;
use yii\base\Event;
use yii\base\ModelEvent;
use yii\web\ForbiddenHttpException;
use yii\web\Response as YiiResponse;

class FosterCheckout extends Plugin
{
	use Routes;
	use Services;
	use Variables;

	public const HANDLE = 'foster-checkout';

	public const PERMISSION_VIEW_CONTENT = 'foster-checkout-viewContent';

	public const PERMISSION_EDIT_CONTENT = 'foster-checkout-editContent';

	public const PERMISSION_MANAGE_APPEARANCE = 'foster-checkout-manageAppearance';

	public const PERMISSION_MANAGE_FEATURES = 'foster-checkout-manageFeatures';

	public const PERMISSION_MANAGE_SETTINGS = 'foster-checkout-manageSettings';

	private const string VOUCHER_ACTION = 'foster-checkout/voucher/add-code';

	private const string LINE_ITEM_REMOVED_NOTICE = 'lineItemRemoved';

	private const int AUTHORIZE_ADDRESS_MAX_LENGTH = 60;

	/**
	 * @var array<int, string>
	 */
	private const array SETTINGS_SECTIONS = ['appearance', 'line-items', 'gateways', 'fields', 'addresses', 'features', 'general'];

	/**
	 * @var array<string, string>
	 */
	private const array CHECKOUT_ROUTES = [
		'' => 'foster-checkout/checkout/index',
		'/email' => 'foster-checkout/checkout/email',
		'/address' => 'foster-checkout/checkout/address',
		'/shipping' => 'foster-checkout/checkout/shipping',
		'/billing' => 'foster-checkout/checkout/billing',
		'/payment' => 'foster-checkout/checkout/payment',
		'/order' => 'foster-checkout/checkout/order',
		'/pay' => 'foster-checkout/checkout/pay',
	];

	/**
	 * @var array<string, string>
	 */
	private const array UK_COUNTIES = [
		'' => 'N/A',
		'Aberdeenshire' => 'Aberdeenshire',
		'Angus' => 'Angus',
		'Argyll' => 'Argyll',
		'Avon' => 'Avon',
		'Ayrshire' => 'Ayrshire',
		'Banffshire' => 'Banffshire',
		'Bedfordshire' => 'Bedfordshire',
		'Berkshire' => 'Berkshire',
		'Berwickshire' => 'Berwickshire',
		'Buckinghamshire' => 'Buckinghamshire',
		'Caithness' => 'Caithness',
		'Cambridgeshire' => 'Cambridgeshire',
		'Cheshire' => 'Cheshire',
		'Clackmannanshire' => 'Clackmannanshire',
		'Cleveland' => 'Cleveland',
		'Clwyd' => 'Clwyd',
		'Cornwall' => 'Cornwall',
		'County Antrim' => 'County Antrim',
		'County Armagh' => 'County Armagh',
		'County Down' => 'County Down',
		'County Durham' => 'County Durham',
		'County Fermanagh' => 'County Fermanagh',
		'County Londonderry' => 'County Londonderry',
		'County Tyrone' => 'County Tyrone',
		'Cumbria' => 'Cumbria',
		'Derbyshire' => 'Derbyshire',
		'Devon' => 'Devon',
		'Dorset' => 'Dorset',
		'Dumfriesshire' => 'Dumfriesshire',
		'Dunbartonshire' => 'Dunbartonshire',
		'Dyfed' => 'Dyfed',
		'East Lothian' => 'East Lothian',
		'East Sussex' => 'East Sussex',
		'Essex' => 'Essex',
		'Fife' => 'Fife',
		'Gloucestershire' => 'Gloucestershire',
		'Gwent' => 'Gwent',
		'Gwynedd' => 'Gwynedd',
		'Hampshire' => 'Hampshire',
		'Herefordshire' => 'Herefordshire',
		'Hertfordshire' => 'Hertfordshire',
		'Inverness-shire' => 'Inverness-shire',
		'Isle of Arran' => 'Isle of Arran',
		'Isle of Barra' => 'Isle of Barra',
		'Isle of Benbecula' => 'Isle of Benbecula',
		'Isle of Bute' => 'Isle of Bute',
		'Isle of Canna' => 'Isle of Canna',
		'Isle of Coll' => 'Isle of Coll',
		'Isle of Colonsay' => 'Isle of Colonsay',
		'Isle of Cumbrae' => 'Isle of Cumbrae',
		'Isle of Eigg' => 'Isle of Eigg',
		'Isle of Gigha' => 'Isle of Gigha',
		'Isle of Harris' => 'Isle of Harris',
		'Isle of Iona' => 'Isle of Iona',
		'Isle of Islay' => 'Isle of Islay',
		'Isle of Jura' => 'Isle of Jura',
		'Isle of Lewis' => 'Isle of Lewis',
		'Isle of Mull' => 'Isle of Mull',
		'Isle of North Uist' => 'Isle of North Uist',
		'Isle of Rhum' => 'Isle of Rhum',
		'Isle of Scalpay' => 'Isle of Scalpay',
		'Isle of Skye' => 'Isle of Skye',
		'Isle of South Uist' => 'Isle of South Uist',
		'Isle of Tiree' => 'Isle of Tiree',
		'Isle of Wight' => 'Isle of Wight',
		'Kent' => 'Kent',
		'Kincardineshire' => 'Kincardineshire',
		'Kinross-shire' => 'Kinross-shire',
		'Kirkcudbrightshire' => 'Kirkcudbrightshire',
		'Lanarkshire' => 'Lanarkshire',
		'Lancashire' => 'Lancashire',
		'Leicestershire' => 'Leicestershire',
		'Lincolnshire' => 'Lincolnshire',
		'London' => 'London',
		'Merseyside' => 'Merseyside',
		'Mid Glamorgan' => 'Mid Glamorgan',
		'Middlesex' => 'Middlesex',
		'Midlothian' => 'Midlothian',
		'Morayshire' => 'Morayshire',
		'Nairnshire' => 'Nairnshire',
		'Norfolk' => 'Norfolk',
		'North Humberside' => 'North Humberside',
		'North Yorkshire' => 'North Yorkshire',
		'Northamptonshire' => 'Northamptonshire',
		'Northumberland' => 'Northumberland',
		'Nottinghamshire' => 'Nottinghamshire',
		'Orkney' => 'Orkney',
		'Oxfordshire' => 'Oxfordshire',
		'Peeblesshire' => 'Peeblesshire',
		'Perthshire' => 'Perthshire',
		'Powys' => 'Powys',
		'Renfrewshire' => 'Renfrewshire',
		'Ross-shire' => 'Ross-shire',
		'Roxburghshire' => 'Roxburghshire',
		'Selkirkshire' => 'Selkirkshire',
		'Shetland' => 'Shetland',
		'Shropshire' => 'Shropshire',
		'Somerset' => 'Somerset',
		'South Glamorgan' => 'South Glamorgan',
		'South Humberside' => 'South Humberside',
		'South Yorkshire' => 'South Yorkshire',
		'Staffordshire' => 'Staffordshire',
		'Stirlingshire' => 'Stirlingshire',
		'Suffolk' => 'Suffolk',
		'Surrey' => 'Surrey',
		'Sutherland' => 'Sutherland',
		'Tyne and Wear' => 'Tyne and Wear',
		'Warwickshire' => 'Warwickshire',
		'West Glamorgan' => 'West Glamorgan',
		'West Lothian' => 'West Lothian',
		'West Midlands' => 'West Midlands',
		'West Sussex' => 'West Sussex',
		'West Yorkshire' => 'West Yorkshire',
		'Wigtownshire' => 'Wigtownshire',
		'Wiltshire' => 'Wiltshire',
		'Worcestershire' => 'Worcestershire',
	];

	public string $schemaVersion = '1.6.0';

	public bool $hasCpSection = true;

	public bool $hasCpSettings = true;

	// Craft only infers this when getSettingsResponse() is not overridden, and without it the
	// plugin drops out of Settings -> Plugins wherever admin changes are disallowed.
	public bool $hasReadOnlyCpSettings = true;

	private ?string $singlePageCouponCodeError = null;

	/**
	 * @var list<string>
	 */
	private array $removedLineItemMessages = [];

	// Built once, since the shippable handler runs per line item for every shipping rule
	private ?ProductCondition $notShippableProductsCondition = null;

	// Skips required address fields, since the pay page has no address form
	private bool $isPayingPaymentRequest = false;

	#[\Override]
	public function init(): void
	{
		parent::init();

		Craft::setAlias('@fostercheckout', __DIR__);

		Craft::$app->onInit(function (): void {
			$this->registerComponents();
			$this->attachEventHandlers();
		});

		Craft::$app->i18n->translations['foster-checkout'] = [
			'class' => PhpMessageSource::class,
			'sourceLanguage' => 'en',
			'basePath' => __DIR__ . '/translations',
			'allowOverrides' => true,
			'forceTranslation' => true,
		];
	}

	/**
	 * Dot paths of every setting a config file pins, plus each ancestor, so a form can test a
	 * single field or a whole group.
	 *
	 * @return list<string>
	 */
	public function getOverriddenSettings(): array
	{
		$fileConfig = Craft::$app->getConfig()->getConfigFromFile(self::HANDLE);

		// The paths have to match where a setting lives now, not where a config file still puts it
		return is_array($fileConfig) ? $this->settingPaths(Settings::upgradeLegacySettings($fileConfig)) : [];
	}

	/**
	 * Craft merges a config file over stored settings by top-level key, which drops every sibling
	 * key the file leaves out. Merging per key keeps those editable.
	 *
	 * @param array<array-key, mixed> $settings
	 */
	#[\Override]
	public function setSettings(array $settings): void
	{
		$stored = ProjectConfigHelper::unpackAssociativeArrays(
			(array) (Craft::$app->getProjectConfig()->get(ProjectConfig::PATH_PLUGINS . '.' . self::HANDLE . '.settings') ?? [])
		);

		$fileConfig = Craft::$app->getConfig()->getConfigFromFile(self::HANDLE);

		// Rewrite each side before merging, so a config file's old key still beats a stored new one
		parent::setSettings($this->mergeSettings(
			Settings::upgradeLegacySettings($stored),
			Settings::upgradeLegacySettings(is_array($fileConfig) ? $fileConfig : []),
		));
	}

	/**
	 * @return ?array<string, mixed>
	 */
	#[\Override]
	public function getCpNavItem(): ?array
	{
		$navItem = parent::getCpNavItem();

		if (! is_array($navItem)) {
			return null;
		}

		$navItem['label'] = Craft::t(self::HANDLE, 'nav.checkout');
		// Bare handle so any subpath keeps the section highlighted; Craft matches on str_starts_with.
		$navItem['url'] = self::HANDLE;

		$userSession = Craft::$app->getUser();

		if ($userSession->checkPermission(self::PERMISSION_VIEW_CONTENT)) {
			$navItem['subnav']['content'] = [
				'label' => Craft::t(self::HANDLE, 'nav.content'),
				'url' => self::HANDLE . '/content',
			];
		}

		foreach (self::SETTINGS_SECTIONS as $section) {
			if (! $userSession->checkPermission(self::settingsPermission($section))) {
				continue;
			}

			$navItem['subnav'][$section] = [
				'label' => Craft::t(self::HANDLE, "nav.{$section}"),
				'url' => self::HANDLE . "/settings/{$section}",
			];
		}

		return ($navItem['subnav'] ?? []) === [] ? null : $navItem;
	}

	#[\Override]
	public function getSettingsResponse(): mixed
	{
		/** @var Response $response */
		$response = Craft::$app->getResponse();

		return $response->redirect(UrlHelper::cpUrl(self::HANDLE . '/settings/appearance'));
	}

	/**
	 * Craft renders `settingsHtml()` here by default, which this plugin does not implement. The
	 * settings screens disable their own fields when admin changes are off.
	 */
	#[\Override]
	public function getReadOnlySettingsResponse(): mixed
	{
		return $this->getSettingsResponse();
	}

	/**
	 * The top-level config key a settings page edits, or null if the section isn't one of ours.
	 */
	public static function settingsPermission(string $section): string
	{
		return match ($section) {
			'appearance' => self::PERMISSION_MANAGE_APPEARANCE,
			'features' => self::PERMISSION_MANAGE_FEATURES,
			default => self::PERMISSION_MANAGE_SETTINGS,
		};
	}

	#[\Override]
	protected function createSettingsModel(): ?Model
	{
		return new Settings();
	}

	/**
	 * @param array<array-key, mixed> $settings
	 * @return list<string>
	 */
	private function settingPaths(array $settings, string $prefix = ''): array
	{
		$paths = [];

		foreach ($settings as $name => $value) {
			$path = $prefix === '' ? (string) $name : "{$prefix}.{$name}";
			$paths[] = $path;

			// A list is pinned whole, so it is a leaf however deep its entries go
			if (is_array($value) && ! array_is_list($value) && $value !== []) {
				$paths = [...$paths, ...$this->settingPaths($value, $path)];
			}
		}

		return $paths;
	}

	/**
	 * @param array<array-key, mixed> $stored
	 * @param array<array-key, mixed> $overrides
	 * @return array<array-key, mixed>
	 */
	private function mergeSettings(array $stored, array $overrides): array
	{
		foreach ($overrides as $name => $value) {
			$stored[$name] = is_array($value) && ! array_is_list($value) && is_array($stored[$name] ?? null)
				? $this->mergeSettings($stored[$name], $value)
				: $value;
		}

		return $stored;
	}

	private function singlePageCheckoutPath(): ?string
	{
		if (! $this->getCheckout()->settings()->options->isSinglePageCheckout()) {
			return null;
		}

		return $this->checkoutRequestPath();
	}

	/**
	 * The checkout path, when the request is a site request under it.
	 */
	private function checkoutRequestPath(): ?string
	{
		$request = Craft::$app->getRequest();
		if (! $request instanceof WebRequest || ! $request->getIsSiteRequest()) {
			return null;
		}

		$checkoutPath = $this->getCheckout()->settings()->paths->checkout;
		$path = $request->getPathInfo();

		if ($path !== $checkoutPath && ! str_starts_with($path, $checkoutPath . '/')) {
			return null;
		}

		return $checkoutPath;
	}

	private function isSinglePageJsonRequest(): bool
	{
		if ($this->singlePageCheckoutPath() === null) {
			return false;
		}

		$request = Craft::$app->getRequest();

		return $request instanceof WebRequest && $request->getAcceptsJson();
	}

	private function allowPostieRatesOnCheckout(): void
	{
		$checkoutPath = $this->checkoutRequestPath();
		if ($checkoutPath === null) {
			return;
		}

		$postie = Craft::$app->getPlugins()->getPlugin('postie');
		if ($postie === null) {
			return;
		}

		$settings = $postie->getSettings();
		if (! is_object($settings) || ! property_exists($settings, 'routesChecks')) {
			return;
		}

		$routesChecks = $settings->routesChecks;
		if (! is_array($routesChecks)) {
			return;
		}

		// Postie fetches rates only on listed routes: the one page, or the multi-page shipping step
		$route = '/' . $checkoutPath . ($this->getCheckout()->settings()->options->isSinglePageCheckout() ? '' : '/shipping');
		if (in_array($route, $routesChecks, true)) {
			return;
		}

		$settings->routesChecks[] = $route;
	}

	private function allowEmptyPhoneOnSinglePageCartSave(): void
	{
		Event::on(
			Address::class,
			Model::EVENT_AFTER_VALIDATE,
			function (Event $event): void {
				if (! $this->isSinglePageJsonRequest()) {
					return;
				}

				// Keep a blank phone's error on payment, since no later request checks it
				if ($this->isPaymentRequest()) {
					return;
				}

				$address = $event->sender;
				if (! $address instanceof Address || ! $address->isFieldEmpty('phone')) {
					return;
				}

				$address->clearErrors('phone');
			}
		);
	}

	/**
	 * Craft reads required from the order's own field layout, so a checkout layout's own flag needs a rule.
	 */
	private function requireCheckoutFields(): void
	{
		Event::on(
			Order::class,
			Model::EVENT_DEFINE_RULES,
			function (DefineRulesEvent $event): void {
				$request = Craft::$app->getRequest();

				if (! $request instanceof WebRequest || ! $request->getIsSiteRequest()) {
					return;
				}

				// A cart is filled in a step at a time, so these are only required to pay
				if (! $this->isPaymentRequest()) {
					return;
				}

				/** @var Order $order */
				$order = $event->sender;

				// Skip a new cart, since its rules are defined before storeId is set
				if ($order->storeId === null) {
					return;
				}

				$shippable = $order->hasShippableItems();
				$collectShipping = $shippable || $order->getStore()->getRequireShippingAddressAtCheckout();

				foreach (CheckoutFieldLayouts::CHECKOUT_POSITIONS as $position) {
					// A position that never renders cannot be filled in
					if ($position === 'shippingMethod' && ! $shippable) {
						continue;
					}

					if ($position === 'shippingAddress' && ! $collectShipping) {
						continue;
					}

					$layout = $this->getCheckoutFieldLayouts()->getCheckoutFieldLayout($position);

					foreach ($layout->getVisibleCustomFieldElements($order) as $layoutElement) {
						if (! $layoutElement->required) {
							continue;
						}

						$field = $layoutElement->getField();

						// A field value can be an object or a bool, which the default emptiness test never
						// counts as empty, so the field decides for itself as it does in Craft's own rules.
						$event->rules[] = [
							"field:{$field->handle}",
							'required',
							'isEmpty' => static fn (mixed $value): bool => $field->isValueEmpty($value, $order),
						];
					}
				}
			}
		);
	}

	/**
	 * The address field layout is shared with the control panel, so a field a store only wants from
	 * customers is required here rather than there.
	 */
	private function requireCheckoutAddressFields(): void
	{
		Event::on(
			Address::class,
			Model::EVENT_DEFINE_RULES,
			function (DefineRulesEvent $event): void {
				$request = Craft::$app->getRequest();

				if (! $request instanceof WebRequest || ! $request->getIsSiteRequest() || $this->isPayingPaymentRequest) {
					return;
				}

				$address = $event->sender;

				if (! $address instanceof Address) {
					return;
				}

				// Skip the rule while copying, since the copy's order reports what's missing and a throw would end the request
				if ($address->duplicateOf instanceof Address || $this->isCopyingToOrder($request, $address)) {
					return;
				}

				$layout = $address->getFieldLayout();

				foreach ($this->getCheckout()->requiredAddressAttributes($address, $this->isBillingOnlyAddress($address)) as $requiredAttribute) {
					$field = $layout?->getFieldByHandle($requiredAttribute);

					if ($field instanceof FieldInterface) {
						// A field value can be an object or a bool, which the default emptiness test never
						// counts as empty, so the field decides for itself as it does in Craft's own rules.
						$event->rules[] = [
							$requiredAttribute,
							'required',
							'isEmpty' => static fn (mixed $value): bool => $field->isValueEmpty($value, $address),
						];
						continue;
					}

					$event->rules[] = [$requiredAttribute, 'required'];
				}
			}
		);
	}

	/**
	 * Whether this address is on its way onto an order or already there, on a request that can't fill in its fields.
	 */
	private function isCopyingToOrder(WebRequest $request, Address $address): bool
	{
		if ($address->getPrimaryOwner() instanceof Order) {
			$sentAddress = array_filter(array_intersect_key(
				$request->getBodyParams(),
				array_flip(['shippingAddress', 'billingAddress', 'shippingAddressId', 'billingAddressId'])
			));

			return $sentAddress === [] && ! $this->isPaymentRequest();
		}

		if ($this->actionRoute() === 'commerce/cart/update-cart') {
			return true;
		}

		return $this->isPaymentRequest();
	}

	private function isPaymentRequest(): bool
	{
		$route = $this->actionRoute();

		return str_starts_with($route, 'commerce/payments/') || $route === 'foster-checkout/partial-payment/complete';
	}

	private function actionRoute(): string
	{
		/** @var WebRequest $request */
		$request = Craft::$app->getRequest();

		return implode('/', $request->getActionSegments() ?? []);
	}

	/**
	 * Compared by instance, since a new address has no id yet and Commerce hands the shipping
	 * address itself to the billing side when the customer keeps them the same.
	 */
	private function isBillingOnlyAddress(Address $address): bool
	{
		$owner = $address->getPrimaryOwner();

		return $owner instanceof Order
			&& $owner->getBillingAddress() === $address
			&& $owner->getShippingAddress() !== $address;
	}

	private function attachEventHandlers(): void
	{
		$this->registerTwigVariable();
		$this->registerTemplateRoots();
		$this->allowPostieRatesOnCheckout();
		$this->allowEmptyPhoneOnSinglePageCartSave();
		$this->requireCheckoutAddressFields();
		$this->requireCheckoutFields();
		$this->markNotShippableProducts();
		$this->applyCheckoutFieldsOnCartUpdate();
		$this->applyCustomerAddressesOnCartUpdate();
		$this->registerPermissions();
		$this->registerCpRoutes();
		$this->registerSiteRoutes();
		$this->addCountyToUkAddresses();
		$this->labelUkAdministrativeAreaAsCounty();
		$this->addCheckoutStateToCartResponses();
		$this->flashOrderNoticesOnce();
		$this->listUkCounties();
		$this->keepCartPagesUncached();
		$this->lockPaidCarts();
		$this->selectSinglePageShippingMethod();
		$this->serializePartialCheckoutPayments();
		$this->registerPartialAuthorizations();
		Event::on(Payments::class, Payments::EVENT_BEFORE_PROCESS_PAYMENT, function (ProcessPaymentEvent $event): void {
			$gateway = $event->order->getGateway();
			if (Craft::$app->getRequest()->getIsSiteRequest() && $gateway instanceof \craft\commerce\base\Gateway
				&& $this->getPartialPayments()->configured($gateway)
				&& ! Craft::$app->controller instanceof \fostercommerce\fostercheckout\controllers\PartialPaymentController) {
				$event->isValid = false;
			}
		});
		$this->releaseStaleVoucherHoldsBeforePayment();
		$this->releaseStaleVoucherHoldsOnStaffApply();
		$this->registerPaymentRequests();
		$this->shortenAuthorizeAddresses();
	}

	private function registerPaymentRequests(): void
	{
		Event::on(
			SystemMessages::class,
			SystemMessages::EVENT_REGISTER_MESSAGES,
			static function (RegisterEmailMessagesEvent $registerEmailMessagesEvent): void {
				$registerEmailMessagesEvent->messages[] = [
					'key' => PaymentRequests::SYSTEM_MESSAGE_KEY,
					'heading' => Craft::t(self::HANDLE, 'paymentRequest.emailHeading'),
					'subject' => Craft::t(self::HANDLE, 'paymentRequest.emailSubject'),
					'body' => Craft::t(self::HANDLE, 'paymentRequest.emailBody'),
				];
			}
		);

		Craft::$app->getView()->hook('cp.commerce.order.edit.order-secondary-actions', function (array $context): string {
			/** @var Order $order */
			$order = $context['order'];

			if (! $this->getPaymentRequests()->canRequest($order) || ! Craft::$app->getUser()->checkPermission(PaymentRequests::PERMISSION)) {
				return '';
			}

			return Html::button(Craft::t(self::HANDLE, 'paymentRequest.button'), [
				'class' => ['btn', 'formsubmit'],
				'data' => [
					'form' => 'false',
					'action' => 'foster-checkout/payment-requests/send',
					'params' => [
						'orderId' => $order->id,
					],
					'confirm' => Craft::t(self::HANDLE, 'paymentRequest.confirm', [
						'amount' => $this->getPaymentRequests()->balance($order),
					]),
				],
			]);
		});

		// Add the order's email for a valid pay link, so the link doesn't carry it
		Event::on(
			PaymentsController::class,
			WebController::EVENT_BEFORE_ACTION,
			function (ActionEvent $actionEvent): void {
				/** @var WebRequest $request */
				$request = Craft::$app->getRequest();
				$token = $request->getParam(PaymentRequests::TOKEN_PARAM);

				if ($actionEvent->action->id !== 'pay' || ! is_string($token)) {
					return;
				}

				$paymentRequests = $this->getPaymentRequests();
				$order = $paymentRequests->orderForToken($token);

				// Read params as Commerce does, which checks the query string first
				if (! $order instanceof Order || $order->number !== $request->getParam('number')) {
					return;
				}

				// Refuse an order refunded in full, which keeps a balance in Commerce
				if (! $paymentRequests->canRequest($order)) {
					throw new ForbiddenHttpException('This order has no balance to pay.');
				}

				/** @var Commerce $commerce */
				$commerce = Commerce::getInstance();

				// Require a gateway the page lists, since Commerce otherwise uses the order's, possibly Manual
				$gatewayIds = array_map(static fn (Gateway $gateway): string => (string) $gateway->id, $paymentRequests->gateways($order));
				if (! in_array($request->getParam('gatewayId'), $gatewayIds, true)) {
					throw new ForbiddenHttpException('A pay link takes only the gateways its page lists.');
				}

				// Refuse a saved payment method that paymentSources() doesn't list
				$paymentSourceId = $request->getParam('paymentSourceId');
				if ($paymentSourceId !== null) {
					$gateway = is_numeric($paymentSourceId) ? $commerce->getPaymentSources()->getPaymentSourceById((int) $paymentSourceId)?->getGateway() : null;
					$allowedIds = $gateway === null ? [] : array_map(
						static fn (PaymentSource $paymentSource): string => (string) $paymentSource->id,
						$paymentRequests->paymentSources($order, $gateway),
					);

					if (! is_string($paymentSourceId) || ! in_array($paymentSourceId, $allowedIds, true)) {
						throw new ForbiddenHttpException('This visitor can’t use this saved payment method.');
					}
				}

				$request->setBodyParams([
					...$request->getBodyParams(),
					'email' => $order->email,
				]);
				$this->isPayingPaymentRequest = true;
			}
		);
	}

	/**
	 * Release stale gift voucher holds when staff apply a code to an order, as the checkout does when a customer applies one.
	 */
	private function releaseStaleVoucherHoldsOnStaffApply(): void
	{
		Event::on(
			'verbb\giftvoucher\controllers\OrderVouchersController',
			WebController::EVENT_BEFORE_ACTION,
			function (ActionEvent $actionEvent): void {
				if ($actionEvent->action->id !== 'add-code') {
					return;
				}

				// Read the body only, since this runs before the action's POST and CSRF checks
				/** @var WebController $controller */
				$controller = $actionEvent->action->controller;
				$voucherCode = $controller->request->getBodyParam('voucherCode');
				$orderId = filter_var($controller->request->getBodyParam('orderId'), FILTER_VALIDATE_INT, [
					'options' => [
						'min_range' => 1,
					],
				]);

				if (! is_string($voucherCode) || $orderId === false) {
					return;
				}

				/** @var Commerce $commerce */
				$commerce = Commerce::getInstance();
				$order = $commerce->getOrders()->getOrderById($orderId);

				/** @var GiftVoucher $giftVoucher */
				$giftVoucher = GiftVoucher::$plugin;

				/** @var User $currentUser */
				$currentUser = Craft::$app->getUser()->getIdentity();

				// Release only for a staff member the action lets apply the code, since its order check runs after this
				if (! $order instanceof Order || ! $giftVoucher->getOrderPermissions()->canManage($order, $currentUser)) {
					return;
				}

				$this->getCheckout()->releaseStaleVoucherHolds($order, $voucherCode);
			}
		);
	}

	/**
	 * Release stale gift voucher holds before a payment, since a stale hold can make the payment fail.
	 */
	private function releaseStaleVoucherHoldsBeforePayment(): void
	{
		if (! Craft::$app->getPlugins()->isPluginEnabled('gift-voucher')) {
			return;
		}

		// Prepend the handler, since Gift Voucher's handler refuses the payment while a stale hold exists
		Event::on(
			Payments::class,
			Payments::EVENT_BEFORE_PROCESS_PAYMENT,
			function (ProcessPaymentEvent $processPaymentEvent): void {
				$this->getCheckout()->releaseStaleVoucherHolds($processPaymentEvent->order);
			},
			null,
			false
		);
	}

	/**
	 * Shorten long addresses sent to Authorize.net, which rejects a payment when an address is over 60 characters.
	 */
	private function shortenAuthorizeAddresses(): void
	{
		if (! Craft::$app->getPlugins()->isPluginEnabled('commerce-authorize')) {
			return;
		}

		Event::on(
			AuthorizeGateway::class,
			AuthorizeGateway::EVENT_BEFORE_SEND_PAYMENT_REQUEST,
			static function (SendPaymentRequestEvent $sendPaymentRequestEvent): void {
				/** @var SimpleXMLElement $requestData */
				$requestData = $sendPaymentRequestEvent->requestData;

				/** @var list<SimpleXMLElement> $addresses */
				$addresses = $requestData->xpath('//*[local-name()="address"]');
				foreach ($addresses as $address) {
					if (mb_strlen((string) $address) > self::AUTHORIZE_ADDRESS_MAX_LENGTH) {
						dom_import_simplexml($address)->textContent = mb_substr((string) $address, 0, self::AUTHORIZE_ADDRESS_MAX_LENGTH);
					}
				}

				$sendPaymentRequestEvent->modifiedRequestData = $requestData;
			}
		);
	}

	private function serializePartialCheckoutPayments(): void
	{
		Event::on(Payments::class, Payments::EVENT_BEFORE_PROCESS_PAYMENT, function (ProcessPaymentEvent $event): void {
			if (! Craft::$app->getRequest()->getIsSiteRequest()
				|| Craft::$app->controller instanceof \fostercommerce\fostercheckout\controllers\PartialPaymentController) {
				return;
			}

			$order = $event->order;
			$partialPayments = $this->getPartialPayments();
			if (! $partialPayments->hasApplied($order) && ! $partialPayments->hasConfiguredGateway($order)) {
				return;
			}

			$lockName = 'order:' . $order->number;
			$mutex = Craft::$app->getMutex();
			$ownsLock = ! $mutex->isAcquired($lockName);
			if ($ownsLock && ! $mutex->acquire($lockName, 5)) {
				$event->isValid = false;
				return;
			}

			if ($ownsLock) {
				Craft::$app->on(\yii\base\Application::EVENT_AFTER_REQUEST, static function () use ($mutex, $lockName): void {
					$mutex->release($lockName);
				});
			}

			$order->setTransactions(null);
			$partialPayments->reconcile($order);
			if (! $partialPayments->appliedAmountsMatch($order)) {
				throw new \craft\commerce\errors\PaymentException(Craft::t('foster-checkout', 'partialPayment.creditChanged'));
			}

			if (Order::find()->id($order->id)->isCompleted(true)->exists()) {
				$event->isValid = false;
				return;
			}

			if ($partialPayments->hasApplied($order)) {
				$remainingAmount = $partialPayments->remainingAmount($order);
				if ($remainingAmount <= 0) {
					$event->isValid = false;
					return;
				}

				$order->setPaymentAmount($remainingAmount);
			}
		}, null, false);
	}

	private function registerPartialAuthorizations(): void
	{
		Event::on(Order::class, Order::EVENT_AFTER_SAVE, function (ElementModelEvent $event): void {
			/** @var Order $order */
			$order = $event->sender;
			$this->getPartialPayments()->reconcile($order);
		});

		Event::on(Order::class, Order::EVENT_BEFORE_SAVE, function (ElementModelEvent $event): void {
			/** @var Order $order */
			$order = $event->sender;
			$partial = $this->getPartialPayments();
			if ($order->isCompleted && $partial->hasApplied($order)
				&& ! Order::find()->id($order->id)->isCompleted(true)->exists()
				&& \craft\commerce\helpers\Currency::round($order->getTotalPaid() + $order->getTotalAuthorized(), $order->currency) < $order->getTotalPrice()) {
				$order->isCompleted = false;
				$order->dateOrdered = null;
				$order->addError('payment', Craft::t('foster-checkout', 'partialPayment.remainingBalanceRequired'));
				$event->isValid = false;
			}
		});

		Event::on(Order::class, Order::EVENT_AFTER_COMPLETE_ORDER, function (Event $event): void {
			/** @var Order $order */
			$order = $event->sender;
			$this->getPartialPayments()->capture($order);
		});

		Event::on(Order::class, Order::EVENT_BEFORE_DELETE, function (Event $event): void {
			/** @var Order $order */
			$order = $event->sender;
			if (! $order->isCompleted) {
				$this->getPartialPayments()->releaseAll($order);
			}
		});
	}

	/**
	 * Refuse changes and payments on a cart that is paid but incomplete, since a later payment would charge only the difference.
	 */
	private function lockPaidCarts(): void
	{
		Event::on(Order::class, Order::EVENT_BEFORE_SAVE, function (ElementModelEvent $event): void {
			$controller = Craft::$app->controller;
			if (! $controller instanceof CartController || $controller->action?->id !== 'update-cart' || $this->isStaffRequest()) {
				return;
			}

			/** @var Order $order */
			$order = $event->sender;
			// Commerce owns the update-cart mutex here; repeat the check after acquiring it to cover a concurrent Apply.
			$order->setTransactions(null);
			if ($this->getPartialPayments()->authorizedAmount($order) > 0) {
				$this->getPartialPayments()->prepareCartChange($order);
			}

			if ($this->getPartialPayments()->hasPurchasedPayment($order)) {
				$order->addError('partialPayment', Craft::t('foster-checkout', 'partialPayment.removeToEdit'));
				$event->isValid = false;
			}
		});

		$lockedActions = [
			CartController::class => ['update-cart', 'forget-cart'],
			PaymentsController::class => ['pay'],
			FosterCheckoutCartController::class => ['delete'],
			VoucherController::class => ['add-code'],
			'verbb\giftvoucher\controllers\CartController' => ['add-code', 'remove-code'],
		];

		foreach ($lockedActions as $controllerClass => $actionIds) {
			Event::on(
				$controllerClass,
				WebController::EVENT_BEFORE_ACTION,
				function (ActionEvent $actionEvent) use ($actionIds): void {
					$actionId = $actionEvent->action->id;

					if (! in_array($actionId, $actionIds, true) || $this->isStaffRequest()) {
						return;
					}

					$order = $this->requestedOrder($actionId);
					$nativeCartUpdate = $actionEvent->action->controller instanceof CartController && $actionId === 'update-cart';
					if ($order instanceof Order && ! $order->isCompleted && $actionId !== 'pay' && ! $nativeCartUpdate
						&& $this->getPartialPayments()->authorizedAmount($order) > 0) {
						$this->getPartialPayments()->prepareCartChange($order);
						if ($actionId === 'forget-cart') {
							$this->getPartialPayments()->releaseAll($order);
						}
					}

					if ($order instanceof Order && $actionId !== 'pay' && ! $nativeCartUpdate) {
						$partialPayments = $this->getPartialPayments();
						if ($partialPayments->hasApplied($order) || $partialPayments->hasConfiguredGateway($order)) {
							$lockName = 'order:' . $order->number;
							$mutex = Craft::$app->getMutex();
							if (! $mutex->isAcquired($lockName) && ! $mutex->acquire($lockName, 5)) {
								throw new \yii\web\HttpException(503, Craft::t('foster-checkout', 'partialPayment.cartBusy'));
							}

							Craft::$app->on(\yii\base\Application::EVENT_AFTER_REQUEST, static function () use ($mutex, $lockName): void {
								$mutex->release($lockName);
							});
							$order->setTransactions(null);
						}
					}

					if ($order instanceof Order && $this->getPartialPayments()->hasPurchasedPayment($order) && ! $order->isCompleted && $actionId !== 'pay') {
						/** @var WebController $controller */
						$controller = $actionEvent->action->controller;
						$message = Craft::t('foster-checkout', 'partialPayment.removeToEdit');
						Craft::$app->getSession()->setError($message);
						$response = $controller->request->getAcceptsJson()
							? $controller->asFailure($message, [
								'error' => $message,
							])
							: $controller->redirect(UrlHelper::siteUrl($this->getCheckout()->settings()->paths->checkout . ($this->getCheckout()->settings()->options->isSinglePageCheckout() ? '' : '/payment')));
						Craft::$app->end(0, $response);
					}

					if (! $order instanceof Order || ! $this->getCheckout()->isPaidButIncomplete($order)) {
						return;
					}

					$completed = $this->getCheckout()->completePaidCart($order);

					// Let the customer forget a cart that won't complete, so they can shop again while staff resolve it.
					// Refuse a delete, since a trashed order hides its payment from the Orders index.
					if (! $completed && $actionId === 'forget-cart') {
						return;
					}

					/** @var WebController $controller */
					$controller = $actionEvent->action->controller;
					$actionEvent->isValid = false;

					if ($completed) {
						$message = Craft::t('foster-checkout', 'cart.paidCartCompleted');
						$response = $controller->request->getAcceptsJson()
							? $controller->asFailure($message, [
								'error' => $message,
								'redirect' => $this->confirmationUrl($order),
							])
							: $controller->redirect($this->confirmationUrl($order));
					} else {
						$message = Craft::t('foster-checkout', $order->getTotalPaid() > 0 ? 'cart.paidButIncomplete' : 'cart.authorizedButIncomplete');
						$response = $controller->asFailure($message, [
							'error' => $message,
						]);
					}

					// End with the response now, since a refused action otherwise renders the posted page
					if ($response !== null) {
						Craft::$app->end(0, $response);
					}
				}
			);
		}
	}

	/**
	 * Whether the request comes from staff managing orders in the control panel, where staff payments are made.
	 */
	private function isStaffRequest(): bool
	{
		return Craft::$app->getRequest()->getIsCpRequest() && Craft::$app->getUser()->checkPermission('commerce-manageOrders');
	}

	/**
	 * Read the order the way each locked action reads it.
	 */
	private function requestedOrder(string $actionId): ?Order
	{
		/** @var Commerce $commerce */
		$commerce = Commerce::getInstance();
		/** @var WebRequest $request */
		$request = Craft::$app->getRequest();

		$number = match ($actionId) {
			'update-cart' => $request->getBodyParam('number'),
			'pay' => $request->getParam('number'),
			default => null,
		};

		$order = is_string($number) && $number !== '' ? $commerce->getOrders()->getOrderByNumber($number) : null;

		// Leave a visitor without a cart alone, since loading one for forget-cart would create it
		if ($order === null && ! $commerce->getCarts()->getHasSessionCartNumber()) {
			return null;
		}

		return $order ?? $commerce->getCarts()->getCart();
	}

	private function confirmationUrl(Order $order): string
	{
		return UrlHelper::siteUrl($this->getCheckout()->settings()->paths->checkout . '/order', [
			'number' => $order->number,
			'success' => 'true',
		]);
	}

	/**
	 * Keep cart and checkout pages out of page caches, since each shows one customer's cart.
	 */
	private function keepCartPagesUncached(): void
	{
		if (! $this->isCartOrCheckoutRequest()) {
			return;
		}

		// Exclude the page from Blitz directly, since a config file can replace a site's Blitz exclusions
		Event::on(
			'putyourlightson\blitz\services\CacheRequestService',
			'isCacheableRequest',
			static function (CancelableEvent $cancelableEvent): void {
				$cancelableEvent->isValid = false;
			}
		);

		/** @var Response $response */
		$response = Craft::$app->getResponse();

		// Set the headers just before sending, since Blitz sets Cache-Control during app init, after this handler
		$response->on(
			YiiResponse::EVENT_BEFORE_SEND,
			static function () use ($response): void {
				$response->setNoCacheHeaders();
			}
		);
	}

	private function isCartOrCheckoutRequest(): bool
	{
		if ($this->checkoutRequestPath() !== null) {
			return true;
		}

		$request = Craft::$app->getRequest();

		return $request instanceof WebRequest
			&& $request->getIsSiteRequest()
			&& $request->getPathInfo() === $this->getCheckout()->settings()->paths->cart;
	}

	/**
	 * Hand a contributed field its posted value, since the order layout has no field to store it on.
	 *
	 * Hook validation, since the cart is already saved once before the posted data is applied.
	 */
	private function applyCheckoutFieldsOnCartUpdate(): void
	{
		Event::on(
			Order::class,
			Model::EVENT_BEFORE_VALIDATE,
			function (ModelEvent $modelEvent): void {
				$request = $this->cartUpdateRequest();

				if (! $request instanceof WebRequest) {
					return;
				}

				$values = $request->getBodyParam('fields');

				if (! is_array($values)) {
					return;
				}

				/** @var Order $order */
				$order = $modelEvent->sender;

				/** @var array<string, mixed> $values */
				// Never set true, since that would undo an earlier handler's refusal
				if (! $this->getCheckoutFieldLayouts()->applyCheckoutFields($order, $values)) {
					$modelEvent->isValid = false;
				}
			}
		);
	}

	/**
	 * Apply a saved address of the order's customer.
	 *
	 * Hook validation, so the required address field rules read the address that was picked.
	 */
	private function applyCustomerAddressesOnCartUpdate(): void
	{
		Event::on(
			Order::class,
			Model::EVENT_BEFORE_VALIDATE,
			function (ModelEvent $modelEvent): void {
				$request = $this->cartUpdateRequest();

				if (! $request instanceof WebRequest) {
					return;
				}

				/** @var Order $order */
				$order = $modelEvent->sender;

				$this->getCheckout()->applyCustomerAddresses($order, $request);
			}
		);
	}

	/**
	 * Select the first shipping method during a single-page save, since autoSetShippingMethod() stops when the store setting is off.
	 */
	private function selectSinglePageShippingMethod(): void
	{
		Event::on(Order::class, Order::EVENT_BEFORE_SAVE, function (ElementModelEvent $event): void {
			/** @var Order $order */
			$order = $event->sender;

			if ($order->isCompleted || ! in_array($order->shippingMethodHandle, [null, ''], true) || ! $this->cartUpdateRequest() instanceof WebRequest || ! $this->isSinglePageJsonRequest() || ! $order->getShippingAddress() instanceof Address || ! $order->hasShippableItems()) {
				return;
			}

			$order->shippingMethodHandle = (string) array_key_first($order->getAvailableShippingMethodOptions());
		});
	}

	private function cartUpdateRequest(): ?WebRequest
	{
		$request = Craft::$app->getRequest();

		if (! $request instanceof WebRequest || ! $request->getIsSiteRequest()) {
			return null;
		}

		$controller = Craft::$app->controller;

		if (! $controller instanceof CartController || $controller->action?->id !== 'update-cart') {
			return null;
		}

		return $request;
	}

	private function registerTemplateRoots(): void
	{
		Event::on(
			View::class,
			View::EVENT_REGISTER_SITE_TEMPLATE_ROOTS,
			static function (RegisterTemplateRootsEvent $event): void {
				$event->roots['foster-checkout'] = __DIR__ . '/templates';
			}
		);
	}

	/**
	 * Commerce ships every variant, so a product condition is the only per-build answer.
	 */
	private function markNotShippableProducts(): void
	{
		Event::on(
			Purchasables::class,
			Purchasables::EVENT_PURCHASABLE_SHIPPABLE,
			function (PurchasableShippableEvent $purchasableShippableEvent): void {
				/** @var Settings $settings */
				$settings = $this->getSettings();
				$purchasable = $purchasableShippableEvent->purchasable;

				if ($settings->notShippableProducts === [] || ! $purchasable instanceof Variant) {
					return;
				}

				$product = $purchasable->getOwner();

				if (! $product instanceof Product) {
					return;
				}

				$this->notShippableProductsCondition ??= $settings->getNotShippableProductsCondition();

				if ($this->notShippableProductsCondition->matchElement($product)) {
					$purchasableShippableEvent->isShippable = false;
				}
			}
		);
	}

	private function registerPermissions(): void
	{
		Event::on(
			UserPermissions::class,
			UserPermissions::EVENT_REGISTER_PERMISSIONS,
			static function (RegisterUserPermissionsEvent $event): void {
				$event->permissions[] = [
					'heading' => Craft::t(self::HANDLE, 'nav.checkout'),
					'permissions' => [
						self::PERMISSION_VIEW_CONTENT => [
							'label' => Craft::t(self::HANDLE, 'permission.viewContent'),
							'nested' => [
								self::PERMISSION_EDIT_CONTENT => [
									'label' => Craft::t(self::HANDLE, 'permission.editContent'),
									'warning' => Craft::t(self::HANDLE, 'permission.editContentWarning'),
								],
							],
						],
						self::PERMISSION_MANAGE_APPEARANCE => [
							'label' => Craft::t(self::HANDLE, 'permission.manageAppearance'),
						],
						self::PERMISSION_MANAGE_FEATURES => [
							'label' => Craft::t(self::HANDLE, 'permission.manageFeatures'),
						],
						self::PERMISSION_MANAGE_SETTINGS => [
							'label' => Craft::t(self::HANDLE, 'permission.manageSettings'),
						],
					],
				];
			}
		);
	}

	private function addCountyToUkAddresses(): void
	{
		Event::on(
			Addresses::class,
			Addresses::EVENT_DEFINE_USED_FIELDS,
			static function (DefineAddressFieldsEvent $event): void {
				if ($event->countryCode === 'GB') {
					$event->fields[] = AddressField::ADMINISTRATIVE_AREA;
				}
			}
		);
	}

	private function labelUkAdministrativeAreaAsCounty(): void
	{
		Event::on(
			Addresses::class,
			Addresses::EVENT_DEFINE_FIELD_LABEL,
			static function (DefineAddressFieldLabelEvent $event): void {
				if (
					$event->countryCode === 'GB' &&
					$event->field === AddressField::ADMINISTRATIVE_AREA
				) {
					$event->label = 'County';
				}
			}
		);
	}

	private function addCheckoutStateToCartResponses(): void
	{
		Event::on(
			BaseFrontEndController::class,
			BaseFrontEndController::EVENT_MODIFY_CART_INFO,
			function (ModifyCartInfoEvent $event): void {
				if (! $this->isSinglePageJsonRequest()) {
					return;
				}

				$cart = $event->cart;
				if (! $cart instanceof Order) {
					return;
				}

				$live = $this->getCheckout()->checkoutLiveState($cart);

				if ($this->singlePageCouponCodeError !== null) {
					$live['couponCodeError'] = $this->singlePageCouponCodeError;
					$this->singlePageCouponCodeError = null;
				}

				// A site rule can strip a code and report it with setError(), which no JSON response carries
				$request = Craft::$app->getRequest();

				if ($request instanceof WebRequest && $request->getBodyParam('action') === self::VOUCHER_ACTION) {
					$flashedError = Craft::$app->getSession()->getFlash('error');

					if (is_string($flashedError) && $flashedError !== '') {
						$live['voucherCodeError'] = $flashedError;
					}
				}

				$event->cartInfo['fosterCheckout'] = $live;
			}
		);
	}

	// Commerce persists a coupon notice on the order, so the cart page would have to write on a
	// GET to show it once. A flash is read once instead.
	private function flashOrderNoticesOnce(): void
	{
		Event::on(
			Order::class,
			Order::EVENT_BEFORE_APPLY_ADD_NOTICE,
			function (OrderNoticeEvent $event): void {
				if (! Craft::$app->getRequest()->getIsSiteRequest()) {
					return;
				}

				$orderNotice = $event->orderNotice;

				if ($orderNotice->attribute === 'couponCode') {
					if ($this->isSinglePageJsonRequest()) {
						$this->singlePageCouponCodeError = $orderNotice->message;
					} else {
						Craft::$app->getSession()->setFlash('couponCodeError', $orderNotice->message);
					}

					$event->isValid = false;

					return;
				}

				if ($orderNotice->type === self::LINE_ITEM_REMOVED_NOTICE && ! $this->isSinglePageJsonRequest()) {
					$this->flashRemovedLineItem($orderNotice->message);

					$event->isValid = false;
				}
			}
		);
	}

	// Commerce drops a line item it can no longer sell and says so only in a notice, so a cart can
	// empty with nothing shown. One purchasable can lose several line items in the same save.
	private function flashRemovedLineItem(string $message): void
	{
		if (in_array($message, $this->removedLineItemMessages, true)) {
			return;
		}

		$this->removedLineItemMessages[] = $message;

		Craft::$app->getSession()->setFlash('error', implode(' ', $this->removedLineItemMessages));
	}

	// commerceguys/addressing ships no GB subdivisions, so the store lists its own
	private function listUkCounties(): void
	{
		Event::on(
			Addresses::class,
			Addresses::EVENT_DEFINE_ADDRESS_SUBDIVISIONS,
			static function (DefineAddressSubdivisionsEvent $event): void {
				if (count($event->parents) === 1 && $event->parents[0] === 'GB') {
					$event->subdivisions = self::UK_COUNTIES;
				}
			}
		);
	}
}
