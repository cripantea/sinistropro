<template>
  <!-- La frase della prova, uguale sulla pagina di pagamento e sul grazie. -->
  <div class="rounded-lg border border-blue-200 bg-blue-50 px-4 py-3 text-sm text-blue-900">
    <strong>Prova gratuita di {{ giorni }} giorni:</strong>
    oggi paghi 0 €, poi {{ euro(prezzoCents) }} {{ interval === 'year' ? "all'anno" : 'al mese' }} IVA inclusa. Disdici quando vuoi.
  </div>
</template>

<script setup lang="ts">
defineProps<{ giorni: number; prezzoCents: number; interval?: 'month' | 'year' }>()

function euro(cents: number): string {
  const v = cents / 100
  return v.toLocaleString('it-IT', { minimumFractionDigits: Number.isInteger(v) ? 0 : 2, maximumFractionDigits: 2 }) + ' €'
}
</script>
