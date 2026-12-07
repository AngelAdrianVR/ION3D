<script setup>
import { Link } from '@inertiajs/vue3';

defineProps({
    orders: {
        type: Array,
        default: () => [],
    },
    stats: {
        type: Object,
        default: () => ({}),
    },
});

const statusMap = {
    paid: { label: 'Pagado', classes: 'bg-green-100 text-green-700' },
    pending: { label: 'Pendiente', classes: 'bg-yellow-100 text-yellow-700' },
    failed: { label: 'Fallido', classes: 'bg-red-100 text-red-700' },
    cancelled: { label: 'Cancelado', classes: 'bg-red-100 text-red-700' },
};

const formatMoney = (amount) =>
    new Intl.NumberFormat('es-MX', { style: 'currency', currency: 'MXN' }).format(Number(amount) || 0);

const formatDate = (value) => {
    if (!value) return '—';

    try {
        return new Date(value).toLocaleString('es-MX', {
            day: '2-digit',
            month: 'short',
            hour: '2-digit',
            minute: '2-digit',
        });
    } catch {
        return value;
    }
};
</script>

<template>
    <div class="bg-white rounded-2xl shadow-[0_2px_10px_rgba(0,0,0,0.03)] border border-gray-100 overflow-hidden">
        <div class="p-6 border-b border-gray-50 flex flex-wrap items-center justify-between gap-3">
            <div class="flex items-center gap-3">
                <div class="flex h-10 w-10 items-center justify-center rounded-xl bg-[#2f4b59]/10 text-[#2f4b59]">
                    <svg class="h-5 w-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 3h2l.4 2M7 13h10l4-8H5.4M7 13L5.4 5M7 13l-2.293 2.293c-.63.63-.184 1.707.707 1.707H17m0 0a2 2 0 100 4 2 2 0 000-4zm-8 2a2 2 0 11-4 0 2 2 0 014 0z" />
                    </svg>
                </div>
                <div>
                    <h3 class="font-bold text-lg text-gray-900">Compras en línea</h3>
                    <p class="text-xs text-gray-400">Pedidos de la tienda: pagos, pendientes y ventas del mes.</p>
                </div>
            </div>
            <Link
                :href="route('online-orders.index')"
                class="text-sm font-semibold text-indigo-600 hover:text-indigo-800"
            >
                Ver todos los pedidos →
            </Link>
        </div>

        <div class="grid grid-cols-1 sm:grid-cols-3 gap-3 border-b border-gray-50 bg-gray-50/40 px-6 py-4">
            <div>
                <p class="text-xs font-semibold uppercase tracking-wider text-gray-400">Pedidos hoy</p>
                <p class="mt-1 text-xl font-extrabold text-gray-900">{{ stats.orders_today ?? 0 }}</p>
            </div>
            <div>
                <p class="text-xs font-semibold uppercase tracking-wider text-gray-400">Pendientes de pago</p>
                <p class="mt-1 text-xl font-extrabold text-amber-600">{{ stats.pending_payment ?? 0 }}</p>
            </div>
            <div>
                <p class="text-xs font-semibold uppercase tracking-wider text-gray-400">Ingresos online del mes</p>
                <p class="mt-1 text-xl font-extrabold text-emerald-600">{{ formatMoney(stats.paid_month) }}</p>
                <p class="text-[11px] text-gray-400">Hoy: {{ formatMoney(stats.paid_today) }}</p>
            </div>
        </div>

        <div class="overflow-x-auto">
            <table class="w-full">
                <thead class="bg-gray-50/50">
                    <tr>
                        <th class="text-left py-3.5 px-6 text-xs font-semibold text-gray-400 uppercase tracking-wider">Folio / Cliente</th>
                        <th class="text-left py-3.5 px-6 text-xs font-semibold text-gray-400 uppercase tracking-wider">Fecha</th>
                        <th class="text-left py-3.5 px-6 text-xs font-semibold text-gray-400 uppercase tracking-wider">Pago</th>
                        <th class="text-right py-3.5 px-6 text-xs font-semibold text-gray-400 uppercase tracking-wider">Total</th>
                        <th class="py-3.5 px-6"></th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-50">
                    <tr v-for="order in orders" :key="order.id" class="hover:bg-gray-50/50 transition">
                        <td class="py-4 px-6">
                            <Link
                                :href="route('online-orders.index', { order: order.id })"
                                class="flex flex-col group"
                            >
                                <span class="flex items-center gap-2">
                                    <span class="font-mono text-sm font-bold text-gray-900 group-hover:text-[#2f4b59]">
                                        #{{ order.folio || order.reference?.slice(0, 8).toUpperCase() }}
                                    </span>
                                    <span v-if="order.is_test" class="rounded-full bg-amber-100 px-2 py-0.5 text-[10px] font-bold text-amber-700">
                                        Prueba
                                    </span>
                                </span>
                                <span class="text-xs text-gray-500">{{ order.customer_name }}</span>
                            </Link>
                        </td>
                        <td class="py-4 px-6 text-sm text-gray-500">
                            {{ formatDate(order.paid_at || order.created_at) }}
                        </td>
                        <td class="py-4 px-6">
                            <span
                                :class="['px-3 py-1 text-xs font-semibold rounded-full', (statusMap[order.status] ?? {}).classes ?? 'bg-gray-100 text-gray-600']"
                            >
                                {{ (statusMap[order.status] ?? {}).label ?? order.status }}
                            </span>
                        </td>
                        <td class="py-4 px-6 text-right">
                            <span class="font-bold text-gray-900 text-sm">{{ formatMoney(order.total) }}</span>
                        </td>
                        <td class="py-4 px-6 text-right">
                            <Link
                                :href="route('online-orders.index', { order: order.id })"
                                class="inline-flex h-8 w-8 items-center justify-center rounded-lg text-gray-300 transition-colors hover:bg-gray-100 hover:text-gray-600"
                                title="Ver detalle del pedido"
                            >
                                <svg class="h-4 w-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5l7 7-7 7" />
                                </svg>
                            </Link>
                        </td>
                    </tr>
                    <tr v-if="orders.length === 0">
                        <td colspan="5" class="py-8 text-center text-gray-400 text-sm">
                            Aún no hay compras en línea registradas.
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>
    </div>
</template>
