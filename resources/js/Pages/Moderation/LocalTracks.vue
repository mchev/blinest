<script setup>
import { nextTick, onBeforeUnmount, ref, watch } from 'vue'
import { Link, router, useForm, usePage } from '@inertiajs/vue3'
import Layout from './Layout.vue'
import Pagination from '@/Components/Pagination.vue'
import LoadingButton from '@/Components/LoadingButton.vue'
import debounce from 'lodash/debounce'
import { useTranslate } from '@/composables/useTranslate'

const props = defineProps({
  tracks: {
    type: Object,
    required: true,
  },
  filters: {
    type: Object,
    default: () => ({}),
  },
  errors: {
    type: Object,
    default: () => ({}),
  },
})

const PER_PAGE_OPTIONS = [10, 20, 50]

const page = usePage()
const __ = useTranslate()
const search = ref(props.filters?.search || '')
const perPage = ref(Number(props.filters?.per_page) || 20)
const sortBy = ref(props.filters?.sort_by || 'created_at')
const sortDirection = ref(props.filters?.sort_direction || 'desc')
const isLoading = ref(false)

/** Only the list is reloaded: the layout and the shared props stay as they are. */
const reload = () => {
  router.get(
    route('moderation.tracks.index'),
    {
      search: search.value || undefined,
      per_page: perPage.value,
      sort_by: sortBy.value,
      sort_direction: sortDirection.value,
    },
    {
      only: ['tracks', 'filters'],
      preserveState: true,
      preserveScroll: true,
      replace: true,
      onStart: () => (isLoading.value = true),
      onFinish: () => (isLoading.value = false),
    },
  )
}
const reloadSoon = debounce(reload, 300)

watch(search, reloadSoon)
watch([perPage, sortBy, sortDirection], reload)

const clearSearch = () => {
  search.value = ''
}

const dateFormat = new Intl.DateTimeFormat(undefined, { year: 'numeric', month: 'short', day: 'numeric', hour: '2-digit', minute: '2-digit' })
const formatDate = (value) => (value ? dateFormat.format(new Date(value)) : '—')

// --- Sorting ---

const SORTABLE = {
  track_name: 'Track',
  artist_name: 'Artist',
  playlists_usage_count: 'Moderation playlists usage',
  created_at: 'Added on',
}

const toggleSort = (column) => {
  if (sortBy.value === column) {
    sortDirection.value = sortDirection.value === 'asc' ? 'desc' : 'asc'

    return
  }

  sortBy.value = column
  // Counts and dates read best from the largest / most recent.
  sortDirection.value = column === 'playlists_usage_count' || column === 'created_at' ? 'desc' : 'asc'
}

const ariaSort = (column) => (sortBy.value === column ? (sortDirection.value === 'asc' ? 'ascending' : 'descending') : 'none')

// --- One audio player for the whole list ---

const player = ref(null)
const playingId = ref(null)

const togglePlay = async (track) => {
  const audio = player.value
  if (!audio) {
    return
  }

  if (playingId.value === track.id) {
    audio.pause()

    return
  }

  audio.src = track.audio_url
  playingId.value = track.id

  try {
    await audio.play()
  } catch {
    playingId.value = null
  }
}

/** A "pause" queued by switching to another track arrives once the new one plays: it is not a stop. */
const onPlayerPaused = () => {
  if (player.value?.paused) {
    playingId.value = null
  }
}

const onPlayerFailed = () => {
  playingId.value = null
}

onBeforeUnmount(() => player.value?.pause())

// --- Inline edit ---

const editingTrackId = ref(null)
const editInput = ref(null)
const editForm = useForm({
  track_name: '',
  artist_name: '',
})

const startEditing = async (track) => {
  editingTrackId.value = track.id
  editForm.clearErrors()
  editForm.track_name = track.track_name
  editForm.artist_name = track.artist_name
  await nextTick()
  editInput.value?.[0]?.focus()
}

const cancelEditing = () => {
  editingTrackId.value = null
  editForm.reset()
  editForm.clearErrors()
}

const saveEdit = (track) => {
  editForm.put(route('moderation.tracks.update', track.id), {
    preserveScroll: true,
    only: ['tracks', 'flash', 'errors'],
    onSuccess: () => {
      editingTrackId.value = null
      editForm.reset()
    },
  })
}

// --- Delete ---

const deletingId = ref(null)

const deleteTrack = (track) => {
  if (!confirm(__('Moderation local track delete confirm', { name: track.track_name }))) {
    return
  }

  if (playingId.value === track.id) {
    player.value?.pause()
  }

  router.delete(route('moderation.tracks.destroy', track.id), {
    preserveScroll: true,
    only: ['tracks', 'flash', 'errors'],
    onStart: () => (deletingId.value = track.id),
    onFinish: () => (deletingId.value = null),
  })
}
</script>

<template>
  <Layout :title="__('Moderation local tracks title')">
    <div class="space-y-6">
      <div v-if="page.props.flash?.success" role="status" class="rounded-xl border border-emerald-500/30 bg-emerald-500/10 px-4 py-3 text-sm text-emerald-300">
        {{ page.props.flash.success }}
      </div>

      <div v-if="errors.error" role="alert" class="rounded-xl border border-red-500/30 bg-red-500/10 px-4 py-3 text-sm text-red-300">
        {{ errors.error }}
      </div>

      <div class="flex flex-col gap-3 lg:flex-row lg:items-end lg:justify-between">
        <div class="flex-1">
          <label for="local-track-search" class="mb-2 block text-xs font-semibold uppercase tracking-wide text-white/50">
            {{ __('Moderation search local tracks') }}
          </label>
          <div class="relative">
            <input id="local-track-search" v-model="search" type="search" autocomplete="off" :placeholder="__('Moderation search local tracks placeholder')" class="w-full rounded-xl border border-white/10 bg-black/30 py-2.5 pl-10 pr-10 text-white placeholder-white/35 focus:border-brand-primary/50 focus:outline-none focus:ring-2 focus:ring-brand-primary/20" @keydown.esc="clearSearch" />
            <svg class="pointer-events-none absolute left-3 top-1/2 h-5 w-5 -translate-y-1/2 text-white/35" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true">
              <path fill-rule="evenodd" d="M8 4a4 4 0 100 8 4 4 0 000-8zM2 8a6 6 0 1110.89 3.476l4.817 4.817a1 1 0 01-1.414 1.414l-4.816-4.816A6 6 0 012 8z" clip-rule="evenodd" />
            </svg>
            <svg v-if="isLoading" class="absolute right-3 top-1/2 h-4 w-4 -translate-y-1/2 animate-spin text-white/50" viewBox="0 0 24 24" fill="none" aria-hidden="true">
              <circle cx="12" cy="12" r="10" stroke="currentColor" stroke-width="3" class="opacity-25" />
              <path d="M22 12a10 10 0 0 0-10-10" stroke="currentColor" stroke-width="3" stroke-linecap="round" />
            </svg>
          </div>
        </div>

        <div class="flex items-end gap-3">
          <div>
            <label for="local-track-per-page" class="mb-2 block text-xs font-semibold uppercase tracking-wide text-white/50">
              {{ __('Per page') }}
            </label>
            <select id="local-track-per-page" v-model.number="perPage" class="rounded-xl border border-white/10 bg-black/30 px-3 py-2.5 text-sm text-white focus:border-brand-primary/50 focus:outline-none focus:ring-2 focus:ring-brand-primary/20">
              <option v-for="option in PER_PAGE_OPTIONS" :key="option" :value="option">{{ option }}</option>
            </select>
          </div>
          <p class="pb-2.5 text-sm tabular-nums text-white/45" role="status" aria-live="polite">{{ __('Moderation local tracks count', { count: tracks.total }) }}</p>
        </div>
      </div>

      <div v-if="tracks.data.length === 0" class="rounded-xl border border-dashed border-white/10 px-6 py-12 text-center">
        <h3 class="text-lg font-medium text-white">{{ __('Moderation no local tracks') }}</h3>
        <p v-if="search" class="mt-2 text-sm text-white/45">{{ __('Moderation no local tracks hint') }}</p>
        <button v-if="search" type="button" class="mt-4 rounded-lg border border-white/10 px-3 py-1.5 text-sm text-white/75 transition hover:text-white" @click="clearSearch">
          {{ __('Clear search') }}
        </button>
      </div>

      <div v-else class="overflow-x-auto rounded-xl border border-white/10 transition-opacity" :class="{ 'pointer-events-none opacity-60': isLoading }" :aria-busy="isLoading">
        <table class="min-w-full divide-y divide-white/10 text-sm">
          <thead class="bg-black/30 text-left text-xs uppercase tracking-wide text-white/45">
            <tr>
              <th scope="col" class="px-4 py-3">{{ __('Moderation artwork') }}</th>
              <th v-for="(label, column) in { track_name: SORTABLE.track_name, artist_name: SORTABLE.artist_name }" :key="column" scope="col" class="px-4 py-3" :aria-sort="ariaSort(column)">
                <button type="button" class="inline-flex items-center gap-1 uppercase tracking-wide transition hover:text-white" :class="{ 'text-white': sortBy === column }" @click="toggleSort(column)">
                  {{ __(label) }}
                  <span aria-hidden="true">{{ sortBy === column ? (sortDirection === 'asc' ? '↑' : '↓') : '↕' }}</span>
                </button>
              </th>
              <th scope="col" class="hidden px-4 py-3 md:table-cell">{{ __('Moderation uploader') }}</th>
              <th v-for="(label, column) in { playlists_usage_count: SORTABLE.playlists_usage_count, created_at: SORTABLE.created_at }" :key="column" scope="col" class="px-4 py-3" :class="{ 'hidden lg:table-cell': column === 'created_at' }" :aria-sort="ariaSort(column)">
                <button type="button" class="inline-flex items-center gap-1 uppercase tracking-wide transition hover:text-white" :class="{ 'text-white': sortBy === column }" @click="toggleSort(column)">
                  {{ __(label) }}
                  <span aria-hidden="true">{{ sortBy === column ? (sortDirection === 'asc' ? '↑' : '↓') : '↕' }}</span>
                </button>
              </th>
              <th scope="col" class="px-4 py-3 text-right">{{ __('Actions') }}</th>
            </tr>
          </thead>
          <tbody class="divide-y divide-white/5 bg-black/20">
            <tr v-for="track in tracks.data" :key="track.id" class="transition hover:bg-white/5" :class="{ 'opacity-40': deletingId === track.id }">
              <td class="px-4 py-3">
                <button v-if="track.audio_url" type="button" class="group relative block h-12 w-12 shrink-0 overflow-hidden rounded-lg border border-white/10 bg-white/5" :aria-label="playingId === track.id ? __('Pause') : __('Listen')" :aria-pressed="playingId === track.id" @click="togglePlay(track)">
                  <img v-if="track.artwork_url" :src="track.artwork_url" alt="" width="48" height="48" loading="lazy" decoding="async" class="h-full w-full object-cover" />
                  <span class="absolute inset-0 flex items-center justify-center bg-black/45 text-white transition" :class="playingId === track.id || !track.artwork_url ? 'opacity-100' : 'opacity-0 group-hover:opacity-100 group-focus-visible:opacity-100'">
                    <svg v-if="playingId === track.id" class="h-5 w-5" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true"><path d="M5.75 3a.75.75 0 0 0-.75.75v12.5c0 .414.336.75.75.75h1.5a.75.75 0 0 0 .75-.75V3.75A.75.75 0 0 0 7.25 3h-1.5ZM12.75 3a.75.75 0 0 0-.75.75v12.5c0 .414.336.75.75.75h1.5a.75.75 0 0 0 .75-.75V3.75a.75.75 0 0 0-.75-.75h-1.5Z" /></svg>
                    <svg v-else class="h-5 w-5" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true"><path d="M6.3 2.84A1.5 1.5 0 0 0 4 4.11v11.78a1.5 1.5 0 0 0 2.3 1.27l9.344-5.891a1.5 1.5 0 0 0 0-2.538L6.3 2.841Z" /></svg>
                  </span>
                </button>
                <img v-else-if="track.artwork_url" :src="track.artwork_url" alt="" width="48" height="48" loading="lazy" decoding="async" class="h-12 w-12 rounded-lg border border-white/10 object-cover" />
                <span v-else class="text-xs text-white/45">{{ __('Moderation no artwork') }}</span>
              </td>
              <td class="px-4 py-3">
                <template v-if="editingTrackId === track.id">
                  <input ref="editInput" v-model="editForm.track_name" type="text" :aria-label="__('Track')" class="w-full min-w-[10rem] rounded-lg border border-white/10 bg-black/30 px-2 py-1.5 text-white focus:border-brand-primary/50 focus:outline-none focus:ring-2 focus:ring-brand-primary/20" @keydown.enter.prevent="saveEdit(track)" @keydown.esc="cancelEditing" />
                  <p v-if="editForm.errors.track_name" class="mt-1 text-xs text-red-300">{{ editForm.errors.track_name }}</p>
                </template>
                <template v-else>
                  <span class="font-medium text-white">{{ track.track_name }}</span>
                  <span class="block font-mono text-[11px] text-white/35">#{{ track.id }}</span>
                </template>
              </td>
              <td class="px-4 py-3">
                <template v-if="editingTrackId === track.id">
                  <input v-model="editForm.artist_name" type="text" :aria-label="__('Artist')" class="w-full min-w-[10rem] rounded-lg border border-white/10 bg-black/30 px-2 py-1.5 text-white focus:border-brand-primary/50 focus:outline-none focus:ring-2 focus:ring-brand-primary/20" @keydown.enter.prevent="saveEdit(track)" @keydown.esc="cancelEditing" />
                  <p v-if="editForm.errors.artist_name" class="mt-1 text-xs text-red-300">{{ editForm.errors.artist_name }}</p>
                </template>
                <span v-else class="text-white/85">{{ track.artist_name }}</span>
              </td>
              <td class="hidden px-4 py-3 md:table-cell">
                <Link v-if="track.uploader" :href="track.uploader.profile_url" class="group flex items-center gap-2">
                  <img v-if="track.uploader.photo" :src="track.uploader.photo" alt="" width="32" height="32" loading="lazy" decoding="async" class="h-8 w-8 rounded-full object-cover" />
                  <span class="truncate text-white/75 group-hover:text-brand-secondary">{{ track.uploader.name }}</span>
                </Link>
                <span v-else class="text-white/45">—</span>
              </td>
              <td class="px-4 py-3">
                <span class="rounded-full border px-2 py-0.5 text-xs tabular-nums" :class="track.playlists_usage_count > 0 ? 'border-brand-accent/40 text-brand-accent-light' : 'border-white/10 text-white/50'">
                  {{ track.playlists_usage_count }}
                </span>
              </td>
              <td class="hidden whitespace-nowrap px-4 py-3 text-white/70 lg:table-cell">{{ formatDate(track.created_at) }}</td>
              <td class="px-4 py-3">
                <div class="flex justify-end gap-2">
                  <template v-if="editingTrackId === track.id">
                    <LoadingButton type="button" class="rounded-lg border border-emerald-500/30 px-3 py-1.5 text-xs text-emerald-300 transition hover:bg-emerald-500/10" :loading="editForm.processing" @click="saveEdit(track)">
                      {{ __('Save') }}
                    </LoadingButton>
                    <button type="button" class="rounded-lg border border-white/10 px-3 py-1.5 text-xs text-white/75 transition hover:text-white" @click="cancelEditing">
                      {{ __('Cancel') }}
                    </button>
                  </template>
                  <template v-else>
                    <button type="button" class="rounded-lg border border-white/10 px-3 py-1.5 text-xs text-white/75 transition hover:border-brand-primary/30 hover:text-white" @click="startEditing(track)">
                      {{ __('Edit') }}
                    </button>
                    <button type="button" class="rounded-lg border border-red-500/30 px-3 py-1.5 text-xs text-red-300 transition hover:bg-red-500/10 disabled:opacity-50" :disabled="deletingId !== null" @click="deleteTrack(track)">
                      {{ __('Delete') }}
                    </button>
                  </template>
                </div>
              </td>
            </tr>
          </tbody>
        </table>
      </div>

      <Pagination v-if="tracks.links?.length > 3" :links="tracks.links" />

      <audio ref="player" preload="none" class="hidden" @pause="onPlayerPaused" @error="onPlayerFailed" />
    </div>
  </Layout>
</template>
