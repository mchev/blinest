<script setup>
import { rejectionMessage, rejectionMessageParams, suggestionLabel } from '@/utils/suggestionRejection'

defineProps({
  notification: Object,
})

const details = (data) => ({ artist: data.track.artist, title: data.track.title, query: data.query, room: data.room.name })
</script>
<template>
  <article v-if="notification" class="flex min-w-0 flex-grow gap-3">
    <img v-if="notification.data.track.artwork_url" :src="notification.data.track.artwork_url" alt="" class="h-14 w-14 shrink-0 rounded-lg object-cover opacity-80" />
    <div v-else class="h-14 w-14 shrink-0 rounded-lg bg-white/10" />
    <div class="min-w-0 flex-1">
      <header class="flex items-baseline justify-between gap-3">
        <h4 class="text-xs font-bold uppercase tracking-wide text-white/60">{{ __('Track suggestion declined title ' + notification.data.reason) }}</h4>
        <span class="shrink-0 text-[11px] text-white/50">{{ notification.data.created_at }}</span>
      </header>
      <p class="mt-1 break-words text-sm text-white/90">
        <template v-if="notification.data.reason === 'rejected'">{{ __(rejectionMessage(notification.data.rejection_reason), rejectionMessageParams(details(notification.data))) }}</template>
        <template v-else>{{ __('Track suggestion declined notification ' + notification.data.reason, { track: suggestionLabel(details(notification.data)), room: notification.data.room.name }) }}</template>
      </p>
    </div>
  </article>
</template>
