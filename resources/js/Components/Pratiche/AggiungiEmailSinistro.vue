<template>
  <div class="p-4 border-b border-gray-100 bg-amber-50/40 space-y-3">
    <div class="flex items-start justify-between gap-3">
      <div>
        <p class="text-sm font-semibold text-gray-800">Aggiungi email al sinistro</p>
        <p class="text-xs text-gray-500 mt-0.5">
          <template v-if="!cerca.trim() && indirizzi.length">Email recenti di {{ indirizzi.join(', ') }} che non sono ancora qui.</template>
          <template v-else-if="!cerca.trim()">Cerca nella casella per mittente o oggetto.</template>
          <template v-else>Risultati in tutta la casella (ultimo anno).</template>
        </p>
      </div>
      <button type="button" class="text-xs text-gray-500 hover:underline shrink-0" @click="$emit('chiudi')">Chiudi</button>
    </div>

    <input v-model="cerca" type="search" placeholder="Cerca per mittente, destinatario o oggetto…"
      class="w-full text-sm border border-gray-300 rounded-lg px-3 py-2 bg-white" />

    <div v-if="caricando" class="py-4 flex justify-center">
      <svg class="animate-spin w-5 h-5 text-gray-400" fill="none" viewBox="0 0 24 24"><circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"/><path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v8H4z"/></svg>
    </div>
    <p v-else-if="!email.length" class="text-sm text-gray-400 italic py-2">
      {{ cerca.trim() ? 'Nessuna email trovata.' : 'Nessuna altra email del cliente da aggiungere: prova a cercare.' }}
    </p>

    <ul v-else class="bg-white rounded-lg border border-gray-200 divide-y divide-gray-100 max-h-80 overflow-y-auto">
      <li v-for="e in email" :key="e.id">
        <label class="flex items-start gap-3 px-3 py-2.5 cursor-pointer hover:bg-gray-50">
          <input v-model="scelte" type="checkbox" :value="e.id" class="mt-1 rounded border-gray-300 text-indigo-600" />
          <span class="min-w-0 flex-1">
            <span class="flex items-center justify-between gap-2">
              <span class="text-sm font-medium text-gray-800 truncate">{{ e.da }}</span>
              <span class="text-xs text-gray-400 shrink-0">{{ data(e.data) }}</span>
            </span>
            <span class="block text-sm text-gray-700 truncate">{{ e.oggetto || '(senza oggetto)' }}</span>
            <span v-if="e.anteprima" class="block text-xs text-gray-500 truncate">{{ e.anteprima }}</span>
            <span class="flex flex-wrap gap-2 mt-0.5">
              <span v-if="e.allegati" class="text-xs text-gray-400">📎 {{ e.allegati }}</span>
              <span v-if="e.sinistro" class="text-xs text-amber-700">Ora nel sinistro {{ e.sinistro.etichetta }}: verrà spostata qui</span>
            </span>
          </span>
        </label>
      </li>
    </ul>

    <p v-if="errore" class="text-xs text-red-600">{{ errore }}</p>
    <div class="flex items-center justify-end gap-3">
      <span v-if="scelte.length" class="text-xs text-gray-500">{{ scelte.length }} {{ scelte.length === 1 ? 'selezionata' : 'selezionate' }}</span>
      <button type="button" :disabled="!scelte.length || salvando" @click="aggiungi"
        class="px-4 py-2 text-sm font-semibold text-white bg-indigo-600 hover:bg-indigo-700 rounded-lg disabled:opacity-50">
        {{ salvando ? 'Aggiungo…' : 'Aggiungi al sinistro' }}
      </button>
    </div>
  </div>
</template>

<script setup lang="ts">
import { onMounted, ref, watch } from 'vue'
import axios from 'axios'
import type { SinistroBreve } from '@/Components/Email/CollegaSinistro.vue'

interface EmailDaAggiungere { id: number; direction: string; da: string; oggetto: string | null; anteprima: string; data: string; allegati: number; sinistro: SinistroBreve | null }

const props = defineProps<{ praticaId: number }>()
const emit = defineEmits<{ chiudi: []; aggiunte: [] }>()

const cerca = ref('')
const email = ref<EmailDaAggiungere[]>([])
const indirizzi = ref<string[]>([])
const scelte = ref<number[]>([])
const caricando = ref(false)
const salvando = ref(false)
const errore = ref<string | null>(null)

let ultima = 0
async function carica() {
  const mia = ++ultima
  caricando.value = true
  try {
    const { data } = await axios.get(route('pratiche.email.da-aggiungere', props.praticaId), { params: { q: cerca.value.trim() || undefined } })
    if (mia !== ultima) return
    email.value = data.email
    if (!cerca.value.trim()) indirizzi.value = data.indirizzi
  } catch {
    if (mia === ultima) errore.value = 'Non sono riuscito a caricare le email.'
  } finally {
    if (mia === ultima) caricando.value = false
  }
}
onMounted(carica)

let timer: ReturnType<typeof setTimeout> | undefined
watch(cerca, (q) => {
  clearTimeout(timer)
  if (q.trim().length === 1) return
  timer = setTimeout(carica, 300)
})

async function aggiungi() {
  salvando.value = true
  errore.value = null
  let fallite = 0
  for (const id of scelte.value) {
    try {
      await axios.post(route('email.messaggi.sinistro', id), { pratica_id: props.praticaId, sposta: true })
    } catch {
      fallite++
    }
  }
  salvando.value = false
  if (fallite) {
    errore.value = `${fallite} email non aggiunte, riprova.`
    await carica()
    return
  }
  scelte.value = []
  emit('aggiunte')
}

const data = (iso: string) => new Date(iso).toLocaleString('it-IT', { day: '2-digit', month: '2-digit', year: '2-digit', hour: '2-digit', minute: '2-digit' })
</script>
