<script setup>
/**
 * A tiny tilted party hat for the top right of a 40px round element (avatar).
 * Purely decorative: position it from the parent. It leaves the centre free for the donor crown.
 */
</script>

<template>
  <svg class="party-hat" viewBox="0 0 20 24" aria-hidden="true" focusable="false">
    <path fill="rgb(var(--color-joy-violet))" d="M10 4 17 21Q10 24 3 21Z" />
    <path fill="none" stroke="rgb(var(--color-joy-gold))" stroke-width="2" stroke-linecap="round" d="M7.6 11.2 13.6 13.2M5.4 16.4 15.4 18.6" />
    <circle cx="10" cy="3.6" r="2.8" fill="rgb(var(--color-joy-gold))" />
  </svg>
</template>
