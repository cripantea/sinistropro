<template>
  <Head :title="`Attiva SinistroPro — ${tenantName}`" />
  <PaginaPagamento>
    <div class="mb-6">
      <h2 class="text-2xl font-bold text-gray-900">{{ trialDays ? `Attiva la prova di ${trialDays} giorni` : 'Attiva l\'abbonamento' }}</h2>
      <p class="text-gray-500 text-sm mt-1">{{ tenantName }}</p>
    </div>

    <div v-if="flash?.error" class="mb-5 text-sm font-medium text-red-700 bg-red-50 border border-red-200 rounded-lg px-4 py-3">{{ flash.error }}</div>

    <div v-if="billing.state === 'esterno' || billing.has_subscription" class="text-sm text-gray-700">
      L'abbonamento è già attivo. Puoi accedere a SinistroPro con le tue credenziali.
      <div class="mt-4"><Link :href="route('login')" class="font-medium text-indigo-600 hover:text-indigo-700">Vai all'accesso →</Link></div>
    </div>

    <template v-else>
      <RiquadroProva v-if="trialDays" :giorni="trialDays" :prezzo-cents="billing.price_monthly_cents" class="mb-3" />
      <p v-if="trialDays" class="text-xs text-gray-500 mb-6">
        Per disdire: in SinistroPro vai su Abbonamento → Gestisci pagamento → Annulla, oppure scrivici su WhatsApp e lo facciamo noi.
      </p>
      <SceltaPiano :billing="billing" :trial-days="trialDays" :processing="processing" :disabled="!stripeReady" @paga="paga" />
      <p v-if="!stripeReady" class="text-sm text-amber-700 mt-3">Il pagamento online non è ancora disponibile: riprova tra poco.</p>
    </template>
  </PaginaPagamento>
</template>

<script setup lang="ts">
import { computed, onMounted, ref } from 'vue'
import { Head, Link, router, usePage } from '@inertiajs/vue3'
import PaginaPagamento from '@/Components/Abbonamento/PaginaPagamento.vue'
import RiquadroProva from '@/Components/Abbonamento/RiquadroProva.vue'
import SceltaPiano from '@/Components/Abbonamento/SceltaPiano.vue'
import { pageView } from '@/tracking'
import type { BillingSummary, PageProps } from '@/types'

const props = defineProps<{ tenantName: string; billing: BillingSummary; stripeReady: boolean; checkoutUrl: string; trialDays?: number }>()

const flash = computed(() => usePage<PageProps>().props.flash)
const processing = ref(false)

onMounted(pageView)

function paga(interval: 'month' | 'year') {
  router.post(props.checkoutUrl, { interval }, {
    onStart: () => (processing.value = true),
    onFinish: () => (processing.value = false),
  })
}
</script>
