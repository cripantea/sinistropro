<template>
  <Head title="Grazie — SinistroPro" />
  <PaginaPagamento>
    <div class="mb-6">
      <h2 class="text-2xl font-bold text-gray-900">{{ provaFino ? 'Prova attiva, grazie!' : attivo ? 'Abbonamento attivo, grazie!' : 'Pagamento ricevuto, grazie!' }}</h2>
      <p class="text-gray-500 text-sm mt-1">{{ tenantName }}</p>
    </div>

    <RiquadroProva v-if="provaFino && giorniProva" :giorni="giorniProva" :prezzo-cents="prezzoCents" :interval="interval" class="mb-4" />

    <p class="text-sm text-gray-600">
      {{ provaFino
        ? `SinistroPro è attivo gratis fino al ${provaFino}. Da quel giorno parte l'abbonamento, a meno che tu non disdica prima. Accedi con le credenziali che ti abbiamo mandato.`
        : attivo
        ? 'SinistroPro è attivo. Accedi con le credenziali che ti abbiamo mandato.'
        : 'Stiamo completando l\'attivazione: ci vuole qualche secondo. Puoi già accedere con le tue credenziali.' }}
    </p>
    <p v-if="!provaFino" class="text-sm text-gray-600 mt-2">La ricevuta di Stripe arriva per email.</p>

    <Link :href="route('login')" class="mt-6 w-full bg-indigo-600 text-white text-sm font-semibold py-2.5 rounded-lg hover:bg-indigo-700 transition flex items-center justify-center">
      Accedi a SinistroPro
    </Link>
  </PaginaPagamento>
</template>

<script setup lang="ts">
import { onMounted } from 'vue'
import { Head, Link } from '@inertiajs/vue3'
import PaginaPagamento from '@/Components/Abbonamento/PaginaPagamento.vue'
import RiquadroProva from '@/Components/Abbonamento/RiquadroProva.vue'
import { pageView, track, type TrackEvent } from '@/tracking'

const props = defineProps<{ tenantName: string; attivo: boolean; provaFino?: string | null; giorniProva?: number | null; prezzoCents: number; interval: 'month' | 'year'; traccia?: TrackEvent | null }>()

onMounted(() => {
  pageView()
  if (props.traccia) track(props.traccia)
})
</script>
