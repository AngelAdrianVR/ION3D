<script setup>
import AppLayoutLanding from '@/Layouts/AppLayoutLanding.vue';
import { Head, Link } from '@inertiajs/vue3';
import { computed, onMounted } from 'vue';
import { useCart } from '@/Composables/useCart';

const props = defineProps({
    order: { type: Object, required: true },
});

const { clearCart } = useCart();

onMounted(() => {
    if (['paid', 'pending'].includes(props.order.status)) {
        clearCart();
    }

    window.scrollTo({ top: 0, left: 0, behavior: 'auto' });
    window.requestAnimationFrame(() => window.scrollTo({ top: 0, left: 0, behavior: 'auto' }));
});

const statusConfig = computed(() => {
    switch (props.order.status) {
        case 'paid':
            return {
                title: '¡Pago confirmado!',
                message: 'Tu pedido fue recibido y el pago se acreditó correctamente.',
                type: 'success',
            };
        case 'pending':
            return {
                title: 'Pago pendiente',
                message: 'Tu pedido fue registrado. Te avisaremos en cuanto Mercado Pago confirme el pago.',
                type: 'pending',
            };
        case 'failed':
        case 'cancelled':
            return {
                title: 'El pago no se completó',
                message: 'Puedes intentarlo de nuevo. Tu carrito sigue disponible.',
                type: 'error',
            };
        default:
            return {
                title: 'Pedido registrado',
                message: 'Estamos verificando el estado de tu pago.',
                type: 'pending',
            };
    }
});

const amount = (value) =>
    new Intl.NumberFormat('es-MX', { style: 'currency', currency: 'MXN' }).format(Number(value) || 0);

const paymentMethodLabel = computed(() => {
    if (props.order.mp_payment_method_id === 'oxxo' || props.order.payment_method === 'oxxo') {
        return 'OXXO';
    }

    if (props.order.mp_payment_method_id === 'clabe' || props.order.payment_method === 'transfer') {
        return 'Transferencia SPEI';
    }

    const labels = {
        card: 'Tarjeta',
        mercadopago: 'Mercado Pago',
        development: 'Pago simulado',
    };

    return labels[props.order.payment_method] || 'Mercado Pago';
});

const isOxxoPayment = computed(() =>
    props.order.mp_payment_method_id === 'oxxo' || props.order.payment_method === 'oxxo'
);

const address = computed(() => {
    const a = props.order.shipping_address || {};

    return [
        [a.street, a.exterior_number].filter(Boolean).join(' '),
        a.interior_number ? `Int. ${a.interior_number}` : null,
        a.colonia,
        [a.city, a.state].filter(Boolean).join(', '),
        a.postal_code ? `C.P. ${a.postal_code}` : null,
    ]
        .filter(Boolean)
        .join(', ');
});

const confettiColors = ['#fde68a', '#a7f3d0', '#bae6fd', '#fbcfe8', '#ddd6fe'];

const fulfillmentSteps = [
    { key: 'payment_received', label: 'Pago recibido' },
    { key: 'in_process', label: 'En proceso' },
    { key: 'ready', label: 'Producto listo' },
    { key: 'shipped', label: 'Enviado' },
    { key: 'delivered', label: 'Entregado' },
];

const currentFulfillmentIndex = computed(() => {
    const index = fulfillmentSteps.findIndex((step) => step.key === props.order.fulfillment_status);

    return index === -1 ? 0 : index;
});
</script>

<template>
    <AppLayoutLanding>
        <Head title="Resultado del pago" />

        <div class="min-h-screen bg-slate-50 pb-20">
            <!-- HERO: PAGO EXITOSO -->
            <div v-if="order.status === 'paid'" class="relative overflow-hidden bg-gradient-to-br from-emerald-500 via-teal-500 to-cyan-500 pt-32 pb-20 md:pt-40 md:pb-24 rounded-b-[50px] shadow-2xl">
                <div class="absolute inset-0 pointer-events-none">
                    <div class="absolute -top-24 -left-24 w-96 h-96 bg-white/20 rounded-full blur-3xl"></div>
                    <div class="absolute bottom-0 right-0 w-[420px] h-[420px] bg-cyan-300/20 rounded-full blur-3xl"></div>
                    <div class="confetti-layer">
                        <span
                            v-for="n in 18"
                            :key="n"
                            class="confetti"
                            :style="{ '--i': n, backgroundColor: confettiColors[n % confettiColors.length] }"
                        ></span>
                    </div>
                </div>

                <div class="relative z-10 max-w-4xl mx-auto px-6 text-center">
                    <div class="relative mx-auto mb-7 w-28 h-28">
                        <span class="absolute inset-0 rounded-full bg-white/30 animate-ping-slow"></span>
                        <div class="relative w-28 h-28 rounded-full bg-white shadow-2xl flex items-center justify-center">
                            <svg viewBox="0 0 52 52" class="w-16 h-16">
                                <circle cx="26" cy="26" r="24" fill="none" stroke="#10b981" stroke-width="3" class="check-circle" />
                                <path d="M14 27l8 8 16-16" fill="none" stroke="#10b981" stroke-width="4" stroke-linecap="round" stroke-linejoin="round" class="check-path" />
                            </svg>
                        </div>
                    </div>

                    <p class="text-white/80 font-bold tracking-[0.25em] uppercase text-xs mb-3">Pago confirmado</p>
                    <h1 class="text-3xl md:text-5xl font-extrabold text-white">¡Pago realizado con éxito!</h1>
                    <p class="text-white/90 mt-4 text-base md:text-lg max-w-2xl mx-auto">
                        Tu pedido se pagó correctamente. Te notificaremos cuando tus productos estén listos.
                    </p>

                    <div v-if="order.is_test" class="mt-5 inline-flex items-center gap-2 px-3 py-1.5 rounded-full bg-white/15 border border-white/30 text-white text-xs font-bold backdrop-blur-sm">
                        <span class="w-1.5 h-1.5 rounded-full bg-amber-300"></span>
                        Pedido de prueba
                    </div>
                </div>
            </div>

            <!-- HERO: PENDIENTE / FALLIDO -->
            <div v-else class="relative bg-[#2f4b59] pt-32 pb-16 md:pt-40 md:pb-20 rounded-b-[50px] shadow-2xl overflow-hidden">
                <div class="absolute top-[-10%] right-[-10%] w-[420px] h-[420px] bg-[#4cc9f0] opacity-10 blur-[120px] rounded-full"></div>
                <div class="relative z-10 max-w-4xl mx-auto px-6 text-center">
                    <p class="text-[#4cc9f0] font-bold tracking-widest uppercase text-sm mb-3">Pedido en línea</p>
                    <h1 class="text-3xl md:text-4xl font-extrabold text-white">{{ statusConfig.title }}</h1>
                    <p class="text-slate-300 mt-4">{{ statusConfig.message }}</p>
                </div>
            </div>

            <div class="max-w-4xl mx-auto px-6 -mt-10 relative z-10">
                <div class="bg-white rounded-3xl border border-slate-100 shadow-xl overflow-hidden">
                    <div
                        class="p-6 flex items-center gap-4 border-b border-slate-100"
                        :class="{
                            'bg-amber-50': order.status !== 'paid' && statusConfig.type === 'pending',
                            'bg-red-50': order.status !== 'paid' && statusConfig.type === 'error',
                        }"
                    >
                        <div
                            v-if="order.status !== 'paid'"
                            class="w-12 h-12 rounded-full flex items-center justify-center text-white shrink-0"
                            :class="{
                                'bg-amber-500': statusConfig.type === 'pending',
                                'bg-red-500': statusConfig.type === 'error',
                            }"
                        >
                            <svg v-if="statusConfig.type === 'pending'" class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z" /></svg>
                            <svg v-else class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M6 18L18 6M6 6l12 12" /></svg>
                        </div>

                        <div class="flex-1 min-w-0">
                            <p class="text-xs uppercase tracking-wider text-slate-500">Folio del pedido</p>
                            <p class="font-mono font-bold text-[#2f4b59] text-base break-all">#{{ order.folio || order.reference.slice(0, 8).toUpperCase() }}</p>
                        </div>

                        <span v-if="order.is_test" class="shrink-0 px-3 py-1 rounded-full bg-amber-100 text-amber-700 text-xs font-bold border border-amber-200">
                            Prueba
                        </span>
                    </div>

                    <div v-if="order.status === 'pending' && order.mp_ticket_url" class="border-b border-slate-100 bg-amber-50/70 p-6 md:p-8">
                        <div class="flex items-start gap-3">
                            <div class="flex h-11 w-11 shrink-0 items-center justify-center rounded-xl bg-amber-100 text-amber-700">
                                <svg class="h-5 w-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z" />
                                </svg>
                            </div>
                            <div class="min-w-0">
                                <h2 class="text-lg font-bold text-amber-900">
                                    {{ isOxxoPayment ? 'Ficha de pago OXXO' : 'Datos para transferencia SPEI' }}
                                </h2>
                                <p class="mt-1 text-sm text-amber-800">
                                    {{ isOxxoPayment
                                        ? 'Presenta esta ficha en cualquier OXXO para completar el pago. El pedido se confirmará cuando Mercado Pago reciba el pago.'
                                        : 'Realiza la transferencia con los datos de la ficha. El pedido se confirmará cuando Mercado Pago reciba la transferencia.' }}
                                </p>

                                <div v-if="order.mp_barcode" class="mt-3 rounded-xl border border-amber-200 bg-white p-3">
                                    <p class="text-[10px] font-bold uppercase tracking-wider text-slate-400">Código de barras</p>
                                    <p class="mt-1 break-all font-mono text-sm font-bold text-slate-700">{{ order.mp_barcode }}</p>
                                </div>

                                <a
                                    :href="order.mp_ticket_url"
                                    target="_blank"
                                    rel="noopener noreferrer"
                                    class="mt-4 inline-flex items-center gap-2 rounded-xl bg-amber-500 px-4 py-2.5 text-sm font-bold text-white transition-colors hover:bg-amber-600"
                                >
                                    <svg class="h-4 w-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 6H6a2 2 0 00-2 2v10a2 2 0 002 2h10a2 2 0 002-2v-4M14 4h6m0 0v6m0-6L10 14" />
                                    </svg>
                                    {{ isOxxoPayment ? 'Ver ficha de pago' : 'Ver instrucciones de transferencia' }}
                                </a>
                            </div>
                        </div>
                    </div>

                    <div class="p-6 md:p-8 grid grid-cols-1 md:grid-cols-2 gap-8">
                        <div>
                            <h2 class="text-sm font-bold text-slate-500 uppercase tracking-wider mb-3">Productos</h2>
                            <div class="space-y-3">
                                <div v-for="item in order.items" :key="item.id" class="flex gap-3 items-center">
                                    <div class="w-12 h-12 rounded-lg overflow-hidden bg-slate-100 shrink-0">
                                        <img v-if="item.image_url" :src="item.image_url" :alt="item.name" class="w-full h-full object-cover" />
                                    </div>
                                    <div class="flex-1 min-w-0">
                                        <p class="text-sm font-semibold text-slate-700 truncate">{{ item.name }}</p>
                                        <p class="text-xs text-slate-400">{{ item.quantity }} × {{ amount(item.unit_price) }}</p>
                                    </div>
                                    <span class="text-sm font-bold text-[#2f4b59]">{{ amount(item.unit_price * item.quantity) }}</span>
                                </div>
                            </div>

                            <div class="border-t border-slate-100 mt-4 pt-4 space-y-2 text-sm text-slate-600">
                                <div class="flex justify-between">
                                    <span>Subtotal</span>
                                    <span class="font-semibold">{{ amount(order.subtotal) }}</span>
                                </div>
                                <div v-if="Number(order.discount_total) > 0" class="flex justify-between text-emerald-600">
                                    <span>Descuento<span v-if="order.coupons?.length"> ({{ order.coupons.map((c) => c.code).join(', ') }})</span></span>
                                    <span class="font-bold">-{{ amount(order.discount_total) }}</span>
                                </div>
                            </div>

                            <div class="border-t border-slate-100 mt-4 pt-4 flex justify-between items-end">
                                <span class="text-slate-500 text-sm">Total</span>
                                <span class="text-xl font-extrabold text-[#2f4b59]">{{ amount(order.total) }}</span>
                            </div>

                            <p class="mt-3 text-xs text-slate-400">Método de pago: <span class="font-semibold text-slate-600">{{ paymentMethodLabel }}</span></p>
                        </div>

                        <div>
                            <h2 class="text-sm font-bold text-slate-500 uppercase tracking-wider mb-3">Entrega</h2>
                            <div class="bg-slate-50 rounded-2xl p-4 text-sm text-slate-600 space-y-1">
                                <p class="font-bold text-slate-800">{{ order.customer_name }}</p>
                                <p>{{ order.customer_phone }}</p>
                                <p v-if="order.customer_email">{{ order.customer_email }}</p>
                                <p class="pt-2">{{ address }}</p>
                                <p v-if="order.notes" class="pt-2 text-slate-500 italic">{{ order.notes }}</p>
                            </div>
                        </div>
                    </div>

                    <div v-if="order.status === 'paid'" class="px-6 md:px-8 pb-8">
                        <div class="rounded-2xl border border-slate-100 bg-slate-50 p-5">
                            <div class="flex items-center justify-between gap-3 mb-4">
                                <h2 class="text-sm font-bold text-slate-500 uppercase tracking-wider">Estado del pedido</h2>
                                <span class="text-xs font-bold text-emerald-600">{{ order.fulfillment_status_label || 'Pago recibido' }}</span>
                            </div>
                            <div class="grid grid-cols-5 gap-1">
                                <div v-for="(step, index) in fulfillmentSteps" :key="step.key" class="flex flex-col items-center text-center">
                                    <div
                                        class="w-7 h-7 rounded-full flex items-center justify-center text-[11px] font-bold transition-colors"
                                        :class="index <= currentFulfillmentIndex ? 'bg-emerald-500 text-white shadow-md shadow-emerald-500/20' : 'bg-slate-200 text-slate-400'"
                                    >
                                        <svg v-if="index < currentFulfillmentIndex" class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M5 13l4 4L19 7" />
                                        </svg>
                                        <span v-else>{{ index + 1 }}</span>
                                    </div>
                                    <p class="mt-1.5 text-[10px] leading-tight font-semibold" :class="index <= currentFulfillmentIndex ? 'text-emerald-700' : 'text-slate-400'">
                                        {{ step.label }}
                                    </p>
                                </div>
                            </div>
                        </div>
                    </div>

                    <div class="px-6 md:px-8 pb-8 flex flex-col sm:flex-row flex-wrap gap-3 justify-center">
                        <a
                            v-if="order.status === 'paid'"
                            :href="route('checkout.receipt', order.folio || order.reference)"
                            class="group inline-flex items-center justify-center gap-2 px-6 py-3 rounded-xl bg-gradient-to-r from-[#00b1ea] to-[#009ee3] text-white font-bold shadow-lg shadow-[#009ee3]/25 hover:shadow-xl hover:shadow-[#009ee3]/35 hover:-translate-y-0.5 transition-all"
                        >
                            <svg class="w-5 h-5 transition-transform group-hover:translate-y-0.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16v2a2 2 0 002 2h12a2 2 0 002-2v-2M7 10l5 5m0 0l5-5m-5 5V3" />
                            </svg>
                            Descargar comprobante
                        </a>
                        <Link href="/productos" class="px-6 py-3 rounded-xl bg-[#2f4b59] text-white font-bold text-center hover:bg-[#3e6070] transition-colors">
                            Seguir comprando
                        </Link>
                        <Link
                            :href="`/rastrear-pedido?q=${encodeURIComponent(order.folio || order.reference)}`"
                            class="px-6 py-3 rounded-xl border border-[#2f4b59]/20 bg-white text-[#2f4b59] font-bold text-center hover:bg-slate-50 transition-colors"
                        >
                            Rastrear mi pedido
                        </Link>
                        <Link v-if="statusConfig.type === 'error'" href="/carrito" class="px-6 py-3 rounded-xl bg-green-500 text-white font-bold text-center hover:bg-green-600 transition-colors">
                            Reintentar pago
                        </Link>
                    </div>
                </div>
            </div>
        </div>
    </AppLayoutLanding>
</template>

<style scoped>
.check-circle {
    stroke-dasharray: 151;
    stroke-dashoffset: 151;
    animation: draw-circle 0.9s ease-out forwards;
}

.check-path {
    stroke-dasharray: 40;
    stroke-dashoffset: 40;
    animation: draw-check 0.5s 0.55s ease-out forwards;
}

.animate-ping-slow {
    animation: ping-slow 2.4s cubic-bezier(0, 0, 0.2, 1) infinite;
}

.confetti-layer {
    position: absolute;
    inset: 0;
    overflow: hidden;
}

.confetti {
    position: absolute;
    top: -10%;
    left: calc((var(--i) - 1) * 5.6%);
    width: 7px;
    height: 13px;
    opacity: 0;
    border-radius: 2px;
    animation: confetti-fall 4s linear infinite;
    animation-delay: calc(var(--i) * -0.22s);
}

@keyframes draw-circle {
    to {
        stroke-dashoffset: 0;
    }
}

@keyframes draw-check {
    to {
        stroke-dashoffset: 0;
    }
}

@keyframes ping-slow {
    0% {
        transform: scale(1);
        opacity: 0.4;
    }
    70%,
    100% {
        transform: scale(1.45);
        opacity: 0;
    }
}

@keyframes confetti-fall {
    0% {
        transform: translateY(-20px) rotate(0deg);
        opacity: 0;
    }
    10% {
        opacity: 0.8;
    }
    100% {
        transform: translateY(360px) rotate(620deg);
        opacity: 0;
    }
}
</style>
