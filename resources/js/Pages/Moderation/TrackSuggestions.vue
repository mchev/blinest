<script setup>
import { ref, watch } from 'vue'
import { router, usePage } from '@inertiajs/vue3'
import Layout from './Layout.vue'
import Pagination from '@/Components/Pagination.vue'
import SuggestionCard from '@/Components/Suggestions/SuggestionCard.vue'
import debounce from 'lodash/debounce'

const props = defineProps({
  suggestions: { type: Object, required: true },
  counts: { type: Object, default: () => ({}) },
  rooms: { type: Array, default: () => [] },
  filters: { type: Object, default: () => ({}) },
  errors: { type: Object, default: () => ({}) },
})

const page = usePage()

const tabs = [
  { key: 'review', label: 'Track suggestions tab review' },
  { key: 'not_found', label: 'Track suggestions tab not found' },
  { key: 'messages', label: 'Track suggestions tab messages' },
  { key: 'history', label: 'Track suggestions tab history' },
]

const tab = ref(props.filters.tab || 'review')
const roomId = ref(props.filters.room_id ? Number(props.filters.room_id) : '')
const search = ref(props.filters.search || '')
const processingId = ref(null)

const reload = () => {
  router.get(route('moderation.suggestions.index'), { tab: tab.value, room_id: roomId.value || undefined, search: search.value || undefined }, { preserveState: true, preserveScroll: true, replace: true })
}

watch([tab, roomId], reload)
watch(search, debounce(reload, 300))

const roomPlaylists = (suggestion) => props.rooms.find((room) => room.id === suggestion.room?.id)?.playlists ?? []

const act = (suggestion, action, data) => {
  processingId.value = suggestion.id
  router.post(route(`moderation.suggestions.${action}`, suggestion.id), data, {
    preserveScroll: true,
    onFinish: () => (processingId.value = null),
  })
}
</script>

<template>
  <Layout :title="__('Moderation nav track suggestions')">
    <div class="space-y-6">
      <div v-if="page.props.flash?.success" class="rounded-xl border border-emerald-500/30 bg-emerald-500/10 px-4 py-3 text-sm text-emerald-300">
        {{ page.props.flash.success }}
      </div>
      <div v-for="(message, field) in errors" :key="field" class="rounded-xl border border-red-500/30 bg-red-500/10 px-4 py-3 text-sm text-red-300">
        {{ message }}
      </div>

      <p class="text-sm text-white/55">{{ __('Track suggestions intro') }}</p>

      <div class="flex flex-wrap gap-2">
        <button v-for="item in tabs" :key="item.key" type="button" class="rounded-xl border px-4 py-2 text-sm transition" :class="tab === item.key ? 'border-brand-accent/40 bg-brand-accent/10 font-semibold text-brand-accent' : 'border-white/10 text-white/60 hover:text-white'" @click="tab = item.key">
          {{ __(item.label) }}
          <span v-if="counts[item.key]" class="ml-1 rounded-full bg-white/10 px-2 py-0.5 text-xs">{{ counts[item.key] }}</span>
        </button>
      </div>

      <div class="flex flex-col gap-3 md:flex-row">
        <select v-model="roomId" class="rounded-xl border border-white/10 bg-black/30 px-3 py-2.5 text-sm text-white focus:border-brand-primary/50 focus:outline-none">
          <option value="">{{ __('Track suggestions all rooms') }}</option>
          <option v-for="room in rooms" :key="room.id" :value="room.id">{{ room.name }}</option>
        </select>
        <input v-model="search" type="search" :placeholder="__('Search')" class="flex-1 rounded-xl border border-white/10 bg-black/30 px-4 py-2.5 text-white placeholder-white/35 focus:border-brand-primary/50 focus:outline-none" />
      </div>

      <div v-if="suggestions.data.length === 0" class="rounded-xl border border-dashed border-white/10 px-6 py-12 text-center text-white/55">
        {{ __('Track suggestions empty') }}
      </div>

      <ul v-else class="space-y-3">
        <SuggestionCard v-for="suggestion in suggestions.data" :key="suggestion.id" :suggestion="suggestion" :history="tab === 'history'" :processing="processingId === suggestion.id" :playlists="roomPlaylists(suggestion)" :search-url="route('moderation.suggestions.search')" @action="(action, data) => act(suggestion, action, data)" />
      </ul>

      <Pagination v-if="suggestions.links?.length > 3" :links="suggestions.links" />
    </div>
  </Layout>
</template>
