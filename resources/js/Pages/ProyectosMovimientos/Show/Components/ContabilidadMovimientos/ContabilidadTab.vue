<script setup>
import { ref, computed, onMounted } from 'vue';
import { router } from '@inertiajs/vue3';
import axios from 'axios';
import CajaTable from './CajaTable.vue';
import BancoTable from './BancoTable.vue';
import EasyTable from './EasyTable.vue';
import ContabilidadFilters from './ContabilidadFilters.vue';
import Swal from "sweetalert2";

const props = defineProps({
    proyecto: Object,
    caja: Array,
    banco: Array,
    easy: Array,
    user: Object
});

const emit = defineEmits(['agregar-am', 'agregar-easy']);

// Estados específicos de contabilidad
const getInitialState = () => {
    const hoy = new Date();
    const defaults = {
        tabla: 'caja',
        mes: hoy.getMonth() + 1,
        anio: hoy.getFullYear(),
    };

    if (typeof window === 'undefined') return defaults;

    const params = new URLSearchParams(window.location.search);
    const tablaParam = params.get('tabla');
    const mesParam = Number(params.get('mes'));
    const anioParam = Number(params.get('anio'));

    return {
        tabla: ['caja', 'banco', 'easy'].includes(tablaParam) ? tablaParam : defaults.tabla,
        mes: Number.isInteger(mesParam) && mesParam >= 1 && mesParam <= 12 ? mesParam : defaults.mes,
        anio: Number.isInteger(anioParam) && anioParam > 1900 ? anioParam : defaults.anio,
    };
};

const initialState = getInitialState();

const tablaVisible = ref(initialState.tabla);
const mesActivo = ref(initialState.mes);
const anioActivo = ref(initialState.anio);
const selectedIds = ref([]);

const syncUrl = () => {
    if (typeof window === 'undefined') return;

    const url = new URL(window.location.href);
    url.searchParams.set('tabla', tablaVisible.value);
    url.searchParams.set('mes', String(mesActivo.value));
    url.searchParams.set('anio', String(anioActivo.value));
    window.history.replaceState({}, '', url.pathname + '?' + url.searchParams.toString());
};

onMounted(syncUrl);

const limpiarSeleccion = () => {
    selectedIds.value = [];
};

const tablaCaja = computed(() => {
    const base = props.proyecto.table_suffix
        || props.proyecto.nombre.toLowerCase().replace(/\s+/g, '_');

    return `am_caja_proyecto_${base}`;
});

const tablaBanco = computed(() => {
    const base = props.proyecto.table_suffix
        || props.proyecto.nombre.toLowerCase().replace(/\s+/g, '_');

    return `am_banco_proyecto_${base}`;
});
const numeroActa = (item) => {
    const match = String(item?.n_acta || '').match(/\d+/);
    return match ? parseInt(match[0], 10) : Number.POSITIVE_INFINITY;
};

const ordenarPorNumeroActa = (a, b) => {
    const numA = numeroActa(a);
    const numB = numeroActa(b);

    if (numA !== numB) {
        return numA - numB;
    }

    return String(a.fecha || '').localeCompare(String(b.fecha || ''));
};

// Computed para filtros por mes
const actasCajaFiltradas = computed(() => {
    return (props.caja || [])
        .filter(item => {
            const fecha = item.fecha;
            if (!fecha) return false;

            const mes = parseInt(fecha.substring(5, 7));
            const anio = parseInt(fecha.substring(0, 4));

            return mes === mesActivo.value && anio === anioActivo.value;
        })
        .sort(ordenarPorNumeroActa);
});

const actasBancoFiltradas = computed(() => {
    return (props.banco || [])
        .filter(item => {
            const fecha = item.fecha;
            if (!fecha) return false;

            const mes = parseInt(fecha.substring(5, 7));
            const anio = parseInt(fecha.substring(0, 4));

            return mes === mesActivo.value && anio === anioActivo.value;
        })
        .sort(ordenarPorNumeroActa);
});

const itemsEasyFiltrados = computed(() =>
    (props.easy || []).filter(item => {
        const fecha = item.fecha || item.created_at;
        if (!fecha) return false;
        const mes = parseInt(fecha.substring(5, 7));
        const anio = parseInt(fecha.substring(0, 4));
        return mes === mesActivo.value && anio === anioActivo.value;
    })
);

const aniosDisponibles = computed(() => {
    const anios = new Set();
    anios.add(new Date().getFullYear());
    anios.add(anioActivo.value);

    const agregarAnio = (fecha) => {
        if (!fecha) return;
        const anio = parseInt(String(fecha).substring(0, 4));
        if (Number.isInteger(anio) && anio > 1900) anios.add(anio);
    };

    [...(props.caja || []), ...(props.banco || []), ...(props.easy || [])]
        .forEach(item => agregarAnio(item.fecha || item.created_at));

    return Array.from(anios).sort((a, b) => a - b);
});

// Funciones de navegación
const prevMonth = () => {
    if (mesActivo.value === 1) { 
        mesActivo.value = 12; 
        anioActivo.value--; 
    } else { 
        mesActivo.value--; 
    }
    limpiarSeleccion();
    syncUrl();
};

const nextMonth = () => {
    if (mesActivo.value === 12) { 
        mesActivo.value = 1; 
        anioActivo.value++; 
    } else { 
        mesActivo.value++; 
    }
    limpiarSeleccion();
    syncUrl();
};

const setMesAnio = (mes, anio) => {
    const mesNum = Number(mes);
    const anioNum = Number(anio);

    if (Number.isInteger(mesNum) && mesNum >= 1 && mesNum <= 12) {
        mesActivo.value = mesNum;
    }
    if (Number.isInteger(anioNum) && anioNum > 1900) {
        anioActivo.value = anioNum;
    }

    limpiarSeleccion();
    syncUrl();
};

const setTabla = (tipo) => {
    tablaVisible.value = tipo;
    limpiarSeleccion();
    syncUrl();
};

const exportarExcel = () => {
    const url = `/proyectos/${props.proyecto.id}/exportar-contabilidad-multiples?mes=${mesActivo.value}&anio=${anioActivo.value}`;
    window.location.href = url;
};

const eliminarSeleccionados = async () => {
    if (selectedIds.value.length === 0) return;

    if (!['caja', 'banco'].includes(tablaVisible.value)) return;

    const cantidad = selectedIds.value.length;
    const tipo = tablaVisible.value;

    const confirm = await Swal.fire({
        title: 'Eliminar seleccionados',
        text: `¿Seguro que deseas eliminar ${cantidad} registro(s) de ${tipo === 'caja' ? 'Caja' : 'Banco'}?`,
        icon: 'warning',
        showCancelButton: true,
        confirmButtonText: 'Sí, eliminar',
        cancelButtonText: 'Cancelar'
    });

    if (!confirm.isConfirmed) return;

    try {
        const segmento = tipo === 'caja' ? 'amcaja' : 'ambanco';

        await axios.delete(`/proyectos/${props.proyecto.id}/${segmento}/bulk`, {
            data: { ids: selectedIds.value }
        });

        await Swal.fire(
            'Correcto',
            `Se eliminaron ${cantidad} registro(s) correctamente.`,
            'success'
        );

        limpiarSeleccion();
        router.reload();
    } catch (error) {
        console.error(error.response?.data);

        Swal.fire(
            'Error',
            error.response?.data?.message || 'No se pudieron eliminar los registros.',
            'error'
        );
    }
};

const recalcularCaja = async () => {

    const confirm = await Swal.fire({
        title: 'Recalcular saldos',
        text: 'Se recalcularán los movimientos de caja',
        icon: 'warning',
        showCancelButton: true,
        confirmButtonText: 'Sí, recalcular',
        cancelButtonText: 'Cancelar'
    });

    if (!confirm.isConfirmed) return;

    try {

        const nombreTabla = props.proyecto.table_suffix
            || props.proyecto.nombre.toLowerCase().replace(/\s+/g, '_');

        await axios.post(`/proyectos/${props.proyecto.id}/recalcular`, {
            tabla: `am_caja_proyecto_${nombreTabla}`
        });

        await Swal.fire(
            'Correcto',
            'Saldos recalculados correctamente',
            'success'
        );

        router.reload();

    } catch (error) {

        console.error(error.response?.data);

        Swal.fire(
            'Error',
            error.response?.data?.message || 'No se pudo recalcular',
            'error'
        );
    }
};

const recalcularBanco = async () => {

    const confirm = await Swal.fire({
        title: 'Recalcular saldos',
        text: 'Se recalcularán los movimientos de banco',
        icon: 'warning',
        showCancelButton: true,
        confirmButtonText: 'Sí, recalcular',
        cancelButtonText: 'Cancelar'
    });

    if (!confirm.isConfirmed) return;

    try {

        const nombreTabla = props.proyecto.table_suffix
            || props.proyecto.nombre.toLowerCase().replace(/\s+/g, '_');

        await axios.post(`/proyectos/${props.proyecto.id}/recalcular`, {
            tabla: `am_banco_proyecto_${nombreTabla}`
        });

        await Swal.fire(
            'Correcto',
            'Saldos de banco recalculados correctamente',
            'success'
        );

        router.reload();

    } catch (error) {

        console.error(error.response?.data);

        Swal.fire(
            'Error',
            'No se pudo recalcular banco',
            'error'
        );
    }
};

const saldoAperturaCaja = computed(() => {

    if (!props.caja || props.caja.length === 0) return 0;

    const mesAnterior = mesActivo.value === 1 ? 12 : mesActivo.value - 1;
    const anioAnterior = mesActivo.value === 1 
        ? anioActivo.value - 1 
        : anioActivo.value;

    const movimientosMesAnterior = props.caja
        .filter(item => {
            if (!item.fecha) return false;

            const mes = parseInt(item.fecha.substring(5,7));
            const anio = parseInt(item.fecha.substring(0,4));

            return mes === mesAnterior && anio === anioAnterior;
        })
        .sort((a,b) => a.fecha.localeCompare(b.fecha));

    if (movimientosMesAnterior.length === 0) return 0;

    const ultimo = movimientosMesAnterior[movimientosMesAnterior.length - 1];

    return parseFloat(ultimo.saldo) || 0;

});

const irAOrden = () => {
    router.visit('/orden')
}

</script>

<template>
    <div class="p-5 rounded-2xl shadow-md mt-6 border bg-white dark:bg-gray-800">
        <!-- Header con filtros -->
        <ContabilidadFilters
            :tablaVisible="tablaVisible"
            :mesActivo="mesActivo"
            :anioActivo="anioActivo"
            :aniosDisponibles="aniosDisponibles"
            :user="user"
            :selectedCount="selectedIds.length"
            @set-tabla="setTabla"
            @prev-month="prevMonth"
            @next-month="nextMonth"
            @set-mes-anio="setMesAnio"
            @agregar-am="() => emit('agregar-am')"
            @agregar-easy="() => emit('agregar-easy')"
            @exportar-excel="exportarExcel"
            @recalcular-caja="recalcularCaja"
            @recalcular-banco="recalcularBanco"
            @eliminar-seleccionados="eliminarSeleccionados"
            @ir-a-orden="irAOrden"
        />

        <!-- Tablas -->
        <div>
            <!-- Caja -->
            <CajaTable 
                v-if="tablaVisible === 'caja'"
                v-model:selectedIds="selectedIds"
                :proyecto="proyecto"
                :actas="actasCajaFiltradas"
                :mesActivo="mesActivo"
                :anioActivo="anioActivo"
                :saldoApertura="saldoAperturaCaja"
                :user="user"
                :tabla="tablaCaja"
            />

            <!-- Banco -->
            <BancoTable 
                v-if="tablaVisible === 'banco'"
                v-model:selectedIds="selectedIds"
                :proyecto="proyecto"
                :actas="actasBancoFiltradas"
                :mesActivo="mesActivo"
                :anioActivo="anioActivo"
                :user="user"
                :tabla="tablaBanco"
            />

            <!-- Easy -->
            <EasyTable 
                v-if="tablaVisible === 'easy'"
                :proyecto="proyecto"
                :items="itemsEasyFiltrados"
                :mesActivo="mesActivo"
                :anioActivo="anioActivo"
                :user="user"
            />
        </div>
    </div>
</template>