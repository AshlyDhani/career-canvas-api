<?php

namespace App\Domains\Jobs\Support;

/**
 * Reads a job and files it under one CategoryTaxonomy category.
 *
 * Evidence, strongest first:
 *   1. the title, when it names the kind of work outright ("Accountant");
 *   2. the category the source itself gave the posting;
 *   3. a generic title ("Branch Manager", "Clerk") that only hints at a family;
 *   4. the words of the description;
 *   5. the hub (cruise postings are hospitality work unless shown otherwise);
 *   6. the catch-all.
 *
 * Rule order inside each table matters: the first match wins.
 */
final class CategoryClassifier
{
    /** Words that make a title an IT / software role. */
    private const TECH_TITLE = '/\b(software|developers?|programmers?|coder|devops|dev ops|devsecops|mlops|sysadmin|sre|site reliability|full[- ]?stack|front[- ]?end|back[- ]?end|web (?:developer|designer|administrator|master|project)|webmaster|mobile (?:apps?|developer|engineer)|android|ios (?:developer|engineer)|databases?|dba|data (?:analysts?|engineer(?:ing)?|scientists?|science|architect|analytics|platform|warehouse)|analytics engineer(?:ing)?|business intelligence|bi (?:analyst|developer)|machine learning|ml|ai\/ml|ai (?:engineer|developer|architect|platform|tooling|research\w*|product|scientist|specialist|trainer|foundations|infrastructure|enablement)|llms?|artificial intelligence|rpa|cyber(?:[- ]?security)?|information security|infosec|application security|product security|infrastructure security|security (?:engineer|architect|operations|governance|researcher)|blue team|red team|penetration test(?:er|ing)|threat intelligence|blockchain|web3|smart contracts?|network (?:engineer|administrator|technician|specialist|architect|support)|systems? (?:administrator|analysts?|engineer|developer|architect|analysis)|cloud|platform engineer|infrastructure engineer|integration (?:engineer|specialist)|qa (?:engineer|analyst|tester|lead|automation)|test (?:engineer|automation|analyst)|software tester|sdet|ux|ui|ui\/ux|product designer|product design|erp|sap|sage developer|ict|it (?:officer|manager|support|technician|specialist|analyst|administrator|engineer|director|executive|business partner|auditor|audit|security|associate|assistant|intern|graduate|consultant|lead|operations|infrastructure|projects?|helpdesk)|information (?:technology|systems?)|help ?desk|service desk|technical support|solutions? (?:architect|engineer)|product engineer|scrum master|agile (?:coach|facilitator)|technical (?:program|product|architect|writer)|developer relations|wordpress|shopify|laravel|php|python|java|javascript|typescript|react(?:\.?js)?|node(?:\.?js)?|angular|vue|golang|rust|ruby|rails|\.net|kubernetes|aws|azure|gcp|linux|postgres(?:ql)?|chromium|firmware|embedded|technology|computer (?:technician|programmer|scientist|engineer)|applications? (?:developer|development|support)|digital transformation)\b/i';

    /** Extra tech titles on the remote hub, where a bare "Engineer" is a software engineer. */
    private const REMOTE_TECH_TITLE = '/\b(engineers?|engineering|product (?:managers?|owner|lead)|technical (?:project|lead)|architect)\b/i';

    /**
     * Titles that carry a tech word but are a different job. Checked before
     * TECH_TITLE; a hard tech word (developer, programmer...) overrides them.
     */
    private const NOT_TECH = '/\b(sales|pre-?sales|salesperson|business development|account (?:executive|director|manager)|marketing|marketer|teacher|lecturer|tutor|trainer|educator|dean|professor|data (?:entry|capture|capturer)|recruit(?:er|ing|ment)|food technolog|laboratory technolog|medical technolog|dental technolog|design and technology|legal counsel|general counsel|lawyer|attorney|scholarships?|therapist|nurse|driver|payroll)\b/i';

    private const HARD_TECH = '/\b(developer|programmer|devops|software engineer|data engineer|data scientist|sysadmin|full[- ]?stack|front[- ]?end|back[- ]?end)\b/i';

    /**
     * Titles that say outright what the work is. First match wins.
     *
     * @var list<array{0: string, 1: string}>
     */
    private const TITLE_RULES = [
        // Study and entry routes first: a "Finance Intern" is browsed as an internship.
        ['internships-graduate', '/\b(interns?|internships?|attach(?:e|é|ee|ees|ment)s?|graduate trainees?|graduate (?:programme|program|development|learner)s?|trainee|learnerships?|apprentice(?:ship)?s?|student (?:attach|intern)\w*|scholarships?|bursar(?:y|ies)|fellowships?|development fellow|recent graduates?|graduates)\b/iu'],

        // Calls for consultants and suppliers, not vacancies in a trade.
        ['ngo-development', '/\b(terms of reference|tor|consultanc(?:y|ies)|invitation to tender|expression of interest|request for (?:proposals?|quotations?))\b/i'],

        // Whatever is being sold, a sales job is a sales job.
        ['sales-marketing', '/\b(sales|pre-?sales|salespersons?|salesm[ae]n|business development)\b/i'],

        ['general-other', '/\b(translators?|interpreters?|au pair)\b/i'],

        ['healthcare-medical', '/\b(nurses?|nursing|nurse aide?|sister[- ]in[- ]charge|midwi(?:fe|ves)|doctors?(?! of)|physician|medical (?:officer|doctor|laboratory|lab|assistant|representative|practitioner)|pharmac(?:ist|y)|dispensary|dispenser|radiograph\w*|physiotherap\w*|therap(?:ist|y)|dentist|dental|optometr\w*|hospital|clinic(?:al)?|clinician|caregiver|care ?giver|health ?care|counsell?or|psycholog\w*|laboratory scientist|paramedic|ambulance|veterinar\w*|nutritionist|dietitian|epidemiolog\w*|public health|community based distributor)\b/i'],

        ['education-teaching', '/\b(teachers?|teaching|lecturers?|tutors?|headmaster|headmistress|deputy head|school head|principal (?:of|-)|educators?|professors?|dean|faculty|instructors?|trainers?|librarian|early childhood|ecd|curriculum|academic)\b/i'],

        ['legal', '/\b(lawyers?|legal|attorney|legal practitioner|paralegal|general counsel|counsel|conveyanc\w*|company secretary|compliance)\b/i'],

        ['mining', '/\b(mining|mine|miners?|metallurg\w*|geolog\w*|geotechnical|blast(?:er|ing)|drill(?:er|ing)|crusher|smelter|assay\w*|mineral|underground|shaft|quarry|coal|gold|lithium|platinum)\b/i'],

        ['agriculture', '/\b(farm|farms|farming|farmer|agronom\w*|agricultur\w*|horticultur\w*|livestock|poultry|hatchery|dairy|piggery|irrigation|tobacco|crop|crops|grain|blueberr\w*|abattoir|animal (?:health|husbandry|production)|forestry|wildlife|parks|gardens?|gardener|groundsm[ae]n|tractor)\b/i'],

        ['security', '/\b(security (?:guards?|officers?|manager|supervisor|personnel|controller)|guards?|loss control|control room|cctv|access control|investigat(?:or|ions)|sergeant|patrol|armed response)\b/i'],

        ['hospitality-tourism', '/\b(chef|cook|cooks|pastry|baker|bakery|cake decorator|garde manger|kitchen|culinary|gourmet|waiter|waitress|waitron|barman|bartender|barista|restaurant|hotel|lodge|housekeep\w*|room attendant|concierge|guest (?:relations|services?)|hospitality|tourism|tour (?:guide|consultant|operator)|professional guide|safari|travel (?:consultant|agent)|catering|food and beverage|f&b|sommelier|steward(?:ess)?|cruises?|seaman|deckhand|purser|motorman|wiper|ship|yachts?|ferr(?:y|ies)|cabin crew|spa|club promoters?)\b/i'],

        ['banking-insurance', '/\b(bank(?:er|ing)?|teller|loans? officer|credit (?:officer|analyst|controller|risk|manager)|underwrit\w*|insurance|reinsurance|actuar\w*|claims|microfinance|treasury|investment (?:analyst|officer|manager|banker)|asset manager|fund manager|wealth|forex|trader|traders|stock ?broker|card operations|cash consultant|relationship manager|anti[- ]money|aml)\b/i'],

        ['accounting-finance', '/\b(accountants?|accounting|accounts|bookkeep\w*|audit(?:or|ors|ing)?|tax|finance|financial|fp&a|payroll|creditors|debtors|cashbook|cost(?:ing)? (?:clerk|accountant|controller)|billing|revenue|cfo|chief financial officer|finops|sage)\b/i'],

        ['human-resources', '/\b(human resources?|hr|hrbp|people (?:operations|partner|systems|process|and culture|& culture)|talent|training (?:officer|manager|coordinator|specialist)|recruit(?:er|ers|ment|ing)|industrial relations|labour relations|employee relations|organisational development|organization(?:al)? development|compensation|remuneration)\b/i'],

        ['customer-service', '/\b(customer (?:service|support|care|success|experience|happiness|onboarding|relations|growth|advisor)|client (?:service|support|success|relations)|call cent(?:re|er)|contact cent(?:re|er)|live chat|support (?:specialist|agent|representative|advisor)|community (?:specialist|manager|support)|onboarding specialist)\b/i'],

        ['media-design', '/\b(graphic design\w*|designers?|creative|copy ?writers?|content|writers?|editors?|editorial|journalist|reporter|photograph\w*|videograph\w*|video|animator|illustrator|public relations|pr officer|communications?|corporate affairs|social media|new media|storytelling|brand designer|media|broadcast\w*|presenter|producer)\b/i'],

        ['sales-marketing', '/\b(saleslad(?:y|ies)|selling|marketing|marketers?|brand|product managers?|bdr|sdr|account (?:executive|director|manager)|key accounts?|merchant success|demand generation|growth|seo|geo|crm|lifecycle|go[- ]to[- ]market|gtm|partnerships?|partner|alliances|channel development|fundraising|promoters?|canvassers?|agents?|commission|tele-?sales|telemarket\w*|advertising|e-?commerce|cro|field partner|distributor)\b/i'],

        ['transport-logistics', '/\b(drivers?|driving|rider|chauffeur|truck|fleet|transport|logistics|dispatch\w*|courier|delivery (?:drivers?|riders?|m[ae]n)|procurement|purchasing|buyers?|supply chain|suppl(?:y|ies) officer|warehouse|stores|storeman|storekeeper|stock control\w*|inventory|shipping|receiving|clearing|freight|forwarding|weighbridge|\d?tipper|forklift|aviation|pilot)\b/i'],

        ['construction-property', '/\b(construction|builders?|building|bricklay\w*|quantity survey\w*|surveyors?|architect(?:ural)?|draughts\w*|site (?:manager|engineer|agent|clerk|supervisor|foreman)|general foreman|roads?|tar patcher|estate agent|real estate|property|properties|valuer|valuation|facilities|housing|town planner|sewerage|contracts manager|plumbing)\b/i'],

        ['skilled-trades', '/\b(electricians?|mechanics?|fitters?|fitter and turner|turner|boilermakers?|welders?|welding|plumbers?|carpenters?|joiner|painter|spray painter|panel beater|artisans?|technicians?|millwright|rigger|refrigeration|auto electrician|instrumentation technician|tailor|dressmaker|machinist|(?:excavator|crane|grader|dozer|loader|machine) operators?|foreman|handyman|upholster\w*)\b/i'],

        ['engineering', '/\b(engineers?|engineering|instrumentation|maintenance (?:manager|supervisor|planner)|plant manager|r&d|technical services)\b/i'],

        ['manufacturing', '/\b(manufacturing|production|factory|process (?:controller|operator)|processing|quality (?:control|controller|assurance|inspector)|qc|sheq|she officer|packaging|packer|machine|plant|operators?|brewer|miller|milling|food technolog\w*)\b/i'],

        ['ngo-development', '/\b(programmes?|programs?|monitoring|evaluation|m&e|meal officer|project officer|field officer|community|child protection|gender|humanitarian|advocacy|grants?|donor|livelihoods|social work\w*|volunteers?|research(?:er)?|climate|safeguarding|wash officer|enumerators?)\b/i'],

        ['retail', '/\b(shop|shops|store (?:manager|assistant|supervisor)|till|cashiers?|merchandis\w*|merchanding|retail|supermarket|shelf|petrol attendant|fuel attendant|pump attendant|counter)\b/i'],

        ['administration-office', '/\b(administrat\w*|admin|secretar\w*|receptionist|front desk|personal assistant|executive assistant|office (?:manager|assistant|administrator|clerk)|virtual assistant|clerks?|clerical|data (?:entry|capture|capturer)|records|registry|typist|document controller|booking)\b/i'],

        ['management-executive', '/\b(chief executive|ceo|coo|managing director|managing executive|general manager|executive director|country (?:director|manager)|operations (?:director|manager|supervisor|lead)|director|head of|vice president|vp|business unit manager|branch manager|regional manager|area manager|strategy|strategic|business (?:manager|analyst|management|performance)|project manager|commander)\b/i'],

        ['general-other', '/\b(general hand|general worker|cleaners?|janitor|maids?|domestic|labou?rers?|messenger|office orderly|caretaker|attendant|porter|helper|casual)\b/i'],
    ];

    /**
     * What a source's own category label means. First match wins.
     *
     * @var list<array{0: string, 1: string}>
     */
    private const SOURCE_RULES = [
        ['internships-graduate', '/\b(intern\w*|graduate|attachment|trainee|scholarship|bursar)/i'],
        ['technology', '/\b(technology|information|ict|software|computer|programming|devops|sysadmin|cyber\w*|data science|web|developer|engineering \(software\)|technical support|telecom\w*|it)\b/i'],
        ['banking-insurance', '/\b(bank\w*|insurance|financial services)\b/i'],
        ['accounting-finance', '/\b(account\w*|financ\w*|audit\w*|tax)\b/i'],
        ['human-resources', '/\b(human resources?|hr|recruit\w*)\b/i'],
        ['education-teaching', '/\b(education|teaching|teacher|training|e-learning|academic)\b/i'],
        ['healthcare-medical', '/\b(health\w*|medical|nurs\w*|pharma\w*|bio-?tech)\b/i'],
        ['legal', '/\b(legal|law|compliance)\b/i'],
        ['mining', '/\b(mining|minerals?|metals|oil|gas)\b/i'],
        ['agriculture', '/\b(agricultur\w*|farming|forestry|animal)\b/i'],
        ['hospitality-tourism', '/\b(hospitality|tourism|hotel|travel|leisure|cruise|catering|restaurant)\b/i'],
        ['customer-service', '/\b(customer|call cent\w*|support)\b/i'],
        ['media-design', '/\b(media|design|creative|writing|communications?|pr|journalism|content)\b/i'],
        ['sales-marketing', '/\b(sales|marketing|advertising|business development|seo)\b/i'],
        ['transport-logistics', '/\b(transport|logistics|driving|supply|shipping|warehouse|procurement)\b/i'],
        ['construction-property', '/\b(construction|architect\w*|property|infrastructure|real estate)\b/i'],
        ['manufacturing', '/\b(manufacturing|production|she|sheq)\b/i'],
        ['skilled-trades', '/\b(trades?|mechanic\w*|automotive|technician|artisan)\b/i'],
        ['engineering', '/\b(engineering|engineer)\b/i'],
        ['ngo-development', '/\b(ngos?|social services|development|non-?profit|community)\b/i'],
        ['security', '/\b(security)\b/i'],
        ['retail', '/\b(retail|wholesale|commodity)\b/i'],
        ['administration-office', '/\b(admin\w*|office|secretarial|clerical)\b/i'],
        ['management-executive', '/\b(management|executive|strategic|operations)\b/i'],
        ['general-other', '/\b(general|other)\b/i'],
    ];

    /**
     * Generic titles that only suggest a family. Used after the source label.
     *
     * @var list<array{0: string, 1: string}>
     */
    private const WEAK_TITLE_RULES = [
        ['management-executive', '/\b(manager|managers|lead|leader|head|supervisor|executive|officer in charge|advisor|consultant|specialist)\b/i'],
        ['administration-office', '/\b(assistant|officer|associate|coordinators?|co-?ordinators?)\b/i'],
    ];

    /**
     * Words that, in the body of a posting, point at a category.
     *
     * @var array<string, string>
     */
    private const DESCRIPTION_RULES = [
        'technology' => '/\b(software|programming|developer|api|apis|database|sql|cloud|devops|javascript|python|java|php|cybersecurity|infrastructure as code|kubernetes|source code|git|machine learning|data pipelines?|ict|information technology|computer science|networking|servers?|backend|frontend)\b/i',
        'accounting-finance' => '/\b(accounting|accounts|reconciliations?|ledger|ifrs|audit|auditing|tax|budget(?:ing)?|financial statements|cima|acca|bookkeeping|invoices?|payroll)\b/i',
        'banking-insurance' => '/\b(bank|banking|loans?|credit|insurance|underwriting|claims|policyholders?|microfinance|investments?|portfolio)\b/i',
        'sales-marketing' => '/\b(sales|selling|targets?|leads?|prospects?|marketing|campaigns?|brand|customers? acquisition|revenue growth|pipeline|commission|seo|advertising)\b/i',
        'customer-service' => '/\b(customer service|customer support|customer queries|call cent(?:re|er)|tickets?|customer satisfaction|complaints)\b/i',
        'human-resources' => '/\b(human resources|recruitment|onboarding|employee relations|payroll|labour law|performance management|talent acquisition)\b/i',
        'education-teaching' => '/\b(teach|teaching|students?|pupils|learners|curriculum|lessons?|classroom|school|lectur\w+|syllabus)\b/i',
        'healthcare-medical' => '/\b(patients?|clinical|nursing|hospital|medical|health facility|medicines?|diagnos\w+|treatment)\b/i',
        'engineering' => '/\b(engineering|mechanical|electrical|civil|maintenance|commissioning|design calculations|autocad|plant equipment)\b/i',
        'mining' => '/\b(mining|mine|ore|mineral|underground|drilling|blasting|metallurg\w+)\b/i',
        'agriculture' => '/\b(farm|farming|crops?|livestock|agronomy|irrigation|harvest|horticulture|agricultur\w+)\b/i',
        'construction-property' => '/\b(construction|building site|contractors?|quantity surveying|real estate|property|tenants?|valuation)\b/i',
        'manufacturing' => '/\b(manufacturing|production line|factory|quality control|packaging|haccp|iso 9001|sheq)\b/i',
        'transport-logistics' => '/\b(driving|drivers? licen[cs]e|defensive|deliver(?:y|ies)|logistics|warehouse|procurement|suppliers?|tenders?|stock|inventory|fleet)\b/i',
        'hospitality-tourism' => '/\b(guests?|hotel|restaurant|kitchen|food and beverage|hospitality|housekeeping|menu|tourism|cruise|ship|vessel|onboard)\b/i',
        'ngo-development' => '/\b(ngo|donor|beneficiar\w+|humanitarian|programme|monitoring and evaluation|communities|grant|usaid|unicef|non-?profit|safeguarding)\b/i',
        'legal' => '/\b(legal|litigation|contracts? law|legislation|court|attorney|llb|statutory|compliance)\b/i',
        'media-design' => '/\b(graphic design|photoshop|illustrator|adobe|content creation|copywriting|editing|social media|journalism|public relations|video)\b/i',
        'security' => '/\b(security guard|guarding|patrols?|access control|cctv|theft|loss control)\b/i',
        'retail' => '/\b(shop|till|cashier|merchandising|shelves|retail|supermarket|point of sale)\b/i',
        'skilled-trades' => '/\b(class [1-4]|journeyman|trade test|artisan|welding|wiring|fault finding|workshop|apprenticeship)\b/i',
        'administration-office' => '/\b(filing|reception|minutes|correspondence|office administration|secretarial|diary|typing|record keeping|clerical)\b/i',
    ];

    /**
     * @param  string|null  $sourceCategory  the label the source gave the posting, if any
     * @param  string|null  $description  the posting body (HTML is stripped)
     * @return string a CategoryTaxonomy slug
     */
    public static function classify(string $title, ?string $sourceCategory = null, ?string $description = null, ?string $hubSlug = null): string
    {
        $title = self::cleanTitle($title);

        if ($title !== '' && ($slug = self::fromStrongTitle($title, $hubSlug)) !== null) {
            return $slug;
        }

        $text = self::plain($description);

        // The source's own label, unless it is the catch-all (handled last) or it
        // claims a tech role the posting does not back up: boards file sales and
        // relationship jobs at tech companies under "Programming" all the time.
        $source = self::fromSourceLabel($sourceCategory);
        if ($source !== null && $source !== CategoryTaxonomy::FALLBACK
            && ($source !== CategoryTaxonomy::TECHNOLOGY || self::hits(self::DESCRIPTION_RULES['technology'], $text) >= 3)) {
            return $source;
        }

        foreach (self::WEAK_TITLE_RULES as [$slug, $pattern]) {
            if ($title !== '' && preg_match($pattern, $title) === 1) {
                // A generic title is a weak signal: let a clear description outrank it.
                return self::fromDescription($text, minimum: 4) ?? $slug;
            }
        }

        return self::fromDescription($text, minimum: 2)
            ?? ($hubSlug === 'cruise-ship' ? CategoryTaxonomy::HOSPITALITY : CategoryTaxonomy::FALLBACK);
    }

    /** True when the title alone marks an IT / software role. */
    public static function isTechTitle(string $title, ?string $hubSlug = null): bool
    {
        $title = self::cleanTitle($title);

        if (preg_match(self::NOT_TECH, $title) === 1 && preg_match(self::HARD_TECH, $title) !== 1) {
            return false;
        }

        return preg_match(self::TECH_TITLE, $title) === 1
            || ($hubSlug === 'remote' && preg_match(self::REMOTE_TECH_TITLE, $title) === 1);
    }

    /** The taxonomy slug a source category label maps to, or null. */
    public static function fromSourceLabel(?string $label): ?string
    {
        $label = trim(html_entity_decode((string) $label));
        if ($label === '') {
            return null;
        }

        foreach (self::SOURCE_RULES as [$slug, $pattern]) {
            if (preg_match($pattern, $label) === 1) {
                return $slug;
            }
        }

        return null;
    }

    private static function fromStrongTitle(string $title, ?string $hubSlug): ?string
    {
        // Entry routes into tech stay in tech ("IT Intern"), so check tech first.
        if (self::isTechTitle($title, $hubSlug)) {
            return CategoryTaxonomy::TECHNOLOGY;
        }

        foreach (self::TITLE_RULES as [$slug, $pattern]) {
            if (preg_match($pattern, $title) === 1) {
                return $slug;
            }
        }

        return null;
    }

    /** The category whose vocabulary the description uses most, if any clearly leads. */
    private static function fromDescription(string $text, int $minimum): ?string
    {
        if ($text === '') {
            return null;
        }

        $best = null;
        $bestScore = 0;
        $tied = false;

        foreach (self::DESCRIPTION_RULES as $slug => $pattern) {
            $score = self::hits($pattern, $text);
            if ($score > $bestScore) {
                [$best, $bestScore, $tied] = [$slug, $score, false];
            } elseif ($score === $bestScore && $score > 0) {
                $tied = true;
            }
        }

        return $bestScore >= $minimum && ! $tied ? $best : null;
    }

    /** Distinct keywords of a pattern present in the text. */
    private static function hits(string $pattern, string $text): int
    {
        if ($text === '' || preg_match_all($pattern, $text, $m) === false) {
            return 0;
        }

        return count(array_unique(array_map('strtolower', $m[0])));
    }

    /** Drop the noise scrapers leave on titles: expiry stamps, board suffixes, entities. */
    private static function cleanTitle(string $title): string
    {
        $title = html_entity_decode($title, ENT_QUOTES | ENT_HTML5);
        $title = preg_replace('/\s+-\s+Expiry Date:.*$/i', '', $title) ?? $title;
        $title = preg_replace('/\s+\|\s+(?:work ?afro|pri)\s*$/i', '', $title) ?? $title;
        // "... at Company" names the employer, not the work.
        $title = preg_replace('/\s+at\s+[A-Z][\w.&\' -]*$/u', '', $title) ?? $title;

        return trim(preg_replace('/[\s_]+/', ' ', $title) ?? $title);
    }

    private static function plain(?string $html): string
    {
        if ($html === null || trim($html) === '') {
            return '';
        }

        $text = html_entity_decode(strip_tags(preg_replace('/<[^>]+>/', ' ', $html) ?? $html), ENT_QUOTES | ENT_HTML5);

        return mb_substr(trim(preg_replace('/\s+/', ' ', $text) ?? $text), 0, 4000);
    }
}
