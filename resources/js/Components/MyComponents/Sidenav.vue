<script setup>
import { ref, computed, onMounted, onUnmounted } from 'vue';
import { Link, router, usePage } from '@inertiajs/vue3';

const props = defineProps({
    isOpen: { type: Boolean, default: true }, 
});

const emit = defineEmits(['closeMobile']);

const page = usePage();
const user = computed(() => page.props.auth.user);
// Obtenemos los permisos del usuario actual
const userPermissions = computed(() => page.props.auth.permissions || []);

// Función Helper para checar permisos
const can = (permission) => {
    if (!permission) return true; // Si no requiere permiso, es público
    return userPermissions.value.includes(permission);
};

// Estado local (Colapsado / Expandido)
const isCollapsed = ref(false);

const checkScreenSize = () => {
    // Si la pantalla es menor a 1024px (Tablet / Móvil),
    // el menú funciona como drawer y NO puede estar colapsado.
    if (window.innerWidth < 1280) {
        isCollapsed.value = false;
    } else {
        // Si es escritorio, recuperamos la preferencia del usuario
        const storedState = localStorage.getItem('sidebar_collapsed');
        if (storedState !== null) {
            isCollapsed.value = storedState === 'true';
        }
    }
};

onMounted(() => {
    checkScreenSize();
    window.addEventListener('resize', checkScreenSize);
});

onUnmounted(() => {
    window.removeEventListener('resize', checkScreenSize);
});

const toggleCollapse = () => {
    // No permitir colapsar si estamos en tablet o móvil (aunque el botón suele estar oculto)
    if (window.innerWidth < 1280) {
        isCollapsed.value = false;
        return;
    }

    isCollapsed.value = !isCollapsed.value;
    
    // Guardamos la preferencia en localStorage
    localStorage.setItem('sidebar_collapsed', isCollapsed.value);

    // Si colapsamos, cerramos los acordeones para evitar bugs visuales al re-expandir
    if (isCollapsed.value) {
        posOpen.value = false;
        settingsOpen.value = false;
        webManagementOpen.value = false;
    }
};

// Función auxiliar para detectar rutas activas
const isActiveRoute = (routeKey) => {
    if (!routeKey) return false;
    if (route().current(routeKey)) return true;
    const resourceBase = routeKey.replace('.index', '');
    return route().current(`${resourceBase}.*`);
};

// Estados para submenús (Acordeones)
const posOpen = ref(false);
const settingsOpen = ref(false);
const webManagementOpen = ref(false);

// --- 1. MENÚ PRINCIPAL (Módulos individuales) ---
// Usamos computed para filtrar items que el usuario no puede ver
const filteredMenuItems = computed(() => {
    const items = [
        { 
            name: 'Dashboard', 
            route: 'dashboard', 
            icon: 'M3 13h8V3H3v10zm0 8h8v-6H3v6zm10 0h8V11h-8v10zm0-18v6h8V3h-8z', 
            permission: null // Visible para todos los logueados
        },
        // Productos 
        { 
            name: 'Productos', 
            route: 'products.index', 
            icon: 'M20 7l-8-4-8 4m16 0l-8 4m8-4v10l-8 4m0-10L4 7m8 4v10M4 7v10l8 4', 
            permission: 'products.index' 
        },
        { 
            name: 'Clientes', 
            route: 'clients.index', 
            icon: 'M17 20h5v-2a3 3 0 00-5.356-1.857M17 20H7m10 0v-2c0-.656-.126-1.283-.356-1.857M7 20H2v-2a3 3 0 015.356-1.857M7 20v-2c0-.656.126-1.283.356-1.857m0 0a5.002 5.002 0 019.288 0M15 7a3 3 0 11-6 0 3 3 0 016 0zm6 3a2 2 0 11-4 0 2 2 0 014 0zM7 10a2 2 0 11-4 0 2 2 0 014 0z', 
            permission: 'clients.index'
        },
        // { 
        //     name: 'Proveedores', 
        //     route: 'suppliers.index', 
        //     icon: 'M8 14v3m4-3v3m4-3v3M3 21h18M3 10h18M3 7l9-4 9 4M4 10h16v11H4V10z', 
        //     permission: 'suppliers.index' // (Futuro)
        // },
        // { 
        //     name: 'Reportes', 
        //     route: 'reports.index', 
        //     icon: 'M9 17v-2m3 2v-4m3 4v-6m2 10H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z', 
        //     permission: 'reports.view' // (Futuro)
        // },
        { 
            name: 'Usuarios', 
            route: 'users.index', 
            icon: 'M12 4.354a4 4 0 110 5.292M15 21H3v-1a6 6 0 0112 0v1zm0 0h6v-1a6 6 0 00-9-5.197M13 7a4 4 0 11-8 0 4 4 0 018 0z', 
            permission: 'users.index'
        },
    ];

    return items.filter(item => can(item.permission));
});

// --- 2. GRUPO: PUNTO DE VENTA ---
const filteredPosItems = computed(() => {
    const items = [
        { name: 'Terminal PV', route: 'pos.index', permission: 'pos.access' },
        { name: 'Cajas', route: 'cash-registers.index', permission: 'pos.access' }, // Asumimos acceso si entra al POS
        { name: 'Ventas', route: 'orders.index', permission: 'orders.index' },
        { name: 'Pedidos', route: 'online-orders.index', permission: 'orders.index' },
        { name: 'Cupones de descuento', route: 'coupons.index', permission: 'orders.index' },
    ];
    return items.filter(item => can(item.permission));
});

const isPosActive = computed(() => {
    return filteredPosItems.value.some(item => isActiveRoute(item.route));
});

// --- 3. GRUPO: GESTIÓN WEB ---
const filteredWebItems = computed(() => {
    const items = [
        { name: 'Citas', route: 'appointments.index', permission: 'appointments.index' },
        { name: 'Mensajes', route: 'contact-messages.index', permission: 'messages.index' },
        { name: 'Gestión de Página', route: 'cms.index', permission: 'cms.access' },
    ];
    return items.filter(item => can(item.permission));
});

const isWebManagementActive = computed(() => {
    return filteredWebItems.value.some(item => isActiveRoute(item.route));
});

// --- 4. GRUPO: CONFIGURACIÓN ---
const filteredConfigItems = computed(() => {
    const items = [
        { name: 'General', route: 'settings.general.index', permission: 'roles.index' },
        { name: 'Roles y Permisos', route: 'roles.index', permission: 'roles.index' },
        { name: 'Calendario de citas', route: 'settings.calendar.index', permission: 'calendar.manage' } 
    ];
    return items.filter(item => can(item.permission));
});

const isConfigActive = computed(() => {
    return filteredConfigItems.value.some(item => isActiveRoute(item.route));
});

const logout = () => {
    router.post(route('logout'));
};
</script>

<template>
    <!-- 
      SIDENAV CONTAINER 
    -->
    <aside 
        class="fixed inset-y-0 left-0 z-50 transition-all duration-300 ease-in-out transform shadow-[0_0_40px_-10px_rgba(0,0,0,0.1)] m-3 md:m-4 rounded-3xl flex flex-col bg-white border border-slate-100"
        :class="[
            isCollapsed ? 'xl:w-24' : 'w-72',
            isOpen ? 'translate-x-0' : '-translate-x-[120%] xl:translate-x-0',
            'w-72'
        ]"
    >
        <!-- 1. HEADER / LOGO -->
        <div class="flex transition-all duration-300 px-6 py-6" 
             :class="isCollapsed ? 'flex-col items-center justify-center gap-4 h-auto' : 'flex-row items-center justify-between h-24'">
            
            <!-- Logo Container -->
            <div class="flex items-center gap-3 animate-fade-in transition-all duration-300">
                <!-- Icono Logo -->
                <div class="relative p-1 bg-gradient-to-br from-[#2f4b59] to-[#1a2e38] rounded-full flex items-center justify-center text-white overflow-hidden shadow-lg group-hover:scale-110 transition-transform duration-300"
                     :class="isCollapsed ? 'size-12' : 'size-12'">
                    <img src="@/../../public/images/orion-logo-blanco.png" alt="" class="object-contain h-full w-full">
                    <div class="absolute inset-0 bg-gradient-to-tr from-transparent via-white/20 to-transparent opacity-50"></div>
                </div>
                
                <!-- Texto Logo -->
                <div :class="isCollapsed ? 'xl:hidden' : ''" class="flex flex-col leading-none transition-all duration-300">
                    <span class="text-2xl font-bold tracking-tight text-[#2f4b59]">
                        ORION
                        <!-- <span class="text-slate-400">3D</span> -->
                    </span>
                </div>
            </div>

            <!-- Botón Colapsar (Solo Desktop) -->
             <button 
                @click="toggleCollapse" 
                class="hidden xl:flex text-slate-400 hover:text-[#2f4b59] transition-all p-1.5 rounded-full hover:bg-slate-100 border border-transparent hover:border-slate-200"
                :class="{'rotate-180 mt-2': isCollapsed}"
            >
                <svg xmlns="http://www.w3.org/2000/svg" class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 19l-7-7 7-7" />
                </svg>
            </button>
            
            <!-- Botón Cerrar (Solo Móvil) -->
            <button @click="$emit('closeMobile')" class="xl:hidden text-slate-400 hover:text-slate-600 ml-auto">
                <svg xmlns="http://www.w3.org/2000/svg" class="h-6 w-6" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12" />
                </svg>
            </button>
        </div>

        <!-- 2. NAV LINKS -->
        <div class="flex-1 py-2 space-y-2 px-4 custom-scrollbar"
             :class="isCollapsed ? 'overflow-visible' : 'overflow-y-auto'">
            
            <!-- Botón Ver Sitio Web (Público) -->
            <a 
                href="/inicio" 
                class="group relative flex items-center rounded-xl transition-all duration-300 ease-out text-[#2f4b59] bg-slate-50 border border-slate-100 hover:bg-[#2f4b59] hover:text-white mb-4"
                :class="isCollapsed ? 'justify-center p-3' : 'px-3 py-2.5 gap-3'"
            >
                <svg xmlns="http://www.w3.org/2000/svg" class="transition-colors duration-200" 
                    :class="isCollapsed ? 'h-6 w-6' : 'h-[20px] w-[20px]'"
                    fill="none" viewBox="0 0 24 24" stroke="currentColor">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 6H6a2 2 0 00-2 2v10a2 2 0 002 2h10a2 2 0 002-2v-4M14 4h6m0 0v6m0-6L10 14" />
                </svg>
                <span :class="isCollapsed ? 'xl:hidden' : ''" class="font-bold whitespace-nowrap text-sm">
                    Ver Sitio Web
                </span>
                
                <div v-if="isCollapsed" 
                        class="hidden xl:flex absolute left-full ml-4 px-3 py-2 bg-[#2f4b59] text-white text-sm font-medium rounded-lg shadow-xl opacity-0 group-hover:opacity-100 pointer-events-none transition-all duration-200 translate-x-[-10px] group-hover:translate-x-0 z-50 whitespace-nowrap items-center">
                    Ver Sitio Web
                    <div class="absolute left-0 top-1/2 -translate-x-1 -translate-y-1/2 w-2 h-2 bg-[#2f4b59] rotate-45"></div>
                </div>
            </a>

            <!-- Label Sección -->
            <div :class="isCollapsed ? 'xl:hidden' : ''" class="px-3 mb-2 mt-2 text-xs font-bold text-slate-400 uppercase tracking-wider animate-fade-in">
                Menu Principal
            </div>
            <div v-if="isCollapsed" class="hidden xl:block h-4 border-b border-slate-100 mb-4 mx-2"></div>

            <!-- ITEMS PRINCIPALES (Loop) -->
            <template v-for="(item, index) in filteredMenuItems" :key="index">
                <Link 
                    :href="route(item.route)" 
                    class="group relative flex items-center rounded-xl transition-all duration-300 ease-out"
                    :class="[
                        isCollapsed ? 'justify-center p-3' : 'px-3 py-3 gap-3',
                        isActiveRoute(item.route)
                        ? 'bg-gradient-to-r from-[#2f4b59] to-[#507588] text-white shadow-lg shadow-[#2f4b59]/25' 
                        : 'text-slate-500 hover:bg-gradient-to-r hover:from-slate-200 hover:to-slate-50 hover:text-[#2f4b59]'
                    ]"
                >
                    <svg xmlns="http://www.w3.org/2000/svg" 
                         class="transition-colors duration-200" 
                         :class="isCollapsed ? 'h-6 w-6' : 'h-[22px] w-[22px] min-w-[22px]'"
                         fill="none" viewBox="0 0 24 24" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" :d="item.icon" />
                    </svg>

                    <span :class="isCollapsed ? 'xl:hidden' : ''" class="font-medium whitespace-nowrap text-sm">
                        {{ item.name }}
                    </span>
                    
                    <div v-if="isCollapsed" 
                         class="hidden xl:flex absolute left-full ml-4 px-3 py-2 bg-[#2f4b59] text-white text-sm font-medium rounded-lg shadow-xl opacity-0 group-hover:opacity-100 pointer-events-none transition-all duration-200 translate-x-[-10px] group-hover:translate-x-0 z-50 whitespace-nowrap items-center">
                        {{ item.name }}
                        <div class="absolute left-0 top-1/2 -translate-x-1 -translate-y-1/2 w-2 h-2 bg-[#2f4b59] rotate-45"></div>
                    </div>
                </Link>
            </template>

             <!-- 
                GRUPO: PUNTO DE VENTA (Solo si hay items visibles)
            -->
            <div class="group relative" v-if="filteredPosItems.length > 0">
                <button 
                    @click="(!isCollapsed || window.innerWidth < 768) ? (posOpen = !posOpen) : null"
                    class="w-full flex items-center rounded-xl transition-all duration-300"
                    :class="[
                        isCollapsed ? 'justify-center p-3' : 'justify-between px-3 py-3',
                        isPosActive 
                            ? 'bg-gradient-to-r from-[#2f4b59] to-[#507588] text-white shadow-lg shadow-[#2f4b59]/25' 
                            : (posOpen && (!isCollapsed || window.innerWidth < 768) ? 'bg-slate-50 text-[#2f4b59]' : 'text-slate-500 hover:bg-gradient-to-r hover:from-slate-200 hover:to-slate-50 hover:text-[#2f4b59]')
                    ]"
                >
                    <div class="flex items-center gap-3">
                        <!-- Icono Store/POS -->
                        <svg xmlns="http://www.w3.org/2000/svg" 
                             :class="isCollapsed ? 'h-6 w-6' : 'h-[22px] w-[22px] min-w-[22px]'"
                             fill="none" viewBox="0 0 24 24" stroke="currentColor">
                             <!-- Icono de Tienda/POS -->
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 3h2l.4 2M7 13h10l4-8H5.4M7 13L5.4 5M7 13l-2.293 2.293c-.63.63-.184 1.707.707 1.707H17m0 0a2 2 0 100 4 2 2 0 000-4zm-8 2a2 2 0 11-4 0 2 2 0 014 0z" />
                        </svg>
                        <span :class="isCollapsed ? 'xl:hidden' : ''" class="font-medium whitespace-nowrap text-sm">Punto de Venta</span>
                    </div>
                </button>

                <!-- Submenú Expandido -->
                <div v-show="posOpen && (!isCollapsed || window.innerWidth < 768)" class="mt-1 space-y-1 overflow-hidden transition-all duration-300">
                    <Link 
                        v-for="(subItem, subIndex) in filteredPosItems" 
                        :key="subIndex"
                        :href="route(subItem.route)"
                        class="block pl-12 py-2 text-sm font-medium transition-all duration-200 border-r-2"
                        :class="[
                             isActiveRoute(subItem.route)
                                ? 'text-[#2f4b59] bg-slate-50 border-[#2f4b59]' 
                                : 'text-slate-400 hover:text-[#2f4b59] hover:translate-x-1 border-transparent'
                        ]"
                    >
                        {{ subItem.name }}
                    </Link>
                </div>

                <!-- Submenú Colapsado (Solo Desktop) -->
                <div v-if="isCollapsed" 
                     class="hidden xl:block absolute top-0 left-full ml-4 w-48 bg-white rounded-xl shadow-xl border border-slate-100 p-2 opacity-0 invisible group-hover:opacity-100 group-hover:visible transition-all duration-200 translate-x-[-10px] group-hover:translate-x-0 z-50">
                    <div class="px-3 py-2 text-xs font-bold text-slate-400 uppercase border-b border-slate-100 mb-1">
                        Punto de Venta
                    </div>
                    <Link 
                        v-for="(subItem, subIndex) in filteredPosItems" 
                        :key="subIndex"
                        :href="route(subItem.route)"
                        class="flex items-center gap-2 px-3 py-2 text-sm rounded-lg transition-colors"
                        :class="[
                            isActiveRoute(subItem.route)
                                ? 'bg-slate-100 text-[#2f4b59] font-bold'
                                : 'text-slate-600 hover:text-[#2f4b59] hover:bg-slate-50'
                        ]"
                    >
                        <span class="w-1.5 h-1.5 rounded-full" 
                              :class="isActiveRoute(subItem.route) ? 'bg-[#2f4b59]' : 'bg-slate-300'">
                        </span>
                        {{ subItem.name }}
                    </Link>
                    <div class="absolute left-0 top-6 -translate-x-1.5 w-3 h-3 bg-white border-l border-b border-slate-100 rotate-45"></div>
                </div>
            </div>

            <!-- Separador -->
            <div class="my-4 border-t border-slate-100 mx-2"></div>

            <!-- 
                GRUPO: GESTIÓN WEB (Solo si hay items visibles)
            -->
            <div class="group relative" v-if="filteredWebItems.length > 0">
                <button 
                    @click="(!isCollapsed || window.innerWidth < 768) ? (webManagementOpen = !webManagementOpen) : null"
                    class="w-full flex items-center rounded-xl transition-all duration-300"
                    :class="[
                        isCollapsed ? 'justify-center p-3' : 'justify-between px-3 py-3',
                        isWebManagementActive 
                            ? 'bg-gradient-to-r from-[#2f4b59] to-[#507588] text-white shadow-lg shadow-[#2f4b59]/25' 
                            : (webManagementOpen && (!isCollapsed || window.innerWidth < 768) ? 'bg-slate-50 text-[#2f4b59]' : 'text-slate-500 hover:bg-gradient-to-r hover:from-slate-200 hover:to-slate-50 hover:text-[#2f4b59]')
                    ]"
                >
                    <div class="flex items-center gap-3">
                        <!-- Icono Mundo/Web -->
                        <svg xmlns="http://www.w3.org/2000/svg" 
                             :class="isCollapsed ? 'h-6 w-6' : 'h-[22px] w-[22px] min-w-[22px]'"
                             fill="none" viewBox="0 0 24 24" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 12a9 9 0 01-9 9m9-9a9 9 0 00-9-9m9 9H3m9 9a9 9 0 01-9-9m9 9c1.657 0 3-4.03 3-9s-1.343-9-3-9m0 18c-1.657 0-3-4.03-3-9s1.343-9 3-9m-9 9a9 9 0 019-9" />
                        </svg>
                        <span :class="isCollapsed ? 'xl:hidden' : ''" class="font-medium whitespace-nowrap text-sm">Página pública</span>
                    </div>
                </button>

                <!-- Submenú Expandido -->
                <div v-show="webManagementOpen && (!isCollapsed || window.innerWidth < 768)" class="mt-1 space-y-1 overflow-hidden transition-all duration-300">
                    <Link 
                        v-for="(subItem, subIndex) in filteredWebItems" 
                        :key="subIndex"
                        :href="route(subItem.route)"
                        class="block pl-12 py-2 text-sm font-medium transition-all duration-200 border-r-2"
                        :class="[
                             isActiveRoute(subItem.route)
                                ? 'text-[#2f4b59] bg-slate-50 border-[#2f4b59]' 
                                : 'text-slate-400 hover:text-[#2f4b59] hover:translate-x-1 border-transparent'
                        ]"
                    >
                        {{ subItem.name }}
                    </Link>
                </div>

                <!-- Submenú Colapsado -->
                <div v-if="isCollapsed" 
                     class="hidden xl:block absolute top-0 left-full ml-4 w-48 bg-white rounded-xl shadow-xl border border-slate-100 p-2 opacity-0 invisible group-hover:opacity-100 group-hover:visible transition-all duration-200 translate-x-[-10px] group-hover:translate-x-0 z-50">
                    <div class="px-3 py-2 text-xs font-bold text-slate-400 uppercase border-b border-slate-100 mb-1">
                        Gestión Web
                    </div>
                    <Link 
                        v-for="(subItem, subIndex) in filteredWebItems" 
                        :key="subIndex"
                        :href="route(subItem.route)"
                        class="flex items-center gap-2 px-3 py-2 text-sm rounded-lg transition-colors"
                        :class="[
                            isActiveRoute(subItem.route)
                                ? 'bg-slate-100 text-[#2f4b59] font-bold'
                                : 'text-slate-600 hover:text-[#2f4b59] hover:bg-slate-50'
                        ]"
                    >
                        <span class="w-1.5 h-1.5 rounded-full" 
                              :class="isActiveRoute(subItem.route) ? 'bg-[#2f4b59]' : 'bg-slate-300'">
                        </span>
                        {{ subItem.name }}
                    </Link>
                    <div class="absolute left-0 top-6 -translate-x-1.5 w-3 h-3 bg-white border-l border-b border-slate-100 rotate-45"></div>
                </div>
            </div>

            <!-- 
                GRUPO: CONFIGURACIÓN (Solo si hay items visibles)
            -->
            <div class="group relative mt-2" v-if="filteredConfigItems.length > 0">
                <button 
                    @click="(!isCollapsed || window.innerWidth < 768) ? (settingsOpen = !settingsOpen) : null"
                    class="w-full flex items-center rounded-xl transition-all duration-300"
                    :class="[
                        isCollapsed ? 'justify-center p-3' : 'justify-between px-3 py-3',
                        isConfigActive 
                            ? 'bg-gradient-to-r from-[#2f4b59] to-[#507588] text-white shadow-lg shadow-[#2f4b59]/25' 
                            : (settingsOpen && (!isCollapsed || window.innerWidth < 768) ? 'bg-slate-50 text-[#2f4b59]' : 'text-slate-500 hover:bg-gradient-to-r hover:from-slate-200 hover:to-slate-50 hover:text-[#2f4b59]')
                    ]"
                >
                    <div class="flex items-center gap-3">
                        <svg xmlns="http://www.w3.org/2000/svg" 
                             :class="isCollapsed ? 'h-6 w-6' : 'h-[22px] w-[22px] min-w-[22px]'"
                             fill="none" viewBox="0 0 24 24" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10.325 4.317c.426-1.756 2.924-1.756 3.35 0a1.724 1.724 0 002.573 1.066c1.543-.94 3.31.826 2.37 2.37a1.724 1.724 0 001.065 2.572c1.756.426 1.756 2.924 0 3.35a1.724 1.724 0 00-1.066 2.573c.94 1.543-.826 3.31-2.37 2.37a1.724 1.724 0 00-2.572 1.065c-.426 1.756-2.924 1.756-3.35 0a1.724 1.724 0 00-2.573-1.066c-1.543.94-3.31-.826-2.37-2.37a1.724 1.724 0 00-1.065-2.572c-1.756-.426-1.756-2.924 0-3.35a1.724 1.724 0 001.066-2.573c-.94-1.543.826-3.31 2.37-2.37.996.608 2.296.07 2.572-1.065z" />
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z" />
                        </svg>
                        <span :class="isCollapsed ? 'xl:hidden' : ''" class="font-medium whitespace-nowrap text-sm">Configuración</span>
                    </div>
                </button>

                <!-- Submenú Configuración Expandido -->
                <div v-show="settingsOpen && (!isCollapsed || window.innerWidth < 768)" class="mt-1 space-y-1 overflow-hidden transition-all duration-300">
                    <Link 
                        v-for="(subItem, subIndex) in filteredConfigItems" 
                        :key="subIndex"
                        :href="route(subItem.route)"
                        class="block pl-12 py-2 text-sm font-medium transition-all duration-200 border-r-2"
                        :class="[
                             isActiveRoute(subItem.route)
                                ? 'text-[#2f4b59] bg-slate-50 border-[#2f4b59]' 
                                : 'text-slate-400 hover:text-[#2f4b59] hover:translate-x-1 border-transparent'
                        ]"
                    >
                        {{ subItem.name }}
                    </Link>
                </div>

                <!-- Submenú Configuración Colapsado -->
                <div v-if="isCollapsed" 
                     class="hidden xl:block absolute top-0 left-full ml-4 w-48 bg-white rounded-xl shadow-xl border border-slate-100 p-2 opacity-0 invisible group-hover:opacity-100 group-hover:visible transition-all duration-200 translate-x-[-10px] group-hover:translate-x-0 z-50">
                    <div class="px-3 py-2 text-xs font-bold text-slate-400 uppercase border-b border-slate-100 mb-1">
                        Configuración
                    </div>
                    <Link 
                        v-for="(subItem, subIndex) in filteredConfigItems" 
                        :key="subIndex"
                        :href="route(subItem.route)"
                        class="flex items-center gap-2 px-3 py-2 text-sm rounded-lg transition-colors"
                        :class="[
                            isActiveRoute(subItem.route)
                                ? 'bg-slate-100 text-[#2f4b59] font-bold'
                                : 'text-slate-600 hover:text-[#2f4b59] hover:bg-slate-50'
                        ]"
                    >
                        <span class="w-1.5 h-1.5 rounded-full" 
                              :class="isActiveRoute(subItem.route) ? 'bg-[#2f4b59]' : 'bg-slate-300'">
                        </span>
                        {{ subItem.name }}
                    </Link>
                    <div class="absolute left-0 top-6 -translate-x-1.5 w-3 h-3 bg-white border-l border-b border-slate-100 rotate-45"></div>
                </div>
            </div>
        </div>

        <!-- 3. FOOTER / USER PROFILE -->
        <div class="p-4 mt-auto border-t border-slate-100 bg-slate-50/50 backdrop-blur-sm">
            <!-- (Sin cambios en el footer) -->
            <Link :href="route('profile.show')" 
                  class="flex items-center gap-3 p-2 rounded-2xl hover:bg-white hover:shadow-md transition-all duration-300 group cursor-pointer" 
                  :class="{'justify-center': isCollapsed}">
                
                <div class="relative shrink-0">
                     <img class="h-10 w-10 rounded-full object-cover border-2 border-white shadow-sm group-hover:border-[#2f4b59] transition-colors" :src="user.profile_photo_url" :alt="user.name">
                     <div class="absolute bottom-0 right-0 w-3 h-3 bg-green-500 border-2 border-white rounded-full"></div>
                </div>

                <div :class="isCollapsed ? 'xl:hidden' : ''" class="flex-1 min-w-0 overflow-hidden text-left">
                    <p class="text-sm font-bold text-slate-700 truncate group-hover:text-[#2f4b59]">{{ user.name }}</p>
                    <p class="text-xs text-slate-400 truncate">Ver Perfil</p>
                </div>
                
                <div :class="isCollapsed ? 'xl:hidden' : ''">
                    <svg xmlns="http://www.w3.org/2000/svg" class="h-4 w-4 text-slate-300 group-hover:text-[#2f4b59] group-hover:translate-x-1 transition-all" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5l7 7-7 7" />
                    </svg>
                </div>
            </Link>

            <div :class="isCollapsed ? 'xl:hidden' : ''" class="mt-2">
                 <form @submit.prevent="logout">
                    <button type="submit" class="w-full flex items-center justify-center gap-2 p-2.5 text-xs font-bold text-slate-400 hover:text-white hover:bg-gradient-to-r hover:from-red-500 hover:to-red-600 rounded-xl transition-all uppercase tracking-wider shadow-sm hover:shadow-red-200">
                        <svg xmlns="http://www.w3.org/2000/svg" class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                             <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 16l4-4m0 0l-4-4m4 4H7m6 4v1a3 3 0 01-3 3H6a3 3 0 01-3-3V7a3 3 0 013-3h4a3 3 0 013 3v1" />
                        </svg>
                        Cerrar Sesión
                    </button>
                </form>
            </div>

             <div v-if="isCollapsed" class="hidden xl:block mt-2">
                <form @submit.prevent="logout" class="flex justify-center">
                   <button type="submit" class="flex items-center justify-center w-8 h-8 rounded-full text-slate-400 hover:text-red-500 hover:bg-red-50 transition-all" title="Cerrar Sesión">
                       <svg xmlns="http://www.w3.org/2000/svg" class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 16l4-4m0 0l-4-4m4 4H7m6 4v1a3 3 0 01-3 3H6a3 3 0 01-3-3V7a3 3 0 013-3h4a3 3 0 013 3v1" />
                       </svg>
                   </button>
               </form>
           </div>
        </div>

    </aside>
</template>

<style scoped>
/* Scrollbar delgado y discreto */
.custom-scrollbar::-webkit-scrollbar {
    width: 4px;
}
.custom-scrollbar::-webkit-scrollbar-track {
    background: transparent;
}
.custom-scrollbar::-webkit-scrollbar-thumb {
    background: #cbd5e1;
    border-radius: 10px;
}
.custom-scrollbar::-webkit-scrollbar-thumb:hover {
    background: #94a3b8;
}

.animate-fade-in {
    animation: fadeIn 0.4s ease-out;
}
@keyframes fadeIn {
    from { opacity: 0; transform: translateX(-5px); }
    to { opacity: 1; transform: translateX(0); }
}
</style>