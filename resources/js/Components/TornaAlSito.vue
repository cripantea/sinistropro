<script setup lang="ts">
defineProps<{ dark?: boolean }>()
</script>

<template>
  <a
    href="https://sinistropro.it"
    class="inline-flex items-center gap-1.5 rounded-lg text-sm font-medium transition-colors focus:outline-none focus-visible:ring-2 focus-visible:ring-indigo-500"
    :class="dark ? 'text-gray-300 hover:text-white' : 'text-gray-600 hover:text-gray-900'"
  >
    <span aria-hidden="true">←</span> Torna al sito
  </a>
</template>
