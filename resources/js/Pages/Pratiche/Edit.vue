<template>
  <AuthenticatedLayout>
    <template #header>
      <div class="flex items-center justify-between">
        <h2 class="text-xl font-semibold text-gray-800 leading-tight">
          Modifica Sinistro <span class="font-mono text-indigo-600">{{ pratica.numero ?? '#' + pratica.id }}</span>
        </h2>
        <TastoIndietro :href="route('pratiche.show', pratica.id)">Torna al sinistro</TastoIndietro>
      </div>
    </template>

    <form @submit.prevent="submit" class="py-6 max-w-2xl mx-auto px-4 sm:px-6 lg:px-8 space-y-6">

      <!-- Stato -->
      <div class="bg-white rounded-xl border border-gray-200 shadow-sm p-6">
        <h3 class="text-sm font-semibold text-gray-700 mb-4">Stato del sinistro</h3>
        <div class="grid grid-cols-2 sm:grid-cols-3 gap-2">
          <button
            v-for="status in tenant.statuses"
            :key="status.id"
            type="button"
            @click="form.current_status_id = status.id"
            :class="[
              'flex items-center gap-2 px-3 py-2.5 rounded-lg border text-sm font-medium transition',
              form.current_status_id === status.id
                ? 'border-indigo-500 ring-2 ring-indigo-200'
                : 'border-gray-200 hover:border-gray-300'
            ]"
          >
            <span class="w-2.5 h-2.5 rounded-full shrink-0" :style="{ backgroundColor: status.color }"/>
            {{ status.name }}
          </button>
        </div>
        <p v-if="form.errors.current_status_id" class="text-xs text-red-600 mt-2">
          {{ form.errors.current_status_id }}
        </p>
      </div>

      <!-- Compagnia -->
      <div v-if="compagnieScelta.length > 0" class="bg-white rounded-xl border border-gray-200 shadow-sm p-6">
        <label for="compagnia" class="block text-sm font-semibold text-gray-700 mb-2">Compagnia</label>
        <select
          id="compagnia"
          v-model="form.compagnia"
          class="block w-full rounded-lg border border-gray-300 px-3 py-2 text-sm focus:ring-2 focus:ring-indigo-500 focus:border-transparent outline-none bg-white"
        >
          <option value="">— Nessuna —</option>
          <option v-for="c in compagnieScelta" :key="c" :value="c">{{ c }}</option>
        </select>
        <p v-if="form.errors.compagnia" class="text-xs text-red-600 mt-1">{{ form.errors.compagnia }}</p>
      </div>

      <!-- Campi personalizzati (solo se il tenant ne ha configurati) -->
      <div v-if="schema.length > 0" class="bg-white rounded-xl border border-gray-200 shadow-sm p-6">
        <h3 class="text-sm font-semibold text-gray-700 mb-4">Dati del sinistro</h3>

        <div class="space-y-5">
          <div v-for="field in schema" :key="field.name">
            <label :for="field.name" class="block text-sm font-medium text-gray-700 mb-1">
              {{ field.label }} <span v-if="field.required" class="text-red-500">*</span>
            </label>

            <label v-if="field.type === 'boolean'" class="flex items-center gap-2 cursor-pointer">
              <input
                :id="field.name"
                v-model="form.custom_fields[field.name]"
                type="checkbox"
                class="rounded border-gray-300 text-indigo-600 focus:ring-indigo-500"
              />
              <span class="text-sm text-gray-600">Sì</span>
            </label>

            <select
              v-else-if="field.type === 'select'"
              :id="field.name"
              v-model="form.custom_fields[field.name]"
              :required="field.required"
              class="block w-full rounded-lg border border-gray-300 px-3 py-2 text-sm focus:ring-2 focus:ring-indigo-500 focus:border-transparent outline-none bg-white"
            >
              <option value="">— Seleziona —</option>
              <option v-for="opt in field.options" :key="opt" :value="opt">{{ opt }}</option>
            </select>

            <DataItaliana
              v-else-if="field.type === 'date'"
              v-model="form.custom_fields[field.name] as string"
              :required="field.required"
              input-class="block w-full rounded-lg border border-gray-300 px-3 py-2 text-sm focus:ring-2 focus:ring-indigo-500 focus:border-transparent outline-none"
            />

            <input
              v-else
              :id="field.name"
              v-model="form.custom_fields[field.name]"
              :type="field.type"
              :step="field.type === 'number' ? 'any' : undefined"
              :required="field.required"
              class="block w-full rounded-lg border border-gray-300 px-3 py-2 text-sm focus:ring-2 focus:ring-indigo-500 focus:border-transparent outline-none"
              :placeholder="field.label"
            />
            <p v-if="form.errors[`custom_fields.${field.name}`]" class="text-xs text-red-600 mt-1">
              {{ form.errors[`custom_fields.${field.name}`] }}
            </p>
          </div>
        </div>
      </div>

      <!-- Pulsanti -->
      <p v-if="erroreVerifica" class="text-sm font-medium text-red-600">{{ erroreVerifica }}</p>
      <div class="flex items-center gap-4">
        <button
          type="submit"
          :disabled="form.processing"
          class="inline-flex items-center gap-2 bg-indigo-600 text-white text-sm font-semibold px-6 py-2.5 rounded-lg hover:bg-indigo-700 transition disabled:opacity-60"
        >
          <svg v-if="form.processing" class="animate-spin w-4 h-4" fill="none" viewBox="0 0 24 24">
            <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"/>
            <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v8H4z"/>
          </svg>
          Salva modifiche
        </button>
        <Link :href="route('pratiche.show', pratica.id)" class="text-sm text-gray-500 hover:underline">Annulla</Link>

        <!-- Zona pericolosa: elimina sinistro (solo amministratori) -->
        <div v-if="puoEliminare" class="ml-auto">
          <button
            type="button"
            @click="destroyPratica"
            class="text-xs text-red-400 hover:text-red-600 transition border border-red-200 hover:border-red-400 px-3 py-1.5 rounded-lg"
          >
            Elimina sinistro
          </button>
        </div>
      </div>

    </form>

    <AutomationConfirmModal
      :show="automationConfirm.open"
      :automations="automationConfirm.automations"
      :rubrica="rubrica"
      @accept="onConfirmAccept"
      @block-automations="onConfirmBlockAutomations"
      @block-action="onConfirmBlockAction"
    />
  </AuthenticatedLayout>
</template>

<script setup lang="ts">
import { computed, reactive, ref } from 'vue'
import { Link, useForm, router } from '@inertiajs/vue3'
import axios from 'axios'
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue'
import TastoIndietro from '@/Components/TastoIndietro.vue'
import DataItaliana from '@/Components/DataItaliana.vue'
import AutomationConfirmModal, { type AutomationPlan, type AutomationOverrides, type RubricaContatto } from '@/Components/AutomationConfirmModal.vue'

interface FieldSchema { name: string; label: string; type: 'text' | 'date' | 'number' | 'boolean' | 'select'; required?: boolean; options?: string[] }
interface TenantStatus { id: number; name: string; color: string }
interface Tenant {
  id: number
  settings: { default_notice_days: number; custom_fields_schema: FieldSchema[] } | null
  statuses: TenantStatus[]
}
interface Pratica {
  id: number
  numero?: string
  current_status_id: number | null
  compagnia: string | null
  custom_fields: Record<string, string | boolean> | null
}

const props = defineProps<{ pratica: Pratica; tenant: Tenant; puoEliminare: boolean; compagnie: string[] }>()

// Lista dell'agenzia, più la compagnia già scritta sul sinistro se non è in lista.
const compagnieScelta = computed(() => {
  const lista = props.compagnie ?? []
  const attuale = props.pratica.compagnia
  return attuale && !lista.includes(attuale) ? [attuale, ...lista] : lista
})

const schema = computed<FieldSchema[]>(() => props.tenant.settings?.custom_fields_schema ?? [])

// Pre-popola i campi dallo schema: usa il valore esistente o il default
const initialCustomFields: Record<string, string | boolean> = {}
schema.value.forEach(f => {
  const existing = props.pratica.custom_fields?.[f.name]
  initialCustomFields[f.name] = existing !== undefined ? existing : (f.type === 'boolean' ? false : '')
})

const form = useForm({
  current_status_id: props.pratica.current_status_id,
  compagnia:         props.pratica.compagnia ?? '',
  custom_fields:     initialCustomFields,
})

type AutomationSummary = AutomationPlan
const rubrica = ref<RubricaContatto[]>([])
const automationConfirm = reactive({
  open: false,
  automations: [] as AutomationSummary[],
})

const erroreVerifica = ref<string | null>(null)

async function submit() {
  erroreVerifica.value = null
  const changedDateFields: Record<string, string> = {}
  for (const field of schema.value) {
    if (field.type !== 'date') continue
    const oldValue = String(initialCustomFields[field.name] ?? '')
    const newValue = String(form.custom_fields[field.name] ?? '')
    if (oldValue !== newValue) changedDateFields[field.name] = newValue
  }

  const statusChanged = form.current_status_id !== props.pratica.current_status_id

  if (!statusChanged && Object.keys(changedDateFields).length === 0) {
    doSubmit(false)
    return
  }

  try {
    const resp = await axios.post<{ automations: AutomationSummary[]; rubrica: RubricaContatto[] }>(
      route('pratiche.automations.preview', props.pratica.id),
      {
        tenant_status_id: statusChanged ? form.current_status_id : undefined,
        date_fields: Object.keys(changedDateFields).length > 0 ? changedDateFields : undefined,
      }
    )
    rubrica.value = resp.data.rubrica ?? []
    if (resp.data.automations.length > 0) {
      automationConfirm.automations = resp.data.automations
      automationConfirm.open = true
      return
    }
  } catch {
    // Mai cambiare stato o date senza aver visto le automazioni che scatterebbero.
    erroreVerifica.value = 'Non è stato possibile controllare le automazioni: modifiche non salvate. Riprova.'
    return
  }

  doSubmit(false)
}

function doSubmit(skip: boolean, overrides?: AutomationOverrides) {
  form
    .transform(data => ({ ...data, skip_confirmable_automations: skip, automation_overrides: overrides }))
    .put(route('pratiche.update', props.pratica.id))
}

function onConfirmAccept(overrides: AutomationOverrides) {
  automationConfirm.open = false
  doSubmit(false, overrides)
}
function onConfirmBlockAutomations() {
  automationConfirm.open = false
  doSubmit(true)
}
function onConfirmBlockAction() {
  automationConfirm.open = false
}

function destroyPratica() {
  if (!confirm('Eliminare definitivamente il sinistro ' + (props.pratica.numero ?? '#' + props.pratica.id) + ' con note, sopralluoghi e allegati? Non si può annullare.')) return
  router.delete(route('pratiche.destroy', props.pratica.id))
}
</script>
