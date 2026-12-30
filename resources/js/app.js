import Alpine from 'alpinejs';
import { accountStore, apiPost, errorMessage, fieldErrors, openAccountDialog } from './lib/api';

Alpine.store('account', accountStore());

/**
 * The sign-in / create-account dialog in the layout. Any page opens it with
 *   $dispatch('open-account', { reason, mode, role })
 * and reacts to `$store.account.user` once the visitor is signed in.
 */
Alpine.data('accountDialog', () => ({
    open: false,
    mode: 'signin',
    role: 'candidate',
    reason: '',
    name: '',
    email: '',
    password: '',
    passwordConfirmation: '',
    pending: false,
    error: '',
    fields: {},

    get isSignup() {
        return this.mode === 'signup';
    },

    show(detail = {}) {
        this.mode = detail.mode === 'signup' ? 'signup' : 'signin';
        this.role = detail.role === 'employer' ? 'employer' : 'candidate';
        this.reason = detail.reason ?? '';
        this.error = '';
        this.fields = {};
        this.password = '';
        this.passwordConfirmation = '';
        this.open = true;
        this.$nextTick(() => this.$refs.first?.focus());
    },

    close() {
        this.open = false;
    },

    switchMode() {
        this.mode = this.isSignup ? 'signin' : 'signup';
        this.error = '';
        this.fields = {};
    },

    async submit() {
        if (this.pending) return;
        this.pending = true;
        this.error = '';
        this.fields = {};
        try {
            if (this.isSignup) {
                await this.$store.account.signUp({
                    name: this.name.trim(),
                    email: this.email.trim(),
                    password: this.password,
                    password_confirmation: this.passwordConfirmation,
                    role: this.role,
                });
            } else {
                await this.$store.account.signIn(this.email.trim(), this.password);
            }
            this.close();
            window.dispatchEvent(new CustomEvent('account-signed-in', { detail: this.$store.account.user }));
        } catch (cause) {
            // The API answers a wrong email or password with one generic message,
            // so this never reveals which half was wrong.
            this.fields = fieldErrors(cause);
            this.error = errorMessage(cause, this.isSignup ? 'Could not create your account.' : 'Could not sign you in.');
        } finally {
            this.pending = false;
        }
    },
}));

/**
 * In-site application to an employer's own post (job detail page).
 * `post` is the job post id; `questions` its screening questions.
 */
Alpine.data('applyForm', (post, questions = []) => ({
    open: false,
    wantsForm: false,
    questions,
    coverLetter: '',
    answers: {},
    pending: false,
    sent: false,
    error: '',
    fields: {},

    init() {
        // Signing in from the Apply button carries straight on to the form.
        window.addEventListener('account-signed-in', () => {
            if (this.wantsForm) this.open = true;
        });
    },

    get isCandidate() {
        return this.$store.account.role === 'candidate';
    },

    start() {
        if (this.$store.account.user) {
            this.open = true;
            return;
        }
        this.wantsForm = true;
        openAccountDialog({ reason: 'Sign in to apply', mode: 'signin', role: 'candidate' });
    },

    close() {
        this.open = false;
        this.wantsForm = false;
    },

    async submit() {
        if (this.pending) return;
        this.pending = true;
        this.error = '';
        this.fields = {};
        try {
            const answers = Object.fromEntries(Object.entries(this.answers).filter(([, v]) => v !== '' && v !== null));
            await apiPost(
                `job-posts/${post}/apply`,
                {
                    cover_letter: this.coverLetter.trim() || undefined,
                    answers: Object.keys(answers).length ? answers : undefined,
                },
                { auth: true },
            );
            this.sent = true;
        } catch (cause) {
            this.fields = fieldErrors(cause);
            this.error = this.fields.answers?.[0] ?? errorMessage(cause, 'Could not send your application.');
        } finally {
            this.pending = false;
        }
    },
}));

/** Zimbabwean mobile numbers typed the local way (077...) or with the country code. */
const PHONE = /^\+?[\d\s().-]{9,20}$/;
const EMAIL = /^[^\s@]+@[^\s@]+\.[^\s@]+$/;

function contactError(channel, value) {
    if (channel === 'email') return EMAIL.test(value) ? '' : 'Enter a valid email address.';
    return PHONE.test(value) ? '' : 'Enter a valid WhatsApp number, e.g. +263 77 123 4567.';
}

/**
 * The small job-alert box (footer, and anywhere else a page wants one): pick
 * email or WhatsApp, type the address or number, then choose what to receive
 * in the alerts dialog. `preset` can preselect hubs, categories or cities.
 */
Alpine.data('alertSignup', (preset = {}) => ({
    channel: 'email',
    value: '',
    error: '',
    done: false,
    init() {
        window.addEventListener('alerts-subscribed', () => (this.done = true));
    },
    setChannel(channel) {
        if (this.channel === channel) return;
        this.channel = channel;
        this.value = '';
        this.error = '';
    },
    submit() {
        this.error = contactError(this.channel, this.value.trim());
        if (this.error) return;
        window.dispatchEvent(
            new CustomEvent('open-alerts', { detail: { ...preset, channel: this.channel, contact: this.value.trim() } }),
        );
    },
}));

/**
 * The cookie that keeps the job alerts popup from coming back on every page.
 * It holds one word (shown or subscribed) and nothing about the visitor.
 */
const PROMPT_COOKIE = 'jz_alert_prompt';
const promptSeen = () => document.cookie.split('; ').some((pair) => pair.startsWith(`${PROMPT_COOKIE}=`));
const rememberPrompt = (value, days) => {
    const secure = window.location.protocol === 'https:' ? '; Secure' : '';
    document.cookie = `${PROMPT_COOKIE}=${value}; Max-Age=${Math.round(days * 86400)}; Path=/; SameSite=Lax${secure}`;
};

/**
 * The job alerts popup in the layout (partials/alert-prompt). It opens once
 * the visitor has been on the page for a while, or has scrolled well down it,
 * and never straight on arrival, over another dialog, or while they are
 * typing. Showing it sets the cookie above for `days` days, so it is not shown
 * again on the next page; subscribing anywhere on the site keeps it away for a
 * year. `preset` preselects the hub and category of the page in the dialog.
 */
Alpine.data('alertPrompt', (preset = {}, days = 30) => ({
    open: false,
    channel: 'email',
    value: '',
    error: '',
    timer: null,
    stop: () => {},

    init() {
        window.addEventListener('alerts-subscribed', () => {
            rememberPrompt('subscribed', 365);
            this.open = false;
            this.stop();
        });
        if (promptSeen()) return;

        const AFTER = 15000; // on the page this long
        const NOT_BEFORE = 4000; // however fast they scroll
        const since = Date.now();
        const onScroll = () => {
            const room = document.documentElement.scrollHeight - window.innerHeight;
            if (room > 0 && window.scrollY / room >= 0.4 && Date.now() - since >= NOT_BEFORE) this.show();
        };
        window.addEventListener('scroll', onScroll, { passive: true });
        this.timer = setTimeout(() => this.show(), AFTER);
        this.stop = () => {
            clearTimeout(this.timer);
            window.removeEventListener('scroll', onScroll);
        };
    },

    show() {
        if (this.open || promptSeen()) return;
        // Employers and staff are not looking for a job.
        if (['employer', 'admin'].includes(this.$store.account.role)) return this.stop();
        // Not over another dialog, not while the visitor is typing, and not in
        // a tab they are not looking at: try again shortly.
        const dialogOpen = [...document.querySelectorAll('[aria-modal="true"]')].some((el) => el.getClientRects().length > 0);
        const typing = ['INPUT', 'TEXTAREA', 'SELECT'].includes(document.activeElement?.tagName);
        if (dialogOpen || typing || document.visibilityState !== 'visible') {
            clearTimeout(this.timer);
            this.timer = setTimeout(() => this.show(), 8000);
            return;
        }
        this.stop();
        this.open = true;
        rememberPrompt('shown', days);
        this.$nextTick(() => this.$refs.panel?.focus({ preventScroll: true }));
    },

    dismiss() {
        this.open = false;
    },

    setChannel(channel) {
        if (this.channel === channel) return;
        this.channel = channel;
        this.value = '';
        this.error = '';
    },

    /** Hand over to the alerts dialog, where the choices are made and saved. */
    submit() {
        this.error = contactError(this.channel, this.value.trim());
        if (this.error) return;
        this.open = false;
        window.dispatchEvent(
            new CustomEvent('open-alerts', { detail: { ...preset, channel: this.channel, contact: this.value.trim() } }),
        );
    },
}));

/**
 * The job-alert preferences dialog in the layout. Any page opens it with
 *   $dispatch('open-alerts', { channel, contact, hubs, categories, locations })
 * Empty lists mean "everything", which is also what the API stores.
 */
Alpine.data('alertDialog', () => ({
    open: false,
    channel: 'email',
    contact: '',
    hubs: [],
    categories: [],
    locations: [],
    frequency: 'weekly',
    showAllCategories: false,
    pending: false,
    sent: false,
    error: '',
    fields: {},

    show(detail = {}) {
        this.channel = detail.channel === 'whatsapp' ? 'whatsapp' : 'email';
        this.contact = detail.contact ?? this.contact;
        this.hubs = Array.isArray(detail.hubs) ? [...detail.hubs] : ['zimbabwe'];
        this.categories = Array.isArray(detail.categories) ? [...detail.categories] : [];
        this.locations = Array.isArray(detail.locations) ? [...detail.locations] : [];
        this.showAllCategories = this.categories.length > 0;
        this.sent = false;
        this.error = '';
        this.fields = {};
        this.open = true;
        document.documentElement.classList.add('overflow-hidden');
    },

    close() {
        this.open = false;
        document.documentElement.classList.remove('overflow-hidden');
    },

    toggle(list, slug) {
        const at = this[list].indexOf(slug);
        if (at === -1) this[list].push(slug);
        else this[list].splice(at, 1);
    },

    has(list, slug) {
        return this[list].includes(slug);
    },

    /** Cities only narrow local jobs, so the picker hides when Zimbabwe is not chosen. */
    get wantsLocal() {
        return this.hubs.length === 0 || this.hubs.includes('zimbabwe');
    },

    async submit() {
        if (this.pending) return;
        this.fields = {};
        this.error = contactError(this.channel, this.contact.trim());
        if (this.error) return;
        this.pending = true;
        try {
            await apiPost('subscribers', {
                channel: this.channel,
                [this.channel === 'email' ? 'email' : 'phone']: this.contact.trim(),
                hubs: this.hubs,
                categories: this.categories,
                locations: this.wantsLocal ? this.locations : [],
                frequency: this.frequency,
            });
            this.sent = true;
            window.dispatchEvent(new CustomEvent('alerts-subscribed'));
        } catch (cause) {
            this.fields = fieldErrors(cause);
            const first = Object.values(this.fields)[0];
            this.error = (Array.isArray(first) ? first[0] : null) ?? errorMessage(cause, 'Could not save that right now. Please try again.');
        } finally {
            this.pending = false;
        }
    },
}));

/** Share the current page: native share sheet where there is one, else copy the link. */
Alpine.data('shareButton', (title) => ({
    copied: false,
    async share() {
        const url = window.location.href;
        if (navigator.share) {
            try {
                await navigator.share({ title, url });
            } catch {
                /* dismissed */
            }
            return;
        }
        try {
            await navigator.clipboard.writeText(url);
            this.copied = true;
            setTimeout(() => (this.copied = false), 2000);
        } catch {
            /* clipboard blocked */
        }
    },
}));

/**
 * Home hero: the faint logo tiles take turns swapping their logo. `logos` holds more logos than there are tiles
 * (client logos kept on this site, mixed with employers' own logos); the ones not on show wait in a queue, so the
 * same logo never appears on two tiles at once.
 */
Alpine.data('heroLogos', (logos = []) => ({
    queue: [],
    lastTile: null,
    timer: null,

    init() {
        const tiles = [...this.$el.querySelectorAll('[data-hero-tile]')];
        const showing = tiles.map((tile) => tile.querySelector('img')?.getAttribute('src'));
        this.queue = logos.filter((src) => !showing.includes(src));

        // Employer logos sit on other sites and can fail: a tile whose first logo is broken takes the next one.
        tiles.forEach((tile) => {
            const img = tile.querySelector('img');
            if (!img) return;
            if (img.complete && img.naturalWidth === 0 && tile.offsetParent !== null) this.show(tile, true);
            else img.addEventListener('error', () => this.show(tile, true), { once: true });
        });

        if (!this.queue.length || window.matchMedia('(prefers-reduced-motion: reduce)').matches) return;
        this.timer = setInterval(() => this.swap(tiles), 2400);
    },

    destroy() {
        clearInterval(this.timer);
    },

    swap(tiles) {
        // Rest while nobody can see the tiles: background tab, hero scrolled away, or a small screen (tiles hidden).
        if (document.hidden || this.$el.getBoundingClientRect().bottom < 0) return;
        const ready = tiles.filter((tile) => tile !== this.lastTile && tile.offsetParent !== null);
        if (!ready.length) return;

        this.lastTile = ready[Math.floor(Math.random() * ready.length)];
        this.show(this.lastTile);
    },

    /**
     * Puts the next waiting logo on a tile and sends the one it replaces to the back of the queue. A logo that
     * fails to load drops out of the rotation; with `retry` the tile then tries the one after it.
     */
    show(tile, retry = false) {
        const src = this.queue.shift();
        if (!src) return;

        // Fetched before it is shown, so the tile never holds a half-loaded image.
        const next = new Image();
        next.alt = '';
        next.referrerPolicy = 'no-referrer';
        next.className = 'hero-logo hero-logo-in';
        next.src = src;
        next.decode().then(
            () => {
                const current = tile.querySelector('img:not(.hero-logo-out)');
                if (current) {
                    if (current.naturalWidth > 0) this.queue.push(current.getAttribute('src'));
                    current.classList.remove('hero-logo-in');
                    current.classList.add('hero-logo-out');
                    setTimeout(() => current.remove(), 700);
                }
                tile.append(next);
                // Start fetching the logo after this one now, so its turn is not held up by a slow server.
                if (this.queue[0]) {
                    const warm = new Image();
                    warm.referrerPolicy = 'no-referrer';
                    warm.src = this.queue[0];
                }
            },
            () => retry && this.show(tile, true),
        );
    },
}));

window.Alpine = Alpine;

// Start once every module script has run, so page scripts (resources/js/pages/*)
// can register their components whatever order the tags are in.
document.addEventListener('DOMContentLoaded', () => Alpine.start());

// Fill each AdSense unit as it is about to scroll into view. A unit is handed
// to AdSense only once it has a width: one inside a collapsed panel makes the
// loader throw, and filling on approach keeps the first paint light. The
// loader fills the first unfilled `ins.adsbygoogle` it finds, so a unit only
// gets that class at the moment it is ready.
const fillAd = (unit) => {
    if (unit.dataset.filled || unit.offsetWidth === 0) {
        return false;
    }
    unit.dataset.filled = '1';
    unit.classList.add('adsbygoogle');
    standAside(unit);
    try {
        (window.adsbygoogle = window.adsbygoogle || []).push({});
    } catch {
        /* blocked loader: the reserved space stays empty, or the promotion standing in stays */
    }

    return true;
};

// A unit that has a partner promotion standing in for it (components/ad-slot)
// waits underneath with no height. The promotion steps aside only for an ad
// that is really there: Google has marked the unit `data-ad-status="filled"`
// and the unit and its frame have a real size. The status alone is not
// enough: ad blockers fake "filled" on a unit they have emptied. Unfilled,
// blocked or not yet approved, the promotion stays as the advert.
const standAside = (unit) => {
    const pair = unit.closest('[data-slot-pair]');
    const standin = pair?.querySelector('[data-standin]');
    const box = pair?.querySelector('[data-unit-box]');
    if (!standin || !box) {
        return;
    }
    const sized = (element) => element.offsetWidth >= 120 && element.offsetHeight >= 50;
    const settle = () => {
        const shown = unit.dataset.adStatus === 'filled' && sized(unit) && [...unit.querySelectorAll('iframe')].some(sized);
        standin.hidden = shown;
        box.classList.toggle('h-0', !shown);
        box.classList.toggle('overflow-hidden', !shown);
    };
    new MutationObserver(settle).observe(unit, { attributes: true, childList: true, subtree: true });
    [1000, 3000, 8000].forEach((wait) => setTimeout(settle, wait));
};

// Partner widgets (flight and hotel search boxes, partials/promotion). A
// widget is made at one size and is cut off when squeezed, so each is fitted
// to the room its position has: the widest version that fits (or nearly, at
// 85% or more), else the narrower one, and failing that the one that needs
// the least shrinking, scaled down whole.
const frameSizes = (box) => {
    const size = (src, text) => {
        const [width, height] = (text || '').split('x').map(Number);

        return src && height ? { src, width: width || 0, height } : null;
    };
    const sizes = [size(box.dataset.embed, box.dataset.size), size(box.dataset.embedNarrow, box.dataset.sizeNarrow)].filter(Boolean);

    return sizes.filter((one, index) => sizes.findIndex((other) => other.src === one.src) === index);
};
const fitFrame = (box) => {
    const room = box.parentElement.clientWidth;
    const sizes = frameSizes(box);
    if (!room || !sizes.length) {
        return null;
    }
    // A widget with no width of its own fills the position.
    const scale = (size) => (size.width ? Math.min(1, room / size.width) : 1);
    const widest = [...sizes].sort((a, b) => (b.width || Infinity) - (a.width || Infinity));
    const size = widest.find((one) => scale(one) >= 0.85) || widest.reduce((best, one) => (scale(one) > scale(best) ? one : best));
    const by = scale(size);
    box.style.maxWidth = 'none';
    box.style.width = `${Math.floor((size.width || room) * by)}px`;
    box.style.height = `${Math.round(size.height * by)}px`;
    const frame = box.querySelector('iframe');
    if (frame) {
        if (frame.dataset.from !== size.src) {
            frame.dataset.from = size.src;
            delete frame.dataset.ready;
            frame.src = size.src;
        }
        // Not shown until the widget has drawn (below): until then it is a blank panel.
        const ready = frame.dataset.ready === '1';
        frame.style.cssText = `position:absolute;top:0;left:0;display:block;border:0;width:${size.width ? `${size.width}px` : '100%'};height:${size.height}px;transform:scale(${by});transform-origin:0 0;transition:opacity .3s;opacity:${ready ? 1 : 0};pointer-events:${ready ? 'auto' : 'none'}`;
    }

    return size;
};
// Whether a browser lets a widget's address through at all. A blocker that
// stops the frame (Brave's Shields stop one of Trip.com's addresses) refuses
// this too, and a refused frame still fires "load", on a blank panel. Asked
// once for each address, headers only, so the partner counts no second view.
const reached = new Map();
const reachable = (src) => {
    if (!reached.has(src)) {
        reached.set(src, null);
        fetch(src, { method: 'HEAD', mode: 'no-cors', credentials: 'omit', cache: 'no-store' }).then(
            () => reached.set(src, true),
            () => reached.set(src, false),
        );
    }

    return reached.get(src);
};
// How long a widget gets, after its page has arrived, to build its search box.
const DRAWS_IN = 2000;
// The frame itself is made when the box is near the viewport, over the advert
// the page printed in the box, and stays unseen until the widget has drawn.
// The page cannot look inside it, so it goes by what it can see: the widget's
// page has arrived ("load"), the browser lets its address through (above), and
// it has had a moment to build its search box, which takes a second or two.
// A frame the widget has made inside itself says the same sooner, but cannot
// be the test: a widget often makes none, or drops it, on a later visit, and
// a widget that had drawn was left hidden for good. Until the frame is shown,
// and for good when a blocker refuses it or it has not arrived within half a
// minute, the advert underneath is what the visitor sees: the position is
// never a blank box.
const fillFrame = (box) => {
    if (box.dataset.filled || !fitFrame(box)) {
        return false;
    }
    box.dataset.filled = '1';
    const frame = document.createElement('iframe');
    frame.title = box.dataset.title || 'Partner search';
    frame.scrolling = 'no';
    frame.allow = 'payment';
    let from = null;
    let since = 0;
    // Which address has arrived, and when: a frame refitted to its other size loads again.
    let arrived = null;
    let arrivedAt = 0;
    frame.addEventListener('load', () => {
        arrived = frame.dataset.from || null;
        arrivedAt = Date.now();
    });
    box.appendChild(frame);
    fitFrame(box);
    const watch = setInterval(() => {
        if (!frame.isConnected) {
            clearInterval(watch);

            return;
        }
        // Refitted to its other size: that is a new page, and the wait starts again.
        if (frame.dataset.from !== from) {
            from = frame.dataset.from;
            since = Date.now();

            return;
        }
        if (frame.dataset.ready === '1') {
            return;
        }
        const loaded = arrived === from;
        const open = reachable(from);
        let inside = false;
        try {
            inside = frame.contentWindow.length > 0;
        } catch {
            inside = false;
        }
        if (loaded && (inside || (open && Date.now() - arrivedAt > DRAWS_IN))) {
            frame.dataset.ready = '1';
            frame.style.opacity = '1';
            frame.style.pointerEvents = 'auto';
        } else if (open === false || Date.now() - since > 30000) {
            // Refused by a blocker, or never arrived: the advert underneath stays.
            clearInterval(watch);
            frame.remove();
        }
    }, 300);

    return true;
};
// Size every box now, so the page has settled before anyone scrolls to it,
// and again whenever its position changes width.
document.querySelectorAll('.partner-frame').forEach((box) => {
    let room = 0;
    const refit = () => {
        if (box.parentElement.clientWidth !== room) {
            room = box.parentElement.clientWidth;
            fitFrame(box);
        }
    };
    refit();
    if ('ResizeObserver' in window) {
        new ResizeObserver(refit).observe(box.parentElement);
    }
});

// `watched` is the element whose approach counts, when it is not the box
// itself: a unit waiting behind a promotion has no height of its own to see.
const fillOnApproach = (selector, fill, watched = (box) => box) => {
    const boxes = new Map([...document.querySelectorAll(selector)].map((box) => [watched(box), box]));
    if ('IntersectionObserver' in window) {
        const watcher = new IntersectionObserver(
            (entries) => entries.forEach((entry) => entry.isIntersecting && fill(boxes.get(entry.target)) && watcher.unobserve(entry.target)),
            { rootMargin: '400px 0px' },
        );
        boxes.forEach((box, target) => watcher.observe(target));
    } else {
        boxes.forEach(fill);
    }
};
fillOnApproach('ins.ad-unit', fillAd, (unit) => unit.closest('[data-slot-pair]') || unit);
fillOnApproach('.partner-frame', fillFrame);

// A partner with several posters shows up to three in one position
// (partials/promotion-box), one at a time, changing every few seconds while
// the position is on screen and nobody is pointing at it. Each poster after
// the first is counted as seen the first time it has been up for a second
// (the first is counted with the position, below).
document.querySelectorAll('[data-turns]').forEach((box) => {
    const turns = [...box.querySelectorAll('[data-turn]')];
    if (turns.length < 2) {
        return;
    }
    const counted = new Set([turns[0].dataset.turn]);
    let at = 0;
    let onScreen = !('IntersectionObserver' in window);
    let held = false;
    const show = (next) => {
        at = next;
        turns.forEach((turn, index) => {
            turn.classList.toggle('opacity-0', index !== at);
            turn.classList.toggle('pointer-events-none', index !== at);
            turn.toggleAttribute('inert', index !== at);
            turn.setAttribute('aria-hidden', index === at ? 'false' : 'true');
        });
        const id = turns[at].dataset.turn;
        setTimeout(() => {
            if (at === next && onScreen && !counted.has(id) && navigator.sendBeacon) {
                counted.add(id);
                navigator.sendBeacon(`/go/${id}/seen`);
            }
        }, 1000);
    };
    ['mouseenter', 'focusin'].forEach((event) => box.addEventListener(event, () => (held = true)));
    ['mouseleave', 'focusout'].forEach((event) => box.addEventListener(event, () => (held = false)));
    if ('IntersectionObserver' in window) {
        new IntersectionObserver(([entry]) => (onScreen = entry.isIntersecting), { threshold: 0.5 }).observe(box);
    }
    setInterval(() => onScreen && !held && !document.hidden && show((at + 1) % turns.length), 6000);
});

// Count a partner promotion as seen once half of it has been on screen for a
// second (the usual measure of a viewable ad), so its clicks have something to
// be compared with. One count per promotion per page view.
if ('IntersectionObserver' in window && navigator.sendBeacon) {
    const timers = new Map();
    const seen = new IntersectionObserver(
        (entries) =>
            entries.forEach(({ target, isIntersecting }) => {
                clearTimeout(timers.get(target));
                if (!isIntersecting) {
                    return;
                }
                timers.set(
                    target,
                    setTimeout(() => {
                        seen.unobserve(target);
                        navigator.sendBeacon(`/go/${target.dataset.partnerSlot}/seen`);
                    }, 1000),
                );
            }),
        { threshold: 0.5 },
    );
    document.querySelectorAll('[data-partner-slot]').forEach((slot) => seen.observe(slot));
}
