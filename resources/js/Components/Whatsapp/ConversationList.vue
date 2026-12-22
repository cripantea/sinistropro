<template>
  <div class="flex flex-col h-full">
    <!-- Come WhatsApp Web: titolo, nuova chat, ricerca e filtro "Da leggere" -->
    <div class="px-3 pt-3 pb-2 border-b border-gray-200 shrink-0 space-y-2">
      <div class="flex items-center justify-between">
        <h3 class="text-base font-semibold text-gray-800">Chat</h3>
        <button type="button" title="Nuova chat" aria-label="Nuova chat" @click="nuovaChat"
          class="w-8 h-8 rounded-full flex items-center justify-center text-gray-600 hover:bg-gray-100">
          <svg class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M12 20h9M16.5 3.5a2.1 2.1 0 013 3L7 19l-4 1 1-4 12.5-12.5z"/></svg>
        </button>
      </div>
      <div class="relative">
        <svg class="w-4 h-4 text-gray-400 absolute left-3 top-1/2 -translate-y-1/2" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><circle cx="11" cy="11" r="7"/><path stroke-linecap="round" d="M20 20l-3.5-3.5"/></svg>
        <input ref="campo" v-model="q" type="search" placeholder="Cerca o inizia una nuova chat"
          class="w-full rounded-lg bg-gray-100 border-0 pl-9 pr-3 py-2 text-sm focus:ring-2 focus:ring-green-500 focus:bg-white"
          @keydown.esc="q = ''" @keydown.enter="invio" />
      </div>
      <div class="flex gap-1.5">
        <button v-for="f in filtri" :key="f.id" type="button" @click="filtro = f.id"
          class="text-xs rounded-full px-3 py-1 transition"
          :class="filtro === f.id ? 'bg-green-100 text-green-800 font-semibold' : 'bg-gray-100 text-gray-600 hover:bg-gray-200'">
          {{ f.label }}<span v-if="f.id === 'da_leggere' && nonLette" class="ml-1">{{ nonLette }}</span>
        </button>
      </div>
    </div>

    <div class="flex-1 overflow-y-auto">
      <!-- Numero scritto a mano che non ha ancora una chat -->
      <button v-if="numeroNuovo" type="button" @click="$emit('start', { telefono: numeroNuovo, nome: null })"
        class="w-full px-4 py-3 flex items-center gap-3 hover:bg-gray-50 text-left border-b border-gray-100">
        <div class="w-10 h-10 rounded-full bg-green-500 text-white flex items-center justify-center shrink-0">
          <svg class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" d="M12 5v14M5 12h14"/></svg>
        </div>
        <div class="min-w-0">
          <p class="text-sm font-medium text-gray-800">Scrivi a {{ formatPhone(numeroNuovo) }}</p>
          <p class="text-xs text-gray-500">Nuova chat con questo numero</p>
        </div>
      </button>

      <p v-if="q && chatVisibili.length" class="px-4 pt-3 pb-1 text-xs font-semibold text-green-700 uppercase tracking-wide">Chat</p>
      <ul class="divide-y divide-gray-100">
        <li v-for="c in chatVisibili" :key="c.id" @click="$emit('select', c.id)"
          class="px-4 py-3 cursor-pointer transition-colors flex items-center gap-3"
          :class="c.id === selectedId ? 'bg-green-50' : 'hover:bg-gray-50'">
          <div v-if="c.contactName" class="w-10 h-10 rounded-full bg-[#075E54] text-white flex items-center justify-center text-sm font-semibold shrink-0">
            {{ initials(c.contactName) }}
          </div>
          <div v-else class="w-10 h-10 rounded-full bg-gray-200 text-gray-400 flex items-center justify-center shrink-0">
            <svg class="w-6 h-6" fill="currentColor" viewBox="0 0 24 24"><circle cx="12" cy="8" r="4"/><path d="M4 20c0-4 3.6-6 8-6s8 2 8 6z"/></svg>
          </div>
          <div class="flex-1 min-w-0">
            <div class="flex items-center justify-between gap-2">
              <span class="text-sm font-medium text-gray-800 truncate">{{ c.contactName || formatPhone(c.phoneNumber) }}</span>
              <span v-if="c.lastMessageAt" class="text-[11px] shrink-0" :class="c.unreadCount > 0 ? 'text-green-600 font-semibold' : 'text-gray-400'">{{ quando(c.lastMessageAt) }}</span>
            </div>
            <div class="flex items-center justify-between gap-2 mt-0.5">
              <span class="text-xs text-gray-500 truncate">{{ c.lastMessagePreview || (c.contactName ? formatPhone(c.phoneNumber) : '—') }}</span>
              <span v-if="c.unreadCount > 0"
                class="shrink-0 bg-green-500 text-white text-[11px] font-semibold rounded-full min-w-[18px] h-[18px] flex items-center justify-center px-1">
                {{ c.unreadCount }}
              </span>
            </div>
          </div>
        </li>
      </ul>

      <!-- Clienti e contatti della rubrica senza chat -->
      <template v-if="q && contattiVisibili.length">
        <p class="px-4 pt-3 pb-1 text-xs font-semibold text-green-700 uppercase tracking-wide">Clienti e contatti</p>
        <ul class="divide-y divide-gray-100">
          <li v-for="r in contattiVisibili" :key="r.telefono" @click="$emit('start', { telefono: r.telefono, nome: r.nome })"
            class="px-4 py-3 cursor-pointer hover:bg-gray-50 flex items-center gap-3">
            <div class="w-10 h-10 rounded-full bg-gray-200 text-gray-600 flex items-center justify-center text-sm font-semibold shrink-0">
              {{ initials(r.nome) }}
            </div>
            <div class="min-w-0">
              <p class="text-sm font-medium text-gray-800 truncate">{{ r.nome }}</p>
              <p class="text-xs text-gray-500">{{ formatPhone(r.telefono) }} · {{ r.tipo === 'cliente' ? 'Cliente' : 'Rubrica' }}</p>
            </div>
          </li>
        </ul>
      </template>

      <p v-if="cercando && q" class="px-4 py-3 text-xs text-gray-400">Cerco nei clienti…</p>
      <div v-if="!chatVisibili.length && !contattiVisibili.length && !numeroNuovo && !cercando"
        class="px-6 py-10 text-center text-sm text-gray-400">
        <template v-if="q">Nessun risultato per «{{ q }}». Per scrivere a un numero nuovo, digitalo intero.</template>
        <template v-else-if="filtro === 'da_leggere'">Nessuna chat da leggere.</template>
        <template v-else>Nessuna conversazione ancora. Cerca un cliente o scrivi un numero per iniziare.</template>
      </div>
    </div>
  </div>
</template>

<script setup lang="ts">
import { computed, ref, watch } from 'vue'
import axios from 'axios'

export interface ConversationSummary {
  id: number
  phoneNumber: string
  contactName: string | null
  lastMessagePreview: string | null
  lastMessageAt: string | null
  unreadCount: number
}
interface Contatto { tipo: 'cliente' | 'contatto'; nome: string; telefono: string }

const props = defineProps<{ conversations: ConversationSummary[]; selectedId: number | null }>()
const emit = defineEmits<{ select: [id: number]; start: [dati: { telefono: string; nome: string | null }] }>()

const q = ref('')
const campo = ref<HTMLInputElement | null>(null)
const filtro = ref<'tutte' | 'da_leggere'>('tutte')
const filtri = [{ id: 'tutte' as const, label: 'Tutte' }, { id: 'da_leggere' as const, label: 'Da leggere' }]
const nonLette = computed(() => props.conversations.filter((c) => c.unreadCount > 0).length)

// Confronto senza maiuscole, accenti e spazi; i numeri anche senza prefisso 39.
const pulisci = (s: string) => s.toLowerCase().normalize('NFD').replace(/[̀-ͯ]/g, '')
const cifre = (s: string) => s.replace(/\D/g, '')
const senzaPrefisso = (n: string) => (n.length > 10 && n.startsWith('39') ? n.slice(2) : n)

const chatVisibili = computed(() => {
  let lista = props.conversations
  if (filtro.value === 'da_leggere') lista = lista.filter((c) => c.unreadCount > 0)
  const testo = pulisci(q.value.trim())
  if (!testo) return lista
  const num = senzaPrefisso(cifre(q.value))
  return lista.filter((c) =>
    pulisci(c.contactName ?? '').includes(testo)
    || (num.length >= 2 && c.phoneNumber.includes(num))
    || pulisci(c.lastMessagePreview ?? '').includes(testo))
})

// Rubrica: ricerca sul server mentre si scrive (clienti e contatti), senza quelli che hanno già una chat.
const risultati = ref<Contatto[]>([])
const cercando = ref(false)
let timer: ReturnType<typeof setTimeout> | undefined
let ultima = 0
watch(q, (v) => {
  clearTimeout(timer)
  const testo = v.trim()
  if (testo.length < 2) { risultati.value = []; cercando.value = false; return }
  cercando.value = true
  timer = setTimeout(async () => {
    const mia = ++ultima
    try {
      const { data } = await axios.get(route('whatsapp.cerca'), { params: { q: testo } })
      if (mia === ultima) risultati.value = data.risultati
    } finally {
      if (mia === ultima) cercando.value = false
    }
  }, 250)
})
const conChat = computed(() => new Set(props.conversations.map((c) => c.phoneNumber)))
const contattiVisibili = computed(() => risultati.value.filter((r) => !conChat.value.has(r.telefono)))

// Numero intero scritto a mano (almeno 9 cifre) senza chat né contatto: "Scrivi a …".
const numeroNuovo = computed(() => {
  const t = q.value.trim()
  if (!/^[+\d][\d\s./-]*$/.test(t)) return null
  let n = cifre(t)
  if (t.startsWith('00')) n = n.slice(2)
  else if (!t.startsWith('+') && n.length <= 10 && !n.startsWith('39')) n = '39' + n
  if (n.length < 11 || n.length > 15) return null
  if (conChat.value.has(n) || risultati.value.some((r) => r.telefono === n)) return null
  return n
})

function invio() {
  if (chatVisibili.value.length === 1) emit('select', chatVisibili.value[0].id)
  else if (!chatVisibili.value.length && contattiVisibili.value.length === 1) emit('start', { telefono: contattiVisibili.value[0].telefono, nome: contattiVisibili.value[0].nome })
  else if (numeroNuovo.value && !chatVisibili.value.length) emit('start', { telefono: numeroNuovo.value, nome: null })
}
function nuovaChat() {
  filtro.value = 'tutte'
  campo.value?.focus()
}
defineExpose({ svuota: () => { q.value = '' } })

function initials(name: string): string {
  return name.split(' ').filter(Boolean).slice(0, 2).map((w) => w[0]).join('').toUpperCase()
}
function formatPhone(phone: string): string {
  // +39 389 654 2866
  if (phone.startsWith('39') && phone.length >= 11) {
    const n = phone.slice(2)
    return `+39 ${n.slice(0, 3)} ${n.slice(3, 6)} ${n.slice(6)}`
  }
  return `+${phone}`
}
// Come WhatsApp: ora se oggi, "Ieri", giorno della settimana, poi data.
function quando(iso: string): string {
  const d = new Date(iso)
  const oggi = new Date()
  const giorni = Math.floor((new Date(oggi.toDateString()).getTime() - new Date(d.toDateString()).getTime()) / 86400000)
  if (giorni <= 0) return d.toLocaleTimeString('it-IT', { hour: '2-digit', minute: '2-digit' })
  if (giorni === 1) return 'Ieri'
  if (giorni < 7) return d.toLocaleDateString('it-IT', { weekday: 'long' })
  return d.toLocaleDateString('it-IT', { day: '2-digit', month: '2-digit', year: '2-digit' })
}
</script>
