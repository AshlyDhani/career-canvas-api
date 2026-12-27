/**
 * Client for this app's own JSON API (same origin, /api/*).
 *
 * Every endpoint wraps its payload in `{ success, data, meta }` or
 * `{ success: false, error }`. The helpers unwrap that and return
 * `{ data, meta }`, throwing ApiError otherwise.
 *
 * Signed-in calls send a Sanctum personal-access token as a Bearer header
 * (`auth: true`). The token lives in localStorage, never in a cookie, so the
 * HTML pages stay identical for every visitor and can be cached.
 */

const STORAGE_KEY = 'jz.session';

export class ApiError extends Error {
    constructor(message, status, code = 'HTTP_ERROR', details = undefined) {
        super(message);
        this.name = 'ApiError';
        this.status = status;
        this.code = code;
        this.details = details;
    }
}

/* ---------------- stored session ---------------- */

export function readSession() {
    try {
        const parsed = JSON.parse(localStorage.getItem(STORAGE_KEY) || 'null');
        return parsed?.token && parsed?.user?.email ? parsed : null;
    } catch {
        return null; // corrupt value or storage blocked: treat as signed out
    }
}

export function writeSession(session) {
    try {
        if (session) localStorage.setItem(STORAGE_KEY, JSON.stringify(session));
        else localStorage.removeItem(STORAGE_KEY);
    } catch {
        /* private browsing: the session just will not survive a reload */
    }
}

let token = readSession()?.token ?? null;

export function setToken(value) {
    token = value;
}

/* ---------------- requests ---------------- */

/** Serialise params into a query string; arrays become `key[]=`. */
export function toQuery(params = {}) {
    const search = new URLSearchParams();
    for (const [key, value] of Object.entries(params)) {
        if (value === undefined || value === null || value === '') continue;
        if (Array.isArray(value)) {
            for (const v of value) if (v !== '') search.append(`${key}[]`, String(v));
        } else {
            search.append(key, String(value));
        }
    }
    const qs = search.toString();
    return qs ? `?${qs}` : '';
}

export function apiUrl(path) {
    return `/api/${String(path).replace(/^\/+/, '')}`;
}

async function request(path, { timeoutMs = 15000, auth = false, headers = {}, ...rest } = {}) {
    const controller = new AbortController();
    const timer = setTimeout(() => controller.abort(), timeoutMs);

    let response;
    try {
        response = await fetch(apiUrl(path), {
            ...rest,
            signal: controller.signal,
            headers: {
                Accept: 'application/json',
                ...(auth && token ? { Authorization: `Bearer ${token}` } : {}),
                ...headers,
            },
        });
    } catch (cause) {
        throw new ApiError(`Network error requesting ${path}`, 0, 'NETWORK_ERROR', cause);
    } finally {
        clearTimeout(timer);
    }

    let body = null;
    try {
        body = await response.json();
    } catch {
        /* not JSON: handled by the status check below */
    }

    if (!response.ok || !body || body.success === false) {
        const error = body && body.success === false ? body.error : undefined;
        throw new ApiError(
            error?.message ?? body?.message ?? `Request to ${path} failed`,
            response.status,
            error?.code ?? 'HTTP_ERROR',
            error?.details ?? body?.errors,
        );
    }

    return { data: body.data, meta: body.meta };
}

const json = (method) => (path, body, init = {}) =>
    request(path, {
        ...init,
        method,
        body: body === undefined ? undefined : JSON.stringify(body),
        headers: { 'Content-Type': 'application/json', ...(init.headers ?? {}) },
    });

export const apiGet = (path, init) => request(path, init);
export const apiPost = json('POST');
export const apiPatch = json('PATCH');
export const apiPut = json('PUT');
export const apiDelete = (path, init = {}) => request(path, { ...init, method: 'DELETE' });

/** POST multipart form data (file uploads). The browser sets the boundary itself. */
export const apiPostForm = (path, form, init = {}) =>
    request(path, { timeoutMs: 60000, ...init, method: 'POST', body: form });

/** Fetch a binary response (a generated PDF, for example) as a Blob. */
export async function apiBlob(path, { auth = false, method = 'GET', body } = {}) {
    const response = await fetch(apiUrl(path), {
        method,
        body: body === undefined ? undefined : JSON.stringify(body),
        headers: {
            ...(body === undefined ? {} : { 'Content-Type': 'application/json' }),
            ...(auth && token ? { Authorization: `Bearer ${token}` } : {}),
        },
    });
    if (!response.ok) {
        const parsed = await response.json().catch(() => null);
        throw new ApiError(
            parsed?.error?.message ?? `Request to ${path} failed`,
            response.status,
            parsed?.error?.code ?? 'HTTP_ERROR',
            parsed?.error?.details,
        );
    }
    return response.blob();
}

/* ---------------- errors ---------------- */

/** Per-field messages from a 422 (`{ email: ['...'] }`); empty for anything else. */
export function fieldErrors(error) {
    if (!(error instanceof ApiError) || !error.details || typeof error.details !== 'object') return {};
    const out = {};
    for (const [field, messages] of Object.entries(error.details)) {
        if (Array.isArray(messages)) out[field] = messages.map(String);
    }
    return out;
}

/** One readable message for an error, preferring the first field error. */
export function errorMessage(error, fallback = 'Something went wrong.') {
    const first = Object.values(fieldErrors(error))[0]?.[0];
    if (first) return first;
    if (error instanceof ApiError) {
        if (error.code === 'NETWORK_ERROR') return 'Could not reach the server. Please try again.';
        return error.message || fallback;
    }
    return fallback;
}

/* ---------------- account store ---------------- */

const deviceName = () => `web:${navigator.userAgent.slice(0, 100)}`;

/**
 * End any panel session (/admin, /recruit, /account). The panels keep their own
 * session cookie; without this a sign-out here would leave them signed in, and
 * signing in as someone else would open the previous person's panel.
 */
const leavePanel = () => fetch('/panel/leave', { method: 'POST', credentials: 'same-origin' }).catch(() => {});

/**
 * `$store.account`: who is signed in. `user` is null when signed out; `ready`
 * turns true once the stored session has been read, so a page can tell
 * "signed out" from "not checked yet".
 *
 * This gates the interface only. The API enforces every permission itself.
 */
export function accountStore() {
    return {
        user: null,
        ready: false,

        init() {
            const stored = readSession();
            if (stored) {
                // Show the stored user straight away, then confirm with the server.
                this.adopt(stored);
                apiGet('me', { auth: true })
                    .then(({ data }) => this.adopt({ token: stored.token, user: data.user }))
                    .catch((error) => {
                        // Revoked or expired token: sign out. A network blip: keep the session.
                        if (error.status === 401 || error.status === 403) this.clear();
                    });
            }
            this.ready = true;

            // Keep tabs in step: signing out in one signs out the others.
            window.addEventListener('storage', (event) => {
                if (event.key !== STORAGE_KEY) return;
                const next = readSession();
                if (next) this.adopt(next);
                else this.clear(false);
            });
        },

        get role() {
            return this.user?.role ?? null;
        },

        adopt(session) {
            setToken(session.token);
            this.user = session.user;
            writeSession(session);
        },

        clear(persist = true) {
            setToken(null);
            this.user = null;
            if (persist) writeSession(null);
        },

        async signIn(email, password) {
            const { data } = await apiPost('auth/login', { email, password, device_name: deviceName() });
            await leavePanel();
            this.adopt({ token: data.token, user: data.user });
            return data.user;
        },

        async signUp(input) {
            const { data } = await apiPost('auth/register', { ...input, device_name: deviceName() });
            await leavePanel();
            this.adopt({ token: data.token, user: data.user });
            return data.user;
        },

        async signOut() {
            try {
                if (this.user) await apiPost('auth/logout', undefined, { auth: true });
            } catch {
                /* already invalid or unreachable: clearing locally is enough */
            } finally {
                await leavePanel();
                this.clear();
            }
        },
    };
}

/** Ask the layout's account dialog to open. Resolves nothing; watch `$store.account.user`. */
export function openAccountDialog(detail = {}) {
    window.dispatchEvent(new CustomEvent('open-account', { detail }));
}
