<script setup lang="ts">
// Pagine di accesso secondarie (password dimenticata, reimposta password, verifica email):
// stesso marchio, colori e font dell'app, con il link per tornare al sito.
import FusionsoftBadge from '@/Components/FusionsoftBadge.vue'
import SinistroProLogo from '@/Components/SinistroProLogo.vue'
import TornaAlSito from '@/Components/TornaAlSito.vue'
import { Link } from '@inertiajs/vue3'
</script>

<template>
  <div class="min-h-screen flex flex-col bg-slate-50">
    <header class="w-full px-4 sm:px-8 pt-5">
      <TornaAlSito />
    </header>

    <main class="flex-1 flex flex-col items-center justify-center px-4 py-10">
      <Link :href="route('login')" class="mb-6" aria-label="SinistroPro, vai all'accesso">
        <SinistroProLogo />
      </Link>
      <div class="w-full max-w-[400px] bg-white rounded-xl border border-gray-200 shadow-sm p-6 sm:p-8">
        <slot />
      </div>
    </main>

    <footer class="flex justify-center px-4 pb-8">
      <FusionsoftBadge />
    </footer>
  </div>
</template>
