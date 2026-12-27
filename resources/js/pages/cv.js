import Alpine from 'alpinejs';
import { ApiError, apiGet, apiPost, fieldErrors } from '../lib/api';
import { cvBuilder } from '../cv/builder';
import { paymentPrompt } from '../lib/paynow';

/**
 * Guest checkout for a CV writing package (/cv).
 *
 *   POST /api/cv-orders        creates the order and starts the Paynow payment
 *   GET  /api/cv-orders/{token} status; the API re-checks Paynow while pending
 *
 * The server owns the price: the page only names a package. `prices` is the
 * display label per package, `mobileMethods` the methods that need a phone.
 */
Alpine.data('cvOrderForm', (prices = {}, mobileMethods = []) => ({
    name: '',
    email: '',
    phone: '',
    pkg: 'professional' in prices ? 'professional' : (Object.keys(prices)[0] ?? ''),
    method: 'ecocash',
    busy: false,
    error: '',
    phoneError: '',

    get mobile() {
        return mobileMethods.includes(this.method);
    },

    get price() {
        return prices[this.pkg] ?? '';
    },

    /** "Choose <package>" buttons further up the page preselect the package. */
    pick(name) {
        if (name in prices) this.pkg = name;
    },

    async submit() {
        if (this.busy) return;
        this.busy = true;
        this.error = '';
        this.phoneError = '';

        try {
            // Paynow can take a while to answer the initiate call.
            const { data: order } = await apiPost(
                'cv-orders',
                {
                    name: this.name.trim(),
                    email: this.email.trim(),
                    phone: this.phone.trim() || undefined,
                    package: this.pkg,
                    method: this.method,
                },
                { timeoutMs: 30000 },
            );

            if (order.redirect) {
                // Hosted Paynow checkout; it sends the buyer back to /cv/order/<token>.
                window.location.assign(order.redirect);
                return;
            }

            // Mobile money: the phone gets a prompt. Carry the instructions over to
            // the status page, which polls until the payment clears.
            if (order.instructions) {
                try {
                    sessionStorage.setItem(`cv-order:${order.token}`, order.instructions);
                } catch {
                    /* storage unavailable: the status page still works without the text */
                }
            }
            window.location.assign(`/cv/order/${encodeURIComponent(order.token)}`);
        } catch (cause) {
            const fields = fieldErrors(cause);
            if (fields.phone?.[0]) {
                this.phoneError = fields.phone[0];
            } else {
                this.error =
                    cause instanceof ApiError && cause.status !== 0
                        ? (Object.values(fields)[0]?.[0] ?? cause.message)
                        : 'We could not reach the payment service. Check your connection and try again.';
            }
            this.busy = false;
        }
    },
}));

const POLL_MS = 4000;
/** Stop auto-polling after about five minutes; the buyer can still re-check by hand. */
const MAX_POLLS = 75;

/** Order status page (/cv/order/{token}): polls until the payment settles. */
Alpine.data('cvOrderStatus', () => ({
    token: '',
    order: null,
    missing: false,
    checking: false,
    instructions: '',
    polls: 0,
    timer: null,

    init() {
        this.token = decodeURIComponent(window.location.pathname.replace(/\/+$/, '').split('/').pop() ?? '');
        try {
            this.instructions = sessionStorage.getItem(`cv-order:${this.token}`) ?? '';
        } catch {
            /* storage unavailable */
        }
        this.tick();
    },

    destroy() {
        clearTimeout(this.timer);
    },

    /** What to tell the payer while waiting: check the phone and enter the PIN, first. */
    get prompt() {
        return paymentPrompt(this.order?.method, this.instructions);
    },

    get state() {
        if (this.missing) return 'missing';
        if (!this.order) return 'loading';
        return ['paid', 'failed'].includes(this.order.status) ? this.order.status : 'pending';
    },

    get money() {
        if (!this.order) return '';
        const symbol = this.order.currency === 'USD' ? '$' : `${this.order.currency} `;
        return `${symbol}${(this.order.amount / 100).toFixed(2)}`;
    },

    async check() {
        this.checking = true;
        try {
            const { data } = await apiGet(`cv-orders/${encodeURIComponent(this.token)}`, { timeoutMs: 20000 });
            this.order = data;
            return data;
        } catch (cause) {
            if (cause instanceof ApiError && cause.status === 404) this.missing = true;
            return null; // anything else is transient: keep the last known state and retry
        } finally {
            this.checking = false;
        }
    },

    async tick() {
        clearTimeout(this.timer);
        const next = await this.check();
        if (this.missing) return;
        if (next && next.status !== 'pending') return;
        if (++this.polls < MAX_POLLS) this.timer = setTimeout(() => this.tick(), POLL_MS);
    },
}));

Alpine.data('cvBuilder', cvBuilder);
