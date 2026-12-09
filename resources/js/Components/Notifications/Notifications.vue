<script setup>
import { ref, onMounted } from 'vue'
import { router } from '@inertiajs/vue3'
import { Link, usePage } from '@inertiajs/vue3'
import Dropdown from '@/Components/Dropdown.vue'
import NewTeamRequest from './NewTeamRequest.vue'
import TeamRequestApproved from './TeamRequestApproved.vue'
import TeamRequestRejected from './TeamRequestRejected.vue'
import NewRoomAlert from './NewRoomAlert.vue'
import NewSuggestion from './NewSuggestion.vue'
import TrackDeleted from './TrackDeleted.vue'
import TrackSuggestionAccepted from './TrackSuggestionAccepted.vue'
import TrackSuggestionDeclined from './TrackSuggestionDeclined.vue'
import TrackSuggestionToReview from './TrackSuggestionToReview.vue'

const { placement } = defineProps({
  placement: {
    type: String,
    default: 'bottom-end',
  },
})

const user = usePage().props.auth.user
const notifications = ref(user.notifications)
const popup = ref(null)
const popupTypes = ['App\\Notifications\\NewRoomAlert', 'App\\Notifications\\TrackSuggestionAccepted']
let popupTimer = null

onMounted(() => {
  Echo.private('App.Models.User.' + user.id).notification((notification) => {
    clearTimeout(popupTimer)
    popup.value = notification
    popupTimer = setTimeout(() => {
      popup.value = null
    }, 5000)
    notifications.value.unshift(...[notification])
  })
})

const markAsRead = (notification) => {
  hideItemBeforeRefresh(notification)
  axios.post(`/users/notifications/${notification.id}/read`).then(() => {
    hideItemBeforeRefresh(notification)
  })
}

const markAsDone = (notification) => {
  hideItemBeforeRefresh(notification)
  router.post(`/users/notifications/${notification.id}/done`, {
    preserveScroll: true,
  })
}

// Notifications that call for an action stand out from the informative ones.
const cardAccents = {
  'App\\Notifications\\TrackDeleted': 'border-red-500/40 bg-gradient-to-r from-red-500/10 to-transparent',
  'App\\Notifications\\TrackSuggestionToReview': 'border-amber-400/40 bg-gradient-to-r from-amber-400/10 to-transparent',
}

const cardAccent = (type) => cardAccents[type] ?? 'border-white/10'

const hideItemBeforeRefresh = (notification) => {
  notifications.value = notifications.value.filter((x) => x.id !== notification.id)
}
</script>
<template>
  <div>
    <div class="pointer-events-none absolute left-0 right-0 top-0 z-30 flex w-full justify-center px-2" role="status" aria-live="polite">
      <Transition enter-from-class="-translate-y-2 opacity-0" leave-to-class="-translate-y-2 opacity-0" enter-active-class="transition duration-200 motion-reduce:transition-none" leave-active-class="transition duration-150 motion-reduce:transition-none">
        <div v-if="popup && popupTypes.includes(popup.type)" class="retro-flash retro-flash--success pointer-events-auto my-2 w-full max-w-md p-3">
          <NewRoomAlert v-if="popup.type === 'App\\Notifications\\NewRoomAlert'" :notification="popup" @markedAsdone="markAsDone(popup)" />
          <TrackSuggestionAccepted v-else-if="popup.type === 'App\\Notifications\\TrackSuggestionAccepted'" :notification="popup" />
        </div>
      </Transition>
    </div>
    <dropdown :placement="placement" :autoClose="false">
      <template #default>
        <div class="retro-icon-btn relative cursor-pointer" title="Notifications">
          <div v-if="notifications.length" class="absolute -right-1 -top-1 z-10 flex h-5 w-5 items-center justify-center truncate border-2 border-brand-midnight bg-brand-primary text-[10px] font-bold text-white shadow-lg">
            {{ notifications.length > 99 ? '99+' : notifications.length }}
          </div>
          <svg xmlns="http://www.w3.org/2000/svg" class="h-5 w-5 text-white/70 transition-colors duration-200 hover:text-white" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round">
            <path d="M6 8a6 6 0 0 1 12 0c0 7 3 9 3 9H3s3-2 3-9" />
            <path d="M13.73 21a2 2 0 0 1-3.46 0" />
            <path d="M18 8A6 6 0 0 0 6 8" />
            <circle cx="18" cy="8" r="1" fill="currentColor" class="text-brand-primary" />
          </svg>
        </div>
      </template>
      <template #dropdown>
        <div class="w-[min(28rem,calc(100vw-1rem))] p-2 font-light">
          <ul v-if="notifications.length" class="max-h-[70vh] space-y-2 overflow-y-auto overscroll-contain pr-1">
            <li v-for="notification in notifications" :key="notification.id" class="flex items-start gap-2 rounded-lg border bg-brand-midnight p-3" :class="cardAccent(notification.type)">
              <NewTeamRequest v-if="notification.type === 'App\\Notifications\\NewTeamRequest'" :notification="notification" @handled="hideItemBeforeRefresh" />
              <TeamRequestApproved v-if="notification.type === 'App\\Notifications\\TeamRequestApproved'" :notification="notification" />
              <NewRoomAlert v-if="notification.type === 'App\\Notifications\\NewRoomAlert'" :notification="notification" @markedAsdone="markAsDone(notification)" />
              <NewSuggestion v-if="notification.type === 'App\\Notifications\\NewSuggestion'" :notification="notification" @markedAsdone="markAsDone(notification)" />
              <TrackDeleted v-if="notification.type === 'App\\Notifications\\TrackDeleted'" :notification="notification" @markedAsdone="markAsDone(notification)" />
              <TrackSuggestionAccepted v-if="notification.type === 'App\\Notifications\\TrackSuggestionAccepted'" :notification="notification" />
              <TrackSuggestionDeclined v-if="notification.type === 'App\\Notifications\\TrackSuggestionDeclined'" :notification="notification" />
              <TrackSuggestionToReview v-if="notification.type === 'App\\Notifications\\TrackSuggestionToReview'" :notification="notification" @handled="hideItemBeforeRefresh(notification)" />
              <div class="shrink-0">
                <button type="button" :aria-label="__('Dismiss')" :title="__('Dismiss')" class="-mr-1 -mt-1 flex min-h-7 min-w-7 items-center justify-center rounded-md text-white/50 hover:bg-white/10 hover:text-white focus-visible:ring-2 focus-visible:ring-brand-accent" @click="markAsRead(notification)">
                  <svg xmlns="http://www.w3.org/2000/svg" class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12" />
                  </svg>
                </button>
              </div>
            </li>
          </ul>
          <p v-else class="px-4 py-6 text-center text-sm text-white/60">{{ __('No notification') }}</p>
        </div>
      </template>
    </dropdown>
  </div>
</template>
