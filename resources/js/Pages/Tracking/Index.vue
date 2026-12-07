<script setup>
import AppLayoutLanding from '@/Layouts/AppLayoutLanding.vue';
import { Head, Link, useForm } from '@inertiajs/vue3';
import { computed } from 'vue';
import { format } from 'date-fns';

const props = defineProps({
    query: { type: String, default: '' },
    orders: { type: [Array, Object], default: () => [] },
    contact: { type: Object, required: true },
});

const form = useForm({ q: props.query ?? '' });

const search = () => {
    form.get(route('tracking.index'), {
        preserveState: true,
        preserveScroll: true,
    });
};

const paymentStatusMap = {
    paid: { label: 'Pagado', type: 'success' },
    pending: { label: 'Pendiente de pago', type: 'warning' },
    failed: { label: 'Pago fallido', type: 'error' },
    cancelled: { label: 'Cancelado', type: 'error' },
};

const fulfillmentSteps = [
    { key: 'payment_received', label: 'Pago recibido', column: 'payment_received_at' },
    { key: 'in_process', label: 'En proceso', column: 'in_process_at' },
    { key: 'ready', label: 'Producto listo', column: 'ready_at' },
    { key: 'shipped', label: 'Enviado', column: 'shipped_at' },
    { key: 'delivered', label: 'Entregado', column: 'delivered_at' },
];

const statusIndex = (order) => {
    if (!order?.fulfillment_status) {
        return order?.status === 'paid' ? 0 : -1;
    }

    return fulfillmentSteps.findIndex((step) => step.key === order.fulfillment_status);
};

const hasSearched = computed(() => (props.query ?? '').trim() !== '');
const orderList = computed(() => (Array.isArray(props.orders) ? props.orders : props.orders?.data ?? []));
const orderTotal = computed(() => (Array.isArray(props.orders) ? props.orders.length : props.orders?.total ?? 0));
const pagination = computed(() => (Array.isArray(props.orders) ? null : props.orders));

const amount = (value) =>
    new Intl.NumberFormat('es-MX', { style: 'currency', currency: 'MXN' }).format(Number(value) || 0);

const formatDate = (value) => {
    if (!value) return '—';

    try {
        return format(new Date(value), 'dd/MM/yyyy HH:mm');
    } catch {
        return value;
    }
};

const addressText = (address) => {
    if (!address) return '—';

    return [
        [address.street, address.exterior_number].filter(Boolean).join(' '),
        address.interior_number ? `Int. ${address.interior_number}` : null,
        address.colonia,
        [address.city, address.state].filter(Boolean).join(', '),
        address.postal_code ? `C.P. ${address.postal_code}` : null,
    ]
        .filter(Boolean)
        .join(', ');
};

const whatsappUrl = (order) =>
    `https://wa.me/${props.contact.whatsapp}?text=${encodeURIComponent(
        `Hola, quiero información sobre mi pedido #${order.folio || ''}.`
    )}`;

const mailtoUrl = (order) =>
    `mailto:${props.contact.email}?subject=${encodeURIComponent(`Pedido #${order.folio || ''}`)}`;

const printReceiptUrl = (order) => `${route('checkout.receipt', order.folio)}?inline=1`;

const statusTagClass = (type) => {
    switch (type) {
        case 'success':
            return 'bg-emerald-100 text-emerald-700 border-emerald-200';
        case 'warning':
            return 'bg-amber-100 text-amber-700 border-amber-200';
        case 'error':
            return 'bg-red-100 text-red-700 border-red-200';
        default:
            return 'bg-slate-100 text-slate-600 border-slate-200';
    }
};
</script>

<template>
    <AppLayoutLanding>
        <Head title="Rastrear pedido" />

        <div class="min-h-screen bg-slate-50 pb-20">
            <div class="relative bg-[#2f4b59] pt-32 pb-20 md:pt-40 md:pb-24 rounded-b-[50px] shadow-2xl overflow-hidden">
                <div class="absolute top-[-10%] left-[-10%] w-[420px] h-[420px] bg-[#4cc9f0] opacity-10 blur-[120px] rounded-full"></div>
                <div class="absolute bottom-[-20%] right-[-10%] w-[500px] h-[500px] bg-white opacity-5 blur-[100px] rounded-full"></div>

                <div class="relative z-10 max-w-4xl mx-auto px-6 text-center">
                    <p class="text-[#4cc9f0] font-bold tracking-widest uppercase text-sm mb-3">Seguimiento</p>
                    <h1 class="text-4xl md:text-5xl font-extrabold text-white">Rastrea tu pedido</h1>
                    <p class="text-slate-300 mt-4 max-w-2xl mx-auto">
                        Consulta el estado de tu compra con tu folio, número de teléfono o correo electrónico.
                    </p>
                </div>
            </div>

            <div class="max-w-4xl mx-auto px-6 -mt-12 relative z-10">
                <form class="bg-white rounded-3xl border border-slate-100 shadow-xl p-5 md:p-6" @submit.prevent="search">
                    <div class="flex flex-col md:flex-row gap-3">
                        <div class="relative flex-1">
                            <div class="absolute inset-y-0 left-4 flex items-center text-slate-400 pointer-events-none">
                                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z" />
                                </svg>
                            </div>
                            <input
                                v-model="form.q"
                                type="text"
                                class="w-full rounded-2xl border border-slate-200 bg-slate-50 pl-12 pr-4 py-3.5 text-slate-700 outline-none transition-colors focus:border-[#4cc9f0] focus:ring-2 focus:ring-[#4cc9f0]/20"
                                placeholder="Ej. 12345, 3312345678 o correo@ejemplo.com"
                            />
                        </div>
                        <button
                            type="submit"
                            class="px-6 py-3.5 rounded-2xl bg-[#2f4b59] text-white font-bold hover:bg-[#3e6070] transition-colors flex items-center justify-center gap-2 shadow-lg shadow-[#2f4b59]/20 disabled:opacity-60"
                            :disabled="form.processing"
                        >
                            <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z" />
                            </svg>
                            {{ form.processing ? 'Buscando…' : 'Rastrear pedido' }}
                        </button>
                    </div>
                    <p v-if="form.errors.q" class="text-xs text-red-500 mt-2">{{ form.errors.q }}</p>
                </form>
            </div>

            <div class="max-w-7xl mx-auto px-6 mt-10 space-y-6">
                <div v-if="!hasSearched" class="bg-white rounded-3xl border border-slate-100 shadow-sm p-8 md:p-10">
                    <div class="flex flex-col md:flex-row items-start gap-6">
                        <div class="w-14 h-14 rounded-2xl bg-[#2f4b59]/10 text-[#2f4b59] flex items-center justify-center shrink-0">
                            <svg class="w-7 h-7" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M20 7l-8-4-8 4m16 0l-8 4m8-4v10l-8 4m0-10L4 7m8 4v10M4 7v10l8 4" />
                            </svg>
                        </div>
                        <div>
                            <h2 class="text-xl font-bold text-slate-800">¿Cómo puedo rastrear mi pedido?</h2>
                            <p class="text-slate-500 mt-2">
                                Ingresa cualquiera de estos datos en el buscador:
                            </p>
                            <div class="grid grid-cols-1 sm:grid-cols-3 gap-3 mt-4">
                                <div class="rounded-2xl bg-slate-50 border border-slate-100 p-4">
                                    <p class="text-xs uppercase tracking-wider text-slate-400 font-bold">Folio</p>
                                    <p class="text-sm text-slate-600 mt-1">El número de 5 dígitos de tu confirmación.</p>
                                </div>
                                <div class="rounded-2xl bg-slate-50 border border-slate-100 p-4">
                                    <p class="text-xs uppercase tracking-wider text-slate-400 font-bold">Teléfono</p>
                                    <p class="text-sm text-slate-600 mt-1">El número que registraste al comprar.</p>
                                </div>
                                <div class="rounded-2xl bg-slate-50 border border-slate-100 p-4">
                                    <p class="text-xs uppercase tracking-wider text-slate-400 font-bold">Correo</p>
                                    <p class="text-sm text-slate-600 mt-1">El correo asociado a tu pedido.</p>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <div v-else-if="orderList.length === 0" class="bg-white rounded-3xl border border-slate-100 shadow-sm p-10 text-center">
                    <div class="inline-flex p-4 bg-slate-100 rounded-full text-slate-400 mb-4">
                        <svg class="w-8 h-8" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z" />
                        </svg>
                    </div>
                    <h2 class="text-xl font-bold text-slate-700">No encontramos pedidos</h2>
                    <p class="text-slate-500 mt-2">
                        Revisa que el folio, teléfono o correo estén escritos correctamente.
                    </p>
                </div>

                <div v-else class="space-y-6">
                    <div class="flex items-center justify-between gap-4">
                        <h2 class="text-xl font-bold text-slate-800">Resultados</h2>
                        <span class="text-sm text-slate-400">{{ orderTotal }} pedido(s)</span>
                    </div>

                    <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
                    <article v-for="order in orderList" :key="order.folio" class="bg-white rounded-3xl border border-slate-100 shadow-lg overflow-hidden">
                        <div class="p-6 border-b border-slate-100 flex items-start justify-between gap-4 flex-wrap">
                            <div>
                                <p class="text-xs uppercase tracking-wider text-slate-400">Folio</p>
                                <p class="font-mono text-xl font-extrabold text-[#2f4b59]">#{{ order.folio }}</p>
                                <p class="text-xs text-slate-400 mt-1">Realizado el {{ formatDate(order.created_at) }}</p>
                            </div>
                            <div class="flex items-center gap-2 flex-wrap">
                                <span
                                    v-if="order.is_test"
                                    class="px-3 py-1 rounded-full bg-amber-100 text-amber-700 text-xs font-bold border border-amber-200"
                                >
                                    Pedido de prueba
                                </span>
                                <span
                                    class="px-3 py-1 rounded-full text-xs font-bold border"
                                    :class="statusTagClass((paymentStatusMap[order.status] ?? {}).type)"
                                >
                                    {{ (paymentStatusMap[order.status] ?? {}).label ?? order.status }}
                                </span>
                                <span
                                    v-if="order.fulfillment_status_label"
                                    class="px-3 py-1 rounded-full bg-[#4cc9f0]/10 text-[#2f4b59] text-xs font-bold border border-[#4cc9f0]/30"
                                >
                                    {{ order.fulfillment_status_label }}
                                </span>
                            </div>
                        </div>

                        <div class="p-6 space-y-6">
                            <div v-if="order.status === 'paid'" class="rounded-2xl bg-slate-50 border border-slate-100 p-5">
                                <div class="flex items-center justify-between gap-3 mb-4">
                                    <h3 class="text-sm font-bold text-slate-500 uppercase tracking-wider">Estado del pedido</h3>
                                    <span class="text-xs font-bold text-emerald-600">{{ order.fulfillment_status_label || 'Pago recibido' }}</span>
                                </div>
                                <div class="grid grid-cols-5 gap-1">
                                    <div v-for="(step, index) in fulfillmentSteps" :key="step.key" class="flex flex-col items-center text-center">
                                        <div
                                            class="w-7 h-7 rounded-full flex items-center justify-center text-[11px] font-bold"
                                            :class="index <= statusIndex(order) ? 'bg-emerald-500 text-white shadow-md shadow-emerald-500/20' : 'bg-slate-200 text-slate-400'"
                                        >
                                            <svg v-if="index < statusIndex(order)" class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M5 13l4 4L19 7" />
                                            </svg>
                                            <span v-else>{{ index + 1 }}</span>
                                        </div>
                                        <p class="mt-1.5 text-[10px] leading-tight font-semibold" :class="index <= statusIndex(order) ? 'text-emerald-700' : 'text-slate-400'">
                                            {{ step.label }}
                                        </p>
                                        <p class="text-[9px] text-slate-400 mt-0.5">
                                            {{ order[step.column] ? formatDate(order[step.column]).slice(0, 10) : 'Pendiente' }}
                                        </p>
                                    </div>
                                </div>
                            </div>

                            <div class="rounded-2xl bg-amber-50 border border-amber-100 p-4 text-sm text-amber-800" v-else>
                                Tu pedido está registrado, pero el pago aún no se ha confirmado. En cuanto se reciba, podrás ver el avance de tu compra.
                            </div>

                            <div class="grid grid-cols-1 xl:grid-cols-2 gap-8">
                                <div>
                                    <h3 class="text-sm font-bold text-slate-500 uppercase tracking-wider mb-3">Productos</h3>
                                    <div class="space-y-3">
                                        <div v-for="item in order.items" :key="item.id" class="flex items-center gap-3">
                                            <div class="w-12 h-12 rounded-xl overflow-hidden bg-slate-100 shrink-0">
                                                <img v-if="item.image_url" :src="item.image_url" :alt="item.name" class="w-full h-full object-cover" />
                                            </div>
                                            <div class="flex-1 min-w-0">
                                                <p class="text-sm font-semibold text-slate-700 truncate">{{ item.name }}</p>
                                                <p class="text-xs text-slate-400">{{ item.quantity }} × {{ amount(item.unit_price) }}</p>
                                            </div>
                                            <span class="text-sm font-bold text-[#2f4b59]">{{ amount(item.unit_price * item.quantity) }}</span>
                                        </div>
                                    </div>
                                    <div class="border-t border-slate-100 mt-4 pt-4 flex justify-between items-end">
                                        <span class="text-sm text-slate-500">Total</span>
                                        <span class="text-xl font-extrabold text-[#2f4b59]">{{ amount(order.total) }}</span>
                                    </div>
                                </div>

                                <div>
                                    <h3 class="text-sm font-bold text-slate-500 uppercase tracking-wider mb-3">Entrega</h3>
                                    <div class="bg-slate-50 rounded-2xl p-4 text-sm text-slate-600 space-y-1">
                                        <p class="font-bold text-slate-800">{{ order.customer_name }}</p>
                                        <p>{{ order.customer_phone }}</p>
                                        <p v-if="order.customer_email">{{ order.customer_email }}</p>
                                        <p class="pt-2">{{ addressText(order.shipping_address) }}</p>
                                        <p v-if="order.notes" class="pt-2 text-slate-500 italic">{{ order.notes }}</p>
                                    </div>
                                </div>
                            </div>

                            <div
                                v-if="['paid', 'pending'].includes(order.status)"
                                class="flex flex-col-reverse sm:flex-row sm:items-center sm:justify-between gap-3"
                            >
                            </div>

                            <div class="border-t border-slate-100 pt-5">
                                <p class="text-sm font-bold text-slate-700 mb-3">¿Tienes dudas sobre este pedido?</p>
                                <div class="flex flex-wrap gap-2">
                                    <a :href="contact.phone_link" class="inline-flex items-center gap-2 px-4 py-2.5 rounded-xl bg-slate-100 text-slate-700 text-sm font-semibold hover:bg-slate-200 transition-colors">
                                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 5a2 2 0 012-2h3.28a1 1 0 01.948.684l1.498 4.493a1 1 0 01-.502 1.21l-2.257 1.13a11.042 11.042 0 005.516 5.516l1.13-2.257a1 1 0 011.21-.502l4.493 1.498a1 1 0 01.684.949V19a2 2 0 01-2 2h-1C9.716 21 3 14.284 3 6V5z" /></svg>
                                        Llamar
                                    </a>
                                    <a :href="mailtoUrl(order)" class="inline-flex items-center gap-2 px-4 py-2.5 rounded-xl bg-slate-100 text-slate-700 text-sm font-semibold hover:bg-slate-200 transition-colors">
                                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 8l7.89 5.26a2 2 0 002.22 0L21 8M5 19h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v10a2 2 0 002 2z" /></svg>
                                        Correo
                                    </a>
                                    <a :href="whatsappUrl(order)" target="_blank" rel="noopener noreferrer" class="inline-flex items-center gap-2 px-4 py-2.5 rounded-xl bg-green-500 text-white text-sm font-semibold hover:bg-green-600 transition-colors shadow-md shadow-green-500/20">
                                        <svg class="w-4 h-4" fill="currentColor" viewBox="0 0 24 24"><path d="M17.472 14.382c-.297-.149-1.758-.867-2.03-.967-.273-.099-.471-.148-.67.15-.197.297-.767.966-.94 1.164-.173.199-.347.223-.644.075-.297-.15-1.255-.463-2.39-1.475-.883-.788-1.48-1.761-1.653-2.059-.173-.297-.018-.458.13-.606.134-.133.298-.347.446-.52.149-.174.198-.298.298-.497.099-.198.05-.371-.025-.52-.075-.149-.669-1.612-.916-2.207-.242-.579-.487-.5-.669-.51-.173-.008-.371-.01-.57-.01-.198 0-.52.074-.792.372-.272.297-1.04 1.016-1.04 2.479 0 1.462 1.065 2.875 1.213 3.074.149.198 2.096 3.2 5.077 4.487.709.306 1.262.489 1.694.625.712.227 1.36.195 1.871.118.571-.085 1.758-.719 2.006-1.413.248-.694.248-1.289.173-1.413-.074-.124-.272-.198-.57-.347m-5.421 7.403h-.004a9.87 9.87 0 01-5.031-1.378l-.361-.214-3.741.982.998-3.648-.235-.374a9.86 9.86 0 01-1.51-5.26c.001-5.45 4.436-9.884 9.888-9.884 2.64 0 5.122 1.03 6.988 2.898a9.825 9.825 0 012.893 6.994c-.003 5.45-4.437 9.884-9.885 9.884m8.413-18.297A11.815 11.815 0 0012.05 0C5.495 0 .16 5.335.157 11.892c0 2.096.547 4.142 1.588 5.945L.057 24l6.305-1.654a11.882 11.882 0 005.683 1.448h.005c6.554 0 11.89-5.335 11.893-11.893a11.821 11.821 0 00-3.48-8.413z"/></svg>
                                        WhatsApp
                                    </a>
                                    <a
                                        v-if="['paid', 'pending'].includes(order.status)"
                                        :href="printReceiptUrl(order)"
                                        target="_blank"
                                        rel="noopener noreferrer"
                                        class="inline-flex items-center gap-2 px-4 py-2.5 rounded-xl bg-[#2f4b59] text-white text-sm font-semibold transition-colors hover:bg-[#3e6070]"
                                    >
                                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 9V2h12v7M6 18H4a2 2 0 01-2-2v-5a2 2 0 012-2h16a2 2 0 012 2v5a2 2 0 01-2 2h-2M6 14h12v8H6z" />
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M18 12h.01" />
                                        </svg>
                                        Imprimir
                                    </a>
                                </div>
                            </div>
                        </div>
                    </article>
                    </div>

                    <nav
                        v-if="pagination && pagination.last_page > 1"
                        class="flex items-center justify-between gap-4 rounded-2xl border border-slate-100 bg-white px-5 py-4 shadow-sm"
                        aria-label="Paginación de pedidos"
                    >
                        <Link
                            v-if="pagination.prev_page_url"
                            :href="pagination.prev_page_url"
                            preserve-state
                            preserve-scroll
                            class="rounded-xl border border-slate-200 px-4 py-2 text-sm font-semibold text-slate-700 transition-colors hover:bg-slate-50"
                        >
                            Anterior
                        </Link>
                        <span v-else class="rounded-xl border border-slate-100 px-4 py-2 text-sm font-semibold text-slate-300">
                            Anterior
                        </span>

                        <span class="text-sm font-semibold text-slate-500">
                            Página {{ pagination.current_page }} de {{ pagination.last_page }}
                        </span>

                        <Link
                            v-if="pagination.next_page_url"
                            :href="pagination.next_page_url"
                            preserve-state
                            preserve-scroll
                            class="rounded-xl border border-slate-200 px-4 py-2 text-sm font-semibold text-slate-700 transition-colors hover:bg-slate-50"
                        >
                            Siguiente
                        </Link>
                        <span v-else class="rounded-xl border border-slate-100 px-4 py-2 text-sm font-semibold text-slate-300">
                            Siguiente
                        </span>
                    </nav>
                </div>

                <div class="rounded-3xl bg-gradient-to-r from-[#2f4b59] to-[#1f333d] p-6 md:p-8 text-white shadow-xl">
                    <div class="flex flex-col md:flex-row md:items-center justify-between gap-6">
                        <div>
                            <h2 class="text-xl font-bold">¿Necesitas ayuda con tu pedido?</h2>
                            <p class="text-slate-300 text-sm mt-1">Nuestro equipo puede revisar el estado de tu compra contigo.</p>
                        </div>
                        <div class="flex flex-wrap gap-2">
                            <a :href="contact.phone_link" class="inline-flex items-center gap-2 px-4 py-2.5 rounded-xl bg-white/10 text-white text-sm font-semibold hover:bg-white/20 transition-colors">
                                {{ contact.phone }}
                            </a>
                            <a :href="`mailto:${contact.email}`" class="inline-flex items-center gap-2 px-4 py-2.5 rounded-xl bg-white/10 text-white text-sm font-semibold hover:bg-white/20 transition-colors">
                                {{ contact.email }}
                            </a>
                            <a :href="`https://wa.me/${contact.whatsapp}`" target="_blank" rel="noopener noreferrer" class="inline-flex items-center gap-2 px-4 py-2.5 rounded-xl bg-green-500 text-white text-sm font-semibold hover:bg-green-600 transition-colors">
                                WhatsApp
                            </a>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </AppLayoutLanding>
</template>
