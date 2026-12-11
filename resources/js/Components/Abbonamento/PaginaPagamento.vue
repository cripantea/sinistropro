<template>
  <!-- Stessa impaginazione di Accedi e Registrati: pannello scuro a sinistra, contenuto a destra. -->
  <div class="min-h-screen flex bg-white">
    <div class="hidden lg:flex lg:w-[48%] relative overflow-hidden flex-col bg-gray-900">
      <svg class="absolute inset-0 w-full h-full" xmlns="http://www.w3.org/2000/svg" aria-hidden="true">
        <defs>
          <pattern id="dotgrid-paga" x="0" y="0" width="28" height="28" patternUnits="userSpaceOnUse">
            <circle cx="1.5" cy="1.5" r="1.2" fill="white" fill-opacity="0.05"/>
          </pattern>
        </defs>
        <rect width="100%" height="100%" fill="url(#dotgrid-paga)"/>
      </svg>
      <div class="absolute -top-40 -left-40 w-[520px] h-[520px] rounded-full pointer-events-none"
           style="background: radial-gradient(circle, rgba(59,130,246,0.16) 0%, transparent 68%)"></div>

      <div class="relative z-10 flex flex-col h-full justify-between p-12 xl:p-14">
        <div class="flex items-center justify-between">
          <SinistroProLogo dark />
          <TornaAlSito dark />
        </div>

        <div class="max-w-md">
          <h1 class="text-white font-bold leading-tight mb-4" style="font-size: clamp(1.9rem, 3vw, 2.6rem);">
            Ogni sinistro,<br/>sotto controllo.
          </h1>
          <p class="text-gray-300 text-[0.95rem] leading-relaxed">
            Le pratiche sulla Board, le scadenze con i loro avvisi, i documenti divisi per categoria
            e i messaggi WhatsApp ed email del cliente: tutto dentro la stessa pratica.
          </p>
        </div>

        <div class="space-y-4">
          <FusionsoftBadge dark />
          <p class="text-gray-500 text-xs">© {{ anno }} SinistroPro · Tutti i diritti riservati</p>
        </div>
      </div>
    </div>

    <div class="w-full lg:w-[52%] flex flex-col bg-white">
      <div class="lg:hidden flex items-center justify-between px-5 pt-5">
        <TornaAlSito />
        <SinistroProLogo />
      </div>

      <div class="flex-1 flex flex-col items-center justify-center px-5 sm:px-12 py-12">
        <div class="w-full max-w-[520px]">
          <slot />
        </div>
      </div>

      <div class="lg:hidden flex justify-center px-5 pb-8">
        <FusionsoftBadge />
      </div>
    </div>
  </div>
</template>

<script setup lang="ts">
import FusionsoftBadge from '@/Components/FusionsoftBadge.vue'
import SinistroProLogo from '@/Components/SinistroProLogo.vue'
import TornaAlSito from '@/Components/TornaAlSito.vue'

const anno = new Date().getFullYear()
</script>
