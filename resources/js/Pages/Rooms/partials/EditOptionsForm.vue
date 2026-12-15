<script setup>
import { ref, watch } from 'vue'
import { Link, usePage, useForm } from '@inertiajs/vue3'
import axios from 'axios'
import { useTranslate } from '@/composables/useTranslate'
import TextInput from '@/Components/TextInput.vue'
import CheckboxInput from '@/Components/CheckboxInput.vue'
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
})

const emit = defineEmits(['close'])

const __ = useTranslate()
const user = usePage().props.auth.user

const form = useForm({
  is_featured: props.room.is_featured,
  is_chat_active: props.room.is_chat_active,
  is_autostart: props.room.is_autostart,
  is_random: props.room.is_random,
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
  form.put(route('rooms.options', props.room.id), {
    preserveScroll: true,
    onSuccess: () => emit('close'),
  })
}
</script>
<template>
  <form @submit.prevent="update" id="optionsForm" class="space-y-6">
    <!-- Track Settings Section -->
    <div class="rounded-lg border border-neutral-700 bg-neutral-800/50 p-5 shadow-md">
      <h3 class="mb-4 text-lg font-semibold text-purple-400">{{ __('Track Settings') }}</h3>

      <div class="space-y-5">
        <!-- Tracks by round -->
        <div>
          <div class="mb-2 flex justify-between">
            <label for="tracks_by_round-range" class="text-sm font-medium text-neutral-300">
              {{ __('Tracks by round') }}
            </label>
            <span class="rounded bg-purple-900/50 px-2 py-0.5 text-xs font-bold text-purple-300">
              {{ form.tracks_by_round }}
            </span>
          </div>
          <div class="relative">
            <input id="tracks_by_round-range" type="range" min="1" max="50" v-model="form.tracks_by_round" :error="form.errors.tracks_by_round" step="1" class="h-2 w-full cursor-pointer appearance-none rounded-lg bg-neutral-700 accent-purple-500" />
            <div class="absolute -bottom-4 left-0 text-xs text-neutral-500">1</div>
            <div class="absolute -bottom-4 right-0 text-xs text-neutral-500">50</div>
          </div>
        </div>

        <!-- Track duration -->
        <div class="mt-8">
          <div class="mb-2 flex justify-between">
            <label for="track_duration-range" class="text-sm font-medium text-neutral-300">
              {{ __('Track duration') }}
            </label>
            <span class="rounded bg-purple-900/50 px-2 py-0.5 text-xs font-bold text-purple-300"> {{ form.track_duration }} {{ __('seconds') }} </span>
          </div>
          <div class="relative">
            <input id="track_duration-range" type="range" min="5" max="30" v-model="form.track_duration" :error="form.errors.track_duration" step="1" class="h-2 w-full cursor-pointer appearance-none rounded-lg bg-neutral-700 accent-purple-500" />
            <div class="absolute -bottom-4 left-0 text-xs text-neutral-500">5s</div>
            <div class="absolute -bottom-4 right-0 text-xs text-neutral-500">30s</div>
          </div>
        </div>

        <!-- Pause between tracks -->
        <div class="mt-8">
          <div class="mb-2 flex justify-between">
            <label for="pause_between_tracks-range" class="text-sm font-medium text-neutral-300">
              {{ __('Pause between tracks') }}
            </label>
            <span class="rounded bg-purple-900/50 px-2 py-0.5 text-xs font-bold text-purple-300"> {{ form.pause_between_tracks }} {{ __('seconds') }} </span>
          </div>
          <div class="relative">
            <input id="pause_between_tracks-range" type="range" min="0" max="30" v-model="form.pause_between_tracks" :error="form.errors.pause_between_tracks" step="1" class="h-2 w-full cursor-pointer appearance-none rounded-lg bg-neutral-700 accent-purple-500" />
            <div class="absolute -bottom-4 left-0 text-xs text-neutral-500">0s</div>
            <div class="absolute -bottom-4 right-0 text-xs text-neutral-500">30s</div>
          </div>
        </div>

        <!-- Pause between rounds -->
        <div class="mt-8">
          <div class="mb-2 flex justify-between">
            <label for="pause_between_rounds-range" class="text-sm font-medium text-neutral-300">
              {{ __('Pause between rounds') }}
            </label>
            <span class="rounded bg-purple-900/50 px-2 py-0.5 text-xs font-bold text-purple-300"> {{ form.pause_between_rounds }} {{ __('seconds') }} </span>
          </div>
          <div class="relative">
            <input id="pause_between_rounds-range" type="range" min="0" max="60" v-model="form.pause_between_rounds" :error="form.errors.pause_between_rounds" step="1" class="h-2 w-full cursor-pointer appearance-none rounded-lg bg-neutral-700 accent-purple-500" />
            <div class="absolute -bottom-4 left-0 text-xs text-neutral-500">0s</div>
            <div class="absolute -bottom-4 right-0 text-xs text-neutral-500">60s</div>
          </div>
        </div>
      </div>
    </div>

    <!-- Room Options Section -->
    <div class="rounded-lg border border-neutral-700 bg-neutral-800/50 p-5 shadow-md">
      <h3 class="mb-4 text-lg font-semibold text-purple-400">{{ __('Room Options') }}</h3>

      <div class="grid grid-cols-1 gap-4 md:grid-cols-2">
        <CheckboxInput v-if="user.admin" v-model="form.is_featured" :error="form.errors.is_featured" :label="__('Featured')" class="rounded-lg bg-neutral-700/50 p-3 transition-colors duration-200 hover:bg-neutral-700" />
        <CheckboxInput v-model="form.is_chat_active" :error="form.errors.is_chat_active" :label="__('Chatbox')" class="rounded-lg bg-neutral-700/50 p-3 transition-colors duration-200 hover:bg-neutral-700" />
        <CheckboxInput v-model="form.is_random" :error="form.errors.is_random" :label="__('Random')" class="rounded-lg bg-neutral-700/50 p-3 transition-colors duration-200 hover:bg-neutral-700" />
        <CheckboxInput v-model="form.is_autostart" :error="form.errors.is_autostart" :label="__('Autostart')" class="rounded-lg bg-neutral-700/50 p-3 transition-colors duration-200 hover:bg-neutral-700" />
        <CheckboxInput v-model="form.has_password" :label="__('Password')" class="rounded-lg bg-neutral-700/50 p-3 transition-colors duration-200 hover:bg-neutral-700" />
        <CheckboxInput v-model="form.has_player_levels" :error="form.errors.has_player_levels" :label="__('Player levels')" class="rounded-lg bg-neutral-700/50 p-3 transition-colors duration-200 hover:bg-neutral-700" />
      </div>

      <p v-if="form.has_player_levels" class="mt-3 text-sm text-neutral-400">
        {{ __('Each player chooses a level that sets their assists (hint, first letters, multiple choice). An answer found without help scores in full. Applies from the next round.') }}
        <Link :href="route('docs.player-levels')" class="font-semibold text-brand-accent hover:text-brand-accent-light">{{ __('How the levels work') }}</Link>
      </p>

      <fieldset v-if="form.has_player_levels" class="mt-4 rounded-lg border border-neutral-700 bg-neutral-900/40 p-4" :aria-busy="answerTypesStatus === 'loading'">
        <legend class="px-1 text-sm font-semibold text-neutral-200">{{ __('Answers with assists') }}</legend>
        <p class="mb-3 text-sm text-neutral-400">{{ __('First letters and the multiple choice only concern these answers. The main one gets its letters first, and is the only one to get them in Hard.') }}</p>

        <div v-if="answerTypesStatus === 'loading'" class="grid animate-pulse gap-3 sm:grid-cols-2" aria-hidden="true">
          <div class="h-16 rounded-lg bg-neutral-700/50"></div>
          <div class="h-16 rounded-lg bg-neutral-700/50"></div>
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

      <div class="mt-4" v-show="form.has_password">
        <TextInput v-model="form.password" :error="form.errors.password" type="password" autocomplete="new-password" :label="__('Password')" class="rounded-lg bg-neutral-700/50" />
      </div>
    </div>

    <!-- Form Actions -->
    <div class="flex justify-end gap-3 pt-2">
      <button v-if="modal" @click="$emit('close')" class="rounded-lg border border-neutral-600 bg-neutral-800 px-4 py-2 text-neutral-300 transition-colors duration-200 hover:bg-neutral-700" type="button">
        {{ __('Close') }}
      </button>
      <LoadingButton :loading="form.processing" class="rounded-lg bg-gradient-to-r from-purple-600 to-purple-700 px-4 py-2 font-medium text-white transition-all duration-200 hover:from-purple-500 hover:to-purple-600" form="optionsForm" type="submit">
        {{ __('Update') }}
      </LoadingButton>
    </div>
  </form>
</template>
