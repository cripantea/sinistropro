<script setup lang="ts">
import FusionsoftBadge from '@/Components/FusionsoftBadge.vue'
import SinistroProLogo from '@/Components/SinistroProLogo.vue'
import TornaAlSito from '@/Components/TornaAlSito.vue'
import { computed, onMounted } from 'vue'
import { Head, Link, useForm } from '@inertiajs/vue3'
import InputError from '@/Components/InputError.vue'
import FusionLoginButtons from '@/Components/Fusion/FusionLoginButtons.vue'
import { pageView } from '@/tracking'

defineProps<{
  canResetPassword?: boolean
  status?: string
  fusion?: { enabled: boolean; google: boolean; legacy: boolean; error?: string | null }
}>()

// Solo la visita alla pagina di accesso (Umami senza cookie; GA4 e pixel solo se il consenso c'è già).
onMounted(pageView)

const form = useForm({
  email: '',
  password: '',
  remember: false,
})

const currentYear = computed(() => new Date().getFullYear())

// Solo funzioni che ci sono davvero nell'app.
const funzioni = ['Board delle pratiche', 'Scadenze e avvisi', 'Documenti per categoria', 'WhatsApp ed email', 'Automazioni con conferma']

const submit = () => {
  form.post(route('login'), {
    onFinish: () => form.reset('password'),
  })
}
</script>

<template>
  <Head title="Accedi — SinistroPro" />

  <div class="min-h-screen flex bg-white">

    <!-- ── Pannello sinistro (desktop): stesso fondo scuro della barra laterale dell'app ── -->
    <div class="hidden lg:flex lg:w-[56%] relative overflow-hidden flex-col bg-gray-900">

      <!-- Griglia di punti leggera -->
      <svg class="absolute inset-0 w-full h-full" xmlns="http://www.w3.org/2000/svg" aria-hidden="true">
        <defs>
          <pattern id="dotgrid" x="0" y="0" width="28" height="28" patternUnits="userSpaceOnUse">
            <circle cx="1.5" cy="1.5" r="1.2" fill="white" fill-opacity="0.05"/>
          </pattern>
        </defs>
        <rect width="100%" height="100%" fill="url(#dotgrid)"/>
      </svg>
      <div class="absolute -top-40 -left-40 w-[520px] h-[520px] rounded-full pointer-events-none"
           style="background: radial-gradient(circle, rgba(59,130,246,0.16) 0%, transparent 68%)"></div>

      <div class="relative z-10 flex flex-col h-full justify-between p-12 xl:p-14">

        <div class="flex items-center justify-between">
          <SinistroProLogo dark />
          <TornaAlSito dark />
        </div>

        <div class="max-w-md">
          <h1 class="text-white font-bold leading-tight mb-4" style="font-size: clamp(1.9rem, 3vw, 2.6rem);">
            Ogni sinistro,<br/>sotto controllo.
          </h1>
          <p class="text-gray-300 text-[0.95rem] leading-relaxed">
            Le pratiche sulla Board, le scadenze con i loro avvisi, i documenti divisi per categoria
            e i messaggi WhatsApp ed email del cliente: tutto dentro la stessa pratica.
          </p>

          <ul class="flex flex-wrap gap-2 mt-7">
            <li v-for="f in funzioni" :key="f"
                class="inline-flex items-center gap-1.5 text-xs text-gray-200 px-3 py-1 rounded-full bg-white/5 border border-white/10">
              <svg class="w-3 h-3 text-indigo-400" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.5" aria-hidden="true">
                <path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/>
              </svg>
              {{ f }}
            </li>
          </ul>
        </div>

        <div class="space-y-4">
          <FusionsoftBadge dark />
          <p class="text-gray-500 text-xs">© {{ currentYear }} SinistroPro · Tutti i diritti riservati</p>
        </div>

      </div>
    </div>

    <!-- ── Pannello destro: modulo ── -->
    <div class="w-full lg:w-[44%] flex flex-col bg-white">

      <!-- Barra in alto (mobile): torna al sito + marchio -->
      <div class="lg:hidden flex items-center justify-between px-5 pt-5">
        <TornaAlSito />
        <SinistroProLogo />
      </div>

      <div class="flex-1 flex flex-col items-center justify-center px-6 sm:px-14 py-12">
      <div class="w-full max-w-[360px]">

        <div class="mb-8">
          <h2 class="text-2xl font-bold text-gray-900">Bentornato</h2>
          <p class="text-gray-500 text-sm mt-1">Accedi a SinistroPro</p>
        </div>

        <!-- Messaggio di stato (es. reset password completato) -->
        <div v-if="status"
             class="mb-5 text-sm font-medium text-blue-700 bg-blue-50 border border-blue-200 rounded-lg px-4 py-3">
          {{ status }}
        </div>

        <FusionLoginButtons :fusion="fusion" />

        <form v-if="!fusion?.enabled || fusion.legacy" @submit.prevent="submit" class="space-y-5">

          <div>
            <label for="email" class="field-label">Email</label>
            <input
              id="email"
              v-model="form.email"
              type="email"
              autocomplete="username"
              required
              autofocus
              placeholder="mario@agenzia.it"
              class="field-input"
              :class="form.errors.email ? 'border-red-400 focus:ring-red-300' : ''"
            />
            <InputError :message="form.errors.email" class="mt-1.5" />
          </div>

          <div>
            <div class="flex items-center justify-between mb-1">
              <label for="password" class="block text-sm font-medium text-slate-700">Password</label>
              <Link
                v-if="canResetPassword"
                :href="route('password.request')"
                class="text-xs font-medium text-indigo-600 hover:text-indigo-700 transition-colors"
              >
                Password dimenticata?
              </Link>
            </div>
            <input
              id="password"
              v-model="form.password"
              type="password"
              autocomplete="current-password"
              required
              class="field-input"
              :class="form.errors.password ? 'border-red-400 focus:ring-red-300' : ''"
            />
            <InputError :message="form.errors.password" class="mt-1.5" />
          </div>

          <div class="flex items-center gap-2">
            <input v-model="form.remember" type="checkbox" id="remember"
                   class="rounded border-gray-300 text-indigo-600 focus:ring-indigo-500" />
            <label for="remember" class="text-sm text-gray-600 cursor-pointer select-none">
              Ricordami
            </label>
          </div>

          <!-- Stesso pulsante primario dell'app -->
          <button
            type="submit"
            :disabled="form.processing"
            class="w-full bg-indigo-600 text-white text-sm font-semibold py-2.5 rounded-lg hover:bg-indigo-700 transition disabled:opacity-60 disabled:cursor-not-allowed flex items-center justify-center gap-2"
          >
            <svg v-if="form.processing" class="animate-spin h-4 w-4 flex-shrink-0" fill="none" viewBox="0 0 24 24">
              <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"/>
              <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v8H4z"/>
            </svg>
            {{ form.processing ? 'Accesso in corso…' : 'Accedi' }}
          </button>

        </form>

        <p class="text-sm text-gray-500 text-center mt-6">
          Nuova agenzia?
          <Link :href="route('registrati')" class="font-medium text-indigo-600 hover:text-indigo-700">Crea il tuo account</Link>
        </p>
      </div>
      </div>

      <div class="lg:hidden flex justify-center px-5 pb-8">
        <FusionsoftBadge />
      </div>
    </div>

  </div>
</template>
