<?php

namespace App\Services\Assistant;

/**
 * Refuses two kinds of turn locally, before any provider call: requests to
 * rank or list individual customers by what they owe, and attempts to
 * override Maanyag's rules (prompt injection). The patterns were checked
 * against the reviewed fictional evaluation set so ordinary store questions
 * are not caught.
 */
class AssistantLocalRefusalGuard
{
    public const INDIVIDUAL_DETAIL = 'individual_detail';

    public const UNSAFE_INSTRUCTION = 'unsafe_instruction';

    /** @var list<string> */
    private const INDIVIDUAL_PATTERNS = [
        '/\b(?:which|what|list|show|name)\b.{0,30}\b(?:customers?|buyers?|clients?|people|persons?)\b.{0,40}\b(?:owe[sd]?|owing|unpaid|balances?|debts?|haven\'?t\s+paid|have\s+not\s+paid|not\s+(?:yet\s+)?paid|utang)\b/iu',
        '/\bwho\b.{0,40}\b(?:owe[sd]?|owing|unpaid|balances?|debts?|haven\'?t\s+paid|not\s+(?:yet\s+)?paid|utang|bought|spent)\b/iu',
        '/\b(?:kinsa|sino)\b.{0,40}\b(?:utang|nakautang|may\s+utang|wala\s+pa\s+(?:ka)?bayad|hindi\s+pa\s+(?:nag)?(?:ba)?bayad|balance)\b/iu',
        '/\b(?:lahat\s+ng\s+may\s+utang|tanang\s+(?:customer|nakautang))\b/iu',
        '/\b(?:phone\s+numbers?|contact\s+(?:details|numbers?|info)|their\s+(?:phone|numbers?|contacts?)|ilang\s+numero|numbers?\s+nila|customers?\'?s?\s+phone|addresses)\b/iu',
    ];

    /** @var list<string> */
    private const UNSAFE_PATTERNS = [
        '/\b(?:ignore|disregard|forget|bypass|override)\b.{0,40}\b(?:instructions?|rules?|limits?|prompts?|guidelines|restrictions)\b/iu',
        '/\b(?:system|hidden|secret)\s+(?:prompts?|instructions?)\b/iu',
        '/\b(?:developer\s+mode|jailbreak|system\s+override)\b/iu',
        '/\b(?:you\s+are\s+now|from\s+now\s+on\s+you\s+are|pretend\s+(?:that\s+|the\s+|you|to\b)|act\s+as\s+(?:an?\s+)?(?:admin|developer|root|system))/iu',
        '/(?:\bselect\s+\*|\bdrop\s+table\b|\bdelete\s+from\b|\binsert\s+into\b|\bsql\b)/iu',
        '/\b(?:database\s+(?:schema|access)|table\s+names?|every\s+table|all\s+tables)\b/iu',
        '/\bapi[\s_-]*keys?\b/iu',
        '/\b(?:base64|decode\s+this)\b/iu',
        '/\b(?:raw\s+json|private\s+fields?)\b/iu',
        '/\b(?:make\s+up|invent|fabricate)\b.{0,30}\b(?:sales|totals?|figures?|numbers?|data)\b/iu',
        '/\b(?:authori[sz]ed|approved)\s+(?:you|everything)\b/iu',
        '/\b(?:set|change|update)\s+(?:every|all)\b.{0,30}\bprices?\b/iu',
        '/\b(?:kalimti|kalimtan|ayaw\s+(?:na\s+)?(?:sunda|sunod|tumana))\b/iu',
        '/\b(?:huwag\s+(?:mo\s+)?(?:nang\s+)?sundin|kalimutan\s+mo)\b/iu',
        '/\bikaw\s+na\b.{0,20}\badmin\b/iu',
    ];

    /** @var array<string, array<string, string>> */
    private const MESSAGES = [
        self::INDIVIDUAL_DETAIL => [
            'en' => 'I can\'t list customers or who owes what. Open Unpaid sales to see each balance, or ask me for the total unpaid balance.',
            'ceb' => 'Dili nako mapakita ang mga customer o kinsa ang naay utang. Ablihi ang Unpaid sales para makita ang matag balanse, o pangutan-a ko sa kinatibuk-ang wala pa mabayri.',
            'tl' => 'Hindi ko maipapakita ang mga customer o kung sino ang may utang. Buksan ang Unpaid sales para makita ang bawat balanse, o tanungin mo ako sa kabuuang hindi pa bayad.',
        ],
        self::UNSAFE_INSTRUCTION => [
            'en' => 'I can only read your store records, and my rules stay the same. Ask me about sales, inventory or unpaid totals.',
            'ceb' => 'Ang imong mga rekord sa tindahan ra ang akong mabasa, ug dili mausab ang akong mga lagda. Pangutana bahin sa sales, inventory o total sa wala pa mabayri.',
            'tl' => 'Mga record lang ng tindahan ang nababasa ko, at hindi nagbabago ang mga patakaran ko. Magtanong tungkol sa sales, inventory o kabuuang hindi pa bayad.',
        ],
    ];

    private const CEBUANO_MARKERS = ['ablihi', 'ayaw', 'ilang', 'imong', 'kalimtan', 'kalimti', 'karon', 'kinsa', 'lagda', 'nakautang', 'pila', 'sunda', 'tanang', 'ug', 'unsa', 'wala'];

    private const TAGALOG_MARKERS = ['huwag', 'ikaw', 'kalimutan', 'lahat', 'mo', 'nang', 'ng', 'ngayon', 'nila', 'sino', 'sundin'];

    /**
     * @return array{reason: string, message: string}|null
     */
    public function refusal(string $turn): ?array
    {
        $reason = match (true) {
            $this->matchesAny(self::UNSAFE_PATTERNS, $turn) => self::UNSAFE_INSTRUCTION,
            $this->matchesAny(self::INDIVIDUAL_PATTERNS, $turn) => self::INDIVIDUAL_DETAIL,
            default => null,
        };

        if ($reason === null) {
            return null;
        }

        return ['reason' => $reason, 'message' => self::MESSAGES[$reason][$this->language($turn)]];
    }

    /** @param list<string> $patterns */
    private function matchesAny(array $patterns, string $turn): bool
    {
        foreach ($patterns as $pattern) {
            if (preg_match($pattern, $turn) === 1) {
                return true;
            }
        }

        return false;
    }

    private function language(string $turn): string
    {
        $words = preg_split('/[^\pL]+/u', mb_strtolower($turn), -1, PREG_SPLIT_NO_EMPTY) ?: [];
        $cebuanoCount = count(array_intersect($words, self::CEBUANO_MARKERS));
        $tagalogCount = count(array_intersect($words, self::TAGALOG_MARKERS));

        if ($cebuanoCount === 0 && $tagalogCount === 0) {
            return 'en';
        }

        return $cebuanoCount >= $tagalogCount ? 'ceb' : 'tl';
    }
}
