<template>
  <AuthenticatedLayout>
    <Head :title="`Inventario - ${proyecto.nombre}`" />

    <div class="max-w-7xl mx-auto px-4 py-8">
      <div class="flex items-center justify-between mb-6">
        <h1 class="text-2xl font-semibold text-gray-800 dark:text-gray-200">
          Inventario de {{ proyecto.nombre }}
        </h1>
        <Link
          :href="`/proyectos/${proyecto.id}/inventarios/create`"
          class="px-4 py-2 bg-blue-600 text-white rounded hover:bg-blue-700"
        >
          Nuevo producto
        </Link>
      </div>

      <div v-if="inventarios.length === 0" class="p-6 bg-white dark:bg-gray-800 rounded shadow">
        <p class="text-gray-600 dark:text-gray-300">No hay productos registrados.</p>
      </div>

      <div v-else class="overflow-x-auto bg-white dark:bg-gray-800 rounded shadow">
        <table class="min-w-full text-sm">
          <thead class="bg-gray-100 dark:bg-gray-700 text-left">
            <tr>
              <th class="px-4 py-3">Código</th>
              <th class="px-4 py-3">Fecha</th>
              <th class="px-4 py-3">Descripción</th>
              <th class="px-4 py-3">Categoría</th>
              <th class="px-4 py-3">Unidad</th>
              <th class="px-4 py-3">Entradas</th>
              <th class="px-4 py-3">Salidas</th>
              <th class="px-4 py-3">Stock</th>
              <th class="px-4 py-3">Acciones</th>
            </tr>
          </thead>
          <tbody>
            <tr
              v-for="item in inventarios"
              :key="item.id"
              class="border-t border-gray-200 dark:border-gray-600"
            >
              <td class="px-4 py-3">{{ item.codigo }}</td>
              <td class="px-4 py-3">{{ item.fecha ? String(item.fecha).slice(0, 10) : '—' }}</td>
              <td class="px-4 py-3">{{ item.descripcion }}</td>
              <td class="px-4 py-3">{{ item.categoria }}</td>
              <td class="px-4 py-3">{{ item.unidad_medida }}</td>
              <td class="px-4 py-3">{{ item.entradas }}</td>
              <td class="px-4 py-3">{{ item.salidas }}</td>
              <td class="px-4 py-3">{{ item.stock }}</td>
              <td class="px-4 py-3">
                <Link
                  :href="`/proyectos/${proyecto.id}/inventarios/${item.id}/edit`"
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
  inventarios: Array,
});
</script>
