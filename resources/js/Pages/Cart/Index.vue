<script setup>
import AppLayoutLanding from '@/Layouts/AppLayoutLanding.vue';
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import { computed } from 'vue';
import { createDiscreteApi } from 'naive-ui';
import { useCart } from '@/Composables/useCart';

const page = usePage();
const onlinePaymentsEnabled = computed(() => !!page.props.onlinePaymentsEnabled);

const { dialog } = createDiscreteApi(['dialog']);

const { items, itemCount, subtotal, total, updateQuantity, removeItem, clearCart } = useCart();

const formatCurrency = (amount) =>
    new Intl.NumberFormat('es-MX', { style: 'currency', currency: 'MXN' }).format(Number(amount) || 0);

const goToCheckout = () => {
    if (items.value.length === 0 || !onlinePaymentsEnabled.value) return;
    router.visit('/checkout');
};

const confirmClearCart = () => {
    if (items.value.length === 0) return;

    dialog.warning({
        title: 'Vaciar carrito',
        content: '¿Seguro que deseas quitar todos los productos del carrito? Esta acción no se puede deshacer.',
        positiveText: 'Sí, vaciar carrito',
        negativeText: 'Cancelar',
        onPositiveClick: () => clearCart(),
    });
};
</script>

<template>
    <AppLayoutLanding>
        <Head title="Carrito" />

        <div class="min-h-screen bg-slate-50 pb-20">
            <div class="relative bg-[#2f4b59] pt-32 pb-16 md:pt-40 md:pb-20 rounded-b-[50px] shadow-2xl overflow-hidden">
                <div class="absolute top-[-10%] left-[-10%] w-[420px] h-[420px] bg-[#4cc9f0] opacity-10 blur-[120px] rounded-full"></div>
                <div class="relative z-10 max-w-6xl mx-auto px-6">
                    <p class="text-[#4cc9f0] font-bold tracking-widest uppercase text-sm mb-3">Tu selección</p>
                    <h1 class="text-4xl md:text-5xl font-extrabold text-white">Carrito de compras</h1>
                    <p class="text-slate-300 mt-4 max-w-2xl">
                        Revisa los productos, ajusta cantidades y continúa con el pago en línea.
                    </p>
                </div>
            </div>

            <div class="max-w-6xl mx-auto px-6 -mt-10 relative z-10">
                <div v-if="items.length === 0" class="bg-white rounded-3xl p-12 text-center shadow-lg border border-slate-100">
                    <div class="inline-flex p-4 bg-slate-100 rounded-full text-slate-400 mb-4">
                        <svg class="w-10 h-10" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 3h2l.4 2M7 13h10l4-8H5.4M7 13L5.4 5M7 13l-2.293 2.293c-.63.63-.184 1.707.707 1.707H17m0 0a2 2 0 100 4 2 2 0 000-4zm-8 2a2 2 0 11-4 0 2 2 0 014 0z" />
                        </svg>
                    </div>
                    <h2 class="text-2xl font-bold text-slate-700">Tu carrito está vacío</h2>
                    <p class="text-slate-500 mt-2 mb-6">Agrega productos desde el catálogo para comenzar.</p>
                    <Link href="/productos" class="inline-flex items-center gap-2 px-6 py-3 rounded-xl bg-[#2f4b59] text-white font-bold hover:bg-[#3e6070] transition-colors">
                        Ver productos
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5l7 7-7 7" /></svg>
                    </Link>
                </div>

                <div v-else class="grid grid-cols-1 lg:grid-cols-3 gap-8">
                    <div class="lg:col-span-2 space-y-4">
                        <div
                            v-for="item in items"
                            :key="item.id"
                            class="bg-white rounded-2xl border border-slate-100 shadow-sm p-4 flex gap-4"
                        >
                            <div class="w-24 h-24 rounded-xl overflow-hidden bg-slate-100 shrink-0">
                                <img v-if="item.image" :src="item.image" :alt="item.name" class="w-full h-full object-cover" />
                                <div v-else class="w-full h-full flex items-center justify-center text-slate-300">
                                    <svg class="w-8 h-8" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M4 16l4.586-4.586a2 2 0 012.828 0L16 16m-2-2l1.586-1.586a2 2 0 012.828 0L20 14M6 20h12a2 2 0 002-2V6a2 2 0 00-2-2H6a2 2 0 00-2 2v12a2 2 0 002 2z" /></svg>
                                </div>
                            </div>

                            <div class="flex-1 min-w-0">
                                <p class="text-xs font-mono text-slate-400 uppercase">{{ item.sku || 'SKU-GEN' }}</p>
                                <h3 class="text-lg font-bold text-[#2f4b59] leading-tight truncate">{{ item.name }}</h3>
                                <p class="text-sm text-slate-500">{{ formatCurrency(item.price) }} c/u</p>

                                <div class="flex items-center gap-4 mt-3">
                                    <div class="flex items-center border border-slate-200 rounded-lg overflow-hidden">
                                        <button
                                            type="button"
                                            class="w-8 h-8 flex items-center justify-center text-slate-500 hover:bg-slate-100"
                                            @click="updateQuantity(item.id, item.quantity - 1)"
                                        >−</button>
                                        <span class="w-10 text-center font-semibold text-slate-700">{{ item.quantity }}</span>
                                        <button
                                            type="button"
                                            class="w-8 h-8 flex items-center justify-center text-slate-500 hover:bg-slate-100"
                                            :disabled="item.stock && item.quantity >= item.stock"
                                            @click="updateQuantity(item.id, item.quantity + 1)"
                                        >+</button>
                                    </div>

                                    <button type="button" class="text-sm font-semibold text-red-500 hover:text-red-600" @click="removeItem(item.id)">
                                        Quitar
                                    </button>
                                </div>
                            </div>

                            <div class="text-right font-bold text-[#2f4b59] whitespace-nowrap">
                                {{ formatCurrency(item.price * item.quantity) }}
                            </div>
                        </div>

                        <div class="flex justify-between items-center pt-2">
                            <Link href="/productos" class="text-sm font-semibold text-[#2f4b59] hover:text-[#4cc9f0]">
                                ← Seguir comprando
                            </Link>
                            <button type="button" class="text-sm font-semibold text-slate-400 hover:text-red-500" @click="confirmClearCart">
                                Vaciar carrito
                            </button>
                        </div>
                    </div>

                    <div class="lg:col-span-1">
                        <div class="bg-white rounded-2xl border border-slate-100 shadow-lg p-6 sticky top-28">
                            <h2 class="text-xl font-bold text-[#2f4b59] mb-4">Resumen</h2>

                            <div class="space-y-3 text-sm text-slate-600">
                                <div class="flex justify-between">
                                    <span>Productos ({{ itemCount }})</span>
                                    <span class="font-semibold">{{ formatCurrency(subtotal) }}</span>
                                </div>
                                <div class="flex justify-between">
                                    <span>Envío</span>
                                    <span class="font-semibold">Por cotizar</span>
                                </div>
                            </div>

                            <div class="border-t border-slate-100 mt-4 pt-4 flex justify-between items-end">
                                <span class="text-slate-500 text-sm">Total</span>
                                <span class="text-2xl font-extrabold text-[#2f4b59]">{{ formatCurrency(total) }}</span>
                            </div>

                            <button
                                type="button"
                                class="w-full mt-6 py-3.5 rounded-xl font-bold text-white transition-colors flex items-center justify-center gap-2"
                                :class="onlinePaymentsEnabled ? 'bg-green-500 hover:bg-green-600 shadow-lg shadow-green-500/20' : 'bg-slate-300 cursor-not-allowed'"
                                :disabled="!onlinePaymentsEnabled"
                                @click="goToCheckout"
                            >
                                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z" /></svg>
                                Continuar con el pago
                            </button>

                            <p v-if="!onlinePaymentsEnabled" class="text-xs text-amber-600 bg-amber-50 rounded-lg p-3 mt-3">
                                Los pagos en línea están deshabilitados por el momento.
                            </p>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </AppLayoutLanding>
</template>
