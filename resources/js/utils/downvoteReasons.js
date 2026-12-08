/**
 * Downvote reasons, in menu order. Must match App\Enums\TrackDownvoteReason.
 * Labels are translation keys.
 */
export const DOWNVOTE_REASONS = [
  { value: 'sound_quality', label: 'Poor sound quality' },
  { value: 'passage_choice', label: 'Bad passage choice' },
  { value: 'wrong_answers', label: 'Error in the answers' },
  { value: 'missing_answer', label: 'Missing answer' },
  { value: 'off_topic', label: 'Off-topic / wrong category' },
  { value: 'difficulty', label: 'Too difficult' },
  { value: 'personal_taste', label: 'Not my taste' },
  { value: 'controversial_artist', label: 'Controversial artist' },
  { value: 'other', label: 'Other reason', requiresComment: true },
]

export const DOWNVOTE_COMMENT_MAX_LENGTH = 280

export const downvoteReasonLabel = (reason) => DOWNVOTE_REASONS.find((entry) => entry.value === reason)?.label ?? reason
