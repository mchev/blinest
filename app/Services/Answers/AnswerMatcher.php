<?php

namespace App\Services\Answers;

use App\Models\TrackAnswer;

/**
 * Decides whether what a player typed matches a track answer.
 *
 * Words typed in earlier guesses of the same track accumulate, so multi-word answers can be found piece by piece.
 */
class AnswerMatcher
{
    /** Answer types whose bare numbers stand on their own ("22" by Taylor Swift). */
    private const STANDALONE_NUMBER_TYPES = [1, 2];

    /** Typos tolerated on the whole answer, by answer length: short names like "SCH" or "Nas" must be exact. */
    private const TYPO_TOLERANCE_BY_LENGTH = [4 => 0, 8 => 1];

    private const TYPO_TOLERANCE_LONG = 2;

    /** Words shorter than this must be typed exactly; longer ones tolerate one typo. */
    private const EXACT_WORD_MAX_LENGTH = 4;

    /**
     * An opus number such as "8" for "Final Fantasy 8": guessing numbers one by one would be too easy,
     * so it only counts when typed together with another answer of the track.
     */
    public function needsContext(TrackAnswer $answer): bool
    {
        $value = sanitizeString(trim((string) $answer->value));

        return preg_match('/^\d{1,2}$/', $value) === 1
            && ! in_array((int) $answer->answer_type_id, self::STANDALONE_NUMBER_TYPES, true);
    }

    /**
     * @param  list<string>  $userWords  words of this guess and of the earlier ones
     * @return array{complete: bool, almost: bool}
     */
    public function evaluate(string $sanitized, array $userWords, TrackAnswer $answer): array
    {
        $userWords = array_map('strval', $userWords);
        $almost = false;

        foreach ($this->candidateLines($answer) as $line) {
            $match = $this->evaluateLine($sanitized, $userWords, $line);

            if ($match['complete']) {
                return ['complete' => true, 'almost' => false];
            }

            $almost = $almost || $match['almost'];
        }

        return ['complete' => false, 'almost' => $almost];
    }

    /**
     * @param  iterable<TrackAnswer>  $otherAnswers
     */
    public function guessContainsContext(string $sanitized, TrackAnswer $answer, iterable $otherAnswers): bool
    {
        $guessWords = $this->words($sanitized);
        $number = sanitizeString(trim((string) $answer->value));

        if (! in_array($number, $guessWords, true)) {
            return false;
        }

        foreach ($otherAnswers as $other) {
            if ($other->id === $answer->id || $this->needsContext($other)) {
                continue;
            }

            if ($this->evaluate($sanitized, $guessWords, $other)['complete']) {
                return true;
            }
        }

        return false;
    }

    /**
     * @return list<string>
     */
    public function words(string $sanitized): array
    {
        return array_values(array_filter(explode(' ', $sanitized), fn (string $word) => trim($word) !== ''));
    }

    /**
     * @return list<string>
     */
    private function candidateLines(TrackAnswer $answer): array
    {
        $lines = [trim((string) $answer->value)];

        foreach (is_array($answer->aliases) ? $answer->aliases : [] as $alias) {
            if (is_string($alias) && trim($alias) !== '') {
                $lines[] = trim($alias);
            }
        }

        $unique = [];

        foreach ($lines as $line) {
            $unique[mb_strtolower($line)] ??= $line;
        }

        return array_values($unique);
    }

    /**
     * @param  list<string>  $userWords
     * @return array{complete: bool, almost: bool}
     */
    private function evaluateLine(string $sanitized, array $userWords, string $rawLine): array
    {
        $value = sanitizeString($rawLine);

        // Value only inside parentheses (stripped by sanitizeString), e.g. 0 pt "(Featuring)" hints: anything counts.
        if ($value === '' && $rawLine !== '') {
            return ['complete' => $sanitized !== '' || $userWords !== [], 'almost' => false];
        }

        $answerWords = array_values(array_unique($this->words($value)));

        if ($answerWords === []) {
            return ['complete' => false, 'almost' => false];
        }

        if ($sanitized === $value || $this->isCloseEnough($sanitized, $value, $answerWords, $userWords)) {
            return ['complete' => true, 'almost' => false];
        }

        $goodWords = array_filter($answerWords, fn (string $word) => $this->wordWasTyped($word, $userWords));
        $complete = count($goodWords) === count($answerWords);

        return [
            'complete' => $complete,
            'almost' => ! $complete && count($goodWords) >= count($answerWords) / 2,
        ];
    }

    /**
     * Whole-guess typo tolerance; numbers in the answer must still be typed exactly ("Rocky 2" is not "Rocky 3").
     *
     * @param  list<string>  $answerWords
     * @param  list<string>  $userWords
     */
    private function isCloseEnough(string $sanitized, string $value, array $answerWords, array $userWords): bool
    {
        $tolerance = $this->typoTolerance($value);

        if ($tolerance === 0 || $this->typoCount($sanitized, $value, $tolerance) > $tolerance) {
            return false;
        }

        foreach ($answerWords as $word) {
            if (is_numeric($word) && ! in_array($word, $userWords, true)) {
                return false;
            }
        }

        return true;
    }

    private function typoTolerance(string $value): int
    {
        $length = mb_strlen(str_replace(' ', '', $value));

        foreach (self::TYPO_TOLERANCE_BY_LENGTH as $maxLength => $tolerance) {
            if ($length <= $maxLength) {
                return $tolerance;
            }
        }

        return self::TYPO_TOLERANCE_LONG;
    }

    /**
     * @param  list<string>  $userWords
     */
    private function wordWasTyped(string $word, array $userWords): bool
    {
        foreach ($userWords as $userWord) {
            $userWord = (string) $userWord;

            if (is_numeric($word) || is_numeric($userWord) || strlen($userWord) <= self::EXACT_WORD_MAX_LENGTH) {
                if ($userWord === $word) {
                    return true;
                }

                continue;
            }

            if ($this->typoCount($userWord, $word, 1) <= 1) {
                return true;
            }
        }

        return false;
    }

    /**
     * Levenshtein distance where swapping two neighbouring letters ("nekfue" for "nekfeu") is one typo, not two.
     * Stops early once the distance exceeds $max.
     */
    private function typoCount(string $typed, string $expected, int $max): int
    {
        $typedLength = strlen($typed);
        $expectedLength = strlen($expected);

        if (abs($typedLength - $expectedLength) > $max) {
            return $max + 1;
        }

        $previousRow = null;
        $row = range(0, $expectedLength);

        for ($i = 1; $i <= $typedLength; $i++) {
            $currentRow = [$i];
            $rowMinimum = $i;

            for ($j = 1; $j <= $expectedLength; $j++) {
                $cost = $typed[$i - 1] === $expected[$j - 1] ? 0 : 1;
                $distance = min($row[$j] + 1, $currentRow[$j - 1] + 1, $row[$j - 1] + $cost);

                if ($i > 1 && $j > 1 && $typed[$i - 1] === $expected[$j - 2] && $typed[$i - 2] === $expected[$j - 1]) {
                    $distance = min($distance, $previousRow[$j - 2] + 1);
                }

                $currentRow[$j] = $distance;
                $rowMinimum = min($rowMinimum, $distance);
            }

            if ($rowMinimum > $max) {
                return $max + 1;
            }

            $previousRow = $row;
            $row = $currentRow;
        }

        return $row[$expectedLength];
    }
}
