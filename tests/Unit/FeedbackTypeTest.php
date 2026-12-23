<?php

namespace Tests\Unit;

use App\Support\FeedbackType;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class FeedbackTypeTest extends TestCase
{
    public static function comments(): array
    {
        return [
            ['Great service, quick responses', 3, 'commendation'],
            ['Thank you DOST!', 2, 'commendation'],
            ['Salamat kaayo sa serbisyo', 5, 'commendation'],
            ['No problem at all, very friendly staff', 5, 'commendation'],
            ['Hassle-free transaction, thank you', 5, 'commendation'],
            ['result delay,hope it will be on time.THANK YOU', 4, 'complaint'],
            ['Good service but slow', 4, 'complaint'],
            ['Ang tagal ng proseso', 4, 'complaint'],
            ['kullang ng man power para sa fuel tanker calibration', 3, 'complaint'],
            ['Staff was not very helpful', 5, 'complaint'],
            ['Improve responsiveness', 2, 'suggestion'],
            ['Need of hauling truck.', 4, 'suggestion'],
            ['For the Month of November', 4, 'comment'],
            ['For the Month of November', 1, 'complaint'],
            ['None', 1, 'comment'],
            ['No suggestions in mind.', 3, 'comment'],
            ['Processing took a long time sometimes.', 3, 'complaint'],
            ['Never was I disappointed with this very efficient unit', 5, 'commendation'],
            ['No other issue except for delayed stipends', 4, 'complaint'],
        ];
    }

    #[DataProvider('comments')]
    public function test_it_guesses_the_kind_of_a_comment(string $text, int $lowest, string $expected): void
    {
        $this->assertSame($expected, FeedbackType::suggest($text, $lowest));
    }
}
