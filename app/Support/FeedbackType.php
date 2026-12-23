<?php

namespace App\Support;

/**
 * The kinds of feedback a client can leave, and a guess at the kind of an old
 * comment for the admin sorting them. The guess is only ever shown: nothing is
 * saved from it until the admin confirms.
 */
class FeedbackType
{
    public const COMMENDATION = 'commendation';
    public const SUGGESTION = 'suggestion';
    public const COMPLAINT = 'complaint';
    public const COMMENT = 'comment';

    public const ALL = [self::COMMENDATION, self::SUGGESTION, self::COMPLAINT, self::COMMENT];

    // Praise or reassurance that happens to contain a complaint's word.
    private const NOT_NEGATIVE = '/\b(?:no|without|zero|walang|wala|way|not a)\s+(?:\w+\s+)?(?:problems?|problema|issues?|delays?|hassles?|complaints?|reklamo)\b|\b(?:hassle|problem|trouble|stress)[\s-]?free\b|\bnot\s+(?:slow|bad|difficult)\b|\bnever\s+(?:\w+\s+){0,2}disappoint\w*/u';

    // "No suggestions" is an answer, not a suggestion.
    private const NO_SUGGESTION = '/\b(?:no|without|walang)\s+(?:\w+\s+)?(?:suggestions?|recommendations?)\b/u';

    private const NEGATIVE = '/\b(?:delay(?:s|ed)?|late|slow(?:er|ly)?|wasted?|hassles?|problems?|problema|issues?|confus(?:ing|ed)|difficult|failed|fails?|rude|bad|poor|worst|worse|terrible|horrible|unprofessional|unresponsive|disappoint(?:ed|ing|ment)|dissatisfied|unsatisfied|unhappy|complaints?|reklamo|lack(?:s|ing)?|no\s+(?:response|reply|update|updates|action)|not\s+(?:\w+\s+)?(?:good|satisfied|happy|clear|helpful|responsive|accommodating|working|friendly)|never\s+(?:repl\w+|respon\w+|answer\w*)|too\s+long|(?:took|takes?|taking)\s+(?:\w+\s+){0,2}long(?:er)?|matagal|tagal|ang\s+tagal|mabagal|bagal|kulang|kullang|kulang-kulang|bastos|masungit|suplad[ao]|pangit|hindi\s+(?:\w+\s+)?(?:maganda|maayos|malinaw|sumasagot|mabait)|dugay|hinay|maldit[ao]|dili\s+(?:maayo|klaro))\b/u';

    private const SUGGESTING = '/\b(?:suggest(?:s|ed|ion|ions)?|recommend(?:ation|ations)?|improve(?:d|ment|ments)?|increase|should|could\s+be|hop(?:e|ing)|wish|sana|unta|needs?|request(?:ing)?|please\s+(?:add|provide|include|ensure|make|give)|add|ensure|provide|more\s+(?:trainings?|seminars?|staff|personnel|equipment)|would\s+like|want\s+to|dapat|kailangan|kinahanglan)\b/u';

    private const POSITIVE = '/\b(?:thank(?:s|you|\s+you|\s+u|ful)?|salamat|good|great|nice|excellent|awesome|amazing|best|love|like|happy|satisfied|satisfying|helpful|helps?|helped|friendly|kind|accomm?odating|approachable|commendable|commend|appreciate[ds]?|impressive|impressed|reliable|efficient|smooth|exceptional|responsive|professional|outstanding|wonderful|perfect|fruitful|informative|congratulations|congrats|kudos|keep\s+(?:it\s+)?up|well\s+done|maganda|maayos|mabait|magaling|mahusay|mabilis|galing|maayo|nindot|buotan)\b/u';

    /**
     * The likely kind of a comment, from its words and the lowest rating (1-5)
     * given with it. Anything negative wins over praise around it ("good
     * service but slow"), so a possible complaint is never hidden.
     */
    public static function suggest($text, ?int $lowestRating = null): string
    {
        if (!FeedbackFilter::isMeaningful($text)) {
            return self::COMMENT;
        }

        $words = str_replace('’', "'", mb_strtolower((string) $text));

        if (preg_match(self::NEGATIVE, preg_replace(self::NOT_NEGATIVE, ' good ', $words))) {
            return self::COMPLAINT;
        }
        if (preg_match(self::SUGGESTING, preg_replace(self::NO_SUGGESTION, ' ', $words))) {
            return self::SUGGESTION;
        }
        if (preg_match(self::POSITIVE, preg_replace(self::NOT_NEGATIVE, ' good ', $words))) {
            return self::COMMENDATION;
        }

        return $lowestRating !== null && $lowestRating < 3 ? self::COMPLAINT : self::COMMENT;
    }
}
