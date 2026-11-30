<template>
  <AuthenticatedLayout>
    <Head :title="`Salidas - ${proyecto.nombre}`" />

    <div class="max-w-7xl mx-auto px-4 py-8">
      <div class="flex items-center justify-between mb-6">
        <h1 class="text-2xl font-semibold text-gray-800 dark:text-gray-200">
          Salidas de {{ proyecto.nombre }}
        </h1>
        <Link
          :href="`/proyectos/${proyecto.id}/salidas/create`"
          class="px-4 py-2 bg-blue-600 text-white rounded hover:bg-blue-700"
        >
          Nueva salida
        </Link>
      </div>

      <div v-if="salidas.length === 0" class="p-6 bg-white dark:bg-gray-800 rounded shadow">
        <p class="text-gray-600 dark:text-gray-300">No hay salidas registradas.</p>
      </div>

      <div v-else class="overflow-x-auto bg-white dark:bg-gray-800 rounded shadow">
        <table class="min-w-full text-sm">
          <thead class="bg-gray-100 dark:bg-gray-700 text-left">
            <tr>
              <th class="px-4 py-3">Acta</th>
              <th class="px-4 py-3">Fecha</th>
              <th class="px-4 py-3">Producto</th>
              <th class="px-4 py-3">Cantidad</th>
              <th class="px-4 py-3">Unidad</th>
              <th class="px-4 py-3">Estado</th>
              <th class="px-4 py-3">Acciones</th>
            </tr>
          </thead>
          <tbody>
            <tr
              v-for="salida in salidas"
              :key="salida.id"
              class="border-t border-gray-200 dark:border-gray-600"
            >
              <td class="px-4 py-3">{{ salida.n_acta }}</td>
              <td class="px-4 py-3">{{ salida.fecha ? String(salida.fecha).slice(0, 10) : '—' }}</td>
              <td class="px-4 py-3">{{ salida.producto_label || salida.producto || '—' }}</td>
              <td class="px-4 py-3">{{ salida.cantidad }}</td>
              <td class="px-4 py-3">{{ salida.um || '—' }}</td>
              <td class="px-4 py-3">{{ salida.estado }}</td>
              <td class="px-4 py-3">
                <Link
                  :href="`/proyectos/${proyecto.id}/salidas/${salida.id}/edit`"
                  class="text-blue-600 hover:underline"
                >
                  Editar
                </Link>
              </td>
            </tr>
          </tbody>
        </table>
      </div>
    </div>
  </AuthenticatedLayout>
</template>

<script setup>
import { Head, Link } from '@inertiajs/vue3';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';

defineProps({
  proyecto: Object,
  salidas: Array,
});
</script>
