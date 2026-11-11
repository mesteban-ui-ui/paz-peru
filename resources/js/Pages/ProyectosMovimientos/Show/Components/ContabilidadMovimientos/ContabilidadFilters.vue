<script setup>
import { ref, computed } from 'vue';
import { router } from '@inertiajs/vue3'

const props = defineProps({
    tablaVisible: String,
    mesActivo: Number,
    anioActivo: Number,
    aniosDisponibles: {
        type: Array,
        default: () => [],
    },
    user: Object,
    selectedCount: {
        type: Number,
        default: 0
    }
});

const emit = defineEmits([
    'set-tabla',
    'prev-month',
    'next-month',
    'set-mes-anio',
    'agregar-am',
    'agregar-easy',
    'exportar-excel',
    'recalcular-caja',
    'recalcular-banco',
    'eliminar-seleccionados'
]);

// Computed para labels y clases
const tablaVisibleLabel = computed(() => {
    if (props.tablaVisible === 'caja') return 'Caja';
    if (props.tablaVisible === 'banco') return 'Banco';
    if (props.tablaVisible === 'easy') return 'Easy';
    return '';
});

const badgeClass = computed(() => {
    if (props.tablaVisible === 'caja') return 'bg-green-100 text-green-800 dark:bg-green-900 dark:text-green-200';
    if (props.tablaVisible === 'banco') return 'bg-blue-100 text-blue-800 dark:bg-blue-900 dark:text-blue-200';
    return 'bg-yellow-100 text-yellow-800 dark:bg-yellow-900 dark:text-yellow-200';
});

// Helper para nombre del mes
const nombreMes = (m) => {
    const meses = ['Ene', 'Feb', 'Mar', 'Abr', 'May', 'Jun', 'Jul', 'Ago', 'Sep', 'Oct', 'Nov', 'Dic'];
    return meses[(m - 1 + 12) % 12] ?? m;
};

const irAOrden = () => {
    router.visit('/orden')
}

</script>

<template>
    <div class="flex items-center justify-between mb-4">
        <div class="flex items-center gap-3">
            <h2 class="text-lg font-bold text-gray-800 dark:text-gray-100">Libro de Contabilidad</h2>
            <span :class="badgeClass" class="text-sm px-3 py-1 rounded-full font-medium">
                {{ tablaVisibleLabel }}
            </span>
            <span class="text-xs text-gray-500 dark:text-gray-400 ml-2">— ventana activa</span>
        </div>

        <div class="flex items-center gap-3">
            <!-- Pestañas -->
            <div class="inline-flex rounded-md shadow-sm" role="tablist" aria-label="Tipo de tabla">
                <button 
                    @click="emit('set-tabla', 'caja')"
                    :class="tablaVisible === 'caja' ? 'bg-blue-600 text-white' : 'bg-gray-100 text-gray-700 dark:bg-gray-700 dark:text-gray-300'"
                    class="px-3 py-1.5 rounded-l border border-gray-300 dark:border-gray-600 transition-colors duration-200 hover:bg-blue-500 hover:text-white"
                >
                    Caja
                </button>
                <button 
                    @click="emit('set-tabla', 'banco')"
                    :class="tablaVisible === 'banco' ? 'bg-blue-600 text-white' : 'bg-gray-100 text-gray-700 dark:bg-gray-700 dark:text-gray-300'"
                    class="px-3 py-1.5 border-y border-gray-300 dark:border-gray-600 transition-colors duration-200 hover:bg-blue-500 hover:text-white"
                >
                    Banco
                </button>
                <button 
                    @click="emit('set-tabla', 'easy')"
                    :class="tablaVisible === 'easy' ? 'bg-blue-600 text-white' : 'bg-gray-100 text-gray-700 dark:bg-gray-700 dark:text-gray-300'"
                    class="px-3 py-1.5 rounded-r border border-gray-300 dark:border-gray-600 transition-colors duration-200 hover:bg-blue-500 hover:text-white"
                >
                    Easy
                </button>
            </div>

            <!-- Selector mes/año -->
            <div class="flex items-center gap-2 p-2 border rounded bg-gray-50 dark:bg-gray-900 dark:border-gray-700">
                <button 
                    @click="emit('prev-month')"
                    class="px-3 py-1 rounded bg-gray-100 dark:bg-gray-700 hover:bg-gray-200 dark:hover:bg-gray-600 transition-colors duration-200"
                    title="Mes anterior"
                >
                    ‹
                </button>
                <div class="flex items-center gap-2">
                    <select
                        :value="mesActivo"
                        @change="emit('set-mes-anio', Number($event.target.value), anioActivo)"
                        class="px-2 py-1 rounded border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-800 text-gray-800 dark:text-gray-100 text-sm focus:outline-none focus:ring-2 focus:ring-blue-400"
                        title="Mes"
                    >
                        <option v-for="m in 12" :key="m" :value="m">{{ nombreMes(m) }}</option>
                    </select>
                    <select
                        :value="anioActivo"
                        @change="emit('set-mes-anio', mesActivo, Number($event.target.value))"
                        class="px-2 py-1 rounded border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-800 text-gray-800 dark:text-gray-100 text-sm focus:outline-none focus:ring-2 focus:ring-blue-400"
                        title="Año"
                    >
                        <option v-for="a in aniosDisponibles" :key="a" :value="a">{{ a }}</option>
                    </select>
                </div>
                <button 
                    @click="emit('next-month')"
                    class="px-3 py-1 rounded bg-gray-100 dark:bg-gray-700 hover:bg-gray-200 dark:hover:bg-gray-600 transition-colors duration-200"
                    title="Mes siguiente"
                >
                    ›
                </button>
            </div>

            <!-- Acciones -->
            <div class="flex items-center gap-2">

                <a v-if="user && user.role === 'admin'" href="/orden" 
                class="inline-flex items-center px-3 py-2 bg-gray-500 hover:bg-gray-600 text-white rounded-lg transition duration-200">
                    <svg class="w-5 h-5 mr-2" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" 
                            d="M10.325 4.317c.426-1.756 2.924-1.756 3.35 0a1.724 1.724 0 002.573 1.066c1.543-.94 3.31.826 2.37 2.37a1.724 1.724 0 001.065 2.572c1.756.426 1.756 2.924 0 3.35a1.724 1.724 0 00-1.066 2.573c.94 1.543-.826 3.31-2.37 2.37a1.724 1.724 0 00-2.572 1.065c-.426 1.756-2.924 1.756-3.35 0a1.724 1.724 0 00-2.573-1.066c-1.543.94-3.31-.826-2.37-2.37a1.724 1.724 0 00-1.065-2.572c-1.756-.426-1.756-2.924 0-3.35a1.724 1.724 0 001.066-2.573c-.94-1.543.826-3.31 2.37-2.37.996.608 2.296.07 2.572-1.065z"></path>
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"></path>
                    </svg>
                    <span>Ordenar Tablas</span>
                </a>         

                <button 
                    v-if="user.role === 'admin'" 
                    @click="emit('agregar-am')"
                    class="px-4 py-2 bg-green-500 text-white rounded-lg shadow hover:bg-green-600 focus:outline-none focus:ring-2 focus:ring-green-400 transition-colors duration-200"
                >
                    Agregar
                </button>

                <button 
                    v-if="user.role === 'admin'" 
                    @click="emit('agregar-easy')"
                    class="px-4 py-2 bg-green-500 text-white rounded-lg shadow hover:bg-green-600 focus:outline-none focus:ring-2 focus:ring-green-400 transition-colors duration-200"
                >
                    Agregar Easy
                </button>

                <button 
                    @click="emit('exportar-excel')"
                    class="px-3 py-1.5 rounded bg-yellow-600 text-white hover:bg-yellow-700 focus:outline-none focus:ring-2 focus:ring-yellow-400 transition-colors duration-200"
                >
                    Exportar a Excel
                </button>

                <button
                    v-if="user && user.role === 'admin' && selectedCount > 0 && ['caja', 'banco'].includes(tablaVisible)"
                    @click="emit('eliminar-seleccionados')"
                    class="px-3 py-1.5 rounded bg-red-700 text-white hover:bg-red-800 focus:outline-none focus:ring-2 focus:ring-red-400 transition-colors duration-200"
                >
                    Eliminar seleccionados ({{ selectedCount }})
                </button>

                <!-- Botones para recalcular (solo admin) -->
                <button 
                    v-if="user.role === 'admin' && tablaVisible === 'caja'" 
                    @click="emit('recalcular-caja')"
                    class="px-3 py-1.5 rounded bg-red-600 text-white hover:bg-red-700 focus:outline-none focus:ring-2 focus:ring-red-400 transition-colors duration-200"
                >
                    Recalcular Caja
                </button>

                <button 
                    v-if="user.role === 'admin' && tablaVisible === 'banco'" 
                    @click="emit('recalcular-banco')"
                    class="px-3 py-1.5 rounded bg-red-600 text-white hover:bg-red-700 focus:outline-none focus:ring-2 focus:ring-red-400 transition-colors duration-200"
                >
                    Recalcular Banco
                </button>
            </div>
        </div>
    </div>

    <!-- Línea informativa -->
    <div class="text-sm text-gray-500 dark:text-gray-400 mb-2">
        Mostrando: <strong class="text-gray-700 dark:text-gray-300">{{ tablaVisibleLabel }}</strong> — 
        {{ nombreMes(mesActivo) }} {{ anioActivo }}
    </div>
</template>