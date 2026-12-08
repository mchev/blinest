<script setup>
import { ref, watch } from 'vue'
import { router, usePage } from '@inertiajs/vue3'
import Layout from './Layout.vue'
import Pagination from '@/Components/Pagination.vue'
import debounce from 'lodash/debounce'

const props = defineProps({
  suggestions: { type: Object, required: true },
  counts: { type: Object, default: () => ({}) },
  rooms: { type: Array, default: () => [] },
  filters: { type: Object, default: () => ({}) },
  errors: { type: Object, default: () => ({}) },
})

const page = usePage()

const tabs = [
  { key: 'review', label: 'Track suggestions tab review' },
  { key: 'not_found', label: 'Track suggestions tab not found' },
  { key: 'messages', label: 'Track suggestions tab messages' },
  { key: 'history', label: 'Track suggestions tab history' },
]

const tab = ref(props.filters.tab || 'review')
const roomId = ref(props.filters.room_id ? Number(props.filters.room_id) : '')
const search = ref(props.filters.search || '')
const processingId = ref(null)
const selectedPlaylists = ref({})
const rematchingId = ref(null)
const rematchTerm = ref('')
const rematchResults = ref([])
const rematchError = ref(null)

const reload = () => {
  router.get(route('moderation.suggestions.index'), { tab: tab.value, room_id: roomId.value || undefined, search: search.value || undefined }, { preserveState: true, preserveScroll: true, replace: true })
}

watch([tab, roomId], reload)
watch(search, debounce(reload, 300))

const roomPlaylists = (suggestion) => props.rooms.find((room) => room.id === suggestion.room?.id)?.playlists ?? []

const needsPlaylistChoice = (suggestion) => roomPlaylists(suggestion).length > 1 || !suggestion.playlist_id

const act = (suggestion, action, data = {}) => {
  processingId.value = suggestion.id
  router.post(route(`moderation.suggestions.${action}`, suggestion.id), data, {
    preserveScroll: true,
    onFinish: () => (processingId.value = null),
  })
}

const accept = (suggestion) => {
  const playlistId = selectedPlaylists.value[suggestion.id] ?? suggestion.playlist_id ?? roomPlaylists(suggestion)[0]?.id
  act(suggestion, 'accept', { playlist_id: playlistId })
}

const startRematch = (suggestion) => {
  rematchingId.value = suggestion.id
  rematchTerm.value = suggestion.query || [suggestion.artist_name, suggestion.track_name].filter(Boolean).join(' ')
  rematchResults.value = []
}

const searchRematch = debounce(async () => {
  if (rematchTerm.value.trim().length < 2) {
    rematchResults.value = []

    return
  }

  rematchError.value = null

  try {
    const response = await axios.get(route('moderation.suggestions.search'), { params: { term: rematchTerm.value.trim() } })
    rematchResults.value = response.data
  } catch (error) {
    rematchResults.value = []
    rematchError.value = error.response?.data?.message ?? null
  }
}, 400)

watch(rematchTerm, searchRematch)

const rematch = (suggestion, track) => {
  act(suggestion, 'rematch', { provider_id: track.provider_id })
  rematchingId.value = null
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
  <Layout :title="__('Moderation nav track suggestions')">
    <div class="space-y-6">
      <div v-if="page.props.flash?.success" class="rounded-xl border border-emerald-500/30 bg-emerald-500/10 px-4 py-3 text-sm text-emerald-300">
        {{ page.props.flash.success }}
      </div>
      <div v-for="(message, field) in errors" :key="field" class="rounded-xl border border-red-500/30 bg-red-500/10 px-4 py-3 text-sm text-red-300">
        {{ message }}
      </div>

      <p class="text-sm text-white/55">{{ __('Track suggestions intro') }}</p>

      <div class="flex flex-wrap gap-2">
        <button v-for="item in tabs" :key="item.key" type="button" class="rounded-xl border px-4 py-2 text-sm transition" :class="tab === item.key ? 'border-brand-accent/40 bg-brand-accent/10 font-semibold text-brand-accent' : 'border-white/10 text-white/60 hover:text-white'" @click="tab = item.key">
          {{ __(item.label) }}
          <span v-if="counts[item.key]" class="ml-1 rounded-full bg-white/10 px-2 py-0.5 text-xs">{{ counts[item.key] }}</span>
        </button>
      </div>

      <div class="flex flex-col gap-3 md:flex-row">
        <select v-model="roomId" class="rounded-xl border border-white/10 bg-black/30 px-3 py-2.5 text-sm text-white focus:border-brand-primary/50 focus:outline-none">
          <option value="">{{ __('Track suggestions all rooms') }}</option>
          <option v-for="room in rooms" :key="room.id" :value="room.id">{{ room.name }}</option>
        </select>
        <input v-model="search" type="search" :placeholder="__('Search')" class="flex-1 rounded-xl border border-white/10 bg-black/30 px-4 py-2.5 text-white placeholder-white/35 focus:border-brand-primary/50 focus:outline-none" />
      </div>

      <div v-if="suggestions.data.length === 0" class="rounded-xl border border-dashed border-white/10 px-6 py-12 text-center text-white/55">
        {{ __('Track suggestions empty') }}
      </div>

      <ul v-else class="space-y-3">
        <li v-for="suggestion in suggestions.data" :key="suggestion.id" class="rounded-xl border border-white/10 bg-black/20 p-4">
          <!-- Message -->
          <template v-if="suggestion.kind === 'message'">
            <div class="flex flex-col gap-3 md:flex-row md:items-start md:justify-between">
              <div class="min-w-0 flex-1">
                <p class="mb-2 text-xs text-white/45">{{ suggestion.room?.name }} · {{ suggestion.user?.name ?? '—' }} · {{ suggestion.created_at }}</p>
                <p class="whitespace-pre-line break-words text-sm text-white/85">{{ suggestion.body }}</p>
              </div>
              <div class="flex shrink-0 gap-2">
                <span v-if="tab === 'history'" class="rounded-full border px-2 py-0.5 text-xs" :class="statusClass(suggestion.status)">{{ __('Track suggestion status ' + suggestion.status) }}</span>
                <button v-else type="button" class="rounded-lg border border-white/10 px-3 py-1.5 text-xs text-white/75 hover:text-white" :disabled="processingId === suggestion.id" @click="act(suggestion, 'archive')">{{ __('Track suggestion mark handled') }}</button>
              </div>
            </div>
          </template>

          <!-- Track -->
          <template v-else>
            <div class="flex flex-col gap-4 lg:flex-row lg:items-center">
              <img v-if="suggestion.artwork_url" :src="suggestion.artwork_url" :alt="suggestion.track_name" class="h-16 w-16 shrink-0 rounded-lg border border-white/10 object-cover" />
              <div v-else class="flex h-16 w-16 shrink-0 items-center justify-center rounded-lg border border-dashed border-white/10 text-xl text-white/30">?</div>

              <div class="min-w-0 flex-1 space-y-1">
                <p v-if="suggestion.track_name" class="truncate font-semibold text-white">
                  {{ suggestion.artist_name }} — {{ suggestion.track_name }}
                  <span v-if="suggestion.release_year" class="font-normal text-white/45">({{ suggestion.release_year }})</span>
                </p>
                <p v-if="suggestion.query" class="truncate text-sm text-white/55">{{ __('Track suggestion asked') }} « {{ suggestion.query }} »</p>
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
                  <span v-if="suggestion.reviewer" class="text-white/45">{{ __('Track suggestion reviewed by', { name: suggestion.reviewer.name }) }} · {{ suggestion.reviewed_at }}</span>
                  <span v-else-if="tab === 'history' && suggestion.reviewed_at" class="text-white/45">{{ __('Track suggestion automatic') }} · {{ suggestion.reviewed_at }}</span>
                </div>
              </div>

              <div class="flex shrink-0 flex-wrap items-center gap-2">
                <span v-if="tab === 'history'" class="rounded-full border px-2 py-0.5 text-xs" :class="statusClass(suggestion.status)">{{ __('Track suggestion status ' + suggestion.status) }}</span>
                <template v-else>
                  <select v-if="suggestion.provider_id && needsPlaylistChoice(suggestion)" v-model="selectedPlaylists[suggestion.id]" class="rounded-lg border border-white/10 bg-black/30 px-2 py-1.5 text-xs text-white">
                    <option :value="undefined" disabled>{{ __('Playlist') }}</option>
                    <option v-for="playlist in roomPlaylists(suggestion)" :key="playlist.id" :value="playlist.id">{{ playlist.name }}</option>
                  </select>
                  <button v-if="suggestion.provider_id" type="button" class="rounded-lg border border-emerald-500/30 px-3 py-1.5 text-xs text-emerald-300 hover:bg-emerald-500/10" :disabled="processingId === suggestion.id || (!suggestion.playlist_id && !selectedPlaylists[suggestion.id] && roomPlaylists(suggestion).length !== 1)" @click="accept(suggestion)">{{ __('Track suggestion accept') }}</button>
                  <button type="button" class="rounded-lg border border-white/10 px-3 py-1.5 text-xs text-white/75 hover:text-white" @click="startRematch(suggestion)">{{ suggestion.provider_id ? __('Track suggestion other track') : __('Track suggestion find track') }}</button>
                  <button type="button" class="rounded-lg border border-red-500/30 px-3 py-1.5 text-xs text-red-300 hover:bg-red-500/10" :disabled="processingId === suggestion.id" @click="act(suggestion, 'reject')">{{ __('Track suggestion reject') }}</button>
                </template>
              </div>
            </div>

            <div v-if="rematchingId === suggestion.id" class="mt-4 space-y-2 border-t border-white/10 pt-4">
              <div class="flex gap-2">
                <input v-model="rematchTerm" type="search" :placeholder="__('Artist, title...')" class="flex-1 rounded-lg border border-white/10 bg-black/30 px-3 py-2 text-sm text-white focus:border-brand-primary/50 focus:outline-none" />
                <button type="button" class="rounded-lg border border-white/10 px-3 py-1.5 text-xs text-white/75" @click="rematchingId = null">{{ __('Cancel') }}</button>
              </div>
              <p v-if="rematchError" class="text-xs text-red-300">{{ rematchError }}</p>
              <ul class="max-h-64 space-y-1 overflow-y-auto">
                <li v-for="track in rematchResults" :key="track.provider_id">
                  <button type="button" class="flex w-full items-center gap-3 rounded px-2 py-1.5 text-left text-sm hover:bg-white/5" @click="rematch(suggestion, track)">
                    <img v-if="track.artwork_url" :src="track.artwork_url" :alt="track.track_name" class="h-8 w-8 rounded object-cover" />
                    <span class="flex-1 truncate text-white">{{ track.artist_name }} — {{ track.track_name }}</span>
                    <span class="text-xs text-white/45">{{ popularity(track.popularity) }}</span>
                  </button>
                </li>
              </ul>
            </div>
          </template>
        </li>
      </ul>

      <Pagination v-if="suggestions.links?.length > 3" :links="suggestions.links" />
    </div>
  </Layout>
</template>
