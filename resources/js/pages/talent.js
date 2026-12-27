import Alpine from 'alpinejs';
import { ApiError, apiBlob, apiDelete, apiGet, apiPost, apiPostForm, apiPut, errorMessage, fieldErrors, openAccountDialog } from '../lib/api';

/**
 * Candidate registration (/talent/register): a four-step profile form.
 *
 * Signed out, step one also creates the job seeker account. After that every
 * "Continue" saves that step to the candidate profile, so nothing is lost if
 * the visitor leaves half way:
 *
 *   POST /api/auth/register                      (step one, when signed out)
 *   PUT  /api/candidate/profile                  (each step, partial)
 *   POST /api/candidate/documents                (the CV file)
 *   GET|POST /api/candidate/contact-unlocks...   (employer contact requests)
 *
 * A signed-in candidate gets the form filled in from their saved profile, so
 * the same page is where they edit it later.
 */

const AUTH = { auth: true };
const MAX_FILE_BYTES = 5 * 1024 * 1024;
const FILE_TYPES = /\.(pdf|docx?)$/i;
const EMAIL = /^[^\s@]+@[^\s@]+\.[^\s@]{2,}$/;

const text = (value) => String(value ?? '').trim();
const digits = (value) => String(value ?? '').replace(/\D/g, '');

function candidateRegistration({ qualifications = [] } = {}) {
    return {
        qualifications,
        step: 1,
        done: false,
        loading: false,
        busy: false,
        showErrors: false,
        serverErrors: [],
        emailTaken: false,
        owner: null,
        existing: false,
        signingUp: false,

        password: '',
        passwordConfirmation: '',
        whatsapp: null,
        skillDraft: '',

        p: {
            fullName: '',
            email: '',
            phone: '',
            location: '',
            headline: '',
            category: '',
            level: '',
            years: '',
            education: '',
            institution: '',
            skills: [],
            summary: '',
            availability: '',
            workModes: [],
            employmentTypes: [],
            salaryMin: '',
            salaryMax: '',
            consent: false,
        },

        // The CV file.
        documents: [],
        uploading: false,
        fileError: '',

        // Employer contact requests.
        requests: [],
        responding: null,
        requestError: '',

        init() {
            this.$watch('$store.account.user', () => this.sync());
            this.sync();
        },

        /* ---------- derived ---------- */

        get signedIn() {
            return this.$store.account.user !== null;
        },
        get isCandidate() {
            return this.$store.account.role === 'candidate';
        },
        get wrongRole() {
            return this.signedIn && !this.isCandidate;
        },
        get needsAccount() {
            return !this.signedIn;
        },
        get cvDocument() {
            return this.documents.find((d) => d.type === 'cv_upload') ?? null;
        },
        get pendingRequests() {
            return this.requests.filter((r) => r.status === 'pending');
        },
        get initials() {
            return text(this.p.fullName)
                .split(/\s+/)
                .slice(0, 2)
                .map((part) => part[0]?.toUpperCase() ?? '')
                .join('');
        },
        get meta() {
            const years = text(this.p.years);
            return [this.p.location, this.p.level, years === '' ? '' : `${years} yrs`].map(text).filter(Boolean).join(' · ');
        },

        /** Share of the profile that is filled in. */
        get completion() {
            const p = this.p;
            const checks = [
                text(p.fullName).length >= 2,
                EMAIL.test(text(p.email)),
                digits(p.phone).length >= 9,
                text(p.location),
                text(p.headline).length >= 4,
                p.category,
                p.level,
                text(p.years) !== '',
                p.education,
                p.skills.length >= 3,
                text(p.summary).length >= 80,
                p.availability,
                p.workModes.length > 0,
                p.employmentTypes.length > 0,
                text(p.salaryMin) !== '' && text(p.salaryMax) !== '',
                this.cvDocument !== null,
            ];
            return Math.round((checks.filter(Boolean).length / checks.length) * 100);
        },

        /** What is wrong with a step, as messages. Empty when it can be saved. */
        problems(step = this.step) {
            const p = this.p;
            const out = [];
            if (step === 1) {
                if (text(p.fullName).length < 2) out.push('Enter your full name.');
                if (!EMAIL.test(text(p.email))) out.push('Enter a valid email address.');
                if (digits(p.phone).length < 9) out.push('Enter a phone number with at least 9 digits.');
                if (!text(p.location)) out.push('Tell us where you are based.');
                if (this.needsAccount) {
                    if (this.password.length < 8) out.push('Choose a password of at least 8 characters.');
                    else if (this.password !== this.passwordConfirmation) out.push('The two passwords do not match.');
                }
            } else if (step === 2) {
                if (text(p.headline).length < 4) out.push('Add a professional headline.');
                if (!p.category) out.push('Choose your industry.');
                if (!p.level) out.push('Choose your experience level.');
                const years = Number(p.years);
                if (text(p.years) === '' || !Number.isInteger(years) || years < 0 || years > 80) out.push('Enter your years of experience as a whole number.');
                if (!p.education) out.push('Choose your highest qualification.');
                if (p.skills.length < 3) out.push('Add at least three skills.');
                const length = text(p.summary).length;
                if (length < 80) out.push(`Write a summary of at least 80 characters (${length} so far).`);
                else if (length > 600) out.push('Keep your summary to 600 characters.');
            } else if (step === 3) {
                if (!p.availability) out.push('Tell us when you can start.');
                if (p.workModes.length === 0) out.push('Choose at least one work mode.');
                if (p.employmentTypes.length === 0) out.push('Choose at least one employment type.');
                const min = Number(p.salaryMin);
                const max = Number(p.salaryMax);
                if (text(p.salaryMin) === '' || text(p.salaryMax) === '' || !(min >= 0) || !(max >= 0)) out.push('Enter the salary range you expect.');
                else if (max < min) out.push('The top of your salary range must not be below the bottom.');
            } else if (step === 4) {
                if (!p.consent) out.push('Please confirm the information is accurate and accept the terms.');
            }
            return out;
        },

        get errors() {
            return this.showErrors ? [...this.problems(), ...this.serverErrors] : this.serverErrors;
        },

        /* ---------- loading ---------- */

        async sync() {
            const user = this.$store.account.user;
            if (!user) {
                this.owner = null;
                this.documents = [];
                this.requests = [];
                return;
            }
            if (!this.isCandidate || this.owner === user.id || this.signingUp) return;
            this.owner = user.id;
            this.emailTaken = false;
            this.serverErrors = [];
            this.loading = true;

            try {
                const { data: profile } = await apiGet('candidate/profile', AUTH);
                this.fill(profile, user);
                this.existing = Boolean(profile?.headline);
                // Side panels: a failure here must not block the form.
                apiGet('candidate/documents', AUTH)
                    .then(({ data }) => (this.documents = Array.isArray(data) ? data : []))
                    .catch(() => null);
                this.loadRequests();
            } catch (cause) {
                if (!(cause instanceof ApiError) || cause.status !== 401) {
                    this.serverErrors = [errorMessage(cause, 'Could not load your profile.')];
                }
            } finally {
                this.loading = false;
            }
        },

        /** Saved values win; anything the visitor typed stays where nothing is saved. */
        fill(profile, user) {
            const p = this.p;
            const keep = (saved, typed) => (saved === null || saved === undefined || saved === '' ? typed : saved);

            p.fullName = keep(profile?.contact?.name, p.fullName || user?.name || '');
            p.email = keep(profile?.contact?.email, p.email || user?.email || '');
            p.phone = keep(profile?.contact?.phone, p.phone);
            this.whatsapp = profile?.contact?.whatsapp ?? null;
            p.location = keep(profile?.location, p.location);
            p.headline = keep(profile?.headline, p.headline);
            p.category = keep(profile?.category, p.category);
            p.level = keep(profile?.level, p.level);
            p.years = String(keep(profile?.years_experience, p.years));
            p.summary = keep(profile?.summary, p.summary);
            p.availability = keep(profile?.availability, p.availability);
            p.salaryMin = String(keep(profile?.salary_min, p.salaryMin));
            p.salaryMax = String(keep(profile?.salary_max, p.salaryMax));
            if (profile?.skills?.length) p.skills = [...profile.skills];
            if (profile?.work_modes?.length) p.workModes = [...profile.work_modes];
            if (profile?.employment_types?.length) p.employmentTypes = [...profile.employment_types];

            // Stored as "Qualification, Institution" in the single education field.
            const saved = text(profile?.education);
            if (saved) {
                const match = this.qualifications.find((q) => saved === q || saved.startsWith(`${q}, `));
                p.education = match ?? '';
                p.institution = match ? saved.slice(match.length).replace(/^,\s*/, '') : saved;
            }
        },

        /* ---------- editing ---------- */

        toggle(list, value) {
            const at = this.p[list].indexOf(value);
            if (at === -1) this.p[list].push(value);
            else this.p[list].splice(at, 1);
        },

        addSkill() {
            for (const raw of this.skillDraft.split(',')) {
                const value = raw.trim().slice(0, 100);
                if (!value || this.p.skills.length >= 15) continue;
                if (this.p.skills.some((s) => s.toLowerCase() === value.toLowerCase())) continue;
                this.p.skills.push(value);
            }
            this.skillDraft = '';
        },
        skillKey(event) {
            if (event.key === 'Enter' || event.key === ',') {
                event.preventDefault();
                this.addSkill();
            } else if (event.key === 'Backspace' && !this.skillDraft && this.p.skills.length) {
                this.p.skills.pop();
            }
        },

        goTo(step) {
            if (step >= this.step && !this.existing) return; // forward only through Continue
            this.showErrors = false;
            this.serverErrors = [];
            this.step = step;
        },

        back() {
            this.showErrors = false;
            this.serverErrors = [];
            this.step = Math.max(1, this.step - 1);
            this.scrollToForm();
        },

        scrollToForm() {
            this.$nextTick(() => this.$refs.form?.scrollIntoView({ behavior: 'smooth', block: 'start' }));
        },

        signInInstead() {
            openAccountDialog({ reason: 'Sign in to continue your profile', mode: 'signin', role: 'candidate' });
        },

        /* ---------- saving ---------- */

        payload(step) {
            const p = this.p;
            if (step === 1) {
                return {
                    location: text(p.location),
                    contact: { name: text(p.fullName), email: text(p.email), phone: text(p.phone), whatsapp: this.whatsapp },
                };
            }
            if (step === 2) {
                return {
                    headline: text(p.headline),
                    category: p.category,
                    level: p.level,
                    years_experience: Number(p.years),
                    education: [p.education, text(p.institution)].filter(Boolean).join(', ').slice(0, 255),
                    skills: [...p.skills],
                    summary: text(p.summary),
                };
            }
            if (step === 3) {
                return {
                    availability: p.availability,
                    work_modes: [...p.workModes],
                    employment_types: [...p.employmentTypes],
                    salary_min: Math.round(Number(p.salaryMin)),
                    salary_max: Math.round(Number(p.salaryMax)),
                    salary_currency: 'USD',
                };
            }
            return {};
        },

        async next() {
            if (this.busy || this.wrongRole) return;
            this.serverErrors = [];
            this.emailTaken = false;
            this.showErrors = true;
            if (this.problems().length) return;

            this.busy = true;
            try {
                if (this.step === 1 && this.needsAccount) await this.createAccount();
                if (this.step < 4) {
                    await apiPut('candidate/profile', this.payload(this.step), AUTH);
                    this.step += 1;
                    this.showErrors = false;
                    this.scrollToForm();
                } else {
                    // Everything again in one request, so a profile edited out of order is whole.
                    await apiPut('candidate/profile', { ...this.payload(1), ...this.payload(2), ...this.payload(3) }, AUTH);
                    this.existing = true;
                    this.done = true;
                    this.showErrors = false;
                    this.$nextTick(() => this.$refs.done?.scrollIntoView({ behavior: 'smooth', block: 'start' }));
                }
            } catch (cause) {
                const fields = Object.values(fieldErrors(cause)).flat();
                this.serverErrors = fields.length ? fields : [errorMessage(cause, 'Could not save. Please try again.')];
            } finally {
                this.busy = false;
            }
        },

        async createAccount() {
            this.signingUp = true;
            try {
                const user = await this.$store.account.signUp({
                    name: text(this.p.fullName),
                    email: text(this.p.email),
                    password: this.password,
                    password_confirmation: this.passwordConfirmation,
                    role: 'candidate',
                });
                this.owner = user.id; // this is their form: do not reload over it
                this.password = '';
                this.passwordConfirmation = '';
            } catch (cause) {
                if (cause instanceof ApiError && cause.status === 422 && fieldErrors(cause).email) this.emailTaken = true;
                throw cause;
            } finally {
                this.signingUp = false;
            }
        },

        editAgain() {
            this.done = false;
            this.step = 1;
            this.scrollToForm();
        },

        /* ---------- CV file ---------- */

        async chooseFile(event) {
            const file = event.target.files?.[0];
            event.target.value = '';
            if (!file || this.uploading) return;
            this.fileError = '';

            if (!FILE_TYPES.test(file.name)) {
                this.fileError = 'Upload a PDF or Word document (.pdf, .doc or .docx).';
                return;
            }
            if (file.size > MAX_FILE_BYTES) {
                this.fileError = 'That file is larger than 5MB. Please upload a smaller one.';
                return;
            }

            this.uploading = true;
            try {
                const previous = this.cvDocument;
                const form = new FormData();
                form.append('file', file);
                form.append('type', 'cv_upload');
                const { data } = await apiPostForm('candidate/documents', form, AUTH);
                this.documents = [data, ...this.documents.filter((d) => d.id !== previous?.id)];
                // One CV on file: the new upload replaces the old one.
                if (previous) apiDelete(`candidate/documents/${previous.id}`, AUTH).catch(() => null);
            } catch (cause) {
                this.fileError = errorMessage(cause, 'Could not upload that file. Please try again.');
            } finally {
                this.uploading = false;
            }
        },

        async removeFile() {
            const doc = this.cvDocument;
            if (!doc || this.uploading) return;
            this.fileError = '';
            this.uploading = true;
            try {
                await apiDelete(`candidate/documents/${doc.id}`, AUTH);
                this.documents = this.documents.filter((d) => d.id !== doc.id);
            } catch (cause) {
                this.fileError = errorMessage(cause, 'Could not remove that file.');
            } finally {
                this.uploading = false;
            }
        },

        async openFile() {
            const doc = this.cvDocument;
            if (!doc) return;
            try {
                const blob = await apiBlob(`candidate/documents/${doc.id}/download`, AUTH);
                const url = URL.createObjectURL(blob);
                const link = document.createElement('a');
                link.href = url;
                link.download = doc.original_name || 'cv';
                document.body.appendChild(link);
                link.click();
                link.remove();
                setTimeout(() => URL.revokeObjectURL(url), 10000);
            } catch (cause) {
                this.fileError = errorMessage(cause, 'Could not open that file.');
            }
        },

        fileSize(bytes) {
            if (!bytes) return '';
            return bytes >= 1048576 ? `${(bytes / 1048576).toFixed(1)} MB` : `${Math.max(1, Math.round(bytes / 1024))} KB`;
        },

        /* ---------- employer contact requests ---------- */

        async loadRequests() {
            try {
                const { data } = await apiGet('candidate/contact-unlocks', AUTH);
                this.requests = Array.isArray(data) ? data : [];
            } catch {
                this.requests = []; // the panel simply stays hidden
            }
        },

        async respond(request, decision) {
            if (this.responding !== null) return;
            this.requestError = '';
            this.responding = request.id;
            try {
                const { data } = await apiPost(`candidate/contact-unlocks/${request.id}/respond`, { decision }, AUTH);
                this.requests = this.requests.map((r) => (r.id === request.id ? { ...r, ...data } : r));
            } catch (cause) {
                this.requestError = errorMessage(cause, 'Could not send your answer. Please try again.');
            } finally {
                this.responding = null;
            }
        },

        requestStatus(request) {
            return { pending: 'Waiting for your answer', accepted: 'Accepted: your email was shared', declined: 'Declined' }[request.status] ?? request.status;
        },
    };
}

Alpine.data('candidateRegistration', candidateRegistration);
