<script setup>
import { computed, ref, watch } from 'vue'
import debounce from 'lodash/debounce'
import { rejectionMessage, rejectionMessageParams, rejectionReasonLabel, rejectionReasonsFor } from '@/utils/suggestionRejection'

const props = defineProps({
  suggestion: { type: Object, required: true },
  history: { type: Boolean, default: false },
  processing: { type: Boolean, default: false },
  searchUrl: { type: String, required: true },
  // Playlists to choose from before adding. Null when the target playlist is implied by the page.
  playlists: { type: Array, default: null },
})

const emit = defineEmits(['action'])

const selectedPlaylist = ref(undefined)
const rematching = ref(false)
const rematchTerm = ref('')
const rematchResults = ref([])
const rematchError = ref(null)
const rejecting = ref(false)

const needsPlaylistChoice = () => props.playlists !== null && (props.playlists.length > 1 || !props.suggestion.playlist_id)

const canAccept = () => props.playlists === null || Boolean(props.suggestion.playlist_id || selectedPlaylist.value || props.playlists.length === 1)

const accept = () => {
  const data = props.playlists === null ? {} : { playlist_id: selectedPlaylist.value ?? props.suggestion.playlist_id ?? props.playlists[0]?.id }
  emit('action', 'accept', data)
}

const rejectionReasons = computed(() => rejectionReasonsFor(props.suggestion))

const messageParams = computed(() =>
  rejectionMessageParams({
    artist: props.suggestion.artist_name,
    title: props.suggestion.track_name,
    query: props.suggestion.query,
    room: props.suggestion.room?.name ?? '',
  }),
)

const toggleRejecting = () => {
  rejecting.value = !rejecting.value
  rematching.value = false
}

const reject = (reason) => {
  rejecting.value = false
  emit('action', 'reject', { reason })
}

const startRematch = () => {
  rejecting.value = false
  rematching.value = true
  rematchResults.value = []
  rematchTerm.value = props.suggestion.query || [props.suggestion.artist_name, props.suggestion.track_name].filter(Boolean).join(' ')
}

const searchRematch = debounce(async () => {
  if (rematchTerm.value.trim().length < 2) {
    rematchResults.value = []

    return
  }

  rematchError.value = null

  try {
    const response = await axios.get(props.searchUrl, { params: { term: rematchTerm.value.trim() } })
    rematchResults.value = response.data
  } catch (error) {
    rematchResults.value = []
    rematchError.value = error.response?.data?.message ?? null
  }
}, 400)

watch(rematchTerm, searchRematch)

const rematch = (track) => {
  rematching.value = false
  emit('action', 'rematch', { provider_id: track.provider_id })
}

const popularity = (value) => (value ? `${Math.round(value / 10000)}%` : '—')

const scoreClass = (score) => (score >= 90 ? 'text-emerald-300' : score >= 75 ? 'text-amber-300' : 'text-red-300')

const statusClass = (status) =>
  ({
    accepted: 'border-emerald-500/30 text-emerald-300',
    already_in_playlist: 'border-sky-500/30 text-sky-300',
    rejected: 'border-red-500/30 text-red-300',
  })[status] ?? 'border-white/10 text-white/60'
</script>

<template>
  <li class="rounded-xl border border-white/10 bg-black/20 p-4">
    <!-- Message -->
    <template v-if="suggestion.kind === 'message'">
      <div class="flex flex-col gap-3 md:flex-row md:items-start md:justify-between">
        <div class="min-w-0 flex-1">
          <p class="mb-2 text-xs text-white/45">{{ suggestion.room?.name }} · {{ suggestion.user?.name ?? '—' }} · {{ suggestion.created_at }}</p>
          <p class="whitespace-pre-line break-words text-sm text-white/85">{{ suggestion.body }}</p>
        </div>
        <div class="flex shrink-0 gap-2">
          <span v-if="history" class="rounded-full border px-2 py-0.5 text-xs" :class="statusClass(suggestion.status)">{{ __('Track suggestion status ' + suggestion.status) }}</span>
          <button v-else type="button" class="rounded-lg border border-white/10 px-3 py-1.5 text-xs text-white/75 hover:text-white" :disabled="processing" @click="emit('action', 'archive', {})">{{ __('Track suggestion mark handled') }}</button>
        </div>
      </div>
    </template>

    <!-- Track -->
    <template v-else>
      <div class="flex flex-wrap items-center gap-4">
        <img v-if="suggestion.artwork_url" :src="suggestion.artwork_url" :alt="suggestion.track_name" class="h-16 w-16 shrink-0 rounded-lg border border-white/10 object-cover" loading="lazy" />
        <div v-else class="flex h-16 w-16 shrink-0 items-center justify-center rounded-lg border border-dashed border-white/10 text-xl text-white/30">?</div>

        <div class="min-w-0 flex-1 basis-64 space-y-1">
          <p v-if="suggestion.track_name" class="break-words font-semibold text-white">
            {{ suggestion.artist_name }} — {{ suggestion.track_name }}
            <span v-if="suggestion.release_year" class="font-normal text-white/45">({{ suggestion.release_year }})</span>
          </p>
          <p v-if="suggestion.query" class="break-words text-sm text-white/55">{{ __('Track suggestion asked') }} « {{ suggestion.query }} »</p>
          <p class="text-xs text-white/45">
            {{ suggestion.room?.name }} · {{ suggestion.user?.name ?? '—' }} · {{ suggestion.created_at }}
            <span v-if="suggestion.source === 'legacy'"> · {{ __('Track suggestion legacy') }}</span>
          </p>
          <div class="flex flex-wrap items-center gap-2 text-xs">
            <span class="rounded-full border border-white/10 px-2 py-0.5 text-white/75">{{ __('Track suggestion requests', { count: suggestion.requests_count }) }}</span>
            <span v-if="suggestion.match_score !== null" class="rounded-full border border-white/10 px-2 py-0.5" :class="scoreClass(suggestion.match_score)">{{ __('Track suggestion match', { score: suggestion.match_score }) }}</span>
            <span v-if="suggestion.popularity" class="rounded-full border border-white/10 px-2 py-0.5 text-white/75">{{ __('Track suggestion popularity', { value: popularity(suggestion.popularity) }) }}</span>
            <span v-for="check in suggestion.checks" :key="check" class="rounded-full border border-amber-500/30 px-2 py-0.5 text-amber-300">{{ __('Track suggestion check ' + check) }}</span>
            <a v-if="suggestion.provider_url" :href="suggestion.provider_url" target="_blank" rel="noopener" class="text-brand-secondary hover:underline">{{ __('Listen on Deezer') }} ↗</a>
            <span v-if="history && suggestion.rejection_reason" class="rounded-full border border-white/10 px-2 py-0.5 text-white/75">{{ __(rejectionReasonLabel(suggestion.rejection_reason)) }}</span>
            <span v-if="suggestion.reviewer" class="text-white/45">{{ __('Track suggestion reviewed by', { name: suggestion.reviewer.name }) }} · {{ suggestion.reviewed_at }}</span>
            <span v-else-if="history && suggestion.reviewed_at" class="text-white/45">{{ __('Track suggestion automatic') }} · {{ suggestion.reviewed_at }}</span>
          </div>
        </div>

        <div class="flex flex-wrap items-center gap-2">
          <span v-if="history" class="rounded-full border px-2 py-0.5 text-xs" :class="statusClass(suggestion.status)">{{ __('Track suggestion status ' + suggestion.status) }}</span>
          <span v-else-if="suggestion.status === 'pending'" class="rounded-full border border-sky-500/30 px-2 py-0.5 text-xs text-sky-300">{{ __('Playlist suggestion status pending') }}</span>
          <template v-else>
            <select v-if="suggestion.provider_id && needsPlaylistChoice()" v-model="selectedPlaylist" :aria-label="__('Playlist')" class="rounded-lg border border-white/10 bg-black/30 px-2 py-1.5 text-xs text-white">
              <option :value="undefined" disabled>{{ __('Playlist') }}</option>
              <option v-for="playlist in playlists" :key="playlist.id" :value="playlist.id">{{ playlist.name }}</option>
            </select>
            <button v-if="suggestion.provider_id" type="button" class="rounded-lg border border-emerald-500/30 px-3 py-1.5 text-xs text-emerald-300 hover:bg-emerald-500/10 disabled:opacity-40" :disabled="processing || !canAccept()" @click="accept">{{ __('Track suggestion accept') }}</button>
            <button type="button" class="rounded-lg border border-white/10 px-3 py-1.5 text-xs text-white/75 hover:text-white" :aria-expanded="rematching" @click="startRematch">{{ suggestion.provider_id ? __('Track suggestion other track') : __('Track suggestion find track') }}</button>
            <button type="button" class="rounded-lg border border-red-500/30 px-3 py-1.5 text-xs text-red-300 hover:bg-red-500/10 disabled:opacity-40" :disabled="processing" :aria-expanded="rejecting" @click="toggleRejecting">{{ __('Track suggestion reject') }}</button>
          </template>
        </div>
      </div>

      <div v-if="rejecting" class="mt-4 space-y-3 border-t border-white/10 pt-4">
        <div>
          <p class="text-sm font-semibold text-white">{{ __('Track suggestion rejection title') }}</p>
          <p v-if="suggestion.source !== 'legacy'" class="text-xs text-white/55">{{ __('Track suggestion rejection hint') }}</p>
        </div>
        <ul class="grid gap-2 md:grid-cols-2">
          <li v-for="reason in rejectionReasons" :key="reason.value">
            <button type="button" class="h-full w-full rounded-lg border px-3 py-2 text-left hover:bg-white/5 disabled:opacity-40" :class="reason.likely ? 'border-amber-500/40' : 'border-white/10'" :disabled="processing" @click="reject(reason.value)">
              <span class="flex flex-wrap items-center gap-2 text-sm text-white">
                {{ __(rejectionReasonLabel(reason.value)) }}
                <span v-if="reason.likely" class="rounded-full border border-amber-500/30 px-2 py-0.5 text-xs text-amber-300">{{ __('Track suggestion rejection likely') }}</span>
              </span>
              <span class="mt-0.5 block break-words text-xs text-white/55">{{ __(rejectionMessage(reason.value), messageParams) }}</span>
            </button>
          </li>
        </ul>
        <button type="button" class="rounded-lg border border-white/10 px-3 py-1.5 text-xs text-white/75 hover:text-white" @click="rejecting = false">{{ __('Cancel') }}</button>
      </div>

      <div v-if="rematching" class="mt-4 space-y-2 border-t border-white/10 pt-4">
        <div class="flex gap-2">
          <input v-model="rematchTerm" type="search" :aria-label="__('Artist, title...')" :placeholder="__('Artist, title...')" class="min-w-0 flex-1 rounded-lg border border-white/10 bg-black/30 px-3 py-2 text-sm text-white focus:border-brand-primary/50 focus:outline-none" />
          <button type="button" class="rounded-lg border border-white/10 px-3 py-1.5 text-xs text-white/75" @click="rematching = false">{{ __('Cancel') }}</button>
        </div>
        <p v-if="rematchError" class="text-xs text-red-300" role="alert">{{ rematchError }}</p>
        <ul class="max-h-64 space-y-1 overflow-y-auto">
          <li v-for="track in rematchResults" :key="track.provider_id">
            <button type="button" class="flex w-full items-center gap-3 rounded px-2 py-1.5 text-left text-sm hover:bg-white/5" @click="rematch(track)">
              <img v-if="track.artwork_url" :src="track.artwork_url" alt="" class="h-8 w-8 rounded object-cover" />
              <span class="flex-1 truncate text-white">{{ track.artist_name }} — {{ track.track_name }}</span>
              <span class="text-xs text-white/45">{{ popularity(track.popularity) }}</span>
            </button>
          </li>
        </ul>
      </div>
    </template>
  </li>
</template>
