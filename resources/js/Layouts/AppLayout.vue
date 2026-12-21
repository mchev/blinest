<script setup>
import { defineAsyncComponent } from 'vue'
import FlashMessages from '@/Components/FlashMessages.vue'
import UpdateAvailableButton from '@/Components/UpdateAvailableButton.vue'
import Navbar from '@/Components/Navbar.vue'
import MobileBottomNav from '@/Components/MobileBottomNav.vue'
import Footer from '@/Components/Footer.vue'
import SkipLink from '@/Components/SkipLink.vue'

const PublisherSlot = defineAsyncComponent({
  loader: () => import('@/Components/PublisherSlot.vue'),
  onError(_error, _retry, fail) {
    fail()
  },
})
</script>
<template>
  <!-- The window scrolls: no overflow on the way down, so sticky elements of the pages stay in place. -->
  <div class="min-h-screen text-white">
    <SkipLink />
    <div id="dropdown" />
    <div class="h-full md:flex md:flex-col">
      <div class="md:flex md:h-full md:flex-col">
        <Navbar />
        <div class="md:flex md:min-h-0 md:flex-grow md:overflow-x-clip">
          <Transition name="slide-right" appear>
            <div v-if="$slots.default" class="flex min-h-0 min-w-0 flex-1 flex-col">
              <main id="main-content" tabindex="-1" class="flex flex-1 flex-col justify-between px-4 py-4 pb-20 focus:outline-none md:px-12 md:pb-4 md:pt-6">
                <flash-messages />
                <slot />
                <PublisherSlot wrapper-class="mt-8 mb-4" />
              </main>
              <Footer />
            </div>
          </Transition>
        </div>
      </div>
    </div>
    <MobileBottomNav />
    <UpdateAvailableButton />
  </div>
</template>
