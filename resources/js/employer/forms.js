/**
 * Field validators and text helpers for the employer forms. Each validator
 * returns an error message, or null when the value is fine (empty is fine:
 * these fields are optional). The API enforces the same rules; these exist to
 * tell the user immediately.
 */

const HOST = /^([a-z0-9]([a-z0-9-]*[a-z0-9])?\.)+[a-z]{2,}$/i;

/** Add https:// when the user typed a bare domain, e.g. "acme.co.zw". */
export function normalizeWebsite(value) {
    const v = String(value ?? '').trim();
    if (v === '') return '';
    return /^[a-z][a-z0-9+.-]*:\/\//i.test(v) ? v : `https://${v}`;
}

export function validateWebsite(value) {
    const v = normalizeWebsite(value);
    if (v === '') return null;
    try {
        const url = new URL(v);
        if (url.protocol !== 'http:' && url.protocol !== 'https:') {
            return 'Use a web address starting with http:// or https://';
        }
        if (!HOST.test(url.hostname)) return 'Enter a real website address, e.g. https://example.co.zw';
        return null;
    } catch {
        return 'Enter a valid website address, e.g. https://example.co.zw';
    }
}

export function validateEmail(value) {
    const v = String(value ?? '').trim();
    if (v === '') return null;
    // Practical check: one @, a dotted domain, no spaces.
    return /^[^\s@]+@[^\s@]+\.[^\s@]{2,}$/.test(v) ? null : 'Enter a valid email, e.g. hr@company.co.zw';
}

export function validatePhone(value) {
    const v = String(value ?? '').trim();
    if (v === '') return null;
    const digits = v.replace(/\D/g, '');
    if (!/^\+?[0-9\s\-().]+$/.test(v) || digits.length < 7 || digits.length > 15) {
        return 'Enter a valid phone number, e.g. +263 77 123 4567';
    }
    return null;
}

/** http(s) URL check for an apply link. */
export function validateApplyUrl(value) {
    const v = String(value ?? '').trim();
    if (v === '') return null;
    const message = 'Enter a valid link, e.g. https://company.co.zw/careers';
    try {
        const url = new URL(v);
        return (url.protocol === 'https:' || url.protocol === 'http:') && HOST.test(url.hostname) ? null : message;
    } catch {
        return message;
    }
}

const escapeHtml = (s) => s.replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;');
const BULLET = /^([-*\u2022])\s+/;

/**
 * Turn a plain-text description (blank line = new paragraph, lines starting
 * with "-", "*" or a bullet = list items) into the structural HTML the site
 * renders. Text that already contains tags is left for the server sanitiser.
 * Done here because the server's sanitiser collapses bare newlines.
 */
export function descriptionToHtml(text) {
    const trimmed = String(text ?? '').trim();
    if (/<[a-z][\s\S]*>/i.test(trimmed)) return trimmed;

    return trimmed
        .split(/\n{2,}/)
        .map((block) => {
            const lines = block
                .split('\n')
                .map((l) => l.trim())
                .filter(Boolean);
            if (lines.length > 0 && lines.every((l) => BULLET.test(l))) {
                return `<ul>${lines.map((l) => `<li>${escapeHtml(l.replace(BULLET, ''))}</li>`).join('')}</ul>`;
            }
            return `<p>${lines.map(escapeHtml).join('<br>')}</p>`;
        })
        .join('');
}

/**
 * The reverse, for the edit form: a stored body made only of paragraphs, line
 * breaks and bullet lists (what descriptionToHtml produces) goes back to the
 * plain text the employer typed. Anything richer is returned untouched, so an
 * edit never silently drops headings or links.
 */
export function descriptionToText(html) {
    const source = String(html ?? '').trim();
    if (!/<[a-z][\s\S]*>/i.test(source)) return source;

    const doc = new DOMParser().parseFromString(source, 'text/html');
    const simple = [...doc.body.querySelectorAll('*')].every((el) => ['P', 'BR', 'UL', 'LI'].includes(el.tagName));
    if (!simple) return source;

    const blocks = [];
    for (const node of doc.body.childNodes) {
        if (node.nodeType === Node.TEXT_NODE) {
            if (node.textContent.trim()) blocks.push(node.textContent.trim());
        } else if (node.tagName === 'UL') {
            blocks.push([...node.querySelectorAll('li')].map((li) => `- ${li.textContent.trim()}`).join('\n'));
        } else if (node.tagName === 'P') {
            const copy = node.cloneNode(true);
            copy.querySelectorAll('br').forEach((br) => br.replaceWith('\n'));
            blocks.push(
                copy.textContent
                    .split('\n')
                    .map((l) => l.trim())
                    .join('\n')
                    .trim(),
            );
        }
    }
    return blocks.filter(Boolean).join('\n\n');
}

/** Money from minor units: 1500 USD reads "$15.00". */
export const money = (amount, currency = 'USD') =>
    `${currency === 'USD' ? '$' : `${currency} `}${(Number(amount) / 100).toFixed(2)}`;

/** A date for a list row; empty when there is none. */
export const shortDate = (iso) => (iso ? new Date(iso).toLocaleDateString() : '');

/** "full_time" reads "Full Time". */
export const labelize = (s) => String(s ?? '').replace(/_/g, ' ').replace(/\b\w/g, (m) => m.toUpperCase());
