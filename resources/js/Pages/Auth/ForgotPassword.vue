<script setup lang="ts">
import GuestLayout from '@/Layouts/GuestLayout.vue'
import InputError from '@/Components/InputError.vue'
import { Head, Link, useForm } from '@inertiajs/vue3'

defineProps<{
  status?: string
}>()

const form = useForm({
  email: '',
})

const submit = () => {
  form.post(route('password.email'))
}
</script>

<template>
  <GuestLayout>
    <Head title="Password dimenticata — SinistroPro" />

    <h1 class="text-xl font-bold text-gray-900">Password dimenticata?</h1>
    <p class="text-gray-500 text-sm mt-1">
      Scrivi l'email con cui accedi: ti mandiamo un link per sceglierne una nuova.
    </p>

    <div v-if="status" class="mt-5 text-sm font-medium text-blue-700 bg-blue-50 border border-blue-200 rounded-lg px-4 py-3">
      {{ status }}
    </div>

    <form @submit.prevent="submit" class="space-y-5 mt-6">
      <div>
        <label for="email" class="field-label">Email</label>
        <input
          id="email"
          v-model="form.email"
          type="email"
          required
          autofocus
          autocomplete="username"
          placeholder="mario@agenzia.it"
          class="field-input"
        />
        <InputError class="mt-1.5" :message="form.errors.email" />
      </div>

      <button
        type="submit"
        :disabled="form.processing"
        class="w-full bg-indigo-600 text-white text-sm font-semibold py-2.5 rounded-lg hover:bg-indigo-700 transition disabled:opacity-60 flex items-center justify-center gap-2"
      >
        {{ form.processing ? 'Invio in corso…' : 'Mandami il link' }}
      </button>
    </form>

    <p class="text-sm text-gray-500 text-center mt-6">
      Te la sei ricordata?
      <Link :href="route('login')" class="font-medium text-indigo-600 hover:text-indigo-700">Accedi</Link>
    </p>
  </GuestLayout>
</template>
