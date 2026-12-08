<?php

namespace App\Enums;

enum TrackDownvoteReason: string
{
    case SoundQuality = 'sound_quality';
    case PassageChoice = 'passage_choice';
    case WrongAnswers = 'wrong_answers';
    case MissingAnswer = 'missing_answer';
    case OffTopic = 'off_topic';
    case Difficulty = 'difficulty';
    case PersonalTaste = 'personal_taste';
    case ControversialArtist = 'controversial_artist';
    case Other = 'other';

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }

    /**
     * Problems a moderator can fix on the track, as opposed to taste.
     *
     * @return list<self>
     */
    public static function actionable(): array
    {
        return [self::SoundQuality, self::PassageChoice, ...self::reportedProblems()];
    }

    /**
     * Precise reports: a single one is worth a moderator's look.
     *
     * @return list<self>
     */
    public static function reportedProblems(): array
    {
        return [self::WrongAnswers, self::MissingAnswer, self::OffTopic, self::Other];
    }

    public function requiresComment(): bool
    {
        return $this === self::Other;
    }

    public function label(): string
    {
        return match ($this) {
            self::SoundQuality => __('Poor sound quality'),
            self::PassageChoice => __('Bad passage choice'),
            self::WrongAnswers => __('Error in the answers'),
            self::MissingAnswer => __('Missing answer'),
            self::OffTopic => __('Off-topic / wrong category'),
            self::Difficulty => __('Too difficult'),
            self::PersonalTaste => __('Not my taste'),
            self::ControversialArtist => __('Controversial artist'),
            self::Other => __('Other reason'),
        };
    }
}
