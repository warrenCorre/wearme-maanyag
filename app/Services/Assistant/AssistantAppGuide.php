<?php

namespace App\Services\Assistant;

/**
 * Short "how do I…" answers for this app, with a link to the right page.
 *
 * Maanyag never changes records. When the Owner asks Maanyag to make a change,
 * the same steps are given after saying plainly that Maanyag cannot do it.
 */
class AssistantAppGuide
{
    private const HOW_TO = '/ (?:how|paano|unsaon|giunsa|asa|saan|where|diin)(?: |$)|^ (?:steps|guide|help me|turuan mo ako|tudloi ko)/u';

    private const COMMAND = '/^(?: (?:please|pls|can|could|would|will|you|maanyag|hey|pwede|puwede|bang|ba|nimo|mo|paki|palihug|palihog|kindly|go|ahead|and|i|want|need|to))* (?:add|create|record|change|update|edit|set|mark|delete|remove|archive|restore|cancel|refund|adjust|deactivate|activate|reset|print|export|idugang|dugangi|usba|ilisi|papasa|tangtanga|palitan|baguhin|burahin|idagdag|itala|irekord)(?: |$)/u';

    /** "Generate a receipt" is a request to make one, so it gets the receipt steps. */
    private const RECEIPT_REQUEST = '/^(?: (?:please|pls|can|could|would|will|you|maanyag|hey|pwede|puwede|bang|ba|nimo|mo|paki|palihug|palihog|kindly|i|want|need|to|me|us|a|an|the|my))* (?:generate|make|give|send|get|issue|want|need|himo|himoi|hatagi|gawa|gumawa|bigyan)(?: \pL+){0,3} (?:receipts?|resibo) /u';

    /**
     * Topics in matching order. `all` lists word groups that must every one appear in the turn.
     *
     * @var array<string, array{all: list<string>, steps: string, link: array{label: string, route: string}}>
     */
    private const TOPICS = [
        'refund' => [
            'all' => ['refund|refunds|refunded|exchange|exchanges|isauli|i ?uli|iuli|ibalik ang bayad'],
            'steps' => "1. Open **Sales** and press the **Refund** icon on the paid sale.\n2. Pick the items that came back, a reason, and whether they go back into stock.\n3. Press **Refund**.\n\nThe sale goes down by that amount, and the money itself is returned by you. For an exchange, refund the old item, then record a new sale.",
            'link' => ['label' => 'Open Sales', 'route' => 'sales'],
        ],
        'cancel_unpaid' => [
            'all' => ['cancel|void|undo|kanselahon|i ?kansela|kanselahin', 'sale|sales|unpaid|order|orders|parcel|transaction'],
            'steps' => "1. Open **Unpaid sales** and press **Update** on the sale.\n2. Press **Cancel sale** at the bottom, then pick a reason.\n\nIts items go back into stock. This works only for unpaid sales with no payment yet. For a paid sale, open **Sales** and use **Refund**.",
            'link' => ['label' => 'Open Unpaid sales', 'route' => 'unpaid.index'],
        ],
        'record_payment' => [
            'all' => ['payment|payments|paid|settle|pay|bayad|mibayad|nagbayad|bayaran', 'record|add|apply|mark|update|enter|log|settle|receive|itala|irekord|customer|unpaid|balance'],
            'steps' => "1. Open **Unpaid sales** and press **Update** on the sale.\n2. Type the amount under **Record new payment**, or press **Pay all**.\n3. Press **Save**.\n\nOnce the balance reaches zero, the sale moves to **History**.",
            'link' => ['label' => 'Open Unpaid sales', 'route' => 'unpaid.index'],
        ],
        'record_unpaid' => [
            'all' => ['unpaid|utang|partial|installment|cod|pay later|deliver(?:y|ies)|layaway|hulugan', 'record|add|create|enter|log|make|new|encode|save|itala|irekord'],
            'steps' => "1. Open **Unpaid sales** and press **New unpaid**.\n2. Fill in the customer and the products, and the amount already paid if there is any.\n3. Press **Record sale** to save.\n\nStock goes down right away, and the balance stays on the list until it's paid.",
            'link' => ['label' => 'Record an unpaid sale', 'route' => 'unpaid.create'],
        ],
        'print_receipt' => [
            'all' => ['receipt|receipts|resibo'],
            'steps' => "Right after recording a sale, use **Print** or **Download** beside it.\n\nFor an older sale, open **Sales** and use the print or download icon on its row. Settled unpaid sales are under **Unpaid sales → History**.",
            'link' => ['label' => 'Open receipts', 'route' => 'receipts.index'],
        ],
        'cashier' => [
            'all' => ['cashier|cashiers|staff|employee|kahera|kahero|tindera'],
            'steps' => "1. Open **Cashiers** and press **Add cashier**.\n2. Fill in the name, email, phone, address and a password with at least 10 characters.\n3. Press **Save**.\n\nThe same page lets you edit an account, or deactivate it so that person can no longer log in.",
            'link' => ['label' => 'Open Cashiers', 'route' => 'cashiers.index'],
        ],
        'category' => [
            'all' => ['category|categories|kategorya'],
            'steps' => 'Open **Categories**, type the name and press **Add category**. You can rename a category there, or deactivate one you no longer use.',
            'link' => ['label' => 'Open Categories', 'route' => 'categories.index'],
        ],
        'adjust_stock' => [
            'all' => ['stock|stocks|quantity|inventory|damaged|damage|lost|missing|dungag', 'adjust|adjustment|change|update|edit|fix|correct|add|increase|decrease|reduce|remove|record|log|restock|idugang|dugangi|dagdagan|idagdag|usba|baguhin'],
            'steps' => "1. Open **Products** and press the **Adjust stock** icon on the product.\n2. Choose increase or decrease, then the quantity and the reason (damaged items have their own choice).\n3. Press **Save**.\n\nSales change stock by themselves, so use this only for other changes.",
            'link' => ['label' => 'Open Products', 'route' => 'products.index'],
        ],
        'restore_product' => [
            'all' => ['archive|archived|restore|bring back|delete|remove|tangtang|tangtanga|burahin|tanggalin', 'product|products|item|items|produkto|archive|archived'],
            'steps' => "To hide a product, open **Products** and press the **Move to Archive** icon on its row.\n\nTo bring it back, open **Archive** at the top of Products and press **Restore**. A product can be removed for good only if it has no sales or stock history.",
            'link' => ['label' => 'Open Products', 'route' => 'products.index'],
        ],
        'change_price' => [
            'all' => ['price|prices|presyo|product|products|produkto|photo|picture|description|details', 'change|edit|update|set|fix|correct|replace|usba|ilisi|palitan|baguhin'],
            'steps' => "1. Open **Products** and press the **Edit** icon on the product.\n2. Change the price or other details, then save.\n\nPast sales keep the price they were sold at.",
            'link' => ['label' => 'Open Products', 'route' => 'products.index'],
        ],
        'add_product' => [
            'all' => ['product|products|item|items|produkto|stock|stocks|arrivals?|clothes|paninda', 'add|create|new|enter|encode|upload|idugang|dugang|idagdag|magdagdag'],
            'steps' => "1. Open **Products** and press **Add product**.\n2. Add a photo, the name, category, collection date, price, quantity and low-stock alert.\n3. Press **Save**, or **Add another** to keep the same category and collection date for the next item.",
            'link' => ['label' => 'Add a product', 'route' => 'products.create'],
        ],
        'record_sale' => [
            'all' => ['sale|sales|order|orders|benta|halin|baligya|walk ?in|online|transaction', 'record|add|create|enter|log|make|new|encode|save|itala|irekord|ibutang'],
            'steps' => "1. Open **New sale** and choose **Walk-in sales** or **Online sales**. Online sales also need the platform and the customer's delivery details.\n2. Press **+** beside each product.\n3. Press **Record sale**, then print or download the receipt.\n\nIf the customer hasn't paid in full, use **Unpaid sales → New unpaid** instead.",
            'link' => ['label' => 'Record a sale', 'route' => 'sales.create'],
        ],
        'reports' => [
            'all' => ['report|reports|export|excel|download|pdf', 'sales|sale|inventory|stock|report|reports|export|excel'],
            'steps' => "1. Open **Reports** and choose Daily, Weekly, Monthly or Yearly, and a date.\n2. Use **PDF** or **Excel** above the table to download it. The **Inventory** tab has the stock report.\n\nYou can also ask me, for example: \"Sales PDF for this month\". Say \"make it Word\" after that for a file you can edit.",
            'link' => ['label' => 'Open Reports', 'route' => 'reports.index'],
        ],
        'password' => [
            'all' => ['password|email|profile|account|name', 'change|update|edit|reset|forgot|set|usba|palitan|baguhin|my'],
            'steps' => 'Open **My profile** and press **Edit** to change your name, email or password. If you forget your password, use **Forgot your password?** on the login page.',
            'link' => ['label' => 'Open my profile', 'route' => 'profile.show'],
        ],
    ];

    private const LEADS = [
        'how' => ['en' => "Here's how:", 'ceb' => 'Ingon ani:', 'tl' => 'Ganito lang:'],
        'command' => [
            'en' => "I can only read your records, so I can't do that for you. Here's how to do it:",
            'ceb' => 'Makabasa ra ko sa imong records, mao nga dili nako na mahimo para nimo. Ingon ani ang pagbuhat:',
            'tl' => 'Nababasa ko lang ang records mo, kaya hindi ko iyan magagawa para sa iyo. Ganito gawin:',
        ],
    ];

    /**
     * @param  string  $text  The turn as normalized by the quick-intent parser (lower case, words only).
     * @param  'en'|'ceb'|'tl'  $language
     * @return array{topic: string, command: bool, message: string, link: array{label: string, url: string}}|null
     */
    public function find(string $text, string $language): ?array
    {
        $text = ' '.trim($text).' ';
        $asksHow = preg_match(self::HOW_TO, $text) === 1;
        $command = ! $asksHow && preg_match(self::COMMAND, $text) === 1;

        if (preg_match(self::RECEIPT_REQUEST, $text) === 1) {
            return $this->entry('print_receipt', true, $language);
        }

        // "How much", "how many" and "how are sales" ask for a figure, not for steps.
        if ((! $asksHow && ! $command) || preg_match('/ how (?:much|many|is|are|was|were|s|has|have|did|about|long|come)(?: |$)| hows /u', $text) === 1) {
            return null;
        }

        // Maanyag can make PDF reports herself, so a request for one is not a change to the records.
        if ($command && preg_match('/ (?:pdf|reports?|file) /u', $text) === 1) {
            return null;
        }

        foreach (self::TOPICS as $topic => $entry) {
            foreach ($entry['all'] as $words) {
                if (preg_match('/ (?:'.$words.') /u', $text) !== 1) {
                    continue 2;
                }
            }

            return $this->entry($topic, $command, $language);
        }

        return null;
    }

    /**
     * @param  'en'|'ceb'|'tl'  $language
     * @return array{topic: string, command: bool, message: string, link: array{label: string, url: string}}
     */
    private function entry(string $topic, bool $command, string $language): array
    {
        $entry = self::TOPICS[$topic];

        return [
            'topic' => $topic,
            'command' => $command,
            'message' => self::LEADS[$command ? 'command' : 'how'][$language]."\n\n".$entry['steps'],
            'link' => ['label' => $entry['link']['label'], 'url' => route($entry['link']['route'], absolute: false)],
        ];
    }
}
