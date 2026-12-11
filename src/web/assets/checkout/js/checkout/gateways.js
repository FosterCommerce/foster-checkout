const CARD_FIELDS = ['number', 'month', 'year', 'cvv'];

// Treat an older mount as failed, since Commerce Stripe's pay request has no error handler
const STRIPE_MOUNT_LIMIT_MS = 15000;

const STRIPE_LOADING_LIMIT_MS = 60000;

// Accept.js response codes, from Authorize.net's API reference
const AUTHORIZE_ERROR_FIELDS = {
	E_WC_04: 'number',
	E_WC_05: 'number',
	E_WC_06: 'month',
	E_WC_07: 'year',
	E_WC_08: 'year',
	E_WC_15: 'cvv',
};

const stripeFormRendered = (form) =>
	Boolean(
		form.querySelector('.stripe-payment-element')?.childElementCount ||
		form.querySelector('.stripe-error-message')?.textContent?.trim()
	);

const whenStripeFormSettles = (form, isSettled, limitMs, onSettled) => {
	const finish = () => {
		observer.disconnect();
		clearTimeout(timer);
		onSettled();
	};
	const observer = new MutationObserver(() => {
		if (isSettled()) {
			finish();
		}
	});
	const timer = setTimeout(finish, limitMs);

	observer.observe(form, {
		childList: true,
		subtree: true,
		characterData: true,
	});
};

// Time the placeholder apart from stripeMountPending, which clears at its limit during a slow pay request
const showPlaceholderWhileStripeRenders = (form, setLoading) => {
	setLoading(true);
	whenStripeFormSettles(
		form,
		() => stripeFormRendered(form),
		STRIPE_LOADING_LIMIT_MS,
		() => setLoading(false)
	);
};

// Loading placeholder for the multi-page payment step, which has no SinglePageCheckout component
export const StripeLoadingPlaceholder = () => ({
	stripeFormLoading: false,

	init() {
		const form = this.$el.querySelector('.stripe-payment-elements-form');

		// Skip another payment form type, since EVENT_DEFINE_PAYMENT_FORM_PARAMS can replace the elements form
		if (!form) {
			return;
		}

		showPlaceholderWhileStripeRenders(form, (loading) => {
			this.stripeFormLoading = loading;
		});
	},
});

/**
 * Payment gateway forms, and the card fields Authorize.net injects.
 *
 * Single-page saves the cart as the customer types, so a mounted Stripe or PayPal form holds a
 * stale total and has to be torn down and rebuilt.
 */
export const gatewayHandling = () => ({
	async onPaySubmit(event) {
		// Commerce's Authorize.net form submits itself through Accept.js
		if (event.submitter?.id?.endsWith('authorizeSubmit')) {
			return;
		}

		event.preventDefault();
		event.stopPropagation();

		// Block paying until the Stripe mount's pay request returns
		if (!this.canPay || this.stripeMountPending) {
			return;
		}

		if (!this.deliveryReadyForPay) {
			this.panelFieldsReady('delivery', null, true);
			return;
		}

		if (
			!this.hasEmail ||
			!this.hasShippingSelection ||
			(!this.cartHasShippingAddress && this.collectShipping) ||
			!this.hasShippingMethod ||
			!this.hasBilling
		) {
			this.panelFieldsReady('delivery', null, true);
			return;
		}

		const mollieMethod = this.checkedMollieMethod();

		this.paying = true;

		// Wait for the running save, since saveCart queues a save made while one runs instead of sending it
		if (this.saving) {
			await new Promise((resolve) => {
				this.resolveSaves = resolve;
			});
		}

		const payloadChanged =
			JSON.stringify(this.buildPayload()) !== this.lastSaved;

		if (this.saveTimer || payloadChanged) {
			if (this.saveTimer) {
				clearTimeout(this.saveTimer);
				this.saveTimer = null;
			}

			await this.saveCart({ panel: 'payment' });
			if (this.statusTone === 'error') {
				this.paying = false;
				return;
			}
		}

		// Stop the pay submit when the shown Mollie list no longer includes the chosen method
		await this.$nextTick();
		const mollieMethodsShown =
			this.paymentFormEl.querySelector('[data-mollie-payment-methods]') !==
			null;
		if (
			mollieMethod &&
			mollieMethodsShown &&
			this.checkedMollieMethod() !== mollieMethod
		) {
			this.paying = false;
			return;
		}

		this.lastSaved = JSON.stringify(this.buildPayload());
		this.paymentFormEl?.submit();
	},

	checkedMollieMethod() {
		return (
			this.paymentFormEl.querySelector(
				'input[data-mollie-payment-method]:checked'
			)?.value ?? ''
		);
	},

	bindPayOverlay() {
		const form = this.paymentFormEl;
		form.addEventListener(
			'click',
			(event) => {
				const button = event.target.closest('[id$="authorizeSubmit"]');
				if (!button || !this.canPay) {
					return;
				}

				this.wrapAuthorizeHandler();
			},
			true
		);
		form.addEventListener('input', (event) => {
			const input = event.target;
			if (
				input &&
				CARD_FIELDS.some((name) => input.id && input.id.endsWith(name))
			) {
				this.clearCardError(input);
			}
		});
	},

	wrapAuthorizeHandler() {
		if (!this.cardInput('authorizeSubmit')) {
			return;
		}

		this.wrapCardFields();
		const checkout = this;

		// Accept.js exposes this global and Commerce's form calls it directly, so the card is
		// checked by wrapping it. Kept once, since a reinit would otherwise wrap the wrapper.
		if (
			!this.originalSendPayment &&
			typeof window.sendPaymentDataToAnet === 'function'
		) {
			this.originalSendPayment = window.sendPaymentDataToAnet;
			window.sendPaymentDataToAnet = async function (...args) {
				if (!checkout.canPay || !checkout.checkCard()) {
					checkout.paying = false;
					return;
				}

				checkout.paying = true;

				if (checkout.saveTimer) {
					clearTimeout(checkout.saveTimer);
					checkout.saveTimer = null;
				}

				const payloadChanged =
					JSON.stringify(checkout.buildPayload()) !== checkout.lastSaved;

				if (payloadChanged || checkout.saving) {
					await checkout.saveCart({ panel: 'payment' });
					if (checkout.statusTone === 'error') {
						checkout.paying = false;
						return;
					}
				}

				return checkout.originalSendPayment.apply(this, args);
			};
		}

		if (
			this.originalAuthorizeHandler ||
			typeof window.responseHandler !== 'function'
		) {
			return;
		}

		this.originalAuthorizeHandler = window.responseHandler;
		window.responseHandler = function (...args) {
			const response = args[0];
			if (response?.messages?.resultCode === 'Error') {
				checkout.paying = false;
				checkout.showAuthorizeErrors(response);
				return;
			}

			return checkout.originalAuthorizeHandler.apply(this, args);
		};
	},

	cardInput(name) {
		const form = this.paymentFormEl;
		if (!form) {
			return null;
		}

		return form.querySelector(`[id$="${name}"]`);
	},

	wrapCardFields() {
		CARD_FIELDS.forEach((name) => {
			const input = this.cardInput(name);
			if (!input?.parentElement || input.parentElement.dataset.fcCardField) {
				return;
			}

			const wrap = document.createElement('div');
			wrap.dataset.fcCardField = name;
			wrap.className = 'min-w-0';
			input.parentElement.insertBefore(wrap, input);
			wrap.appendChild(input);
		});
	},

	clearCardError(input) {
		if (!input) {
			return;
		}

		input.classList.remove('border-red-500');
		input.removeAttribute('aria-invalid');
		const wrap = input.parentElement;
		const note =
			wrap && wrap.dataset.fcCardField
				? wrap.querySelector('[data-fc-card-error]')
				: input.nextElementSibling;
		if (note && note.dataset.fcCardError) {
			note.remove();
		}
	},

	clearCardErrors() {
		CARD_FIELDS.forEach((name) => {
			this.clearCardError(this.cardInput(name));
		});
	},

	showCardErrors(errors) {
		this.clearCardErrors();
		this.wrapCardFields();

		let first = null;
		Object.entries(errors).forEach(([name, message]) => {
			const input = this.cardInput(name);
			if (!input || !message) {
				return;
			}

			input.classList.add('border-red-500');
			input.setAttribute('aria-invalid', 'true');
			const note = document.createElement('p');
			note.dataset.fcCardError = name;
			note.className = 'mt-1 text-sm leading-snug text-red-500';
			note.textContent = message;
			input.parentElement.appendChild(note);
			if (!first) {
				first = input;
			}
		});

		if (first) {
			first.focus();
		}
	},

	checkCard() {
		const number = String(this.cardInput('number')?.value || '').replace(
			/\s+/g,
			''
		);
		const monthValue = String(this.cardInput('month')?.value || '').trim();
		const yearValue = String(this.cardInput('year')?.value || '').trim();
		const cvv = String(this.cardInput('cvv')?.value || '').replace(/\s+/g, '');
		const month = parseInt(monthValue, 10);
		const errors = {};

		if (!/^\d{13,19}$/.test(number)) {
			errors.number = this.cardNumberError;
		}

		if (!/^\d{1,2}$/.test(monthValue) || month < 1 || month > 12) {
			errors.month = this.cardMonthError;
		}

		if (!/^\d{2}$|^\d{4}$/.test(yearValue)) {
			errors.year = this.cardYearError;
		} else if (!errors.month) {
			const year =
				yearValue.length === 2
					? 2000 + parseInt(yearValue, 10)
					: parseInt(yearValue, 10);
			const expires = new Date(year, month, 0, 23, 59, 59);
			if (expires < new Date()) {
				errors.year = this.cardExpiredError;
			}
		}

		if (!/^\d{3,4}$/.test(cvv)) {
			errors.cvv = this.cardCvvError;
		}

		this.showCardErrors(errors);
		return Object.keys(errors).length === 0;
	},

	showAuthorizeErrors(response) {
		const labels = {
			E_WC_05: this.cardNumberError,
			E_WC_06: this.cardMonthError,
			E_WC_07: this.cardYearError,
			E_WC_08: this.cardExpiredError,
			E_WC_15: this.cardCvvError,
		};
		const errors = {};

		(response.messages.message || []).forEach((item) => {
			const name = AUTHORIZE_ERROR_FIELDS[item.code] || 'number';
			errors[name] = labels[item.code] || item.text || this.cardNumberError;
		});

		this.showCardErrors(errors);
	},

	syncPayButtons() {
		const form = this.paymentFormEl;
		if (!form) {
			return;
		}

		const allowed = this.canPay && !this.paying && !this.stripeMountPending;
		const label = this.payButtonLabel;
		form
			.querySelectorAll(
				'button[type="submit"], [id$="authorizeSubmit"], .stripe-payment-elements-submit-button'
			)
			.forEach((button) => {
				button.disabled = !allowed;
				// A gateway renders its own button, so the disabled look is applied here rather than in the markup
				button.classList.toggle('opacity-50', !allowed);
				button.classList.toggle('cursor-not-allowed', !allowed);
				if (label && !button.closest('.paypal-rest-form')) {
					button.textContent = label;
				}
			});
	},

	invalidatePaypalCheckout() {
		const wrapper = this.rootEl.querySelector('.paypal-rest-form');
		const renderDiv = wrapper?.firstElementChild;
		if (!wrapper || !renderDiv) {
			return;
		}

		if (
			!renderDiv.childElementCount &&
			!String(renderDiv.innerHTML || '').trim()
		) {
			return;
		}

		renderDiv.innerHTML = '';
		delete wrapper.dataset.fcPaypalInit;
		this.paypalInvalidated = true;
	},

	maybeReinitPaypalCheckout() {
		if (!this.paypalInvalidated) {
			return;
		}

		this.paypalInvalidated = false;

		if (!this.rootEl.querySelector('.paypal-rest-form')) {
			return;
		}

		this.initPaypal();
	},

	restorePaypalIfSkipped() {
		if (this.paypalInvalidated && !this.saving && !this.saveTimer) {
			this.maybeReinitPaypalCheckout();
		}
	},

	// Rewrite the billing details the payment element pre-fills, since it mounts from the address the page was rendered with
	applyStripeBillingDefaults(billingAddress) {
		const form = this.rootEl.querySelector('.stripe-payment-elements-form');
		if (!form) {
			return;
		}

		const elementOptions = JSON.parse(form.dataset.elementOptions);

		elementOptions.defaultValues = {
			...elementOptions.defaultValues,
			billingDetails: {
				name: billingAddress.fullName ?? '',
				// Keep the rendered email when signed in, since an EVENT_DEFINE_PAYMENT_FORM_PARAMS handler can set it
				email: this.loggedIn
					? (elementOptions.defaultValues?.billingDetails?.email ?? this.email)
					: this.email,
				// Passed so Link stops asking for a number the address form already collected
				phone: billingAddress[this.addressPhoneFieldHandle] ?? '',
				address: {
					country: billingAddress.countryCode ?? '',
					line1: billingAddress.addressLine1 ?? '',
					line2: billingAddress.addressLine2 ?? '',
					city: billingAddress.locality ?? '',
					postal_code: billingAddress.postalCode ?? '',
					state: billingAddress.administrativeArea ?? '',
				},
			},
		};

		const nextOptions = JSON.stringify(elementOptions);

		if (nextOptions === form.dataset.elementOptions) {
			return;
		}

		form.dataset.elementOptions = nextOptions;
		this.stripeOptionsChanged = true;
	},

	invalidateStripeCheckout() {
		const form = this.rootEl.querySelector('.stripe-payment-elements-form');
		if (!form) {
			return;
		}

		if (this.stripeMountInFlight(form)) {
			this.remountStripeWhenRendered(form);
			return;
		}

		const paymentElement = form.querySelector('.stripe-payment-element');
		const hasMounted =
			Boolean(paymentElement?.childElementCount) ||
			Boolean(String(paymentElement?.innerHTML || '').trim());
		const hasHandler = Boolean(form.handlerInstance);

		if (hasMounted || hasHandler) {
			const clone = form.cloneNode(true);
			const clonePayment = clone.querySelector('.stripe-payment-element');
			if (clonePayment) {
				clonePayment.innerHTML = '';
			}

			const cloneError = clone.querySelector('.stripe-error-message');
			if (cloneError) {
				cloneError.textContent = '';
			}

			// Replacing the node is what drops Stripe Elements' own listeners; they are not exposed
			form.replaceWith(clone);
		}

		this.stripeInvalidated = true;
	},

	// One remount per tick, since a second replaces the node the first is still mounting into
	scheduleStripeReinit() {
		// Skip mounting at a zero total, since the mount's pay request would complete a free order
		if (
			!this.canPay ||
			this.paying ||
			this.stripeReinitQueued ||
			Number(this.totals.total) === 0
		) {
			return;
		}

		const form = this.rootEl.querySelector('.stripe-payment-elements-form');

		if (!form) {
			return;
		}

		// Wait for the in-flight mount to render before replacing its form
		if (this.stripeMountInFlight(form)) {
			this.remountStripeWhenRendered(form);
			return;
		}

		// Mounting posts the total, so rebuild a mounted form only when the total changes
		const total = Number(this.totals.total);
		const isMounted = Boolean(
			form.querySelector('.stripe-payment-element')?.childElementCount
		);

		if (
			isMounted &&
			this.stripeMountedTotal === total &&
			!this.stripeOptionsChanged
		) {
			return;
		}

		this.stripeReinitQueued = true;
		this.stripeFormLoading = !isMounted;

		this.$nextTick(async () => {
			// Save the cart first, since Stripe's pay button confirms without saving it
			await this.saveCart({ panel: 'payment' });

			this.stripeReinitQueued = false;
			// Recheck after the save, which can fail or bring the total to zero
			if (!this.canPay || Number(this.totals.total) === 0) {
				this.stripeFormLoading = false;
				return;
			}

			this.stripeOptionsChanged = false;
			this.stripeMountedTotal = Number(this.totals.total);
			this.invalidateStripeCheckout();
			this.maybeReinitStripeCheckout();
		});
	},

	stripeMountInFlight(form) {
		return (
			Boolean(form.handlerInstance) &&
			Date.now() - (form.mountStartedAt ?? 0) < STRIPE_MOUNT_LIMIT_MS &&
			!stripeFormRendered(form)
		);
	},

	remountStripeWhenRendered(form) {
		if (form.remountPending) {
			return;
		}

		form.remountPending = true;
		whenStripeFormSettles(
			form,
			() => !this.stripeMountInFlight(form),
			form.mountStartedAt + STRIPE_MOUNT_LIMIT_MS - Date.now(),
			() => {
				form.remountPending = false;
				this.scheduleStripeReinit();
			}
		);
	},

	maybeReinitStripeCheckout() {
		if (!this.stripeInvalidated) {
			return;
		}

		this.stripeInvalidated = false;

		const form = this.rootEl.querySelector('.stripe-payment-elements-form');

		// Mount only the selected Stripe form, since a mount posts the payment form with whichever gateway is selected
		if (!form || Number(form.dataset.gatewayId) !== Number(this.gatewayId)) {
			return;
		}

		if (typeof initStripe !== 'function') {
			return;
		}

		this.mountStripe(form);
		this.$nextTick(() => this.syncPayButtons());
	},

	// Stamp the form, so a mount that never renders can time out
	mountStripe(form) {
		form.mountStartedAt = Date.now();
		this.stripeMountPending = true;
		this.stripeMountNumber += 1;
		const mountNumber = this.stripeMountNumber;
		initStripe();
		this.clearPendingWhenMounted(form, mountNumber);
		showPlaceholderWhileStripeRenders(form, (loading) => {
			if (this.stripeMountNumber === mountNumber) {
				this.stripeFormLoading = loading;
			}
		});
	},

	// Clear the flag only for the latest mount, since an earlier mount's timer can fire during a later one
	clearPendingWhenMounted(form, mountNumber) {
		whenStripeFormSettles(
			form,
			() => !this.stripeMountInFlight(form),
			STRIPE_MOUNT_LIMIT_MS,
			() => {
				if (this.stripeMountNumber === mountNumber) {
					this.stripeMountPending = false;
				}
			}
		);
	},

	restoreStripeIfSkipped() {
		if (this.stripeInvalidated && !this.saving && !this.saveTimer) {
			this.scheduleStripeReinit();
		}
	},

	initPaypal(attempt = 0) {
		if (this.paypalInitTimer) {
			clearTimeout(this.paypalInitTimer);
			this.paypalInitTimer = null;
		}

		// Commerce renders this wrapper with the gateway form
		const wrapper = this.rootEl.querySelector('.paypal-rest-form');
		if (!wrapper) {
			// A missing wrapper means this gateway is not selected, so stop early
			if (attempt >= 5) {
				return;
			}

			this.paypalInitTimer = setTimeout(() => {
				this.initPaypal(attempt + 1);
			}, 200);
			return;
		}

		if (wrapper.dataset.fcPaypalInit === 'true') {
			return;
		}

		if (
			typeof window.paypal_checkout_sdk === 'undefined' ||
			typeof window.initPaypalCheckout !== 'function' ||
			!wrapper.firstElementChild
		) {
			// The SDK is a third-party script, so it gets the longer budget
			if (attempt >= 50) {
				return;
			}

			this.paypalInitTimer = setTimeout(() => {
				this.initPaypal(attempt + 1);
			}, 200);
			return;
		}

		// Mark it initialized without calling in, since the buttons are already rendered
		if (wrapper.firstElementChild.childElementCount) {
			wrapper.dataset.fcPaypalInit = 'true';
			return;
		}

		wrapper.dataset.fcPaypalInit = 'true';
		window.initPaypalCheckout();
	},
});
