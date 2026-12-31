<script setup>
import { computed, ref, watch } from 'vue'
import { Link, router } from '@inertiajs/vue3'
import axios from 'axios'
import debounce from 'lodash/debounce'
import Card from '@/Components/Card.vue'
import Icon from '@/Components/Icon.vue'
import Tip from '@/Components/Tip.vue'

const props = defineProps({
  room: {
    type: Object,
    required: true,
  },
})

const search = ref('')
const results = ref([])
const status = ref('idle')
const isOpen = ref(false)
const pendingId = ref(null)

const totalTracks = computed(() => (props.room.playlists ?? []).reduce((sum, playlist) => sum + (playlist.tracks_count ?? 0), 0))

/** Only the room comes back after a change: the rest of the page stays as it is. */
const reloadOptions = (playlist) => ({
  only: ['room', 'flash'],
  preserveScroll: true,
  preserveState: true,
  onStart: () => (pendingId.value = playlist.id),
  onFinish: () => (pendingId.value = null),
})

const fetchPlaylists = async () => {
  status.value = 'loading'

  try {
    const { data } = await axios.get(route('rooms.playlists.search', props.room.id), { params: { search: search.value } })
    results.value = data.playlists
    status.value = 'loaded'
  } catch {
    status.value = 'error'
  }
}

const debouncedFetch = debounce(fetchPlaylists, 250)

watch(search, () => {
  isOpen.value = true
  debouncedFetch()
})

const open = () => {
  isOpen.value = true

  if (status.value === 'idle') {
    fetchPlaylists()
  }
}

const attach = (playlist) => {
  router.post(
    route('rooms.playlists.attach', props.room.id),
    { playlist_id: playlist.id },
    {
      ...reloadOptions(playlist),
      onSuccess: () => {
        results.value = results.value.filter((result) => result.id !== playlist.id)
      },
    },
  )
}

const detach = (playlist) => {
  router.delete(route('rooms.playlists.detach', props.room.id), {
    data: { playlist_id: playlist.id },
    ...reloadOptions(playlist),
    onSuccess: () => {
      // It can be attached again: the next search shows it.
      status.value = 'idle'
    },
  })
}
</script>

<template>
  <Card>
    <template #header>
      <div class="flex w-full flex-wrap items-center justify-between gap-2">
        <h2 class="text-xl font-bold">
          {{ __('Playlists') }}
          <span v-if="room.playlists.length" class="ml-1 text-sm font-medium text-white/50">{{ __(':count tracks', { count: totalTracks }) }}</span>
        </h2>
        <Link :href="route('playlists.create')" class="btn-secondary text-sm">{{ __('Create a playlist') }}</Link>
      </div>
    </template>

    <Tip v-if="!room.playlists.length" class="mb-4">
      {{ __('The room must be associated with one or more playlists to work') }}<br />
      {{ __('It is possible to use the official Blinest playlists or to create your own playlists') }}
    </Tip>

    <ul v-if="room.playlists.length" class="mb-5 divide-y divide-white/5 rounded-lg border border-white/10">
      <li v-for="playlist in room.playlists" :key="playlist.id" class="flex items-center gap-3 px-3 py-2.5">
        <div class="min-w-0 flex-1">
          <p class="truncate font-medium text-white">{{ playlist.name }}</p>
          <p class="text-xs text-white/50">
            {{ __(':count tracks', { count: playlist.tracks_count ?? 0 }) }}
            <template v-if="playlist.owner"> · {{ playlist.owner.name }}</template>
            <template v-if="!playlist.is_public"> · {{ __('Private') }}</template>
          </p>
        </div>
        <button type="button" class="rounded-md px-2.5 py-1 text-sm font-medium text-red-400 transition-colors hover:bg-red-500/10 hover:text-red-300 disabled:opacity-50" :disabled="pendingId === playlist.id" @click="detach(playlist)">
          {{ __('Detach') }}
        </button>
      </li>
    </ul>

    <div>
      <label for="room-playlist-search" class="form-label">{{ __('Attach a playlist') }}:</label>
      <div class="relative">
        <Icon name="search" class="pointer-events-none absolute left-3 top-1/2 z-10 h-4 w-4 -translate-y-1/2 text-white/40" />
        <input id="room-playlist-search" v-model="search" type="search" autocomplete="off" class="form-input pl-9" :placeholder="__('Search a playlist by name')" @focus="open" />
      </div>

      <div v-if="isOpen" class="mt-2 max-h-80 overflow-y-auto rounded-lg border border-white/10 bg-brand-midnight/60" :aria-busy="status === 'loading'">
        <div v-if="status === 'loading' && !results.length" class="space-y-2 p-3" aria-hidden="true">
          <div v-for="n in 3" :key="n" class="h-10 animate-pulse rounded bg-white/5"></div>
        </div>
        <p v-else-if="status === 'error'" class="p-3 text-sm text-red-400">
          {{ __('The playlists could not be loaded.') }}
          <button type="button" class="ml-1 font-semibold underline" @click="fetchPlaylists">{{ __('Retry') }}</button>
        </p>
        <p v-else-if="status === 'loaded' && !results.length" class="p-3 text-sm text-white/50">{{ __('No playlist found') }}</p>
        <ul v-else class="divide-y divide-white/5">
          <li v-for="playlist in results" :key="playlist.id" class="flex items-center gap-3 px-3 py-2">
            <div class="min-w-0 flex-1">
              <p class="truncate text-sm font-medium text-white">{{ playlist.name }}</p>
              <p class="text-xs text-white/50">
                {{ __(':count tracks', { count: playlist.tracks_count }) }}
                <template v-if="playlist.is_mine"> · {{ __('Mine') }}</template>
                <template v-else-if="playlist.owner"> · {{ playlist.owner }}</template>
                <template v-if="!playlist.is_public"> · {{ __('Private') }}</template>
              </p>
            </div>
            <button type="button" class="btn-primary px-3 py-1 text-xs" :disabled="pendingId === playlist.id" @click="attach(playlist)">{{ __('Attach') }}</button>
          </li>
        </ul>
      </div>
    </div>
  </Card>
</template>
