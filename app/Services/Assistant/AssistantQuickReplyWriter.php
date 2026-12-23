<?php

namespace App\Services\Assistant;

use App\Models\Product;
use Carbon\CarbonImmutable;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;

/**
 * Words Maanyag's quick answers in English, Cebuano or Taglish: the direct answer first,
 * then at most one useful observation. It only formats figures it is given.
 */
class AssistantQuickReplyWriter
{
    /** @var 'en'|'ceb'|'tl' */
    private string $language = 'en';

    private CarbonImmutable $now;

    /** Names the sales channel in front of "sales", for example "online sales". */
    private string $salesNoun = 'sales';

    private const PERIOD_NAMES = [
        'today' => ['today', 'karong adlawa', 'ngayong araw'],
        'yesterday' => ['yesterday', 'gahapon', 'kahapon'],
        'this_week' => ['this week', 'karong semanaha', 'ngayong linggo'],
        'last_week' => ['last week', 'miaging semana', 'noong nakaraang linggo'],
        'this_month' => ['this month', 'karong bulana', 'ngayong buwan'],
        'last_month' => ['last month', 'miaging bulan', 'noong nakaraang buwan'],
        'this_year' => ['this year', 'karong tuiga', 'ngayong taon'],
        'last_year' => ['last year', 'miaging tuig', 'noong nakaraang taon'],
        'last_7_days' => ['in the last 7 days', 'sa miaging 7 ka adlaw', 'nitong huling 7 araw'],
        'last_30_days' => ['in the last 30 days', 'sa miaging 30 ka adlaw', 'nitong huling 30 araw'],
        'last_90_days' => ['in the last 90 days', 'sa miaging 90 ka adlaw', 'nitong huling 90 araw'],
    ];

    /** Below this many sales, a pattern is only a first impression. */
    private const ENOUGH_FOR_A_PATTERN = 20;

    private const WEEKDAY_NAMES = [
        1 => ['Monday', 'Lunes', 'Lunes'], 2 => ['Tuesday', 'Martes', 'Martes'], 3 => ['Wednesday', 'Miyerkules', 'Miyerkules'],
        4 => ['Thursday', 'Huwebes', 'Huwebes'], 5 => ['Friday', 'Biyernes', 'Biyernes'], 6 => ['Saturday', 'Sabado', 'Sabado'], 7 => ['Sunday', 'Domingo', 'Linggo'],
    ];

    /** @param 'en'|'ceb'|'tl' $language */
    public function speak(string $language, CarbonImmutable $now): void
    {
        $this->language = $language;
        $this->now = $now;
        $this->salesNoun = 'sales';
    }

    public function onlyChannel(?string $channel): void
    {
        $this->salesNoun = match ($channel) {
            null => 'sales',
            'online' => 'online sales',
            'walk_in' => 'walk-in sales',
            default => $channel.' sales',
        };
    }

    /**
     * Plain greetings, thanks and goodbyes. Anything with more to say goes to the normal chat.
     *
     * @return array{message: string, suggestions: list<string>}|null
     */
    public function social(string $text): ?array
    {
        $tail = '(?: (?:there|maanyag|po|kaayo|so much|a lot|very much|again|ha|bes|friend|dear))*';
        $hour = (int) $this->now->format('G');
        $greeting = $this->say(
            match (true) {
                $hour < 12 => 'Good morning', $hour < 18 => 'Good afternoon', default => 'Good evening'
            },
            match (true) {
                $hour < 12 => 'Maayong buntag', $hour < 18 => 'Maayong hapon', default => 'Maayong gabii'
            },
            match (true) {
                $hour < 12 => 'Magandang umaga', $hour < 18 => 'Magandang hapon', default => 'Magandang gabi'
            },
        );

        if (preg_match('/^(?:(?:hi+|hello+|hey+|yo|good (?:morning|afternoon|evening|day)|maayong (?:buntag|hapon|gabii|adlaw|udto)|magandang (?:umaga|hapon|gabi|araw))'.$tail.')+$/u', $text) === 1) {
            return ['message' => Arr::random([
                $greeting.$this->say('! It\'s good to hear from you. What\'s on your mind?', '! Nalipay ko nga naa ka. Unsay naa sa imong hunahuna?', '! Buti nandito ka. Ano\'ng nasa isip mo?'),
                $greeting.$this->say('! I\'m here whenever you\'re ready.', '! Naa ra ko diri kung andam na ka.', '! Nandito lang ako kapag ready ka na.'),
                $greeting.$this->say('! How\'s your day going so far?', '! Kumusta ang imong adlaw?', '! Kumusta ang araw mo?'),
            ]), 'suggestions' => $this->suggestions('social', null)];
        }

        if (preg_match('/^(?:(?:so|wait|hey|maanyag) )*(?:(?:are|r) (?:you|u) (?:(?:a|an|really|actually|just|even) )*(?:robot|bot|chatbot|ai|human|person|real|real person|machine|computer|program)(?: or (?:a |an )?(?:robot|bot|ai|human|person|real person|machine))?|(?:who|what) are you|what your name|(?:robot|bot|ai|tao|tawo|totoong tao|tinuod nga tawo)(?: po)? (?:ka|ba)(?: (?:ba|ka|lang|ra|talaga|diay))*|(?:sino|kinsa) ka(?: ba| man)?|(?:ano|unsa|unsay) (?:ang )?(?:pangalan mo|imong (?:pangalan|ngalan)))'.$tail.'$/u', $text) === 1) {
            return ['message' => $this->say(
                "I'm Maanyag, the AI assistant of your Wear Me Maanyag system. I'm not a person, but I can read your store records, explain them, and keep you company while you work.",
                'Ako si Maanyag, ang AI assistant sa imong Wear Me Maanyag system. Dili ko tawo, pero makabasa ko sa records sa imong tindahan, makapasabot niini, ug makig-estorya nimo samtang nagtrabaho ka.',
                'Ako si Maanyag, ang AI assistant ng Wear Me Maanyag system mo. Hindi ako tao, pero kaya kong basahin at ipaliwanag ang records ng store mo, at samahan ka habang nagtatrabaho.',
            ), 'suggestions' => $this->suggestions('social', null)];
        }

        if (preg_match('/^(?:(?:ok|okay|great|nice|cool|perfect|sige|all right|alright) )*(?:thanks|thank you|thank u|ty|tnx|salamat|maraming salamat|daghang salamat)'.$tail.'$/u', $text) === 1) {
            return ['message' => Arr::random([
                $this->say('You\'re welcome! Just message me if something else comes up.', 'Walay sapayan! Ingna lang ko kung naa pa kay pangutana.', 'Walang anuman! Sabihan mo lang ako kung may kailangan ka pa.'),
                $this->say('Anytime! Happy to help.', 'Bisan kanus-a! Nalipay ko nga nakatabang.', 'Anytime! Masaya akong makatulong.'),
                $this->say('Glad that helped!', 'Maayo kay nakatabang ko!', 'Buti naman nakatulong ako!'),
            ]), 'suggestions' => []];
        }

        if (preg_match('/^(?:(?:ok|okay|sige|thanks|salamat) )*(?:bye(?: bye)?|goodbye|good night|goodnight|see you|babay|paalam)(?: (?:later|soon|tomorrow|ugma|bukas))?'.$tail.'$/u', $text) === 1) {
            return ['message' => Arr::random([
                $this->say('Take care! I\'ll be here when you need me.', 'Amping! Naa ra ko diri kung kinahanglan ko nimo.', 'Ingat! Nandito lang ako kapag kailangan mo ako.'),
                $this->say('See you! Rest well.', 'Hangtod sa sunod! Pahulay og maayo.', 'Kita-kits! Magpahinga ka nang mabuti.'),
            ]), 'suggestions' => []];
        }

        if (preg_match('/^(?:maanyag )?(?:what (?:can|do) (?:you|i) (?:do|help(?: me)?(?: with)?|know|ask(?: you)?)(?: for me)?|how can you help(?: me)?|help|help me|unsa(?:y)? (?:imong |ang imong )?(?:mahimo|matabang)(?: nimo)?|ano(?:ng)? (?:ang )?(?:kaya mong gawin|magagawa mo|maitutulong mo))'.$tail.'$/u', $text) === 1) {
            return ['message' => $this->say(
                "I can look things up in your store and explain what I find:\n- **Sales**: totals, comparisons, average sale, your best day\n- **Products**: stock and prices, what's running low, what sells and what doesn't\n- **Unpaid sales**: how many and how much in total\n- **How-to**: where to click to get something done\n- **PDF reports** you can open right here\n\nI only read your records, so I can't change anything.",
                "Makatan-aw ko sa imong tindahan ug ipasabot nako ang akong makita:\n- **Sales**: total, pagkumpara, average, ug pinakadako nga adlaw\n- **Products**: stock ug presyo, unsay hapit mahurot, unsay kusog ug hinay mahalin\n- **Unpaid sales**: pila kabuok ug pila ang total\n- **How-to**: asa mo-click para mahuman ang usa ka butang\n- **PDF reports** nga maablihan nimo diri\n\nMakabasa ra ko sa imong records, dili ko makausab niini.",
                "Kaya kong tingnan ang records ng store mo at ipaliwanag ang makikita ko:\n- **Sales**: total, pagkukumpara, average, at pinakamalakas na araw\n- **Products**: stock at presyo, ano ang paubos, ano ang mabenta at hindi\n- **Unpaid sales**: ilan at magkano ang total\n- **How-to**: saan magki-click para matapos ang isang bagay\n- **PDF reports** na mabubuksan mo rito\n\nNagbabasa lang ako ng records, kaya wala akong mababago.",
            ), 'suggestions' => $this->suggestions('social', null)];
        }

        return null;
    }

    /**
     * @param  array{start: CarbonImmutable, end: CarbonImmutable, running: bool}  $window
     * @param  array{count: int, total: float, average: float}  $sales
     * @param  array{start: CarbonImmutable, end: CarbonImmutable, running: bool}  $previousWindow
     * @param  array{count: int, total: float, average: float}  $previous
     */
    public function sales(string $period, array $window, array $sales, array $previousWindow, array $previous): string
    {
        $when = $this->when($period, $window);

        if ($sales['count'] === 0) {
            $message = $this->say("No {$this->salesNoun} recorded **{$when}**".($window['running'] ? ' yet.' : '.'), "Walay {$this->salesNoun} nga na-record **{$when}**".($window['running'] ? ' sa pagkakaron.' : '.'), "Walang na-record na {$this->salesNoun} **{$when}**".($window['running'] ? ' sa ngayon.' : '.'));

            return $previous['count'] === 0 ? $message : $message.' '.$this->say(
                'For '.$this->range($previousWindow).", you had {$this->money($previous['total'])} from {$this->countSales($previous['count'])}.",
                'Sa '.$this->range($previousWindow).", naa kay {$this->money($previous['total'])} gikan sa {$this->countSales($previous['count'])}.",
                'Noong '.$this->range($previousWindow).", may {$this->money($previous['total'])} ka mula sa {$this->countSales($previous['count'])}.",
            );
        }

        $message = $this->say(
            "You recorded **{$this->money($sales['total'])}** in {$this->salesNoun} {$when}, from **{$this->countSales($sales['count'])}**.",
            "Naka-record ka og **{$this->money($sales['total'])}** nga {$this->salesNoun} {$when}, gikan sa **{$this->countSales($sales['count'])}**.",
            "Naka-record ka ng **{$this->money($sales['total'])}** na {$this->salesNoun} {$when}, mula sa **{$this->countSales($sales['count'])}**.",
        );

        if ($previous['total'] <= 0.0) {
            return $message;
        }

        // Today is never finished, so a day-to-day drop would read as bad news too early.
        if ($period === 'today') {
            return $message.' '.$this->say(
                "Yesterday's full day was {$this->money($previous['total'])}.",
                "Ang tibuok adlaw gahapon kay {$this->money($previous['total'])}.",
                "Ang buong araw kahapon ay {$this->money($previous['total'])}.",
            );
        }

        return $message.' '.$this->changeSentence($sales['total'], $previous['total'], $this->range($previousWindow));
    }

    /**
     * @param  array{count: int, total: float, average: float}  $today
     * @param  array{count: int, total: float, average: float}  $month
     * @param  array{start: CarbonImmutable, end: CarbonImmutable, running: bool}  $monthWindow
     */
    public function salesAtAGlance(array $today, array $month, array $monthWindow): string
    {
        return $this->say("Here's where your {$this->salesNoun} stand:", "Mao ni ang kahimtang sa imong {$this->salesNoun}:", "Ito ang lagay ng {$this->salesNoun} mo:")
            ."\n- **".$this->say('Today', 'Karong adlawa', 'Ngayong araw').'**: '.$this->amountAndCount($today)
            ."\n- **".$this->say('This month', 'Karong bulana', 'Ngayong buwan').'** ('.$this->range($monthWindow).'): '.$this->amountAndCount($month);
    }

    /**
     * @param  array{start: CarbonImmutable, end: CarbonImmutable, running: bool}  $window
     * @param  array{count: int, total: float, average: float}  $sales
     * @param  array{start: CarbonImmutable, end: CarbonImmutable, running: bool}  $otherWindow
     * @param  array{count: int, total: float, average: float}  $other
     * @param  array{window: array{start: CarbonImmutable, end: CarbonImmutable, running: bool}, sales: array{count: int, total: float, average: float}}|null  $whole  The whole earlier period, when only its first days were compared.
     */
    public function comparison(string $period, array $window, array $sales, array $otherWindow, array $other, ?array $whole = null): string
    {
        if ($sales['count'] === 0 && $other['count'] === 0 && $whole === null) {
            $ranges = [$this->range($window), $this->range($otherWindow)];

            return $this->say("No {$this->salesNoun} are recorded for **{$ranges[0]}** or **{$ranges[1]}**, so there's nothing to compare yet.", "Walay {$this->salesNoun} nga narekord sa **{$ranges[0]}** o **{$ranges[1]}**, mao nga wala pay ikakumpara.", "Walang {$this->salesNoun} na naitala sa **{$ranges[0]}** o **{$ranges[1]}**, kaya wala pang maikukumpara.");
        }

        $lines = "\n- **".$this->range($window).'**: '.$this->amountAndCount($sales)."\n- **".$this->range($otherWindow).'**: '.$this->amountAndCount($other);
        $difference = round($sales['total'] - $other['total'], 2);

        if ($difference === 0.0) {
            $lead = $this->say(ucfirst($this->salesNoun).' are **the same** in both periods.', '**Parehas** ra ang sales sa duha ka panahon.', '**Pareho** lang ang sales sa dalawang panahon.');
        } else {
            $amount = $this->money(abs($difference)).$this->percent($difference, $other['total']);
            $lead = $difference > 0
                ? $this->say("Better: {$this->salesNoun} are **up {$amount}**.", "Mas maayo: **misaka og {$amount}** ang {$this->salesNoun}.", "Mas maganda: **tumaas ng {$amount}** ang {$this->salesNoun}.")
                : $this->say("Lower: {$this->salesNoun} are **down {$amount}**.", "Mas ubos: **mikunhod og {$amount}** ang {$this->salesNoun}.", "Mas mababa: **bumaba ng {$amount}** ang {$this->salesNoun}.");
        }

        if (abs($this->days($window) - $this->days($otherWindow)) > 3) {
            $lines .= "\n\n".$this->say('These cover different numbers of days, so treat the difference as a rough guide.', 'Lahi ang gidaghanon sa mga adlaw niini, mao nga banabana ra ang kalainan.', 'Magkaiba ang bilang ng araw nito, kaya tantya lang ang diperensya.');
        } elseif ($period === 'today') {
            $lines .= "\n\n".$this->say("Today isn't over yet, so this can still change.", 'Wala pa mahuman ang adlaw, mausab pa ni.', 'Hindi pa tapos ang araw, kaya puwede pa itong magbago.');
        } elseif ($window['running']) {
            $lines .= "\n\n".$this->say('I compared the same number of days so it\'s fair.', 'Parehas nga gidaghanon sa adlaw ang akong gikumpara aron patas.', 'Parehong bilang ng araw ang kinumpara ko para patas.');
        }

        if ($whole !== null) {
            $range = $this->range($whole['window']);
            $total = $this->amountAndCount($whole['sales']);
            $lines .= ' '.$this->say("The whole of {$range} had {$total}.", "Ang tibuok {$range} kay {$total}.", "Ang buong {$range} ay may {$total}.");
        }

        return $lead.$lines;
    }

    /**
     * @param  array{start: CarbonImmutable, end: CarbonImmutable, running: bool}  $window
     * @param  array{count: int, total: float, average: float}  $sales
     */
    public function averageSale(string $period, array $window, array $sales): string
    {
        $when = $this->when($period, $window);

        return $sales['count'] === 0
            ? $this->say("There are no {$this->salesNoun} {$when}, so there's no average yet.", "Walay sales {$when}, mao nga wala pay average.", "Walang sales {$when}, kaya wala pang average.")
            : $this->say(
                "Your average sale {$when}".($this->salesNoun === 'sales' ? '' : " for {$this->salesNoun}")." is **{$this->money($sales['average'])}**. That's {$this->money($sales['total'])} across {$this->countSales($sales['count'])}.",
                "Ang average kada sale {$when} kay **{$this->money($sales['average'])}**. Mao na ang {$this->money($sales['total'])} nga gibahin sa {$this->countSales($sales['count'])}.",
                "Ang average kada sale {$when} ay **{$this->money($sales['average'])}**. Iyan ang {$this->money($sales['total'])} na hinati sa {$this->countSales($sales['count'])}.",
            );
    }

    /**
     * @param  array{start: CarbonImmutable, end: CarbonImmutable, running: bool}  $window
     * @param  array{date: CarbonImmutable, count: int, total: float, days: int}|null  $day
     */
    public function bestDay(string $period, array $window, ?array $day): string
    {
        $when = $this->when($period, $window);

        if ($day === null) {
            return $this->say("There are no {$this->salesNoun} {$when}, so there's no best day yet.", "Walay sales {$when}, mao nga wala pay pinakadako nga adlaw.", "Walang sales {$when}, kaya wala pang pinakamalakas na araw.");
        }

        $date = $day['date']->format('l, F j');

        return $this->say(
            "Your strongest day {$when}".($this->salesNoun === 'sales' ? '' : " for {$this->salesNoun}")." was **{$date}**, with **{$this->money($day['total'])}** from {$this->countSales($day['count'])}.",
            "Ang pinakadako nimo nga adlaw {$when} kay **{$date}**, nga naay **{$this->money($day['total'])}** gikan sa {$this->countSales($day['count'])}.",
            "Ang pinakamalakas mong araw {$when} ay **{$date}**, na may **{$this->money($day['total'])}** mula sa {$this->countSales($day['count'])}.",
        );
    }

    /**
     * @param  array{start: CarbonImmutable, end: CarbonImmutable, running: bool}  $window
     * @param  array{date: CarbonImmutable, count: int, total: float, days: int}|null  $day
     */
    public function worstDay(string $period, array $window, ?array $day): string
    {
        if ($day === null) {
            return $this->say("There are no {$this->salesNoun} {$this->when($period, $window)}, so there's no slowest day to show.", "Walay sales {$this->when($period, $window)}, mao nga walay pinakahinay nga adlaw.", "Walang sales {$this->when($period, $window)}, kaya walang pinakamahinang araw.");
        }

        $when = $this->when($period, $window);
        $date = $day['date']->format('l, F j');
        $empty = $this->days($window) - $day['days'];
        $message = $this->say(
            "Your slowest day with a sale {$when} was **{$date}**, with **{$this->money($day['total'])}** from {$this->countSales($day['count'])}.",
            "Ang pinakahinay nga adlaw nga naay sale {$when} kay **{$date}**, nga naay **{$this->money($day['total'])}** gikan sa {$this->countSales($day['count'])}.",
            "Ang pinakamahinang araw na may sale {$when} ay **{$date}**, na may **{$this->money($day['total'])}** mula sa {$this->countSales($day['count'])}.",
        );

        return $empty <= 0 ? $message : $message.' '.$this->say(
            "**{$empty}** other ".($empty === 1 ? 'day' : 'days')." had no {$this->salesNoun} at all.",
            "**{$empty}** ka adlaw ang walay bisan usa ka sale.",
            "**{$empty}** araw ang walang kahit isang sale.",
        );
    }

    /** @param array{window: array{start: CarbonImmutable, end: CarbonImmutable, running: bool}, count: int, weekdays: list<array{weekday: int, count: int, average: float}>, weekend: float, weekday: float}|null $pattern */
    public function busyDays(?array $pattern, bool $asksAboutWeekends): string
    {
        if ($pattern === null) {
            return $this->noPatternYet();
        }

        $range = $this->range($pattern['window']);
        $days = array_values(array_filter($pattern['weekdays'], fn (array $day): bool => $day['count'] > 0));
        $name = fn (array $day): string => $this->say(...self::WEEKDAY_NAMES[$day['weekday']]);

        if ($asksAboutWeekends) {
            $perDay = $this->say('a day', 'kada adlaw', 'kada araw');
            $lead = match (true) {
                $pattern['weekend'] > $pattern['weekday'] => $this->say('**Weekends are stronger** on average:', '**Mas kusog ang weekend** kung i-average:', '**Mas malakas ang weekend** kung i-average:'),
                $pattern['weekend'] < $pattern['weekday'] => $this->say('**Weekdays are stronger** on average:', '**Mas kusog ang weekdays** kung i-average:', '**Mas malakas ang weekdays** kung i-average:'),
                default => $this->say('Weekends and weekdays are **about the same**:', '**Parehas** ra ang weekend ug weekdays:', '**Pareho** lang ang weekend at weekdays:'),
            };
            $lines = [
                '**'.$this->say('Saturday and Sunday', 'Sabado ug Domingo', 'Sabado at Linggo')."**: {$this->money($pattern['weekend'])} {$perDay}",
                '**'.$this->say('Monday to Friday', 'Lunes hangtod Biyernes', 'Lunes hanggang Biyernes')."**: {$this->money($pattern['weekday'])} {$perDay}",
            ];
        } else {
            $lead = $this->say("**{$name($days[0])}** is usually your strongest day:", "**{$name($days[0])}** ang kasagarang pinakakusog nga adlaw:", "**{$name($days[0])}** ang karaniwang pinakamalakas na araw:");
            $lines = array_map(fn (array $day): string => "**{$name($day)}**: {$this->money($day['average'])} ".$this->say('on average', 'ang average', 'ang average')." ({$this->countSales($day['count'])})", array_slice($days, 0, 3));
            $quietest = $pattern['weekdays'][count($pattern['weekdays']) - 1];

            if (count($pattern['weekdays']) === 7 && count($days) > 3) {
                $lines[] = $this->say('Quietest', 'Pinakahinay', 'Pinakamahina').": **{$name($quietest)}**, {$this->money($quietest['average'])}";
            }
        }

        return $lead."\n- ".implode("\n- ", $lines)."\n\n"
            .$this->say("Based on {$this->salesNoun} from {$range}.", "Base sa sales gikan {$range}.", "Base sa sales noong {$range}.").$this->patternCaution($pattern['count']);
    }

    /**
     * @param  array{start: CarbonImmutable, end: CarbonImmutable, running: bool}  $window
     * @param  array{count: int, hours: list<array{hour: int, count: int}>}  $pattern
     */
    public function busyHours(array $window, array $pattern): string
    {
        if ($pattern['hours'] === []) {
            return $this->noPatternYet();
        }

        $label = fn (int $hour): string => $this->now->setTime($hour, 0)->format('g A').'–'.$this->now->setTime(($hour + 1) % 24, 0)->format('g A');
        $range = $this->range($window);
        $best = $label($pattern['hours'][0]['hour']);
        $lines = array_map(fn (array $hour): string => "- **{$label($hour['hour'])}**: {$this->countSales($hour['count'])}", $pattern['hours']);

        return $this->say("**{$best}** is your busiest time:", "**{$best}** ang pinakadaghan og sales:", "**{$best}** ang may pinakamaraming sales:")
            ."\n".implode("\n", $lines)."\n\n"
            .$this->say("This uses the time each sale was recorded, {$range}.", "Base ni sa oras nga gi-record ang matag sale, {$range}.", "Base ito sa oras na ni-record ang bawat sale, {$range}.").$this->patternCaution($pattern['count']);
    }

    /**
     * What was sold in a period, biggest amount first.
     *
     * @param  array{start: CarbonImmutable, end: CarbonImmutable, running: bool}  $window
     * @param  array{units: int, sales: int}  $sold
     * @param  list<array{name: string, units: int, amount: float}>  $products
     */
    public function soldList(string $period, array $window, array $sold, array $products): string
    {
        $message = $this->unitsSold($period, $window, $sold);
        $lines = array_map(fn (array $product): string => "- **{$this->name($product['name'])}**: {$product['units']} ({$this->money($product['amount'])})", array_slice($products, 0, 8));

        return $lines === [] ? $message : rtrim($message, '.').":\n".implode("\n", $lines).$this->more(count($products) - 8);
    }

    /**
     * @param  array{start: CarbonImmutable, end: CarbonImmutable, running: bool}  $window
     * @param  array{count: int, total: float, average: float}  $sales
     */
    public function forecast(array $window, array $sales): string
    {
        $lead = $this->say("I can't predict future sales, but I can show your pace so far.", 'Dili ko makatag-an sa umaabot nga sales, pero mapakita nako ang imong dagan karon.', 'Hindi ko mahuhulaan ang susunod na sales, pero maipapakita ko ang takbo mo ngayon.');

        if ($sales['count'] === 0) {
            return $lead.' '.$this->say('There are no sales this month yet.', 'Wala pay sales karong bulana.', 'Wala pang sales ngayong buwan.');
        }

        $total = $this->money($sales['total']);
        $perDay = $this->money($sales['total'] / $this->days($window));

        return $lead.' '.$this->say(
            "This month ({$this->range($window)}) you have **{$total}**, about **{$perDay} a day**.",
            "Karong bulana ({$this->range($window)}) naa nay **{$total}**, mga **{$perDay} kada adlaw**.",
            "Ngayong buwan ({$this->range($window)}) may **{$total}** na, mga **{$perDay} kada araw**.",
        );
    }

    /**
     * @param  array{start: CarbonImmutable, end: CarbonImmutable, running: bool}|null  $window
     * @param  array{count: int, products: Collection<int, Product>}  $added
     */
    public function newProducts(?string $period, ?array $window, array $added): string
    {
        $when = $window === null ? '' : ' '.$this->when($period, $window);

        if ($added['count'] === 0) {
            return $this->say("No products were added{$when}.", "Walay produkto nga gidugang{$when}.", "Walang produktong idinagdag{$when}.");
        }

        $lead = $window === null
            ? $this->say('Your newest products:', 'Ang pinakabag-o nimo nga mga produkto:', 'Ang mga pinakabago mong produkto:')
            : $this->say("**{$added['count']}** ".($added['count'] === 1 ? 'product was' : 'products were')." added{$when}:", "**{$added['count']}** ka produkto ang gidugang{$when}:", "**{$added['count']}** produkto ang idinagdag{$when}:");

        return $lead."\n".$this->productLines($added['products']).($window === null ? '' : $this->more($added['count'] - $added['products']->count()));
    }

    /** @param list<array{name: string, quantity: int, sold: int}> $products */
    public function outOfStock(array $products): string
    {
        if ($products === []) {
            return $this->say('Good news: nothing is out of stock right now.', 'Maayong balita: walay hurot nga produkto karon.', 'Good news: walang ubos na produkto ngayon.');
        }

        $count = count($products);
        $lines = array_map(fn (array $product): string => "- **{$this->name($product['name'])}**"
            .($product['sold'] > 0 ? ': '.$this->say("{$product['sold']} sold in 30 days", "{$product['sold']} nahalin sa 30 ka adlaw", "{$product['sold']} nabenta sa 30 araw") : ''), array_slice($products, 0, 8));

        return $this->say("**{$count}** ".($count === 1 ? 'product is' : 'products are').' out of stock:', "**{$count}** ka produkto ang hurot na:", "**{$count}** produkto ang ubos na:")
            ."\n".implode("\n", $lines).$this->more($count - 8);
    }

    /**
     * @param  Collection<int, Product>  $products
     * @param  array{min: ?int, max: ?int}  $price
     * @param  Product|null  $cheapest  The cheapest match in stock, shown when the limit is below every price.
     */
    public function withinPrice(Collection $products, array $price, ?string $name, ?Product $cheapest = null): string
    {
        $min = $this->money((float) $price['min']);
        $max = $this->money((float) $price['max']);
        $limit = match (true) {
            $price['min'] === null => $this->say("at {$max} or less", "nga {$max} o ubos pa", "na {$max} pababa"),
            $price['max'] === null => $this->say("at {$min} or more", "nga {$min} o labaw pa", "na {$min} pataas"),
            default => $this->say("from {$min} to {$max}", "gikan {$min} hangtod {$max}", "mula {$min} hanggang {$max}"),
        };
        $matching = $name === null ? '' : $this->say(" matching \"{$name}\"", " nga \"{$name}\"", " na \"{$name}\"");
        $count = $products->count();

        if ($count === 0) {
            return $this->say("Nothing{$matching} is in stock {$limit}.", "Walay produkto{$matching} nga naay stock {$limit}.", "Walang produkto{$matching} na may stock {$limit}.").($cheapest === null ? '' : ' '.$this->say(
                "The cheapest is **{$this->name($cheapest->product_name)}** at **{$this->money((float) $cheapest->price)}**.",
                "Ang pinakabarato kay ang **{$this->name($cheapest->product_name)}**, **{$this->money((float) $cheapest->price)}**.",
                "Ang pinakamura ay ang **{$this->name($cheapest->product_name)}**, **{$this->money((float) $cheapest->price)}**.",
            ));
        }

        return $this->say(
            "**{$count}** ".($count === 1 ? 'product' : 'products')."{$matching} in stock {$limit}:",
            "**{$count}** ka produkto{$matching} nga naay stock {$limit}:",
            "**{$count}** produkto{$matching} na may stock {$limit}:",
        )."\n".$this->productLines($products->take(8)).$this->more($count - 8);
    }

    /**
     * @param  list<array{name: string, quantity: int}>  $items
     * @param  array{count: int, balance: float}  $unpaid
     */
    public function unpaidItems(array $items, array $unpaid): string
    {
        if ($items === [] || $unpaid['count'] === 0) {
            return $this->unpaid($unpaid);
        }

        $lines = array_map(fn (array $item): string => '- **'.$this->name($item['name']).'** × '.$item['quantity'], array_slice($items, 0, 10));

        return $this->say("These items are in sales that aren't fully paid yet:", 'Kini nga mga item naa sa sales nga wala pa mabayri og tibuok:', 'Ito ang mga item sa sales na hindi pa bayad nang buo:')
            ."\n".implode("\n", $lines).$this->more(count($items) - 10)."\n\n".$this->unpaid($unpaid).' '
            .$this->say("To see each customer's balance, open **Unpaid sales**.", 'Para sa balanse sa matag customer, ablihi ang **Unpaid sales**.', 'Para sa balanse ng bawat customer, buksan ang **Unpaid sales**.');
    }

    /** Maanyag gives the total only; the date and customer of each balance stay on the Unpaid sales page. */
    public function unpaidDates(): string
    {
        return $this->say('To see the date of each one, open **Unpaid sales**.', 'Aron makita ang petsa sa matag usa, ablihi ang **Unpaid sales**.', 'Para makita ang petsa ng bawat isa, buksan ang **Unpaid sales**.');
    }

    /** Shown when the online chat did not answer in time; the suggestions under it are answered at once. */
    public function unavailable(): string
    {
        return $this->say(
            "Sorry, I couldn't get an answer for that one just now. Please try again in a moment. I can answer the questions below right away.",
            'Pasensya, wala pa koy tubag niana karon. Palihog sulayi pag-usab unya. Ang mga pangutana sa ubos matubag nako dayon.',
            'Pasensya, wala pa akong sagot diyan ngayon. Pakisubukan ulit mamaya. Masasagot ko agad ang mga tanong sa ibaba.',
        );
    }

    public function askWhatTheyMean(bool $namedPeriod): string
    {
        return $namedPeriod
            ? $this->say('What would you like to know for those days: total sales, best sellers, or something else?', 'Unsa ang gusto nimong mahibaloan ana nga mga adlaw: total sales, pinakamahalin, o uban pa?', 'Ano ang gusto mong malaman sa mga araw na iyon: total sales, pinakamabenta, o iba pa?')
            : $this->say('Do you mean your sales, your stock or your unpaid balances?', 'Ang sales ba, ang stock o ang wala pa mabayri ang imong gipasabot?', 'Ang sales ba, ang stock o ang hindi pa bayad ang ibig mong sabihin?');
    }

    public function askWhatToCheck(): string
    {
        return $this->say('Sure! What would you like me to check?', 'Sige! Unsa ang gusto nimong akong tan-awon?', 'Sige! Ano ang gusto mong tingnan ko?');
    }

    private function noPatternYet(): string
    {
        return $this->say("There are no {$this->salesNoun} in that period yet, so I can't see a pattern.", "Wala pay {$this->salesNoun} niana nga panahon, mao nga wala pa koy makita nga pattern.", "Wala pang {$this->salesNoun} sa panahong iyon, kaya wala pa akong makitang pattern.");
    }

    private function patternCaution(int $sales): string
    {
        return $sales >= self::ENOUGH_FOR_A_PATTERN ? '' : ' '.$this->say(
            "That's only {$this->countSales($sales)}, so treat it as an early hint.",
            "{$this->countSales($sales)} pa lang ni, mao nga sayo pa nga timailhan.",
            "{$this->countSales($sales)} pa lang ito, kaya maagang palatandaan pa lang.",
        );
    }

    /** @param Collection<int, Product> $products */
    private function productLines(Collection $products): string
    {
        return $products->map(fn (Product $product): string => "- **{$this->name($product->product_name)}**: {$this->money((float) $product->price)}, "
            .($product->quantity <= 0 ? $this->say('out of stock', 'hurot na', 'ubos na') : $product->quantity.' '.$this->say('left', 'nabilin', 'natitira')))->implode("\n");
    }

    /**
     * @param  array{start: CarbonImmutable, end: CarbonImmutable, running: bool}|null  $window
     * @param  list<array{name: string, units: int}>  $products
     */
    public function bestSellers(?string $period, ?array $window, array $products): string
    {
        $when = $window === null ? $this->say('of all time', 'sukad sa sinugdan', 'mula noong simula') : $this->when($period, $window);

        if ($products === []) {
            return $this->say("There are no fully paid sales {$when}, so I can't rank your best sellers.", "Walay bayad na nga sales {$when}, mao nga dili pa nako ma-rank ang kusog mahalin.", "Walang bayad na sales {$when}, kaya hindi ko pa mai-rank ang mabenta.");
        }

        $top = $this->name($products[0]['name']);
        $lead = $this->say("**{$top}** is your best seller {$when}:", "**{$top}** ang pinakakusog mahalin {$when}:", "**{$top}** ang pinakamabenta {$when}:");
        $lines = array_map(fn (array $product, int $index): string => ($index + 1).'. '.$this->name($product['name']).': **'.$product['units'].'** '.$this->say('sold', 'nahalin', 'nabenta'), $products, array_keys($products));

        return $lead."\n".implode("\n", $lines)."\n\n".$this->say('This counts fully paid sales only.', 'Ang bayad na nga sales ra ang giapil niini.', 'Bayad na sales lang ang kasama rito.');
    }

    /**
     * @param  array{start: CarbonImmutable, end: CarbonImmutable, running: bool}|null  $window
     * @param  list<array{name: string, units: int, amount: float}>  $entries
     */
    public function topEarners(?string $period, ?array $window, array $entries, bool $byCategory = false): string
    {
        $when = $window === null ? $this->say('of all time', 'sukad sa sinugdan', 'mula noong simula') : $this->when($period, $window);

        if ($entries === []) {
            return $this->say("There are no sales recorded {$when}, so there's nothing to rank yet.", "Walay sales nga na-record {$when}, mao nga wala pay ma-rank.", "Walang na-record na sales {$when}, kaya wala pang mai-rank.");
        }

        $top = $this->name($entries[0]['name']);
        $lead = $byCategory
            ? $this->say("**{$top}** is your strongest category {$when}:", "**{$top}** ang pinakakusog nga category {$when}:", "**{$top}** ang pinakamalakas na category {$when}:")
            : $this->say("**{$top}** brought in the most {$when}:", "**{$top}** ang naghatag og pinakadako nga halin {$when}:", "**{$top}** ang may pinakamalaking benta {$when}:");
        $lines = array_map(fn (array $entry, int $index): string => ($index + 1).'. '.$this->name($entry['name']).': **'.$this->money($entry['amount']).'** ('.$entry['units'].' '.$this->say('sold', 'nahalin', 'nabenta').')', $entries, array_keys($entries));

        return $lead."\n".implode("\n", $lines)."\n\n".$this->say(
            'This is sales amount, not profit, and it includes unpaid sales.',
            'Kantidad ni sa halin, dili ganansya, ug apil ang wala pa mabayri.',
            'Halaga ito ng benta, hindi tubo, at kasama ang hindi pa bayad.',
        );
    }

    /**
     * @param  array{start: CarbonImmutable, end: CarbonImmutable, running: bool}  $window
     * @param  array{units: int, sales: int}  $sold
     */
    public function unitsSold(string $period, array $window, array $sold): string
    {
        $when = $this->when($period, $window);

        if ($sold['units'] === 0) {
            return $this->say("No items sold {$when}.", "Walay nahalin nga item {$when}.", "Walang nabentang item {$when}.");
        }

        $items = $sold['units'] === 1 ? 'item' : 'items';

        return $this->say(
            "You sold **{$sold['units']} {$items}** {$when}, across {$this->countSales($sold['sales'])}.",
            "**{$sold['units']} ka item** ang nahalin {$when}, gikan sa {$this->countSales($sold['sales'])}.",
            "**{$sold['units']} na item** ang nabenta {$when}, mula sa {$this->countSales($sold['sales'])}.",
        );
    }

    /** @param Collection<int, Product> $products */
    public function byPrice(Collection $products, bool $highestFirst): string
    {
        if ($products->isEmpty()) {
            return $this->say('Nothing is in stock right now, so there are no prices to compare.', 'Walay stock karon, mao nga walay presyo nga makumpara.', 'Walang stock ngayon, kaya walang presyong maikukumpara.');
        }

        $first = $products->first();
        $name = $this->name($first->product_name);
        $price = $this->money((float) $first->price);
        $lead = $highestFirst
            ? $this->say("Your most expensive item in stock is **{$name}** at **{$price}**.", "Ang pinakamahal nga naay stock kay ang **{$name}**, **{$price}**.", "Ang pinakamahal na may stock ay ang **{$name}**, **{$price}**.")
            : $this->say("Your cheapest item in stock is **{$name}** at **{$price}**.", "Ang pinakabarato nga naay stock kay ang **{$name}**, **{$price}**.", "Ang pinakamura na may stock ay ang **{$name}**, **{$price}**.");
        $next = $products->skip(1)->map(fn (Product $product): string => '- '.$this->name($product->product_name).': '.$this->money((float) $product->price))->implode("\n");

        return $next === '' ? $lead : $lead."\n\n".$this->say('Next in line:', 'Ang sunod:', 'Ang kasunod:')."\n".$next;
    }

    public function staffSales(): string
    {
        return $this->say(
            "I don't rank your staff. To see how many sales one person recorded, open **Cashiers** and press the view icon on their row.",
            'Dili nako i-rank ang imong staff. Aron makita kung pila ka sales ang na-record sa usa ka tawo, ablihi ang **Cashiers** ug pindota ang view icon sa iyang row.',
            'Hindi ko niraranggo ang staff mo. Para makita kung ilang sales ang na-record ng isang tao, buksan ang **Cashiers** at pindutin ang view icon sa row niya.',
        );
    }

    /** @param array{products: list<array{name: string, quantity: int, price: float}>, count: int, in_stock: int, days: int} $slow */
    public function slowMovers(array $slow): string
    {
        if ($slow['count'] === 0) {
            return $this->say(
                "Good news: everything you've had on the rack for a while sold at least once in the last {$slow['days']} days.",
                "Maayong balita: ang tanan nga dugay-dugay na sa rack nahalin bisan kausa sa miaging {$slow['days']} ka adlaw.",
                "Good news: lahat ng matagal-tagal nang naka-display ay nabenta kahit isang beses nitong huling {$slow['days']} araw.",
            );
        }

        $lead = $this->say(
            "**{$slow['count']}** of your {$slow['in_stock']} in-stock products had no sales in the last {$slow['days']} days:",
            "**{$slow['count']}** sa imong {$slow['in_stock']} ka produkto nga naay stock ang wala mahalin sa miaging {$slow['days']} ka adlaw:",
            "**{$slow['count']}** sa {$slow['in_stock']} mong produktong may stock ang walang benta nitong huling {$slow['days']} araw:",
        );
        $lines = array_map(fn (array $product): string => '- **'.$this->name($product['name']).'**: '.$product['quantity'].' '.$this->say('in stock at', 'ang stock, tag', 'ang stock, tig').' '.$this->money($product['price']), $slow['products']);

        return $lead."\n".implode("\n", $lines).$this->more($slow['count'] - count($slow['products']));
    }

    /** @param array{products: list<array{name: string, quantity: int, price: float}>, count: int, in_stock: int, days: int} $slow */
    public function slowAdvice(array $slow): string
    {
        if ($slow['count'] === 0) {
            return $this->slowMovers($slow);
        }

        return $this->slowMovers($slow)."\n\n".$this->say(
            "A few ideas to get them moving:\n- Style one with a best seller and post the outfit\n- Bundle two slow pieces at one price\n- Put them at the front, or feature them in your next TikTok or Facebook live\n- Try a short, dated markdown instead of a permanent one\n\nThese are general ideas, so start small and see what works.",
            "Pipila ka ideya aron mahalin ni:\n- Iparis ang usa sa kusog mahalin ug i-post ang outfit\n- I-bundle ang duha ka hinay sa usa ka presyo\n- Ibutang sa atubangan, o ipakita sa sunod nimo nga TikTok o Facebook live\n- Sulayi ang mubo nga sale nga naay petsa\n\nKinatibuk-ang ideya ra ni, sugdi sa gamay ug tan-awa unsay mo-epekto.",
            "Ilang idea para gumalaw ang mga ito:\n- I-partner ang isa sa mabenta at i-post ang outfit\n- I-bundle ang dalawang mabagal sa isang presyo\n- Ilagay sa harap, o ipakita sa susunod mong TikTok o Facebook live\n- Subukan ang maikling sale na may petsa\n\nGeneral na idea lang ito, kaya magsimula sa maliit at tingnan kung ano ang gumagana.",
        );
    }

    /** @param list<array{name: string, quantity: int, sold: int}> $products */
    public function lowStock(array $products, ?string $name = null): string
    {
        if ($products === []) {
            return $name === null
                ? $this->say('Good news: nothing is running low right now.', 'Maayong balita: walay hapit mahurot karon.', 'Good news: walang paubos ngayon.')
                : $this->say("Nothing matching \"{$name}\" is running low right now.", "Walay hapit mahurot nga \"{$name}\" karon.", "Walang paubos na \"{$name}\" ngayon.");
        }

        $count = count($products);
        $first = $products[0];
        $lead = $first['sold'] > 0 && $first['quantity'] <= 0
            ? $this->say('Restock **'.$this->name($first['name']).'** first: it was selling, and now it\'s out of stock.', 'Unaha og restock ang **'.$this->name($first['name']).'**: mahalin unta ni, pero hurot na.', 'Unahing i-restock ang **'.$this->name($first['name']).'**: nabebenta ito, pero ubos na.')
            : ($first['sold'] > 0
            ? $this->say('Restock **'.$this->name($first['name']).'** first: it\'s low and still selling.', 'Unaha og restock ang **'.$this->name($first['name']).'**: gamay na ug kusog pa mahalin.', 'Unahing i-restock ang **'.$this->name($first['name']).'**: kaunti na at nabebenta pa.')
            : $this->say("**{$count}** ".($count === 1 ? 'product is' : 'products are').' running low:', "**{$count}** ka produkto ang hapit na mahurot:", "**{$count}** produkto ang paubos na:"));
        $lines = array_map(fn (array $product): string => '- **'.$this->name($product['name']).'**: '
            .($product['quantity'] <= 0 ? $this->say('out of stock', 'hurot na', 'ubos na') : $this->say($product['quantity'].' left', $product['quantity'].' na lang', $product['quantity'].' na lang'))
            .($product['sold'] > 0 ? $this->say(", {$product['sold']} sold in 30 days", ", {$product['sold']} nahalin sa 30 ka adlaw", ", {$product['sold']} nabenta sa 30 araw") : ''), array_slice($products, 0, 8));

        return $lead."\n".implode("\n", $lines).$this->more($count - 8);
    }

    /** @param array{products: int, units: int, value: float} $inventory */
    public function inventory(array $inventory, int $lowCount): string
    {
        $message = $this->say(
            "You have **{$inventory['products']} active ".($inventory['products'] === 1 ? 'product' : 'products')."** with **{$inventory['units']} pieces** in stock, worth **{$this->money($inventory['value'])}** at selling price.",
            "Naa kay **{$inventory['products']} ka aktibong produkto** nga naay **{$inventory['units']} ka buok** nga stock, nga mobalor og **{$this->money($inventory['value'])}** sa presyo nga pangbaligya.",
            "May **{$inventory['products']} active na produkto** ka na may **{$inventory['units']} piraso** sa stock, na nagkakahalaga ng **{$this->money($inventory['value'])}** sa selling price.",
        );

        return $lowCount === 0 ? $message : $message.' '.$this->say(
            "**{$lowCount}** ".($lowCount === 1 ? 'is' : 'are').' running low.', "**{$lowCount}** niini ang hapit na mahurot.", "**{$lowCount}** sa mga ito ang paubos na.",
        );
    }

    /** @param array{count: int, balance: float} $unpaid */
    public function unpaid(array $unpaid): string
    {
        if ($unpaid['count'] === 0) {
            return $this->say('Good news: you have **no unpaid balances** right now.', 'Maayong balita: **walay wala mabayri** karon.', 'Good news: **walang hindi pa bayad** ngayon.');
        }

        $count = $unpaid['count'];

        return $this->say(
            "**{$this->money($unpaid['balance'])}** is still unpaid, across **{$this->countSales($count)}**.",
            "**{$this->money($unpaid['balance'])}** pa ang wala mabayri, gikan sa **{$this->countSales($count)}**.",
            "**{$this->money($unpaid['balance'])}** pa ang hindi bayad, mula sa **{$this->countSales($count)}**.",
        );
    }

    /** @param Collection<int, Product> $products */
    public function products(Collection $products, bool $priceFirst): string
    {
        if ($products->count() === 1) {
            $product = $products->first();
            $name = $this->name($product->product_name);
            $price = $this->money((float) $product->price);
            $stock = $product->quantity;

            if ($stock <= 0) {
                return $this->say("**{$name}** is **out of stock**. Its price is {$price}.", "**Hurot na** ang **{$name}**. Ang presyo niini kay {$price}.", "**Ubos na** ang **{$name}**. Ang presyo nito ay {$price}.");
            }

            $low = $stock <= $product->low_stock_threshold ? $this->say(' That\'s at your low-stock level.', ' Naa na ni sa imong low-stock level.', ' Nasa low-stock level mo na ito.') : '';

            return ($priceFirst
                ? $this->say("**{$name}** is **{$price}**, and you have {$stock} left.", "Ang **{$name}** kay **{$price}**, ug naa pay {$stock} nga nabilin.", "Ang **{$name}** ay **{$price}**, at may {$stock} pang natitira.")
                : $this->say("You have **{$stock}** of **{$name}** left, at {$price} each.", "Naa pay **{$stock}** nga **{$name}**, tag {$price} ang usa.", "May **{$stock}** ka pang **{$name}**, tig {$price} ang isa.")).$low;
        }

        $units = (int) $products->sum('quantity');

        return $this->say(
            "I found **{$products->count()} matching products** with {$units} pieces in stock:",
            "Nakakita ko og **{$products->count()} ka produkto** nga naay {$units} ka buok nga stock:",
            "May nakita akong **{$products->count()} produkto** na may {$units} piraso sa stock:",
        )."\n".$this->productLines($products->take(8)).$this->more($products->count() - 8);
    }

    /**
     * @param  Collection<int, Product>  $products
     * @param  array{start: CarbonImmutable, end: CarbonImmutable, running: bool}  $window
     * @param  array{units: int, amount: float}  $sold
     */
    public function productSales(Collection $products, ?string $name, string $period, array $window, array $sold): string
    {
        $label = $products->count() === 1 ? $this->name($products->first()->product_name)
            : ($name !== null ? "\"{$name}\" ({$products->count()} ".$this->say('products', 'ka produkto', 'produkto').')' : $products->count().' '.$this->say('products', 'ka produkto', 'produkto'));
        $when = $this->when($period, $window);

        return $sold['units'] === 0
            ? $this->say("No **{$label}** sold {$when}.", "Walay nahalin nga **{$label}** {$when}.", "Walang nabentang **{$label}** {$when}.")
            : $this->say(
                "You sold **{$sold['units']}** of **{$label}** {$when}, for **{$this->money($sold['amount'])}**.",
                "Nakahalin ka og **{$sold['units']}** nga **{$label}** {$when}, nga mokabat og **{$this->money($sold['amount'])}**.",
                "Nakabenta ka ng **{$sold['units']}** na **{$label}** {$when}, sa halagang **{$this->money($sold['amount'])}**.",
            );
    }

    /**
     * @param  array{count: int, total: float, average: float}  $today
     * @param  array{start: CarbonImmutable, end: CarbonImmutable, running: bool}  $monthWindow
     * @param  array{count: int, total: float, average: float}  $month
     * @param  array{start: CarbonImmutable, end: CarbonImmutable, running: bool}  $previousWindow
     * @param  array{count: int, total: float, average: float}  $previous
     * @param  array{count: int, balance: float}  $unpaid
     * @param  list<array{name: string, quantity: int, sold: int}>  $low
     */
    public function overview(array $today, array $monthWindow, array $month, array $previousWindow, array $previous, array $unpaid, array $low): string
    {
        $out = count(array_filter($low, fn (array $product): bool => $product['quantity'] <= 0));
        $lines = [
            '**'.$this->say('Today', 'Karong adlawa', 'Ngayong araw').'**: '.$this->amountAndCount($today),
            '**'.$this->say('This month', 'Karong bulana', 'Ngayong buwan').'** ('.$this->range($monthWindow).'): '.$this->amountAndCount($month),
            '**'.$this->say('Still unpaid', 'Wala pa mabayri', 'Hindi pa bayad').'**: '.($unpaid['count'] === 0 ? $this->say('nothing', 'wala', 'wala') : $this->money($unpaid['balance']).' '.$this->say('from', 'gikan sa', 'mula sa').' '.$this->countSales($unpaid['count'])),
            '**'.$this->say('Running low', 'Hapit mahurot', 'Paubos').'**: '.($low === [] ? $this->say('nothing', 'wala', 'wala') : count($low).' '.$this->say(count($low) === 1 ? 'product' : 'products', 'ka produkto', 'produkto').($out > 0 ? " ({$out} ".$this->say('out of stock', 'hurot na', 'ubos na').')' : '')),
        ];
        $message = $this->say("Here's how the store is doing:", 'Mao ni ang kahimtang sa tindahan:', 'Ito ang lagay ng store:')."\n- ".implode("\n- ", $lines);

        return $previous['total'] > 0.0 && $month['total'] > 0.0
            ? $message."\n\n".$this->changeSentence($month['total'], $previous['total'], $this->range($previousWindow), $this->say('This month', 'Karong bulana', 'Ngayong buwan'))
            : $message;
    }

    /**
     * @param  list<array{name: string, quantity: int, sold: int}>  $low
     * @param  array{products: list<array{name: string, quantity: int, price: float}>, count: int, in_stock: int, days: int}  $slow
     * @param  list<array{name: string, units: int}>  $best
     * @param  array{count: int, balance: float}  $unpaid
     */
    public function advice(array $low, array $slow, array $best, array $unpaid): string
    {
        $ideas = [];
        $selling = array_values(array_filter($low, fn (array $product): bool => $product['sold'] > 0));

        if ($selling !== []) {
            $name = $this->name($selling[0]['name']);
            $ideas[] = $this->say("**Restock {$name}.** It sold {$selling[0]['sold']} in the last 30 days and ".($selling[0]['quantity'] <= 0 ? "it's out of stock now." : "you have {$selling[0]['quantity']} left."), "**I-restock ang {$name}.** Nahalin og {$selling[0]['sold']} sa miaging 30 ka adlaw ug ".($selling[0]['quantity'] <= 0 ? 'hurot na karon.' : "{$selling[0]['quantity']} na lang ang nabilin."), "**I-restock ang {$name}.** Nabenta nang {$selling[0]['sold']} nitong huling 30 araw at ".($selling[0]['quantity'] <= 0 ? 'ubos na ngayon.' : "{$selling[0]['quantity']} na lang ang natitira."));
        }

        if ($best !== [] && ($selling === [] || $best[0]['name'] !== $selling[0]['name'])) {
            $name = $this->name($best[0]['name']);
            $ideas[] = $this->say("**Feature {$name}.** It's your best seller lately, so put it first in your next post or live.", "**Ipasiugda ang {$name}.** Mao ni ang pinakakusog mahalin karon, unaha ni sa sunod nimo nga post o live.", "**I-feature ang {$name}.** Ito ang pinakamabenta kamakailan, kaya unahin sa susunod mong post o live.");
        }

        if ($slow['count'] > 0) {
            $name = $this->name($slow['products'][0]['name']);
            $ideas[] = $this->say("**Move slow stock.** {$slow['count']} in-stock ".($slow['count'] === 1 ? 'product has' : 'products have')." had no sales in 30 days. Try bundling {$name} with something popular.", "**Pahalina ang hinay.** {$slow['count']} ka produkto ang wala mahalin sa 30 ka adlaw. Sulayi og bundle ang {$name} uban sa usa ka kusog.", "**Pagalawin ang mabagal.** {$slow['count']} produkto ang walang benta sa 30 araw. Subukang i-bundle ang {$name} sa isang mabenta.");
        }

        if ($unpaid['count'] > 0) {
            $ideas[] = $this->say("**Follow up unpaid sales.** {$this->money($unpaid['balance'])} is still out there across {$this->countSales($unpaid['count'])}.", "**I-follow up ang unpaid.** Naa pay {$this->money($unpaid['balance'])} gikan sa {$this->countSales($unpaid['count'])}.", "**I-follow up ang unpaid.** May {$this->money($unpaid['balance'])} pang hindi bayad mula sa {$this->countSales($unpaid['count'])}.");
        }

        if ($ideas === []) {
            return $this->say('Your records look healthy: nothing is low, unsold or unpaid. A fresh post about your newest arrivals is a good next step.', 'Maayo ang imong records: walay hapit mahurot, wala mahalin o wala mabayri. Maayo nga sunod ang bag-ong post sa imong new arrivals.', 'Maayos ang records mo: walang paubos, hindi nabebenta o hindi bayad. Magandang sunod ang bagong post tungkol sa new arrivals mo.');
        }

        return $this->say('Based on your records, I\'d start here:', 'Base sa imong records, diri ko magsugod:', 'Base sa records mo, dito ako magsisimula:')."\n".implode("\n", array_map(fn (string $idea, int $index): string => ($index + 1).'. '.$idea, $ideas, array_keys($ideas)));
    }

    /**
     * @param  array{start: CarbonImmutable, end: CarbonImmutable, running: bool}  $window
     * @param  array{count: int, total: float, average: float}  $sales
     * @param  array{start: CarbonImmutable, end: CarbonImmutable, running: bool}  $previousWindow
     * @param  array{count: int, total: float, average: float}  $previous
     * @param  list<array{name: string, quantity: int, sold: int}>  $low
     * @param  array{products: list<array{name: string, quantity: int, price: float}>, count: int, in_stock: int, days: int}  $slow
     */
    public function salesReasons(array $window, array $sales, array $previousWindow, array $previous, array $low, array $slow): string
    {
        $observations = [];

        if ($sales['count'] !== $previous['count']) {
            $observations[] = $this->say("You recorded {$this->countSales($sales['count'])}, against {$previous['count']} before.", "Naka-record ka og {$this->countSales($sales['count'])}, kumpara sa {$previous['count']} kaniadto.", "Naka-record ka ng {$this->countSales($sales['count'])}, kumpara sa {$previous['count']} dati.");
        }

        if ($sales['count'] > 0 && $previous['count'] > 0 && $sales['average'] !== $previous['average']) {
            $observations[] = $this->say("The average sale is {$this->money($sales['average'])}, against {$this->money($previous['average'])} before.", "Ang average kada sale kay {$this->money($sales['average'])}, kumpara sa {$this->money($previous['average'])} kaniadto.", "Ang average kada sale ay {$this->money($sales['average'])}, kumpara sa {$this->money($previous['average'])} dati.");
        }

        $missing = array_values(array_filter($low, fn (array $product): bool => $product['sold'] > 0 && $product['quantity'] <= 0));
        if ($missing !== []) {
            $observations[] = $this->say('**'.$this->name($missing[0]['name']).'** was selling but is now out of stock.', 'Kusog unta mahalin ang **'.$this->name($missing[0]['name']).'** pero hurot na.', 'Nabebenta ang **'.$this->name($missing[0]['name']).'** pero ubos na ngayon.');
        }

        if ($slow['count'] > 0) {
            $observations[] = $this->say("{$slow['count']} in-stock ".($slow['count'] === 1 ? 'product has' : 'products have').' had no sales in 30 days.', "{$slow['count']} ka produkto nga naay stock ang wala mahalin sa 30 ka adlaw.", "{$slow['count']} produktong may stock ang walang benta sa 30 araw.");
        }

        $premise = $sales['total'] > $previous['total']
            ? $this->say('Good news, your sales are actually up. ', 'Maayong balita, misaka gyud ang imong sales. ', 'Good news, tumaas pa nga ang sales mo. ') : '';

        return $premise.$this->changeSentence($sales['total'], $previous['total'], $this->range($previousWindow), $this->say('Sales for ', 'Ang sales sa ', 'Ang sales noong ').$this->range($window))
            .($observations === [] ? '' : "\n\n".$this->say('What I can see in your records:', 'Mao ni ang akong makita sa imong records:', 'Ito ang nakikita ko sa records mo:')."\n- ".implode("\n- ", $observations))
            ."\n\n".$this->say("These are clues, not proof. Your records can't show things like foot traffic, posts or the weather.", 'Timailhan ra ni, dili pamatuod. Dili makita sa records ang gidaghanon sa tawo, posts o panahon.', 'Palatandaan lang ito, hindi patunay. Hindi nakikita sa records ang dami ng tao, posts o panahon.');
    }

    public function profit(): string
    {
        return $this->say(
            "I can't work out profit: the system keeps your selling prices, but not what each item cost you. I can show your sales totals instead.",
            'Dili nako makwenta ang ganansya: ang presyo nga pangbaligya ra ang naa sa system, dili ang puhunan sa matag item. Ang total sales ra ang akong mapakita.',
            'Hindi ko makukuwenta ang tubo: selling price lang ang nasa system, hindi ang puhunan ng bawat item. Total sales lang ang maipapakita ko.',
        );
    }

    public function notRecorded(): string
    {
        return $this->say(
            "I can't rank that: colors, sizes, brands and fabrics have no field of their own in your product records. I can rank your products or categories instead.",
            'Dili nako na ma-rank: ang kolor, size, brand ug tela walay kaugalingong field sa product records. Ang mga produkto o category ra ang akong ma-rank.',
            'Hindi ko iyan mai-rank: walang sariling field ang kulay, size, brand at tela sa product records. Mga produkto o category lang ang kaya kong i-rank.',
        );
    }

    public function sourceLabel(string $source): string
    {
        return match ($source) {
            'sales' => 'Recorded sales, including unpaid ones',
            'best_sellers' => 'Fully paid sales',
            'products' => 'Product records',
            'unpaid' => 'Unpaid balances',
            default => 'Sales, product and unpaid records',
        };
    }

    /** @return list<string> */
    public function confirmation(): array
    {
        return [$this->say('Yes, please', 'Oo, palihug', 'Oo, sige'), $this->say('No, thanks', 'Dili lang, salamat', 'Huwag na, salamat')];
    }

    public function declinedOffer(): string
    {
        return $this->say('No problem. I\'m here if you change your mind.', 'Walay problema. Naa ra ko diri kung mausab ang imong huna-huna.', 'Walang problema. Nandito lang ako kung magbago ang isip mo.');
    }

    /**
     * Natural next questions for this answer. Every one of them is answered without a provider call.
     *
     * @return list<string>
     */
    public function suggestions(string $topic, ?string $period): array
    {
        $keys = match ($topic) {
            'sales' => in_array($period, [null, 'this_month'], true) ? ['compare_month', 'best_day', 'best'] : ($period === 'this_week' ? ['compare_week', 'month', 'best'] : ['month', 'best', 'tips']),
            'compare' => ['best_day', 'best', 'tips'],
            'average_sale' => ['compare_month', 'best_day', 'best'],
            'best_day' => ['busy_days', 'compare_month', 'best'],
            'worst_day' => ['busy_days', 'best_day', 'tips'],
            'busy_days' => ['busy_hours', 'best_day', 'best'],
            'busy_hours' => ['busy_days', 'best', 'month'],
            'sold_list' => ['best', 'month', 'low'],
            'forecast' => ['compare_month', 'best_day', 'tips'],
            'new_products' => ['best', 'slow', 'inventory'],
            'price_range' => ['best', 'inventory', 'low'],
            'out_of_stock' => ['low', 'best', 'inventory'],
            'best_sellers' => ['earners', 'slow', 'low'],
            'top_earners' => ['categories', 'best', 'slow'],
            'top_categories' => ['earners', 'slow', 'month'],
            'units_sold' => ['best', 'average', 'month'],
            'price_extremes' => ['best', 'slow', 'inventory'],
            'staff_sales' => ['month', 'best_day', 'best'],
            'slow_movers' => ['move', 'best', 'inventory'],
            'slow_advice' => ['best', 'low', 'month'],
            'low_stock' => ['best', 'slow', 'inventory'],
            'inventory' => ['low', 'slow', 'best'],
            'unpaid' => ['unpaid_items', 'month', 'overview'],
            'unpaid_items' => ['month', 'overview', 'low'],
            'unpaid_choices' => ['unpaid_items', 'unpaid', 'overview'],
            'product', 'product_sales' => ['low', 'best', 'overview'],
            'overview', 'combined' => ['tips', 'low', 'compare_month'],
            'advice' => ['low', 'slow', 'month'],
            'sales_reasons' => ['tips', 'best_day', 'slow'],
            'activity' => ['month', 'low', 'unpaid'],
            'adjustments', 'damaged' => ['inventory', 'low', 'overview'],
            'sales_choices' => ['today', 'week', 'month'],
            'profit' => ['month', 'average', 'best'],
            'not_recorded' => ['best', 'categories', 'slow'],
            default => ['overview', 'low', 'month'],
        };

        return $this->questions($keys);
    }

    /**
     * Questions close to what the Owner asked, for when that question itself got no answer.
     *
     * @param  list<string>  $topics
     * @return list<string>
     */
    public function relatedQuestions(array $topics): array
    {
        $close = [
            'sales' => 'month', 'units_sold' => 'month', 'forecast' => 'month', 'compare' => 'compare_month', 'best_day' => 'best_day', 'worst_day' => 'best_day',
            'busy_days' => 'busy_days', 'busy_hours' => 'busy_hours', 'average_sale' => 'average', 'sales_reasons' => 'tips',
            'best_sellers' => 'best', 'sold_list' => 'best', 'top_earners' => 'earners', 'top_categories' => 'categories', 'slow_movers' => 'slow', 'discount_ideas' => 'move',
            'low_stock' => 'low', 'out_of_stock' => 'low', 'inventory' => 'inventory', 'new_products' => 'newest', 'unpaid' => 'unpaid', 'unpaid_items' => 'unpaid_items',
        ];
        $keys = array_filter(array_map(fn (string $topic): ?string => $close[$topic] ?? null, $topics));

        return $this->questions(array_slice(array_values(array_unique([...$keys, 'overview', 'low', 'month'])), 0, 3));
    }

    public function isSuggestion(string $turn): bool
    {
        return in_array(trim($turn), array_merge(...array_values($this->questionTexts())), true);
    }

    /**
     * @param  list<string>  $keys
     * @return list<string>
     */
    private function questions(array $keys): array
    {
        $ask = $this->questionTexts();

        return array_map(fn (string $key): string => $this->say(...$ask[$key]), $keys);
    }

    /** @return array<string, array{string, string, string}> Each suggested question in English, Cebuano and Taglish. */
    private function questionTexts(): array
    {
        return [
            'overview' => ['How is the store doing?', 'Kumusta ang tindahan?', 'Kumusta ang store natin?'],
            'today' => ['Sales today', 'Pila ang halin karong adlawa?', 'Magkano ang benta ngayong araw?'],
            'week' => ['Sales this week', 'Pila ang halin karong semanaha?', 'Magkano ang benta ngayong linggo?'],
            'month' => ['Sales this month', 'Pila ang halin karong bulana?', 'Magkano ang benta ngayong buwan?'],
            'compare_month' => ['Compare with last month', 'Ikumpara sa miaging bulan', 'Ikumpara sa nakaraang buwan'],
            'compare_week' => ['Compare this week and last week', 'Ikumpara ang halin karong semanaha ug miaging semana', 'Ikumpara ang benta ngayong linggo at nakaraang linggo'],
            'best' => ['What sells best?', 'Unsa ang kusog mahalin?', 'Ano ang pinakamabenta?'],
            'slow' => ["What isn't selling?", 'Unsa ang wala mahalin?', 'Ano ang hindi mabenta?'],
            'low' => ['What should I restock first?', 'Unsa ang hapit na mahurot?', 'Ano ang paubos na?'],
            'unpaid' => ['How much is still unpaid?', 'Pila pa ang wala mabayri?', 'Magkano pa ang hindi bayad?'],
            'unpaid_items' => ['Which items are unpaid?', 'Unsang mga item ang wala pa mabayri?', 'Anong mga item ang hindi pa bayad?'],
            'best_day' => ['What was my best day this month?', 'Unsang adlawa ang pinakadako nga halin karong bulana?', 'Anong araw ang pinakamalakas na benta ngayong buwan?'],
            'busy_days' => ['Which day of the week sells best?', 'Unsang adlaw sa semana ang pinakakusog ang halin?', 'Anong araw ng linggo ang pinakamalakas ang benta?'],
            'busy_hours' => ['What time do people buy the most?', 'Unsang orasa ang pinakakusog ang halin?', 'Anong oras ang pinakamalakas ang benta?'],
            'newest' => ['Show the newest products', 'Unsa ang pinakabag-o nga produkto?', 'Ano ang pinakabagong produkto?'],
            'average' => ["What's my average sale this month?", 'Average sale karong bulana', 'Average sale ngayong buwan'],
            'tips' => ['Any tips to sell more?', 'Unsaon pagpadaghan sa halin?', 'Paano mapataas ang benta?'],
            'move' => ['Any ideas to move slow stock?', 'Naa bay tips para sa slow stock?', 'May tips ba para sa slow stock?'],
            'earners' => ['Which products earn the most?', 'Unsang produkto ang pinakadako og kita?', 'Anong produkto ang pinakamalaki ang kita?'],
            'categories' => ['Which category sells best?', 'Unsang category ang kusog mahalin?', 'Anong category ang mabenta?'],
            'inventory' => ['How much stock do we have?', 'Pila tanan ang stock?', 'Ilan lahat ng stock natin?'],
        ];
    }

    private function changeSentence(float $current, float $previous, string $previousLabel, ?string $subject = null): string
    {
        $difference = round($current - $previous, 2);
        $subject = $subject ?? $this->say("That's", 'Mao ni ang', 'Ito ay');
        $verb = $this->language === 'en' && $subject !== "That's" ? (str_starts_with($subject, 'Sales') ? ' are' : ' is') : '';

        if ($difference === 0.0) {
            return $this->say("{$subject}{$verb} the same as {$previousLabel}.", 'Parehas ra sa '.$previousLabel.'.', 'Pareho lang sa '.$previousLabel.'.');
        }

        $amount = '**'.$this->money(abs($difference)).$this->percent($difference, $previous).'**';
        $before = $this->money($previous);

        return $difference > 0
            ? $this->say("{$subject}{$verb} {$amount} higher than {$previousLabel} ({$before}).", "Mas taas kini og {$amount} kaysa {$previousLabel} ({$before}).", "Mas mataas ito ng {$amount} kaysa {$previousLabel} ({$before}).")
            : $this->say("{$subject}{$verb} {$amount} lower than {$previousLabel} ({$before}).", "Mas ubos kini og {$amount} kaysa {$previousLabel} ({$before}).", "Mas mababa ito ng {$amount} kaysa {$previousLabel} ({$before}).");
    }

    /** @param array{count: int, total: float, average: float} $sales */
    private function amountAndCount(array $sales): string
    {
        return $sales['count'] === 0
            ? $this->say('no sales', 'walay sales', 'walang sales')
            : $this->money($sales['total']).' '.$this->say('from', 'gikan sa', 'mula sa').' '.$this->countSales($sales['count']);
    }

    /** @param array{start: CarbonImmutable, end: CarbonImmutable, running: bool} $window */
    private function when(string $period, array $window): string
    {
        if (str_starts_with($period, 'day:')) {
            $day = $window['start']->format($window['start']->year === $this->now->year ? 'l, F j' : 'l, F j, Y');

            return $this->say('on '.$day, 'niadtong '.$day, 'noong '.$day);
        }

        if (str_starts_with($period, 'month:')) {
            $month = $window['start']->format('F Y');

            return $this->say('in '.$month, 'sa '.$month, 'noong '.$month);
        }

        $name = $this->say(...(self::PERIOD_NAMES[$period] ?? self::PERIOD_NAMES['this_month']));

        return $name.' ('.$this->range($window).')';
    }

    /** @param array{start: CarbonImmutable, end: CarbonImmutable} $window */
    private function range(array $window): string
    {
        $start = $window['start'];
        $end = $window['end']->subDay();
        $year = $end->year === $this->now->year ? '' : ', '.$end->year;

        return match (true) {
            $start->isSameDay($end) => $start->format('M j').$year,
            $start->isSameMonth($end) => $start->format('M j').'–'.$end->format('j').$year,
            default => $start->format('M j').($start->year === $end->year ? '' : ', '.$start->year).' – '.$end->format('M j').$year,
        };
    }

    /** @param array{start: CarbonImmutable, end: CarbonImmutable} $window */
    private function days(array $window): int
    {
        return (int) round($window['start']->diffInDays($window['end']));
    }

    /** The change as " (+12%)", or nothing when the base is too small for a percentage to mean anything. */
    private function percent(float $difference, float $base): string
    {
        $percent = $base > 0 ? $difference / $base * 100 : 0.0;

        if ($percent === 0.0 || abs($percent) > 200) {
            return '';
        }

        return ' ('.($percent > 0 ? '+' : '−').number_format(abs($percent), abs($percent) < 10 ? 1 : 0).'%)';
    }

    private function countSales(int $count): string
    {
        return $this->say($count.' '.($count === 1 ? 'sale' : 'sales'), $count.' ka sale', $count.' na sale');
    }

    private function more(int $count): string
    {
        return $count <= 0 ? '' : "\n".$this->say("…and {$count} more.", "…ug {$count} pa.", "…at {$count} pa.");
    }

    private function money(float $amount): string
    {
        return '₱'.number_format($amount, 2);
    }

    private function name(string $name): string
    {
        return trim(str_replace('*', '', $name));
    }

    private function say(string $english, string $cebuano, string $tagalog): string
    {
        return match ($this->language) {
            'ceb' => $cebuano,
            'tl' => $tagalog,
            default => $english,
        };
    }
}
