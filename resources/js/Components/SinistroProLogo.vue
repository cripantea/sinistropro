<script setup lang="ts">
// Stesso marchio della barra laterale dell'app: quadrato blu con la "S" e il nome.
defineProps<{ dark?: boolean }>()
</script>

<template>
  <span class="inline-flex items-center gap-3">
    <span class="w-8 h-8 rounded-lg bg-indigo-500 flex items-center justify-center text-white font-bold text-sm shrink-0">S</span>
    <span class="font-semibold text-base" :class="dark ? 'text-white' : 'text-gray-900'">SinistroPro</span>
  </span>
</template>
