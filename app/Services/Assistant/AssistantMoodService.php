<?php

namespace App\Services\Assistant;

/**
 * Chooses the face the Maanyag avatar shows beside a reply, so it reacts to the
 * tone of the conversation and not only to whether the request succeeded.
 */
class AssistantMoodService
{
    /**
     * Distress words in English and Cebuano that call for a caring face.
     */
    private const DISTRESS_PATTERN = '/\b(sad|sadness|unhappy|upset|depressed|lonely|tired|exhausted|stressed|stress|stressful|anxious|anxiety|worried|overwhelmed|frustrated|hurt|heartbroken|crying|cry|cried|sick|grieving|burn(?:ed|t)? out|bad day|rough day|hard day|not (?:okay|ok|happy|good|fine)|guol|naguol|kaguol|sulub-on|masulub-on|subo|nasubo|kasubo|kapoy|gikapoy|nakapoy|nasakitan|hilak|nihilak|naghilak|lisod)\b/u';

    /**
     * Phrases that show the reply itself is comforting the Owner.
     */
    private const EMPATHY_PATTERN = '/(sorry to hear|sorry you(?:\'|’)re|sorry that you|here for you|that sounds (?:hard|tough|difficult|stressful)|take care of yourself|pasensya kaayo|naa ra ko diri)/u';

    /**
     * @param  array{status: string, message?: string}  $result
     * @return 'happy'|'thinking'|'concerned'|'caring'
     */
    public function moodFor(string $question, array $result): string
    {
        if (in_array($result['status'], ['declined', 'refused', 'disabled', 'invalid', 'unavailable'], true)) {
            return 'concerned';
        }

        if ($this->soundsDistressed($question) || $this->isComforting($result['message'] ?? '')) {
            return 'caring';
        }

        return $result['status'] === 'clarification' ? 'thinking' : 'happy';
    }

    public function soundsDistressed(string $text): bool
    {
        return preg_match(self::DISTRESS_PATTERN, mb_strtolower($text)) === 1;
    }

    public function isComforting(string $reply): bool
    {
        return preg_match(self::EMPATHY_PATTERN, mb_strtolower($reply)) === 1;
    }
}
