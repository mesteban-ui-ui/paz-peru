<script setup>
import { ref, computed } from 'vue';
import { router } from '@inertiajs/vue3';
import axios from 'axios';
import Swal from 'sweetalert2';

const props = defineProps({
    proyecto: Object,
    actas: Array,
    mesActivo: Number,
    anioActivo: Number,
    user: Object,
    selectedIds: {
        type: Array,
        default: () => []
    }
});

const emit = defineEmits(['update:selectedIds']);

// Helper functions
const formatNumber = (n) => {
    if (n === null || n === undefined) return '0.00';
    const num = Number(n);
    if (isNaN(num)) return n;
    return num.toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 });
};

const nombreMes = (m) => {
    const meses = ['Ene', 'Feb', 'Mar', 'Abr', 'May', 'Jun', 'Jul', 'Ago', 'Sep', 'Oct', 'Nov', 'Dic'];
    return meses[(m - 1 + 12) % 12] ?? m;
};

// Función para eliminar acta de banco
const eliminarBanco = async (id) => {
    const conf = await Swal.fire({
        title: 'Eliminar registro',
        text: '¿Seguro que deseas eliminar esta acta de Banco?',
        icon: 'warning',
        showCancelButton: true,
        confirmButtonText: 'Sí, eliminar'
    });
    
    if (!conf.isConfirmed) return;

    try {
        await axios.delete(`/proyectos/${props.proyecto.id}/ambanco/${id}`);
        Swal.fire('Eliminado', 'Registro de banco eliminado correctamente.', 'success');
        router.reload();
    } catch (err) {
        console.error('Error al eliminar banco:', err);
        Swal.fire('Error', err.response?.data?.message || 'No se pudo eliminar.', 'error');
    }
};

const saldoApertura = computed(() => {

    if (!props.actas || props.actas.length === 0) return 0;

    const ordenadas = [...props.actas].sort(
        (a, b) => new Date(a.fecha) - new Date(b.fecha)
    );

    const primer = ordenadas[0];

    const ingreso = parseFloat(primer.ingresos || 0);
    const egreso = parseFloat(primer.egresos || 0);
    const saldo = parseFloat(primer.saldo || 0);

    return saldo - ingreso + egreso;

});

const totalIngresos = computed(() =>
    (props.actas || []).reduce((suma, acta) => suma + (parseFloat(acta.ingresos) || 0), 0)
);

const totalEgresos = computed(() =>
    (props.actas || []).reduce((suma, acta) => suma + (parseFloat(acta.egresos) || 0), 0)
);

const saldoCierre = computed(() => {
    const actas = props.actas || [];
    if (actas.length === 0) return saldoApertura.value;

    return parseFloat(actas[actas.length - 1]?.saldo) || 0;
});

const toggleFila = (id) => {
    if (props.selectedIds.includes(id)) {
        emit('update:selectedIds', props.selectedIds.filter(selectedId => selectedId !== id));
    } else {
        emit('update:selectedIds', [...props.selectedIds, id]);
    }
};
</script>

<template>
    <div class="overflow-x-auto">
        <table class="min-w-full text-sm text-left border dark:border-gray-700">
            <thead class="sticky top-0 z-10 bg-gray-200 dark:bg-gray-700 text-gray-700 dark:text-gray-100">
                <tr>
                    <th v-if="user.role === 'admin'" class="p-3 w-10"></th>
                    <th class="p-3">N° Banco</th>
                    <th class="p-3">Fecha</th>
                    <th class="p-3">Descripción</th>
                    <th class="p-3">Presupuestario</th>
                    <th class="p-3">Actividad</th>
                    <th class="p-3">Ingresos</th>
                    <th class="p-3">Egresos</th>
                    <th class="p-3">Saldo</th>
                    <th v-if="user.role === 'admin'" class="p-3">Acciones</th>
                </tr>
            </thead>
            <tbody>
                <!-- Saldo apertura -->
                <tr class="bg-gray-50 dark:bg-gray-800 text-sm dark:text-white">
                    <td v-if="user.role === 'admin'" class="p-3"></td>
                    <td class="p-3" colspan="5">
                        Saldo apertura — {{ nombreMes(mesActivo === 1 ? 12 : mesActivo - 1) }}
                        {{ mesActivo === 1 ? (anioActivo - 1) : anioActivo }}
                    </td>
                    <td class="p-3"></td>
                    <td class="p-3"></td>
                    <td class="p-3 font-semibold">
                        {{ formatNumber(saldoApertura) }}
                    </td>
                    <td v-if="user.role === 'admin'" class="p-3"></td>
                </tr>

                <!-- Filas de actas -->
                <tr v-for="acta in actas" :key="acta.id"
                    class="border-t dark:text-white dark:border-gray-700 hover:bg-gray-100 dark:hover:bg-gray-700 transition">
                    <td v-if="user.role === 'admin'" class="p-3">
                        <input
                            type="checkbox"
                            class="rounded border-gray-400 text-blue-600 focus:ring-blue-500"
                            :checked="selectedIds.includes(acta.id)"
                            @change="toggleFila(acta.id)"
                        >
                    </td>
                    <td class="p-3">{{ acta.n_acta }}</td>
                    <td class="p-3">{{ acta.fecha }}</td>
                    <td class="p-3">{{ acta.descripcion }}</td>
                    <td class="p-3">{{ acta.presupuestario }}</td>
                    <td class="p-3">{{ acta.actividad }}</td>
                    <td class="p-3 text-green-600 font-semibold">{{ formatNumber(acta.ingresos) }}</td>
                    <td class="p-3 text-red-600 font-semibold">{{ formatNumber(acta.egresos) }}</td>
                    <td class="p-3 font-bold">{{ formatNumber(acta.saldo) }}</td>
                    
                    <td v-if="user.role === 'admin'" class="p-3 flex gap-2 items-center">
                        <a href="#"
                            @click.prevent="() => { try { sessionStorage.setItem('am_edit_context', JSON.stringify({ url: window.location.pathname + window.location.search, proyecto: proyecto.id, tabla: 'banco', mes: mesActivo, anio: anioActivo })); } catch(e){} router.get(route('proyectos.ambanco.edit', { proyecto: proyecto.id, id: acta.id }), { mes: mesActivo, anio: anioActivo, tabla: 'banco' }); }"
                            class="flex items-center justify-center w-9 h-9 bg-blue-500 text-white rounded-lg">✏️</a>
                        <button @click="eliminarBanco(acta.id)" title="Eliminar"
                            class="flex items-center justify-center w-9 h-9 bg-red-500 text-white rounded-lg">🗑️
                        </button>
                    </td>
                </tr>

                <tr v-if="actas.length === 0">
                    <td class="p-3 text-gray-500 italic" :colspan="user.role === 'admin' ? 10 : 8">No hay registros en Banco.</td>
                </tr>
            </tbody>
            <tfoot>
                <tr class="border-t-2 border-gray-400 dark:border-gray-500 bg-gray-100 dark:bg-gray-900 font-bold dark:text-white">
                    <td v-if="user.role === 'admin'" class="p-3"></td>
                    <td class="p-3" colspan="5">Total del mes</td>
                    <td class="p-3 text-green-600 font-bold">{{ formatNumber(totalIngresos) }}</td>
                    <td class="p-3 text-red-600 font-bold">{{ formatNumber(totalEgresos) }}</td>
                    <td class="p-3 font-bold">{{ formatNumber(saldoCierre) }}</td>
                    <td v-if="user.role === 'admin'" class="p-3"></td>
                </tr>
            </tfoot>
        </table>
    </div>
</template>