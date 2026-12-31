<script setup>
import { Link, usePage } from '@inertiajs/vue3'
import Dropdown from '@/Components/Dropdown.vue'
import LanguageSwitcher from '@/Components/LanguageSwitcher.vue'
import UserAvatar from '@/Components/UserAvatar.vue'
import PartyHat from '@/Components/Holiday/PartyHat.vue'
import SnowCap from '@/Components/Holiday/SnowCap.vue'

const page = usePage()
const user = page.props.auth.user

const isUrl = (...urls) => {
  let currentUrl = usePage().url.substr(1)
  if (urls[0] === '') {
    return currentUrl === ''
  }
  return urls.filter((url) => currentUrl.startsWith(url)).length
}
</script>
<template>
  <dropdown placement="bottom-end">
    <template #default>
      <div class="group flex cursor-pointer select-none items-center">
        <div class="relative mr-1 whitespace-nowrap">
          <PartyHat v-if="page.props.holiday_theme === 'new_year'" class="pointer-events-none absolute -right-[3px] -top-[9px] z-10 w-4 rotate-[28deg]" />
          <SnowCap v-else-if="page.props.holiday_theme" class="pointer-events-none absolute -top-[7px] left-0 z-10 w-10" />
          <UserAvatar :user="user" img-class="h-10 w-10 rounded-full border-2 border-white/20 transition-colors group-hover:border-brand-accent" crown-size="sm" />
        </div>
      </div>
    </template>
    <template #dropdown>
      <ul class="py-1">
        <li>
          <Link :href="route('me')" class="retro-menu-link" :class="isUrl('me') ? 'font-bold text-brand-secondary' : ''">
            {{ __('My account') }}
          </Link>
        </li>
        <li>
          <Link :href="route('teams.index')" class="retro-menu-link" :class="isUrl('teams') ? 'font-bold text-brand-secondary' : ''">
            {{ __('Teams') }}
          </Link>
        </li>
        <li>
          <Link :href="route('rooms.index')" class="retro-menu-link" :class="isUrl('rooms') ? 'font-bold text-brand-secondary' : ''">
            {{ __('Rooms') }}
          </Link>
        </li>
        <li>
          <Link :href="route('playlists')" class="retro-menu-link" :class="isUrl('playlists') ? 'font-bold text-brand-secondary' : ''">
            {{ __('Playlists') }}
            <span v-if="page.props.auth.user?.pending_suggestions" class="ml-2 rounded-full bg-amber-400/20 px-1.5 py-0.5 text-xs font-bold tabular-nums text-amber-200" :title="__('Playlist suggestions waiting', { count: page.props.auth.user.pending_suggestions })">{{ page.props.auth.user.pending_suggestions }}</span>
          </Link>
        </li>
        <li v-if="user.admin">
          <Link :href="route('admin.dashboard')" class="retro-menu-link" :class="isUrl('admin') ? 'font-bold text-brand-secondary' : ''">
            {{ __('Administration') }}
          </Link>
        </li>
        <li v-if="user.is_public_moderator">
          <Link :href="route('moderation.dashboard')" class="retro-menu-link" :class="isUrl('moderation') ? 'font-bold text-brand-secondary' : ''">
            {{ __('Modération') }}
          </Link>
        </li>
        <li class="my-1 border-t border-white/10">
          <div class="flex items-center justify-between px-4 py-3">
            <span class="text-sm text-white/70">{{ __('Language') }}</span>
            <LanguageSwitcher :standalone="false" />
          </div>
        </li>
        <li>
          <Link href="/logout" method="post" as="button" class="retro-menu-link text-brand-primary">
            {{ __('Logout') }}
          </Link>
        </li>
      </ul>
    </template>
  </dropdown>
</template>
