<template>
  <div class="bg-white rounded-xl border border-gray-200 shadow-sm overflow-hidden mb-6">
    <div class="flex items-center gap-3 px-5 py-3.5 bg-[#075E54]">
      <svg class="w-5 h-5 text-white shrink-0" viewBox="0 0 24 24" fill="currentColor">
        <path d="M17.472 14.382c-.297-.149-1.758-.867-2.03-.967-.273-.099-.471-.148-.67.15-.197.297-.767.966-.94 1.164-.173.199-.347.223-.644.075-.297-.15-1.255-.463-2.39-1.475-.883-.788-1.48-1.761-1.653-2.059-.173-.297-.018-.458.13-.606.134-.133.298-.347.446-.52.149-.174.198-.298.298-.497.099-.198.05-.371-.025-.52-.075-.149-.669-1.612-.916-2.207-.242-.579-.487-.5-.669-.51-.173-.008-.371-.01-.57-.01-.198 0-.52.074-.792.372-.272.297-1.04 1.016-1.04 2.479 0 1.462 1.065 2.875 1.213 3.074.149.198 2.096 3.2 5.077 4.487.709.306 1.262.489 1.694.625.712.227 1.36.195 1.871.118.571-.085 1.758-.719 2.006-1.413.248-.694.248-1.289.173-1.413-.074-.124-.272-.198-.57-.347m-5.421 7.403h-.004a9.87 9.87 0 01-5.031-1.378l-.361-.214-3.741.982.998-3.648-.235-.374a9.86 9.86 0 01-1.51-5.26c.001-5.45 4.436-9.884 9.888-9.884 2.64 0 5.122 1.03 6.988 2.898a9.825 9.825 0 012.893 6.994c-.003 5.45-4.437 9.884-9.885 9.884m8.413-18.297A11.815 11.815 0 0012.05 0C5.495 0 .16 5.335.157 11.892c0 2.096.547 4.142 1.588 5.945L.057 24l6.305-1.654a11.882 11.882 0 005.683 1.448h.005c6.554 0 11.89-5.335 11.893-11.893a11.821 11.821 0 00-3.48-8.413z"/>
      </svg>
      <span class="text-white font-semibold text-sm">Comunicazione WhatsApp</span>
    </div>

    <!-- Nessun numero configurato -->
    <div v-if="loaded && !phoneNumber" class="p-6 text-center">
      <p class="text-sm text-gray-500">
        Il cliente di questo sinistro non ha un numero di cellulare: senza, i messaggi WhatsApp non partono.
      </p>
      <Link v-if="clienteId" :href="route('clienti.edit', { cliente: clienteId, ritorno: $page.url })" class="text-sm text-indigo-600 hover:underline mt-1 inline-block">
        Aggiungi il numero del cliente →
      </Link>
    </div>

    <!-- Numero usato da più sinistri: qui solo i messaggi di questo -->
    <div v-if="loaded && condiviso" class="flex flex-wrap items-center gap-x-3 gap-y-1 px-5 py-2 bg-amber-50 border-b border-amber-100 text-xs text-amber-900">
      <span>
        Questo numero è usato anche in {{ sinistri.length - 1 }} {{ sinistri.length - 1 === 1 ? 'altro sinistro' : 'altri sinistri' }}.
        <template v-if="!tuttaLaChat">Vedi solo i messaggi di questo sinistro<template v-if="nascosti"> ({{ nascosti }} nascosti)</template>.</template>
        <template v-else>Vedi tutta la chat: con «Metti qui» sposti un messaggio in questo sinistro.</template>
      </span>
      <button type="button" class="font-semibold underline ml-auto" @click="tuttaLaChat = !tuttaLaChat">{{ tuttaLaChat ? 'Solo questo sinistro' : 'Mostra tutta la chat' }}</button>
    </div>

    <!-- Chat -->
    <div v-if="loaded && phoneNumber" class="h-[520px]">
      <MessageThread
        :finestra-aperta="finestraAperta"
        :templates="templatesChat"
        :conversation="conversation"
        :sinistri="sinistri"
        :pratica-fissa="praticaId"
        :mostra-sinistro="condiviso && tuttaLaChat"
        :spostabili="condiviso"
        @sposta="sposta"
        :messages="visibili"
        :loading="messagesLoading"
        :sending="sending"
        :send-error="sendError"
        :disabled="!sessionConnected"
        @send="sendMessage"
        @deleted="(id: number) => { messages = messages.filter((x) => x.id !== id) }"
      />
    </div>

    <div v-if="!loaded" class="p-6 flex justify-center">
      <svg class="animate-spin w-6 h-6 text-gray-400" fill="none" viewBox="0 0 24 24">
        <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"/>
        <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v8H4z"/>
      </svg>
    </div>
  </div>
</template>

<script setup lang="ts">
import { computed, ref, onMounted } from 'vue'
import type { SinistroBreve } from '@/Components/Email/CollegaSinistro.vue'
import axios from 'axios'
import { Link, usePage } from '@inertiajs/vue3'
import { useEcho } from '@laravel/echo-vue'
import MessageThread from './MessageThread.vue'
import type { Message, InvioChat, TemplateChat } from './MessageThread.vue'

const finestraAperta = ref<boolean | null>(null)
const templatesChat = ref<TemplateChat[] | null>(null)
import type { ConversationSummary } from './ConversationList.vue'
import type { PageProps } from '@/types'

const props = defineProps<{ praticaId: number }>()

const sinistri = ref<SinistroBreve[]>([])
const condiviso = computed(() => sinistri.value.length > 1)
const tuttaLaChat = ref(false)
// Numero di più sinistri: di base solo i messaggi di questo (gli altri con «Mostra tutta la chat»).
const visibili = computed(() => !condiviso.value || tuttaLaChat.value ? messages.value : messages.value.filter((m) => m.praticaId === props.praticaId))
const nascosti = computed(() => messages.value.length - visibili.value.length)

async function sposta(id: number, praticaId: number | null) {
  try {
    await axios.post(route('whatsapp.messaggi.sinistro', id), { pratica_id: praticaId })
    const m = messages.value.find((x) => x.id === id)
    if (m) m.praticaId = praticaId
  } catch {
    sendError.value = 'Non sono riuscito a spostare il messaggio, riprova.'
  }
}

const page = usePage<PageProps>()
const tenantId = page.props.auth.user.tenant_id

const loaded            = ref(false)
const phoneNumber        = ref<string | null>(null)
const clienteId          = ref<number | null>(null)
const sessionConnected    = ref(false)
const conversation        = ref<ConversationSummary | null>(null)
const messages             = ref<Message[]>([])
const messagesLoading      = ref(false)
const sending               = ref(false)
const sendError              = ref<string | null>(null)

async function load() {
  const { data } = await axios.get(route('pratiche.whatsapp', props.praticaId))
  phoneNumber.value = data.phoneNumber
  clienteId.value = data.clienteId ?? null
  sessionConnected.value = data.sessionConnected
  conversation.value = data.conversation
  sinistri.value = data.sinistri ?? []
  loaded.value = true

  if (conversation.value) {
    messagesLoading.value = true
    try {
      const res = await axios.get(route('whatsapp.conversations.messages', conversation.value.id), { params: { pratica_id: props.praticaId } })
      messages.value = res.data.messages
      finestraAperta.value = res.data.finestraAperta ?? null
      templatesChat.value = res.data.templates ?? null
    } finally {
      messagesLoading.value = false
    }
  }
}

async function sendMessage(payload: InvioChat) {
  const body = payload.body ?? ''
  if (!conversation.value) return
  sending.value = true
  sendError.value = null
  try {
    const { data } = await axios.post(route('whatsapp.conversations.store', conversation.value.id), { body: payload.body, template_id: payload.templateId, params: payload.params, pratica_id: props.praticaId })
    messages.value.push(data.message)
    if (data.errore) sendError.value = `Non inviato: ${data.errore}`
  } catch (e: any) {
    sendError.value = e?.response?.data?.message ?? 'Invio non riuscito. Riprova.'
  } finally {
    sending.value = false
  }
}

onMounted(load)

if (tenantId) {
  const channel = `whatsapp.${tenantId}`

  useEcho<{ conversation: ConversationSummary; message: Message }>(channel, '.message', (e) => {
    if (!conversation.value || e.conversation.id !== conversation.value.id) return
    conversation.value = { ...conversation.value, ...e.conversation, unreadCount: 0 }
    messages.value.push(e.message)
  })

  useEcho<{ messageId: number; status: string }>(channel, '.ack', (e) => {
    const m = messages.value.find((msg) => msg.id === e.messageId)
    if (m) m.status = e.status
  })
}
</script>
