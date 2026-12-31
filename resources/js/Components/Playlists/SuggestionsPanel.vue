<script setup>
import { computed, ref } from 'vue'
import { router, usePage } from '@inertiajs/vue3'
import Card from '@/Components/Card.vue'
import Icon from '@/Components/Icon.vue'
import SuggestionCard from '@/Components/Suggestions/SuggestionCard.vue'

const props = defineProps({
  playlistId: { type: Number, required: true },
  suggestions: { type: Object, required: true },
})

const tabs = [
  { key: 'review', label: 'Track suggestions tab review' },
  { key: 'not_found', label: 'Track suggestions tab not found' },
  { key: 'messages', label: 'Track suggestions tab messages' },
  { key: 'history', label: 'Track suggestions tab history' },
]

const page = usePage()
const loading = ref(false)
const processingId = ref(null)

const errors = computed(() => [page.props.errors?.suggestion, page.props.errors?.provider_id, page.props.errors?.playlist_id, page.props.errors?.reason].filter(Boolean))

const load = (tab, pageNumber = 1) => {
  router.reload({
    only: ['suggestions'],
    data: { suggestions_tab: tab, suggestions_page: pageNumber > 1 ? pageNumber : undefined },
    onStart: () => (loading.value = true),
    onFinish: () => (loading.value = false),
  })
}

const act = (suggestion, action, data) => {
  processingId.value = suggestion.id
  router.post(route(`playlists.suggestions.${action}`, [props.playlistId, suggestion.id]), data, {
    preserveScroll: true,
    preserveState: true,
    only: ['suggestions', 'tracks', 'auth', 'flash', 'errors'],
    onFinish: () => (processingId.value = null),
  })
}
</script>

<template>
  <Card>
    <template #header>
      <div class="min-w-0">
        <h3 class="text-lg font-bold text-neutral-200">{{ __('Playlist suggestions title') }}</h3>
        <p class="mt-0.5 text-sm text-neutral-300">{{ __('Playlist suggestions subtitle') }}</p>
      </div>
    </template>

    <div class="space-y-4 p-4 lg:p-5">
      <details class="group rounded-lg border border-white/10 bg-white/[0.03] text-sm text-neutral-300">
        <summary class="flex cursor-pointer list-none items-center gap-2 px-3 py-2 font-medium text-neutral-200 [&::-webkit-details-marker]:hidden">
          <Icon name="cheveron-right" class="h-4 w-4 shrink-0 fill-current transition-transform group-open:rotate-90 motion-reduce:transition-none" />
          {{ __('Playlist suggestions how title') }}
        </summary>
        <ol class="list-decimal space-y-1.5 px-3 pb-3 pl-9">
          <li>{{ __('Playlist suggestions how step match') }}</li>
          <li>{{ __('Playlist suggestions how step duplicate') }}</li>
          <li>{{ __('Playlist suggestions how step auto') }}</li>
          <li>{{ __('Playlist suggestions how step review') }}</li>
          <li>{{ __('Playlist suggestions how step not found') }}</li>
        </ol>
      </details>

      <p v-for="message in errors" :key="message" class="rounded-lg border border-red-500/30 bg-red-500/10 px-3 py-2 text-sm text-red-300" role="alert">{{ message }}</p>

      <div class="flex flex-wrap gap-2" role="group" :aria-label="__('Playlist suggestions filter label')">
        <button v-for="tab in tabs" :key="tab.key" type="button" class="rounded-full border px-3 py-1 text-sm transition-colors" :class="suggestions.tab === tab.key ? 'border-teal-400/60 bg-teal-400/15 text-teal-100' : 'border-white/10 text-neutral-300 hover:border-white/25 hover:text-neutral-100'" :aria-pressed="suggestions.tab === tab.key" @click="load(tab.key)">
          {{ __(tab.label) }}
          <span class="ml-1 tabular-nums text-neutral-400">{{ suggestions.counts[tab.key] ?? 0 }}</span>
        </button>
      </div>

      <p v-if="!suggestions.items.length" class="rounded-lg border border-dashed border-white/10 p-6 text-center text-sm text-neutral-400">
        {{ __('Track suggestions empty') }}
      </p>

      <ul v-else class="space-y-3 transition-opacity" :class="loading ? 'opacity-50' : ''" :aria-busy="loading">
        <SuggestionCard v-for="suggestion in suggestions.items" :key="suggestion.id" :suggestion="suggestion" :history="suggestions.tab === 'history'" :processing="processingId === suggestion.id" :search-url="route('playlists.suggestions.search', playlistId)" @action="(action, data) => act(suggestion, action, data)" />
      </ul>

      <nav v-if="suggestions.last_page > 1" class="flex items-center justify-between text-sm" :aria-label="__('Pagination')">
        <button type="button" class="rounded-lg px-3 py-1.5 text-neutral-300 hover:bg-white/5 disabled:opacity-40" :disabled="suggestions.page <= 1 || loading" @click="load(suggestions.tab, suggestions.page - 1)">
          {{ __('Previous') }}
        </button>
        <span class="tabular-nums text-neutral-400">{{ suggestions.page }} / {{ suggestions.last_page }}</span>
        <button type="button" class="rounded-lg px-3 py-1.5 text-neutral-300 hover:bg-white/5 disabled:opacity-40" :disabled="suggestions.page >= suggestions.last_page || loading" @click="load(suggestions.tab, suggestions.page + 1)">
          {{ __('Next') }}
        </button>
      </nav>
    </div>
  </Card>
</template>
