import Alpine from 'alpinejs';
import { apiGet, apiPatch, apiPost, errorMessage } from '../lib/api';

/**
 * "Manage my job alerts" (/alerts/{token}).
 *
 * The token in the address is the only credential: it comes from the links in
 * an alert email or WhatsApp message.
 *
 *   GET   /api/subscribers/{token}               the alert
 *   PATCH /api/subscribers/{token}               save preferences (also turns a stopped alert back on)
 *   POST  /api/subscribers/{token}/unsubscribe   stop it
 *
 * `known` is the list of city slugs the page already renders a chip for, so a
 * chosen city that has no live jobs today still gets one.
 */
Alpine.data('alertPreferences', (known = []) => ({
    state: 'loading', // loading | ready | missing | error
    token: '',
    alert: null,
    hubs: [],
    categories: [],
    locations: [],
    frequency: 'weekly',
    cityFilter: '',
    busy: false,
    stopping: false,
    confirmStop: false,
    saved: false,
    error: '',

    async init() {
        const match = window.location.pathname.match(/\/alerts\/([^/]+)/);
        this.token = match ? decodeURIComponent(match[1]) : '';

        try {
            const { data } = await apiGet(`subscribers/${encodeURIComponent(this.token)}`);
            this.adopt(data);
            this.state = 'ready';

            // The "Unsubscribe" link in every message lands here with the box open.
            if (window.location.hash === '#unsubscribe' && data.is_active) {
                this.confirmStop = true;
                this.$nextTick(() => document.getElementById('unsubscribe')?.scrollIntoView({ block: 'center' }));
            }
        } catch (cause) {
            this.state = cause?.status === 404 ? 'missing' : 'error';
        }
    },

    adopt(data) {
        this.alert = data;
        this.hubs = [...data.hubs];
        this.categories = [...data.categories];
        this.locations = [...data.locations];
        this.frequency = data.frequency;
    },

    get active() {
        return Boolean(this.alert?.is_active);
    },

    get channelLabel() {
        return this.alert?.channel === 'whatsapp' ? 'WhatsApp' : 'email';
    },

    /** Chosen cities the page has no chip for (no live jobs there right now). */
    get extraLocations() {
        const names = this.alert?.location_names ?? {};
        return this.locations.filter((slug) => !known.includes(slug)).map((slug) => ({ slug, name: names[slug] ?? slug }));
    },

    has(list, slug) {
        return this[list].includes(slug);
    },

    toggle(list, slug) {
        this.saved = false;
        this[list] = this.has(list, slug) ? this[list].filter((value) => value !== slug) : [...this[list], slug];
    },

    clear(list) {
        this.saved = false;
        this[list] = [];
    },

    /** Whether a city chip passes the small search box above the cities. */
    cityShown(name, slug) {
        const needle = this.cityFilter.trim().toLowerCase();
        return needle === '' || name.toLowerCase().includes(needle) || this.has('locations', slug);
    },

    async save() {
        if (this.busy) return;
        this.busy = true;
        this.error = '';
        this.saved = false;

        try {
            const { data } = await apiPatch(`subscribers/${encodeURIComponent(this.token)}`, {
                hubs: this.hubs,
                categories: this.categories,
                locations: this.locations,
                frequency: this.frequency,
            });
            this.adopt(data);
            this.saved = true;
            this.confirmStop = false;
        } catch (cause) {
            this.error = errorMessage(cause, 'We could not save your preferences. Please try again.');
        } finally {
            this.busy = false;
        }
    },

    async stop() {
        if (this.stopping) return;
        this.stopping = true;
        this.error = '';

        try {
            await apiPost(`subscribers/${encodeURIComponent(this.token)}/unsubscribe`);
            this.alert = { ...this.alert, is_active: false };
            this.confirmStop = false;
            this.saved = false;
            window.scrollTo({ top: 0, behavior: 'smooth' });
        } catch (cause) {
            this.error = errorMessage(cause, 'We could not stop your alerts. Please try again.');
        } finally {
            this.stopping = false;
        }
    },
}));
