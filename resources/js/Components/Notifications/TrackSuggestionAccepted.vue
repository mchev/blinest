<script setup>
import { Link } from '@inertiajs/vue3'

defineProps({
  notification: Object,
})
</script>
<template>
  <article v-if="notification" class="flex min-w-0 flex-grow gap-3">
    <div class="relative h-14 w-14 shrink-0">
      <img v-if="notification.data.track.artwork_url" :src="notification.data.track.artwork_url" alt="" class="h-full w-full rounded-lg object-cover" />
      <div v-else class="h-full w-full rounded-lg bg-white/10" />
      <span class="absolute -bottom-1.5 -right-1.5 flex h-6 w-6 items-center justify-center rounded-full border-2 border-brand-midnight bg-emerald-500 text-white" aria-hidden="true">
        <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3" class="h-3 w-3"><path stroke-linecap="round" stroke-linejoin="round" d="M4.5 12.75l6 6 9-13.5" /></svg>
      </span>
    </div>
    <div class="min-w-0 flex-1">
      <header class="flex items-baseline justify-between gap-3">
        <h4 class="text-xs font-bold uppercase tracking-wide text-emerald-300">{{ __('Suggestion added') }}</h4>
        <span class="shrink-0 text-[11px] text-white/50">{{ notification.data.created_at }}</span>
      </header>
      <p class="mt-1 text-sm text-white/90">
        {{ __('Track suggestion accepted notification', { track: `${notification.data.track.artist} - ${notification.data.track.title}`, room: notification.data.room.name }) }}
      </p>
      <Link :href="route('rooms.show', notification.data.room.slug)" class="mt-2 inline-flex min-h-6 items-center gap-1 text-xs font-semibold text-brand-secondary hover:underline focus-visible:underline">
        {{ __('Play in this room') }}
        <span aria-hidden="true">→</span>
      </Link>
    </div>
  </article>
</template>
