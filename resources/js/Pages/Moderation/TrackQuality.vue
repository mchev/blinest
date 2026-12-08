<script setup>
import { ref } from 'vue'
import { router, usePage } from '@inertiajs/vue3'
import Layout from './Layout.vue'
import Pagination from '@/Components/Pagination.vue'
import { useTranslate } from '@/composables/useTranslate'
import { downvoteReasonLabel } from '@/utils/downvoteReasons'

defineProps({
  tracks: { type: Object, required: true },
  thresholds: { type: Object, default: () => ({}) },
})

const page = usePage()
const translate = useTranslate()
const processingId = ref(null)

const difficulties = ['Easy', 'Medium', 'Difficult', 'Expert']

const dismiss = (track) => {
  processingId.value = track.id
  router.post(route('moderation.track-quality.dismiss', track.id), {}, { preserveScroll: true, onFinish: () => (processingId.value = null) })
}

const destroy = (track) => {
  if (!confirm(translate('Track quality delete confirm', { name: `${track.artist} - ${track.title}` }))) {
    return
  }

  processingId.value = track.id
  router.delete(route('moderation.track-quality.destroy', track.id), { preserveScroll: true, onFinish: () => (processingId.value = null) })
}

const percent = (value) => `${Math.round(value * 100)}%`
</script>

<template>
  <Layout :title="__('Moderation nav track quality')">
    <div class="space-y-6">
      <div v-if="page.props.flash?.success" class="rounded-xl border border-emerald-500/30 bg-emerald-500/10 px-4 py-3 text-sm text-emerald-300">
        {{ page.props.flash.success }}
      </div>

      <p class="text-sm text-white/55">
        {{ __('Track quality intro', { downvotes: thresholds.min_reason_downvotes, rate: percent(thresholds.min_find_rate ?? 0), players: thresholds.min_players }) }}
      </p>

      <div v-if="tracks.data.length === 0" class="rounded-xl border border-dashed border-white/10 px-6 py-12 text-center text-white/55">
        {{ __('Track quality empty') }}
      </div>

      <ul v-else class="space-y-3">
        <li v-for="track in tracks.data" :key="track.id" class="flex flex-col gap-4 rounded-xl border border-white/10 bg-black/20 p-4 lg:flex-row lg:items-center">
          <img v-if="track.artwork_url" :src="track.artwork_url" :alt="track.title" class="h-14 w-14 shrink-0 rounded-lg border border-white/10 object-cover" />
          <div class="min-w-0 flex-1 space-y-1">
            <p class="truncate font-semibold text-white">{{ track.artist }} — {{ track.title }}</p>
            <p class="text-xs text-white/45">
              {{ track.playlist?.name }}
              <template v-if="track.find_rate !== null"> · {{ __('Track quality find rate', { rate: percent(track.find_rate), players: track.stat_players }) }}</template>
              · {{ __(difficulties[track.dificulty] ?? 'Easy') }}
            </p>
            <div class="flex flex-wrap gap-2 text-xs">
              <span v-for="(value, flag) in track.flags" :key="flag" class="rounded-full border border-amber-500/30 px-2 py-0.5 text-amber-300">
                {{ flag === 'low_find_rate' ? __('Track quality flag low_find_rate') : __('Track quality flag downvotes', { reason: __(downvoteReasonLabel(flag)), count: value }) }}
              </span>
              <a v-if="track.track_url" :href="track.track_url" target="_blank" rel="noopener" class="text-brand-secondary hover:underline">{{ __('Listen') }} ↗</a>
            </div>
            <ul v-if="track.comments?.length" class="mt-2 space-y-1">
              <li v-for="(entry, index) in track.comments" :key="index" class="rounded-md border-l-2 border-amber-400/50 bg-white/5 px-2 py-1 text-xs text-white/80">
                <span class="font-semibold text-amber-200">{{ __(downvoteReasonLabel(entry.reason)) }} :</span> {{ entry.comment }}
              </li>
            </ul>
          </div>
          <div class="flex shrink-0 gap-2">
            <button type="button" class="rounded-lg border border-white/10 px-3 py-1.5 text-xs text-white/75 hover:text-white" :disabled="processingId === track.id" @click="dismiss(track)">{{ __('Track quality keep') }}</button>
            <button type="button" class="rounded-lg border border-red-500/30 px-3 py-1.5 text-xs text-red-300 hover:bg-red-500/10" :disabled="processingId === track.id" @click="destroy(track)">{{ __('Delete') }}</button>
          </div>
        </li>
      </ul>

      <Pagination v-if="tracks.links?.length > 3" :links="tracks.links" />
    </div>
  </Layout>
</template>
