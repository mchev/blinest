<script setup>
import { ref } from 'vue'
import { router } from '@inertiajs/vue3'
import Card from '@/Components/Card.vue'
import Icon from '@/Components/Icon.vue'

defineProps({
  suggestions: { type: Object, required: true },
})

const filters = [
  { key: 'all', label: 'Playlist suggestions filter all' },
  { key: 'waiting', label: 'Playlist suggestions filter waiting' },
  { key: 'added', label: 'Playlist suggestions filter added' },
  { key: 'already', label: 'Playlist suggestions filter already' },
  { key: 'not_found', label: 'Playlist suggestions filter not found' },
  { key: 'closed', label: 'Playlist suggestions filter closed' },
]

const statusStyles = {
  pending: 'border-sky-400/30 bg-sky-400/10 text-sky-200',
  needs_review: 'border-amber-400/30 bg-amber-400/10 text-amber-200',
  not_found: 'border-neutral-400/30 bg-neutral-400/10 text-neutral-200',
  accepted: 'border-teal-400/30 bg-teal-400/10 text-teal-200',
  already_in_playlist: 'border-indigo-400/30 bg-indigo-400/10 text-indigo-200',
  rejected: 'border-red-400/30 bg-red-400/10 text-red-200',
  archived: 'border-neutral-400/30 bg-neutral-400/10 text-neutral-300',
}

const loading = ref(false)

const load = (status, page = 1) => {
  router.reload({
    only: ['suggestions'],
    data: { suggestions_status: status === 'all' ? undefined : status, suggestions_page: page > 1 ? page : undefined },
    onStart: () => (loading.value = true),
    onFinish: () => (loading.value = false),
  })
}

const formatDate = (date) => (date ? new Date(date).toLocaleString(undefined, { dateStyle: 'short', timeStyle: 'short' }) : '')

const title = (suggestion) => {
  if (suggestion.track_name) {
    return `${suggestion.artist_name} — ${suggestion.track_name}`
  }

  return suggestion.query || suggestion.body || '—'
}

const showsQuery = (suggestion) => suggestion.query && suggestion.track_name && !title(suggestion).toLowerCase().includes(suggestion.query.toLowerCase())
</script>

<template>
  <Card id="playlist-suggestions">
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

      <div class="flex flex-wrap gap-2" role="group" :aria-label="__('Playlist suggestions filter label')">
        <button v-for="filter in filters" :key="filter.key" type="button" class="rounded-full border px-3 py-1 text-sm transition-colors" :class="suggestions.filter === filter.key ? 'border-teal-400/60 bg-teal-400/15 text-teal-100' : 'border-white/10 text-neutral-300 hover:border-white/25 hover:text-neutral-100'" :aria-pressed="suggestions.filter === filter.key" @click="load(filter.key)">
          {{ __(filter.label) }}
          <span class="ml-1 tabular-nums text-neutral-400">{{ suggestions.counts[filter.key] ?? 0 }}</span>
        </button>
      </div>

      <p v-if="!suggestions.items.length" class="rounded-lg border border-dashed border-white/10 p-6 text-center text-sm text-neutral-400">
        {{ __('Playlist suggestions empty') }}
      </p>

      <ul v-else class="divide-y divide-white/5 transition-opacity" :class="loading ? 'opacity-50' : ''" :aria-busy="loading">
        <li v-for="suggestion in suggestions.items" :key="suggestion.id" class="flex gap-3 py-3">
          <img v-if="suggestion.artwork_url" :src="suggestion.artwork_url" alt="" class="h-12 w-12 shrink-0 rounded-md object-cover" loading="lazy" />
          <div v-else class="flex h-12 w-12 shrink-0 items-center justify-center rounded-md bg-white/5 text-neutral-500">
            <Icon name="music" class="h-5 w-5" />
          </div>

          <div class="min-w-0 flex-1 space-y-1">
            <div class="flex flex-wrap items-start justify-between gap-2">
              <p class="min-w-0 break-words font-medium text-neutral-100">{{ title(suggestion) }}</p>
              <span class="shrink-0 rounded-full border px-2 py-0.5 text-xs font-medium" :class="statusStyles[suggestion.status]">
                {{ __('Playlist suggestion status ' + suggestion.status) }}
              </span>
            </div>

            <p v-if="showsQuery(suggestion)" class="text-xs text-neutral-400">{{ __('Track suggestion asked') }} « {{ suggestion.query }} »</p>

            <p class="text-sm text-neutral-300">
              <template v-if="suggestion.status === 'pending'">{{ __('Playlist suggestion explain pending') }}</template>
              <template v-else-if="suggestion.status === 'accepted'">
                {{ suggestion.automatic ? __('Playlist suggestion explain auto accepted') : __('Playlist suggestion explain accepted by', { name: suggestion.reviewer?.name ?? '?' }) }}
              </template>
              <template v-else-if="suggestion.status === 'already_in_playlist'">{{ __('Playlist suggestion explain already') }}</template>
              <template v-else-if="suggestion.status === 'not_found'">{{ __('Playlist suggestion explain not found') }}</template>
              <template v-else-if="suggestion.status === 'needs_review'">
                {{ suggestion.kind === 'message' ? __('Playlist suggestion explain message') : __('Playlist suggestion explain needs review') }}
              </template>
              <template v-else>{{ __('Playlist suggestion explain closed by', { name: suggestion.reviewer?.name ?? '?' }) }}</template>
            </p>

            <div v-if="suggestion.checks.length" class="flex flex-wrap gap-1.5 text-xs">
              <span v-for="check in suggestion.checks" :key="check" class="rounded-full border border-amber-500/30 px-2 py-0.5 text-amber-300">{{ __('Track suggestion check ' + check) }}</span>
            </div>

            <div class="flex flex-wrap items-center gap-x-3 gap-y-1 text-xs text-neutral-400">
              <span v-if="suggestion.user">{{ __('Playlist suggestion by', { name: suggestion.user.name }) }}</span>
              <span v-if="suggestion.requests_count > 1">{{ __('Track suggestion requests', { count: suggestion.requests_count }) }}</span>
              <span v-if="suggestion.match_score !== null">{{ __('Track suggestion match', { score: suggestion.match_score }) }}</span>
              <span v-if="suggestion.room">{{ suggestion.room.name }}</span>
              <time :datetime="suggestion.created_at">{{ formatDate(suggestion.created_at) }}</time>
              <a v-if="suggestion.moderation_url" :href="suggestion.moderation_url" class="inline-flex items-center gap-1 font-medium text-teal-300 hover:text-teal-200">
                {{ __('Playlist suggestion handle') }}
                <Icon name="arrow-right" class="h-3 w-3" />
              </a>
            </div>
          </div>
        </li>
      </ul>

      <nav v-if="suggestions.last_page > 1" class="flex items-center justify-between text-sm" :aria-label="__('Pagination')">
        <button type="button" class="rounded-lg px-3 py-1.5 text-neutral-300 hover:bg-white/5 disabled:opacity-40" :disabled="suggestions.page <= 1 || loading" @click="load(suggestions.filter, suggestions.page - 1)">
          {{ __('Previous') }}
        </button>
        <span class="tabular-nums text-neutral-400">{{ suggestions.page }} / {{ suggestions.last_page }}</span>
        <button type="button" class="rounded-lg px-3 py-1.5 text-neutral-300 hover:bg-white/5 disabled:opacity-40" :disabled="suggestions.page >= suggestions.last_page || loading" @click="load(suggestions.filter, suggestions.page + 1)">
          {{ __('Next') }}
        </button>
      </nav>
    </div>
  </Card>
</template>
