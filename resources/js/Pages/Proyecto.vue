<script setup>
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import { Head, usePage, router, Link } from '@inertiajs/vue3';
import { ref, onMounted, onUnmounted } from 'vue';
import axios from 'axios';
import Swal from 'sweetalert2';

const user = usePage().props.auth.user;
const { props } = usePage();
const proyectos = ref(props.proyectos || []);

const ESTADOS = ['En Proceso', 'Pausado', 'Terminado'];
const estadoAbierto = ref(null);
const guardandoEstado = ref(false);

function formatearFecha(fecha) {
    if (!fecha) return '-';
    const date = new Date(fecha);
    if (isNaN(date.getTime())) return fecha;
    return date.toLocaleDateString('es-ES');
}

function claseEstado(estado) {
    const e = (estado || '').trim();
    if (e === 'En Proceso') return 'bg-yellow-300 text-yellow-900 dark:bg-yellow-600 dark:text-yellow-50';
    if (e === 'Pausado') return 'bg-gray-100 text-gray-700 dark:bg-gray-800 dark:text-gray-200';
    if (e === 'Terminado') return 'bg-green-100 text-green-700 dark:bg-green-800 dark:text-green-200';
    if (e === 'En Progreso') return 'bg-yellow-300 text-yellow-900 dark:bg-yellow-600 dark:text-yellow-50';
    if (e === 'Activo') return 'bg-blue-100 text-blue-700 dark:bg-blue-800 dark:text-blue-200';
    if (e === 'Finalizado') return 'bg-red-100 text-red-700 dark:bg-red-800 dark:text-red-200';
    return 'bg-gray-100 text-gray-700 dark:bg-gray-800 dark:text-gray-200';
}

function irAInventarioSalidas(id) {
    if (!id) return;
    router.visit(`/proyectos/${id}/inventario-salidas`);
}

const esAdmin = () => user?.role === 'admin';

const toggleEstadoMenu = (id) => {
    if (!esAdmin()) return;
    estadoAbierto.value = estadoAbierto.value === id ? null : id;
};

const cerrarEstadoMenu = () => {
    estadoAbierto.value = null;
};

const errores = (e) => {
    const data = e?.response?.data;
    if (data?.errors) {
        return Object.values(data.errors).flat().join(' ');
    }
    return data?.message || e?.message || 'Ocurrió un error';
};

const editandoDescripcion = ref(null);
const nuevaDescripcion = ref('');
const guardandoDescripcion = ref(false);

const editarDescripcion = (proyecto) => {
    editandoDescripcion.value = proyecto.id;
    nuevaDescripcion.value = proyecto.descripcion || '';
};

const cancelarDescripcion = () => {
    editandoDescripcion.value = null;
    nuevaDescripcion.value = '';
};

const alClicDescripcion = (proyecto, event) => {
    if (!esAdmin()) return;

    event.stopPropagation();
    editarDescripcion(proyecto);
};

const guardarDescripcion = async (proyecto) => {
    if (guardandoDescripcion.value) return;

    const descripcion = (nuevaDescripcion.value || '').trim();

    if (descripcion === (proyecto.descripcion || '').trim()) {
        cancelarDescripcion();
        return;
    }

    guardandoDescripcion.value = true;

    try {
        const { data } = await axios.patch(`/proyectos/${proyecto.id}/descripcion`, { descripcion });

        const indice = proyectos.value.findIndex(p => p.id === proyecto.id);

        if (indice !== -1) {
            proyectos.value[indice].descripcion = data.proyecto.descripcion ?? '';
        }

        Swal.fire({
            icon: 'success',
            title: 'Descripción actualizada',
            timer: 1500,
            showConfirmButton: false,
            toast: true,
            position: 'top-end',
        });
    } catch (e) {
        Swal.fire('Error', errores(e), 'error');
    } finally {
        guardandoDescripcion.value = false;
        cancelarDescripcion();
    }
};

const cambiarEstado = async (proyecto, nuevoEstado) => {
    estadoAbierto.value = null;

    if (!esAdmin() || guardandoEstado.value) return;

    if ((proyecto.estado || '') === nuevoEstado) return;

    const anterior = proyecto.estado;

    guardandoEstado.value = true;

    try {
        const { data } = await axios.patch(`/proyectos/${proyecto.id}/estado`, { estado: nuevoEstado });

        const indice = proyectos.value.findIndex(p => p.id === proyecto.id);

        if (indice !== -1) {
            proyectos.value[indice].estado = data.proyecto.estado;
            proyectos.value[indice].fecha_fin = data.proyecto.fecha_fin;
        }

        Swal.fire({
            icon: 'success',
            title: 'Estado actualizado',
            text: `"${proyecto.nombre}" ahora está en "${nuevoEstado}".`,
            timer: 1800,
            showConfirmButton: false,
            toast: true,
            position: 'top-end',
        });
    } catch (e) {
        proyecto.estado = anterior;
        Swal.fire('Error', errores(e), 'error');
    } finally {
        guardandoEstado.value = false;
    }
};

onMounted(() => document.addEventListener('click', cerrarEstadoMenu));
onUnmounted(() => document.removeEventListener('click', cerrarEstadoMenu));

const irGestionMeta = () => {
    window.location.href = `/inventario/meta/manage`;
};

const iracuentacoriente = () => {
    window.location.href = `/cuentas`;
};
</script>

<template>

    <Head title="Proyectos" />

    <AuthenticatedLayout>
        <template #header>
            <div class="flex items-center justify-between">
                <div>
                    <div class="flex items-center gap-3">
                        <span
                            class="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-yellow-100 text-yellow-900 shadow-sm ring-1 ring-yellow-300/60 dark:bg-yellow-500/15 dark:ring-yellow-500/30">
                            <svg class="h-6 w-6" viewBox="0 0 24 24" fill="none" aria-hidden="true">
                                <path class="fill-yellow-300 dark:fill-yellow-500/70"
                                    d="M2.75 7.25c0-.97.78-1.75 1.75-1.75h3.6c.53 0 1.04.21 1.41.59l1.02 1.02c.14.14.33.22.53.22h7.39c.97 0 1.75.78 1.75 1.75v1.42H2.75V7.25Z" />
                                <path class="fill-amber-500 dark:fill-amber-400"
                                    d="M2.75 11.75h18.5c.62 0 1.08.57.95 1.17l-1.1 5.2A2 2 0 0 1 18.15 20H5.85a2 2 0 0 1-1.95-1.88l-1.1-5.2a1 1 0 0 1 .95-1.17Z" />
                            </svg>
                        </span>
                        <h2 class="text-2xl font-bold text-gray-800 dark:text-gray-100 tracking-wide">
                            Lista de Proyectos
                        </h2>
                    </div>
                </div>
                <div class="flex items-center gap-2">
                    <Link v-if="user.role === 'admin'" href="/CrearProyecto"
                        class="px-4 py-2 bg-green-600 text-white rounded-lg shadow hover:bg-green-700 transition">
                        + Crear Proyecto
                    </Link>
                    <button v-if="user.role === 'admin'" type="button" @click="iracuentacoriente"
                        class="px-4 bg-blue-500 py-2 text-white rounded-lg shadow hover:bg-blue-800">
                        Cuenta general
                    </button>
                    <button v-if="user.role === 'admin'" type="button" @click="irGestionMeta"
                        class="px-4 py-2 bg-yellow-400 text-gray-900 rounded-lg shadow hover:bg-yellow-500">
                        ⚙️
                    </button>
                </div>
            </div>
        </template>

        <div class="py-10">
            <div class="mx-auto max-w-7xl sm:px-6 lg:px-8">
                <div
                    class="overflow-hidden bg-white dark:bg-gray-900 shadow-lg rounded-xl border border-gray-200 dark:border-gray-700">
                    <div class="p-6 text-gray-900 dark:text-gray-100">
                        <!-- Tabla -->
                        <div class="overflow-x-auto">
                            <table class="min-w-full text-sm text-left border-collapse rounded-lg overflow-hidden">
                                <thead>
                                    <tr class="bg-[#F9FAFB] text-gray-700 dark:bg-[#374151] dark:text-white">
                                        <th class="px-4 py-3 font-semibold">Nombre</th>
                                        <th class="px-4 py-3 font-semibold">Estado</th>
                                        <th class="px-4 py-3 font-semibold">Descripción</th>
                                        <th class="px-4 py-3 font-semibold">Inicio</th>
                                        <th class="px-4 py-3 font-semibold">Fin</th>
                                        <th class="px-4 py-3 font-semibold text-center">Acciones</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <tr v-if="!proyectos || proyectos.length === 0" class="border-b last:border-0">
                                        <td class="px-4 py-6 text-center text-gray-600 dark:text-gray-300" :colspan="6">
                                            Aún no se crearon proyectos
                                        </td>
                                    </tr>

                                    <tr v-else v-for="(proyecto) in proyectos" :key="proyecto.id ?? proyecto.nombre"
                                        class="border-b border-gray-200 dark:border-gray-700 last:border-0 hover:bg-blue-50 dark:hover:bg-gray-800 transition-colors cursor-pointer"
                                        @click="irAInventarioSalidas(proyecto.id)"
                                        @keydown.enter.prevent="irAInventarioSalidas(proyecto.id)" tabindex="0" role="button"
                                        :aria-label="'Ver proyecto ' + proyecto.nombre">
                                        <td class="px-4 py-3 font-medium text-gray-900 dark:text-gray-200">
                                            {{ proyecto.nombre }}
                                        </td>
                                        <td class="px-4 py-3">
                                            <div class="relative inline-block text-left">
                                                <button v-if="esAdmin()" type="button"
                                                    @click.stop="toggleEstadoMenu(proyecto.id)"
                                                    :disabled="guardandoEstado"
                                                    class="px-3 py-1 text-xs font-medium rounded-full inline-flex items-center gap-1 cursor-pointer hover:opacity-80 disabled:opacity-60 disabled:cursor-not-allowed"
                                                    :class="claseEstado(proyecto.estado)">
                                                    {{ proyecto.estado }}
                                                    <svg class="w-3 h-3" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                                            d="m19.5 8.25-7.5 7.5-7.5-7.5" />
                                                    </svg>
                                                </button>
                                                <span v-else
                                                    class="px-3 py-1 text-xs font-medium rounded-full"
                                                    :class="claseEstado(proyecto.estado)">
                                                    {{ proyecto.estado }}
                                                </span>

                                                <div v-if="estadoAbierto === proyecto.id" @click.stop
                                                    class="absolute left-0 z-30 mt-1 w-40 rounded-lg bg-white dark:bg-gray-800 shadow-lg border border-gray-200 dark:border-gray-700 py-1">
                                                    <button v-for="opcion in ESTADOS" :key="opcion" type="button"
                                                        @click.stop="cambiarEstado(proyecto, opcion)"
                                                        class="w-full text-left px-3 py-2 text-xs font-medium hover:bg-gray-100 dark:hover:bg-gray-700 transition"
                                                        :class="proyecto.estado === opcion ? 'text-blue-700 dark:text-blue-300' : 'text-gray-700 dark:text-gray-200'">
                                                        {{ opcion }}
                                                    </button>
                                                </div>
                                            </div>
                                        </td>
                                        <td class="px-4 py-3 text-gray-600 dark:text-gray-300 max-w-xs">
                                            <div v-if="editandoDescripcion === proyecto.id" @click.stop>
                                                <textarea v-model="nuevaDescripcion" rows="3"
                                                    @keydown.esc.stop="cancelarDescripcion"
                                                    @keydown.ctrl.enter="guardarDescripcion(proyecto)"
                                                    class="w-full p-2 text-sm border border-gray-300 dark:border-gray-600 rounded-lg resize-y bg-white dark:bg-gray-900 dark:text-gray-100 focus:outline-none focus:ring-2 focus:ring-slate-400"
                                                    placeholder="Descripción del proyecto"></textarea>
                                                <div class="mt-1 flex items-center gap-2">
                                                    <button type="button" @click.stop="guardarDescripcion(proyecto)"
                                                        :disabled="guardandoDescripcion"
                                                        class="px-2 py-1 text-xs font-medium bg-slate-700 text-white rounded hover:bg-slate-600 disabled:opacity-60 transition">
                                                        Guardar
                                                    </button>
                                                    <button type="button" @click.stop="cancelarDescripcion"
                                                        class="px-2 py-1 text-xs font-medium text-gray-600 dark:text-gray-300 border border-gray-300 dark:border-gray-600 rounded hover:bg-gray-100 dark:hover:bg-gray-800 transition">
                                                        Cancelar
                                                    </button>
                                                </div>
                                            </div>
                                            <div v-else :title="proyecto.descripcion || ''"
                                                :class="esAdmin() ? 'cursor-pointer hover:bg-slate-50 dark:hover:bg-gray-800 rounded px-1 -mx-1' : ''"
                                                @click="alClicDescripcion(proyecto, $event)">
                                                <span class="block truncate">{{ proyecto.descripcion || '-' }}</span>
                                            </div>
                                        </td>
                                        <td class="px-4 py-3">{{ formatearFecha(proyecto.fecha_inicio) }}</td>
                                        <td class="px-4 py-3">{{ formatearFecha(proyecto.fecha_fin) }}</td>
                                        <td class="px-4 py-3 flex justify-center">
                                            <button @click.stop="irAInventarioSalidas(proyecto.id)"
                                                class="flex items-center gap-2 px-4 py-2 text-sm font-medium bg-transparent text-slate-700 border border-slate-300 rounded-lg shadow-sm hover:bg-slate-100 hover:text-slate-900 active:scale-95 transition dark:text-slate-200 dark:border-slate-600 dark:hover:bg-slate-800 dark:hover:text-white">
                                                Ver Proyecto
                                                <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5l7 7-7 7" />
                                                </svg>
                                            </button>
                                        </td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </AuthenticatedLayout>
</template>
