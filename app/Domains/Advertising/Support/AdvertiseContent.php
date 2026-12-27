<?php

namespace App\Domains\Advertising\Support;

/**
 * The words on /advertise that are policy, not layout: the questions and
 * answers (also the page's FAQPage markup) and the rules an advert must
 * follow. Kept in one file so they can be changed without touching the page.
 */
final class AdvertiseContent
{
    /**
     * @return list<array{0: string, 1: string}> question, answer
     */
    public static function faqs(bool $online = true): array
    {
        return [
            ['How quickly does my advert go live?',
                'We check every advert before it shows on the site. That takes one working day at most once it is paid for. The days you paid for start counting when the advert goes live, not when you book, so you never lose time to the check.'],
            ['How do I pay?',
                $online
                    ? 'Online through Paynow, in US dollars, with EcoCash, OneMoney, InnBucks or a bank card. Companies that pay from a bank account can choose bank transfer when they book, and we email an invoice with our payment details.'
                    : 'By bank transfer, in US dollars. Choose it when you book and we email an invoice with our payment details. Your advert goes live once the payment arrives and the artwork is approved.'],
            ['What artwork do I need?',
                'A banner is one image file (JPG, PNG, WebP or GIF) at the size shown for its package. The Top banner needs two: one for computers and one for phones. The Sponsored card needs no design at all: you give us a headline, a line of text and, if you like, your logo, and we lay it out.'],
            ['How are impressions and clicks counted?',
                'An impression is counted when at least half of your advert has been on a visitor\'s screen for one second, the usual measure of an advert that was really seen. A click is counted each time someone opens your link. Known bots and crawlers are left out of both.'],
            ['Can I see how my advert is doing?',
                'Yes. Your booking comes with a sign-in to the advertiser dashboard, where you see impressions, clicks and the click rate for every day of the run. You can download the figures as a PDF report at any time, during the run or after it.'],
            ['Do I share the space with other advertisers?',
                'Each package has a small number of places, shown on its price card. When more than one advertiser has booked the same package, every advert is shown once on a page, and they take turns across the positions.'],
            ['Can I change my advert while it is running?',
                'Yes. Send us the new artwork or wording and we swap it in after the same check. Changing the advert does not restart or shorten the run.'],
            ['Do you guarantee a number of clicks?',
                'No. You book the space for a number of days, and we show you honestly what it delivered. How many people click depends on your offer and your artwork, which is why we share the audience figures before you book and a daily report afterwards.'],
            ['What if my advert is not approved?',
                'We tell you exactly what to change and you upload new artwork from your dashboard. Your booking and payment are kept while you do. If the advert cannot be made to fit the rules, we refund the payment in full.'],
        ];
    }

    /**
     * What an advert must follow to be approved.
     *
     * @return list<array{0: string, 1: string}> icon, rule
     */
    public static function rules(): array
    {
        return [
            ['badge-check', 'It names a real business and links to a page that works and matches what the advert promises.'],
            ['shield-check', 'It never asks job seekers to pay for a job, an interview, training or a placement.'],
            ['alert-triangle', 'No misleading claims, fake buttons, or artwork made to look like part of this site.'],
            ['scale', 'It is legal to advertise in Zimbabwe: no adult content, gambling, weapons, tobacco or unlicensed financial offers.'],
            ['eye', 'The wording is readable at the size shown, and any animation is gentle (no flashing).'],
        ];
    }
}
