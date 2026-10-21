<script setup>
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import { Head, usePage } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import axios from 'axios';
import Swal from 'sweetalert2';

const props = defineProps({
    usuarios: { type: Array, default: () => [] },
    roles: { type: Object, default: () => ({}) },
});

const page = usePage();
const currentUser = computed(() => page.props?.auth?.user ?? null);

const usuarios = ref([...props.usuarios]);
const query = ref('');
const guardando = ref(false);

const form = ref({
    name: '',
    email: '',
    password: '',
    password_confirmation: '',
    role: 'miembro',
});

const roleOptions = computed(() => Object.entries(props.roles));

const resumen = computed(() => ({
    total: usuarios.value.length,
    admin: usuarios.value.filter(u => u.role === 'admin').length,
    equipo: usuarios.value.filter(u => u.role === 'equipo').length,
    miembro: usuarios.value.filter(u => u.role === 'miembro').length,
}));

const colorRol = (value) => {
    if (value === 'admin') return 'text-emerald-700 dark:text-emerald-300';
    if (value === 'equipo') return 'text-amber-700 dark:text-amber-300';
    if (value === 'miembro') return 'text-gray-500 dark:text-gray-400';
    return 'text-gray-600 dark:text-gray-300';
};

const formatearFecha = (fecha) => {
    if (!fecha) return '-';
    const date = new Date(fecha);
    if (isNaN(date.getTime())) return fecha;
    return date.toLocaleDateString('es-ES');
};

const filtrados = computed(() => {
    const q = String(query.value || '').toLowerCase().trim();
    if (!q) return usuarios.value;

    return usuarios.value.filter(u =>
        ((u.name || '') + ' ' + (u.email || '') + ' ' + (u.role || ''))
            .toString()
            .toLowerCase()
            .includes(q)
    );
});

const roleLabel = (value) => props.roles[value] || value;

const errores = (e) => {
    const data = e?.response?.data;
    if (data?.errors) {
        return Object.values(data.errors).flat().join(' ');
    }
    return data?.message || e?.message || 'Ocurrió un error';
};

const crearUsuario = async () => {
    if (guardando.value) return;

    if (!form.value.name.trim() || !form.value.email.trim() || !form.value.password) {
        Swal.fire('Error', 'Completa nombre, correo y contraseña.', 'warning');
        return;
    }

    guardando.value = true;
    try {
        const { data } = await axios.post('/usuarios', {
            name: form.value.name,
            email: form.value.email,
            password: form.value.password,
            password_confirmation: form.value.password_confirmation || form.value.password,
            role: form.value.role,
        });

        usuarios.value = [...usuarios.value, data.usuario].sort((a, b) => a.name.localeCompare(b.name));

        form.value = {
            name: '',
            email: '',
            password: '',
            password_confirmation: '',
            role: 'miembro',
        };

        Swal.fire('OK', data.message || 'Usuario creado correctamente.', 'success');
    } catch (e) {
        Swal.fire('Error', errores(e), 'error');
    } finally {
        guardando.value = false;
    }
};

const cambiarRol = async (usuario, nuevoRol) => {
    const anterior = usuario.role;

    if (anterior === nuevoRol) return;

    try {
        const { data } = await axios.put(`/usuarios/${usuario.id}/role`, { role: nuevoRol });

        usuario.role = data.usuario.role;

        Swal.fire('OK', data.message || 'Rol actualizado.', 'success');
    } catch (e) {
        usuario.role = anterior;
        Swal.fire('Error', errores(e), 'error');
    }
};

const eliminarUsuario = async (usuario) => {
    const ok = await Swal.fire({
        title: 'Eliminar usuario',
        text: `¿Eliminar la cuenta de "${usuario.name}"?`,
        icon: 'warning',
        showCancelButton: true,
        confirmButtonText: 'Sí, eliminar',
        confirmButtonColor: '#dc2626',
    });

    if (!ok.isConfirmed) return;

    try {
        const { data } = await axios.delete(`/usuarios/${usuario.id}`);

        usuarios.value = usuarios.value.filter(u => u.id !== usuario.id);

        Swal.fire('OK', data.message || 'Usuario eliminado.', 'success');
    } catch (e) {
        Swal.fire('Error', errores(e), 'error');
    }
};
</script>

<template>
    <AuthenticatedLayout>
        <Head title="Usuarios" />

            <div class="py-8">
                <div class="max-w-7xl mx-auto sm:px-6 lg:px-8">
                    <div class="flex flex-wrap items-center justify-between gap-4 mb-6">
                        <div class="flex items-center gap-3">
                            <span
                                class="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl border border-gray-200 bg-gray-50 text-gray-600 dark:border-gray-700 dark:bg-gray-800 dark:text-gray-300">
                                <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8">
                                    <path stroke-linecap="round" stroke-linejoin="round"
                                        d="M15 19.128a9.38 9.38 0 0 0 2.625.372 9.337 9.337 0 0 0 4.121-.952 4.125 4.125 0 0 0-7.533-2.493M15 19.128v-.003c0-1.113-.285-2.16-.786-3.07M15 19.128v.106A12.318 12.318 0 0 1 8.624 21c-2.331 0-4.512-.645-6.374-1.766l-.001-.109a6.375 6.375 0 0 1 11.964-3.07M12 6.375a3.375 3.375 0 1 1-6.75 0 3.375 3.375 0 0 1 6.75 0Zm8.25 2.25a2.625 2.625 0 1 1-5.25 0 2.625 2.625 0 0 1 5.25 0Z" />
                                </svg>
                            </span>
                            <div>
                                <h1 class="text-2xl font-bold text-gray-800 dark:text-gray-100">Usuarios</h1>
                                <p class="text-sm text-gray-500 dark:text-gray-400">
                                    Gestión de cuentas del sistema · {{ resumen.total }}
                                    {{ resumen.total === 1 ? 'usuario' : 'usuarios' }}
                                </p>
                            </div>
                        </div>

                        <input
                            v-model="query"
                            type="search"
                            placeholder="Buscar por nombre, correo o rol..."
                            class="p-2 border rounded-lg w-full sm:w-72 text-sm dark:bg-gray-900 dark:border-gray-700 dark:text-gray-100"
                        />
                    </div>

                    <!-- Resumen -->
                    <div class="grid grid-cols-2 gap-3 sm:grid-cols-4 mb-6">
                        <div
                            class="rounded-xl border border-gray-200 bg-white px-4 py-3 dark:border-gray-700 dark:bg-gray-800">
                            <p class="text-xs uppercase tracking-wide text-gray-500 dark:text-gray-400">Total</p>
                            <p class="mt-1 text-2xl font-bold text-gray-800 dark:text-gray-100">{{ resumen.total }}</p>
                        </div>
                        <div
                            class="rounded-xl border border-gray-200 bg-white px-4 py-3 dark:border-gray-700 dark:bg-gray-800">
                            <p class="text-xs uppercase tracking-wide text-gray-500 dark:text-gray-400">Administradores</p>
                            <p class="mt-1 text-2xl font-bold text-emerald-700 dark:text-emerald-300">
                                {{ resumen.admin }}
                            </p>
                        </div>
                        <div
                            class="rounded-xl border border-gray-200 bg-white px-4 py-3 dark:border-gray-700 dark:bg-gray-800">
                            <p class="text-xs uppercase tracking-wide text-gray-500 dark:text-gray-400">Equipo</p>
                            <p class="mt-1 text-2xl font-bold text-amber-700 dark:text-amber-300">
                                {{ resumen.equipo }}
                            </p>
                        </div>
                        <div
                            class="rounded-xl border border-gray-200 bg-white px-4 py-3 dark:border-gray-700 dark:bg-gray-800">
                            <p class="text-xs uppercase tracking-wide text-gray-500 dark:text-gray-400">Miembros</p>
                            <p class="mt-1 text-2xl font-bold text-gray-500 dark:text-gray-400">{{ resumen.miembro }}</p>
                        </div>
                    </div>


                <!-- Alta de usuario -->
                <div class="bg-white border rounded-lg p-4 shadow-sm mb-6 dark:bg-gray-800 dark:border-gray-700">
                    <h2 class="text-lg font-semibold text-gray-800 dark:text-gray-100 mb-3">Nuevo usuario</h2>

                    <div class="grid grid-cols-1 md:grid-cols-5 gap-3 items-end">
                        <div>
                            <label class="text-xs text-muted-foreground dark:text-gray-400">Nombre</label>
                            <input v-model="form.name" class="mt-1 p-2 border rounded-lg w-full dark:bg-gray-900 dark:border-gray-700 dark:text-gray-100" />
                        </div>

                        <div>
                            <label class="text-xs text-muted-foreground dark:text-gray-400">Correo</label>
                            <input v-model="form.email" type="email" class="mt-1 p-2 border rounded-lg w-full dark:bg-gray-900 dark:border-gray-700 dark:text-gray-100" />
                        </div>

                        <div>
                            <label class="text-xs text-muted-foreground dark:text-gray-400">Contraseña</label>
                            <input v-model="form.password" type="password" class="mt-1 p-2 border rounded-lg w-full dark:bg-gray-900 dark:border-gray-700 dark:text-gray-100" />
                        </div>

                        <div>
                            <label class="text-xs text-muted-foreground dark:text-gray-400">Rol</label>
                            <select v-model="form.role" class="mt-1 p-2 border rounded-lg w-full dark:bg-gray-900 dark:border-gray-700 dark:text-gray-100">
                                <option v-for="[value, label] in roleOptions" :key="value" :value="value">
                                    {{ label }}
                                </option>
                            </select>
                        </div>

                        <div>
                            <button
                                @click="crearUsuario"
                                :disabled="guardando"
                                class="w-full px-4 py-2 rounded-lg bg-white border border-gray-300 text-green-700 font-medium hover:bg-gray-50 disabled:opacity-50 disabled:hover:bg-white transition dark:bg-gray-800 dark:border-gray-600 dark:text-green-400 dark:hover:bg-gray-700 dark:hover:text-green-300"
                            >
                                {{ guardando ? 'Guardando...' : 'Crear' }}
                            </button>
                        </div>
                    </div>
                </div>

                <!-- Listado -->
                <div class="bg-white border rounded-lg overflow-hidden dark:bg-gray-800 dark:border-gray-700">
                    <table class="min-w-full divide-y dark:divide-gray-700">
                        <thead class="bg-gray-50 dark:bg-gray-700">
                            <tr>
                                <th
                                    class="px-4 py-3 text-left text-xs font-semibold uppercase tracking-wider text-slate-600 dark:text-white w-12">
                                    #
                                </th>
                                <th
                                    class="px-4 py-3 text-left text-xs font-semibold uppercase tracking-wider text-slate-600 dark:text-slate-300">
                                    Nombre
                                </th>
                                <th
                                    class="px-4 py-3 text-left text-xs font-semibold uppercase tracking-wider text-slate-600 dark:text-white">
                                    Correo
                                </th>
                                <th
                                    class="px-4 py-3 text-left text-xs font-semibold uppercase tracking-wider text-gray-500 dark:text-gray-400 w-48">
                                    Rol
                                </th>
                                <th
                                    class="px-4 py-3 text-left text-xs font-semibold uppercase tracking-wider text-gray-500 dark:text-gray-400 w-28">
                                    Alta
                                </th>
                                <th
                                    class="px-4 py-3 text-right text-xs font-semibold uppercase tracking-wider text-gray-500 dark:text-gray-400 w-28">
                                    Acciones
                                </th>
                            </tr>
                        </thead>

                        <tbody class="bg-white divide-y dark:bg-gray-800 dark:border-gray-700">
                            <tr v-for="(usuario, idx) in filtrados" :key="usuario.id" class="hover:bg-gray-50 dark:hover:bg-gray-700">
                                <td
                                    class="px-4 py-3 text-sm font-medium tabular-nums text-slate-600 dark:text-white">
                                    {{ idx + 1 }}
                                </td>
                                <td class="px-4 py-3 text-sm">
                                    <div class="truncate font-medium text-gray-800 dark:text-gray-100">
                                        {{ usuario.name }}
                                    </div>
                                </td>
                                <td class="px-4 py-3 text-sm">
                                    <div class="truncate text-slate-700 dark:text-white">
                                        {{ usuario.email }}
                                    </div>
                                </td>
                                <td class="px-4 py-3 text-sm">
                                    <select
                                        :value="usuario.role"
                                        @change="cambiarRol(usuario, $event.target.value)"
                                        :class="['p-2 border rounded-lg w-full bg-white dark:bg-gray-900 dark:border-gray-700', colorRol(usuario.role)]"
                                    >
                                        <option v-for="[value, label] in roleOptions" :key="value" :value="value">
                                            {{ label }}
                                        </option>
                                    </select>
                                </td>
                                <td class="px-4 py-3 text-sm text-gray-500 dark:text-gray-400">
                                    {{ formatearFecha(usuario.created_at) }}
                                </td>
                                <td class="px-4 py-3 text-right text-sm w-28">
                                    <button
                                        v-if="currentUser?.id !== usuario.id"
                                        @click="eliminarUsuario(usuario)"
                                        class="px-3 py-1 rounded-lg border border-gray-300 bg-white text-red-600 hover:bg-gray-50 transition dark:border-gray-600 dark:bg-gray-800 dark:text-red-400 dark:hover:bg-gray-700"
                                    >
                                        Eliminar
                                    </button>
                                    <span v-else class="text-xs text-muted-foreground dark:text-gray-400">Tú</span>
                                </td>
                            </tr>

                            <tr v-if="filtrados.length === 0">
                                <td colspan="6" class="px-4 py-8 text-center text-sm text-muted-foreground dark:text-gray-400">
                                    <span v-if="query">No hay usuarios que coincidan con "{{ query }}".</span>
                                    <span v-else>No hay usuarios registrados.</span>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>

                <p class="mt-4 text-xs text-muted-foreground dark:text-gray-400">
                    Roles: {{ roleOptions.map(([value, label]) => `${label} (${value})`).join(' · ') }}.
                    El sistema no permite quedar sin ningún administrador.
                </p>
            </div>
        </div>
    </AuthenticatedLayout>
</template>
