<template>
  <AuthenticatedLayout>
    <template #header>
      <h2 class="text-xl font-semibold text-gray-800 leading-tight">WhatsApp</h2>
    </template>

    <!-- Attivo: lista chat + conversazione -->
    <div v-if="status === 'active'" class="h-[calc(100vh-3.5rem)] flex flex-col">
      <!-- Flash -->
      <Transition enter-active-class="transition" enter-from-class="opacity-0" leave-active-class="transition" leave-to-class="opacity-0">
        <div v-if="flash?.success" class="bg-green-50 border-l-4 border-green-500 px-4 py-3 text-sm text-green-800 mx-4 mt-4 rounded shrink-0">
          {{ flash.success }}
        </div>
      </Transition>

      <div class="flex items-center justify-between gap-3 px-4 py-2 bg-green-50 border-b border-green-100 shrink-0">
        <p class="text-xs text-green-700">
          <span class="inline-block w-1.5 h-1.5 rounded-full bg-green-500 mr-1.5"></span>
          Numero collegato — {{ phoneNumber ? `+${phoneNumber.replace(/^\+/, '')}` : '—' }}
        </p>
        <Link v-if="puoTemplate" :href="route('impostazioni.whatsapp-template.index')" class="text-xs font-semibold text-green-800 bg-white border border-green-200 rounded-lg px-3 py-1 hover:bg-green-100">🧩 Template WhatsApp</Link>
      </div>

      <div class="flex-1 flex min-h-0">
        <div class="w-80 border-r border-gray-200 bg-white shrink-0 min-h-0">
          <ConversationList
            ref="lista"
            :conversations="conversations"
            :selected-id="selectedConversationId"
            @select="selectConversation"
            @start="apriChat"
          />
          <p v-if="erroreApri" class="px-4 py-2 text-xs text-red-600 bg-red-50">{{ erroreApri }}</p>
        </div>
        <div class="flex-1 min-h-0">
          <MessageThread
            :finestra-aperta="finestraAperta"
        :templates="templatesChat"
        :conversation="selectedConversation"
            :sinistri="sinistriChat"
            :mostra-sinistro="sinistriChat.length > 1"
            :messages="messages"
            :loading="messagesLoading"
            :sending="sending"
            :send-error="sendError"
            @send="sendMessage"
            @deleted="(id: number) => { messages = messages.filter((x) => x.id !== id) }"
          />
        </div>
      </div>
    </div>

    <!-- Altri stati: card centrata -->
    <div v-else>
      <Transition enter-active-class="transition" enter-from-class="opacity-0" leave-active-class="transition" leave-to-class="opacity-0">
        <div v-if="flash?.success" class="bg-green-50 border-l-4 border-green-500 px-4 py-3 text-sm text-green-800 mx-4 mt-4 rounded">
          {{ flash.success }}
        </div>
      </Transition>

    <div class="py-6 max-w-3xl mx-auto px-4 sm:px-6 lg:px-8">
      <div class="bg-white rounded-xl border border-gray-200 shadow-sm p-8 text-center">

        <div class="w-14 h-14 mx-auto rounded-full bg-gray-100 flex items-center justify-center mb-4">
          <svg class="w-7 h-7 text-gray-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M18.364 5.636L5.636 18.364M12 3a9 9 0 100 18 9 9 0 000-18z"/>
          </svg>
        </div>
        <h3 class="text-lg font-semibold text-gray-800">Nessun numero WhatsApp collegato</h3>

        <template v-if="canConnect">
          <p class="text-sm text-gray-500 mt-1 mb-5">
            Collega il numero WhatsApp Business del tuo team: resterà attivo anche sull'app del telefono.
          </p>
          <div class="flex justify-center">
            <EmbeddedSignupButton
              :token="fusionwaToken"
              :fusionwa-base-url="fusionwaBaseUrl"
              :tenant-id="tenantId ?? ''"
              @connected="onConnected"
            />
          </div>
        </template>
        <p v-else class="text-sm text-gray-500 mt-1">
          Contatta l'amministratore del tuo team per collegare un numero WhatsApp a questo tenant.
        </p>

      </div>
    </div>
    </div>
  </AuthenticatedLayout>
</template>

<script setup lang="ts">
import { ref, computed, watch } from 'vue'
import axios from 'axios'
import { usePage } from '@inertiajs/vue3'
import { useEcho } from '@laravel/echo-vue'
import { Link } from '@inertiajs/vue3'
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue'
import ConversationList from '@/Components/Whatsapp/ConversationList.vue'
import type { ConversationSummary } from '@/Components/Whatsapp/ConversationList.vue'
import MessageThread from '@/Components/Whatsapp/MessageThread.vue'
import type { Message, InvioChat, TemplateChat } from '@/Components/Whatsapp/MessageThread.vue'
import type { SinistroBreve } from '@/Components/Email/CollegaSinistro.vue'

const finestraAperta = ref<boolean | null>(null)
const templatesChat = ref<TemplateChat[] | null>(null)
// Sinistri che usano il numero della chat aperta (più di uno: si sceglie per quale è il messaggio).
const sinistriChat = ref<SinistroBreve[]>([])
import EmbeddedSignupButton from '@/Components/Whatsapp/EmbeddedSignupButton.vue'
import type { PageProps } from '@/types'

interface SessionProps {
  status: 'pending' | 'active' | 'disabled'
  phoneNumber: string | null
}

const props = defineProps<{
  session: SessionProps
  fusionwaToken: string | null
  fusionwaBaseUrl: string
}>()
const page  = usePage<PageProps>()
const flash = computed(() => page.props.flash)

const tenantId = computed(() => page.props.auth.user.tenant_id)
const canConnect = computed(() => page.props.auth.user.role === 'tenant-admin')

const status      = ref(props.session.status)
const phoneNumber = ref(props.session.phoneNumber)

function onConnected(session: { status: string; phoneNumber: string | null }) {
  status.value = session.status as SessionProps['status']
  phoneNumber.value = session.phoneNumber
}

// ── Conversazioni + messaggi ────────────────────────────────────────────────
const conversations         = ref<ConversationSummary[]>([])
const selectedConversationId = ref<number | null>(null)
const messages               = ref<Message[]>([])
const messagesLoading        = ref(false)
const sending                = ref(false)
const sendError               = ref<string | null>(null)

const selectedConversation = computed(
  () => conversations.value.find((c) => c.id === selectedConversationId.value) ?? null
)

async function loadConversations() {
  const { data } = await axios.get(route('whatsapp.conversations.index'))
  conversations.value = data.conversations
}

// "Nuova chat": apre (o ritrova) la chat con un cliente, un contatto o un numero scritto a mano.
const lista = ref<InstanceType<typeof ConversationList> | null>(null)
const erroreApri = ref<string | null>(null)
async function apriChat(dati: { telefono: string; nome: string | null }) {
  erroreApri.value = null
  try {
    const { data } = await axios.post(route('whatsapp.conversations.apri'), dati)
    if (!conversations.value.some((c) => c.id === data.conversation.id)) conversations.value.unshift(data.conversation)
    lista.value?.svuota()
    await selectConversation(data.conversation.id)
  } catch (e: any) {
    erroreApri.value = e?.response?.data?.message ?? 'Chat non aperta. Riprova.'
  }
}

async function selectConversation(id: number) {
  sinistriChat.value = []
  selectedConversationId.value = id
  messagesLoading.value = true
  const conv = conversations.value.find((c) => c.id === id)
  if (conv) conv.unreadCount = 0
  try {
    const { data } = await axios.get(route('whatsapp.conversations.messages', id))
    messages.value = data.messages
      finestraAperta.value = data.finestraAperta ?? null
      templatesChat.value = data.templates ?? null
      sinistriChat.value = data.sinistri ?? []
  } finally {
    messagesLoading.value = false
  }
}

async function sendMessage(payload: InvioChat) {
  const body = payload.body ?? ''
  if (!selectedConversationId.value) return
  sending.value = true
  sendError.value = null
  try {
    const { data } = await axios.post(route('whatsapp.conversations.store', selectedConversationId.value), { body: payload.body, template_id: payload.templateId, params: payload.params, pratica_id: payload.praticaId ?? null })
    messages.value.push(data.message)
    if (data.errore) sendError.value = `Non inviato: ${data.errore}`
    const conv = conversations.value.find((c) => c.id === selectedConversationId.value)
    if (conv) {
      conv.lastMessagePreview = body.slice(0, 200)
      conv.lastMessageAt = data.message.createdAt
    }
  } catch (e: any) {
    sendError.value = e?.response?.data?.message ?? 'Invio non riuscito. Riprova.'
  } finally {
    sending.value = false
  }
}

function upsertConversation(summary: ConversationSummary, isOpen: boolean) {
  const existing = conversations.value.find((c) => c.id === summary.id)
  // Il nome della rubrica (cliente/contatto) resta: gli eventi in tempo reale portano solo il nome profilo.
  const merged = { ...summary, contactName: existing?.contactName || summary.contactName, unreadCount: isOpen ? 0 : summary.unreadCount }
  if (existing) {
    Object.assign(existing, merged)
  } else {
    conversations.value.unshift(merged)
  }
  conversations.value.sort((a, b) => {
    if (!a.lastMessageAt) return 1
    if (!b.lastMessageAt) return -1
    return new Date(b.lastMessageAt).getTime() - new Date(a.lastMessageAt).getTime()
  })
}

watch(status, (value) => {
  if (value === 'active' && conversations.value.length === 0) {
    loadConversations()
  }
}, { immediate: true })

// ── Realtime ─────────────────────────────────────────────────────────────
if (tenantId.value) {
  const channel = `whatsapp.${tenantId.value}`

  useEcho<{ conversation: ConversationSummary; message: Message }>(channel, '.message', (e) => {
    const isOpen = selectedConversationId.value === e.conversation.id
    upsertConversation(e.conversation, isOpen)
    if (isOpen) {
      messages.value.push(e.message)
    }
  })

  useEcho<{ messageId: number; status: string }>(channel, '.ack', (e) => {
    const m = messages.value.find((msg) => msg.id === e.messageId)
    if (m) m.status = e.status
  })
}

// I template li gestisce chi ha le Impostazioni (amministratore dell'agenzia o superadmin).
const puoTemplate = computed(() => ['tenant-admin', 'superadmin'].includes((usePage().props as any).auth?.user?.role) || !!(usePage().props as any).auth?.impersonating)
</script>
