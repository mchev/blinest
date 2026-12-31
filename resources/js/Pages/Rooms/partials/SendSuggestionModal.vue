<script setup>
import { computed, onBeforeUnmount, ref, watch } from 'vue'
import { useForm } from '@inertiajs/vue3'
import Modal from '@/Components/Modal.vue'
import Card from '@/Components/Card.vue'
import Tip from '@/Components/Tip.vue'
import LoadingButton from '@/Components/LoadingButton.vue'
import TextInput from '@/Components/TextInput.vue'
import TextareaInput from '@/Components/TextareaInput.vue'
import Icon from '@/Components/Icon.vue'
import MySuggestions from '@/Components/Suggestions/MySuggestions.vue'
import debounce from 'lodash/debounce'

const MAX_TRACKS = 10

const props = defineProps({
  show: Boolean,
  room: Object,
})

const emit = defineEmits(['close'])

const term = ref('')
const results = ref([])
const searching = ref(false)
const searchError = ref(null)
const selected = ref([])
const playingId = ref(null)
let audio = null

const form = useForm({
  tracks: [],
  suggestion: '',
})

const canPickTracks = computed(() => Boolean(props.room?.is_public))
const selectedIds = computed(() => selected.value.map((track) => track.provider_id))
const hasSearched = computed(() => term.value.trim().length >= 2)
const isFull = computed(() => selected.value.length >= MAX_TRACKS)

const isSelected = (track) => selectedIds.value.includes(track.provider_id)
const isUnavailable = (track) => track.status === 'in_room' || (isFull.value && !isSelected(track))

let searchSequence = 0

const search = debounce(async () => {
  const value = term.value.trim()
  const sequence = ++searchSequence

  if (value.length < 2) {
    results.value = []
    searching.value = false

    return
  }

  searching.value = true
  searchError.value = null

  try {
    const response = await axios.get(route('rooms.suggestions.search', props.room.id), { params: { term: value } })

    if (sequence === searchSequence) {
      results.value = response.data
    }
  } catch (error) {
    if (sequence === searchSequence) {
      results.value = []
      searchError.value = error.response?.status === 429 ? 'too_many_searches' : (error.response?.data?.message ?? 'search_unavailable')
    }
  } finally {
    if (sequence === searchSequence) {
      searching.value = false
    }
  }
}, 400)

watch(term, search)

const toggleTrack = (track) => {
  if (track.status === 'in_room') {
    return
  }

  if (selectedIds.value.includes(track.provider_id)) {
    selected.value = selected.value.filter((item) => item.provider_id !== track.provider_id)
  } else if (selected.value.length < MAX_TRACKS) {
    selected.value = [...selected.value, track]
  }
}

const togglePreview = (track) => {
  audio?.pause()

  if (playingId.value === track.provider_id || !track.preview_url) {
    playingId.value = null

    return
  }

  audio = new Audio(track.preview_url)
  audio.volume = 0.6
  audio.play()
  audio.onended = () => (playingId.value = null)
  playingId.value = track.provider_id
}

const stopPreview = () => {
  audio?.pause()
  playingId.value = null
}

const submit = () => {
  form
    .transform((data) => ({ ...data, tracks: canPickTracks.value ? selectedIds.value : [] }))
    .post(route('rooms.suggestions', props.room.id), {
      preserveState: true,
      preserveScroll: true,
      onSuccess: () => {
        form.reset()
        selected.value = []
        results.value = []
        term.value = ''
        close()
      },
    })
}

const close = () => {
  stopPreview()
  emit('close')
}

onBeforeUnmount(stopPreview)
</script>
<template>
  <Modal :show="show" @close="close">
    <Card>
      <template #header>
        <div class="flex items-center gap-3">
          <span class="flex h-9 w-9 shrink-0 items-center justify-center rounded-lg bg-brand-primary/15 text-brand-primary" aria-hidden="true">
            <Icon name="music" class="h-5 w-5" />
          </span>
          <div class="min-w-0">
            <h2 class="font-semibold text-white">{{ __('Send a suggestion') }}</h2>
            <p v-if="canPickTracks" class="text-xs text-white/60">{{ __('Suggest up to :max songs for this room', { max: MAX_TRACKS }) }}</p>
          </div>
        </div>
      </template>

      <form id="suggestionForm" class="space-y-5" @submit.prevent="submit">
        <section v-if="canPickTracks" class="space-y-3">
          <TextInput v-model="term" type="search" prepend-icon="search" :loading="searching" :label="__('Search a song to suggest')" :placeholder="__('Artist, title...')" autocomplete="off" enterkeyhint="search" class="w-full" @keydown.enter.prevent />

          <p class="sr-only" role="status">{{ !searching && hasSearched ? (results.length ? __(':count results', { count: results.length }) : __('No result')) : '' }}</p>
          <p v-if="searchError" class="rounded-lg border border-red-400/30 bg-red-500/10 px-3 py-2 text-sm text-red-200">
            {{ searchError === 'too_many_searches' ? __('Too many searches, wait a few seconds and try again.') : searchError === 'search_unavailable' ? __('Search is unavailable for the moment.') : searchError }}
          </p>

          <div class="overflow-hidden rounded-xl border border-white/10 bg-brand-midnight/60">
            <ul v-if="searching && !results.length" class="divide-y divide-white/5" aria-hidden="true">
              <li v-for="index in 4" :key="index" class="flex items-center gap-3 px-3 py-2.5">
                <span class="h-11 w-11 shrink-0 animate-pulse rounded-lg bg-white/10" />
                <span class="flex-1 space-y-2">
                  <span class="block h-3 w-2/3 animate-pulse rounded bg-white/10" />
                  <span class="block h-2.5 w-1/3 animate-pulse rounded bg-white/5" />
                </span>
              </li>
            </ul>

            <ul v-else-if="results.length" class="max-h-80 divide-y divide-white/5 overflow-y-auto overscroll-contain" :class="{ 'opacity-60 transition-opacity': searching }">
              <li v-for="track in results" :key="track.provider_id" class="group flex items-center gap-3 px-3 py-2 transition-colors" :class="isSelected(track) ? 'bg-brand-primary/15' : 'hover:bg-white/5'">
                <button type="button" class="relative h-11 w-11 shrink-0 overflow-hidden rounded-lg bg-white/10 focus-visible:ring-2 focus-visible:ring-brand-accent disabled:cursor-not-allowed" :disabled="!track.preview_url" :aria-pressed="playingId === track.provider_id" :aria-label="`${__('Listen')} : ${track.artist_name} - ${track.track_name}`" @click="togglePreview(track)">
                  <img v-if="track.artwork_url" :src="track.artwork_url" alt="" loading="lazy" class="h-full w-full object-cover" />
                  <span v-if="track.preview_url" class="absolute inset-0 flex items-center justify-center text-white transition-colors" :class="playingId === track.provider_id ? 'bg-black/60' : 'bg-black/30 group-hover:bg-black/50'">
                    <span v-if="playingId === track.provider_id" class="equalizer flex h-4 items-end gap-0.5" aria-hidden="true"><span /><span /><span /></span>
                    <Icon v-else name="play" class="h-4 w-4" />
                  </span>
                </button>

                <button type="button" class="-my-1 flex min-h-11 min-w-0 flex-1 items-center gap-3 rounded-lg py-1 pr-1 text-left focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-brand-accent disabled:cursor-not-allowed" :disabled="isUnavailable(track)" :aria-pressed="isSelected(track)" @click="toggleTrack(track)">
                  <span class="min-w-0 flex-1" :class="{ 'opacity-50': isUnavailable(track) }">
                    <span class="block truncate text-sm font-medium text-white">{{ track.track_name }}</span>
                    <span class="block truncate text-xs text-white/60">{{ track.artist_name }}</span>
                  </span>
                  <span v-if="track.status === 'in_room'" class="retro-badge shrink-0 border-emerald-400/30 text-emerald-300">{{ __('Already in the playlist') }}</span>
                  <span v-else-if="track.status === 'suggested' && !isSelected(track)" class="retro-badge shrink-0 border-amber-400/30 text-amber-200">{{ __('Already suggested') }}</span>
                  <span v-if="track.status !== 'in_room'" class="flex h-7 w-7 shrink-0 items-center justify-center rounded-full border transition-colors" :class="isSelected(track) ? 'border-brand-primary bg-brand-primary text-white' : 'border-white/20 text-white/60 group-hover:border-white/40 group-hover:text-white'" aria-hidden="true">
                    <svg v-if="isSelected(track)" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3" class="h-3.5 w-3.5"><path stroke-linecap="round" stroke-linejoin="round" d="M4.5 12.75l6 6 9-13.5" /></svg>
                    <Icon v-else name="plus" class="h-3.5 w-3.5" />
                  </span>
                </button>
              </li>
            </ul>

            <p v-else-if="hasSearched && !searchError" class="px-4 py-8 text-center text-sm text-white/60">{{ __('No result') }}</p>
            <p v-else-if="!hasSearched" class="px-4 py-8 text-center text-sm text-white/60">{{ __('Type an artist or a title to start searching') }}</p>
          </div>

          <div v-if="selected.length" class="space-y-2">
            <p class="flex items-center justify-between text-xs font-semibold uppercase tracking-wide text-white/60">
              <span>{{ __('Your selection') }}</span>
              <span :class="{ 'text-amber-200': isFull }">{{ selected.length }} / {{ MAX_TRACKS }}</span>
            </p>
            <ul class="flex flex-wrap gap-2">
              <li v-for="track in selected" :key="track.provider_id" class="flex max-w-full items-center gap-2 rounded-full border border-brand-primary/40 bg-brand-primary/15 py-1 pl-1 pr-1 text-xs text-white">
                <img v-if="track.artwork_url" :src="track.artwork_url" alt="" class="h-6 w-6 shrink-0 rounded-full object-cover" />
                <span class="truncate">{{ track.artist_name }} – {{ track.track_name }}</span>
                <button type="button" class="flex min-h-6 min-w-6 shrink-0 items-center justify-center rounded-full text-white/70 hover:bg-white/10 hover:text-white focus-visible:ring-2 focus-visible:ring-brand-accent" :aria-label="`${__('Remove')} : ${track.artist_name} - ${track.track_name}`" @click="toggleTrack(track)">
                  <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" class="h-3 w-3" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12" /></svg>
                </button>
              </li>
            </ul>
          </div>
          <p v-if="form.errors.tracks" class="text-sm text-red-300">{{ form.errors.tracks }}</p>
        </section>

        <textarea-input v-model="form.suggestion" :error="form.errors.suggestion" class="w-full" rows="3" :label="canPickTracks ? __('Message for the moderators (optional)') : __('What would you like to suggest?')" :required="!canPickTracks" />

        <p v-if="canPickTracks" class="flex items-start gap-2 text-xs text-white/60">
          <Icon name="hint" class="mt-0.5 h-4 w-4 shrink-0 text-brand-secondary" />
          <span>{{ __('Suggestion criteria') }}</span>
        </p>
        <Tip v-else>{{ __('No need to send suggestions separately. Gather them in a single suggestion, to give better readability for moderators') }}</Tip>

        <MySuggestions v-if="canPickTracks" />
      </form>

      <template #footer>
        <div class="flex items-center justify-end gap-2">
          <button type="button" class="btn-secondary" @click="close">{{ __('Cancel') }}</button>
          <loading-button :loading="form.processing" :disabled="canPickTracks && !selected.length && !form.suggestion.trim()" class="btn-primary" form="suggestionForm" type="submit">
            {{ canPickTracks && selected.length ? __('Send (:count)', { count: selected.length }) : __('Send') }}
          </loading-button>
        </div>
      </template>
    </Card>
  </Modal>
</template>

<style scoped>
.equalizer span {
  width: 3px;
  height: 100%;
  border-radius: 1px;
  background: currentColor;
  transform-origin: bottom;
  animation: equalizer 0.9s ease-in-out infinite;
}

.equalizer span:nth-child(2) {
  animation-delay: -0.3s;
}

.equalizer span:nth-child(3) {
  animation-delay: -0.6s;
}

@keyframes equalizer {
  0%,
  100% {
    transform: scaleY(0.3);
  }
  50% {
    transform: scaleY(1);
  }
}

@media (prefers-reduced-motion: reduce) {
  .equalizer span {
    animation: none;
    transform: scaleY(0.7);
  }
}
</style>
