<script setup>
import AuthenticatedLayout from "@/Layouts/AuthenticatedLayout.vue";
import { Head, Link } from "@inertiajs/vue3";
import { computed, ref } from "vue";

const props = defineProps({
    subcuenta: Object,
    movimientos: Array,
});

const mesSeleccionado = ref("");
const ordenInvertido = ref(false);
const busqueda = ref("");

const formatoDinero = (n) =>
    Number(n).toLocaleString("es-PE", {
        minimumFractionDigits: 2,
        maximumFractionDigits: 2,
    });

const formatoFecha = (f) => {
    if (!f) return "—";
    const d = new Date(f);
    if (isNaN(d.getTime())) return "—";
    return d.toISOString().split("T")[0];
};

const invertirArray = (arr) => [...arr].reverse();

const movimientosOrdenBase = computed(() => {
    return [...props.movimientos].sort((a, b) => {
        const na = Number(a.numero ?? 0);
        const nb = Number(b.numero ?? 0);
        return na - nb;
    });
});

const aCentavos = (v) => Math.round(Number(v ?? 0) * 100);

const movimientosCalculados = computed(() => {
    let lista = [];
    let saldoCentavos = aCentavos(props.subcuenta.saldo_inicial);

    lista.push({
        id: "saldo-inicial",
        numero_fondo: 0,
        numero_principal: "-",
        fecha: formatoFecha(props.subcuenta.created_at),
        descripcion: "Saldo Inicial",
        deudor: 0,
        acreedor: 0,
        saldo: saldoCentavos / 100,
    });

    movimientosOrdenBase.value.forEach((m, i) => {
        saldoCentavos += aCentavos(m.deudor) - aCentavos(m.acreedor);

        lista.push({
            ...m,
            numero_fondo: i + 1,
            numero_principal: m.numero,
            fecha: formatoFecha(m.fecha_operacion),
            saldo: saldoCentavos / 100,
        });
    });

    return lista;
});

const movimientosFiltrados = computed(() => {
    let lista = movimientosCalculados.value;

    if (mesSeleccionado.value) {
        lista = lista.filter((m) => m.fecha?.startsWith(mesSeleccionado.value));
    }

    const q = busqueda.value.trim().toLowerCase();
    if (q) {
        lista = lista.filter(
            (m) =>
                (m.descripcion || "").toLowerCase().includes(q) ||
                (m.comentario || "").toLowerCase().includes(q) ||
                String(m.numero_principal ?? "").includes(q) ||
                String(m.numero_fondo ?? "").includes(q)
        );
    }

    return lista;
});

const movimientosOrdenados = computed(() => {
    return ordenInvertido.value
        ? invertirArray(movimientosFiltrados.value)
        : movimientosFiltrados.value;
});

const saldoActual = computed(() => {
    // 👉 El backend (SaldosService) es la fuente de verdad: mismo cálculo que
    //    la columna "Saldo Actual" del listado de fondos.
    if (props.subcuenta?.saldo_actual !== null && props.subcuenta?.saldo_actual !== undefined) {
        return Number(props.subcuenta.saldo_actual);
    }

    const lista = movimientosCalculados.value;
    return lista.length ? lista[lista.length - 1].saldo : 0;
});

const variacionSaldo = computed(() => {
    const inicial = Number(props.subcuenta.saldo_inicial ?? 0);
    const actual = saldoActual.value;
    const monto = actual - inicial;
    const porcentaje = inicial !== 0 ? (monto / Math.abs(inicial)) * 100 : null;
    return { monto, porcentaje };
});

const totalDeudor = computed(() => {
    return movimientosFiltrados.value.reduce(
        (sum, m) => sum + Number(m.deudor || 0),
        0
    );
});

const totalAcreedor = computed(() => {
    return movimientosFiltrados.value.reduce(
        (sum, m) => sum + Number(m.acreedor || 0),
        0
    );
});

const diferenciaTotales = computed(() => {
    return totalDeudor.value - totalAcreedor.value;
});

const cantidadMovimientos = computed(() => props.movimientos?.length ?? 0);

const hayFiltroActivo = computed(
    () => Boolean(mesSeleccionado.value) || Boolean(busqueda.value.trim())
);

const limpiarFiltros = () => {
    mesSeleccionado.value = "";
    busqueda.value = "";
};

const mesesDisponibles = computed(() => {
    const set = new Set();
    movimientosCalculados.value.forEach((m) => {
        if (m.fecha && m.id !== "saldo-inicial") {
            set.add(m.fecha.slice(0, 7));
        }
    });
    return [...set].sort().reverse();
});

const etiquetaMes = (ym) => {
    const [y, m] = ym.split("-");
    const nombres = [
        "Ene", "Feb", "Mar", "Abr", "May", "Jun",
        "Jul", "Ago", "Set", "Oct", "Nov", "Dic",
    ];
    return `${nombres[Number(m) - 1]} ${y}`;
};

const rangoFechas = computed(() => {
    const fechas = movimientosCalculados.value
        .filter((m) => m.id !== "saldo-inicial" && m.fecha)
        .map((m) => m.fecha)
        .sort();
    if (!fechas.length) return null;
    return { desde: fechas[0], hasta: fechas[fechas.length - 1] };
});

const UMBRAL_LIMITE = 0.15;

const dictamen = computed(() => {
    const inicial = Number(props.subcuenta.saldo_inicial ?? 0);
    const actual = saldoActual.value;
    const meses = Math.max(mesesDisponibles.value.length, 1);

    const egresoNeto = Math.max(totalAcreedor.value - totalDeudor.value, 0);
    const consumoMensual = egresoNeto / meses;
    const mesesRestantes =
        consumoMensual > 0 ? Math.floor(actual / consumoMensual) : null;

    const colchon =
        inicial > 0 ? actual / inicial : actual === 0 ? 0 : null;
    const colchonPct = colchon !== null ? Math.round(colchon * 100) : null;
    const consumidoPct =
        inicial > 0 ? Math.round(((inicial - actual) / inicial) * 100) : null;

    const base = {
        inicial,
        actual,
        consumoMensual,
        mesesRestantes,
        colchonPct,
        consumidoPct,
    };

    if (actual < 0) {
        return {
            ...base,
            nivel: "critico",
            titulo: "Situación crítica: fondo en negativo",
            etiqueta: "Negativo",
            punto: "bg-red-600 animate-pulse",
            badge:
                "bg-red-100 text-red-800 dark:bg-red-900/40 dark:text-red-300",
            acento: "border-red-500",
            colorValor: "text-red-600 dark:text-red-400",
            analisis: `El fondo está al descubierto por S/ ${formatoDinero(
                Math.abs(actual)
            )}. Con un gasto neto promedio de S/ ${formatoDinero(
                consumoMensual
            )} por mes, la situación se deteriora mes a mes. Es necesario ingresar fondos o revisar los últimos movimientos con prioridad.`,
        };
    }

    if (inicial > 0 && colchon <= UMBRAL_LIMITE) {
        return {
            ...base,
            nivel: "limite",
            titulo: "Al límite: queda poco colchón",
            etiqueta: "Al límite",
            punto: "bg-orange-500 animate-pulse",
            badge:
                "bg-orange-100 text-orange-800 dark:bg-orange-900/40 dark:text-orange-300",
            acento: "border-orange-500",
            colorValor: "text-orange-600 dark:text-orange-400",
            analisis: `Solo permanece el ${colchonPct}% del saldo inicial (S/ ${formatoDinero(
                actual
            )} de S/ ${formatoDinero(inicial)}). Se ha consumido el ${consumidoPct}% del colchón. Con un gasto neto de S/ ${formatoDinero(
                consumoMensual
            )} al mes, el margen es escaso: cualquier imprevisto podría dejarlo en negativo.`,
        };
    }

    if (actual < inicial) {
        return {
            ...base,
            nivel: "bajo",
            titulo: "Bajo respecto al inicio",
            etiqueta: "Bajo",
            punto: "bg-amber-500",
            badge:
                "bg-amber-100 text-amber-800 dark:bg-amber-900/40 dark:text-amber-300",
            acento: "border-amber-500",
            colorValor: "text-amber-600 dark:text-amber-400",
            analisis: `El saldo bajó S/ ${formatoDinero(
                inicial - actual
            )} respecto a la apertura, equivalente al ${consumidoPct}% del saldo inicial. Aún queda el ${colchonPct}% de colchón${
                mesesRestantes !== null && mesesRestantes <= 6
                    ? `, suficiente para unos ${mesesRestantes} meses al ritmo de gasto actual`
                    : ", un margen razonable al ritmo de gasto actual"
            }. Conviene vigilar los próximos movimientos.`,
        };
    }

    return {
        ...base,
        nivel: "orden",
        titulo: "Todo en orden",
        etiqueta: "En orden",
        punto: "bg-emerald-500",
        badge:
            "bg-emerald-100 text-emerald-800 dark:bg-emerald-900/40 dark:text-emerald-300",
        acento: "border-emerald-500",
        colorValor: "text-emerald-600 dark:text-emerald-400",
        analisis: `El fondo creció S/ ${formatoDinero(
            actual - inicial
        )} desde la apertura y acumula S/ ${formatoDinero(
            actual
        )}. Los ingresos superan a los egresos; el comportamiento financiero es sano y sostenible.`,
    };
});

const colorLinea = computed(() => {
    const mapa = {
        orden: "#10b981",
        bajo: "#f59e0b",
        limite: "#f97316",
        critico: "#dc2626",
    };
    return mapa[dictamen.value.nivel] ?? "#6366f1";
});

const grafico = computed(() => {
    const lista = movimientosCalculados.value;
    if (lista.length < 2) return null;

    const valores = lista.map((m) => Number(m.saldo ?? 0));
    let min = Math.min(...valores);
    let max = Math.max(...valores);
    if (max === min) {
        max += 1;
        min -= 1;
    }

    const W = 600;
    const H = 180;
    const PAD_X = 2;
    const PAD_TOP = 14;
    const PAD_BOTTOM = 10;

    const x = (i) =>
        PAD_X + (i * (W - PAD_X * 2)) / Math.max(lista.length - 1, 1);
    const y = (v) =>
        PAD_TOP + ((max - v) * (H - PAD_TOP - PAD_BOTTOM)) / (max - min);

    const puntos = valores.map((v, i) => `${x(i)},${y(v)}`).join(" ");
    const area =
        `M ${x(0)} ${y(valores[0])} ` +
        valores.map((v, i) => `L ${x(i)} ${y(v)}`).join(" ") +
        ` L ${x(valores.length - 1)} ${H - PAD_BOTTOM} L ${x(0)} ${H - PAD_BOTTOM} Z`;

    const gridY = [0, 0.5, 1].map(
        (t) => PAD_TOP + t * (H - PAD_TOP - PAD_BOTTOM)
    );

    return {
        puntos,
        area,
        gridY,
        cero: min < 0 && max > 0 ? y(0) : null,
        ultimo: {
            x: x(lista.length - 1),
            y: y(valores[valores.length - 1]),
            valor: valores[valores.length - 1],
        },
        etiquetaMax: formatoDinero(max),
        etiquetaMin: formatoDinero(min),
        fechaInicio: lista[0]?.fecha ?? "",
        fechaFin: lista[lista.length - 1]?.fecha ?? "",
    };
});
</script>

<template>
    <AuthenticatedLayout>
        <Head :title="`Fondo - ${subcuenta.nombre}`" />

        <div class="py-8 max-w-[1400px] mx-auto px-4 sm:px-6 lg:px-8">
            <!-- HEADER -->
            <div class="mb-8">
                <div class="flex flex-col lg:flex-row lg:items-center lg:justify-between gap-4">
                    <div>
                        <div class="flex items-center gap-2 text-sm text-gray-500 dark:text-gray-400 mb-1">
                            <Link
                                v-if="subcuenta.cuenta"
                                :href="`/cuentas/${subcuenta.cuenta.id}/fondos`"
                                class="hover:text-indigo-600 dark:hover:text-indigo-400 transition"
                            >
                                Fondos - {{ subcuenta.cuenta.nombre }}
                            </Link>
                            <Link
                                v-else
                                href="/fondos"
                                class="hover:text-indigo-600 dark:hover:text-indigo-400 transition"
                            >
                                Fondos
                            </Link>
                            <span>/</span>
                            <span class="text-gray-700 dark:text-gray-200">
                                {{ subcuenta.nombre }}
                            </span>
                        </div>

                        <h1 class="text-3xl font-bold text-gray-800 dark:text-gray-100">
                            {{ subcuenta.nombre }}
                        </h1>

                        <div class="flex flex-wrap items-center gap-3 mt-2">
                            <p
                                v-if="subcuenta.descripcion"
                                class="text-gray-600 dark:text-gray-400 text-sm"
                            >
                                {{ subcuenta.descripcion }}
                            </p>
                            <span
                                v-if="rangoFechas"
                                class="text-xs font-semibold px-3 py-1 rounded-full bg-indigo-100 text-indigo-800 dark:bg-indigo-900/30 dark:text-indigo-300"
                            >
                                {{ rangoFechas.desde }} → {{ rangoFechas.hasta }}
                            </span>
                            <span class="text-xs font-semibold px-3 py-1 rounded-full bg-gray-100 text-gray-700 dark:bg-gray-700/40 dark:text-gray-300">
                                {{ cantidadMovimientos }} movimiento{{ cantidadMovimientos === 1 ? "" : "s" }}
                            </span>
                        </div>
                    </div>

                    <div class="flex flex-wrap gap-2">
                        <Link
                            v-if="subcuenta.cuenta"
                            :href="`/cuentas/${subcuenta.cuenta.id}/fondos`"
                            class="px-4 py-2 rounded-lg bg-gray-500 text-white hover:bg-gray-600 transition text-sm font-medium"
                        >
                            ← Volver
                        </Link>
                        <Link
                            v-else
                            href="/fondos"
                            class="px-4 py-2 rounded-lg bg-gray-500 text-white hover:bg-gray-600 transition text-sm font-medium"
                        >
                            ← Volver
                        </Link>
                        <Link
                            :href="`/fondos/${subcuenta.id}/edit`"
                            class="px-4 py-2 rounded-lg bg-blue-600 text-white hover:bg-blue-700 transition text-sm font-medium"
                        >
                            ✏️ Editar Fondo
                        </Link>
                    </div>
                </div>
            </div>

            <!-- GRÁFICO SVG MINIMALISTA -->
            <div class="bg-white dark:bg-gray-800 rounded-xl shadow-sm border dark:border-gray-700 mb-6">
                <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3 px-6 pt-5 pb-1">
                    <div>
                        <h3 class="text-sm font-medium text-gray-500 dark:text-gray-400">
                            Evolución del saldo
                        </h3>
                        <div class="flex items-baseline gap-3 mt-1">
                            <span
                                class="text-2xl font-bold tracking-tight"
                                :class="dictamen.colorValor"
                            >
                                S/ {{ formatoDinero(saldoActual) }}
                            </span>
                            <span
                                class="inline-flex items-center gap-1.5 text-xs font-semibold px-2 py-0.5 rounded-full"
                                :class="dictamen.badge"
                            >
                                <span class="w-1.5 h-1.5 rounded-full" :class="dictamen.punto"></span>
                                {{ dictamen.etiqueta }}
                            </span>
                        </div>
                    </div>

                    <div class="flex gap-6 text-xs text-gray-500 dark:text-gray-400">
                        <div>
                            <p>Entró</p>
                            <p class="text-sm font-semibold text-emerald-600 dark:text-emerald-400 mt-0.5">
                                S/ {{ formatoDinero(totalDeudor) }}
                            </p>
                        </div>
                        <div>
                            <p>Salió</p>
                            <p class="text-sm font-semibold text-red-600 dark:text-red-400 mt-0.5">
                                S/ {{ formatoDinero(totalAcreedor) }}
                            </p>
                        </div>
                        <div>
                            <p>Desde el inicio</p>
                            <p
                                class="text-sm font-semibold mt-0.5"
                                :class="variacionSaldo.monto >= 0 ? 'text-emerald-600 dark:text-emerald-400' : 'text-red-600 dark:text-red-400'"
                            >
                                {{ variacionSaldo.monto > 0 ? "+" : variacionSaldo.monto < 0 ? "−" : "" }}
                                S/ {{ formatoDinero(Math.abs(variacionSaldo.monto)) }}
                            </p>
                        </div>
                    </div>
                </div>

                <div class="px-4 pb-2">
                    <svg
                        v-if="grafico"
                        viewBox="0 0 600 180"
                        class="w-full h-44"
                        preserveAspectRatio="none"
                        role="img"
                        aria-label="Gráfico de evolución del saldo"
                    >
                        <defs>
                            <linearGradient id="gradSaldo" x1="0" y1="0" x2="0" y2="1">
                                <stop offset="0%" :stop-color="colorLinea" stop-opacity="0.25" />
                                <stop offset="100%" :stop-color="colorLinea" stop-opacity="0" />
                            </linearGradient>
                        </defs>

                        <line
                            v-for="(gy, i) in grafico.gridY"
                            :key="i"
                            x1="0" x2="600"
                            :y1="gy" :y2="gy"
                            class="stroke-gray-200 dark:stroke-gray-700"
                            stroke-width="1"
                        />

                        <line
                            v-if="grafico.cero !== null"
                            x1="0" x2="600"
                            :y1="grafico.cero" :y2="grafico.cero"
                            class="stroke-gray-400 dark:stroke-gray-500"
                            stroke-width="1"
                            stroke-dasharray="3 3"
                        />

                        <path :d="grafico.area" fill="url(#gradSaldo)" />
                        <polyline
                            :points="grafico.puntos"
                            fill="none"
                            :stroke="colorLinea"
                            stroke-width="2"
                            stroke-linejoin="round"
                            stroke-linecap="round"
                        />
                        <circle
                            :cx="grafico.ultimo.x"
                            :cy="grafico.ultimo.y"
                            r="3.5"
                            :fill="colorLinea"
                            stroke="#ffffff"
                            stroke-width="1.5"
                        />
                    </svg>

                    <div
                        v-if="grafico"
                        class="flex justify-between text-[11px] text-gray-400 dark:text-gray-500 px-2"
                    >
                        <span>{{ grafico.fechaInicio }}</span>
                        <span>
                            mín. S/ {{ grafico.etiquetaMin }} · máx. S/ {{ grafico.etiquetaMax }}
                        </span>
                        <span>{{ grafico.fechaFin }}</span>
                    </div>

                    <p
                        v-else
                        class="text-sm text-gray-400 dark:text-gray-500 text-center py-10"
                    >
                        Aún no hay movimientos suficientes para mostrar la evolución
                    </p>
                </div>

                <!-- DICTAMEN -->
                <div
                    class="px-6 py-4 bg-gray-50 dark:bg-gray-900/30 border-t dark:border-gray-700 rounded-b-xl"
                    :class="dictamen.acento"
                    style="border-left-width: 3px"
                >
                    <div class="flex flex-col lg:flex-row lg:items-start gap-4">
                        <div class="flex-1 min-w-0">
                            <div class="flex items-center gap-2 mb-1">
                                <span
                                    class="w-2 h-2 rounded-full shrink-0"
                                    :class="dictamen.punto"
                                ></span>
                                <p class="text-sm font-semibold text-gray-800 dark:text-gray-100">
                                    {{ dictamen.titulo }}
                                </p>
                            </div>
                            <p class="text-sm text-gray-600 dark:text-gray-300 leading-relaxed">
                                {{ dictamen.analisis }}
                            </p>
                        </div>

                        <div
                            class="grid grid-cols-3 gap-4 lg:w-80 shrink-0 lg:border-l lg:pl-4 dark:lg:border-gray-700 border-gray-200"
                        >
                            <div>
                                <p class="text-[11px] text-gray-500 dark:text-gray-400">
                                    Colchón restante
                                </p>
                                <p
                                    class="text-sm font-bold mt-0.5"
                                    :class="dictamen.colorValor"
                                >
                                    {{ dictamen.colchonPct !== null ? dictamen.colchonPct + "%" : "—" }}
                                </p>
                            </div>
                            <div>
                                <p class="text-[11px] text-gray-500 dark:text-gray-400">
                                    Gasto neto/mes
                                </p>
                                <p class="text-sm font-bold text-gray-800 dark:text-gray-100 mt-0.5">
                                    S/ {{ formatoDinero(dictamen.consumoMensual) }}
                                </p>
                            </div>
                            <div>
                                <p class="text-[11px] text-gray-500 dark:text-gray-400">
                                    Alcanza para
                                </p>
                                <p class="text-sm font-bold text-gray-800 dark:text-gray-100 mt-0.5">
                                    <template v-if="dictamen.mesesRestantes === null">
                                        sin consumo
                                    </template>
                                    <template v-else-if="dictamen.mesesRestantes <= 0">
                                        < 1 mes
                                    </template>
                                    <template v-else>
                                        {{ dictamen.mesesRestantes }} mes{{ dictamen.mesesRestantes === 1 ? "" : "es" }}
                                    </template>
                                </p>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- CONTROLES -->
            <div class="bg-white dark:bg-gray-800 rounded-xl shadow border dark:border-gray-700 p-4 mb-4">
                <div class="flex flex-col md:flex-row md:items-center justify-between gap-4">
                    <div class="flex flex-wrap items-center gap-3">
                        <div class="relative">
                            <input
                                v-model="busqueda"
                                type="text"
                                placeholder="Buscar descripción, comentario, nº..."
                                class="w-64 border-gray-300 dark:border-gray-600 dark:bg-gray-700 dark:text-white rounded-md shadow-sm text-sm p-2 pl-9"
                            />
                            <div class="absolute left-3 top-1/2 -translate-y-1/2 text-gray-400">
                                🔍
                            </div>
                        </div>

                        <select
                            v-model="mesSeleccionado"
                            class="px-3 py-2 text-sm border rounded-md dark:bg-gray-700 dark:border-gray-600 dark:text-gray-200"
                        >
                            <option value="">Todos los meses</option>
                            <option v-for="m in mesesDisponibles" :key="m" :value="m">
                                {{ etiquetaMes(m) }}
                            </option>
                        </select>

                        <button
                            v-if="hayFiltroActivo"
                            @click="limpiarFiltros"
                            class="px-3 py-2 text-sm bg-gray-500 text-white rounded-md hover:bg-gray-600 transition"
                        >
                            Limpiar filtros
                        </button>

                        <span
                            v-if="hayFiltroActivo"
                            class="text-xs text-gray-500 dark:text-gray-400"
                        >
                            {{ movimientosFiltrados.length }} de {{ movimientosCalculados.length }} filas
                        </span>
                    </div>

                    <button
                        @click="ordenInvertido = !ordenInvertido"
                        class="px-4 py-2 text-sm bg-purple-600 text-white rounded-md hover:bg-purple-700 transition"
                    >
                        {{ ordenInvertido ? "↑ Orden normal" : "↓ Invertir orden" }}
                    </button>
                </div>

                <!-- Chips de meses -->
                <div
                    v-if="mesesDisponibles.length > 1"
                    class="flex flex-wrap gap-2 mt-3 pt-3 border-t dark:border-gray-700"
                >
                    <button
                        @click="mesSeleccionado = ''"
                        class="px-3 py-1 rounded-full text-xs font-semibold transition"
                        :class="
                            !mesSeleccionado
                                ? 'bg-purple-600 text-white'
                                : 'bg-gray-100 text-gray-600 dark:bg-gray-700 dark:text-gray-300 hover:bg-gray-200 dark:hover:bg-gray-600'
                        "
                    >
                        Todos
                    </button>
                    <button
                        v-for="m in mesesDisponibles"
                        :key="m"
                        @click="mesSeleccionado = mesSeleccionado === m ? '' : m"
                        class="px-3 py-1 rounded-full text-xs font-semibold transition"
                        :class="
                            mesSeleccionado === m
                                ? 'bg-purple-600 text-white'
                                : 'bg-gray-100 text-gray-600 dark:bg-gray-700 dark:text-gray-300 hover:bg-gray-200 dark:hover:bg-gray-600'
                        "
                    >
                        {{ etiquetaMes(m) }}
                    </button>
                </div>
            </div>

            <!-- TABLA -->
            <div
                class="overflow-x-auto shadow-xl ring-1 ring-gray-200 dark:ring-gray-700 rounded-xl mb-6"
            >
                <table class="w-full border border-gray-300 dark:border-gray-700 text-sm">
                    <thead
                        class="sticky top-0 z-10 bg-purple-600 text-white text-left"
                    >
                        <tr>
                            <th class="p-3">N° Cuenta</th>
                            <th class="p-3">N° Fondo</th>
                            <th class="p-3">Fecha</th>
                            <th class="p-3">Descripción</th>
                            <th class="p-3 text-right">Deudor</th>
                            <th class="p-3 text-right">Acreedor</th>
                            <th class="p-3 text-right">Saldo</th>
                        </tr>
                    </thead>

                    <tbody>
                        <tr
                            v-for="(m, idx) in movimientosOrdenados"
                            :key="m.id"
                            class="border dark:border-gray-700 bg-white dark:bg-gray-800 hover:bg-gray-50 dark:hover:bg-gray-700/50 transition"
                            :class="{
                                'bg-purple-50 dark:bg-purple-900/10': m.numero_fondo === 0,
                                'odd:bg-gray-50/50 dark:odd:bg-gray-900/30': m.numero_fondo !== 0,
                            }"
                        >
                            <td class="p-3 text-center text-gray-600 dark:text-gray-400">
                                {{ m.numero_principal }}
                            </td>

                            <td class="p-3 text-center font-semibold">
                                <span
                                    v-if="m.numero_fondo === 0"
                                    class="px-2 py-0.5 rounded-full text-xs font-bold bg-purple-100 text-purple-800 dark:bg-purple-900/40 dark:text-purple-300"
                                >
                                    INICIAL
                                </span>
                                <span v-else>{{ m.numero_fondo }}</span>
                            </td>

                            <td class="p-3 text-center whitespace-nowrap">{{ m.fecha }}</td>

                            <td class="p-3 font-semibold relative group align-middle"
                                :class="{ 'text-purple-700 dark:text-purple-300': m.numero_fondo === 0 }">
                                <div class="flex items-center gap-2">
                                    <span class="truncate max-w-[280px] inline-block">
                                        {{ m.descripcion }}
                                    </span>

                                    <span v-if="m.comentario" class="text-red-500 cursor-help" aria-hidden="true">
                                        <svg class="w-5 h-5" fill="currentColor" viewBox="0 0 20 20">
                                            <path fill-rule="evenodd"
                                                d="M18 13V5a2 2 0 00-2-2H4a2 2 0 00-2 2v8a2 2 0 002 2h3l3 3 3-3h3a2 2 0 002-2zM5 7a1 1 0 011-1h8a1 1 0 110 2H6a1 1 0 01-1-1zm1 3a1 1 0 100 2h3a1 1 0 100-2H6z"
                                                clip-rule="evenodd" />
                                        </svg>
                                    </span>
                                </div>

                                <div v-if="m.comentario" class="absolute z-50 hidden group-hover:block
                                        left-1/2 -translate-x-1/2 top-full mt-1
                                        w-80 max-w-[90vw]
                                        bg-gray-900 text-white text-sm
                                        rounded-lg shadow-lg p-4
                                        border border-gray-700">
                                    <div class="font-semibold text-xs text-red-400 mb-2">
                                        Comentario
                                    </div>

                                    <div class="whitespace-pre-wrap max-h-32 overflow-y-auto">
                                        {{ m.comentario }}
                                    </div>
                                </div>
                            </td>

                            <td class="p-3 text-right text-green-600 dark:text-green-400 whitespace-nowrap">
                                <span v-if="Number(m.deudor) > 0">
                                    S/ {{ formatoDinero(m.deudor) }}
                                </span>
                                <span v-else class="text-gray-400">—</span>
                            </td>

                            <td class="p-3 text-right text-red-600 dark:text-red-400 whitespace-nowrap">
                                <span v-if="Number(m.acreedor) > 0">
                                    S/ {{ formatoDinero(m.acreedor) }}
                                </span>
                                <span v-else class="text-gray-400">—</span>
                            </td>

                            <td class="p-3 text-right font-bold whitespace-nowrap dark:text-gray-200">
                                <span
                                    :class="m.saldo < 0 ? 'text-red-600 dark:text-red-400' : ''"
                                >
                                    S/ {{ formatoDinero(m.saldo) }}
                                </span>
                            </td>
                        </tr>

                        <!-- ESTADO VACÍO -->
                        <tr v-if="movimientosOrdenados.length === 0">
                            <td colspan="7" class="p-10 text-center text-gray-500 dark:text-gray-400">
                                <div class="text-4xl mb-3">🪙</div>
                                <p class="text-lg mb-1">
                                    {{ hayFiltroActivo ? "Sin resultados con el filtro aplicado" : "Este fondo aún no tiene movimientos" }}
                                </p>
                                <p v-if="hayFiltroActivo" class="text-sm mb-3">
                                    Prueba con otro término o limpia los filtros
                                </p>
                                <button
                                    v-if="hayFiltroActivo"
                                    @click="limpiarFiltros"
                                    class="px-4 py-2 rounded-lg bg-purple-600 text-white text-sm font-medium hover:bg-purple-700 transition"
                                >
                                    Limpiar filtros
                                </button>
                            </td>
                        </tr>
                    </tbody>

                    <tfoot v-if="movimientosFiltrados.length > 0">
                        <tr class="bg-gray-100 dark:bg-gray-900 font-bold border-t-2 dark:border-gray-700">
                            <td colspan="4" class="p-3 text-gray-800 dark:text-gray-100">
                                Totales
                                <span v-if="hayFiltroActivo" class="font-normal text-gray-500 text-xs">
                                    (filtrado)
                                </span>
                            </td>
                            <td class="p-3 text-right text-green-700 dark:text-green-400 whitespace-nowrap">
                                S/ {{ formatoDinero(totalDeudor) }}
                            </td>
                            <td class="p-3 text-right text-red-700 dark:text-red-400 whitespace-nowrap">
                                S/ {{ formatoDinero(totalAcreedor) }}
                            </td>
                            <td
                                class="p-3 text-right whitespace-nowrap"
                                :class="diferenciaTotales >= 0 ? 'text-green-700 dark:text-green-400' : 'text-orange-700 dark:text-orange-400'"
                            >
                                S/ {{ formatoDinero(diferenciaTotales) }}
                            </td>
                        </tr>
                    </tfoot>
                </table>
            </div>
        </div>
    </AuthenticatedLayout>
</template>
