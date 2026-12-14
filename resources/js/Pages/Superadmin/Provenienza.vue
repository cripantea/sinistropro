<template>
  <SuperadminLayout title="Provenienza registrazioni">
    <div class="p-6 space-y-5">

      <!-- Periodo -->
      <div class="bg-white rounded-xl border border-slate-200 p-4 flex flex-wrap items-center gap-3">
        <p class="text-sm text-slate-500 mr-auto">Da dove arriva chi si registra su /registrati. Le visite al sito sono in Umami e Google Analytics.</p>
        <Link
          v-for="g in [7, 30, 90, 365]"
          :key="g"
          :href="route('superadmin.provenienza', { days: g })"
          :class="['px-3 py-1.5 text-sm rounded-lg transition', g === days ? 'bg-indigo-600 text-white' : 'bg-slate-100 text-slate-700 hover:bg-slate-200']"
        >{{ g === 365 ? '1 anno' : `${g} giorni` }}</Link>
      </div>

      <!-- Imbuto -->
      <div class="grid grid-cols-2 lg:grid-cols-5 gap-4">
        <div v-for="passo in stats.funnel" :key="passo.step" class="bg-white rounded-xl border border-slate-200 p-4">
          <p class="text-xs font-semibold text-slate-500 uppercase tracking-wider">{{ passo.label }}</p>
          <p class="text-2xl font-bold text-slate-900 mt-1 tabular-nums">{{ passo.count }}</p>
        </div>
      </div>
      <p class="text-xs text-slate-400 -mt-2">
        Imbuto delle agenzie registrate nel periodo. Paganti oggi con Stripe: {{ stats.paying.total }} (nuove nel periodo: {{ stats.paying.newInPeriod }});
        fatturate a parte: {{ stats.paying.externallyBilled }}. Arrivate da un assistente AI: {{ stats.llm.total }}.
      </p>

      <div class="grid gap-4 lg:grid-cols-2">
        <TabellaConteggi titolo="Fonti (registrazioni riuscite)" :righe="stats.signups.bySource.map((r) => [r.source, r.count])" vuoto="Nessuna registrazione nel periodo." />
        <TabellaConteggi titolo="Assistenti AI (ChatGPT, Perplexity, Gemini, Copilot, Claude)" :righe="stats.llm.bySource.map((r) => [r.source, r.count])" vuoto="Nessuna registrazione arrivata da un assistente AI." />
        <TabellaConteggi titolo="Campagne (utm_campaign)" :righe="stats.signups.byCampaign.map((r) => [r.campaign, r.count])" vuoto="Nessuna campagna tracciata." />
        <TabellaConteggi titolo="Prima pagina vista" :righe="pagine.map((r) => [r.pagina, r.count])" vuoto="Nessuna registrazione nel periodo." />
        <TabellaConteggi titolo="Fonti dei paganti di oggi" :righe="stats.paying.bySource.map((r) => [r.source, r.count])" vuoto="Nessun pagante con Stripe." />
        <TabellaConteggi titolo="Esito dei tentativi" :righe="esiti.map((r) => [r.esito, r.count])" vuoto="Nessun tentativo nel periodo." />
      </div>

      <!-- Ultimi tentativi -->
      <div class="bg-white rounded-xl border border-slate-200 overflow-hidden">
        <div class="overflow-x-auto">
          <table class="min-w-full divide-y divide-slate-100 text-sm">
            <thead class="bg-slate-50">
              <tr>
                <th v-for="c in ['Data', 'Esito', 'Agenzia', 'Fonte', 'Campagna', 'Prima pagina', 'Arrivo da']" :key="c" class="px-4 py-3 text-left text-xs font-semibold text-slate-500 uppercase tracking-wider">{{ c }}</th>
              </tr>
            </thead>
            <tbody class="divide-y divide-slate-100">
              <tr v-for="t in tentativi" :key="t.id" class="align-top">
                <td class="px-4 py-3 whitespace-nowrap text-slate-600">{{ t.data }}</td>
                <td class="px-4 py-3">
                  <span :class="['inline-flex px-2 py-0.5 rounded-full text-xs font-semibold', t.esito === 'SUCCESS' ? 'bg-emerald-100 text-emerald-800' : t.esito === 'BOT' ? 'bg-red-100 text-red-800' : 'bg-slate-100 text-slate-700']">{{ t.esito_label }}</span>
                  <div v-if="t.reason" class="text-xs text-slate-400 mt-1">{{ t.reason }}</div>
                </td>
                <td class="px-4 py-3">
                  <template v-if="t.tenant">
                    <Link :href="route('superadmin.tenants.show', t.tenant.id)" class="font-medium text-indigo-700 hover:underline">{{ t.tenant.name }}</Link>
                    <div class="text-xs text-slate-400">{{ STATI[t.tenant.stato] ?? t.tenant.stato }}</div>
                  </template>
                  <span v-else class="text-slate-400">—</span>
                </td>
                <td class="px-4 py-3">
                  {{ t.fonte }}<span v-if="t.medium" class="text-slate-400"> / {{ t.medium }}</span>
                  <span v-if="t.llm" class="ml-1 inline-flex px-2 py-0.5 rounded-full text-xs font-semibold bg-violet-100 text-violet-800">AI: {{ t.llm }}</span>
                  <span v-if="t.annuncio" class="ml-1 inline-flex px-2 py-0.5 rounded-full text-xs font-semibold bg-amber-100 text-amber-800">annuncio {{ t.annuncio }}</span>
                </td>
                <td class="px-4 py-3 text-slate-600">
                  {{ t.campagna ?? '—' }}
                  <div v-if="t.contenuto" class="text-xs text-slate-400">{{ t.contenuto }}</div>
                </td>
                <td class="px-4 py-3 text-slate-600">{{ t.pagina ?? '—' }}</td>
                <td class="px-4 py-3 text-xs text-slate-500 max-w-xs truncate" :title="t.referrer ?? undefined">{{ t.referrer ?? '—' }}</td>
              </tr>
              <tr v-if="!tentativi.length">
                <td colspan="7" class="px-4 py-10 text-center text-slate-400">Nessun tentativo nel periodo.</td>
              </tr>
            </tbody>
          </table>
        </div>
      </div>
    </div>
  </SuperadminLayout>
</template>

<script setup lang="ts">
import { defineComponent, h, type PropType } from 'vue'
import { Link } from '@inertiajs/vue3'
import SuperadminLayout from '@/Layouts/SuperadminLayout.vue'

interface Conteggio { count: number }

interface Stats {
  signups: { total: number; bySource: (Conteggio & { source: string })[]; byCampaign: (Conteggio & { campaign: string })[] }
  llm: { total: number; bySource: (Conteggio & { source: string })[] }
  funnel: { step: string; label: string; count: number }[]
  paying: { total: number; newInPeriod: number; externallyBilled: number; bySource: (Conteggio & { source: string })[] }
}

interface Tentativo {
  id: number
  data: string
  esito: string
  esito_label: string
  reason: string | null
  tenant: { id: number; name: string; stato: string } | null
  fonte: string
  medium: string | null
  campagna: string | null
  contenuto: string | null
  referrer: string | null
  pagina: string | null
  llm: string | null
  annuncio: string | null
}

defineProps<{
  days: number
  stats: Stats
  esiti: { esito: string; count: number }[]
  pagine: { pagina: string; count: number }[]
  tentativi: Tentativo[]
}>()

const STATI: Record<string, string> = {
  esterno: 'Fatturata a parte', gratis: 'Gratis', prova: 'In prova', attivo: 'Pagante', disdetto: 'Disdetta', in_ritardo: 'Pagamento in ritardo', non_attivo: 'Senza abbonamento',
}

// Tabellina "voce → conteggio", usata per fonti, campagne, assistenti AI.
const TabellaConteggi = defineComponent({
  props: {
    titolo: { type: String, required: true },
    righe: { type: Array as PropType<[string, number][]>, required: true },
    vuoto: { type: String, required: true },
  },
  setup(props) {
    return () => h('div', { class: 'bg-white rounded-xl border border-slate-200 overflow-hidden' }, [
      h('p', { class: 'px-4 py-3 text-sm font-semibold text-slate-800 border-b border-slate-100' }, props.titolo),
      props.righe.length
        ? h('table', { class: 'min-w-full text-sm' }, h('tbody', { class: 'divide-y divide-slate-100' }, props.righe.map(([voce, n]) =>
            h('tr', { key: voce }, [h('td', { class: 'px-4 py-2 text-slate-700' }, voce), h('td', { class: 'px-4 py-2 text-right tabular-nums font-medium text-slate-900' }, String(n))]))))
        : h('p', { class: 'px-4 py-6 text-center text-sm text-slate-400' }, props.vuoto),
    ])
  },
})
</script>
