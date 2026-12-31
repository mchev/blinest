<script setup>
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue'
import { Link, router, useForm, usePage } from '@inertiajs/vue3'
import AppLayout from '@/Layouts/AppLayout.vue'
import Card from '@/Components/Card.vue'
import ConfirmModal from '@/Components/ConfirmModal.vue'
import FileInput from '@/Components/FileInput.vue'
import LoadingButton from '@/Components/LoadingButton.vue'
import SelectInput from '@/Components/SelectInput.vue'
import TextInput from '@/Components/TextInput.vue'
import TextareaInput from '@/Components/TextareaInput.vue'
import Tip from '@/Components/Tip.vue'
import ModeratorsManager from '@/Components/Rooms/ModeratorsManager.vue'
import PlaylistsManager from '@/Components/Rooms/PlaylistsManager.vue'
import EditOptionsForm from './partials/EditOptionsForm.vue'
import { useTranslate } from '@/composables/useTranslate'

const props = defineProps({
  room: Object,
  categories: Array,
  /** The owner or an administrator: playlists, moderators and deletion. */
  can_manage: Boolean,
  /** The room's playlists this player moderates without owning them. */
  leavable_playlists: {
    type: Array,
    default: () => [],
  },
})

const __ = useTranslate()
const user = usePage().props.auth.user

/** The room and its game options, saved together by the save bar. */
const form = useForm({
  name: props.room.name,
  description: props.room.description,
  category_id: props.room.category_id,
  photo: null,
  is_featured: Boolean(props.room.is_featured),
  is_chat_active: Boolean(props.room.is_chat_active),
  is_autostart: Boolean(props.room.is_autostart),
  is_random: Boolean(props.room.is_random),
  has_player_levels: Boolean(props.room.has_player_levels),
  player_level_answer_types: null,
  color: props.room.color,
  has_password: Boolean(props.room.password),
  password: props.room.password,
  tracks_by_round: props.room.tracks_by_round,
  track_duration: props.room.track_duration,
  pause_between_tracks: props.room.pause_between_tracks,
  pause_between_rounds: props.room.pause_between_rounds,
})

const sections = computed(() => [{ id: 'room-general', label: __('General') }, { id: 'room-game', label: __('Game') }, ...(props.can_manage ? [{ id: 'room-playlists', label: __('Playlists') }] : []), { id: 'room-moderators', label: __('Moderators') }, ...(props.can_manage ? [{ id: 'room-danger', label: __('Danger zone') }] : [])])

const totalTracks = computed(() => (props.room.playlists ?? []).reduce((sum, playlist) => sum + (playlist.tracks_count ?? 0), 0))

/** The section in view, highlighted in the menu. */
const activeSection = ref('room-general')
let sectionObserver = null

const observeSections = () => {
  sectionObserver = new IntersectionObserver(
    (entries) => {
      const visible = entries.filter((entry) => entry.isIntersecting).sort((a, b) => a.boundingClientRect.top - b.boundingClientRect.top)

      if (visible.length) {
        activeSection.value = visible[0].target.id
      }
    },
    { rootMargin: '-20% 0px -60% 0px' },
  )

  sections.value.forEach((section) => {
    const element = document.getElementById(section.id)

    if (element) {
      sectionObserver.observe(element)
    }
  })
}

const canChangePicture = computed(() => props.room.is_pro || props.room.is_public || user.can.changeRoomPicture)
const photoPreview = ref(null)

watch(
  () => form.photo,
  (file) => {
    if (photoPreview.value) {
      URL.revokeObjectURL(photoPreview.value)
    }

    photoPreview.value = file ? URL.createObjectURL(file) : null
  },
)

const save = () => {
  form
    .transform((data) => ({ ...data, _method: 'put' }))
    .post(route('rooms.update', props.room.id), {
      only: ['room', 'flash'],
      preserveScroll: true,
      onSuccess: () => {
        form.photo = null
        form.defaults()
      },
    })
}

const discard = () => {
  form.reset()
  form.clearErrors()
}

const removePicture = () => {
  router.delete(route('rooms.picture.delete', props.room.id), { only: ['room', 'flash'], preserveScroll: true })
}

const showDeleteModal = ref(false)

const deleteRoom = () => {
  router.delete(route('rooms.destroy', props.room.id), {
    onFinish: () => (showDeleteModal.value = false),
  })
}

/** Unsaved changes: ask before leaving the page. */
const confirmLeaving = (event) => {
  const visit = event.detail.visit

  if (!form.isDirty || form.processing || visit.method !== 'get' || visit.only.length) {
    return true
  }

  return window.confirm(__('You have unsaved changes. Leave the page anyway?'))
}

const warnBeforeUnload = (event) => {
  if (form.isDirty) {
    event.preventDefault()
  }
}

let removeNavigationGuard = null

onMounted(() => {
  removeNavigationGuard = router.on('before', confirmLeaving)
  observeSections()
  window.addEventListener('beforeunload', warnBeforeUnload)
})

onBeforeUnmount(() => {
  removeNavigationGuard?.()
  sectionObserver?.disconnect()
  window.removeEventListener('beforeunload', warnBeforeUnload)

  if (photoPreview.value) {
    URL.revokeObjectURL(photoPreview.value)
  }
})
</script>

<template>
  <AppLayout>
    <div class="mx-auto max-w-6xl pb-52 md:pb-28">
      <header class="mb-6 flex flex-wrap items-center gap-4">
        <img :src="photoPreview ?? room.photo" class="h-16 w-16 shrink-0 rounded-2xl object-cover shadow-lg ring-1 ring-white/10" alt="" />
        <div class="min-w-0 flex-1">
          <Link :href="route('rooms.index')" class="text-xs font-semibold uppercase tracking-[0.18em] text-brand-secondary hover:text-white">{{ __('Rooms') }}</Link>
          <h1 class="truncate text-2xl font-bold sm:text-3xl">{{ room.name }}</h1>
          <ul class="mt-1.5 flex flex-wrap gap-1.5 text-xs" :aria-label="__('Room summary')">
            <li class="rounded-full bg-white/5 px-2.5 py-0.5 text-white/70 ring-1 ring-white/10">{{ room.is_public ? __('Public') : __('Private') }}</li>
            <li v-if="room.password" class="rounded-full bg-white/5 px-2.5 py-0.5 text-white/70 ring-1 ring-white/10">{{ __('Password') }}</li>
            <li class="rounded-full bg-white/5 px-2.5 py-0.5 text-white/70 ring-1 ring-white/10">{{ __(':count tracks', { count: totalTracks }) }}</li>
          </ul>
        </div>
        <Link class="btn-primary" :href="route('rooms.show', room.slug)">{{ __('Play') }}</Link>
      </header>

      <div class="lg:grid lg:grid-cols-[12rem_minmax(0,1fr)] lg:gap-8">
        <nav class="room-edit-nav" :aria-label="__('Sections')">
          <ul class="room-edit-nav__list">
            <li v-for="section in sections" :key="section.id">
              <a :href="`#${section.id}`" class="room-edit-nav__link" :class="{ 'room-edit-nav__link--active': activeSection === section.id }" :aria-current="activeSection === section.id ? 'location' : undefined">{{ section.label }}</a>
            </li>
          </ul>
        </nav>

        <div class="space-y-6">
          <form id="room-edit-form" class="space-y-6" @submit.prevent="save">
            <section id="room-general" class="scroll-mt-24">
              <Card>
                <template #header>
                  <div>
                    <h2 class="text-lg font-bold">{{ __('General') }}</h2>
                    <p class="text-sm text-white/50">{{ __('How the room appears in the list of rooms.') }}</p>
                  </div>
                </template>

                <div class="grid gap-5 md:grid-cols-[minmax(0,1fr)_12rem]">
                  <div class="space-y-5">
                    <TextInput v-model="form.name" :error="form.errors.name" :label="__('Name')" maxlength="25" />
                    <TextareaInput v-model="form.description" :error="form.errors.description" :label="__('Description')" />
                    <SelectInput v-model="form.category_id" :error="form.errors.category_id" :label="__('Category')">
                      <option v-for="category in categories" :key="category.id" :value="category.id">{{ category.name }}</option>
                    </SelectInput>
                  </div>

                  <div class="space-y-3">
                    <p class="form-label">{{ __('Photo') }}:</p>
                    <img :src="photoPreview ?? room.photo" class="aspect-square w-full rounded-2xl object-cover shadow-lg ring-1 ring-white/10" :alt="room.name" />
                    <template v-if="canChangePicture">
                      <FileInput v-model="form.photo" :error="form.errors.photo" accept="image/*" />
                      <button v-if="room.photo_path && !form.photo" type="button" class="text-sm text-red-400 hover:underline" @click="removePicture">{{ __('Remove image') }}</button>
                    </template>
                    <Tip v-else class="!mb-0 !text-xs">{{ __('In order to change room picture, you need to have a minimum of three months of seniority and a total score above two thousand') }}</Tip>
                  </div>
                </div>
              </Card>
            </section>

            <section id="room-game" class="scroll-mt-24">
              <Card>
                <template #header>
                  <div>
                    <h2 class="text-lg font-bold">{{ __('Game') }}</h2>
                    <p class="text-sm text-white/50">{{ __('The rhythm of the rounds and what players can do.') }}</p>
                  </div>
                </template>
                <EditOptionsForm :room="room" :form="form" />
              </Card>
            </section>
          </form>

          <section v-if="can_manage" id="room-playlists" class="scroll-mt-24"><PlaylistsManager :room="room" /></section>

          <section id="room-moderators" class="scroll-mt-24"><ModeratorsManager :room="room" :can-manage="can_manage" :leavable-playlists="leavable_playlists" /></section>

          <section v-if="can_manage && !room.deleted_at" id="room-danger" class="scroll-mt-24">
            <Card class="border-red-500/30">
              <template #header>
                <h2 class="text-xl font-bold text-red-400">{{ __('Danger zone') }}</h2>
              </template>
              <div class="flex flex-wrap items-center justify-between gap-4">
                <p class="text-sm text-white/60">{{ __('Deleting the room removes it for every player. Its playlists are kept.') }}</p>
                <button type="button" class="rounded-lg border border-red-500/50 px-4 py-2 text-sm font-semibold text-red-400 transition-colors hover:bg-red-500/10" @click="showDeleteModal = true">{{ __('Delete the room') }}</button>
              </div>
            </Card>
          </section>
        </div>
      </div>
    </div>

    <Transition enter-from-class="translate-y-full opacity-0" enter-active-class="transition duration-200" leave-to-class="translate-y-full opacity-0" leave-active-class="transition duration-150">
      <div v-if="form.isDirty || form.hasErrors" class="fixed inset-x-0 bottom-[calc(88px+env(safe-area-inset-bottom))] z-40 md:bottom-0 border-t border-white/10 bg-brand-deep/95 backdrop-blur" role="region" :aria-label="__('Unsaved changes')">
        <div class="mx-auto flex max-w-6xl flex-wrap items-center gap-3 px-4 py-3">
          <p class="flex-1 text-sm" :class="form.hasErrors ? 'text-red-400' : 'text-white/80'">
            {{ form.hasErrors ? __('Some fields need fixing.') : __('You have unsaved changes.') }}
          </p>
          <button type="button" class="rounded-lg px-4 py-2 text-sm text-white/70 hover:bg-white/5 hover:text-white" :disabled="form.processing" @click="discard">{{ __('Discard') }}</button>
          <LoadingButton :loading="form.processing" class="btn-primary" form="room-edit-form" type="submit">{{ __('Save') }}</LoadingButton>
        </div>
      </div>
    </Transition>

    <ConfirmModal :show="showDeleteModal" :title="__('Delete the room')" :message="__('Are you sure you want to delete this room? Players will no longer be able to join it.')" :confirm-text="__('Delete')" :cancel-text="__('Cancel')" variant="danger" @close="showDeleteModal = false" @confirm="deleteRoom" />
  </AppLayout>
</template>
