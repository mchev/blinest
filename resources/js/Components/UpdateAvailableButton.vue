<script setup>
import { dismissUpdate, isUpdateAvailable, refreshToUpdate } from '@/deploymentRefresh'
</script>

<template>
  <Transition name="slide-top">
    <div v-if="isUpdateAvailable" class="update-available" role="status">
      <button type="button" class="update-available__refresh" @click="refreshToUpdate">
        <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" class="size-4 shrink-0" aria-hidden="true">
          <path stroke-linecap="round" stroke-linejoin="round" d="M16.023 9.348h4.992v-.001M2.985 19.644v-4.992m0 0h4.992m-4.993 0 3.181 3.183a8.25 8.25 0 0 0 13.803-3.7M4.031 9.865a8.25 8.25 0 0 1 13.803-3.7l3.181 3.182m0-4.991v4.99" />
        </svg>
        <span>
          <span class="block font-semibold">{{ __('A new version of Blinest is available') }}</span>
          <span class="block text-xs text-white/70">{{ __('Refresh to update') }}</span>
        </span>
      </button>
      <button type="button" class="update-available__dismiss" :title="__('Later')" :aria-label="__('Later')" @click="dismissUpdate">✕</button>
    </div>
  </Transition>
</template>
