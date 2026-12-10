<script setup lang="ts">
import GuestLayout from '@/Layouts/GuestLayout.vue'
import InputError from '@/Components/InputError.vue'
import { Head, useForm } from '@inertiajs/vue3'

const props = defineProps<{
  email: string
  token: string
}>()

const form = useForm({
  token: props.token,
  email: props.email,
  password: '',
  password_confirmation: '',
})

const submit = () => {
  form.post(route('password.store'), {
    onFinish: () => {
      form.reset('password', 'password_confirmation')
    },
  })
}
</script>

<template>
  <GuestLayout>
    <Head title="Nuova password — SinistroPro" />

    <h1 class="text-xl font-bold text-gray-900">Scegli una nuova password</h1>
    <p class="text-gray-500 text-sm mt-1">Almeno 8 caratteri. Poi accedi con la nuova password.</p>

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
          class="field-input"
        />
        <InputError class="mt-1.5" :message="form.errors.email" />
      </div>

      <div>
        <label for="password" class="field-label">Nuova password</label>
        <input
          id="password"
          v-model="form.password"
          type="password"
          required
          autocomplete="new-password"
          class="field-input"
        />
        <InputError class="mt-1.5" :message="form.errors.password" />
      </div>

      <div>
        <label for="password_confirmation" class="field-label">Ripeti la password</label>
        <input
          id="password_confirmation"
          v-model="form.password_confirmation"
          type="password"
          required
          autocomplete="new-password"
          class="field-input"
        />
        <InputError class="mt-1.5" :message="form.errors.password_confirmation" />
      </div>

      <button
        type="submit"
        :disabled="form.processing"
        class="w-full bg-indigo-600 text-white text-sm font-semibold py-2.5 rounded-lg hover:bg-indigo-700 transition disabled:opacity-60 flex items-center justify-center gap-2"
      >
        {{ form.processing ? 'Salvataggio…' : 'Salva la nuova password' }}
      </button>
    </form>
  </GuestLayout>
</template>
