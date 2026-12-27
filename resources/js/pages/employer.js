import Alpine from 'alpinejs';
import {
    ApiError,
    apiDelete,
    apiGet,
    apiPatch,
    apiPost,
    apiPostForm,
    errorMessage,
    fieldErrors,
    openAccountDialog,
} from '../lib/api';
import { paymentPrompt } from '../lib/paynow';
import { COUNTRIES, OTHER_CITY, citiesOf, splitCity } from '../employer/geo';
import {
    descriptionToHtml,
    descriptionToText,
    labelize,
    money,
    normalizeWebsite,
    shortDate,
    validateApplyUrl,
    validateEmail,
    validatePhone,
    validateWebsite,
} from '../employer/forms';

/*
| Employer pages: the landing page, the dashboard (company profile, job posts,
| screening questions, applications, paid boosts) and the embed snippet builder.
| Everything is loaded from /api/employer/* with the signed-in employer's token.
*/

const AUTH = { auth: true };

/* ------------------------------ landing ------------------------------ */

Alpine.data('employerLanding', () => ({
    asked: false,

    init() {
        // Creating or signing in to an employer account from here goes straight on.
        window.addEventListener('account-signed-in', () => {
            if (this.asked && this.isEmployer) window.location.assign('/recruit');
        });
    },

    get isEmployer() {
        return this.$store.account.role === 'employer';
    },

    get isOther() {
        return this.$store.account.user !== null && !this.isEmployer;
    },

    open(mode) {
        this.asked = true;
        openAccountDialog({ mode, role: 'employer', reason: 'Employers' });
    },
}));

/* ------------------------------ uploads ------------------------------ */

const UPLOAD_RULES = {
    logo: {
        types: ['image/png', 'image/jpeg', 'image/webp'],
        maxMb: 2,
        help: 'PNG, JPG or WebP, up to 2 MB. Square images look best.',
    },
    flyer: {
        types: ['image/png', 'image/jpeg', 'image/webp', 'application/pdf'],
        maxMb: 5,
        help: 'PDF, PNG, JPG or WebP, up to 5 MB.',
    },
};

/**
 * Drag-and-drop uploader. `value` is the hosted URL ('' when empty); bind it to
 * the parent form with x-modelable="value" x-model="form.field".
 */
Alpine.data('fileUpload', (kind) => ({
    value: '',
    busy: false,
    error: '',
    over: false,
    help: UPLOAD_RULES[kind].help,
    accept: UPLOAD_RULES[kind].types.join(','),

    get isPdf() {
        return String(this.value ?? '').toLowerCase().endsWith('.pdf');
    },

    pick() {
        this.$refs.input.click();
    },

    remove() {
        this.value = '';
        this.error = '';
    },

    async handle(file) {
        if (!file) return;
        const rule = UPLOAD_RULES[kind];
        this.error = '';
        if (!rule.types.includes(file.type)) {
            this.error = `That file type is not allowed. ${rule.help}`;
            return;
        }
        if (file.size > rule.maxMb * 1024 * 1024) {
            this.error = `That file is too large. The limit is ${rule.maxMb} MB.`;
            return;
        }
        this.busy = true;
        try {
            const form = new FormData();
            form.append('kind', kind);
            form.append('file', file);
            const { data } = await apiPostForm('employer/uploads', form, AUTH);
            this.value = data.url;
        } catch (cause) {
            this.error = errorMessage(cause, 'Upload failed. Please try again.');
        } finally {
            this.busy = false;
            this.$refs.input.value = '';
        }
    },
}));

/* ------------------------------ dashboard ------------------------------ */

const STATUS = {
    draft: { label: 'Draft', cls: 'bg-muted text-muted-foreground' },
    pending: { label: 'In review', cls: 'bg-amber-100 text-amber-800' },
    live: { label: 'Live', cls: 'bg-emerald-100 text-emerald-800' },
    closed: { label: 'Closed', cls: 'bg-slate-200 text-slate-700' },
    expired: { label: 'Expired', cls: 'bg-slate-200 text-slate-700' },
};

const VERIFICATION = {
    verified: { label: 'Verified', cls: 'bg-emerald-400/20 text-emerald-200' },
    pending: { label: 'Awaiting verification', cls: 'bg-amber-400/20 text-amber-200' },
    rejected: { label: 'Not approved', cls: 'bg-red-400/20 text-red-200' },
};

const APPLICATION_STATUSES = [
    { value: 'new', label: 'New' },
    { value: 'reviewed', label: 'Reviewed' },
    { value: 'shortlisted', label: 'Shortlisted' },
    { value: 'rejected', label: 'Rejected' },
    { value: 'hired', label: 'Hired' },
];

const PAY_METHODS = [
    { value: 'ecocash', label: 'EcoCash', mobile: true },
    { value: 'onemoney', label: 'OneMoney', mobile: true },
    { value: 'innbucks', label: 'InnBucks', mobile: true },
    { value: 'web', label: 'Card / other', mobile: false },
];

const FIX_FIELDS = 'Please fix the highlighted fields.';

const BOOST_POLL_MS = 4000;
const BOOST_MAX_POLLS = 75; // about five minutes

const required = (label) => (value) => (String(value ?? '').trim() === '' ? `${label} is required` : null);

const PROFILE_RULES = {
    company_name: required('Company name'),
    website: validateWebsite,
    contact_email: validateEmail,
    contact_phone: validatePhone,
};

const orNull = (value) => (String(value ?? '').trim() === '' ? null : String(value).trim());
const blank = (value) => String(value ?? '').trim() === '';

Alpine.data('employerDashboard', (config = {}) => ({
    categories: config.categories ?? [],
    countries: COUNTRIES,
    otherCity: OTHER_CITY,
    payMethods: PAY_METHODS,
    applicationStatuses: APPLICATION_STATUSES,

    profile: undefined, // undefined = loading, null = none yet
    posts: null,
    error: '',
    tab: 'jobs',

    // company profile form
    pf: {},
    pfTouched: {},
    pfShow: false,
    pfPending: false,
    pfSaved: false,
    pfError: '',
    pfFields: {},
    pfClean: '', // the profile form as last loaded or saved

    // "is your company already listed?" picker and the work email that proves it
    claim: {
        query: '',
        results: [],
        open: false,
        searching: false,
        company: null, // { id, name, label } once picked
        email: '',
        hint: '',
        declined: false, // cleared a company we picked for them: do not pick it again
        notice: '',
        pending: false,
        error: '',
        show: false, // the picker, for a company that already has a profile
    },

    // job posts
    editing: null, // null | 'new' | post
    jf: {},
    jfTouched: {},
    jfShow: false,
    jfPending: false,
    jfError: '',
    jfFields: {},
    postsError: '',
    busyPost: null,

    // screening questions of the post being edited
    questions: null,
    qf: { question: '', type: 'text', options: '', is_required: false },
    qBusy: false,
    qError: '',

    // applications inbox
    apps: null,
    appsError: '',
    appsFilter: '',
    appOpen: null,
    appBusy: null,
    appQuestions: {},
    unlocks: {}, // candidate id => pending | accepted | declined

    // boosts
    boost: null,
    boostReturn: null,

    init() {
        this.fillProfileForm(null);
        this.resetPostForm(null);
        // Paynow sends the employer back here with ?boost=<token>.
        const token = new URLSearchParams(window.location.search).get('boost');
        if (token) this.boostReturn = { token, status: null, checking: false, cancelled: false };

        // Editing a form retires its stale "Saved" / "fix the fields" messages.
        this.$watch('pf', () => {
            if (JSON.stringify(this.pf) !== this.pfClean) this.pfSaved = false;
            if (this.pfError === FIX_FIELDS && this.pfValid) this.pfError = '';
        });
        this.$watch('jf', () => {
            if (this.jfError === FIX_FIELDS && this.jfValid) this.jfError = '';
        });

        // Keyed on the id: a refreshed copy of the same user is not a new sign-in.
        this.$watch('$store.account.user?.id', () => this.load());
        this.load();
    },

    /* ---------- access ---------- */

    get view() {
        const account = this.$store.account;
        if (!account.user) return 'signedout';
        if (account.role !== 'employer') return 'wrongrole';
        return this.profile === undefined ? 'loading' : 'ready';
    },

    signIn() {
        openAccountDialog({ role: 'employer', mode: 'signin' });
    },

    /* ---------- loading ---------- */

    async load() {
        if (this.$store.account.role !== 'employer') return;
        this.profile = undefined;
        this.error = '';
        try {
            const { data } = await apiGet('employer/profile', AUTH);
            this.setProfile(data);
            this.loadPosts();
        } catch (cause) {
            if (cause?.status !== 404) this.error = errorMessage(cause, 'Could not load your company profile.');
            this.setProfile(null);
            this.tab = 'profile';
        }
        if (this.boostReturn) this.pollBoost(this.boostReturn);
    },

    setProfile(profile) {
        this.profile = profile;
        this.fillProfileForm(profile);
    },

    async loadPosts() {
        try {
            const { data } = await apiGet('employer/job-posts?per_page=50', AUTH);
            this.posts = data;
        } catch (cause) {
            this.error = errorMessage(cause, 'Could not load your job posts.');
            this.posts = [];
        }
    },

    setTab(tab) {
        if (tab !== 'profile' && !this.profile) return;
        this.tab = tab;
        this.editing = null;
        if (tab === 'applications') this.loadApps();
    },

    /* ---------- header ---------- */

    initials(name) {
        return String(name ?? '?')
            .split(/\s+/)
            .slice(0, 2)
            .map((word) => word[0] ?? '')
            .join('')
            .toUpperCase();
    },

    get counts() {
        const list = this.posts ?? [];
        const count = (status) => list.filter((post) => post.status === status).length;
        return {
            live: count('live'),
            pending: count('pending'),
            draft: count('draft'),
            applications: list.reduce((n, post) => n + (post.applications_count ?? 0), 0),
        };
    },

    get verification() {
        return VERIFICATION[this.profile?.verification_status] ?? VERIFICATION.pending;
    },

    get placeLine() {
        return [this.profile?.location, this.profile?.country].filter(Boolean).join(', ');
    },

    /* ---------- shared field helpers ---------- */

    cities(country) {
        return citiesOf(country);
    },

    countryError(form, show, needed) {
        return show && needed && !form.country ? 'Select a country' : null;
    },

    cityError(form, show, needed) {
        if (!show) return null;
        if (form.city === OTHER_CITY) return blank(form.custom) ? 'Enter the city name' : null;
        return needed && form.country && !form.city ? 'Select a city' : null;
    },

    cityOf(form) {
        return form.city === OTHER_CITY ? String(form.custom ?? '').trim() : form.city;
    },

    /* ---------- company profile ---------- */

    fillProfileForm(profile) {
        const place = splitCity(profile?.country ?? '', profile?.location ?? '');
        this.pf = {
            company_name: profile?.company_name ?? '',
            description: profile?.description ?? '',
            website: profile?.website ?? '',
            industry: profile?.industry ?? '',
            size: profile?.size ?? '',
            contact_email: profile?.contact_email ?? '',
            contact_phone: profile?.contact_phone ?? '',
            logo_url: profile?.logo_url ?? '',
            country: profile?.country ?? (profile ? '' : 'Zimbabwe'),
            city: place.city,
            custom: place.custom,
        };
        this.pfClean = JSON.stringify(this.pf);
        this.pfTouched = {};
        this.pfShow = false;
        this.pfFields = {};
        this.pfError = '';
    },

    pfErr(name) {
        const rule = PROFILE_RULES[name];
        const local = rule && (this.pfTouched[name] || this.pfShow) ? rule(this.pf[name]) : null;
        return local ?? this.pfFields[name]?.[0] ?? null;
    },

    pfGood(name) {
        return Boolean(this.pfTouched[name]) && !this.pfErr(name) && !blank(this.pf[name]);
    },

    get pfValid() {
        return (
            Object.keys(PROFILE_RULES).every((name) => PROFILE_RULES[name](this.pf[name]) === null) &&
            !(this.pf.city === OTHER_CITY && blank(this.pf.custom))
        );
    },

    tidyWebsite() {
        this.pfTouched.website = true;
        this.pf.website = normalizeWebsite(this.pf.website);
    },

    async saveProfile() {
        this.pfShow = true;
        this.pfSaved = false;
        if (!this.pfValid) {
            this.pfError = FIX_FIELDS;
            return;
        }
        this.pfPending = true;
        this.pfError = '';
        this.pfFields = {};
        const payload = {
            company_name: this.pf.company_name.trim(),
            description: orNull(this.pf.description),
            website: orNull(normalizeWebsite(this.pf.website)),
            industry: orNull(this.pf.industry),
            size: orNull(this.pf.size),
            contact_email: orNull(this.pf.contact_email),
            contact_phone: orNull(this.pf.contact_phone),
            logo_url: orNull(this.pf.logo_url),
            country: orNull(this.pf.country),
            location: orNull(this.cityOf(this.pf)),
        };
        const first = this.profile === null;
        if (first && this.claim.company) {
            if (this.claimEmailError) {
                this.pfPending = false;
                this.pfError = FIX_FIELDS;
                return;
            }
            payload.claim_company_id = this.claim.company.id;
            payload.claim_email = orNull(this.claim.email);
        } else if (first && this.claim.declined) {
            // They looked at the listed company and said it is not theirs.
            payload.claim_company_id = null;
        }
        try {
            const { data } = first
                ? await apiPost('employer/profile', payload, AUTH)
                : await apiPatch('employer/profile', payload, AUTH);
            this.setProfile(data);
            this.pfSaved = true;
            if (first) {
                this.loadPosts();
                // Asked to be linked to a listed company: stay here, where the
                // next step (open the emailed link, or wait for us) is spelled out.
                this.tab = data.company_claim ? 'profile' : 'jobs';
                this.resetClaim();
            }
        } catch (cause) {
            this.pfFields = fieldErrors(cause);
            this.pfError = errorMessage(cause, 'Could not save your company profile.');
        } finally {
            this.pfPending = false;
        }
    },

    /* ---------- linking a company that is already listed ---------- */

    /** approved | rejected | email (open the link we sent) | review (waiting for us) | null */
    get claimState() {
        const claim = this.profile?.company_claim;
        if (!claim) return null;
        if (claim.status !== 'pending') return claim.status;
        return claim.awaits_email ? 'email' : 'review';
    },

    /** A company with a profile may ask (again) unless a request is open or already granted. */
    get canLinkCompany() {
        return Boolean(this.profile) && (this.claimState === null || this.claimState === 'rejected');
    },

    /** Heading and one paragraph for the box that says where a request stands. */
    get claimText() {
        const claim = this.profile?.company_claim;
        const name = (this.claimState === 'approved' ? this.profile?.company?.name : claim?.company) ?? 'that company';
        switch (this.claimState) {
            case 'approved':
                return [`Linked to ${name}`, "Your jobs appear on this company's page, next to the adverts already listed there."];
            case 'rejected':
                return [
                    `We could not link ${name}`,
                    "We could not confirm that you recruit for this company, so your jobs appear under your own company page. Ask again with an email address at the company's own domain, or contact us.",
                ];
            case 'email':
                return [
                    `Confirm your work email to link ${name}`,
                    `We sent a link to ${claim.email}. Open it to finish. Until then your jobs appear under your own company page.`,
                ];
            case 'review':
                return [
                    `We are checking your link to ${name}`,
                    `${claim.email_confirmed ? 'Your work email is confirmed. ' : ''}We check these by hand, usually within a working day, and email you the result. You can post jobs in the meantime.`,
                ];
            default:
                return ['', ''];
        }
    },

    get claimHint() {
        return this.claim.hint || "Use an address at your company's own domain. We email it a link to confirm.";
    },

    get claimEmailError() {
        if (!this.claim.company) return null;
        if (blank(this.claim.email)) return 'Enter your work email';
        return validateEmail(this.claim.email);
    },

    resetClaim() {
        this.claim = {
            query: '',
            results: [],
            open: false,
            searching: false,
            company: null,
            email: '',
            hint: '',
            declined: false,
            notice: '',
            pending: false,
            error: '',
            show: false,
        };
    },

    searchCompanies() {
        clearTimeout(this.claimTimer);
        const term = this.claim.query.trim();
        if (term.length < 2) {
            this.claim.results = [];
            this.claim.open = false;
            return;
        }
        this.claimTimer = setTimeout(async () => {
            this.claim.searching = true;
            try {
                const { data } = await apiGet(`employer/companies?q=${encodeURIComponent(term)}`, AUTH);
                // A slower answer to an earlier keystroke must not replace a newer one.
                if (term !== this.claim.query.trim()) return;
                this.claim.results = data;
                this.claim.open = true;
            } catch {
                this.claim.results = [];
            } finally {
                this.claim.searching = false;
            }
        }, 250);
    },

    pickCompany(company, notice = '') {
        this.claim.company = company;
        this.claim.notice = notice;
        this.claim.open = false;
        this.claim.query = '';
        this.claim.results = [];
        this.claim.error = '';
        if (blank(this.claim.email)) this.claim.email = this.$store.account.user?.email ?? '';
        // Save a new employer retyping what the listing already says.
        if (this.profile === null && blank(this.pf.company_name)) this.pf.company_name = company.name;
        this.refreshClaimHint();
    },

    clearCompany() {
        this.claim.company = null;
        this.claim.hint = '';
        this.claim.notice = '';
        this.claim.declined = true;
    },

    /** How a request with this work email will be decided, in one line. */
    async refreshClaimHint() {
        const company = this.claim.company;
        if (!company) return;
        try {
            const query = `company_id=${company.id}&email=${encodeURIComponent(this.claim.email.trim())}`;
            const { data } = await apiGet(`employer/company-claim/outlook?${query}`, AUTH);
            if (this.claim.company?.id === company.id) this.claim.hint = data.text;
        } catch {
            this.claim.hint = '';
        }
    },

    /**
     * A new employer typed the exact name of a listed company without using
     * the picker: pick it for them, and say so.
     */
    async suggestCompany() {
        this.pfTouched.company_name = true;
        const name = this.pf.company_name.trim();
        if (this.profile !== null || this.claim.company || this.claim.declined || name.length < 2) return;
        try {
            const { data } = await apiGet(`employer/companies?exact=1&q=${encodeURIComponent(name)}`, AUTH);
            if (data.length && !this.claim.company && !this.claim.declined) {
                this.pickCompany(data[0], `${data[0].name} is already listed, so we picked it for you. Remove it if yours is a different company.`);
            }
        } catch {
            // The picker is still there to use by hand.
        }
    },

    async claimCall(run, fallback) {
        this.claim.pending = true;
        this.claim.error = '';
        try {
            const { data } = await run();
            this.profile = data;
            return true;
        } catch (cause) {
            this.claim.error = errorMessage(cause, fallback);
            return false;
        } finally {
            this.claim.pending = false;
        }
    },

    /** A company that already has a profile asks to be linked to a listed one. */
    async submitClaim() {
        if (!this.claim.company) return;
        if (this.claimEmailError) {
            this.claim.error = this.claimEmailError;
            return;
        }
        const body = { company_id: this.claim.company.id, email: this.claim.email.trim() };
        const done = await this.claimCall(
            () => apiPost('employer/company-claim', body, AUTH),
            'Could not send your request. Please try again.',
        );
        if (done) this.resetClaim();
    },

    async resendClaim() {
        const done = await this.claimCall(
            () => apiPost('employer/company-claim/resend', {}, AUTH),
            'Could not send the link. Please wait a few minutes and try again.',
        );
        if (done) this.claim.notice = `Link sent to ${this.profile?.company_claim?.email ?? 'your work email'}.`;
    },

    async cancelClaim() {
        const done = await this.claimCall(
            () => apiDelete('employer/company-claim', AUTH),
            'Could not withdraw your request. Please try again.',
        );
        if (done) this.resetClaim();
    },

    /* ---------- job posts: list ---------- */

    statusLabel(post) {
        return STATUS[post.status]?.label ?? post.status;
    },

    statusClass(post) {
        return STATUS[post.status]?.cls ?? STATUS.draft.cls;
    },

    canEdit(post) {
        return post.status === 'draft' || post.status === 'pending';
    },

    canBoost(post) {
        return (this.canEdit(post) || post.status === 'live') && !post.boost;
    },

    boostLabel(post) {
        if (!post.boost) return '';
        const tier = post.boost.tier === 'sponsored' ? 'Sponsored' : 'Featured';
        return post.boost.ends_at ? `${tier} until ${shortDate(post.boost.ends_at)}` : tier;
    },

    postMeta(post) {
        return [
            [post.location, post.country].filter(Boolean).join(', '),
            post.category,
            post.status === 'live' && post.expires_at ? `Live until ${shortDate(post.expires_at)}` : null,
        ]
            .filter(Boolean)
            .join('  |  ');
    },

    applicationsLabel(post) {
        const count = post.applications_count ?? 0;
        return `${count} application${count === 1 ? '' : 's'}`;
    },

    async act(post, action) {
        this.busyPost = post.id;
        this.postsError = '';
        try {
            if (action === 'delete') await apiDelete(`employer/job-posts/${post.id}`, AUTH);
            else await apiPost(`employer/job-posts/${post.id}/${action}`, undefined, AUTH);
            await this.loadPosts();
        } catch (cause) {
            this.postsError = errorMessage(cause, 'That action failed.');
        } finally {
            this.busyPost = null;
        }
    },

    remove(post) {
        if (window.confirm('Delete this job post?')) this.act(post, 'delete');
    },

    viewApplications(post) {
        this.appsFilter = String(post.id);
        this.setTab('applications');
    },

    /* ---------- job posts: form ---------- */

    resetPostForm(post) {
        const fresh = post === null;
        const country = fresh ? (this.profile?.country ?? 'Zimbabwe') : (post.country ?? '');
        const place = splitCity(country, fresh ? (this.profile?.location ?? '') : (post.location ?? ''));
        this.jf = {
            title: post?.title ?? '',
            description: descriptionToText(post?.description ?? ''),
            category: post?.category ?? '',
            hub: post?.hub ?? 'zimbabwe',
            employment_type: post?.employment_type ?? 'full_time',
            level: post?.level ?? '',
            mode: post?.mode ?? 'onsite',
            country,
            city: place.city,
            custom: place.custom,
            salary_min: post?.salary?.min?.toString() ?? '',
            salary_max: post?.salary?.max?.toString() ?? '',
            salary_currency: post?.salary?.currency ?? 'USD',
            salary_period: post?.salary?.period ?? 'month',
            apply_url: post?.apply_url ?? '',
            flyer_url: post?.flyer_url ?? '',
        };
        this.jfTouched = {};
        this.jfShow = false;
        this.jfFields = {};
        this.jfError = '';
    },

    openPost(post) {
        this.resetPostForm(post);
        this.editing = post ?? 'new';
        this.questions = null;
        this.qError = '';
        this.qf = { question: '', type: 'text', options: '', is_required: false };
        if (post) this.loadQuestions(post.id);
        window.scrollTo({ top: 0 });
    },

    closePost(reload = false) {
        this.editing = null;
        if (reload) this.loadPosts();
    },

    get editingPost() {
        return this.editing && this.editing !== 'new' ? this.editing : null;
    },

    get categoryOptions() {
        const current = this.jf.category;
        return current && !this.categories.includes(current) ? [current, ...this.categories] : this.categories;
    },

    get remote() {
        return this.jf.mode === 'remote';
    },

    get salaryOrderError() {
        const { salary_min: min, salary_max: max } = this.jf;
        return !blank(min) && !blank(max) && Number(max) < Number(min) ? 'Maximum must be at least the minimum' : null;
    },

    jfErr(name) {
        let local = null;
        if (this.jfTouched[name] || this.jfShow) {
            if (name === 'title') local = required('Job title')(this.jf.title);
            if (name === 'description') local = required('Description')(this.jf.description);
            if (name === 'apply_url') local = validateApplyUrl(this.jf.apply_url);
            if (name === 'salary_max') local = this.salaryOrderError;
        }
        return local ?? this.jfFields[name]?.[0] ?? null;
    },

    jfGood(name) {
        return Boolean(this.jfTouched[name]) && !this.jfErr(name) && !blank(this.jf[name]);
    },

    get jfValid() {
        const f = this.jf;
        const otherMissing = f.city === OTHER_CITY && blank(f.custom);
        const locationOk = this.remote ? !otherMissing : f.country !== '' && f.city !== '' && !otherMissing;
        return !blank(f.title) && !blank(f.description) && locationOk && !validateApplyUrl(f.apply_url) && !this.salaryOrderError;
    },

    async savePost(submitAfter) {
        this.jfShow = true;
        if (!this.jfValid) {
            this.jfError = FIX_FIELDS;
            return;
        }
        this.jfPending = true;
        this.jfError = '';
        this.jfFields = {};
        const f = this.jf;
        const num = (value) => (blank(value) ? null : Number(value));
        const hasSalary = !blank(f.salary_min) || !blank(f.salary_max);
        const body = {
            title: f.title.trim(),
            description: descriptionToHtml(f.description),
            location: this.cityOf(f) || null,
            country: f.country || null,
            category: f.category.trim() || null,
            hub: f.hub || null,
            employment_type: f.employment_type || null,
            level: f.level || null,
            mode: f.mode || null,
            salary_min: num(f.salary_min),
            salary_max: num(f.salary_max),
            salary_currency: hasSalary ? f.salary_currency.toUpperCase() : null,
            salary_period: hasSalary ? f.salary_period : null,
            apply_url: f.apply_url.trim() || null,
            flyer_url: f.flyer_url || null,
        };
        try {
            const post = this.editingPost;
            const { data } = post
                ? await apiPatch(`employer/job-posts/${post.id}`, body, AUTH)
                : await apiPost('employer/job-posts', body, AUTH);
            if (submitAfter && data.status === 'draft') {
                await apiPost(`employer/job-posts/${data.id}/submit`, undefined, AUTH);
            }
            this.closePost(true);
        } catch (cause) {
            this.jfFields = fieldErrors(cause);
            this.jfError = errorMessage(cause, 'Could not save this job.');
        } finally {
            this.jfPending = false;
        }
    },

    /* ---------- screening questions ---------- */

    async loadQuestions(postId) {
        try {
            const { data } = await apiGet(`employer/job-posts/${postId}/screening-questions`, AUTH);
            this.questions = data;
        } catch (cause) {
            this.questions = [];
            this.qError = errorMessage(cause, 'Could not load the screening questions.');
        }
    },

    questionType(type) {
        return { text: 'Short answer', boolean: 'Yes / No', choice: 'Multiple choice' }[type] ?? type;
    },

    async addQuestion() {
        const post = this.editingPost;
        if (!post || this.qBusy) return;
        const question = this.qf.question.trim();
        const options = this.qf.options
            .split(/[\n,]/)
            .map((option) => option.trim())
            .filter(Boolean);
        if (question === '') {
            this.qError = 'Write the question first.';
            return;
        }
        if (this.qf.type === 'choice' && options.length < 2) {
            this.qError = 'Add at least two choices, separated by commas.';
            return;
        }
        this.qBusy = true;
        this.qError = '';
        try {
            const { data } = await apiPost(
                `employer/job-posts/${post.id}/screening-questions`,
                {
                    question,
                    type: this.qf.type,
                    options: this.qf.type === 'choice' ? options : null,
                    is_required: this.qf.is_required,
                },
                AUTH,
            );
            this.questions = [...(this.questions ?? []), data];
            this.qf = { question: '', type: 'text', options: '', is_required: false };
        } catch (cause) {
            this.qError = errorMessage(cause, 'Could not add that question.');
        } finally {
            this.qBusy = false;
        }
    },

    async removeQuestion(question) {
        if (this.qBusy) return;
        this.qBusy = true;
        this.qError = '';
        try {
            await apiDelete(`employer/screening-questions/${question.id}`, AUTH);
            this.questions = this.questions.filter((q) => q.id !== question.id);
        } catch (cause) {
            this.qError = errorMessage(cause, 'Could not remove that question.');
        } finally {
            this.qBusy = false;
        }
    },

    /* ---------- applications ---------- */

    async loadApps() {
        this.appsError = '';
        try {
            const filter = this.appsFilter ? `&job_post_id=${encodeURIComponent(this.appsFilter)}` : '';
            const [{ data }] = await Promise.all([
                apiGet(`employer/applications?per_page=50${filter}`, AUTH),
                this.loadUnlocks(),
            ]);
            this.apps = data;
        } catch (cause) {
            this.apps = [];
            this.appsError = errorMessage(cause, 'Could not load applications.');
        }
    },

    /** Where each contact request stands, so a pending one is not asked for twice. */
    async loadUnlocks() {
        try {
            const { data } = await apiGet('employer/contact-unlocks?per_page=50', AUTH);
            const unlocks = {};
            // Newest first: keep the latest request per candidate.
            for (const row of data) unlocks[row.candidate.id] ??= row.status;
            this.unlocks = unlocks;
        } catch {
            /* the buttons still work without it */
        }
    },

    contactNote(app) {
        const status = this.unlocks[app.candidate?.id];
        if (status === 'pending') return 'Request sent. Their email shows here once they accept.';
        if (status === 'declined') return 'The candidate declined to share their contact details.';
        return 'Hidden until the candidate agrees to share it.';
    },

    canRequestContact(app) {
        return this.unlocks[app.candidate?.id] === undefined;
    },

    postTitle(id) {
        return (this.posts ?? []).find((post) => post.id === id)?.title ?? 'Job post';
    },

    appliedOn(app) {
        return shortDate(app.applied_at);
    },

    async toggleApp(app) {
        this.appOpen = this.appOpen === app.id ? null : app.id;
        const postId = app.job_post_id;
        if (this.appOpen && app.answers && !this.appQuestions[postId]) {
            try {
                const { data } = await apiGet(`employer/job-posts/${postId}/screening-questions`, AUTH);
                this.appQuestions[postId] = data;
            } catch {
                this.appQuestions[postId] = [];
            }
        }
    },

    /** Screening answers as [{ question, answer }], in the order they were asked. */
    answers(app) {
        const given = app.answers ?? {};
        const known = this.appQuestions[app.job_post_id] ?? [];
        const text = (value) => (value === true ? 'Yes' : value === false ? 'No' : String(value));
        const rows = known
            .filter((q) => given[q.id] !== undefined)
            .map((q) => ({ question: q.question, answer: text(given[q.id]) }));
        // Answers to questions that were since removed still belong to the record.
        const orphaned = Object.keys(given).filter((id) => !known.some((q) => String(q.id) === id));
        return rows.concat(orphaned.map((id) => ({ question: 'Screening answer', answer: text(given[id]) })));
    },

    async setAppStatus(app, status) {
        if (status === app.status) return;
        this.appBusy = app.id;
        this.appsError = '';
        try {
            const { data } = await apiPatch(`employer/applications/${app.id}/status`, { status }, AUTH);
            app.status = data.status;
        } catch (cause) {
            this.appsError = errorMessage(cause, 'Could not update that application.');
        } finally {
            this.appBusy = null;
        }
    },

    async requestContact(app) {
        this.appBusy = app.id;
        this.appsError = '';
        try {
            const { data } = await apiPost('employer/contact-unlocks', { candidate_user_id: app.candidate.id }, AUTH);
            this.unlocks[app.candidate.id] = data.status;
        } catch (cause) {
            this.appsError = errorMessage(cause, 'Could not send the contact request.');
        } finally {
            this.appBusy = null;
        }
    },

    /* ---------- boosts ---------- */

    money,

    openBoost(post) {
        this.boost = {
            post,
            options: null,
            tier: 'featured',
            method: 'ecocash',
            phone: '',
            phoneError: '',
            error: '',
            busy: false,
            token: null,
            instructions: null,
            status: null,
            checking: false,
            cancelled: false,
        };
        apiGet('employer/boost-options', AUTH)
            .then(({ data }) => {
                if (this.boost) this.boost.options = data;
            })
            .catch((cause) => {
                if (this.boost) this.boost.error = errorMessage(cause, 'Could not load boost options.');
            });
    },

    closeBoost() {
        if (this.boost) this.boost.cancelled = true;
        this.boost = null;
    },

    get boostChoice() {
        return this.boost?.options?.find((option) => option.tier === this.boost.tier) ?? null;
    },

    get boostMobile() {
        return PAY_METHODS.find((method) => method.value === this.boost?.method)?.mobile ?? false;
    },

    get boostState() {
        return this.boost?.status?.status ?? 'pending';
    },

    /** What to tell the payer while waiting: check the phone and enter the PIN, first. */
    get boostPrompt() {
        return paymentPrompt(this.boost?.method, this.boost?.instructions);
    },

    async payBoost() {
        const boost = this.boost;
        if (!boost || boost.busy || !this.boostChoice) return;
        boost.busy = true;
        boost.error = '';
        boost.phoneError = '';
        try {
            const { data } = await apiPost(
                `employer/job-posts/${boost.post.id}/boost`,
                { tier: boost.tier, method: boost.method, phone: boost.phone.trim() || undefined },
                { ...AUTH, timeoutMs: 30000 },
            );
            if (data.redirect) {
                window.location.assign(data.redirect);
                return;
            }
            boost.instructions = data.instructions;
            boost.token = data.token;
            this.pollBoost(boost);
        } catch (cause) {
            const fields = fieldErrors(cause);
            if (fields.phone?.[0]) boost.phoneError = fields.phone[0];
            else {
                boost.error =
                    cause instanceof ApiError && cause.status !== 0
                        ? cause.message
                        : 'We could not reach the payment service. Check your connection and try again.';
            }
        } finally {
            boost.busy = false;
        }
    },

    /** One status check for a boost holder ({ token, status, checking }). */
    async checkBoost(holder) {
        if (!holder?.token) return null;
        holder.checking = true;
        try {
            const { data } = await apiGet(`employer/boosts/${encodeURIComponent(holder.token)}`, {
                ...AUTH,
                timeoutMs: 20000,
            });
            const wasPaid = holder.status?.status === 'paid';
            holder.status = data;
            if (data.status === 'paid' && !wasPaid) this.loadPosts();
            return data;
        } catch (cause) {
            if (cause?.status === 404) {
                // No such payment on this account: nothing was charged.
                holder.status = { status: 'failed' };
                return holder.status;
            }
            return null; // transient: keep the last known state
        } finally {
            holder.checking = false;
        }
    },

    /** Poll until the boost leaves "pending" (or about five minutes pass). */
    pollBoost(holder) {
        let polls = 0;
        const tick = async () => {
            if (holder.cancelled) return;
            const next = await this.checkBoost(holder);
            if (holder.cancelled || (next && next.status !== 'pending')) return;
            if (++polls < BOOST_MAX_POLLS) setTimeout(tick, BOOST_POLL_MS);
        };
        tick();
    },

    get returnState() {
        return this.boostReturn?.status?.status ?? 'pending';
    },

    dismissBoostReturn() {
        if (this.boostReturn) this.boostReturn.cancelled = true;
        this.boostReturn = null;
        window.history.replaceState(null, '', window.location.pathname);
    },
}));

/* ------------------------------ embed builder ------------------------------ */

Alpine.data('embedBuilder', (host) => ({
    // This site, as the browser reached it (right behind a proxy too).
    host: window.location.origin || host,
    token: new URLSearchParams(window.location.search).get('token') ?? '',
    theme: 'auto',
    copied: '',
    preview: { status: 'idle', jobs: [], meta: null, message: '' },
    mine: null, // the signed-in employer's embed settings
    mineState: 'none', // none | loading | ready | noprofile
    tokenBusy: false,
    tokenError: '',
    timer: null,
    run: 0,

    init() {
        this.$watch('token', () => {
            clearTimeout(this.timer);
            this.timer = setTimeout(() => this.loadPreview(), 350);
        });
        this.$watch('$store.account.user?.id', () => this.loadMine());
        this.loadPreview();
        this.loadMine();
    },

    get trimmed() {
        return this.token.trim();
    },

    get isEmployer() {
        return this.$store.account.role === 'employer';
    },

    get scriptSnippet() {
        const close = '</' + 'script>';
        return `<script src="${this.host}/embed.js" data-token="${this.trimmed || 'YOUR_EMBED_TOKEN'}" data-theme="${this.theme}">${close}`;
    },

    get iframeSnippet() {
        return `<iframe src="${this.host}/embed/${this.trimmed || 'YOUR_EMBED_TOKEN'}?theme=${this.theme}" title="Our latest jobs" width="100%" height="600" style="border:0" loading="lazy"></iframe>`;
    },

    async copy(which) {
        try {
            await navigator.clipboard.writeText(which === 'script' ? this.scriptSnippet : this.iframeSnippet);
            this.copied = which;
            setTimeout(() => {
                if (this.copied === which) this.copied = '';
            }, 2000);
        } catch {
            /* clipboard unavailable */
        }
    },

    /** Signed-in employers get their own token filled in. */
    async loadMine() {
        if (!this.isEmployer) {
            this.mine = null;
            this.mineState = 'none';
            return;
        }
        this.mineState = 'loading';
        try {
            const { data } = await apiGet('employer/embed', AUTH);
            this.mine = data;
            this.mineState = 'ready';
            if (data.embed_token && this.trimmed === '') this.token = data.embed_token;
        } catch (cause) {
            this.mine = null;
            this.mineState = cause?.status === 404 ? 'noprofile' : 'none';
        }
    },

    async makeToken() {
        if (this.tokenBusy) return;
        if (
            this.mine?.embed_token &&
            !window.confirm('Make a new token? Snippets using the current token will stop working.')
        ) {
            return;
        }
        this.tokenBusy = true;
        this.tokenError = '';
        try {
            const { data } = await apiPost('employer/embed/token', undefined, AUTH);
            this.mine = data;
            this.token = data.embed_token ?? '';
        } catch (cause) {
            this.tokenError = errorMessage(cause, 'Could not create a token.');
        } finally {
            this.tokenBusy = false;
        }
    },

    async loadPreview() {
        const token = this.trimmed;
        const run = ++this.run;
        if (token === '') {
            this.preview = { status: 'idle', jobs: [], meta: null, message: '' };
            return;
        }
        this.preview = { status: 'loading', jobs: [], meta: null, message: '' };
        try {
            const { data, meta } = await apiGet(`embed/employers/${encodeURIComponent(token)}/jobs`);
            if (run !== this.run) return;
            this.preview = { status: 'ready', jobs: data ?? [], meta: meta ?? null, message: '' };
        } catch (cause) {
            if (run !== this.run) return;
            this.preview = {
                status: 'error',
                jobs: [],
                meta: null,
                message:
                    cause?.status === 404
                        ? 'That token is not recognised. Check it and try again.'
                        : 'Could not load a preview. Please try again.',
            };
        }
    },

    labelize,
}));
