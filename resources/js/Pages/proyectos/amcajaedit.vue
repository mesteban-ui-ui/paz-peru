<template>
  <AuthenticatedLayout>
    <div class="max-w-3xl mx-auto p-6 bg-white dark:bg-gray-800 rounded shadow">
      <h2 class="text-xl font-semibold mb-4 dark:text-white">
        Editar Caja
      </h2>

      <form @submit.prevent="confirmSubmit()" class="grid grid-cols-1 gap-4">
        <div>
          <label class="block text-sm font-medium dark:text-white">N° Caja</label>
          <input v-model="form.n_acta" type="text" maxlength="50"
            :disabled="!isAdmin"
            class="mt-1 w-full p-2 border rounded"
            :class="!isAdmin ? 'bg-gray-100 text-gray-500 cursor-not-allowed' : ''" />

          <p v-if="form.errors.n_acta" class="text-red-500 text-sm">{{ form.errors.n_acta }}</p>
          <p v-if="!isAdmin" class="text-xs text-gray-500 mt-1">Solo los administradores pueden modificar el N° de Caja.</p>
        </div>

        <div>
          <label class="block text-sm font-medium dark:text-white">Fecha</label>
          <input v-model="form.fecha" type="date" class="mt-1 w-full p-2 border rounded" />
          <p v-if="form.errors.fecha" class="text-red-500 text-sm">{{ form.errors.fecha }}</p>
        </div>

        <div>
          <label class="block text-sm font-medium dark:text-white">Descripción</label>
          <textarea v-model="form.descripcion" maxlength="255" class="mt-1 w-full p-2 border rounded"
            rows="3"></textarea>
          <p v-if="form.errors.descripcion" class="text-red-500 text-sm">{{ form.errors.descripcion }}</p>
        </div>

        <div>
          <label class="block text-sm font-medium dark:text-white">Presupuestario</label>
          <input v-model="form.presupuestario" type="text" maxlength="100" class="mt-1 w-full p-2 border rounded" />
          <p v-if="form.errors.presupuestario" class="text-red-500 text-sm">{{ form.errors.presupuestario }}</p>
        </div>


        <div>
          <label class="block text-sm font-medium dark:text-white">Actividad</label>
          <input v-model="form.actividad" type="text" maxlength="10" class="mt-1 w-full p-2 border rounded" />
          <p v-if="form.errors.actividad" class="text-red-500 text-sm">{{ form.errors.actividad }}</p>
        </div>

        <!-- CONTROL LOCAL: ¿Crear vinculación de inventario después? -->
        <div>
          <label class="block text-sm font-medium dark:text-white mb-1">¿Crear vinculación de inventario?</label>
          <div class="flex gap-4">
            <label class="flex items-center gap-1">
              <input type="radio" v-model="inventarioLocal" :value="true" /> Sí
            </label>
            <label class="flex items-center gap-1">
              <input type="radio" v-model="inventarioLocal" :value="false" /> No
            </label>
          </div>
        </div>
        <div>
          <label class="block text-sm font-medium dark:text-white">Ingresos (S/.)</label>
          <input v-model.number="form.ingresos" type="number" step="0.01" min="0"
            class="mt-1 w-full p-2 border rounded" />
          <p v-if="form.errors.ingresos" class="text-red-500 text-sm">{{ form.errors.ingresos }}</p>
        </div>

        <div>
          <label class="block text-sm font-medium dark:text-white">Egresos (S/.)</label>
          <input v-model.number="form.egresos" type="number" step="0.01" min="0"
            class="mt-1 w-full p-2 border rounded" />
          <p v-if="form.errors.egresos" class="text-red-500 text-sm">{{ form.errors.egresos }}</p>
        </div>



        <div class="mt-4 flex justify-end gap-2">
          <button type="button" @click="volver" class="px-4 py-2 border rounded">Volver</button>
          <button type="button" @click="confirmSubmit(true)" :disabled="form.processing"
            class="px-4 py-2 bg-green-600 text-white rounded">
            {{ form.processing ? 'Guardando...' : 'Guardar y volver' }}
          </button>
          <button :disabled="form.processing" type="submit" class="px-4 py-2 bg-blue-600 text-white rounded">
            {{ form.processing ? 'Guardando...' : 'Guardar' }}
          </button>
        </div>
      </form>

      <div v-if="flashSuccess" class="mt-4 p-3 bg-green-100 text-green-800 rounded">{{ flashSuccess }}</div>
      <div v-if="flashError" class="mt-4 p-3 bg-red-100 text-red-800 rounded">{{ flashError }}</div>
    </div>
  </AuthenticatedLayout>
</template>

<script setup>
import { ref, computed } from 'vue'
import { useForm, usePage } from '@inertiajs/vue3'
import Swal from 'sweetalert2'
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue'

const props = defineProps({
  proyecto: Object,
  acta: Object,
  tabla: String,
  existingNActa: Array,
})

const page = usePage()
const user = computed(() => page.props.auth?.user)
const isAdmin = computed(() => user.value?.role === 'admin')

const contextoParams = new URLSearchParams(typeof window !== 'undefined' ? window.location.search : '')
const mesContexto = contextoParams.get('mes') || contextoParams.get('month') || String(new Date().getMonth() + 1)
const anioContexto = contextoParams.get('anio') || contextoParams.get('year') || String(new Date().getFullYear())
const volverTrasGuardar = ref(false)

// Form (NO incluimos inventario aquí porque no debe enviarse)
const form = useForm({
  n_acta: props.acta?.n_acta ?? '',
  fecha: props.acta?.fecha ? String(props.acta.fecha).slice(0, 10) : '',
  descripcion: props.acta?.descripcion ?? '',
  presupuestario: props.acta?.presupuestario ?? '',
  actividad: props.acta?.actividad ?? 'A.',
  ingresos: props.acta?.ingresos ?? 0,
  egresos: props.acta?.egresos ?? 0,
});


// Estado local para la opción Sí/No — NO se envía al servidor
const inventarioLocal = ref(false) // por defecto 'No'; el usuario puede elegir 'Sí'

// Flash messages
const flashSuccess = computed(() => page.props.value?.flash?.success ?? null)
const flashError = computed(() => page.props.value?.flash?.error ?? null)

function normalizeNActa(val) {
  if (val === null || val === undefined) return ''
  const v = String(val).trim()
  if (v === '') return ''
  if (/^\d+$/.test(v)) return 'C-' + v
  const m = v.match(/^[cbCB]\s*-?\s*(\d+)$/)
  if (m) return 'C-' + m[1]
  if (/^[cbCB]-/i.test(v)) return v.replace(/^[cbCB]-/i, 'C-')
  return 'C-' + v.replace(/^-+/, '')
}

// Confirmación con Swal
function confirmSubmit(volverDespues = false) {
  volverTrasGuardar.value = volverDespues === true
  if (isAdmin.value) {
    const current = normalizeNActa(form.n_acta)
    if (current !== '') {
      const existing = Array.isArray(props.existingNActa) ? props.existingNActa : []
      const exists = existing.some(e => normalizeNActa(e) === current)
      if (exists) {
        Swal.fire({
          title: 'Número duplicado',
          text: `Ya existe otro registro con ese N° de Caja (${current}). No se puede duplicar.`,
          icon: 'error',
        })
        return
      }
    }
  }
  Swal.fire({
    title: '¿Estás seguro?',
    text: 'Se guardarán los cambios realizados en esta caja.',
    icon: 'warning',
    showCancelButton: true,
    confirmButtonText: 'Sí, guardar',
    cancelButtonText: 'Cancelar',
    confirmButtonColor: '#3085d6',
    cancelButtonColor: '#d33',
  }).then((result) => {
    if (result.isConfirmed) {
      submit()
    }
  })
}

function buildReturnUrl() {
  let baseUrl = null
  let mes = mesContexto
  let anio = anioContexto

  try {
    const ctx = sessionStorage.getItem('am_edit_context')
    if (ctx) {
      const parsed = JSON.parse(ctx)
      if (
        parsed?.url &&
        String(parsed.proyecto) === String(props.proyecto.id) &&
        parsed.tabla === 'caja'
      ) {
        baseUrl = new URL(parsed.url, window.location.origin)
        mes = parsed.mes || mes
        anio = parsed.anio || anio
      }
    }
  } catch (e) {}

  if (!baseUrl) {
    baseUrl = new URL(`/proyectos/${props.proyecto.id}/inventario-salidas`, window.location.origin)
  }

  baseUrl.searchParams.set('tab', 'Contabilidad')
  baseUrl.searchParams.set('tabla', 'caja')
  baseUrl.searchParams.set('mes', String(mes))
  baseUrl.searchParams.set('anio', String(anio))

  return baseUrl.pathname + baseUrl.search
}

// Enviar PUT usando useForm; NO enviamos inventarioLocal.
// Usamos opciones onSuccess / onError para actuar después.
function submit() {
  const query = contextoParams.toString()
  const updateUrl = route('proyectos.amcaja.update', {
    proyecto: props.proyecto.id,
    id: props.acta.id
  }) + (query ? `?${query}` : '')

  form.put(updateUrl, {
    preserveScroll: true,
    onSuccess: (page) => {
      const err = page?.props?.flash?.error || flashError.value
      if (err) {
        Swal.fire({
          title: 'Error',
          text: err,
          icon: 'error',
        })
        return
      }
      if (inventarioLocal.value) {
        const url = `/proyectos/${props.proyecto.id}/inventarios/create` +
          `?am_row_id=${props.acta.id}` +
          `&am_table=${props.tabla}` +
          `&descripcion=${encodeURIComponent(form.descripcion)}` +
          `&numero=${encodeURIComponent(form.n_acta)}`

        window.location.href = url
        return
      }

      Swal.fire({
        title: 'Guardado',
        text: 'Los cambios se guardaron correctamente.',
        icon: 'success',
        timer: 1500,
        showConfirmButton: false,
        timerProgressBar: true,
      }).then(() => {
        if (volverTrasGuardar.value) {
          window.location.href = buildReturnUrl()
        } else {
          window.location.reload()
        }
      })
    },
    onError: () => {
      Swal.fire({
        title: 'Error',
        text: flashError.value || 'Ocurrió un error al guardar. Revisa los campos.',
        icon: 'error',
      })
    }
  })
}


function volver() {
  window.location.href = buildReturnUrl()
}
</script>
