/**
 * What to tell someone who is waiting on a Paynow payment.
 *
 * Paynow answers a mobile money payment with its own words, for example:
 *   "Dial *151*2*7# and enter your EcoCash PIN. Once you have authorized the
 *    payment via your handset, please click Check For Payment below to
 *    conclude this transaction"
 * That opens with the fallback (dialling the code) and names a button its own
 * page has and ours does not. Most people simply get a prompt on their phone,
 * so the message here starts with that: check the phone, enter the PIN. The
 * code to dial comes second, for when no prompt arrives.
 *
 * Returns { lead, detail }: the line to show first, and the smaller one under it.
 */

const WALLETS = { ecocash: 'EcoCash', onemoney: 'OneMoney', innbucks: 'InnBucks' };

/** The button every waiting screen on this site has. */
const CHECK_BUTTON = 'I have paid, check now';

export function paymentPrompt(method, instructions = '') {
    if (method === 'web') {
        return { lead: 'Finish paying on the Paynow page.', detail: 'This page updates by itself once the payment clears.' };
    }

    const wallet = WALLETS[method] ?? 'mobile money';

    // Paynow's steps, without the sentence about its own button.
    let steps = String(instructions ?? '')
        .split(/(?<=[.!?])\s+/)
        .map((sentence) => sentence.trim())
        .filter((sentence) => sentence !== '' && !/check for payment/i.test(sentence))
        .join(' ');

    if (steps !== '' && !/[.!?]$/.test(steps)) steps += '.';
    if (/^dial\b/i.test(steps)) steps = `No prompt on your phone? ${steps}`;

    return {
        lead: `Check your phone and enter your ${wallet} PIN to approve the payment.`,
        detail: [steps, `This page checks for the payment by itself. You can also press "${CHECK_BUTTON}" once you have approved it.`].filter(Boolean).join(' '),
    };
}
