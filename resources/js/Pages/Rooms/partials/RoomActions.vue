<script setup>
import { computed, ref } from 'vue'
import { usePage } from '@inertiajs/vue3'
import Bookmark from './Bookmark.vue'
import Controls from './Controls.vue'
import PlayerLevelMenu from './PlayerLevelMenu.vue'
import PodiumModal from './PodiumModal.vue'
import ShareModal from '@/Components/ShareModal.vue'
import Tooltip from '@/Components/Tooltip.vue'

const props = defineProps({
  room: Object,
  channel: String,
  round: Object,
})

const emit = defineEmits(['displayChat'])

const user = usePage().props.auth.user
const showSidebar = ref(props.room.is_chat_active)
const showPodiumModal = ref(false)
const showShareModal = ref(false)

const isModerator = computed(() => Boolean(user && props.room.moderators?.some((moderator) => moderator.id === user.id)))

const toggleChat = () => {
  showSidebar.value = !showSidebar.value
  emit('displayChat', showSidebar.value)
}
</script>

<template>
  <div class="room-actions-bar">
    <div class="room-actions">
      <!-- The player's own setting -->
      <div v-if="user && room.has_player_levels" class="room-actions__group">
        <PlayerLevelMenu :round="round" :room-id="room.id" />
      </div>

      <!-- Moderators: options and round controls -->
      <Controls v-if="isModerator" :room="room" :round="round" :channel="channel" />

      <!-- What players open while playing -->
      <div v-if="user" class="room-actions__group">
        <button type="button" class="room-action-btn room-action-btn--highlight" :aria-label="__('Show rankings for this room')" @click="showPodiumModal = true">
          <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" class="h-4 w-4 shrink-0" aria-hidden="true">
            <path stroke-linecap="round" stroke-linejoin="round" d="M2.25 18L9 11.25l4.306 4.307a11.95 11.95 0 015.814-5.519l2.74-1.22m0 0l-5.94-2.28m5.94 2.28l-2.28 5.941" />
          </svg>
          <span class="hidden md:inline">{{ __('Rankings') }}</span>
        </button>

        <button v-if="room.is_chat_active" type="button" class="room-action-btn room-action-btn--chat" :class="{ 'room-action-btn--active': showSidebar }" :aria-label="__('Chat')" :aria-pressed="showSidebar" @click="toggleChat">
          <svg xmlns="http://www.w3.org/2000/svg" class="h-4 w-4 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true">
            <path stroke-linecap="round" stroke-linejoin="round" d="M8 12h.01M12 12h.01M16 12h.01M21 12c0 4.418-4.03 8-9 8a9.863 9.863 0 01-4.255-.949L3 20l1.395-3.72C3.512 15.042 3 13.574 3 12c0-4.418 4.03-8 9-8s9 3.582 9 8z" />
          </svg>
          <span class="hidden md:inline">{{ __('Chat') }}</span>
        </button>
      </div>

      <!-- Secondary: icons with a tooltip -->
      <div class="room-actions__group">
        <Tooltip :text="__('Share this room')">
          <button type="button" class="room-action-btn room-action-btn--icon" :aria-label="__('Share this room')" @click="showShareModal = true">
            <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" class="h-4 w-4 shrink-0" aria-hidden="true">
              <path stroke-linecap="round" stroke-linejoin="round" d="M7.217 10.907a2.25 2.25 0 100 2.186m0-2.186c.18.324.283.696.283 1.093s-.103.77-.283 1.093m0-2.186l9.566-5.314m-9.566 7.5l9.566 5.314m0 0a2.25 2.25 0 103.935 2.186 2.25 2.25 0 00-3.935-2.186zm0-12.814a2.25 2.25 0 103.933-2.185 2.25 2.25 0 00-3.933 2.185z" />
            </svg>
          </button>
        </Tooltip>

        <Tooltip v-if="user" :text="__('Bookmark')">
          <Bookmark :room="room" />
        </Tooltip>
      </div>

      <PodiumModal v-if="user && showPodiumModal" :room="room" :show="showPodiumModal" @close="showPodiumModal = false" />
      <ShareModal v-if="showShareModal" :url="room.url" :show="showShareModal" @close="showShareModal = false" />
    </div>
  </div>
</template>
