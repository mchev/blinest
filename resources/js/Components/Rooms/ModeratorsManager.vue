<script setup>
import { computed, ref, watch } from 'vue'
import { router, usePage } from '@inertiajs/vue3'
import axios from 'axios'
import debounce from 'lodash/debounce'
import Card from '@/Components/Card.vue'
import Icon from '@/Components/Icon.vue'
import DialogModal from '@/Components/DialogModal.vue'

const props = defineProps({
  room: {
    type: Object,
    required: true,
  },
  /** The owner (or an administrator): adds and removes moderators. */
  canManage: {
    type: Boolean,
    default: false,
  },
  /** The room's playlists the player moderates without owning them: offered when they leave the room. */
  leavablePlaylists: {
    type: Array,
    default: () => [],
  },
})

const user = usePage().props.auth.user
const search = ref('')
const results = ref([])
const searching = ref(false)
const pendingId = ref(null)

const moderatorIds = computed(() => new Set((props.room.moderators ?? []).map((moderator) => moderator.id)))
const suggestions = computed(() => results.value.filter((result) => !moderatorIds.value.has(result.id)))

const reloadOptions = (target) => ({
  only: ['room', 'flash'],
  preserveScroll: true,
  preserveState: true,
  onStart: () => (pendingId.value = target.id),
  onFinish: () => (pendingId.value = null),
})

watch(
  search,
  debounce(async (value) => {
    if (!value.trim()) {
      results.value = []

      return
    }

    searching.value = true

    try {
      const { data } = await axios.get('/api/users', { params: { search: value } })
      results.value = data.users.data
    } finally {
      searching.value = false
    }
  }, 300),
)

const attach = (candidate) => {
  router.post(
    route('rooms.moderators.attach', props.room.id),
    { user_id: candidate.id },
    {
      ...reloadOptions(candidate),
      onSuccess: () => (search.value = ''),
    },
  )
}

const showsLeaveDialog = ref(false)
const playlistIdsToLeave = ref([])

const detach = (moderator, playlistIds = []) => {
  router.delete(route('rooms.moderators.detach', props.room.id), {
    data: { user_id: moderator.id, playlist_ids: playlistIds },
    ...reloadOptions(moderator),
    // Leaving the moderators: this page is no longer theirs.
    onSuccess: () => (moderator.id === user.id ? router.visit(route('rooms.index')) : null),
  })
}

/** Leaving the room: when the player also moderates some of its playlists, ask first whether to leave them too. */
const onRemove = (moderator) => {
  if (moderator.id === user.id && props.leavablePlaylists.length) {
    playlistIdsToLeave.value = props.leavablePlaylists.map((playlist) => playlist.id)
    showsLeaveDialog.value = true

    return
  }

  detach(moderator)
}

const leaveRoom = () => {
  showsLeaveDialog.value = false
  detach({ id: user.id }, playlistIdsToLeave.value)
}

const canRemove = (moderator) => moderator.id !== props.room.user_id && (props.canManage || moderator.id === user.id)
</script>

<template>
  <Card>
    <template #header>
      <h2 class="text-xl font-bold">{{ __('Moderators') }}</h2>
    </template>

    <p class="mb-4 text-sm text-white/60">{{ __('Moderators can edit the room and its options, but not its playlists.') }}</p>

    <ul class="mb-5 divide-y divide-white/5 rounded-lg border border-white/10">
      <li v-for="moderator in room.moderators" :key="moderator.id" class="flex items-center gap-3 px-3 py-2.5">
        <img v-if="moderator.photo" class="h-8 w-8 shrink-0 rounded-full object-cover" :src="moderator.photo" alt="" />
        <span class="min-w-0 flex-1 truncate font-medium text-white">{{ moderator.name }}</span>
        <span v-if="moderator.id === room.user_id" class="rounded-full bg-white/10 px-2 py-0.5 text-xs font-semibold text-white/70">{{ __('Owner') }}</span>
        <button v-else-if="canRemove(moderator)" type="button" class="rounded-md px-2.5 py-1 text-sm font-medium text-red-400 transition-colors hover:bg-red-500/10 hover:text-red-300 disabled:opacity-50" :disabled="pendingId === moderator.id" @click="onRemove(moderator)">
          {{ moderator.id === user.id ? __('Quit') : __('Remove') }}
        </button>
      </li>
    </ul>

    <div v-if="canManage">
      <label for="room-moderator-search" class="form-label">{{ __('Add a moderator') }}:</label>
      <div class="relative">
        <Icon name="search" class="pointer-events-none absolute left-3 top-1/2 z-10 h-4 w-4 -translate-y-1/2 text-white/40" />
        <input id="room-moderator-search" v-model="search" type="search" autocomplete="off" class="form-input pl-9" :placeholder="__('Search a player by name')" />
      </div>

      <ul v-if="search.trim() && (searching || suggestions.length)" class="mt-2 max-h-64 divide-y divide-white/5 overflow-y-auto rounded-lg border border-white/10 bg-brand-midnight/60" :aria-busy="searching">
        <li v-if="searching && !suggestions.length" class="p-3" aria-hidden="true"><div class="h-8 animate-pulse rounded bg-white/5"></div></li>
        <li v-for="candidate in suggestions" :key="candidate.id" class="flex items-center gap-3 px-3 py-2">
          <img v-if="candidate.photo" class="h-7 w-7 shrink-0 rounded-full object-cover" :src="candidate.photo" alt="" />
          <span class="min-w-0 flex-1 truncate text-sm text-white">{{ candidate.name }}</span>
          <button type="button" class="btn-primary px-3 py-1 text-xs" :disabled="pendingId === candidate.id" @click="attach(candidate)">{{ __('Add') }}</button>
        </li>
      </ul>
      <p v-else-if="search.trim() && !searching" class="mt-2 text-sm text-white/50">{{ __('No player found') }}</p>
    </div>
  </Card>

  <DialogModal :show="showsLeaveDialog" max-width="md" @close="showsLeaveDialog = false">
    <template #title>{{ __('Leave this room') }}</template>
    <template #content>
      <p class="mb-3 text-sm">{{ __('You also moderate playlists of this room. Leave them too?') }}</p>
      <ul class="space-y-2">
        <li v-for="playlist in leavablePlaylists" :key="playlist.id">
          <label class="flex cursor-pointer items-center gap-2 text-sm text-white">
            <input v-model="playlistIdsToLeave" type="checkbox" class="rounded border-white/20 bg-black/30 text-brand-accent focus:ring-brand-accent/30" :value="playlist.id" />
            {{ playlist.name }}
          </label>
        </li>
      </ul>
    </template>
    <template #footer>
      <div class="flex justify-end gap-3">
        <button type="button" class="game-btn-secondary !min-h-[40px]" @click="showsLeaveDialog = false">{{ __('Cancel') }}</button>
        <button type="button" class="game-btn-play-live !min-h-[40px] !w-auto !px-5 !text-xs" @click="leaveRoom">
          {{ playlistIdsToLeave.length ? __('Leave the room and these playlists') : __('Leave the room only') }}
        </button>
      </div>
    </template>
  </DialogModal>
</template>
