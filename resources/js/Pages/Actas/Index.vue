<script setup>
import { ref, watch, onMounted } from 'vue';
import { Link } from '@inertiajs/vue3';
import axios from 'axios';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import { useActasSalidas } from '@/Composables/useActaSalidaPdf.js';

const props = defineProps({ proyecto: Object });
const { actaPdf2_downloadPdfFile, actaPdf2_openPdfFile } = useActasSalidas();

const actas = ref([]);
const cargando = ref(true);
const error = ref('');
const filtro = ref('');
const estado = ref('');
const origen = ref('');
const fechaDesde = ref('');
const fechaHasta = ref('');
const pagina = ref(1);
const porPagina = 15;
const total = ref(0);
const ultimaPagina = ref(1);
let debounce = null;

const fetchActas = async () => {
  cargando.value = true;
  error.value = '';
  try {
    const res = await axios.get(`/proyectos/${props.proyecto.id}/actas`, {
      params: {
        page: pagina.value,
        per_page: porPagina,
        q: filtro.value || undefined,
        estado: estado.value || undefined,
        origen: origen.value || undefined,
        fecha_desde: fechaDesde.value || undefined,
        fecha_hasta: fechaHasta.value || undefined,
      },
    });
    actas.value = Array.isArray(res.data?.actas) ? res.data.actas : [];
    total.value = Number(res.data?.meta?.total ?? actas.value.length);
    ultimaPagina.value = Math.max(1, Number(res.data?.meta?.last_page ?? 1));

    if (pagina.value > ultimaPagina.value) {
      pagina.value = ultimaPagina.value;
      return fetchActas();
    }
  } catch (err) {
    console.error('fetchActas error', err);
    error.value = 'No se pudieron cargar las actas.';
    actas.value = [];
    total.value = 0;
  } finally {
    cargando.value = false;
  }
};

const programarFetch = () => {
  clearTimeout(debounce);
  debounce = setTimeout(() => {
    pagina.value = 1;
    fetchActas();
  }, 300);
};

const cambiarPagina = (nueva) => {
  pagina.value = Math.min(Math.max(1, nueva), ultimaPagina.value);
};

const formatoCreacion = (value) => {
  if (!value) return '—';
  const raw = String(value);
  const iso = raw.includes('T') ? raw : raw.replace(' ', 'T') + 'Z';
  const fecha = new Date(iso);
  if (Number.isNaN(fecha.getTime())) return raw.slice(0, 10);
  return fecha.toLocaleString('es-PE', {
    day: '2-digit',
    month: '2-digit',
    year: 'numeric',
    hour: '2-digit',
    minute: '2-digit',
    hour12: true,
  });
};

const formatoEntrega = (value) => {
  if (!value) return '—';
  const [anio, mes, dia] = String(value).slice(0, 10).split('-');
  return dia && mes && anio ? `${dia}/${mes}/${anio}` : String(value);
};

watch([filtro, estado, origen, fechaDesde, fechaHasta], programarFetch);
watch(pagina, fetchActas);

onMounted(fetchActas);

const actaFormData = (acta) => ({
  nombre: acta.nombre || '',
  nombres: acta.nombres || acta.nombre || '',
  apellidos: acta.apellidos || '',
  dni: acta.dni || '',
  lugar: acta.lugar || '',
  distrito: acta.distrito || '',
  fecha: acta.fecha || '',
  hora: acta.hora || '',
  tipo_uso: acta.tipo_uso || '',
});

const verActa = async (acta) => {
  if (acta.url_imprimir) {
    window.open(acta.url_imprimir, '_blank');
    return;
  }

  await actaPdf2_openPdfFile(actaFormData(acta), { value: acta.items || [] }, { value: acta.n_acta }, props);
};

const reimprimirActa = async (acta) => {
  if (acta.url_imprimir) {
    window.open(`${acta.url_imprimir}?auto=1`, '_blank');
    return;
  }

  await actaPdf2_downloadPdfFile(actaFormData(acta), { value: acta.items || [] }, { value: acta.n_acta }, props);
};

const desvincularActa = async (acta) => {
  if (!acta.salida_id) return;

  const etiqueta = acta.salida_n_acta || 'la salida';
  if (!window.confirm(`¿Desvincular ${acta.n_acta} de ${etiqueta}?`)) return;

  try {
    await axios.patch(`/proyectos/${props.proyecto.id}/actas/${acta.id}/desvincular`);
    await fetchActas();
  } catch (err) {
    console.error('desvincularActa error', err);
    error.value = err.response?.data?.message || 'No se pudo desvincular el acta.';
  }
};

const etiquetaEstado = (valor) => {
  const mapa = {
    emitida: 'Emitida',
    anulada: 'Anulada',
    aceptado: 'Aceptada',
    pendiente: 'Pendiente',
  };
  return mapa[String(valor || '').toLowerCase()] || valor || '—';
};

const claseEstado = (valor) => {
  const estadoNormalizado = String(valor || '').toLowerCase();
  if (estadoNormalizado === 'anulada') return 'bg-red-100 text-red-700 dark:bg-red-900/40 dark:text-red-300';
  if (estadoNormalizado === 'pendiente') return 'bg-amber-100 text-amber-700 dark:bg-amber-900/40 dark:text-amber-300';
  return 'bg-emerald-100 text-emerald-700 dark:bg-emerald-900/40 dark:text-emerald-300';
};
</script>

<template>
  <AuthenticatedLayout>
    <template #header>
      <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
        <div>
          <h2 class="text-xl font-semibold text-gray-900 dark:text-gray-100">Gestión de actas</h2>
          <p class="text-sm text-gray-500 dark:text-gray-400">{{ proyecto.nombre }}</p>
        </div>
        <Link :href="`/proyectos/${proyecto.id}/salidas/create`"
          class="inline-flex items-center justify-center rounded-md bg-blue-600 px-4 py-2 text-sm font-semibold text-white hover:bg-blue-700">
          Registrar salida
        </Link>
      </div>
    </template>

    <div class="mx-auto max-w-7xl space-y-4 p-6">
      <div class="rounded-lg bg-white p-4 shadow dark:bg-gray-800">
        <div class="grid grid-cols-1 gap-3 md:grid-cols-2 lg:grid-cols-5">
          <div class="lg:col-span-2">
            <label class="mb-1 block text-xs font-medium text-gray-600 dark:text-gray-300">Buscar</label>
            <input v-model="filtro" type="search" placeholder="N° acta, persona, DNI, producto..."
              class="w-full rounded border border-gray-300 bg-white p-2 text-sm text-gray-900 dark:border-gray-600 dark:bg-gray-700 dark:text-gray-100" />
          </div>
          <div>
            <label class="mb-1 block text-xs font-medium text-gray-600 dark:text-gray-300">Estado</label>
            <select v-model="estado"
              class="w-full rounded border border-gray-300 bg-white p-2 text-sm text-gray-900 dark:border-gray-600 dark:bg-gray-700 dark:text-gray-100">
              <option value="">Todos</option>
              <option value="emitida">Emitida</option>
              <option value="anulada">Anulada</option>
              <option value="aceptado">Aceptada</option>
              <option value="pendiente">Pendiente</option>
            </select>
          </div>
          <div>
            <label class="mb-1 block text-xs font-medium text-gray-600 dark:text-gray-300">Origen</label>
            <select v-model="origen"
              class="w-full rounded border border-gray-300 bg-white p-2 text-sm text-gray-900 dark:border-gray-600 dark:bg-gray-700 dark:text-gray-100">
              <option value="">Todos</option>
              <option value="salida">Salida</option>
              <option value="acta">Acta guardada</option>
            </select>
          </div>
          <div class="flex items-end">
            <button @click="fetchActas"
              class="w-full rounded bg-gray-700 px-3 py-2 text-sm font-medium text-white hover:bg-gray-800">
              Actualizar
            </button>
          </div>
          <div>
            <label class="mb-1 block text-xs font-medium text-gray-600 dark:text-gray-300">Entrega desde</label>
            <input v-model="fechaDesde" type="date"
              class="w-full rounded border border-gray-300 bg-white p-2 text-sm text-gray-900 dark:border-gray-600 dark:bg-gray-700 dark:text-gray-100" />
          </div>
          <div>
            <label class="mb-1 block text-xs font-medium text-gray-600 dark:text-gray-300">Entrega hasta</label>
            <input v-model="fechaHasta" type="date"
              class="w-full rounded border border-gray-300 bg-white p-2 text-sm text-gray-900 dark:border-gray-600 dark:bg-gray-700 dark:text-gray-100" />
          </div>
        </div>
      </div>

      <div v-if="error" class="rounded border border-red-200 bg-red-50 p-3 text-sm text-red-700 dark:border-red-800 dark:bg-red-900/30 dark:text-red-300">
        {{ error }}
      </div>

      <div class="overflow-hidden rounded-lg bg-white shadow dark:bg-gray-800">
        <div v-if="cargando" class="p-6 text-center text-sm text-gray-500 dark:text-gray-400">Cargando actas…</div>

        <div v-else-if="!actas.length" class="p-6 text-center text-sm text-gray-500 dark:text-gray-400">
          No hay actas que coincidan con los filtros.
        </div>

        <div v-else class="overflow-x-auto">
          <table class="min-w-full divide-y divide-gray-200 text-sm dark:divide-gray-700">
            <thead class="bg-gray-50 dark:bg-gray-900">
              <tr>
                <th class="px-3 py-2 text-left font-semibold text-gray-700 dark:text-gray-200">N° acta</th>
                <th class="px-3 py-2 text-left font-semibold text-gray-700 dark:text-gray-200">Creación</th>
                <th class="px-3 py-2 text-left font-semibold text-gray-700 dark:text-gray-200">Entrega</th>
                <th class="px-3 py-2 text-left font-semibold text-gray-700 dark:text-gray-200">Persona</th>
                <th class="px-3 py-2 text-left font-semibold text-gray-700 dark:text-gray-200">DNI</th>
                <th class="px-3 py-2 text-left font-semibold text-gray-700 dark:text-gray-200">Lugar / distrito</th>
                <th class="px-3 py-2 text-left font-semibold text-gray-700 dark:text-gray-200">Tipo</th>
                <th class="px-3 py-2 text-left font-semibold text-gray-700 dark:text-gray-200">Estado</th>
                <th class="px-3 py-2 text-left font-semibold text-gray-700 dark:text-gray-200">Origen</th>
                <th class="px-3 py-2 text-right font-semibold text-gray-700 dark:text-gray-200">Acciones</th>
              </tr>
            </thead>
            <tbody class="divide-y divide-gray-100 dark:divide-gray-700">
              <tr v-for="a in actas" :key="a.id" class="hover:bg-gray-50 dark:hover:bg-gray-700/40">
                <td class="whitespace-nowrap px-3 py-2 font-medium text-gray-900 dark:text-gray-100">
                  {{ a.n_acta }}
                </td>
                <td class="whitespace-nowrap px-3 py-2 text-gray-600 dark:text-gray-300">
                  {{ formatoCreacion(a.created_at) }}
                </td>
                <td class="whitespace-nowrap px-3 py-2 text-gray-600 dark:text-gray-300">
                  {{ formatoEntrega(a.fecha) }}
                </td>
                <td class="min-w-[180px] px-3 py-2 text-gray-700 dark:text-gray-200">
                  {{ a.nombre || '—' }}
                </td>
                <td class="whitespace-nowrap px-3 py-2 text-gray-600 dark:text-gray-300">
                  {{ a.dni || '—' }}
                </td>
                <td class="min-w-[160px] px-3 py-2 text-gray-600 dark:text-gray-300">
                  {{ a.lugar || '—' }} / {{ a.distrito || '—' }}
                </td>
                <td class="whitespace-nowrap px-3 py-2 capitalize text-gray-600 dark:text-gray-300">
                  {{ a.tipo_uso || '—' }}
                </td>
                <td class="whitespace-nowrap px-3 py-2">
                  <span class="rounded-full px-2 py-1 text-xs font-medium" :class="claseEstado(a.estado)">
                    {{ etiquetaEstado(a.estado) }}
                  </span>
                </td>
                <td class="whitespace-nowrap px-3 py-2">
                  <span v-if="a.source === 'salida'"
                    class="rounded-full bg-blue-100 px-2 py-1 text-xs font-medium text-blue-700 dark:bg-blue-900/40 dark:text-blue-300">
                    Salida
                  </span>
                  <span v-else
                    class="rounded-full bg-purple-100 px-2 py-1 text-xs font-medium text-purple-700 dark:bg-purple-900/40 dark:text-purple-300">
                    Acta
                  </span>
                  <div v-if="a.source === 'acta' && a.salida_n_acta" class="mt-1 text-[11px] text-gray-500 dark:text-gray-400">
                    Vinculada a {{ a.salida_n_acta }}
                  </div>
                </td>
                <td class="whitespace-nowrap px-3 py-2 text-right">
                  <div class="flex justify-end gap-1">
                    <button @click="verActa(a)"
                      class="rounded bg-gray-600 px-2 py-1 text-xs font-medium text-white hover:bg-gray-700">
                      Ver
                    </button>
                    <button @click="reimprimirActa(a)"
                      class="rounded bg-blue-600 px-2 py-1 text-xs font-medium text-white hover:bg-blue-700">
                      Reimprimir
                    </button>
                    <button v-if="a.salida_id" @click="desvincularActa(a)"
                      class="rounded bg-amber-600 px-2 py-1 text-xs font-medium text-white hover:bg-amber-700">
                      Desvincular
                    </button>
                  </div>
                </td>
              </tr>
            </tbody>
          </table>
        </div>

        <div v-if="!cargando && actas.length" class="flex flex-col gap-2 border-t border-gray-200 px-4 py-3 text-sm dark:border-gray-700 sm:flex-row sm:items-center sm:justify-between">
          <span class="text-gray-600 dark:text-gray-300">{{ total }} acta(s)</span>
          <div class="flex items-center gap-2">
            <button :disabled="pagina === 1" @click="cambiarPagina(pagina - 1)"
              class="rounded border border-gray-300 px-3 py-1 text-gray-700 disabled:cursor-not-allowed disabled:opacity-40 dark:border-gray-600 dark:text-gray-200">
              Anterior
            </button>
            <span class="text-gray-600 dark:text-gray-300">Página {{ pagina }} de {{ ultimaPagina }}</span>
            <button :disabled="pagina === ultimaPagina" @click="cambiarPagina(pagina + 1)"
              class="rounded border border-gray-300 px-3 py-1 text-gray-700 disabled:cursor-not-allowed disabled:opacity-40 dark:border-gray-600 dark:text-gray-200">
              Siguiente
            </button>
          </div>
        </div>
      </div>
    </div>
  </AuthenticatedLayout>
</template>
