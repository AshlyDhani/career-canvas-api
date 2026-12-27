<?php

namespace App\Domains\Web\Support;

use App\Domains\Jobs\Support\CategoryTaxonomy;
use Illuminate\Support\Facades\DB;

/**
 * The questions and answers the site starts with.
 *
 * They are the ones people type into a search engine about work in Zimbabwe
 * (finding a job, a town, a field, remote work, cruise ships, CVs, scams,
 * posting a vacancy), and each answer links to the page of the site that
 * serves that search.
 *
 * Installed into the database when the tables are created, and again when an
 * admin restores the originals. After that the database is what the page
 * shows: an edit in the admin never comes back here. Written in the notation
 * described on Faqs.
 */
final class FaqDefaults
{
    /**
     * @return list<array{slug: string, title: string, icon: string, items: list<array{0: string, 1: string}>}>
     */
    public static function groups(): array
    {
        $technology = CategoryTaxonomy::TECHNOLOGY;
        $internships = CategoryTaxonomy::INTERNSHIPS;
        $hospitality = CategoryTaxonomy::HOSPITALITY;

        return [
            [
                'slug' => 'finding-a-job',
                'title' => 'Finding a job',
                'icon' => 'search',
                'items' => [
                    ['How do I find a job in Zimbabwe?', 'Start with the [latest jobs in Zimbabwe](/zimbabwe), which lists the newest vacancies first. Narrow the list by field, town or company, or search for a job title. To save checking every day, [sign up for free job alerts](#alerts) and matching vacancies come to you. It also helps to [register your CV](/talent/register) so employers can find you.'],
                    ['Where can I find jobs in Harare, Bulawayo and other towns?', 'Every town with open vacancies has its own page. The busiest right now are {towns}. On the [jobs page](/jobs) you can also pick any town from the filters, and combine it with a field or a job title.'],
                    ['Which jobs are in demand in Zimbabwe right now?', 'It changes from week to week, so we count the live vacancies instead of guessing. Right now the fields with the most open vacancies in Zimbabwe on {site} are {top_fields}. The [job categories page](/categories) shows how many roles are open in every field today.'],
                    ['Where can I find NGO jobs in Zimbabwe?', 'NGO, development and humanitarian vacancies are grouped under [NGO and development jobs](category:ngo-development). Roles there include programme officers, monitoring and evaluation, finance, logistics and field staff. Many NGOs recruit on short deadlines, so [job alerts](#alerts) for that field are worth switching on.'],
                    ['Where can I find teaching, nursing, driving, mining and accounting jobs?', "Each field has its own page: [teaching jobs](category:education-teaching), [nursing and healthcare jobs](category:healthcare-medical), [driver and logistics jobs](category:transport-logistics), [mining jobs](category:mining), [accounting and finance jobs](category:accounting-finance) and [IT and technology jobs](category:{$technology}). The full list of fields, with the number of open roles in each, is on the [job categories page](/categories)."],
                    ['Are there jobs for school leavers, graduates and students on attachment?', "Yes. [Internships and graduate jobs](category:{$internships}) brings together attachment vacancies, internships, graduate trainee programmes and scholarships. Entry-level roles that need no experience also come up in fields such as [retail](category:retail), [customer service](category:customer-service) and [hospitality](category:{$hospitality}). Read the requirements on each listing, as some ask for 5 O-Levels or a specific qualification."],
                    ['Which companies are hiring in Zimbabwe?', 'The [companies hiring now](/companies) page lists every employer with open vacancies and the number of roles each one has. Open a company to see all of its current jobs in one place.'],
                    ['How often are new jobs added?', 'New vacancies are published throughout the day, and the newest always appear first. The [jobs page](/jobs) shows what is new, and [job alerts](#alerts) send you only the roles that match your fields and towns.'],
                    ['How do I get job alerts by email or WhatsApp?', 'Use the [job alerts box](#alerts) at the foot of any page. Enter your email address or WhatsApp number, choose the fields and towns you want, and pick daily or weekly. Alerts are free, and you can change or stop them at any time.'],
                ],
            ],
            [
                'slug' => 'applying',
                'title' => 'Applying and staying safe',
                'icon' => 'send',
                'items' => [
                    ['How do I apply for a job on {site}?', 'Open the job and read the "How to apply" section. Some employers take applications by email, others through their own careers page, and each listing shows the route the employer published. Have an up-to-date CV ready before you start: the [free CV builder](/cv/builder) makes one in a few minutes.'],
                    ['Do I have to pay to apply for a job?', 'No. Browsing and applying on {site} is free, and a genuine employer will never ask you for money to be hired. The cost of recruitment is paid by the employer, not by the applicant.'],
                    ['How can I tell if a job advert is a scam?', 'Be careful with anyone who asks for a registration, placement, medical or visa fee before you have a contract, who guarantees you a job, or who will not give a company name and address you can check. This is most common with offers of work abroad. If a listing on {site} asks you for money, do not pay: tell us at {email} and we will look into it.'],
                    ['How do I apply for a job by email?', 'Use the email address in the advert and put the job title, and the reference number if there is one, in the subject line. Write a short message saying which role you are applying for, then attach your CV and application letter as PDF files, unless the advert asks for something else. Send it before the closing date and follow every other instruction in the listing exactly. If you do not have a CV in PDF yet, the [free CV builder](/cv/builder) gives you one.'],
                    ['What happens when a job closes?', 'A closed vacancy stays visible for a while, clearly marked as closed, so you can still read the details. Every job card shows the application deadline, so check it before you apply. For roles that are still open, go to the [latest jobs](/jobs).'],
                ],
            ],
            [
                'slug' => 'cv-help',
                'title' => 'Your CV',
                'icon' => 'file-text',
                'items' => [
                    ['How do I write a CV for a job in Zimbabwe?', 'Keep it to one or two pages, with a plain layout and a standard font. Start with your contact details and a short profile, then your work experience from the newest job back, your education and your skills. Employers here usually expect referees, so list two or say they are available on request. Change the CV for each role so it matches the advert. The [free CV builder](/cv/builder) sets all of this out for you, and the [career blog](/blog) has more advice.'],
                    ['Is the CV builder free?', 'Yes. You can build your CV in the [free CV builder](/cv/builder) and download it as a PDF without paying.'],
                    ['Can someone write my CV for me?', 'Yes. With [professional CV writing](/cv) a specialist writes your CV for the role you want, and the first draft is back within 48 hours. The packages and prices are on that page, and you can pay with EcoCash, OneMoney, InnBucks or a card.'],
                    ['How can employers find my CV?', '[Register your CV](/talent/register) to create a free candidate profile. Employers looking for staff can ask to contact you, and your details are only shared if you say yes.'],
                ],
            ],
            [
                'slug' => 'remote-and-cruise-ship',
                'title' => 'Remote and cruise ship work',
                'icon' => 'globe',
                'items' => [
                    ['Can I work remotely from Zimbabwe?', "Yes. Many companies abroad hire remote staff wherever they live, but a lot of remote adverts are limited to certain countries. The [remote jobs](/remote) on {site} are the ones open to people based in Zimbabwe, so you do not waste time on roles you cannot take. You will need a reliable internet connection, a plan for power cuts, and working hours that overlap with the employer's time zone."],
                    ['How do remote workers in Zimbabwe get paid?', 'It depends on the employer. Some pay by international bank transfer, others through an online payment or freelance platform, and some hire through a company that runs payroll for them. Before you accept an offer, agree on the currency, the payment method and who covers the fees, and check that the method works with an account you can use in Zimbabwe. Never pay a fee to receive your salary. Current openings are on the [remote jobs](/remote) page.'],
                    ['How do I get a job on a cruise ship from Zimbabwe?', "Cruise lines hire through their own careers pages and through the recruitment partners they appoint. The [cruise ship jobs](/cruise-ship) page lists contracts that accept Zimbabwean applicants, and each listing shows how to apply. Most first contracts are in the hotel departments, such as housekeeping, galley, restaurant, bar and guest services, so hotel or restaurant experience helps. To build that experience first, look at [hospitality and tourism jobs](category:{$hospitality}) in Zimbabwe."],
                    ['What do I need to work on a cruise ship?', 'Requirements differ by cruise line and position, but most ask for a valid passport, good spoken English, a seafarer medical certificate, a police clearance and basic safety training (STCW). The minimum age is 18 on some lines and 21 on others. Depending on where the ship sails you may also need a crew visa, which the employer explains once you have an offer. The [cruise ship jobs](/cruise-ship) listings state what each role needs.'],
                ],
            ],
            [
                'slug' => 'employers',
                'title' => 'For employers',
                'icon' => 'building-2',
                'items' => [
                    ['How do I post a job in Zimbabwe?', '[Create a free employer account](/employer), add your company and submit the vacancy. Our team checks every posting before it goes live, and it then stays up for 30 days.'],
                    ['How much does it cost to advertise a job on {site}?', 'Listing a vacancy is free. [Post a job](/employer) and it is published after a quick review.'],
                    ['Can I show my vacancies on my own website?', 'Yes. The [jobs widget](/employer/embed) gives you a short piece of code to paste into your site, and it then shows your live {site} listings there automatically.'],
                    ['How do I find candidates and CVs?', "Job seekers register their CVs in the [CV database](/talent). With an employer account you post vacancies and manage applications in one place, and a candidate's contact details are shared only when they agree."],
                ],
            ],
        ];
    }

    /**
     * Put the original topics and questions into empty tables.
     *
     * Plain inserts, so it is safe inside a migration and touches no cache.
     */
    public static function install(): void
    {
        $now = now();

        foreach (self::groups() as $position => $group) {
            $groupId = DB::table('faq_groups')->insertGetId([
                'slug' => $group['slug'],
                'title' => $group['title'],
                'icon' => $group['icon'],
                'position' => $position + 1,
                'is_active' => true,
                'created_at' => $now,
                'updated_at' => $now,
            ]);

            DB::table('faqs')->insert(array_map(fn (array $item, int $i) => [
                'faq_group_id' => $groupId,
                'question' => $item[0],
                'answer' => $item[1],
                'position' => $i + 1,
                'is_published' => true,
                'created_at' => $now,
                'updated_at' => $now,
            ], $group['items'], array_keys($group['items'])));
        }
    }

    /** Throw away what is there and start again from the originals. */
    public static function restore(): void
    {
        DB::transaction(function (): void {
            DB::table('faqs')->delete();
            DB::table('faq_groups')->delete();
            self::install();
        });
    }
}
