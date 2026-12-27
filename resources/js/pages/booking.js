import Alpine from 'alpinejs';
import { ApiError, apiGet, apiPost, apiPostForm, fieldErrors } from '../lib/api';
import { paymentPrompt } from '../lib/paynow';

/**
 * The Advertise page (/advertise) and the page one booking is followed on
 * (/advertise/booking/{token}).
 *
 *   POST /api/partner-bookings              book, upload the artwork, start the payment
 *   GET  /api/partner-bookings/{token}      where the booking stands
 *   POST /api/partner-bookings/{token}/pay  pay again, or switch how to pay
 *
 * This file and those paths are named "booking" and "partner" on purpose: ad
 * blockers stop scripts and requests whose address contains "advert".
 *
 * The server owns every price and checks every upload again; what is checked
 * here is only so a client hears about a wrong size before they wait for an
 * upload.
 */

const TYPES = ['image/jpeg', 'image/png', 'image/webp', 'image/gif'];
const NOTE_KEY = (token) => `partner-booking:${token}`;

const money = (cents) => {
    const dollars = cents / 100;
    return `$${cents % 100 === 0 ? dollars.toLocaleString('en-US') : dollars.toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 })}`;
};

/** Why an image of this size does not fit the rule, or '' when it does. Mirrors CreativeSpec::problem. */
function sizeProblem(rule, width, height) {
    if (rule.square) {
        const ratio = width / height;
        if (ratio < 0.8 || ratio > 1.25) return `The ${rule.label.toLowerCase()} must be square. Yours is ${width} x ${height} px.`;
        if (Math.min(width, height) < 200) return `The ${rule.label.toLowerCase()} must be at least 200 x 200 px. Yours is ${width} x ${height} px.`;
        return '';
    }
    const wanted = rule.width / rule.height;
    const off = Math.abs(width / height - wanted) / wanted;
    if (off > 0.03 || width < rule.width || width > rule.width * 3) {
        return `This must be ${rule.width} x ${rule.height} px (or a sharper copy of the same shape). Yours is ${width} x ${height} px.`;
    }
    return '';
}

const readImage = (file) =>
    new Promise((resolve, reject) => {
        const url = URL.createObjectURL(file);
        const image = new Image();
        image.onload = () => resolve({ url, width: image.naturalWidth, height: image.naturalHeight });
        image.onerror = () => {
            URL.revokeObjectURL(url);
            reject(new Error('unreadable'));
        };
        image.src = url;
    });

/** Which step of the form each field is on, so an error from the server opens the right one. */
const FIELD_STEP = {
    package: 1,
    days: 1,
    start_date: 1,
    image: 2,
    narrow_image: 2,
    headline: 2,
    body: 2,
    cta: 2,
    target_url: 2,
    company: 3,
    contact_name: 3,
    email: 3,
    phone: 3,
    password: 3,
    notes: 3,
    method: 4,
    pay_phone: 4,
    terms: 4,
};

/** Form property => the field its error is filed under. */
const WATCHED = {
    pkg: 'package',
    start: 'start_date',
    startMode: 'start_date',
    headline: 'headline',
    body: 'body',
    cta: 'cta',
    targetUrl: 'target_url',
    company: 'company',
    contactName: 'contact_name',
    email: 'email',
    phone: 'phone',
    password: 'password',
    method: 'method',
    payPhone: 'pay_phone',
    terms: 'terms',
};

Alpine.data('partnerBooking', (catalogue = [], methods = [], limits = {}) => ({
    catalogue,
    methods,
    limits,
    days: 0,
    pkg: '',
    step: 1,

    startMode: 'asap',
    start: '',
    files: {},
    headline: '',
    body: '',
    cta: '',
    targetUrl: '',
    company: '',
    contactName: '',
    email: '',
    phone: '',
    password: '',
    notes: '',
    method: '',
    payPhone: '',
    terms: false,

    // Set when the server did not accept the stored sign-in, so the form asks for an account after all.
    askAccount: false,
    busy: false,
    error: '',
    errors: {},

    init() {
        const wanted = new URLSearchParams(window.location.search).get('package');
        const open = this.catalogue.filter((item) => !item.full);
        const first = this.catalogue.find((item) => item.code === wanted && !item.full) ?? open[0] ?? this.catalogue[0];

        this.pkg = first?.code ?? '';
        this.days = this.lengths.includes(30) ? 30 : (this.lengths[0] ?? 0);
        this.fitDays();
        this.method = this.methods[0]?.value ?? '';

        // A message under a field goes as soon as the field is changed.
        Object.entries(WATCHED).forEach(([property, field]) => this.$watch(property, () => this.forget(field)));
    },

    forget(field) {
        if (field in this.errors) {
            const { [field]: gone, ...rest } = this.errors;
            this.errors = rest;
        }
    },

    /* ---------- packages and prices ---------- */

    /** Every length of run any package sells, shortest first. */
    get lengths() {
        const all = new Set();
        this.catalogue.forEach((item) => Object.keys(item.prices).forEach((days) => all.add(Number(days))));
        return [...all].sort((a, b) => a - b);
    },

    get current() {
        return this.catalogue.find((item) => item.code === this.pkg) ?? null;
    },

    find(code) {
        return this.catalogue.find((item) => item.code === code) ?? null;
    },

    /** Price in cents, or null when that package is not sold for that length. */
    price(code, days = this.days) {
        return this.find(code)?.prices?.[days] ?? null;
    },

    priceLabel(code, days = this.days) {
        const cents = this.price(code, days);
        return cents === null ? '' : money(cents);
    },

    perDay(code, days = this.days) {
        const cents = this.price(code, days);
        return cents === null ? '' : `${money(Math.round(cents / days))} a day`;
    },

    /** Whole percent saved against the package's shortest run, at the same number of days. */
    saving(code, days = this.days) {
        const item = this.find(code);
        const cents = this.price(code, days);
        if (!item || cents === null) return 0;
        const shortest = Math.min(...Object.keys(item.prices).map(Number));
        if (days <= shortest) return 0;
        const full = (item.prices[shortest] / shortest) * days;
        return Math.max(0, Math.round((1 - cents / full) * 100));
    },

    /** The lengths the chosen package sells. */
    get currentLengths() {
        return this.current ? Object.keys(this.current.prices).map(Number).sort((a, b) => a - b) : [];
    },

    /** Keep the chosen length one the chosen package sells. */
    fitDays() {
        if (this.current && !(this.days in this.current.prices)) {
            this.days = this.currentLengths.includes(30) ? 30 : (this.currentLengths[0] ?? this.days);
        }
    },

    get total() {
        return this.current ? this.priceLabel(this.pkg) : '';
    },

    /** A "Book this" button on a price card. */
    choose(code) {
        const item = this.find(code);
        if (!item || item.full) return;
        this.pkg = code;
        this.fitDays();
        this.step = 1;
        this.error = '';
        this.$nextTick(() => document.getElementById('book')?.scrollIntoView({ behavior: 'smooth', block: 'start' }));
    },

    pick(code) {
        const item = this.find(code);
        if (!item || item.full) return;
        this.pkg = code;
        this.fitDays();
        this.files = {};
    },

    /* ---------- artwork ---------- */

    /** The images the chosen package takes: [{ field, rule }]. */
    get imageFields() {
        return this.current ? Object.entries(this.current.images).map(([field, rule]) => ({ field, rule })) : [];
    },

    /** "As soon as it is approved", or the chosen day written out. */
    get startLabel() {
        if (this.startMode !== 'date' || !this.start) return 'As soon as it is approved';
        return new Date(`${this.start}T00:00:00`).toLocaleDateString('en-GB', { day: 'numeric', month: 'long', year: 'numeric' });
    },

    async pickFile(field, rule, event) {
        const file = event.target.files?.[0];
        event.target.value = '';
        if (!file) return;

        const fail = (message) => {
            this.files = { ...this.files, [field]: { error: message } };
        };

        if (!TYPES.includes(file.type)) return fail('Use a JPG, PNG, WebP or GIF file.');
        if (file.size > this.limits.upload_kb * 1024) {
            return fail(`That file is ${(file.size / 1048576).toFixed(1)} MB. The most we take is ${(this.limits.upload_kb / 1024).toFixed(this.limits.upload_kb % 1024 === 0 ? 0 : 1)} MB.`);
        }

        try {
            const { url, width, height } = await readImage(file);
            const problem = sizeProblem(rule, width, height);
            if (problem) {
                URL.revokeObjectURL(url);
                return fail(problem);
            }
            if (this.files[field]?.url) URL.revokeObjectURL(this.files[field].url);
            this.files = { ...this.files, [field]: { file, url, width, height, name: file.name, error: '' } };
            this.forget(field);
        } catch {
            fail('We could not open that image. Try saving it again as a PNG or JPG.');
        }
    },

    clearFile(field) {
        if (this.files[field]?.url) URL.revokeObjectURL(this.files[field].url);
        const { [field]: removed, ...rest } = this.files;
        this.files = rest;
    },

    /* ---------- steps ---------- */

    get signedIn() {
        return Boolean(this.$store.account.user) && !this.askAccount;
    },

    get mobile() {
        return this.methods.find((item) => item.value === this.method)?.mobile ?? false;
    },

    get transfer() {
        return this.method === 'transfer';
    },

    /** Problems with the step being left; empty when it is fine. */
    check(step) {
        const errors = {};
        const url = this.targetUrl.trim();

        if (step === 1) {
            if (!this.current || this.price(this.pkg) === null) errors.package = 'Choose a package and a length of run.';
            if (this.startMode === 'date' && !this.start) errors.start_date = 'Choose the day your advert should start.';
        }

        if (step === 2 && this.current) {
            this.imageFields.forEach(({ field, rule }) => {
                const chosen = this.files[field];
                if (chosen?.error) errors[field] = chosen.error;
                else if (rule.required && !chosen?.file) errors[field] = `Upload your ${rule.label.toLowerCase()} (${rule.hint}).`;
            });
            if (this.current.text && !this.headline.trim()) errors.headline = 'Write the headline for your card.';
            if (!/^https?:\/\/[^\s.]+\.[^\s]+$/i.test(url)) errors.target_url = 'Enter the full address your advert should open, starting with https://';
        }

        if (step === 3) {
            if (!this.company.trim()) errors.company = 'Enter the business the advert is for.';
            if (!this.contactName.trim()) errors.contact_name = 'Enter your name.';
            if (!this.signedIn) {
                if (!/^\S+@\S+\.\S+$/.test(this.email.trim())) errors.email = 'Enter your email address.';
                if (this.password.length < 8) errors.password = 'Use a password of at least 8 characters.';
            }
        }

        if (step === 4) {
            if (!this.method) errors.method = 'Choose how you would like to pay.';
            if (this.mobile && !/^(\+?263|0)?7\d{8}$/.test(this.payPhone.replace(/[\s-]/g, ''))) {
                errors.pay_phone = 'Enter the mobile money number to charge, for example 0771234567.';
            }
            if (!this.terms) errors.terms = 'Please confirm that your advert follows the advertising rules.';
        }

        return errors;
    },

    next() {
        this.errors = this.check(this.step);
        this.error = '';
        if (Object.keys(this.errors).length) return;
        this.step = Math.min(4, this.step + 1);
        this.toTop();
    },

    back() {
        this.errors = {};
        this.error = '';
        this.step = Math.max(1, this.step - 1);
        this.toTop();
    },

    /** Go back to an earlier step by its number in the progress bar. */
    jump(step) {
        if (step < this.step) {
            this.errors = {};
            this.step = step;
        }
    },

    /** Bring the top of the form back into view after a change of step. */
    toTop() {
        this.$nextTick(() => this.$refs.form?.scrollIntoView({ behavior: 'smooth', block: 'start' }));
    },

    async submit() {
        if (this.busy) return;

        for (let step = 1; step <= 4; step++) {
            const found = this.check(step);
            if (Object.keys(found).length) {
                this.errors = found;
                this.step = step;
                return;
            }
        }

        this.busy = true;
        this.error = '';
        this.errors = {};

        const form = new FormData();
        const add = (key, value) => {
            if (value !== undefined && value !== null && value !== '') form.append(key, value);
        };

        add('package', this.pkg);
        add('days', String(this.days));
        add('start_date', this.startMode === 'date' ? this.start : '');
        add('target_url', this.targetUrl.trim());
        if (this.current.text) {
            add('headline', this.headline.trim());
            add('body', this.body.trim());
            add('cta', this.cta.trim());
        }
        this.imageFields.forEach(({ field }) => add(field, this.files[field]?.file));
        add('company', this.company.trim());
        add('contact_name', this.contactName.trim());
        add('phone', this.phone.trim());
        add('notes', this.notes.trim());
        if (!this.signedIn) {
            add('email', this.email.trim());
            add('password', this.password);
        }
        add('method', this.method);
        add('pay_phone', this.mobile ? this.payPhone.trim() : '');
        add('terms', '1');

        try {
            // An upload plus Paynow's own answer can take a while on a slow line.
            const { data } = await apiPostForm('partner-bookings', form, { auth: this.signedIn, timeoutMs: 90000 });

            if (data.session?.token) {
                // A panel may still be signed in as someone else (see leavePanel in lib/api.js).
                await fetch('/panel/leave', { method: 'POST', credentials: 'same-origin' }).catch(() => {});
                this.$store.account.adopt(data.session);
            }

            const note = data.payment_error || data.instructions;
            if (note) {
                try {
                    sessionStorage.setItem(NOTE_KEY(data.token), JSON.stringify({ error: data.payment_error ?? '', instructions: data.instructions ?? '' }));
                } catch {
                    /* storage unavailable: the status page still works without the note */
                }
            }

            // Card payments finish on Paynow's page, which sends the client back to the booking.
            window.location.assign(data.redirect || `/advertise/booking/${encodeURIComponent(data.token)}`);
        } catch (cause) {
            const fields = fieldErrors(cause);
            const named = Object.keys(fields);

            if (named.length) {
                this.errors = Object.fromEntries(named.map((key) => [key, fields[key][0]]));
                // The stored sign-in was not accepted: ask for the account on the form.
                if (this.signedIn && (fields.email || fields.password)) this.askAccount = true;
                this.step = Math.min(...named.map((key) => FIELD_STEP[key] ?? 4));
                this.toTop();
            } else {
                this.error =
                    cause instanceof ApiError && cause.status !== 0
                        ? cause.status === 429
                            ? 'Too many tries in a short time. Wait a minute and send it again.'
                            : cause.message
                        : 'We could not reach the server. Check your connection and try again: nothing you entered is lost.';
            }
            this.busy = false;
        }
    },
}));

const POLL_MS = 4000;
/** Stop checking by itself after about five minutes; the client can still check by hand. */
const MAX_POLLS = 75;

/** One booking's page (/advertise/booking/{token}): payment, review and run. */
Alpine.data('partnerBookingStatus', (methods = []) => ({
    methods,
    token: '',
    booking: null,
    missing: false,
    checking: false,
    instructions: '',
    notice: '',
    polls: 0,
    timer: null,

    method: '',
    payPhone: '',
    paying: false,
    payError: '',

    init() {
        this.token = decodeURIComponent(window.location.pathname.replace(/\/+$/, '').split('/').pop() ?? '');
        try {
            const note = JSON.parse(sessionStorage.getItem(NOTE_KEY(this.token)) || 'null');
            this.instructions = note?.instructions ?? '';
            this.notice = note?.error ?? '';
        } catch {
            /* storage unavailable */
        }
        this.tick();
    },

    destroy() {
        clearTimeout(this.timer);
    },

    get state() {
        if (this.missing) return 'missing';
        return this.booking ? this.booking.state : 'loading';
    },

    /** Unpaid, and a Paynow payment is under way: keep checking. */
    get waiting() {
        return this.booking?.state === 'awaiting_payment' && this.booking.payment_status === 'pending' && this.booking.method !== 'transfer';
    },

    /** What to tell the payer while waiting: check the phone and enter the PIN, first. */
    get prompt() {
        return paymentPrompt(this.booking?.method, this.instructions);
    },

    get failed() {
        return this.booking?.state === 'awaiting_payment' && this.booking.payment_status === 'failed';
    },

    get byTransfer() {
        return this.booking?.state === 'awaiting_payment' && this.booking.method === 'transfer';
    },

    /** The ways to pay that work right now. */
    get options() {
        return this.methods.filter((item) => item.value === 'transfer' || this.booking?.online);
    },

    get mobile() {
        return this.methods.find((item) => item.value === this.method)?.mobile ?? false;
    },

    /** How far along it is, for the four dots: booked, paid, approved, live. */
    get reached() {
        const order = { awaiting_payment: 1, in_review: 2, changes_needed: 2, scheduled: 3, live: 4, ended: 4 };
        return order[this.booking?.state] ?? 0;
    },

    adopt(booking) {
        this.booking = booking;
        if (!this.method) {
            const paynow = this.options.find((item) => item.value !== 'transfer');
            this.method = booking.method === 'transfer' || !paynow ? (this.options[0]?.value ?? '') : booking.method;
        }
    },

    async check() {
        this.checking = true;
        try {
            const { data } = await apiGet(`partner-bookings/${encodeURIComponent(this.token)}`, { timeoutMs: 20000 });
            this.adopt(data);
            return data;
        } catch (cause) {
            if (cause instanceof ApiError && cause.status === 404) this.missing = true;
            return null; // anything else is a blip: keep what is shown and try again
        } finally {
            this.checking = false;
        }
    },

    async tick() {
        clearTimeout(this.timer);
        await this.check();
        if (this.missing || !this.waiting) return;
        if (++this.polls < MAX_POLLS) this.timer = setTimeout(() => this.tick(), POLL_MS);
    },

    /** Pay again after a payment that failed, or switch to another way of paying. */
    async pay() {
        if (this.paying) return;
        this.paying = true;
        this.payError = '';
        this.notice = '';

        try {
            const { data } = await apiPost(
                `partner-bookings/${encodeURIComponent(this.token)}/pay`,
                { method: this.method, pay_phone: this.mobile ? this.payPhone.trim() : undefined },
                { timeoutMs: 40000 },
            );

            if (data.redirect) {
                window.location.assign(data.redirect);
                return;
            }

            this.instructions = data.instructions ?? '';
            this.adopt(data.booking);
            this.polls = 0;
            this.tick();
        } catch (cause) {
            const fields = fieldErrors(cause);
            this.payError =
                Object.values(fields)[0]?.[0] ??
                (cause instanceof ApiError && cause.status !== 0 ? cause.message : 'We could not reach the server. Check your connection and try again.');
        } finally {
            this.paying = false;
        }
    },
}));
