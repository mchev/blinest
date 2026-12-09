<script setup>
import { computed, ref } from 'vue'
import { Link, router } from '@inertiajs/vue3'

const props = defineProps({
  notification: Object,
})

const emit = defineEmits(['handled'])

const processing = ref(false)
const data = computed(() => props.notification.data)
const playlistUrl = computed(() => (data.value.playlist ? route('playlists.edit', { playlist: data.value.playlist.id, view: 'suggestions' }) : null))

const act = (action) => {
  processing.value = true
  router.post(
    route(`playlists.suggestions.${action}`, [data.value.playlist.id, data.value.suggestion_id]),
    {},
    {
      preserveScroll: true,
      preserveState: true,
      onSuccess: () => emit('handled'),
      onFinish: () => (processing.value = false),
    },
  )
}
</script>
<template>
  <article v-if="notification" class="flex min-w-0 flex-grow gap-3">
    <img v-if="data.track.artwork_url" :src="data.track.artwork_url" alt="" class="h-14 w-14 shrink-0 rounded-lg object-cover" />
    <div v-else class="flex h-14 w-14 shrink-0 items-center justify-center rounded-lg bg-white/10 text-lg text-white/40" aria-hidden="true">?</div>
    <div class="min-w-0 flex-1">
      <header class="flex items-baseline justify-between gap-3">
        <h4 class="text-xs font-bold uppercase tracking-wide text-amber-300">{{ __('Track suggestion to review title ' + data.status) }}</h4>
        <span class="shrink-0 text-[11px] text-white/50">{{ data.created_at }}</span>
      </header>
      <p class="mt-0.5 text-xs text-white/60">
        {{ __('Sent by') }} <span class="font-semibold text-white/80">{{ data.user?.name ?? '—' }}</span> · {{ data.room.name }}
      </p>

      <p v-if="data.kind === 'message'" class="mt-2 whitespace-pre-line break-words rounded-md border-l-2 border-amber-300/60 bg-white/5 px-3 py-2 text-sm text-white/90">{{ data.body }}</p>
      <template v-else>
        <p v-if="data.track.title" class="mt-1 break-words text-sm font-semibold text-white">{{ data.track.artist }} — {{ data.track.title }}</p>
        <p v-if="data.query" class="break-words text-xs text-white/55">{{ __('Track suggestion asked') }} « {{ data.query }} »</p>
        <div v-if="data.checks.length" class="mt-1 flex flex-wrap gap-1 text-[11px]">
          <span v-for="check in data.checks" :key="check" class="rounded-full border border-amber-500/30 px-1.5 py-0.5 text-amber-300">{{ __('Track suggestion check ' + check) }}</span>
        </div>
      </template>

      <div v-if="data.playlist" class="mt-2 flex flex-wrap items-center gap-2">
        <template v-if="data.kind === 'message'">
          <button type="button" class="rounded-lg border border-white/15 px-2.5 py-1 text-xs text-white/80 hover:bg-white/10 disabled:opacity-40" :disabled="processing" @click="act('archive')">{{ __('Track suggestion mark handled') }}</button>
        </template>
        <template v-else>
          <button v-if="data.can_accept" type="button" class="rounded-lg border border-emerald-500/40 px-2.5 py-1 text-xs font-semibold text-emerald-300 hover:bg-emerald-500/10 disabled:opacity-40" :disabled="processing" @click="act('accept')">{{ __('Track suggestion accept') }}</button>
          <button type="button" class="rounded-lg border border-red-500/30 px-2.5 py-1 text-xs text-red-300 hover:bg-red-500/10 disabled:opacity-40" :disabled="processing" @click="act('reject')">{{ __('Track suggestion reject') }}</button>
        </template>
        <Link :href="playlistUrl" class="ml-auto text-xs font-semibold text-brand-secondary hover:underline focus-visible:underline">{{ __('Track suggestion open playlist', { name: data.playlist.name }) }} →</Link>
      </div>
    </div>
  </article>
</template>
