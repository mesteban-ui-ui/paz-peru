<script setup>
import AuthenticatedLayout from "@/Layouts/AuthenticatedLayout.vue";
import { Head, Link } from "@inertiajs/vue3";
import { computed, ref } from "vue";

const props = defineProps({
    fondos: {
        type: Array,
        required: true,
    },
    cuenta: {
        type: Object,
        default: null,
    },
});

const busqueda = ref("");

const formatoDinero = (valor) => {
    const n = Number(valor);
    return isNaN(n)
        ? "0.00"
        : n.toLocaleString("es-PE", {
              minimumFractionDigits: 2,
              maximumFractionDigits: 2,
          });
};

const formatoFecha = (fecha) => {
    if (!fecha) return "—";
    const d = new Date(fecha);
    if (isNaN(d.getTime())) return "—";
    return d.toLocaleDateString("es-PE", {
        day: "2-digit",
        month: "2-digit",
        year: "numeric",
    });
};

/**
 * Saldo igual que Subcuentas/Show.vue y SaldosService:
 * saldo_inicial + (deudor - acreedor) de cada movimiento, en orden id ASC.
 */
const saldoMatematico = (saldoInicial, movimientos) => {
    let saldo = Number(saldoInicial ?? 0);

    if (!Array.isArray(movimientos)) {
        return saldo;
    }

    const ordenados = [...movimientos].sort(
        (a, b) => Number(a.id ?? 0) - Number(b.id ?? 0)
    );

    for (const m of ordenados) {
        saldo += Number(m.deudor ?? 0);
        saldo -= Number(m.acreedor ?? 0);
    }

    return saldo;
};

const saldoFondo = (f) => {
    if (Array.isArray(f.movimientos)) {
        return saldoMatematico(f.saldo_inicial, f.movimientos);
    }
    return Number(f.saldo ?? f.saldo_inicial ?? 0);
};

const ultimoMovimiento = (f) => {
    if (!Array.isArray(f.movimientos) || f.movimientos.length === 0) {
        return null;
    }
    return [...f.movimientos].sort(
        (a, b) => new Date(b.fecha) - new Date(a.fecha)
    )[0];
};

const cantidadMovimientos = (f) =>
    Array.isArray(f.movimientos)
        ? f.movimientos.length
        : Number(f.movimientos_count ?? 0);

const fondosFiltrados = computed(() => {
    const q = busqueda.value.trim().toLowerCase();
    if (!q) return props.fondos;

    return props.fondos.filter(
        (f) =>
            (f.nombre || "").toLowerCase().includes(q) ||
            (f.descripcion || "").toLowerCase().includes(q) ||
            (f.cuenta?.nombre || "").toLowerCase().includes(q)
    );
});

/**
 * Lista plana a renderizar:
 * - con cuenta prop (una sola cuenta): solo fondos
 * - sin cuenta prop (listado global): filas de grupo por cuenta intercaladas
 */
const filasRender = computed(() => {
    if (props.cuenta) {
        return fondosFiltrados.value.map((f) => ({ tipo: "fondo", fondo: f }));
    }

    const filas = [];
    let cuentaActual = undefined;

    fondosFiltrados.value.forEach((f) => {
        const cuentaNombre = f.cuenta?.nombre ?? "Sin cuenta";
        if (cuentaNombre !== cuentaActual) {
            cuentaActual = cuentaNombre;
            filas.push({ tipo: "grupo", nombre: cuentaNombre });
        }
        filas.push({ tipo: "fondo", fondo: f });
    });

    return filas;
});

const totales = computed(() => {
    const lista = fondosFiltrados.value;
    const saldoTotal = lista.reduce((s, f) => s + saldoFondo(f), 0);
    const movimientos = lista.reduce((s, f) => s + cantidadMovimientos(f), 0);
    const enRojos = lista.filter((f) => saldoFondo(f) < 0).length;

    return {
        fondos: lista.length,
        saldoTotal,
        movimientos,
        enRojos,
    };
});

const saldoCuenta = computed(() => {
    if (!props.cuenta) return null;
    return Number(props.cuenta.saldo_actual ?? props.cuenta.saldo_inicial ?? 0);
});

const colorPalettes = [
    "bg-blue-100 text-blue-800 dark:bg-blue-900/30 dark:text-blue-300",
    "bg-green-100 text-green-800 dark:bg-green-900/30 dark:text-green-300",
    "bg-purple-100 text-purple-800 dark:bg-purple-900/30 dark:text-purple-300",
    "bg-amber-100 text-amber-800 dark:bg-amber-900/30 dark:text-amber-300",
    "bg-rose-100 text-rose-800 dark:bg-rose-900/30 dark:text-rose-300",
    "bg-red-100 text-red-800 dark:bg-red-900/30 dark:text-red-300",
];

const getBadgeColor = (name) => {
    if (!name) return colorPalettes[0];
    let hash = 0;
    for (let i = 0; i < name.length; i++) {
        hash = name.charCodeAt(i) + ((hash << 5) - hash);
    }
    return colorPalettes[Math.abs(hash) % colorPalettes.length];
};
</script>

<template>
    <AuthenticatedLayout>
        <Head :title="cuenta ? `Fondos - ${cuenta.nombre}` : 'Fondos'" />

        <div class="py-8 max-w-[1600px] mx-auto px-4 sm:px-6 lg:px-8">
            <!-- HEADER -->
            <div class="mb-8">
                <div
                    class="flex flex-col lg:flex-row lg:items-center lg:justify-between gap-4"
                >
                    <div>
                        <div
                            class="flex items-center gap-2 text-sm text-gray-500 dark:text-gray-400 mb-1"
                        >
                            <Link
                                :href="cuenta ? `/cuentas/${cuenta.id}` : '/cuentas'"
                                class="hover:text-indigo-600 dark:hover:text-indigo-400 transition"
                            >
                                {{ cuenta ? `Libro - ${cuenta.nombre}` : "Cuentas" }}
                            </Link>
                            <span>/</span>
                            <span class="text-gray-700 dark:text-gray-200">
                                Fondos
                            </span>
                        </div>

                        <h1
                            class="text-3xl font-bold text-gray-800 dark:text-gray-100"
                        >
                            {{ cuenta ? `Fondos de ${cuenta.nombre}` : "Todos los Fondos" }}
                        </h1>

                        <div class="flex flex-wrap items-center gap-4 mt-2">
                            <p
                                class="text-gray-600 dark:text-gray-400"
                                v-if="cuenta?.descripcion"
                            >
                                {{ cuenta.descripcion }}
                            </p>

                            <span
                                v-if="saldoCuenta !== null"
                                class="text-sm font-semibold px-3 py-1 rounded-full"
                                :class="
                                    saldoCuenta >= 0
                                        ? 'bg-green-100 text-green-800 dark:bg-green-900/30 dark:text-green-300'
                                        : 'bg-red-100 text-red-800 dark:bg-red-900/30 dark:text-red-300'
                                "
                            >
                                Saldo cuenta: S/ {{ formatoDinero(saldoCuenta) }}
                            </span>
                        </div>
                    </div>

                    <div class="flex flex-wrap gap-2">
                        <Link
                            v-if="cuenta"
                            :href="`/cuentas/${cuenta.id}`"
                            class="px-4 py-2 rounded-lg bg-gray-500 text-white hover:bg-gray-600 transition text-sm font-medium"
                        >
                            ← Volver al Libro
                        </Link>
                        <Link
                            v-else
                            href="/cuentas"
                            class="px-4 py-2 rounded-lg bg-gray-500 text-white hover:bg-gray-600 transition text-sm font-medium"
                        >
                            ← Volver a Cuentas
                        </Link>

                        <Link
                            href="/fondos/create"
                            class="px-4 py-2 rounded-lg bg-blue-600 text-white hover:bg-blue-700 transition text-sm font-medium"
                        >
                            ➕ Crear Fondo
                        </Link>
                    </div>
                </div>
            </div>

            <!-- KPIS -->
            <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4 mb-6">
                <div
                    class="bg-white dark:bg-gray-800 rounded-xl shadow p-5 border dark:border-gray-700"
                >
                    <p class="text-sm text-gray-600 dark:text-gray-400">
                        Fondos
                    </p>
                    <p class="text-2xl font-bold text-gray-800 dark:text-gray-100">
                        {{ totales.fondos }}
                    </p>
                    <p class="text-xs text-gray-500 mt-1">
                        de {{ props.fondos.length }} totales
                    </p>
                </div>

                <div
                    class="bg-white dark:bg-gray-800 rounded-xl shadow p-5 border dark:border-gray-700"
                    :class="
                        totales.saldoTotal >= 0
                            ? 'border-l-4 border-l-green-500'
                            : 'border-l-4 border-l-red-500'
                    "
                >
                    <p class="text-sm text-gray-600 dark:text-gray-400">
                        Saldo total de fondos
                    </p>
                    <p
                        class="text-2xl font-bold"
                        :class="
                            totales.saldoTotal >= 0
                                ? 'text-green-600 dark:text-green-400'
                                : 'text-red-600 dark:text-red-400'
                        "
                    >
                        S/ {{ formatoDinero(totales.saldoTotal) }}
                    </p>
                    <p class="text-xs text-gray-500 mt-1">
                        suma de todos los fondos
                    </p>
                </div>

                <div
                    class="bg-white dark:bg-gray-800 rounded-xl shadow p-5 border dark:border-gray-700"
                >
                    <p class="text-sm text-gray-600 dark:text-gray-400">
                        Movimientos registrados
                    </p>
                    <p class="text-2xl font-bold text-gray-800 dark:text-gray-100">
                        {{ totales.movimientos }}
                    </p>
                    <p class="text-xs text-gray-500 mt-1">
                        en los fondos mostrados
                    </p>
                </div>

                <div
                    class="bg-white dark:bg-gray-800 rounded-xl shadow p-5 border dark:border-gray-700"
                    :class="
                        totales.enRojos > 0
                            ? 'border-l-4 border-l-red-500'
                            : 'border-l-4 border-l-green-500'
                    "
                >
                    <p class="text-sm text-gray-600 dark:text-gray-400">
                        Fondos en rojo
                    </p>
                    <p
                        class="text-2xl font-bold"
                        :class="
                            totales.enRojos > 0
                                ? 'text-red-600 dark:text-red-400'
                                : 'text-green-600 dark:text-green-400'
                        "
                    >
                        {{ totales.enRojos }}
                    </p>
                    <p class="text-xs text-gray-500 mt-1">
                        con saldo negativo
                    </p>
                </div>
            </div>

            <!-- BÚSQUEDA -->
            <div class="bg-white dark:bg-gray-800 rounded-xl shadow p-4 mb-6 border dark:border-gray-700">
                <div class="relative max-w-md">
                    <input
                        v-model="busqueda"
                        type="text"
                        placeholder="Buscar fondo, descripción o cuenta..."
                        class="w-full border-gray-300 dark:border-gray-600 dark:bg-gray-700 dark:text-white rounded-md shadow-sm text-sm p-2 pl-10"
                    />
                    <div
                        class="absolute left-3 top-1/2 -translate-y-1/2 text-gray-400"
                    >
                        🔍
                    </div>
                </div>
            </div>

            <!-- TABLA -->
            <div
                class="overflow-x-auto shadow-xl ring-1 ring-gray-200 dark:ring-gray-700 rounded-xl bg-white dark:bg-gray-900"
            >
                <table
                    class="min-w-full text-sm text-left border dark:border-gray-700 bg-white dark:bg-gray-800"
                >
                    <thead
                        class="sticky top-0 z-10 bg-gray-200 dark:bg-gray-700 text-gray-700 dark:text-gray-100"
                    >
                        <tr>
                            <th class="p-3">Fondo</th>
                            <th class="p-3 text-right">Saldo Inicial</th>
                            <th class="p-3 text-center">Movimientos</th>
                            <th class="p-3">Última actividad</th>
                            <th class="p-3 text-right">Saldo Actual</th>
                            <th class="p-3 text-right">Acciones</th>
                        </tr>
                    </thead>

                    <tbody>
                        <template v-for="(fila, i) in filasRender" :key="fila.tipo === 'grupo' ? `g-${i}` : fila.fondo.id">
                            <!-- GRUPO (solo listado global) -->
                            <tr v-if="fila.tipo === 'grupo'" class="bg-gray-100 dark:bg-gray-900">
                                <td
                                    colspan="6"
                                    class="px-3 py-2 font-bold text-gray-800 dark:text-gray-100"
                                >
                                    {{ fila.nombre }}
                                </td>
                            </tr>

                            <!-- FONDO -->
                            <tr
                                v-else
                                class="border-t dark:border-gray-700 hover:bg-gray-50 dark:hover:bg-gray-700/50 transition"
                            >
                                <td class="px-3 py-3" :class="{ 'pl-6': !cuenta }">
                                    <span
                                        class="inline-flex items-center px-2.5 py-1 rounded-full text-xs font-semibold"
                                        :class="getBadgeColor(fila.fondo.nombre)"
                                    >
                                        {{ fila.fondo.nombre }}
                                    </span>
                                    <p
                                        v-if="fila.fondo.descripcion"
                                        class="text-xs text-gray-500 dark:text-gray-400 mt-1"
                                    >
                                        {{ fila.fondo.descripcion }}
                                    </p>
                                </td>

                                <td class="px-3 py-3 text-right text-gray-600 dark:text-gray-300 whitespace-nowrap">
                                    S/ {{ formatoDinero(fila.fondo.saldo_inicial) }}
                                </td>

                                <td class="px-3 py-3 text-center">
                                    <span
                                        class="px-2 py-0.5 rounded-full text-xs font-semibold bg-indigo-100 text-indigo-700 dark:bg-indigo-900/40 dark:text-indigo-300"
                                    >
                                        {{ cantidadMovimientos(fila.fondo) }}
                                    </span>
                                </td>

                                <td class="px-3 py-3 text-gray-500 dark:text-gray-400 whitespace-nowrap">
                                    {{ formatoFecha(ultimoMovimiento(fila.fondo)?.fecha) }}
                                </td>

                                <td class="px-3 py-3 text-right font-bold whitespace-nowrap">
                                    <span
                                        :class="
                                            saldoFondo(fila.fondo) >= 0
                                                ? 'text-green-700 dark:text-green-300'
                                                : 'text-red-700 dark:text-red-300'
                                        "
                                    >
                                        S/ {{ formatoDinero(saldoFondo(fila.fondo)) }}
                                    </span>
                                </td>

                                <td class="px-3 py-3 text-right whitespace-nowrap space-x-2">
                                    <Link
                                        :href="`/fondos/${fila.fondo.id}/detalle`"
                                        class="px-3 py-1.5 rounded-lg bg-green-600 text-white text-xs font-medium hover:bg-green-700 transition"
                                    >
                                        Detalle
                                    </Link>
                                    <Link
                                        :href="`/fondos/${fila.fondo.id}/edit`"
                                        class="px-3 py-1.5 rounded-lg bg-blue-600 text-white text-xs font-medium hover:bg-blue-700 transition"
                                    >
                                        Editar
                                    </Link>
                                </td>
                            </tr>
                        </template>

                        <!-- FILA DE TOTALES -->
                        <tr
                            v-if="fondosFiltrados.length > 0"
                            class="bg-gray-100 dark:bg-gray-900 font-bold border-t dark:border-gray-700"
                        >
                            <td class="px-3 py-3 text-gray-800 dark:text-gray-100">
                                Total ({{ totales.fondos }} fondos)
                            </td>
                            <td class="px-3 py-3 text-right text-gray-600 dark:text-gray-300"></td>
                            <td class="px-3 py-3 text-center">
                                <span
                                    class="px-2 py-0.5 rounded-full text-xs font-semibold bg-indigo-100 text-indigo-700 dark:bg-indigo-900/40 dark:text-indigo-300"
                                >
                                    {{ totales.movimientos }}
                                </span>
                            </td>
                            <td class="px-3 py-3"></td>
                            <td class="px-3 py-3 text-right whitespace-nowrap">
                                <span
                                    :class="
                                        totales.saldoTotal >= 0
                                            ? 'text-green-700 dark:text-green-300'
                                            : 'text-red-700 dark:text-red-300'
                                    "
                                >
                                    S/ {{ formatoDinero(totales.saldoTotal) }}
                                </span>
                            </td>
                            <td class="px-3 py-3"></td>
                        </tr>

                        <!-- ESTADO VACÍO -->
                        <tr v-if="fondosFiltrados.length === 0">
                            <td
                                colspan="6"
                                class="p-8 text-center text-gray-500 dark:text-gray-400"
                            >
                                <div class="text-4xl mb-3">🪙</div>
                                <p class="text-lg mb-2">
                                    {{ busqueda ? "No hay fondos que coincidan" : "No hay fondos registrados" }}
                                </p>
                                <p v-if="busqueda" class="text-sm">
                                    Prueba con otro término de búsqueda
                                </p>
                                <Link
                                    v-else
                                    href="/fondos/create"
                                    class="inline-block mt-2 px-4 py-2 rounded-lg bg-blue-600 text-white text-sm font-medium hover:bg-blue-700 transition"
                                >
                                    ➕ Crear el primer fondo
                                </Link>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>
    </AuthenticatedLayout>
</template>
