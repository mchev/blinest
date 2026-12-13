<script setup>
import { usePage } from '@inertiajs/vue3'
import { ref, watch, onMounted, onUnmounted, computed, TransitionGroup } from 'vue'
import Card from '@/Components/Card.vue'
import Icon from '@/Components/Icon.vue'
import AnswerCardMobile from './AnswerCardMobile.vue'
import AnswerCardDesktop from './AnswerCardDesktop.vue'
import { fetchRoundVotes } from '@/composables/useTrackVote'
import { fetchMyRoundAnswers, trackResult } from '@/composables/useMyRoundAnswers'

const props = defineProps({
  users: Array,
  channel: String,
  /** Synced from Show.vue (join + Echo): used for playlist progress */
  round: {
    type: Object,
    default: null,
  },
  /** Room id for vote URLs (round from join may omit nested room) */
  roomId: {
    type: Number,
    required: true,
  },
  /** Extraits déjà terminés (réponse GET /joined), ordre chronologique — affichage comme après TrackEnded (récent en haut) */
  initialPlayedTracks: {
    type: Array,
    default: () => [],
  },
  compact: {
    type: Boolean,
    default: false,
  },
})

/** Beyond this many tracks, the segmented progress would be unreadable: a plain bar is shown. */
const MAX_PROGRESS_SEGMENTS = 30

const user = usePage().props.auth.user
const tracks = ref([])
/** The player's found answers: { [trackId]: { [answerId]: { time, speedBonus, order } } } */
const foundByTrack = ref({})
/** Tracks that ended while the page was open: they get the entrance animation, not the ones loaded on join. */
const freshTrackIds = ref(new Set())
/** The player's own votes on this round's tracks ({ trackId: 1 | -1 }): TrackEnded is broadcast without them. */
let roundVotes = {}

const applyOwnVote = (track) => {
  const vote = roundVotes[track.id]

  if (vote !== undefined) {
    track.user_voted_up = vote === 1
    track.user_voted_down = vote === -1
  }
}

/**
 * @param {number|string} trackId
 * @param {Array<{ id: number, time?: number|null, speedBonus?: boolean, order?: number }>} answers
 */
const rememberFoundAnswers = (trackId, answers) => {
  const current = foundByTrack.value[trackId] ?? {}
  const merged = { ...current }

  answers.forEach((answer) => {
    // Live data (with the finding order) wins over the reloaded history.
    merged[answer.id] = { ...answer, ...current[answer.id] }
  })

  foundByTrack.value = { ...foundByTrack.value, [trackId]: merged }
}

const loadRoundHistory = async (roundId) => {
  roundVotes = {}

  if (!roundId || !user) {
    return
  }

  const [votes, myAnswers] = await Promise.all([fetchRoundVotes(roundId), fetchMyRoundAnswers(roundId)])

  if (props.round?.id !== roundId) {
    return
  }

  roundVotes = votes
  tracks.value.forEach(applyOwnVote)
  Object.entries(myAnswers).forEach(([trackId, answers]) => rememberFoundAnswers(trackId, answers))
}

watch(() => props.round?.id, loadRoundHistory, { immediate: true })

const trackNumber = (track) => {
  const index = (props.round?.tracks ?? []).findIndex((id) => Number(id) === Number(track.id))

  return index === -1 ? null : index + 1
}

const playedTracksById = computed(() => new Map(tracks.value.map((track) => [Number(track.id), track])))

const progressSegments = computed(() => {
  const roundTrackIds = props.round?.tracks ?? []
  const current = props.round?.current ?? 0

  return roundTrackIds.map((id, index) => {
    const played = playedTracksById.value.get(Number(id))

    if (played) {
      const result = user ? trackResult(played, foundByTrack.value[played.id]) : 'played'

      // No red mark for a missed track: no need to rub it in.
      return { key: index, state: result === 'missed' ? 'played' : result }
    }

    return { key: index, state: index === current - 1 ? 'current' : index < current - 1 ? 'played' : 'upcoming' }
  })
})

const showSegments = computed(() => progressSegments.value.length > 0 && progressSegments.value.length <= MAX_PROGRESS_SEGMENTS)

const progressPercentage = computed(() => {
  if (!props.round?.tracks?.length) {
    return 0
  }

  return Math.round((props.round.current / props.round.tracks.length) * 100)
})

const trackCount = computed(() => `${props.round?.current || 0} / ${props.round?.tracks?.length || 0}`)

/** Found answers over all the answers of the played tracks, for the header score. */
const myFoundSummary = computed(() => {
  let found = 0
  let total = 0

  tracks.value.forEach((track) => {
    total += track.answers?.length ?? 0
    found += (track.answers ?? []).filter((answer) => foundByTrack.value[track.id]?.[answer.id]).length
  })

  return { found, total }
})

watch(
  () => props.initialPlayedTracks,
  (list) => {
    if (!list || list.length === 0 || tracks.value.length !== 0) {
      return
    }

    tracks.value = [...list].reverse()
    tracks.value.forEach(applyOwnVote)
  },
  { deep: true, immediate: true },
)

let playlistChannel = null

const onRoundStarted = () => {
  tracks.value = []
  foundByTrack.value = {}
  freshTrackIds.value = new Set()
}

const onTrackEnded = (e) => {
  if (!e.track) {
    return
  }

  applyOwnVote(e.track)
  freshTrackIds.value = new Set([e.track.id])
  tracks.value.unshift(e.track)
}

const onTrackVoted = (e) => {
  const track = tracks.value.find((x) => x.id === e.track.id)

  if (track) {
    track.upvotes = e.track.upvotes
    track.downvotes = e.track.downvotes
  }
}

const onNewScore = (e) => {
  const score = e.score || e

  if (!user || score.user_id !== user.id || !score.track_id || !Array.isArray(score.answers)) {
    return
  }

  rememberFoundAnswers(
    score.track_id,
    score.answers.map((answer) => ({ id: answer.id, order: answer.order, speedBonus: answer.speedBonus, time: score.time ?? null })),
  )
}

onMounted(() => {
  if (!props.channel) {
    return
  }

  playlistChannel = Echo.join(props.channel)
  playlistChannel.listen('RoundStarted', onRoundStarted).listen('TrackEnded', onTrackEnded).listen('TrackVoted', onTrackVoted).listen('NewScore', onNewScore)
})

onUnmounted(() => {
  if (!playlistChannel) {
    return
  }

  // With their callback: the same channel object is shared with the player and the page listeners.
  playlistChannel.stopListening('RoundStarted', onRoundStarted)
  playlistChannel.stopListening('TrackEnded', onTrackEnded)
  playlistChannel.stopListening('TrackVoted', onTrackVoted)
  playlistChannel.stopListening('NewScore', onNewScore)
  playlistChannel = null
})
</script>
<template>
  <Card :class="compact ? 'room-playlist-card--compact flex h-full min-h-0 flex-col' : ''">
    <template #header>
      <div class="flex w-full flex-col gap-2">
        <div class="flex w-full flex-wrap items-center justify-between gap-2">
          <h3 class="retro-title retro-title--accent flex items-center" :class="compact ? 'text-sm' : 'text-base md:text-xl'" role="heading" aria-level="2">
            <Icon name="music" class="mr-2 h-4 w-4 md:h-5 md:w-5" aria-hidden="true" />
            {{ __('Playlist') }}
          </h3>
          <div v-if="round" class="flex items-center gap-2 text-xs font-medium text-white/60">
            <span v-if="user && myFoundSummary.total > 0" class="room-playlist-score" :title="__('Answers found')">
              <svg viewBox="0 0 20 20" fill="currentColor" class="h-3.5 w-3.5" aria-hidden="true"><path fill-rule="evenodd" d="M16.704 4.153a.75.75 0 01.143 1.052l-8 10.5a.75.75 0 01-1.127.075l-4.5-4.5a.75.75 0 011.06-1.06l3.894 3.893 7.48-9.817a.75.75 0 011.05-.143z" clip-rule="evenodd" /></svg> {{ myFoundSummary.found }}/{{ myFoundSummary.total }}
            </span>
            <span aria-label="Track progress">{{ __('Track') }} {{ trackCount }}</span>
          </div>
        </div>

        <ol v-if="round && showSegments" class="room-playlist-progress" :aria-label="`${__('Track')} ${trackCount}`">
          <li v-for="segment in progressSegments" :key="segment.key" class="room-playlist-progress__step" :class="`room-playlist-progress__step--${segment.state}`" aria-hidden="true"></li>
        </ol>
        <div v-else-if="round" class="h-1.5 w-full bg-brand-midnight" role="progressbar" :aria-valuenow="progressPercentage" aria-valuemin="0" aria-valuemax="100">
          <div class="h-1.5 bg-brand-accent transition-all duration-300" :style="`width: ${progressPercentage}%`"></div>
        </div>
      </div>
    </template>

    <div class="overflow-y-auto pr-2" :class="compact ? 'room-playlist-scroll--compact min-h-0 flex-1' : 'h-64 md:h-80 2xl:h-96'" style="scrollbar-width: thin; scrollbar-color: rgb(0 173 181 / 0.5) rgb(26 26 46 / 0.5)" role="list" aria-label="Played tracks">
      <component :is="compact ? 'ul' : TransitionGroup" :name="compact ? undefined : 'flip-list'" tag="ul" :class="compact ? 'space-y-1.5' : 'space-y-3'">
        <template v-for="(track, index) in tracks" :key="track.id">
          <AnswerCardMobile :track="track" :show-level="Boolean(round?.has_player_levels)" :found="foundByTrack[track.id] ?? {}" :number="trackNumber(track)" :show-result="Boolean(user)" :user="user" :room-id="roomId" :is-latest="index === 0" :is-fresh="freshTrackIds.has(track.id)" class="md:hidden" />
          <AnswerCardDesktop :track="track" :show-level="Boolean(round?.has_player_levels)" :found="foundByTrack[track.id] ?? {}" :number="trackNumber(track)" :show-result="Boolean(user)" :user="user" :room-id="roomId" :is-latest="index === 0" :is-fresh="freshTrackIds.has(track.id)" class="hidden md:flex" />
        </template>

        <li v-if="tracks.length === 0" class="room-playlist-empty" role="listitem">
          <div class="room-playlist-empty__disc" aria-hidden="true"></div>
          <p>{{ __('No tracks played yet') }}</p>
        </li>
      </component>
    </div>
  </Card>
</template>
