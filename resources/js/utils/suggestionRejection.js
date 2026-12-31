/**
 * Reasons a moderator can give when a suggestion is not added, in menu order.
 * Must match App\Enums\TrackSuggestionRejectionReason.
 */
export const REJECTION_REASONS = [{ value: 'already_present' }, { value: 'not_well_known' }, { value: 'artist_well_represented', needsMatch: true }, { value: 'off_theme' }, { value: 'unsuitable_excerpt', needsMatch: true }, { value: 'unavailable', needsNoMatch: true }, { value: 'other' }]

/** Automatic checks that already point at a reason. */
const REASON_BY_CHECK = {
  era_mismatch: 'off_theme',
  low_popularity: 'not_well_known',
}

/**
 * Reasons that make sense for the suggestion, the most likely one first.
 */
export const rejectionReasonsFor = (suggestion) => {
  const isMatched = Boolean(suggestion.provider_id)
  const check = Object.keys(REASON_BY_CHECK).find((name) => suggestion.checks?.includes(name))
  const likely = isMatched ? REASON_BY_CHECK[check] : 'unavailable'

  return REJECTION_REASONS.filter((reason) => (isMatched ? !reason.needsNoMatch : !reason.needsMatch))
    .map(({ value }) => ({ value, likely: value === likely }))
    .sort((a, b) => Number(b.likely) - Number(a.likely))
}

export const rejectionReasonLabel = (reason) => `Track suggestion rejection reason ${reason ?? 'other'}`

/**
 * Translation key of the message the player reads. Suggestions rejected before reasons existed have none.
 */
export const rejectionMessage = (reason) => `Track suggestion rejection message ${reason ?? 'other'}`

export const suggestionLabel = ({ artist, title, query }) => (title ? `${artist} - ${title}` : query)

export const rejectionMessageParams = ({ artist, title, query, room }) => ({
  track: suggestionLabel({ artist, title, query }),
  artist: artist ?? query,
  room,
})
