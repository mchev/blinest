<script setup>
import { computed, ref, watch } from 'vue'
import { Link, usePage, useForm } from '@inertiajs/vue3'
import axios from 'axios'
import { useTranslate } from '@/composables/useTranslate'
import TextInput from '@/Components/TextInput.vue'
import LoadingButton from '@/Components/LoadingButton.vue'

const props = defineProps({
  room: {
    type: Object,
    required: true,
  },
  modal: {
    type: Boolean,
    default: false,
  },
  /** The edit page's form: the options are saved with the rest of the room, by the page's own save bar. */
  form: {
    type: Object,
    default: null,
  },
})

const emit = defineEmits(['close'])

const __ = useTranslate()
const user = usePage().props.auth.user

const form =
  props.form ??
  useForm({
    is_featured: Boolean(props.room.is_featured),
    is_chat_active: Boolean(props.room.is_chat_active),
    is_autostart: Boolean(props.room.is_autostart),
    is_random: Boolean(props.room.is_random),
    has_player_levels: Boolean(props.room.has_player_levels),
    /** Assisted answer types, main one first: null until loaded, which keeps the room's choice. */
    player_level_answer_types: null,
    color: props.room.color,
    has_password: props.room.password ? true : false,
    password: props.room.password,
    tracks_by_round: props.room.tracks_by_round,
    track_duration: props.room.track_duration,
    pause_between_tracks: props.room.pause_between_tracks,
    pause_between_rounds: props.room.pause_between_rounds,
  })

/** Player levels: the answer types the room's tracks have, to choose which ones get the assists. */
const answerTypes = ref([])
const answerTypesStatus = ref('idle')
const mainAnswerType = ref(null)
const secondAnswerType = ref(null)

const loadAnswerTypes = async () => {
  if (answerTypesStatus.value !== 'idle' && answerTypesStatus.value !== 'error') {
    return
  }

  answerTypesStatus.value = 'loading'

  try {
    const { data } = await axios.get(route('rooms.player-level-answer-types', props.room.id))
    answerTypes.value = data.available
    mainAnswerType.value = data.selected[0] ?? data.available[0]?.id ?? null
    secondAnswerType.value = data.selected[1] ?? null

    // The room's current choice, not a change: the edit page's save bar stays hidden.
    if (mainAnswerType.value) {
      const current = secondAnswerType.value ? [mainAnswerType.value, secondAnswerType.value] : [mainAnswerType.value]
      form.player_level_answer_types = current
      form.defaults('player_level_answer_types', current)
    }

    answerTypesStatus.value = 'loaded'
  } catch {
    answerTypesStatus.value = 'error'
  }
}

const answerTypeLabel = (type) => `${__(type.name)} · ${__(type.tracks === 1 ? ':count track' : ':count tracks', { count: type.tracks })}`

watch(
  () => form.has_player_levels,
  (enabled) => {
    if (enabled) {
      loadAnswerTypes()
    }
  },
  { immediate: true },
)

watch(mainAnswerType, (main) => {
  if (main === secondAnswerType.value) {
    secondAnswerType.value = null
  }
})

watch([mainAnswerType, secondAnswerType], ([main, second]) => {
  if (answerTypesStatus.value === 'loaded' && main) {
    form.player_level_answer_types = second ? [main, second] : [main]
  }
})

const update = () => {
  if (props.form) {
    return
  }

  form.put(route('rooms.options', props.room.id), {
    preserveScroll: true,
    onSuccess: () => emit('close'),
  })
}

/** The rhythm of a round: what each slider sets, its bounds and its unit. */
const timingSettings = [
  { key: 'tracks_by_round', label: 'Tracks by round', min: 1, max: 50, unit: '' },
  { key: 'track_duration', label: 'Track duration', min: 5, max: 30, unit: 's' },
  { key: 'pause_between_tracks', label: 'Pause between tracks', min: 0, max: 30, unit: 's' },
  { key: 'pause_between_rounds', label: 'Pause between rounds', min: 0, max: 60, unit: 's' },
]

/** On or off: each with a line on what it does. */
const switchSettings = computed(() => [...(user.admin ? [{ key: 'is_featured', label: 'Featured', description: 'Shown first on the home page.' }] : []), { key: 'is_chat_active', label: 'Chatbox', description: 'Players can chat during the game.' }, { key: 'is_random', label: 'Random', description: 'Tracks are drawn in random order, not in the order of the playlists.' }, { key: 'is_autostart', label: 'Autostart', description: 'A new round starts on its own after the previous one, while players are there.' }, { key: 'has_password', label: 'Password', description: 'Only players who have the password can join.' }, { key: 'has_player_levels', label: 'Player levels', description: 'Each player picks a level, with its own assists.' }])

/** How far the slider is filled, for its track colour. */
const sliderFill = (setting) => `${((Number(form[setting.key]) - setting.min) / (setting.max - setting.min)) * 100}%`
</script>
<template>
  <component :is="props.form ? 'div' : 'form'" id="optionsForm" class="space-y-8" @submit.prevent="update">
    <section>
      <h3 class="room-settings-heading">{{ __('Rhythm') }}</h3>
      <div class="grid gap-x-8 gap-y-6 sm:grid-cols-2">
        <div v-for="setting in timingSettings" :key="setting.key">
          <div class="mb-2.5 flex items-baseline justify-between gap-3">
            <label :for="`${setting.key}-range`" class="text-sm font-medium text-white/80">{{ __(setting.label) }}</label>
            <span class="room-settings-value"
              >{{ form[setting.key] }}<small v-if="setting.unit">{{ setting.unit }}</small></span
            >
          </div>
          <input :id="`${setting.key}-range`" v-model="form[setting.key]" type="range" :min="setting.min" :max="setting.max" step="1" class="room-settings-range" :style="{ '--fill': sliderFill(setting) }" />
          <div class="mt-1 flex justify-between text-[11px] text-white/35" aria-hidden="true">
            <span>{{ setting.min }}{{ setting.unit }}</span>
            <span>{{ setting.max }}{{ setting.unit }}</span>
          </div>
          <div v-if="form.errors[setting.key]" class="form-error">{{ form.errors[setting.key] }}</div>
        </div>
      </div>
    </section>

    <section>
      <h3 class="room-settings-heading">{{ __('Room Options') }}</h3>
      <div class="divide-y divide-white/5 overflow-hidden rounded-xl border border-white/10">
        <div v-for="setting in switchSettings" :key="setting.key">
          <label class="room-settings-switch-row">
            <span class="min-w-0 flex-1">
              <span class="block text-sm font-semibold text-white">{{ __(setting.label) }}</span>
              <span class="block text-xs text-white/50">{{ __(setting.description) }}</span>
            </span>
            <input v-model="form[setting.key]" type="checkbox" class="peer sr-only" />
            <span class="room-settings-switch" aria-hidden="true"></span>
          </label>

          <div v-if="setting.key === 'has_password' && form.has_password" class="px-4 pb-4">
            <TextInput v-model="form.password" :error="form.errors.password" type="password" autocomplete="new-password" :placeholder="__('Password')" :aria-label="__('Password')" />
          </div>

          <div v-if="setting.key === 'has_player_levels' && form.has_player_levels" class="space-y-3 px-4 pb-4" :aria-busy="answerTypesStatus === 'loading'">
            <p class="text-xs text-white/50">
              {{ __('Each player chooses a level that sets their assists (hint, first letters, multiple choice). An answer found without help scores in full. Applies from the next round.') }}
              <Link :href="route('docs.player-levels')" class="font-semibold text-brand-accent hover:text-brand-accent-light">{{ __('How the levels work') }}</Link>
            </p>
            <fieldset class="rounded-lg border border-white/10 bg-brand-midnight/40 p-3">
              <legend class="px-1 text-xs font-semibold uppercase tracking-wider text-white/60">{{ __('Answers with assists') }}</legend>
              <p class="mb-3 text-xs text-white/50">{{ __('First letters and the multiple choice only concern these answers. The main one gets its letters first, and is the only one to get them in Hard.') }}</p>

              <div v-if="answerTypesStatus === 'loading'" class="grid animate-pulse gap-3 sm:grid-cols-2" aria-hidden="true">
                <div class="h-16 rounded-lg bg-white/5"></div>
                <div class="h-16 rounded-lg bg-white/5"></div>
              </div>
              <p v-else-if="answerTypesStatus === 'error'" class="text-sm text-red-400">
                {{ __('The answer types could not be loaded: the room keeps its current choice.') }}
                <button type="button" class="ml-1 font-semibold underline" @click="loadAnswerTypes">{{ __('Retry') }}</button>
              </p>
              <div v-else-if="answerTypesStatus === 'loaded'" class="grid gap-3 sm:grid-cols-2">
                <div>
                  <label for="player-level-main-answer" class="form-label">{{ __('Main answer') }}:</label>
                  <select id="player-level-main-answer" v-model="mainAnswerType" class="form-select">
                    <option v-for="type in answerTypes" :key="type.id" :value="type.id">{{ answerTypeLabel(type) }}</option>
                  </select>
                </div>
                <div>
                  <label for="player-level-second-answer" class="form-label">{{ __('Second answer') }}:</label>
                  <select id="player-level-second-answer" v-model="secondAnswerType" class="form-select">
                    <option :value="null">{{ __('None') }}</option>
                    <option v-for="type in answerTypes" :key="type.id" :value="type.id" :disabled="type.id === mainAnswerType">{{ answerTypeLabel(type) }}</option>
                  </select>
                </div>
              </div>
              <div v-if="form.errors.player_level_answer_types || form.errors['player_level_answer_types.0'] || form.errors['player_level_answer_types.1']" class="form-error mt-2">
                {{ form.errors.player_level_answer_types || form.errors['player_level_answer_types.0'] || form.errors['player_level_answer_types.1'] }}
              </div>
            </fieldset>
          </div>
        </div>
      </div>
    </section>

    <div v-if="!props.form" class="flex justify-end gap-3">
      <button v-if="modal" type="button" class="rounded-lg px-4 py-2 text-sm text-white/70 transition-colors hover:bg-white/5 hover:text-white" @click="$emit('close')">
        {{ __('Close') }}
      </button>
      <LoadingButton :loading="form.processing" class="btn-primary" form="optionsForm" type="submit">
        {{ __('Update') }}
      </LoadingButton>
    </div>
  </component>
</template>
