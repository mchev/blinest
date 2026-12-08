export function applyTrackVotePayload(track, payload) {
  if (!track || !payload) {
    return
  }

  track.upvotes = payload.upvotes
  track.downvotes = payload.downvotes
  track.user_voted_up = payload.user_voted_up
  track.user_voted_down = payload.user_voted_down
}

let roundVotesRequest = { roundId: null, promise: null }

/**
 * The player's own votes on a round's tracks ({ trackId: 1 | -1 }), fetched once per round
 * even though the playlist panel is mounted twice (desktop and mobile).
 */
export function fetchRoundVotes(roundId) {
  if (roundVotesRequest.roundId !== roundId) {
    roundVotesRequest = {
      roundId,
      promise: axios
        .get(route('rounds.votes', roundId))
        .then(({ data }) => data.votes ?? {})
        .catch(() => {
          roundVotesRequest = { roundId: null, promise: null }

          return {}
        }),
    }
  }

  return roundVotesRequest.promise
}
