<script setup>
import { Link } from '@inertiajs/vue3'

defineProps({
  notification: Object,
})

defineEmits(['markedAsdone'])
</script>
<template>
  <article v-if="notification" class="min-w-0 flex-grow">
    <header class="flex items-baseline justify-between gap-3">
      <h4 class="flex items-center gap-1.5 text-xs font-bold uppercase tracking-wide text-red-400">
        <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20" fill="currentColor" class="h-3.5 w-3.5" aria-hidden="true"><path fill-rule="evenodd" d="M8.485 2.495c.673-1.167 2.357-1.167 3.03 0l6.28 10.875c.673 1.167-.17 2.625-1.516 2.625H3.72c-1.347 0-2.189-1.458-1.515-2.625L8.485 2.495zM10 6a.75.75 0 01.75.75v3.5a.75.75 0 01-1.5 0v-3.5A.75.75 0 0110 6zm0 9a1 1 0 100-2 1 1 0 000 2z" clip-rule="evenodd" /></svg>
        {{ __('Track deleted') }}
      </h4>
      <span class="shrink-0 text-[11px] text-white/50">{{ notification.data.created_at }}</span>
    </header>
    <p class="mt-2 whitespace-pre-line break-words rounded-md border-l-2 border-red-500/70 bg-white/5 px-3 py-2 text-sm text-white/90">{{ notification.data.message }}</p>
    <p class="mt-1.5 text-xs text-white/55">{{ __('Automatic removal if the track is no longer available on the original platform.') }}</p>
    <Link v-if="notification.data.playlist" :href="`/playlists/${notification.data.playlist.id}/edit`" class="mt-2 inline-flex min-h-6 items-center gap-1 text-xs font-semibold text-brand-secondary hover:underline focus-visible:underline">
      {{ notification.data.playlist.name }}
      <span aria-hidden="true">→</span>
    </Link>
  </article>
</template>
