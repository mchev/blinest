<script setup>
defineProps({
  notification: Object,
})

defineEmits(['markedAsdone'])
</script>
<template>
  <article v-if="notification" class="min-w-0 flex-grow">
    <header class="flex items-baseline justify-between gap-3">
      <h4 class="text-xs font-bold uppercase tracking-wide text-brand-secondary">{{ __('Suggestion') }}</h4>
      <span class="shrink-0 text-[11px] text-white/50">{{ notification.data.created_at }}</span>
    </header>
    <p class="mt-1 text-xs text-white/60">
      {{ __('Sent by') }} <span class="font-semibold text-white/80">{{ notification.data.user.name }}</span> {{ __('on') }} <span class="font-semibold text-white/80">{{ notification.data.room.name }}</span>
    </p>
    <blockquote class="mt-2 whitespace-pre-line break-words rounded-md border-l-2 border-brand-secondary/60 bg-white/5 px-3 py-2 text-sm text-white/90">{{ notification.data.message }}</blockquote>
    <div class="mt-2 flex items-center justify-between gap-3">
      <span v-if="notification.data.room.playlists" class="truncate text-[11px] text-white/50">Playlists : {{ notification.data.room.playlists }}</span>
      <button type="button" class="btn-primary btn-sm ml-auto shrink-0" @click="$emit('markedAsdone')">
        <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" class="mr-1 h-4 w-4" aria-hidden="true">
          <path stroke-linecap="round" stroke-linejoin="round" d="M4.5 12.75l6 6 9-13.5" />
        </svg>
        {{ __('Done') }}
      </button>
    </div>
  </article>
</template>
