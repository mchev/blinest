<script setup>
import { ref, computed } from 'vue'
import { Link, usePage } from '@inertiajs/vue3'
import Card from '@/Components/Card.vue'
import { useTranslate } from '@/composables/useTranslate'

defineProps({
  title: String,
})

const translate = useTranslate()
const page = usePage()
const isSidebarOpen = ref(false)
const isAdmin = computed(() => Boolean(page.props.auth?.user?.admin))

const navigationSections = computed(() => {
  const sections = [
    {
      key: 'overview',
      label: translate('Moderation nav overview'),
      items: [
        {
          name: translate('Moderation nav dashboard'),
          href: route('moderation.dashboard'),
          routeName: 'moderation.dashboard',
          icon: `<svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" class="w-5 h-5">
          <path stroke-linecap="round" stroke-linejoin="round" d="M9 12.75L11.25 15 15 9.75m-3-7.036A11.959 11.959 0 013.598 6 11.99 11.99 0 003 9.749c0 5.592 3.824 10.29 9 11.623 5.176-1.332 9-6.03 9-11.622 0-1.31-.21-2.571-.598-3.751h-.152c-3.196 0-6.1-1.248-8.25-3.285z" />
        </svg>`,
        },
      ],
    },
    {
      key: 'users',
      label: translate('Moderation nav users'),
      items: [
        {
          name: translate('Moderation nav user management'),
          href: route('moderation.users.index'),
          routeName: 'moderation.users.index',
          icon: `<svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" class="w-5 h-5">
          <path stroke-linecap="round" stroke-linejoin="round" d="M15 19.128a9.38 9.38 0 002.625.372 9.337 9.337 0 004.121-.952 4.125 4.125 0 00-7.533-2.493M15 19.128v-.003c0-1.113-.285-2.16-.786-3.07M15 19.128v.106A12.318 12.318 0 018.624 21c-2.331 0-4.512-.645-6.374-1.766l-.001-.109a6.375 6.375 0 0111.964-3.07M12 6.375a3.375 3.375 0 11-6.75 0 3.375 3.375 0 016.75 0zm8.25 2.25a2.625 2.625 0 11-5.25 0 2.625 2.625 0 015.25 0z" />
        </svg>`,
        },
        {
          name: translate('Moderation nav banned users'),
          href: route('moderation.banned-users.index'),
          routeName: 'moderation.banned-users.index',
          icon: `<svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" class="w-5 h-5">
          <path stroke-linecap="round" stroke-linejoin="round" d="M18.364 18.364A9 9 0 005.636 5.636m12.728 12.728A9 9 0 015.636 5.636m12.728 12.728L5.636 5.636" />
        </svg>`,
        },
      ],
    },
    {
      key: 'content',
      label: translate('Moderation nav content'),
      items: [
        {
          name: translate('Moderation nav track suggestions'),
          href: route('moderation.suggestions.index'),
          routeName: 'moderation.suggestions.index',
          icon: `<svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" class="w-5 h-5"><path stroke-linecap="round" stroke-linejoin="round" d="M12 4.5v15m7.5-7.5h-15" /></svg>`,
        },
        {
          name: translate('Moderation nav track quality'),
          href: route('moderation.track-quality.index'),
          routeName: 'moderation.track-quality.index',
          icon: `<svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" class="w-5 h-5"><path stroke-linecap="round" stroke-linejoin="round" d="M3 3v1.5M3 21v-6m0 0l2.77-.693a9 9 0 016.208.682l.108.054a9 9 0 006.086.71l3.114-.732a48.524 48.524 0 01-.005-10.499l-3.11.732a9 9 0 01-6.085-.711l-.108-.054a9 9 0 00-6.208-.682L3 4.5M3 15V4.5" /></svg>`,
        },
        {
          name: translate('Moderation nav trashed messages'),
          href: route('moderation.trashed-messages.index'),
          routeName: 'moderation.trashed-messages.index',
          icon: `<svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" class="w-5 h-5">
          <path stroke-linecap="round" stroke-linejoin="round" d="M14.74 9l-.346 9m-4.788 0L9.26 9m9.968-3.21c.342.052.682.107 1.022.166m-1.022-.165L18.16 19.673a2.25 2.25 0 01-2.244 2.077H8.084a2.25 2.25 0 01-2.244-2.077L4.772 5.79m14.456 0a48.108 48.108 0 00-3.478-.397m-12 .562c.34-.059.68-.114 1.022-.165m0 0a48.11 48.11 0 013.478-.397m7.5 0v-.916c0-1.18-.91-2.164-2.09-2.201a51.964 51.964 0 00-3.32 0c-1.18.037-2.09 1.022-2.09 2.201v.916m7.5 0a48.667 48.667 0 00-7.5 0" />
        </svg>`,
        },
        {
          name: translate('Moderation nav local tracks'),
          href: route('moderation.tracks.index'),
          routeName: 'moderation.tracks.index',
          icon: `<svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" class="w-5 h-5"><path stroke-linecap="round" stroke-linejoin="round" d="M9 19V6l12-2v13" /><circle cx="6" cy="18" r="3" /><circle cx="18" cy="16" r="3" /></svg>`,
        },
      ],
    },
    {
      key: 'team',
      label: translate('Moderation nav team'),
      items: [
        {
          name: translate('Moderation nav moderators'),
          href: route('moderation.moderators.index'),
          routeName: 'moderation.moderators.index',
          icon: `<svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" class="w-5 h-5">
          <path stroke-linecap="round" stroke-linejoin="round" d="M18 18.72a9.094 9.094 0 003.741-.479 3 3 0 00-4.682-2.72m.94 3.198l.001.031c0 .225-.012.447-.037.666A11.944 11.944 0 0112 21c-2.17 0-4.207-.576-5.963-1.584A6.062 6.062 0 016 18.719m12 0a5.971 5.971 0 00-.941-3.197m0 0A5.995 5.995 0 0012 12.75a5.995 5.995 0 00-5.058 2.772m0 0a3 3 0 00-4.681 2.72 8.986 8.986 0 003.74.477m.94-3.197a5.971 5.971 0 00-.94 3.197M15 6.75a3 3 0 11-6 0 3 3 0 016 0zm6 3a2.25 2.25 0 11-4.5 0 2.25 2.25 0 014.5 0zm-13.5 0a2.25 2.25 0 11-4.5 0 2.25 2.25 0 014.5 0z" />
        </svg>`,
        },
      ],
    },
  ]

  if (!isAdmin.value) {
    return sections.filter((section) => section.key !== 'team')
  }

  return sections
})

const currentSection = computed(() => {
  for (const section of navigationSections.value) {
    const match = section.items.find((item) => route().current(item.routeName))

    if (match) {
      return match
    }
  }

  return null
})

const toggleSidebar = () => {
  isSidebarOpen.value = !isSidebarOpen.value
}

const isActive = (routeName) => route().current(routeName)
</script>

<template>
  <div class="flex min-h-screen flex-col">
    <div class="flex flex-1 flex-col">
      <div class="flex h-full">
        <button @click="toggleSidebar" class="retro-nav-btn--primary fixed bottom-4 right-4 z-50 p-3 lg:hidden">
          <svg v-if="!isSidebarOpen" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" class="h-6 w-6">
            <path stroke-linecap="round" stroke-linejoin="round" d="M3.75 6.75h16.5M3.75 12h16.5m-16.5 5.25h16.5" />
          </svg>
          <svg v-else xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" class="h-6 w-6">
            <path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12" />
          </svg>
        </button>

        <div :class="['fixed inset-y-0 left-0 z-40 w-72 transform border-r border-white/10 bg-brand-deep backdrop-blur-sm transition-transform duration-300 ease-in-out lg:relative lg:translate-x-0', isSidebarOpen ? 'translate-x-0' : '-translate-x-full']">
          <div class="flex h-full flex-col">
            <div class="border-b border-white/10 p-4">
              <div class="flex items-center justify-between">
                <div>
                  <h2 class="text-xl font-bold uppercase tracking-[0.08em] text-brand-primary">{{ __('Moderation layout title') }}</h2>
                  <p class="text-sm text-white/60">{{ __('Moderation layout subtitle') }}</p>
                </div>
                <Link :href="route('home')" class="retro-nav-btn text-xs">
                  <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" class="h-4 w-4">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M9 15L3 9m0 0l6-6M3 9h12a6 6 0 010 12h-3" />
                  </svg>
                  {{ __('Moderation back') }}
                </Link>
              </div>
            </div>

            <nav class="flex-1 space-y-6 overflow-y-auto p-4">
              <section v-for="section in navigationSections" :key="section.label">
                <p class="mb-2 px-2 text-[11px] font-semibold uppercase tracking-[0.14em] text-white/35">
                  {{ section.label }}
                </p>
                <div class="space-y-1">
                  <Link v-for="item in section.items" :key="item.routeName" :href="item.href" class="group relative flex items-center rounded-xl px-4 py-3 text-sm font-medium transition-all duration-200 ease-in-out" :class="[isActive(item.routeName) ? 'border border-brand-accent/30 bg-brand-accent/10 font-bold text-brand-accent' : 'text-white/60 hover:bg-brand-midnight hover:text-white']">
                    <div class="relative z-10 flex w-full items-center">
                      <span v-html="item.icon" class="mr-3 transition-transform duration-200 group-hover:scale-110" />
                      <span class="flex-1">{{ item.name }}</span>
                      <span v-if="isActive(item.routeName)" class="ml-2 h-2 w-2 bg-brand-accent"></span>
                    </div>
                  </Link>
                </div>
              </section>
            </nav>
          </div>
        </div>

        <div class="flex-1 space-y-6 p-6">
          <div class="retro-panel p-6">
            <div class="flex items-center justify-between">
              <div>
                <h1 class="retro-page-title">{{ title }}</h1>
                <p v-if="currentSection" class="mt-1 text-sm text-white/45">{{ currentSection.name }}</p>
              </div>
              <div class="flex items-center gap-2">
                <span class="border border-brand-accent/30 bg-brand-accent/10 px-3 py-1 text-xs font-medium uppercase tracking-wider text-brand-accent">
                  {{ __('Moderation layout title') }}
                </span>
              </div>
            </div>
          </div>

          <Card class="overflow-hidden">
            <div class="p-6">
              <slot />
            </div>
          </Card>
        </div>
      </div>
      <footer class="surface-footer px-8 py-6 text-sm">
        <div class="flex flex-col items-center justify-between gap-4 sm:flex-row">
          <div class="flex items-center gap-3">
            <span class="text-lg font-bold text-brand-primary">↳ Blinest</span>
            <span class="hidden text-white/70 sm:inline">Quiz musicaux multijoueurs gratuits. Défiez vos amis et découvrez de nouvelles musiques.</span>
          </div>
          <div class="flex items-center gap-4">
            <a href="https://github.com/blinest" target="_blank" rel="noopener" class="text-white/60 transition-colors duration-200 hover:text-brand-accent">
              <svg class="h-5 w-5" fill="currentColor" viewBox="0 0 24 24"><path d="M12 2C6.477 2 2 6.484 2 12.021c0 4.428 2.865 8.184 6.839 9.504.5.092.682-.217.682-.482 0-.237-.009-.868-.014-1.703-2.782.605-3.369-1.342-3.369-1.342-.454-1.157-1.11-1.465-1.11-1.465-.908-.62.069-.608.069-.608 1.004.07 1.532 1.032 1.532 1.032.892 1.53 2.341 1.088 2.91.832.091-.647.35-1.088.636-1.339-2.22-.253-4.555-1.113-4.555-4.951 0-1.093.39-1.988 1.029-2.688-.103-.253-.446-1.272.098-2.65 0 0 .84-.27 2.75 1.025A9.564 9.564 0 0112 6.844c.850.004 1.705.115 2.504.337 1.909-1.295 2.748-1.025 2.748-1.025.546 1.378.202 2.397.1 2.65.64.7 1.028 1.595 1.028 2.688 0 3.847-2.338 4.695-4.566 4.944.359.309.678.92.678 1.855 0 1.338-.012 2.419-.012 2.749 0 .267.18.577.688.479C19.138 20.2 22 16.447 22 12.021 22 6.484 17.523 2 12 2z" /></svg>
            </a>
          </div>
        </div>
        <div class="mt-4 text-center text-xs text-white/40 sm:text-left">© 2025 Blinest. Tous droits réservés.</div>
      </footer>
    </div>
  </div>
</template>
