<?php

namespace Tests\Unit;

use App\Models\TrackAnswer;
use App\Services\Answers\AnswerMatcher;
use Tests\TestCase;

class AnswerMatcherTest extends TestCase
{
    private const ARTIST = 1;

    private const TITLE = 2;

    private const OPUS = 7;

    private const GAME = 8;

    public function test_short_names_must_be_typed_exactly(): void
    {
        $answer = $this->answer(1, self::ARTIST, 'SCH');

        $this->assertFalse($this->isAccepted('SCB', $answer));
        $this->assertFalse($this->isAccepted('Nas', $this->answer(2, self::ARTIST, 'Nos')));
        $this->assertFalse($this->isAccepted('Jo', $this->answer(3, self::ARTIST, 'Jul')));
        $this->assertTrue($this->isAccepted('sch', $answer));
    }

    public function test_stylized_names_accept_the_plain_spelling(): void
    {
        $this->assertTrue($this->isAccepted('Pink', $this->answer(1, self::ARTIST, 'P!nk')));
        $this->assertTrue($this->isAccepted('P!nk', $this->answer(2, self::ARTIST, 'P!nk')));
        $this->assertTrue($this->isAccepted('Kesha', $this->answer(3, self::ARTIST, 'Ke$ha')));
        $this->assertTrue($this->isAccepted('Asap Rocky', $this->answer(4, self::ARTIST, 'A$AP Rocky')));
        $this->assertTrue($this->isAccepted('Suicideboys', $this->answer(5, self::ARTIST, '$uicideboy$')));
        $this->assertSame('help', sanitizeString('Help!'));
        $this->assertSame('panic at disco', sanitizeString('Panic! At The Disco'));
    }

    public function test_longer_answers_keep_typo_tolerance(): void
    {
        $this->assertTrue($this->isAccepted('Ninho', $this->answer(1, self::ARTIST, 'Ninhoo')));
        $this->assertTrue($this->isAccepted('Daft Pank', $this->answer(2, self::ARTIST, 'Daft Punk')));
        $this->assertTrue($this->isAccepted('Bohemian Rapsodi', $this->answer(3, self::TITLE, 'Bohemian Rhapsody')));
        $this->assertFalse($this->isAccepted('Bohemian Rapsodiii', $this->answer(4, self::TITLE, 'Bohemian Rhapsody')));
    }

    public function test_swapped_letters_count_as_a_single_typo(): void
    {
        $this->assertTrue($this->isAccepted('Nekfue', $this->answer(1, self::ARTIST, 'Nekfeu')));
        $this->assertTrue($this->isAccepted('Orelsna', $this->answer(2, self::ARTIST, 'Orelsan')));
        $this->assertTrue($this->isAccepted('Booba Ouest Siede', $this->answer(3, self::TITLE, 'Booba Ouest Side')));
        $this->assertFalse($this->isAccepted('Jlu', $this->answer(5, self::ARTIST, 'Jul')));
    }

    public function test_words_accumulate_across_guesses(): void
    {
        $matcher = new AnswerMatcher;
        $answer = $this->answer(1, self::TITLE, 'One More Time');

        $this->assertTrue($matcher->evaluate('time', explode(' ', sanitizeString('one more time')), $answer)['complete']);
        $this->assertTrue($matcher->evaluate('more', explode(' ', sanitizeString('one more')), $answer)['almost']);
    }

    public function test_number_words_are_only_replaced_as_whole_words(): void
    {
        $this->assertSame('daft punk', sanitizeString('Daft Punk'));
        $this->assertSame('final fantasy 8', sanitizeString('Final Fantasy huit'));
        $this->assertSame('planet earth', sanitizeString('Planet Earth'));
    }

    public function test_numbers_in_answers_are_never_approximated(): void
    {
        $this->assertFalse($this->isAccepted('Rocky 3', $this->answer(1, self::TITLE, 'Rocky 2')));
        $this->assertTrue($this->isAccepted('Rocky 2', $this->answer(2, self::TITLE, 'Rocky 2')));
    }

    public function test_opus_number_counts_only_with_another_answer_in_the_same_guess(): void
    {
        $matcher = new AnswerMatcher;
        $game = $this->answer(1, self::GAME, 'Final Fantasy', ['FF']);
        $opus = $this->answer(2, self::OPUS, '8');
        $answers = [$game, $opus];

        $this->assertTrue($matcher->needsContext($opus));
        $this->assertFalse($matcher->guessContainsContext(sanitizeString('8'), $opus, $answers));
        $this->assertFalse($matcher->guessContainsContext(sanitizeString('final fantasy 7'), $opus, $answers));
        $this->assertTrue($matcher->guessContainsContext(sanitizeString('Final Fantasy 8'), $opus, $answers));
        $this->assertTrue($matcher->guessContainsContext(sanitizeString('ff 8'), $opus, $answers));
        $this->assertTrue($matcher->guessContainsContext(sanitizeString('final fantasy huit'), $opus, $answers));
    }

    public function test_titles_artists_and_years_made_of_numbers_stand_alone(): void
    {
        $matcher = new AnswerMatcher;

        $this->assertFalse($matcher->needsContext($this->answer(1, self::TITLE, '22')));
        $this->assertFalse($matcher->needsContext($this->answer(2, self::ARTIST, '3')));
        $this->assertFalse($matcher->needsContext($this->answer(3, self::OPUS, '1985')));
        $this->assertFalse($matcher->needsContext($this->answer(4, self::OPUS, 'Final Fantasy 8')));
    }

    private function isAccepted(string $typed, TrackAnswer $answer): bool
    {
        $sanitized = sanitizeString($typed);

        return (new AnswerMatcher)->evaluate($sanitized, explode(' ', $sanitized), $answer)['complete'];
    }

    /**
     * @param  list<string>  $aliases
     */
    private function answer(int $id, int $typeId, string $value, array $aliases = []): TrackAnswer
    {
        return (new TrackAnswer)->forceFill([
            'id' => $id,
            'answer_type_id' => $typeId,
            'value' => $value,
            'aliases' => $aliases,
        ]);
    }
}
