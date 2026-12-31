<script setup>
import AdminLayout from '@/Layouts/AdminLayout.vue'
import { router, usePage } from '@inertiajs/vue3'
import { ref, computed } from 'vue'

const props = defineProps({
  diskSpace: {
    type: String,
    required: true,
  },
  cacheDriver: {
    type: String,
    required: true,
  },
  holidayMode: {
    type: String,
    required: true,
  },
  holidayModeActive: {
    type: Boolean,
    required: true,
  },
})

const holidayModeOptions = [
  { value: 'auto', label: 'Automatique', description: 'Du 1er décembre au 6 janvier, avec le thème Nouvel An à partir du 31 décembre' },
  { value: 'on', label: 'Activé', description: 'Toute l’année, jusqu’à désactivation' },
  { value: 'off', label: 'Désactivé', description: 'Aucune décoration' },
]

const isSavingHolidayMode = ref(false)

const updateHolidayMode = (mode) => {
  isSavingHolidayMode.value = true
  router.put(
    route('admin.holiday-mode.update'),
    { mode },
    {
      preserveScroll: true,
      onFinish: () => (isSavingHolidayMode.value = false),
    },
  )
}

// Add loading state refs
const isLoadingClearRounds = ref(false)
const isLoadingCache = ref(false)
const isLoadingTop10 = ref(false)

// Add new ref for command outputs
const clearRoundsOutput = ref('')
const cacheOutput = ref('')
const top10Output = ref('')

const resetOutputs = () => {
  clearRoundsOutput.value = ''
  cacheOutput.value = ''
  top10Output.value = ''
}

const forceClearRounds = () => {
  isLoadingClearRounds.value = true
  resetOutputs()
  router.post(
    route('admin.force-clear-rounds'),
    {},
    {
      only: ['flash'],
      onSuccess: () => {
        clearRoundsOutput.value = computed(() => usePage().props.flash.message)
      },
      onFinish: () => (isLoadingClearRounds.value = false),
      preserveScroll: true,
    },
  )
}

const clearCache = () => {
  isLoadingCache.value = true
  resetOutputs()
  router.post(
    route('admin.clear-cache'),
    {},
    {
      only: ['flash'],
      onSuccess: () => {
        cacheOutput.value = computed(() => usePage().props.flash.message)
      },
      onFinish: () => (isLoadingCache.value = false),
      preserveScroll: true,
    },
  )
}

const regenerateTop10 = () => {
  isLoadingTop10.value = true
  resetOutputs()
  router.post(
    route('admin.regenerate-top-10'),
    {},
    {
      only: ['flash'],
      onSuccess: () => {
        top10Output.value = computed(() => usePage().props.flash.message)
      },
      onFinish: () => (isLoadingTop10.value = false),
      preserveScroll: true,
    },
  )
}
</script>
<template>
  <AdminLayout>
    <section class="space-y-8">
      <h2 class="text-2xl font-bold">Apparence</h2>

      <div class="grid grid-cols-3 gap-8 border-b border-gray-200 pb-8">
        <div class="prose col-span-1 dark:prose-invert">
          <h3>Mode fêtes de fin d'année</h3>
          <p>Ajoute de petits tas de neige sur le « B » du logo et sur l'avatar du menu utilisateur, et une neige légère sur la page d'accueil. Du 31 décembre au 6 janvier, le Nouvel An prend le relais : étoiles dorées sur le logo, chapeau de fête sur l'avatar et confettis sur la page d'accueil. Les joueurs peuvent couper l'animation depuis la barre latérale, et elle n'apparaît pas pour ceux qui ont demandé à réduire les animations.</p>
        </div>
        <div class="col-span-2">
          <fieldset class="space-y-3" :disabled="isSavingHolidayMode">
            <legend class="sr-only">Mode fêtes de fin d'année</legend>
            <label v-for="option in holidayModeOptions" :key="option.value" class="flex cursor-pointer items-start gap-3 rounded border border-gray-200 p-3 dark:border-gray-700" :class="{ 'border-brand-primary ring-1 ring-brand-primary dark:border-brand-primary': holidayMode === option.value }">
              <input type="radio" name="holiday_mode" class="mt-1" :value="option.value" :checked="holidayMode === option.value" @change="updateHolidayMode(option.value)" />
              <span>
                <span class="block font-semibold">{{ option.label }}</span>
                <span class="block text-sm text-gray-500 dark:text-gray-400">{{ option.description }}</span>
              </span>
            </label>
          </fieldset>
          <p class="mt-4 text-sm">
            État actuel :
            <strong>{{ holidayModeActive ? 'décorations affichées' : 'décorations masquées' }}</strong>
          </p>
        </div>
      </div>

      <h2 class="text-2xl font-bold">Maintenance</h2>

      <div class="grid grid-cols-3 gap-8 border-b border-gray-200 pb-8">
        <div class="prose col-span-1 dark:prose-invert">
          <h3>Espace restant sur le disque</h3>
          <p>Affiche l'espace disque restant sur le serveur. Un espace disque insuffisant peut causer des problèmes de performance et de stabilité.</p>
        </div>
        <div class="col-span-2">
          <div class="space-y-4 rounded bg-gray-100 p-4 dark:bg-gray-800">
            <code class="whitespace-pre-wrap">{{ diskSpace }}</code>
          </div>
        </div>
      </div>

      <div class="grid grid-cols-3 gap-8 border-b border-gray-200 pb-8">
        <div class="prose col-span-1 dark:prose-invert">
          <h3>Forcer la mise à zéro de tous les salons</h3>
          <p>La mise à zéro des salons et rounds mets le site en maintenance puis nettoie les files d'attente et termine les rounds en cours. Un fois terminé, le site sort de la maintenance.</p>
        </div>
        <div class="col-span-2">
          <button class="btn btn-primary" @click="forceClearRounds" :disabled="isLoadingClearRounds">
            {{ isLoadingClearRounds ? 'Chargement...' : 'Forcer la mise à zéro de tous les salons' }}
          </button>
          <div v-if="clearRoundsOutput" class="mt-4 rounded bg-gray-100 p-4 dark:bg-gray-800">
            <code class="whitespace-pre-wrap">{{ clearRoundsOutput }}</code>
          </div>
        </div>
      </div>

      <div class="grid grid-cols-3 gap-8 border-b border-gray-200 pb-8">
        <div class="prose col-span-1 dark:prose-invert">
          <h3>Vider le cache</h3>
          <p>Cette action lance <code>php artisan optimize:clear</code> puis <code>php artisan optimize</code>.</p>
        </div>
        <div class="col-span-2">
          <button class="btn btn-primary" @click="clearCache" :disabled="isLoadingCache">
            {{ isLoadingCache ? 'Chargement...' : 'Vider le cache' }}
          </button>
          <div class="mt-4 rounded bg-gray-100 p-4 dark:bg-gray-800">
            <p>Driver: {{ cacheDriver }}</p>
          </div>
          <div v-if="cacheOutput" class="mt-4 rounded bg-gray-100 p-4 dark:bg-gray-800">
            <code class="whitespace-pre-wrap">{{ cacheOutput }}</code>
          </div>
        </div>
      </div>

      <div class="grid grid-cols-3 gap-8 border-b border-gray-200 pb-8">
        <div class="prose col-span-1 dark:prose-invert">
          <h3>Regénérer le top 10 de la semaine</h3>
          <p>Regénérer le top 10 de la semaine. Cette action peut être utilisée pour réinitialiser le classement des joueurs.</p>
        </div>
        <div class="col-span-2">
          <button class="btn btn-primary" @click="regenerateTop10" :disabled="isLoadingTop10">
            {{ isLoadingTop10 ? 'Chargement...' : 'Regénérer le top 10 de la semaine' }}
          </button>
          <div v-if="top10Output" class="mt-4 rounded bg-gray-100 p-4 dark:bg-gray-800">
            <code class="whitespace-pre-wrap">{{ top10Output }}</code>
          </div>
        </div>
      </div>
    </section>
  </AdminLayout>
</template>
