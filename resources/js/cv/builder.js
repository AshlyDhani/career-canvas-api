import Alpine from 'alpinejs';
import { ApiError, apiBlob, apiGet, apiPost, apiPut, apiDelete, errorMessage, openAccountDialog } from '../lib/api';

/**
 * The CV builder (/cv/builder).
 *
 * Anyone can fill it in and watch the preview: the work is kept in this
 * browser (localStorage) as they type. Saving and the PDF need a candidate
 * account, because the PDF is rendered by the API from the saved CV:
 *
 *   PUT  /api/candidate/profile            name, headline, contact details
 *   POST /api/candidate/cvs                the CV (title + template)
 *   POST|PUT|DELETE .../cvs/{cv}/sections  one section per part of the CV
 *   GET  /api/candidate/cvs/{cv}/download  the PDF
 *
 * Section content follows the shapes the PDF templates read
 * (resources/views/cv/partials/body.blade.php).
 */

const AUTH = { auth: true };
const DRAFT_KEY = 'jz.cv-draft';

/** The sections this builder owns, in the order they appear on the CV. */
const SECTION_ORDER = ['summary', 'experience', 'education', 'certifications', 'skills', 'languages'];

const blankExperience = () => ({ title: '', company: '', location: '', start: '', end: '', current: false, bullets: '' });
const blankEducation = () => ({ qualification: '', institution: '', start: '', end: '' });
const blankCertification = () => ({ title: '', issuer: '', year: '' });

const text = (value) => String(value ?? '').trim();
const lines = (value) =>
    String(value ?? '')
        .split('\n')
        .map((line) => line.replace(/^\s*[-*\u2022]\s*/, '').trim())
        .filter(Boolean);
const period = (start, end) => [text(start), text(end)].filter(Boolean).join(' - ');

function readDraft() {
    try {
        const draft = JSON.parse(localStorage.getItem(DRAFT_KEY) || 'null');
        return draft && typeof draft === 'object' ? draft : null;
    } catch {
        return null;
    }
}

export function cvBuilder(templates = []) {
    return {
        templates,
        step: 0,
        steps: [
            { label: 'Contact details', note: 'Name, title, phone, email, location' },
            { label: 'Professional summary', note: 'Two or three lines that sell you' },
            { label: 'Work experience', note: 'Roles, dates and achievements' },
            { label: 'Education', note: 'Qualifications and certificates' },
            { label: 'Skills & languages', note: "What you're good at" },
            { label: 'Template & download', note: 'Pick a look, export your CV' },
        ],

        // The CV itself.
        template: templates[0]?.key ?? 'ats-classic',
        title: '',
        contact: { name: '', headline: '', email: '', phone: '', location: '' },
        summary: '',
        experience: [blankExperience()],
        education: [blankEducation()],
        certifications: [],
        skills: [],
        languages: [],
        skillDraft: '',
        languageDraft: '',

        // Where it lives on the server, once saved.
        cvId: null,
        sectionIds: {},
        owner: null,
        whatsapp: null,
        // Free PDFs carry the site's line at the foot of each page; the server says when they do not.
        watermarked: true,
        // What the server already holds, as JSON per part, so a save sends only what changed.
        synced: {},

        // Interface state.
        dirty: false,
        saving: false,
        downloading: false,
        savedAt: null,
        error: '',
        notice: '',
        pending: null,
        showPreview: false,
        ready: false,

        init() {
            const draft = readDraft();
            if (draft) this.apply(draft);

            // Keep a copy of the work in this browser as it changes.
            let first = true;
            let timer = null;
            Alpine.effect(() => {
                const snapshot = JSON.stringify(this.snapshot());
                if (first) {
                    first = false;
                    return;
                }
                this.dirty = true;
                clearTimeout(timer);
                timer = setTimeout(() => {
                    try {
                        localStorage.setItem(DRAFT_KEY, snapshot);
                    } catch {
                        /* storage blocked: the work still lives in the page */
                    }
                }, 400);
            });

            // A signed-in candidate gets their saved CV; signing in later carries on
            // with whatever they were about to do.
            this.$watch('$store.account.user', () => this.syncAccount());
            this.syncAccount();
            this.ready = true;
        },

        /* ---------- derived ---------- */

        get isCandidate() {
            return this.$store.account.role === 'candidate';
        },

        get wrongRole() {
            return this.$store.account.user !== null && !this.isCandidate;
        },

        get templateName() {
            return this.templates.find((t) => t.key === this.template)?.name ?? '';
        },

        get filledExperience() {
            return this.experience.filter((e) => text(e.title) || text(e.company));
        },

        get filledEducation() {
            return this.education.filter((e) => text(e.qualification) || text(e.institution));
        },

        get filledCertifications() {
            return this.certifications.filter((c) => text(c.title));
        },

        get contactLine() {
            return [this.contact.email, this.contact.phone, this.contact.location].map(text).filter(Boolean).join('  ·  ');
        },

        get isEmpty() {
            return (
                !text(this.contact.name) &&
                !text(this.summary) &&
                this.filledExperience.length === 0 &&
                this.filledEducation.length === 0 &&
                this.skills.length === 0
            );
        },

        /** How much of a complete CV is filled in, for the progress bar. */
        get completion() {
            const checks = [
                text(this.contact.name),
                text(this.contact.headline),
                text(this.contact.email),
                text(this.contact.phone),
                text(this.summary).length >= 60,
                this.filledExperience.length > 0,
                this.filledExperience.some((e) => lines(e.bullets).length > 0),
                this.filledEducation.length > 0,
                this.skills.length >= 3,
            ];
            return Math.round((checks.filter(Boolean).length / checks.length) * 100);
        },

        bullets: lines,
        period,

        expEnd(item) {
            return item.current ? 'Present' : item.end;
        },

        /* ---------- editing ---------- */

        go(index) {
            this.step = Math.max(0, Math.min(this.steps.length - 1, index));
            this.$nextTick(() => this.$refs.editor?.scrollIntoView({ behavior: 'smooth', block: 'start' }));
        },

        addExperience() {
            this.experience.push(blankExperience());
        },
        addEducation() {
            this.education.push(blankEducation());
        },
        addCertification() {
            this.certifications.push(blankCertification());
        },
        remove(list, index) {
            this[list].splice(index, 1);
        },
        move(list, index, by) {
            const target = index + by;
            if (target < 0 || target >= this[list].length) return;
            const [item] = this[list].splice(index, 1);
            this[list].splice(target, 0, item);
        },

        addTag(list, draftKey) {
            for (const raw of String(this[draftKey]).split(',')) {
                const value = raw.trim();
                if (!value || this[list].some((v) => v.toLowerCase() === value.toLowerCase())) continue;
                if (this[list].length < 30) this[list].push(value);
            }
            this[draftKey] = '';
        },
        tagKey(event, list, draftKey) {
            if (event.key === 'Enter' || event.key === ',') {
                event.preventDefault();
                this.addTag(list, draftKey);
            } else if (event.key === 'Backspace' && !this[draftKey] && this[list].length) {
                this[list].pop();
            }
        },

        startOver() {
            if (!window.confirm('Clear everything in the editor? A CV already saved to your account stays there until you save again.')) return;
            this.apply({
                template: this.templates[0]?.key ?? 'ats-classic',
                title: '',
                contact: { name: '', headline: '', email: '', phone: '', location: '' },
                summary: '',
                experience: [blankExperience()],
                education: [blankEducation()],
                certifications: [],
                skills: [],
                languages: [],
            });
            this.step = 0;
            this.notice = '';
            this.error = '';
        },

        /* ---------- state in and out ---------- */

        snapshot() {
            return {
                template: this.template,
                title: this.title,
                contact: { ...this.contact },
                summary: this.summary,
                experience: this.experience.map((e) => ({ ...e })),
                education: this.education.map((e) => ({ ...e })),
                certifications: this.certifications.map((c) => ({ ...c })),
                skills: [...this.skills],
                languages: [...this.languages],
            };
        },

        apply(data) {
            const list = (value, blank) => (Array.isArray(value) ? value.map((item) => ({ ...blank(), ...item })) : []);
            if (this.templates.some((t) => t.key === data.template)) this.template = data.template;
            this.title = text(data.title);
            this.contact = { name: '', headline: '', email: '', phone: '', location: '', ...(data.contact ?? {}) };
            this.summary = String(data.summary ?? '');
            this.experience = list(data.experience, blankExperience);
            this.education = list(data.education, blankEducation);
            this.certifications = list(data.certifications, blankCertification);
            this.skills = Array.isArray(data.skills) ? data.skills.map(String) : [];
            this.languages = Array.isArray(data.languages) ? data.languages.map(String) : [];
            if (this.experience.length === 0) this.experience = [blankExperience()];
            if (this.education.length === 0) this.education = [blankEducation()];
        },

        /** The saved CV as the API returns it, turned back into editor state. */
        fromServer(cv, profile) {
            const byType = {};
            const ids = {};
            for (const section of cv.sections ?? []) {
                if (section.type in byType) continue; // the builder edits the first of each kind
                byType[section.type] = section.content ?? {};
                ids[section.type] = section.id;
            }
            const items = (type) => (Array.isArray(byType[type]?.items) ? byType[type].items : []);

            this.cvId = cv.id;
            this.sectionIds = ids;
            this.apply({
                template: cv.template?.key,
                title: cv.title,
                contact: {
                    name: profile?.contact?.name ?? this.$store.account.user?.name ?? '',
                    headline: profile?.headline ?? '',
                    email: profile?.contact?.email ?? this.$store.account.user?.email ?? '',
                    phone: profile?.contact?.phone ?? '',
                    location: profile?.location ?? '',
                },
                summary: byType.summary?.text ?? '',
                experience: items('experience').map((item) => ({
                    title: item.title ?? '',
                    company: item.company ?? item.subtitle ?? '',
                    location: item.location ?? '',
                    start: item.start ?? '',
                    end: item.end === 'Present' ? '' : (item.end ?? ''),
                    current: item.end === 'Present',
                    bullets: Array.isArray(item.bullets) ? item.bullets.join('\n') : '',
                })),
                education: items('education').map((item) => ({
                    qualification: item.title ?? item.qualification ?? '',
                    institution: item.institution ?? item.subtitle ?? '',
                    start: item.start ?? '',
                    end: item.end ?? '',
                })),
                certifications: items('certifications').map((item) => ({
                    title: item.title ?? '',
                    issuer: item.subtitle ?? '',
                    year: item.period ?? '',
                })),
                skills: items('skills').map((item) => (typeof item === 'string' ? item : (item?.name ?? ''))).filter(Boolean),
                languages: items('languages').map((item) => (typeof item === 'string' ? item : (item?.name ?? ''))).filter(Boolean),
            });
        },

        /** Editor state as the section payloads the API stores. `null` = nothing to store. */
        sectionContent() {
            const summary = text(this.summary);
            const experience = this.filledExperience.map((e) => ({
                title: text(e.title),
                company: text(e.company),
                location: text(e.location) || undefined,
                start: text(e.start) || undefined,
                end: e.current ? 'Present' : text(e.end) || undefined,
                period: period(e.start, e.current ? 'Present' : e.end) || undefined,
                bullets: lines(e.bullets),
            }));
            const education = this.filledEducation.map((e) => ({
                title: text(e.qualification),
                institution: text(e.institution) || undefined,
                start: text(e.start) || undefined,
                end: text(e.end) || undefined,
                period: period(e.start, e.end) || undefined,
            }));
            const certifications = this.filledCertifications.map((c) => ({
                title: text(c.title),
                subtitle: text(c.issuer) || undefined,
                period: text(c.year) || undefined,
            }));

            return {
                summary: summary ? { text: summary } : null,
                experience: experience.length ? { items: experience } : null,
                education: education.length ? { items: education } : null,
                certifications: certifications.length ? { items: certifications } : null,
                skills: this.skills.length ? { items: [...this.skills] } : null,
                languages: this.languages.length ? { items: [...this.languages] } : null,
            };
        },

        profilePayload() {
            return {
                headline: text(this.contact.headline) || null,
                location: text(this.contact.location) || null,
                contact: {
                    name: text(this.contact.name),
                    email: text(this.contact.email) || null,
                    phone: text(this.contact.phone) || null,
                    whatsapp: this.whatsapp, // not edited here: keep what the profile has
                },
            };
        },

        cvPayload() {
            return { title: text(this.title) || `${text(this.contact.name)} CV`, template_key: this.template };
        },

        /** Record the editor's current state as what the server holds. */
        markSynced() {
            const content = this.sectionContent();
            this.synced = {
                profile: JSON.stringify(this.profilePayload()),
                cv: JSON.stringify(this.cvPayload()),
                ...Object.fromEntries(SECTION_ORDER.map((type) => [type, JSON.stringify(content[type])])),
            };
        },

        /* ---------- account and server ---------- */

        async syncAccount() {
            const user = this.$store.account.user;
            if (!user) {
                // Signed out: what is in the editor stays, but it no longer belongs to a saved CV.
                this.owner = null;
                this.cvId = null;
                this.sectionIds = {};
                this.synced = {};
                this.savedAt = null;
                return;
            }
            if (!this.isCandidate || this.owner === user.id) return;
            this.owner = user.id;

            try {
                const [{ data: profile }, { data: cvs }] = await Promise.all([
                    apiGet('candidate/profile', AUTH),
                    apiGet('candidate/cvs', AUTH),
                ]);
                const saved = cvs.find((cv) => cv.is_primary) ?? cvs[0];
                this.whatsapp = profile?.contact?.whatsapp ?? null;
                this.synced = {};

                if (saved) {
                    if (this.isEmpty) {
                        const { data: cv } = await apiGet(`candidate/cvs/${saved.id}`, AUTH);
                        this.watermarked = cv.watermarked !== false;
                        this.fromServer(cv, profile);
                        this.markSynced();
                        this.$nextTick(() => (this.dirty = false));
                        this.notice = 'We loaded the CV saved to your account.';
                    } else {
                        // They typed before signing in: keep that, and save over the stored CV.
                        const { data: cv } = await apiGet(`candidate/cvs/${saved.id}`, AUTH);
                        this.watermarked = cv.watermarked !== false;
                        this.cvId = cv.id;
                        this.sectionIds = Object.fromEntries((cv.sections ?? []).map((s) => [s.type, s.id]).reverse());
                    }
                } else {
                    // Nothing saved yet: start them off with what their account already knows.
                    this.contact.name ||= profile?.contact?.name ?? user.name ?? '';
                    this.contact.email ||= profile?.contact?.email ?? user.email ?? '';
                    this.contact.phone ||= profile?.contact?.phone ?? '';
                    this.contact.location ||= profile?.location ?? '';
                    this.contact.headline ||= profile?.headline ?? '';
                }
            } catch (cause) {
                if (!(cause instanceof ApiError) || cause.status !== 401) {
                    this.error = errorMessage(cause, 'Could not load your saved CV.');
                }
            }

            const action = this.pending;
            this.pending = null;
            if (action === 'download') this.download();
            else if (action === 'save') this.save();
        },

        /** True when the visitor can save; otherwise explains why or opens sign-in. */
        ensureCandidate(action) {
            if (this.isCandidate) return true;
            if (this.wrongRole) {
                this.error = 'CVs are saved to a job seeker account. You are signed in with a different kind of account: sign out, then create a job seeker account to save and download your CV.';
                return false;
            }
            this.pending = action;
            openAccountDialog({ reason: 'Free account to save your CV', mode: 'signup', role: 'candidate' });
            return false;
        },

        async save() {
            if (this.saving) return false;
            this.error = '';
            this.notice = '';

            if (!text(this.contact.name)) {
                this.error = 'Add your full name first: it is the heading of your CV.';
                this.go(0);
                return false;
            }
            if (!this.ensureCandidate('save')) return false;

            this.saving = true;
            try {
                // 1. Identity and contact details live on the candidate profile.
                const profile = this.profilePayload();
                if (this.synced.profile !== JSON.stringify(profile)) {
                    await apiPut('candidate/profile', profile, AUTH);
                    this.synced.profile = JSON.stringify(profile);
                }

                // 2. The CV record.
                const cv = this.cvPayload();
                if (this.cvId && this.synced.cv !== JSON.stringify(cv)) {
                    try {
                        await apiPut(`candidate/cvs/${this.cvId}`, cv, AUTH);
                    } catch (cause) {
                        if (!(cause instanceof ApiError) || cause.status !== 404) throw cause;
                        this.cvId = null; // deleted elsewhere: make a new one below
                        this.sectionIds = {};
                        this.synced = { profile: this.synced.profile };
                    }
                }
                if (!this.cvId) {
                    const { data: created } = await apiPost('candidate/cvs', { ...cv, is_primary: true }, AUTH);
                    this.watermarked = created.watermarked !== false;
                    this.cvId = created.id;
                }
                this.synced.cv = JSON.stringify(cv);

                // 3. One section per part, in CV order; emptied parts are removed.
                //    Only the parts that changed are sent.
                const content = this.sectionContent();
                await Promise.all(
                    SECTION_ORDER.map(async (type, position) => {
                        const body = content[type];
                        const json = JSON.stringify(body);
                        if (this.synced[type] === json) return;
                        let id = this.sectionIds[type];

                        // A section removed somewhere else is simply gone: carry on without it.
                        const gone = (cause) => {
                            if (!(cause instanceof ApiError) || cause.status !== 404) throw cause;
                            delete this.sectionIds[type];
                            id = undefined;
                        };

                        if (id && body === null) {
                            await apiDelete(`candidate/cvs/${this.cvId}/sections/${id}`, AUTH).catch(gone);
                            delete this.sectionIds[type];
                        } else if (id) {
                            await apiPut(`candidate/cvs/${this.cvId}/sections/${id}`, { content: body, sort_order: position }, AUTH).catch(gone);
                        }

                        if (body !== null && !id) {
                            const { data: section } = await apiPost(`candidate/cvs/${this.cvId}/sections`, { type, content: body, sort_order: position }, AUTH);
                            this.sectionIds[type] = section.id;
                        }
                        this.synced[type] = json;
                    }),
                );

                this.savedAt = new Date();
                this.$nextTick(() => (this.dirty = false));
                return true;
            } catch (cause) {
                this.error = errorMessage(cause, 'Could not save your CV. Please try again.');
                return false;
            } finally {
                this.saving = false;
            }
        },

        async download() {
            if (this.downloading) return;
            if (!text(this.contact.name)) {
                this.error = 'Add your full name first: it is the heading of your CV.';
                this.go(0);
                return;
            }
            if (!this.ensureCandidate('download')) return;

            this.downloading = true;
            try {
                if (!(await this.save())) return;
                const blob = await apiBlob(`candidate/cvs/${this.cvId}/download`, AUTH);
                const url = URL.createObjectURL(blob);
                const link = document.createElement('a');
                link.href = url;
                link.download = `${(text(this.title) || `${text(this.contact.name)} CV`).replace(/[^A-Za-z0-9]+/g, '-').replace(/^-|-$/g, '').toLowerCase() || 'cv'}.pdf`;
                document.body.appendChild(link);
                link.click();
                link.remove();
                setTimeout(() => URL.revokeObjectURL(url), 10000);
                this.notice = 'Your CV has been downloaded as a PDF.';
            } catch (cause) {
                this.error = errorMessage(cause, 'Could not create the PDF. Please try again.');
            } finally {
                this.downloading = false;
            }
        },
    };
}
