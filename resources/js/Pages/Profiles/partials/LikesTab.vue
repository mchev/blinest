<script setup>
import { onBeforeUnmount, ref, watch } from 'vue'
import { router, usePage } from '@inertiajs/vue3'
import axios from 'axios'
import Icon from '@/Components/Icon.vue'
import Spinner from '@/Components/Spinner.vue'

const props = defineProps({
  paginator: {
    type: Object,
    default: null,
  },
  profile: {
    type: Object,
    required: true,
  },
})

const currentUser = usePage().props.auth.user
const likes = ref(props.paginator ? [...props.paginator.data] : [])
const nextPage = ref(props.paginator ? props.paginator.current_page + 1 : 1)
const lastPage = ref(props.paginator ? props.paginator.last_page : 1)
const loading = ref(false)

watch(
  () => props.paginator,
  (newPaginator) => {
    if (newPaginator) {
      likes.value = [...newPaginator.data]
      nextPage.value = newPaginator.current_page + 1
      lastPage.value = newPaginator.last_page
    }
  },
  { immediate: true },
)

const PROVIDER_NAMES = { deezer: 'Deezer', spotify: 'Spotify', itunes: 'Apple Music' }

/** One excerpt at a time for the whole list, fetched when it is played (provider previews expire). */
let player = null
const playingId = ref(null)
const loadingId = ref(null)
const failedIds = ref(new Set())
const progress = ref(0)

const audio = () => {
  if (!player) {
    player = new Audio()
    player.addEventListener('timeupdate', () => {
      progress.value = player.duration ? (player.currentTime / player.duration) * 100 : 0
    })
    player.addEventListener('ended', stop)
  }

  return player
}

function stop() {
  player?.pause()
  playingId.value = null
  progress.value = 0
}

const toggle = async (track) => {
  if (playingId.value === track.id) {
    stop()

    return
  }

  stop()
  loadingId.value = track.id

  try {
    const { data } = await axios.get(route('user.profile.likes.preview', [props.profile.id, track.id]))
    if (loadingId.value !== track.id) {
      return
    }
    audio().src = data.audio
    await audio().play()
    playingId.value = track.id
  } catch {
    failedIds.value = new Set(failedIds.value).add(track.id)
  } finally {
    if (loadingId.value === track.id) {
      loadingId.value = null
    }
  }
}

onBeforeUnmount(() => {
  stop()
  player?.removeAttribute('src')
})

const unlike = (track) => {
  router.delete(route('profiles.likes.delete', track.id), {
    preserveState: true,
    preserveScroll: true,
    onSuccess: () => {
      const index = likes.value.findIndex((like) => like.id === track.id)

      if (index > -1) {
        likes.value.splice(index, 1)
      }
    },
  })
}

const loadMore = () => {
  if (loading.value || nextPage.value > lastPage.value || !props.paginator) {
    return
  }

  loading.value = true

  router.get(
    route('user.profile', props.profile.id),
    { tab: 'likes', page: nextPage.value },
    {
      preserveState: true,
      preserveScroll: true,
      only: ['likes', 'activeTab'],
      onSuccess: (page) => {
        const newLikes = page.props.likes?.data || []
        likes.value.push(...newLikes)
        nextPage.value = page.props.likes.current_page + 1
        lastPage.value = page.props.likes.last_page
        loading.value = false
      },
      onError: () => {
        loading.value = false
      },
    },
  )
}
</script>

<template>
  <div class="space-y-3">
    <div v-for="track in likes" :key="track.id" class="retro-list-row">
      <button type="button" class="like-cover squircle-nested-xs" :class="{ 'like-cover--playing': playingId === track.id }" :disabled="failedIds.has(track.id)" :aria-label="playingId === track.id ? __('Pause the excerpt') : __('Play the excerpt')" :aria-pressed="playingId === track.id" @click="toggle(track)">
        <img v-if="track.artwork_url" :src="track.artwork_url" alt="" class="h-full w-full object-cover" loading="lazy" />
        <Icon v-else name="music" class="h-5 w-5 text-white/40" />
        <span class="like-cover__overlay" aria-hidden="true">
          <Spinner v-if="loadingId === track.id" class="h-5 w-5" />
          <Icon v-else-if="failedIds.has(track.id)" name="exclamation-circle" class="h-6 w-6 text-white/70" />
          <Icon v-else :name="playingId === track.id ? 'stop' : 'play'" class="h-7 w-7" />
        </span>
        <span v-if="playingId === track.id" class="like-cover__progress" :style="{ width: `${progress}%` }" aria-hidden="true" />
      </button>
      <div class="flex min-w-0 flex-1 flex-col">
        <span class="truncate font-medium text-white">{{ track.title || __('No title') }}</span>
        <span class="truncate text-sm text-white/60">{{ track.artist || __('No artist') }}</span>
        <span v-if="failedIds.has(track.id)" class="text-xs text-white/40">{{ __('Excerpt unavailable') }}</span>
      </div>
      <a v-if="track.provider_url" :href="track.provider_url" target="_blank" rel="noopener noreferrer" class="like-provider-link" :aria-label="`${__('Listen on')} ${PROVIDER_NAMES[track.provider] ?? track.provider}`" :title="`${__('Listen on')} ${PROVIDER_NAMES[track.provider] ?? track.provider}`">
        <Icon v-if="PROVIDER_NAMES[track.provider]" :name="track.provider" class="h-5 w-5" />
        <span class="hidden sm:inline">{{ PROVIDER_NAMES[track.provider] ?? track.provider }}</span>
        <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 16 16" fill="currentColor" class="h-3.5 w-3.5 opacity-60" aria-hidden="true">
          <path d="M6.22 8.72a.75.75 0 0 0 1.06 1.06l5.22-5.22v1.69a.75.75 0 0 0 1.5 0v-3.5a.75.75 0 0 0-.75-.75h-3.5a.75.75 0 0 0 0 1.5h1.69L6.22 8.72Z" />
          <path d="M3.5 6.75c0-.69.56-1.25 1.25-1.25H7A.75.75 0 0 0 7 4H4.75A2.75 2.75 0 0 0 2 6.75v4.5A2.75 2.75 0 0 0 4.75 14h4.5A2.75 2.75 0 0 0 12 11.25V9a.75.75 0 0 0-1.5 0v2.25c0 .69-.56 1.25-1.25 1.25h-4.5c-.69 0-1.25-.56-1.25-1.25v-4.5Z" />
        </svg>
      </a>
      <button v-if="currentUser && currentUser.id === profile.id" type="button" @click="unlike(track)" class="shrink-0 p-1 text-white/50 transition-colors hover:text-brand-primary">
        <Icon name="delete" class="h-5 w-5" />
      </button>
    </div>

    <div v-if="likes.length === 0" class="py-12 text-center text-white/60">{{ __('No likes found') }}</div>

    <div v-if="loading" class="flex justify-center py-8">
      <svg class="h-6 w-6 animate-spin text-brand-accent" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24">
        <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4" />
        <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v8z" />
      </svg>
    </div>

    <div v-if="nextPage <= lastPage && !loading && likes.length > 0" class="flex justify-center pt-4">
      <button type="button" @click="loadMore" class="retro-nav-btn--primary text-sm">
        <span class="inline-flex items-center gap-2">
          <svg class="h-5 w-5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
            <path stroke-linecap="round" stroke-linejoin="round" d="M19 9l-7 7-7-7" />
          </svg>
          {{ __('Load more') }}
        </span>
      </button>
    </div>
  </div>
</template>
