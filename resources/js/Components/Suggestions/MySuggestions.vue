<script setup>
import { ref } from 'vue'
import Icon from '@/Components/Icon.vue'
import { rejectionMessage, rejectionMessageParams, suggestionLabel } from '@/utils/suggestionRejection'

const suggestions = ref(null)
const failed = ref(false)

const details = (suggestion) => ({
  artist: suggestion.artist_name,
  title: suggestion.track_name,
  query: suggestion.query,
  room: suggestion.room.name ?? '',
})

const load = async (event) => {
  if (!event.target.open) {
    return
  }

  failed.value = false

  try {
    const response = await axios.get(route('suggestions.mine'))
    suggestions.value = response.data
  } catch {
    failed.value = true
  }
}

const statusClass = (status) =>
  ({
    in_review: 'border-amber-400/30 text-amber-200',
    accepted: 'border-emerald-400/30 text-emerald-300',
    already_in_playlist: 'border-sky-400/30 text-sky-300',
  })[status] ?? 'border-white/20 text-white/70'
</script>

<template>
  <details class="group rounded-xl border border-white/10 bg-white/[0.03]" @toggle="load">
    <summary class="flex min-h-11 cursor-pointer list-none items-center gap-2 px-3 py-2 text-sm font-medium text-white/80 hover:text-white [&::-webkit-details-marker]:hidden">
      <Icon name="cheveron-right" class="h-4 w-4 shrink-0 fill-current transition-transform group-open:rotate-90 motion-reduce:transition-none" />
      {{ __('My suggestions') }}
    </summary>

    <div class="border-t border-white/5">
      <p v-if="failed" class="px-3 py-4 text-sm text-red-200" role="alert">{{ __('My suggestions unavailable') }}</p>

      <ul v-else-if="suggestions === null" class="divide-y divide-white/5" aria-hidden="true">
        <li v-for="index in 3" :key="index" class="flex items-center gap-3 px-3 py-2.5">
          <span class="h-10 w-10 shrink-0 animate-pulse rounded-lg bg-white/10" />
          <span class="h-3 w-1/2 animate-pulse rounded bg-white/10" />
        </li>
      </ul>

      <p v-else-if="!suggestions.length" class="px-3 py-6 text-center text-sm text-white/60">{{ __('My suggestions empty') }}</p>

      <ul v-else class="max-h-72 divide-y divide-white/5 overflow-y-auto overscroll-contain">
        <li v-for="suggestion in suggestions" :key="suggestion.id" class="flex items-start gap-3 px-3 py-2.5">
          <img v-if="suggestion.artwork_url" :src="suggestion.artwork_url" alt="" loading="lazy" class="h-10 w-10 shrink-0 rounded-lg object-cover" />
          <span v-else class="h-10 w-10 shrink-0 rounded-lg bg-white/10" />
          <div class="min-w-0 flex-1">
            <div class="flex items-start justify-between gap-3">
              <p class="min-w-0 break-words text-sm font-medium text-white">{{ suggestionLabel(details(suggestion)) }}</p>
              <span class="retro-badge shrink-0" :class="statusClass(suggestion.status)">{{ __('My suggestions status ' + suggestion.status) }}</span>
            </div>
            <p class="text-xs text-white/60">{{ suggestion.room.name }}</p>
            <p v-if="suggestion.status === 'rejected'" class="mt-1 break-words text-xs text-white/75">{{ __(rejectionMessage(suggestion.rejection_reason), rejectionMessageParams(details(suggestion))) }}</p>
          </div>
        </li>
      </ul>
    </div>
  </details>
</template>
