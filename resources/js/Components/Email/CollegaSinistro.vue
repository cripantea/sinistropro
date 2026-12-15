<template>
  <div class="text-xs">
    <div class="flex flex-wrap items-center gap-2">
      <Link v-if="sinistro" :href="route('pratiche.show', sinistro.id)"
        class="inline-flex items-center gap-1 rounded-full bg-amber-50 border border-amber-200 text-amber-800 px-2 py-0.5 font-medium hover:bg-amber-100 max-w-full truncate"
        :title="'Apri il sinistro ' + sinistro.etichetta">
        <svg class="w-3.5 h-3.5 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13.828 10.172a4 4 0 00-5.656 0l-4 4a4 4 0 105.656 5.656l1.102-1.101m-.758-4.899a4 4 0 005.656 0l4-4a4 4 0 00-5.656-5.656l-1.1 1.1"/></svg>
        <span class="truncate">Sinistro {{ sinistro.etichetta }}</span>
      </Link>
      <button v-if="!aperto" type="button" class="font-semibold text-indigo-600 hover:underline" @click="apri">
        {{ sinistro ? 'Cambia sinistro' : 'Collega a un sinistro' }}
      </button>
    </div>

    <div v-if="aperto" class="mt-2 rounded-lg border border-gray-200 bg-white p-2 shadow-sm max-w-md">
      <p v-if="sinistro" class="text-gray-500 mb-1.5">Ora è nel sinistro {{ sinistro.etichetta }}: scegliendone un altro la sposti.</p>
      <input ref="campo" v-model="cerca" type="text" placeholder="Numero sinistro, nome cliente o targa…"
        class="w-full text-sm border border-gray-300 rounded-lg px-2.5 py-1.5" @keydown.esc="chiudi" />
      <p v-if="caricando" class="text-gray-400 mt-1.5">Cerco…</p>
      <p v-else-if="cerca.trim().length >= 2 && !risultati.length" class="text-gray-400 mt-1.5">Nessun sinistro trovato.</p>
      <ul v-if="risultati.length" class="mt-1.5 max-h-56 overflow-y-auto divide-y divide-gray-100">
        <li v-for="r in risultati" :key="r.id">
          <button type="button" :disabled="salvando || r.id === sinistro?.id" class="w-full text-left px-2 py-1.5 rounded hover:bg-indigo-50 disabled:opacity-50 flex items-center gap-2"
            @click="collega(r)">
            <span class="font-medium text-gray-800">{{ r.numero }}</span>
            <span class="text-gray-500 truncate">{{ r.cliente }}</span>
            <span v-if="r.chiuso" class="ml-auto text-[10px] text-gray-400 shrink-0">chiuso</span>
          </button>
        </li>
      </ul>
      <p v-if="errore" class="text-red-600 mt-1.5">{{ errore }}</p>
      <div class="flex justify-end mt-1.5">
        <button type="button" class="text-gray-500 hover:underline" @click="chiudi">Annulla</button>
      </div>
    </div>
  </div>
</template>

<script setup lang="ts">
import { nextTick, ref, watch } from 'vue'
import axios from 'axios'
import { Link } from '@inertiajs/vue3'

export interface SinistroBreve { id: number; numero: string; cliente: string | null; etichetta: string; chiuso: boolean }

const props = defineProps<{ messageId: number; sinistro: SinistroBreve | null }>()
const emit = defineEmits<{ cambiato: [sinistro: SinistroBreve | null] }>()

const aperto = ref(false)
const cerca = ref('')
const risultati = ref<SinistroBreve[]>([])
const caricando = ref(false)
const salvando = ref(false)
const errore = ref<string | null>(null)
const campo = ref<HTMLInputElement | null>(null)

function apri() {
  aperto.value = true
  errore.value = null
  nextTick(() => campo.value?.focus())
}
function chiudi() {
  aperto.value = false
  cerca.value = ''
  risultati.value = []
}

let timer: ReturnType<typeof setTimeout> | undefined
let ultima = 0
watch(cerca, (q) => {
  clearTimeout(timer)
  if (q.trim().length < 2) { risultati.value = []; return }
  timer = setTimeout(async () => {
    const mia = ++ultima
    caricando.value = true
    try {
      const { data } = await axios.get(route('sinistri.cerca'), { params: { q: q.trim() } })
      if (mia === ultima) risultati.value = data.sinistri
    } finally {
      if (mia === ultima) caricando.value = false
    }
  }, 250)
})

async function collega(r: SinistroBreve) {
  salvando.value = true
  errore.value = null
  try {
    const { data } = await axios.post(route('email.messaggi.sinistro', props.messageId), { pratica_id: r.id, sposta: true })
    emit('cambiato', data.sinistro)
    chiudi()
  } catch (e: any) {
    errore.value = e?.response?.data?.message ?? 'Non sono riuscito a collegarla, riprova.'
  } finally {
    salvando.value = false
  }
}
</script>
