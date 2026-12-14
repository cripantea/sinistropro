<script setup lang="ts">
import { computed, onBeforeUnmount, onMounted, reactive, ref, watch } from 'vue'
import { Head, Link, router, useForm, usePage } from '@inertiajs/vue3'
import { loadStripe, type StripeEmbeddedCheckout } from '@stripe/stripe-js'
import axios from 'axios'
import InputError from '@/Components/InputError.vue'
import CookieBanner from '@/Components/CookieBanner.vue'
import FusionsoftBadge from '@/Components/FusionsoftBadge.vue'
import SinistroProLogo from '@/Components/SinistroProLogo.vue'
import TornaAlSito from '@/Components/TornaAlSito.vue'
import { pageView, track } from '@/tracking'
import type { PageProps } from '@/types'

// Tre passi nella stessa pagina: 1) account, 2) carta per la prova (modulo Stripe incorporato),
// 3) prenotazione della call col tecnico (calendario del CRM incorporato).
const props = defineProps<{
  passo?: 'account' | 'carta' | 'onboarding' | 'demo'
  bookingUrl?: string
  provaFinoAl?: string
  agenzia?: string
  giorniProva?: number
  prezzoMensile?: number
  stripeKey?: string | null
  attivita?: { value: string; label: string }[]
  sinistri?: string[]
}>()

const passoCarta = computed(() => props.passo === 'carta')
const passoTecnico = computed(() => props.passo === 'onboarding')
const passoDemo = computed(() => props.passo === 'demo')
const demoPrenotata = ref(false)
const numeroPasso = computed(() => (passoTecnico.value ? 3 : passoCarta.value ? 2 : 1))

// ── Passo 1: account ──────────────────────────────────────────────────
const form = useForm({
  nome: '',
  agenzia: '',
  email: '',
  telefono: '',
  attivita: '',
  sinistri: '',
  password: '',
  sito: '', // campo nascosto anti-bot
})

const mostraPassword = ref(false)

// Controlli nel browser, uguali a quelli del server, mostrati quando si esce dal campo:
// l'errore arriva subito e non dopo l'invio. Il server resta l'unico che decide.
type Campo = 'nome' | 'agenzia' | 'email' | 'telefono' | 'attivita' | 'sinistri' | 'password'
const ordineCampi: Campo[] = ['nome', 'agenzia', 'email', 'telefono', 'attivita', 'sinistri', 'password']
const regole: Record<Campo, (v: string) => string> = {
  nome: (v) => (v.trim().length >= 2 ? '' : 'Scrivi nome e cognome.'),
  agenzia: (v) => (v.trim() ? '' : "Scrivi il nome dell'agenzia o dello studio."),
  email: (v) => (/^[^\s@]+@[^\s@]+\.[^\s@]{2,}$/.test(v.trim()) ? '' : "Controlla l'email: manca qualcosa."),
  telefono: (v) => (/^\+?[0-9 .\/-]{6,20}$/.test(v.trim()) ? '' : 'Scrivi un cellulare valido, ad esempio 333 123 4567.'),
  attivita: (v) => (v ? '' : 'Scegli una delle opzioni.'),
  sinistri: (v) => (v ? '' : 'Scegli una delle opzioni.'),
  password: (v) => (v.length >= 8 ? '' : 'La password deve avere almeno 8 caratteri.'),
}
const toccati = reactive<Partial<Record<Campo, boolean>>>({})
const erroreDi = (c: Campo) => form.errors[c] || (toccati[c] ? regole[c](form[c]) : '')
const esci = (c: Campo) => { toccati[c] = true }
const scrivi = (c: Campo) => { if (form.errors[c]) form.clearErrors(c) }
const scegli = (c: 'attivita' | 'sinistri', v: string) => { form[c] = v; toccati[c] = true; scrivi(c) }

const submit = () => {
  ordineCampi.forEach((c) => { toccati[c] = true })
  const primo = ordineCampi.find((c) => regole[c](form[c]))
  if (primo) {
    document.getElementById(primo)?.focus()
    return
  }
  form
    // Il server vuole l'email in minuscolo: il telefono spesso mette la maiuscola iniziale.
    .transform((d) => ({ ...d, email: d.email.trim().toLowerCase() }))
    .post(route('registrati'), {
      onFinish: () => form.reset('password'),
    })
}

// Pannello accanto al modulo: solo funzioni vere dell'app.
const benefici = [
  { titolo: 'Board per fasi, scadenze in vista', testo: 'Ogni sinistro nella sua fase, con il prossimo avviso sempre davanti.' },
  { titolo: 'Clienti e periti aggiornati da soli', testo: 'Email e WhatsApp partono dalla pratica, anche con le automazioni.' },
  { titolo: 'Documenti al sicuro', testo: 'Divisi per categoria dentro ogni pratica.' },
  { titolo: 'Configurabile come lavorate voi', testo: 'Fasi, campi, categorie e automazioni li decide la tua agenzia.' },
]
const prossimiPassi = [
  { titolo: "Crei l'account", testo: 'Adesso, in un minuto.' },
  { titolo: 'Inserisci la carta', testo: 'Oggi paghi 0 €, il primo addebito tra 30 giorni.' },
  { titolo: 'Un tecnico ti aiuta a impostarlo', testo: 'In videochiamata, sul tuo modo di lavorare.' },
]
const rassicurazioni = ['Nessun addebito per 30 giorni', 'Disdici con un clic', 'Assistenza in italiano', 'Prodotto Fusionsoft, Italia']

const campo = (errore?: string) => [
  'w-full border rounded-lg px-3 py-2.5 text-sm focus:outline-none focus:ring-2 transition',
  errore ? 'border-red-400 focus:ring-red-300' : 'border-gray-300 focus:ring-blue-300 focus:border-blue-500',
]

// ── Passo 2: carta ────────────────────────────────────────────────────
const contenitore = ref<HTMLElement | null>(null)
const caricamento = ref(true)
const errore = ref('')
let checkout: StripeEmbeddedCheckout | null = null

const fineProva = computed(() => {
  const d = new Date()
  d.setDate(d.getDate() + (props.giorniProva ?? 30))
  return d.toLocaleDateString('it-IT', { day: 'numeric', month: 'long' })
})

const prezzo = computed(() => {
  const v = (props.prezzoMensile ?? 9900) / 100
  return v.toLocaleString('it-IT', { minimumFractionDigits: Number.isInteger(v) ? 0 : 2, maximumFractionDigits: 2 }) + ' €'
})

let montando = false
async function montaPagamento() {
  if (montando) return
  montando = true
  if (!props.stripeKey || !contenitore.value) {
    caricamento.value = false
    return
  }
  try {
    const stripe = await loadStripe(props.stripeKey, { locale: 'it' })
    if (!stripe) throw new Error('Stripe non disponibile')
    checkout = await stripe.createEmbeddedCheckoutPage({
      fetchClientSecret: async () => {
        try {
          return (await axios.post(route('abbonamento.sessione'), { interval: 'month' })).data.clientSecret
        } catch (e) {
          // Stripe chiama questa funzione dopo il mount: un errore qui non arriva al catch sotto.
          errore.value = 'Non riusciamo a caricare il modulo di pagamento. Riprova tra poco o usa il pulsante qui sotto.'
          throw e
        }
      },
    })
    checkout.mount(contenitore.value)
  } catch (e) {
    errore.value = 'Non riusciamo a caricare il modulo di pagamento. Ricarica la pagina o usa il pulsante qui sotto.'
  } finally {
    caricamento.value = false
  }
}

// Senza chiave pubblica (o se il modulo non si carica): pagina Stripe classica.
const vaiAStripe = () => router.post(route('abbonamento.checkout'), { interval: 'month' })

// Pagina aperta direttamente (ricarica, link della barra): si parte al mount, quando il contenitore esiste.
// Dal passo 1 invece Inertia riusa questa stessa pagina: si parte quando compare il passo carta.
onMounted(() => {
  if (passoCarta.value && !checkout) montaPagamento()
  pageView()
  inviaEventoServer()
})

// Evento preparato dal server (registrazione, prova attivata): parte nel browser con lo stesso eventID.
function inviaEventoServer() {
  const t = usePage<PageProps>().props.flash?.traccia
  if (t) track(t)
}
watch(() => props.passo, () => { pageView(); inviaEventoServer() })
watch(passoCarta, (carta) => { if (carta && !checkout) montaPagamento() }, { flush: 'post' })
// ── Passo 3: call col tecnico ─────────────────────────────────────────
const altezzaCalendario = ref(640)

function messaggioCalendario(e: MessageEvent) {
  if (!props.bookingUrl || e.origin !== new URL(props.bookingUrl).origin) return
  if (e.data?.type === 'fusion-booking:height') altezzaCalendario.value = Math.max(400, Number(e.data.height) + 8)
  if (e.data?.type === 'fusion-booking:booked') track({ event: 'Schedule', canonico: passoDemo.value ? 'demo_booked' : 'onboarding_booked', eventID: `sp-${passoDemo.value ? 'demo' : 'tecnico'}-${e.data.start ?? ''}`, params: { content_name: passoDemo.value ? 'demo_20' : 'onboarding_45' } })
  // Demo: si resta qui con la conferma e il link per attivare la prova quando vuole.
  if (passoDemo.value) {
    if (e.data?.type === 'fusion-booking:booked') demoPrenotata.value = true
    return
  }
  if (e.data?.type === 'fusion-booking:booked' || e.data?.type === 'fusion-booking:redirect') {
    setTimeout(() => router.visit(route('registrati.inizia')), 2500)
  }
}

watch(() => passoTecnico.value || passoDemo.value, (calendario) => {
  window.removeEventListener('message', messaggioCalendario)
  if (calendario) window.addEventListener('message', messaggioCalendario)
}, { immediate: true })

onBeforeUnmount(() => {
  checkout?.destroy()
  window.removeEventListener('message', messaggioCalendario)
})
</script>

<template>
  <Head :title="passoDemo ? 'Prenota la demo — SinistroPro' : passoTecnico ? 'Prenota il tecnico — SinistroPro' : passoCarta ? 'Attiva la prova — SinistroPro' : 'Prova gratis 30 giorni — SinistroPro'" />

  <div class="min-h-screen bg-slate-50 flex flex-col">
    <header class="w-full px-4 sm:px-8 pt-5">
      <TornaAlSito />
    </header>

    <div class="flex-1 flex flex-col items-center justify-center px-4 py-8 sm:py-10">
    <div class="mb-6">
      <SinistroProLogo />
    </div>

    <!-- Passi -->
    <ol v-if="!passoDemo" class="flex items-center gap-2 sm:gap-3 text-xs font-semibold mb-6" aria-label="Passi della registrazione">
      <template v-for="(etichetta, i) in ['I tuoi dati', 'Attiva la prova', 'Configurazione']" :key="etichetta">
        <li v-if="i > 0" class="w-5 sm:w-8 h-px bg-gray-300" aria-hidden="true"></li>
        <li :class="i + 1 < numeroPasso ? 'text-emerald-700' : i + 1 === numeroPasso ? 'text-indigo-600' : 'text-gray-400'" :aria-current="i + 1 === numeroPasso ? 'step' : undefined">
          <span :class="['inline-flex w-5 h-5 items-center justify-center rounded-full', i + 1 < numeroPasso ? 'bg-emerald-100' : i + 1 === numeroPasso ? 'bg-indigo-600 text-white' : 'bg-gray-200']">{{ i + 1 < numeroPasso ? '✓' : i + 1 }}</span><span :class="['ml-1.5', i + 1 === numeroPasso ? '' : 'hidden sm:inline']">{{ etichetta }}</span>
        </li>
      </template>
    </ol>

    <!-- Passo 1: i tuoi dati. Modulo a sinistra, perché provarlo a destra (sopra, compatto, da telefono) -->
    <div v-if="!passoCarta && !passoTecnico && !passoDemo" class="w-full max-w-[1060px] grid gap-6 lg:gap-12 lg:grid-cols-[minmax(0,460px)_minmax(0,1fr)] items-start">

      <div class="order-2 lg:order-1 w-full max-w-[460px] mx-auto bg-white rounded-xl border border-gray-200 shadow-sm p-6 sm:p-8">
        <h1 class="text-xl font-bold text-gray-900">Prova SinistroPro gratis per 30 giorni</h1>
        <p class="text-gray-500 text-sm mt-1">Poi 99 € al mese IVA inclusa, per tutta l'agenzia. Disdici quando vuoi, con un clic.</p>

        <form @submit.prevent="submit" novalidate class="space-y-4 mt-6">
          <div>
            <label for="nome" class="field-label">Nome e cognome</label>
            <input id="nome" v-model="form.nome" type="text" name="name" autocomplete="name" autocapitalize="words" required autofocus placeholder="Mario Rossi"
                   :class="campo(erroreDi('nome'))" :aria-invalid="!!erroreDi('nome')" @blur="esci('nome')" @input="scrivi('nome')" />
            <InputError :message="erroreDi('nome')" class="mt-1.5" />
          </div>

          <div>
            <label for="agenzia" class="field-label">Nome dell'agenzia o dello studio</label>
            <input id="agenzia" v-model="form.agenzia" type="text" name="organization" autocomplete="organization" required placeholder="Agenzia Rossi Assicurazioni"
                   :class="campo(erroreDi('agenzia'))" :aria-invalid="!!erroreDi('agenzia')" @blur="esci('agenzia')" @input="scrivi('agenzia')" />
            <InputError :message="erroreDi('agenzia')" class="mt-1.5" />
          </div>

          <div>
            <label for="email" class="field-label">Email di lavoro</label>
            <input id="email" v-model="form.email" type="email" name="email" inputmode="email" autocomplete="email" autocapitalize="none" spellcheck="false" required placeholder="mario@agenzia.it"
                   :class="campo(erroreDi('email'))" :aria-invalid="!!erroreDi('email')" @blur="esci('email')" @input="scrivi('email')" />
            <InputError :message="erroreDi('email')" class="mt-1.5" />
            <p v-if="form.errors.email && form.errors.email.includes('accedi')" class="text-sm mt-1">
              <Link :href="route('login')" class="font-medium text-indigo-600 hover:text-indigo-700">Accedi</Link>
              <span class="text-gray-400"> · </span>
              <Link :href="route('password.request')" class="font-medium text-indigo-600 hover:text-indigo-700">Recupera la password</Link>
            </p>
          </div>

          <div>
            <label for="telefono" class="field-label">Cellulare</label>
            <input id="telefono" v-model="form.telefono" type="tel" name="tel" inputmode="tel" autocomplete="tel" required placeholder="333 123 4567"
                   aria-describedby="telefono-aiuto" :class="campo(erroreDi('telefono'))" :aria-invalid="!!erroreDi('telefono')" @blur="esci('telefono')" @input="scrivi('telefono')" />
            <InputError :message="erroreDi('telefono')" class="mt-1.5" />
            <p v-if="!erroreDi('telefono')" id="telefono-aiuto" class="text-xs text-gray-500 mt-1.5">Per aiutarti su WhatsApp se ti blocchi. Niente spam.</p>
          </div>

          <!-- Due domande da un clic: servono al tecnico per prepararti la configurazione -->
          <fieldset>
            <legend id="attivita" tabindex="-1" class="field-label">Sei un…</legend>
            <div class="flex flex-wrap gap-2" role="radiogroup" aria-labelledby="attivita">
              <button v-for="a in attivita" :key="a.value" type="button" role="radio" :aria-checked="form.attivita === a.value" @click="scegli('attivita', a.value)"
                      :class="['scelta', form.attivita === a.value ? 'scelta-on' : '']">{{ a.label }}</button>
            </div>
            <InputError :message="erroreDi('attivita')" class="mt-1.5" />
          </fieldset>

          <fieldset>
            <legend id="sinistri" tabindex="-1" class="field-label">Sinistri al mese, più o meno</legend>
            <div class="flex flex-wrap gap-2" role="radiogroup" aria-labelledby="sinistri">
              <button v-for="n in sinistri" :key="n" type="button" role="radio" :aria-checked="form.sinistri === n" @click="scegli('sinistri', n)"
                      :class="['scelta', form.sinistri === n ? 'scelta-on' : '']">{{ n }}</button>
            </div>
            <InputError :message="erroreDi('sinistri')" class="mt-1.5" />
          </fieldset>

          <div>
            <label for="password" class="field-label">Scegli una password</label>
            <div class="relative">
              <input id="password" v-model="form.password" :type="mostraPassword ? 'text' : 'password'" name="new-password" autocomplete="new-password" required minlength="8" placeholder="Almeno 8 caratteri"
                     :class="[...campo(erroreDi('password')), 'pr-20']" :aria-invalid="!!erroreDi('password')" @blur="esci('password')" @input="scrivi('password')" />
              <button type="button" @click="mostraPassword = !mostraPassword" :aria-pressed="mostraPassword" class="absolute inset-y-0 right-0 px-3 text-xs font-medium text-gray-500 hover:text-gray-700">
                {{ mostraPassword ? 'Nascondi' : 'Mostra' }}
              </button>
            </div>
            <InputError :message="erroreDi('password')" class="mt-1.5" />
            <p v-if="!erroreDi('password')" :class="['text-xs mt-1.5', form.password.length >= 8 ? 'text-emerald-700' : 'text-gray-500']">
              {{ form.password.length >= 8 ? '✓ Almeno 8 caratteri' : 'Almeno 8 caratteri' }}
            </p>
          </div>

          <input v-model="form.sito" type="text" name="sito" tabindex="-1" autocomplete="off" aria-hidden="true" class="hidden" />

          <div class="pt-1">
            <button type="submit" :disabled="form.processing" class="crea-btn w-full flex items-center justify-center gap-2 py-3 px-4 rounded-lg text-white text-[0.95rem] font-semibold transition-opacity disabled:opacity-60 disabled:cursor-not-allowed">
              <svg v-if="form.processing" class="animate-spin h-4 w-4 flex-shrink-0" fill="none" viewBox="0 0 24 24">
                <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"/>
                <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v8H4z"/>
              </svg>
              {{ form.processing ? 'Creazione in corso…' : 'Inizia la prova gratuita →' }}
            </button>
            <p class="text-xs text-gray-500 text-center mt-2.5 leading-relaxed">
              Nel prossimo passo inserisci la carta: oggi paghi 0 €, il primo addebito tra 30 giorni. Disdici quando vuoi.
            </p>
          </div>
        </form>

        <div class="mt-6 pt-5 border-t border-gray-100 space-y-2 text-sm text-center">
          <p class="text-gray-500">
            Hai già un account?
            <Link :href="route('login')" class="font-medium text-indigo-600 hover:text-indigo-700">Accedi</Link>
          </p>
          <p class="text-gray-500">
            Preferisci vederlo prima?
            <a href="https://sinistropro.it/demo/" class="font-medium text-indigo-600 hover:text-indigo-700">Prenota una demo di 20 minuti</a>
          </p>
        </div>
      </div>

      <!-- Perché provarlo: solo funzioni vere, niente numeri o loghi inventati -->
      <aside class="order-1 lg:order-2 w-full max-w-[460px] lg:max-w-none mx-auto lg:pt-2">
        <h2 class="text-[1.35rem] sm:text-2xl lg:text-[1.9rem] font-bold text-gray-900 leading-tight tracking-tight">
          Smetti di rincorrere i sinistri.<br /> Inizia a gestirli.
        </h2>

        <ul class="mt-4 lg:mt-6 grid gap-2 lg:gap-4">
          <li v-for="b in benefici" :key="b.titolo" class="flex gap-2.5 lg:gap-3">
            <span class="spunta" aria-hidden="true">✓</span>
            <div>
              <p class="text-sm lg:text-[0.95rem] font-semibold text-gray-900">{{ b.titolo }}</p>
              <p class="hidden lg:block text-sm text-gray-500 mt-0.5">{{ b.testo }}</p>
            </div>
          </li>
        </ul>

        <figure class="hidden lg:block mt-7 rounded-xl border border-gray-200 bg-white shadow-sm overflow-hidden">
          <img src="/images/app/board.webp" width="1450" height="860" alt="La Board di SinistroPro: le pratiche divise per fase, ognuna con il prossimo avviso" class="w-full h-auto" loading="lazy" decoding="async" />
        </figure>

        <div class="hidden lg:block mt-7">
          <p class="text-xs font-semibold uppercase tracking-wider text-gray-500">Cosa succede adesso</p>
          <ol class="mt-3 grid grid-cols-3 gap-4">
            <li v-for="(p, i) in prossimiPassi" :key="p.titolo">
              <span class="inline-flex w-6 h-6 items-center justify-center rounded-full bg-indigo-50 text-indigo-700 text-xs font-bold">{{ i + 1 }}</span>
              <p class="text-sm font-semibold text-gray-900 mt-2">{{ p.titolo }}</p>
              <p class="text-xs text-gray-500 mt-0.5 leading-relaxed">{{ p.testo }}</p>
            </li>
          </ol>
        </div>

        <ul class="hidden lg:flex flex-wrap gap-x-5 gap-y-2 mt-7 pt-5 border-t border-gray-200 text-xs text-gray-600">
          <li v-for="r in rassicurazioni" :key="r" class="inline-flex items-center gap-1.5">
            <svg class="w-3.5 h-3.5 text-emerald-600" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.5" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/></svg>
            {{ r }}
          </li>
        </ul>
      </aside>

      <!-- Da telefono: cosa succede e rassicurazioni sotto il modulo -->
      <div class="order-3 lg:hidden w-full max-w-[460px] mx-auto">
        <p class="text-xs font-semibold uppercase tracking-wider text-gray-500">Cosa succede adesso</p>
        <ol class="mt-3 space-y-3">
          <li v-for="(p, i) in prossimiPassi" :key="p.titolo" class="flex gap-3">
            <span class="flex-none inline-flex w-6 h-6 items-center justify-center rounded-full bg-indigo-50 text-indigo-700 text-xs font-bold">{{ i + 1 }}</span>
            <p class="text-sm text-gray-700"><span class="font-semibold text-gray-900">{{ p.titolo }}.</span> {{ p.testo }}</p>
          </li>
        </ol>
        <ul class="flex flex-wrap gap-x-4 gap-y-2 mt-5 pt-4 border-t border-gray-200 text-xs text-gray-600">
          <li v-for="r in rassicurazioni" :key="r" class="inline-flex items-center gap-1.5">
            <svg class="w-3.5 h-3.5 text-emerald-600" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.5" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/></svg>
            {{ r }}
          </li>
        </ul>
      </div>
    </div>

    <!-- Passo 2: carta -->
    <div v-else-if="passoCarta" class="w-full max-w-[520px] bg-white rounded-xl border border-gray-200 shadow-sm p-6 sm:p-8">
      <h1 class="text-xl font-bold text-gray-900">Ultimo passo: attiva la prova</h1>
      <p class="text-gray-500 text-sm mt-1">{{ agenzia }}</p>

      <div class="mt-5 rounded-lg bg-slate-50 border border-slate-200 px-4 py-3 text-sm text-slate-700 space-y-1">
        <div class="flex justify-between"><span>Oggi</span><strong class="text-slate-900">0 €</strong></div>
        <div class="flex justify-between"><span>Dal {{ fineProva }}</span><span>{{ prezzo }} / mese, IVA inclusa</span></div>
      </div>

      <!-- Rassicurazioni: chi si ferma qui di solito ha paura di restare legato o da solo -->
      <ul class="mt-4 space-y-3">
        <li class="flex gap-3">
          <span class="rassicura">✓</span>
          <div><p class="font-semibold text-gray-900">Disdici con un clic, quando vuoi</p><p class="text-sm text-gray-500">In SinistroPro vai su <b>Abbonamento → Gestisci pagamento → Annulla</b>, oppure scrivici su WhatsApp e lo facciamo noi. Se disdici prima del {{ fineProva }} non paghi niente; ti avvisiamo via email 7 giorni prima.</p></div>
        </li>
        <li class="flex gap-3">
          <span class="rassicura">✓</span>
          <div><p class="font-semibold text-gray-900">Un tecnico imposta tutto con te</p><p class="text-sm text-gray-500">Subito dopo scegli quando fare 45 minuti in videochiamata: carichiamo i tuoi clienti, colleghiamo il tuo WhatsApp e la tua email e impostiamo le automazioni.</p></div>
        </li>
        <li class="flex gap-3">
          <span class="rassicura">✓</span>
          <div><p class="font-semibold text-gray-900">Supporto diretto su WhatsApp</p><p class="text-sm text-gray-500">Rispondono le persone che hanno costruito SinistroPro.</p></div>
        </li>
      </ul>

      <div class="mt-5">
        <p v-if="caricamento" class="text-sm text-gray-500 py-10 text-center">Caricamento del pagamento sicuro…</p>
        <div ref="contenitore"></div>

        <template v-if="!caricamento && (!stripeKey || errore)">
          <p v-if="errore" class="text-sm text-red-700 mb-3">{{ errore }}</p>
          <button type="button" @click="vaiAStripe" class="crea-btn w-full py-2.5 px-4 rounded-lg text-white text-sm font-semibold">
            Inserisci la carta e inizia i {{ giorniProva }} giorni gratis
          </button>
        </template>
      </div>

      <p class="text-xs text-gray-400 text-center mt-5">Pagamento protetto da Stripe. I dati della carta non passano dai nostri server.</p>

      <!-- Non ancora convinto: demo con i dati già compilati -->
      <div class="mt-6 rounded-xl border-2 border-dashed border-slate-300 bg-slate-50 px-5 py-4">
        <p class="font-semibold text-gray-900">Non sei ancora convinto?</p>
        <p class="text-sm text-gray-600 mt-1">Te lo mostro io in una videochiamata di 20 minuti, sulle tue pratiche. I tuoi dati sono già compilati: scegli solo l'orario.</p>
        <Link :href="route('registrati.demo')" class="mt-3 inline-flex items-center justify-center w-full rounded-lg border-2 px-4 py-2.5 text-sm font-semibold border-indigo-600 text-indigo-600 hover:bg-white">Prenota una demo di 20 minuti →</Link>
      </div>
    </div>

    <!-- Passo 3: call col tecnico -->
    <div v-if="passoTecnico" class="w-full max-w-[620px] bg-white rounded-xl border border-gray-200 shadow-sm p-6 sm:p-8">
      <p class="text-sm font-semibold text-emerald-700">Prova attiva{{ provaFinoAl ? ` fino al ${provaFinoAl}` : '' }} ✓</p>
      <h1 class="text-xl font-bold text-gray-900 mt-1">Prenota 45 minuti con il tecnico</h1>
      <p class="text-gray-500 text-sm mt-1">
        In videochiamata carichiamo insieme i tuoi clienti e le tue pratiche, colleghiamo il tuo WhatsApp e la tua email
        e impostiamo le automazioni: promemoria delle scadenze e messaggi ai clienti. Alla fine della call SinistroPro è già pronto sul tuo lavoro.
      </p>

      <iframe
        v-if="bookingUrl"
        :src="bookingUrl"
        title="Prenota la call con il tecnico"
        class="w-full mt-5 border-0"
        :style="{ height: altezzaCalendario + 'px' }"
      ></iframe>

      <p class="text-sm text-center mt-4">
        <Link :href="route('registrati.inizia')" class="text-gray-500 hover:text-gray-700 underline underline-offset-2">Salta per ora: inizio da solo dal primo sinistro</Link>
      </p>
    </div>
    <!-- Demo per chi non è ancora convinto -->
    <div v-if="passoDemo" class="w-full max-w-[620px] bg-white rounded-xl border border-gray-200 shadow-sm p-6 sm:p-8">
      <template v-if="!demoPrenotata">
        <h1 class="text-xl font-bold text-gray-900">Prenota una demo di 20 minuti</h1>
        <p class="text-gray-500 text-sm mt-1">
          Ti mostro SinistroPro sulle tue pratiche e rispondo a tutte le domande. I tuoi dati sono già compilati: scegli solo giorno e ora.
          Ti arrivano subito l'email con il link della videochiamata e l'invito nel calendario.
        </p>
        <iframe v-if="bookingUrl" :src="bookingUrl" title="Prenota la demo" class="w-full mt-5 border-0" :style="{ height: altezzaCalendario + 'px' }"></iframe>
      </template>
      <div v-else class="text-center py-6">
        <p class="text-sm font-semibold text-emerald-700">Demo prenotata ✓</p>
        <h1 class="text-xl font-bold text-gray-900 mt-1">A presto in videochiamata</h1>
        <p class="text-gray-500 text-sm mt-2">Ti è arrivata l'email con il link. Se nel frattempo vuoi iniziare, la prova è a un clic: 0 € oggi, disdici quando vuoi.</p>
      </div>
      <p class="text-sm text-center mt-5">
        <Link v-if="giorniProva" :href="route('registrati.carta')" class="font-semibold underline underline-offset-2 text-indigo-600">← Torna ad attivare la prova gratuita</Link>
        <Link v-else :href="route('dashboard')" class="font-semibold underline underline-offset-2 text-indigo-600">Vai a SinistroPro →</Link>
      </p>
    </div>

    </div>

    <footer class="flex justify-center px-4 pb-8">
      <FusionsoftBadge />
    </footer>

    <CookieBanner />
  </div>
</template>

<style scoped>
.crea-btn { background-color: #2563eb; } /* blu-600, come i pulsanti primari dell'app */
.crea-btn:hover:not(:disabled) { background-color: #1d4ed8; }
.scelta { padding: .45rem .8rem; border-radius: 9999px; border: 1px solid #d1d5db; background: #fff; color: #374151; font-size: .8125rem; font-weight: 500; line-height: 1.2; transition: background-color .15s, border-color .15s, color .15s; }
.scelta:hover { border-color: #93c5fd; }
.scelta:focus-visible { outline: 2px solid #93c5fd; outline-offset: 2px; }
.scelta-on, .scelta-on:hover { background: #eff6ff; border-color: #2563eb; color: #1d4ed8; font-weight: 600; }
.spunta { flex: none; display: inline-flex; width: 1.25rem; height: 1.25rem; align-items: center; justify-content: center; border-radius: 9999px; background: #dbeafe; color: #1d4ed8; font-weight: 700; font-size: .7rem; margin-top: .1rem; }
.rassicura { flex: none; display: inline-flex; width: 1.5rem; height: 1.5rem; align-items: center; justify-content: center; border-radius: 9999px; background: #dcfce7; color: #15803d; font-weight: 700; font-size: .8rem; margin-top: .1rem; }
</style>
