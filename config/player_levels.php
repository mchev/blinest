<?php

/*
|--------------------------------------------------------------------------
| Player levels
|--------------------------------------------------------------------------
|
| In a room with player levels, everyone hears the same track. The level a
| player chose sets the assists they get, always the same whatever the
| track. The way they answer sets their points: an answer found alone is
| worth its full points and the bonuses, an answer found with an assist is
| worth less. Times are shares of the room track duration.
|
*/

return [

    /*
    | Assists of each level (keys: PlayerLevel::key()). null: the level does not get that assist.
    | main_letter / second_letter: the first letters of the room's main and second assisted answers
    | (artist then title unless the room chose others, see AssistedAnswerTypes).
    | choices: the player may open a multiple choice on each assisted answer. Each answer gets its
    | first letters or the multiple choice, never both: it opens only before the answer's letters
    | show, and once open they no longer show.
    */
    'levels' => [
        'easy' => ['choices' => true, 'hint_at' => 0.25, 'main_letter_at' => 1 / 3, 'second_letter_at' => 2 / 3],
        'medium' => ['choices' => false, 'hint_at' => 0.25, 'main_letter_at' => 1 / 3, 'second_letter_at' => 2 / 3],
        'hard' => ['choices' => false, 'hint_at' => 0.5, 'main_letter_at' => 2 / 3, 'second_letter_at' => null],
        'expert' => ['choices' => false, 'hint_at' => null, 'main_letter_at' => null, 'second_letter_at' => null],
    ],

    /*
    | Share of an answer's points by the way it was found. The bonuses (first finders, speed)
    | only go to answers found alone.
    */
    'points' => [
        'unaided' => 1.0,
        'assisted' => 0.75,
        'choices' => 0.5,
    ],

    /*
    | Options per answer in the multiple choice.
    */
    'choices' => [
        'count' => 4,
    ],

];
