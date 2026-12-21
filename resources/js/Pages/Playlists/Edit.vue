<script setup>
import { computed, ref } from 'vue'
import { router } from '@inertiajs/vue3'
import { Deferred, Link, useForm, usePage } from '@inertiajs/vue3'
import AppLayout from '@/Layouts/AppLayout.vue'
import Card from '@/Components/Card.vue'
import TextInput from '@/Components/TextInput.vue'
import TextareaInput from '@/Components/TextareaInput.vue'
import SelectInput from '@/Components/SelectInput.vue'
import LoadingButton from '@/Components/LoadingButton.vue'
import TrashedMessage from '@/Components/TrashedMessage.vue'
import TracksManager from '@/Components/Playlists/TracksManager.vue'
import SuggestionsPanel from '@/Components/Playlists/SuggestionsPanel.vue'
import ModeratorsManager from '@/Components/Playlists/ModeratorsManager.vue'
import RoomsList from '@/Components/Playlists/RoomsList.vue'
import ConfirmModal from '@/Components/ConfirmModal.vue'
import Icon from '@/Components/Icon.vue'

const props = defineProps({
  playlist: Object,
  filters: Object,
  answer_types: Object,
  tracks: Object,
  moderators: Object,
  suggestions: Object,
  can_manage_moderators: {
    type: Boolean,
    default: false,
  },
})

const form = useForm(props.playlist)

const actionableSuggestions = computed(() => (props.suggestions ? props.suggestions.counts.review + props.suggestions.counts.not_found + props.suggestions.counts.messages : 0))

const user = usePage().props.auth.user

const views = [
  { key: 'tracks', label: 'Tracks' },
  { key: 'suggestions', label: 'Playlist view suggestions' },
]

const view = ref(new URLSearchParams(usePage().url.split('?')[1] ?? '').get('view') === 'suggestions' ? 'suggestions' : 'tracks')

const showDeleteModal = ref(false)
const showRestoreModal = ref(false)

const update = () => {
  form.put(`/playlists/${props.playlist.id}`, {
    onSuccess: () => form.reset('password', 'photo'),
  })
}

const destroy = () => {
  showDeleteModal.value = true
}

const confirmDelete = () => {
  router.delete(`/playlists/${props.playlist.id}`)
}

const restore = () => {
  showRestoreModal.value = true
}

const confirmRestore = () => {
  router.put(`/playlists/${props.playlist.id}/restore`)
}
</script>
<template>
  <AppLayout>
    <!-- Header -->
    <div class="mb-6 flex w-full items-center justify-between gap-4">
      <nav>
        <Link :href="route('playlists')" class="text-neutral-400 transition-colors hover:text-neutral-200">
          {{ __('Playlists') }}
        </Link>
        <span class="mx-2 text-neutral-600">/</span>
        <span class="text-neutral-300">{{ form.name }}</span>
      </nav>
      <h1 class="flex-shrink-0 text-2xl font-bold text-neutral-100 lg:text-3xl">
        {{ form.name }}
      </h1>
    </div>

    <!-- Trashed Message -->
    <trashed-message v-if="playlist.deleted_at" class="mb-6" @restore="restore">
      {{ __('This playlist has been deleted') }}
    </trashed-message>

    <!-- Main Layout -->
    <div class="space-y-6 lg:flex lg:gap-6 lg:space-y-0">
      <!-- Main Content: Tracks Manager (first on mobile, left on desktop) -->
      <div class="min-w-0 flex-1">
        <div class="mb-4 flex gap-1 rounded-xl border border-white/10 bg-black/20 p-1" role="group" :aria-label="__('Playlist view label')">
          <button v-for="item in views" :key="item.key" type="button" class="flex flex-1 items-center justify-center gap-2 rounded-lg px-4 py-2.5 text-sm font-semibold transition-colors" :class="view === item.key ? 'bg-teal-400/15 text-teal-100' : 'text-neutral-300 hover:bg-white/5 hover:text-neutral-100'" :aria-pressed="view === item.key" @click="view = item.key">
            {{ __(item.label) }}
            <span v-if="item.key === 'suggestions' && actionableSuggestions" class="rounded-full bg-amber-400 px-2 py-0.5 text-xs font-bold tabular-nums text-neutral-950">{{ actionableSuggestions }}</span>
          </button>
        </div>

        <div v-show="view === 'tracks'">
          <TracksManager :playlist="playlist" :filters="filters" :tracks="tracks" :answer_types="answer_types" />
        </div>

        <div v-show="view === 'suggestions'">
          <Deferred data="suggestions">
            <template #fallback>
              <div class="space-y-3 rounded-xl border border-white/10 p-4" aria-hidden="true">
                <div class="h-4 w-48 animate-pulse rounded bg-white/10" />
                <div class="flex gap-2">
                  <div v-for="chip in 4" :key="chip" class="h-7 w-24 animate-pulse rounded-full bg-white/5" />
                </div>
                <div v-for="row in 3" :key="row" class="h-14 animate-pulse rounded-lg bg-white/5" />
              </div>
            </template>
            <SuggestionsPanel v-if="suggestions" :playlist-id="playlist.id" :suggestions="suggestions" />
          </Deferred>
        </div>
      </div>

      <!-- Sidebar: Settings & Info (second on mobile, right on desktop) -->
      <aside v-if="user.id === playlist.user_id" class="w-full flex-shrink-0 space-y-4 lg:w-80 lg:space-y-6 xl:w-96">
        <!-- Playlist Statistics Summary -->
        <Card>
          <template #header>
            <div>
              <h3 class="text-lg font-bold text-neutral-200">{{ __('Statistics') }}</h3>
              <p class="mt-0.5 text-sm text-neutral-200">{{ __('Playlist overview') }}</p>
            </div>
          </template>

          <div class="space-y-4 p-4 lg:p-5">
            <!-- Total Tracks -->
            <div class="flex items-center justify-between rounded-lg border border-neutral-700/50 bg-neutral-800/40 p-3">
              <div class="flex items-center gap-2">
                <Icon name="music" class="h-5 w-5 text-teal-400" />
                <span class="text-sm font-medium text-neutral-200">{{ __('Total tracks') }}</span>
              </div>
              <span class="text-lg font-bold text-neutral-100">{{ playlist.total_tracks || 0 }}</span>
            </div>

            <!-- Difficulty Distribution -->
            <div class="space-y-2">
              <h4 class="text-sm font-semibold uppercase tracking-wide text-neutral-200">{{ __('Difficulty distribution') }}</h4>
              <div class="space-y-2">
                <div v-for="(difficulty, key) in { Easy: 'Easy', Medium: 'Medium', Difficult: 'Difficult', Expert: 'Expert' }" :key="key">
                  <div class="mb-1 flex items-center justify-between text-sm">
                    <span class="font-medium text-neutral-200">{{ __(difficulty) }}</span>
                    <span class="font-medium text-neutral-100">
                      {{ playlist.difficulties[difficulty] || 0 }}
                      <span class="text-neutral-300"> ({{ playlist.total_tracks > 0 ? Math.round(((playlist.difficulties[difficulty] || 0) / playlist.total_tracks) * 100) : 0 }}%) </span>
                    </span>
                  </div>
                  <div class="h-2 overflow-hidden rounded-full bg-neutral-800">
                    <div
                      :class="{
                        'bg-teal-400': difficulty === 'Easy',
                        'bg-yellow-400': difficulty === 'Medium',
                        'bg-orange-400': difficulty === 'Difficult',
                        'bg-red-400': difficulty === 'Expert',
                      }"
                      class="h-full transition-all duration-300"
                      :style="{ width: playlist.total_tracks > 0 ? `${Math.round(((playlist.difficulties[difficulty] || 0) / playlist.total_tracks) * 100)}%` : '0%' }"
                    ></div>
                  </div>
                </div>
              </div>
            </div>
          </div>
        </Card>

        <!-- Playlist Settings Card -->
        <Card>
          <template #header>
            <div>
              <h3 class="text-lg font-bold text-neutral-200">{{ __('Playlist settings') }}</h3>
              <p class="mt-0.5 text-sm text-neutral-200">{{ __('Edit playlist information and transfer ownership') }}</p>
            </div>
          </template>

          <form id="playlistForm" class="space-y-5 p-4 lg:p-5" @submit.prevent="update">
            <!-- Title -->
            <div>
              <text-input v-model="form.name" :error="form.errors.name" class="w-full" :label="__('Title')" />
            </div>

            <!-- Description -->
            <div>
              <textarea-input v-model="form.description" :error="form.errors.description" class="w-full" :label="__('Description')" />
            </div>

            <!-- Owner Transfer -->
            <div class="rounded-lg border border-neutral-700/50 bg-neutral-800/40 p-3">
              <select-input v-model="form.user_id" :error="form.errors.user_id" class="mb-2 w-full" :label="__('Owner')">
                <option v-for="moderator in playlist.moderators" :key="moderator.id" :value="moderator.id">
                  {{ moderator.name }}
                </option>
              </select-input>
              <p class="text-sm leading-relaxed text-neutral-200">
                {{ __('Transfer the playlist management to a moderator') }}
              </p>
            </div>
          </form>

          <template #footer>
            <div class="flex items-center justify-between gap-3">
              <button v-if="!playlist.deleted_at" class="flex items-center gap-1.5 rounded-lg px-3 py-1.5 text-sm font-medium text-red-400 transition-all hover:bg-red-500/10 hover:text-red-300" tabindex="-1" type="button" @click="destroy">
                <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" class="h-4 w-4">
                  <path stroke-linecap="round" stroke-linejoin="round" d="M14.74 9l-.346 9m-4.788 0L9.26 9m9.968-3.21c.342.052.682.107 1.022.166m-1.022-.165L18.16 19.673a2.25 2.25 0 01-2.244 2.077H8.084a2.25 2.25 0 01-2.244-2.077L4.772 5.79m14.456 0a48.108 48.108 0 00-3.478-.397m-12 .562c.34-.059.68-.114 1.022-.165m0 0a48.11 48.11 0 013.478-.397m7.5 0v-.916c0-1.18-.91-2.164-2.09-2.201a51.964 51.964 0 00-3.32 0c-1.18.037-2.09 1.022-2.09 2.201v.916m7.5 0a48.667 48.667 0 00-7.5 0" />
                </svg>
                {{ __('Delete') }}
              </button>
              <loading-button :loading="form.processing" class="btn-primary px-4 py-2 text-sm font-medium" form="playlistForm" type="submit">
                {{ __('Update') }}
              </loading-button>
            </div>
          </template>
        </Card>

        <!-- Moderators Manager -->
        <ModeratorsManager :playlist="playlist" :can-manage="can_manage_moderators" />

        <!-- Rooms List -->
        <RoomsList :playlist="playlist" />
      </aside>
    </div>

    <!-- Delete Confirmation Modal -->
    <ConfirmModal :show="showDeleteModal" :title="__('Delete playlist')" :message="__('Are you sure you want to delete this playlist? This action cannot be undone.')" :confirm-text="__('Delete')" :cancel-text="__('Cancel')" variant="danger" @close="showDeleteModal = false" @confirm="confirmDelete" />

    <!-- Restore Confirmation Modal -->
    <ConfirmModal :show="showRestoreModal" :title="__('Restore playlist')" :message="__('Are you sure you want to restore this playlist?')" :confirm-text="__('Restore')" :cancel-text="__('Cancel')" variant="info" @close="showRestoreModal = false" @confirm="confirmRestore" />
  </AppLayout>
</template>
