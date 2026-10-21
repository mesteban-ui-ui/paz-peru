<script setup>
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import { Head } from '@inertiajs/vue3';
import { Link } from '@inertiajs/vue3';
import { usePage } from '@inertiajs/vue3'
const user = usePage().props.auth.user
</script>

<template>

    <Head title="Dashboard" />

    <AuthenticatedLayout>
        <template #header>
            <h2 class="text-xl font-semibold leading-tight text-gray-800 dark:text-gray-200">
                Panel
            </h2>
        </template>

        <div class="py-12">
            <div class="mx-auto max-w-7xl space-y-6 sm:px-6 lg:px-8">

                <!-- Bienvenida -->
                <div
                    class="relative overflow-hidden rounded-2xl bg-[#F9FAFB] p-8 shadow-sm ring-1 ring-gray-200/70 dark:bg-[#374151] dark:ring-white/10">
                    <div
                        class="absolute -right-16 -top-16 h-48 w-48 rounded-full bg-gray-200/60 dark:bg-white/5">
                    </div>
                    <div
                        class="absolute -bottom-20 -left-10 h-56 w-56 rounded-full bg-gray-200/40 dark:bg-white/5">
                    </div>
                    <div class="relative">
                        <p
                            class="text-sm font-medium uppercase tracking-widest text-gray-500 dark:text-gray-300">
                            ISLAS DE PAZ PERU
                        </p>
                        <h1 class="mt-2 text-3xl font-bold text-gray-700 dark:text-white">
                            Bienvenido, {{ user.name }}
                        </h1>
                        <p class="mt-2 max-w-xl text-sm text-gray-600 dark:text-gray-200">
                            Gestiona proyectos, reportes y movimientos desde un solo lugar.
                        </p>
                    </div>
                </div>

                <!-- Accesos rápidos -->
                <div class="grid grid-cols-1 gap-6 sm:grid-cols-3">

                    <!-- Crear Proyecto (admin) -->
                    <div v-if="user.role === 'admin'"
                        class="group overflow-hidden rounded-2xl bg-white shadow-sm transition hover:-translate-y-1 hover:shadow-lg dark:bg-gray-800">
                        <a href="/CrearProyecto" class="block p-6">
                            <div class="flex h-12 w-12 items-center justify-center rounded-xl bg-blue-100 text-blue-600 transition group-hover:bg-blue-600 group-hover:text-white dark:bg-blue-900/50 dark:text-blue-400">
                                <svg class="h-6 w-6" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M12 4.5v15m7.5-7.5h-15" />
                                </svg>
                            </div>
                            <h2 class="mt-4 text-lg font-semibold text-gray-900 dark:text-gray-100">
                                Crear Proyecto
                            </h2>
                            <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">
                                Registra un nuevo proyecto y su inventario inicial.
                            </p>
                            <span class="mt-4 inline-flex items-center text-sm font-medium text-blue-600 dark:text-blue-400">
                                Comenzar
                                <svg class="ml-1 h-4 w-4 transition group-hover:translate-x-1" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M13.5 4.5 21 12m0 0-7.5 7.5M21 12H3" />
                                </svg>
                            </span>
                        </a>
                    </div>

                    <!-- Proyectos -->
                    <div class="group overflow-hidden rounded-2xl bg-white shadow-sm transition hover:-translate-y-1 hover:shadow-lg dark:bg-gray-800">
                        <a href="/proyectos" class="block p-6">
                            <div class="flex h-12 w-12 items-center justify-center rounded-xl bg-green-100 text-green-600 transition group-hover:bg-green-600 group-hover:text-white dark:bg-green-900/50 dark:text-green-400">
                                <svg class="h-6 w-6" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M3.75 6A2.25 2.25 0 0 1 6 3.75h2.25A2.25 2.25 0 0 1 10.5 6v2.25a2.25 2.25 0 0 1-2.25 2.25H6a2.25 2.25 0 0 1-2.25-2.25V6ZM3.75 15.75A2.25 2.25 0 0 1 6 13.5h2.25a2.25 2.25 0 0 1 2.25 2.25V18a2.25 2.25 0 0 1-2.25 2.25H6A2.25 2.25 0 0 1 3.75 18v-2.25ZM13.5 6a2.25 2.25 0 0 1 2.25-2.25H18A2.25 2.25 0 0 1 20.25 6v2.25A2.25 2.25 0 0 1 18 10.5h-2.25a2.25 2.25 0 0 1-2.25-2.25V6ZM13.5 15.75a2.25 2.25 0 0 1 2.25-2.25H18a2.25 2.25 0 0 1 2.25 2.25V18A2.25 2.25 0 0 1 18 20.25h-2.25A2.25 2.25 0 0 1 13.5 18v-2.25Z" />
                                </svg>
                            </div>
                            <h2 class="mt-4 text-lg font-semibold text-gray-900 dark:text-gray-100">
                                Proyectos
                            </h2>
                            <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">
                                Consulta y gestiona todos los proyectos.
                            </p>
                            <span class="mt-4 inline-flex items-center text-sm font-medium text-green-600 dark:text-green-400">
                                Ver proyectos
                                <svg class="ml-1 h-4 w-4 transition group-hover:translate-x-1" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M13.5 4.5 21 12m0 0-7.5 7.5M21 12H3" />
                                </svg>
                            </span>
                        </a>
                    </div>

                    <!-- Ver Reportes (admin) -->
                    <div v-if="user.role === 'admin'"
                        class="group overflow-hidden rounded-2xl bg-white shadow-sm transition hover:-translate-y-1 hover:shadow-lg dark:bg-gray-800">
                        <Link :href="route('reportes.index')" class="block p-6">
                            <div class="flex h-12 w-12 items-center justify-center rounded-xl bg-purple-100 text-purple-600 transition group-hover:bg-purple-600 group-hover:text-white dark:bg-purple-900/50 dark:text-purple-400">
                                <svg class="h-6 w-6" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M3 13.125C3 12.504 3.504 12 4.125 12h2.25c.621 0 1.125.504 1.125 1.125v6.75C7.5 20.496 6.996 21 6.375 21h-2.25A1.125 1.125 0 0 1 3 19.875v-6.75ZM9.75 8.625c0-.621.504-1.125 1.125-1.125h2.25c.621 0 1.125.504 1.125 1.125v11.25c0 .621-.504 1.125-1.125 1.125h-2.25a1.125 1.125 0 0 1-1.125-1.125V8.625ZM16.5 4.125c0-.621.504-1.125 1.125-1.125h2.25C20.496 3 21 3.504 21 4.125v15.75c0 .621-.504 1.125-1.125 1.125h-2.25a1.125 1.125 0 0 1-1.125-1.125V4.125Z" />
                                </svg>
                            </div>
                            <h2 class="mt-4 text-lg font-semibold text-gray-900 dark:text-gray-100">
                                Ver Reportes
                            </h2>
                            <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">
                                Revisa reportes y actividad del sistema.
                            </p>
                            <span class="mt-4 inline-flex items-center text-sm font-medium text-purple-600 dark:text-purple-400">
                                Abrir reportes
                                <svg class="ml-1 h-4 w-4 transition group-hover:translate-x-1" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M13.5 4.5 21 12m0 0-7.5 7.5M21 12H3" />
                                </svg>
                            </span>
                        </Link>
                    </div>

                </div>
            </div>
        </div>
    </AuthenticatedLayout>
</template>
