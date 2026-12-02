<script setup>
import AppLayoutLanding from '@/Layouts/AppLayoutLanding.vue';
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import { computed, onMounted } from 'vue';
import { useCart } from '@/Composables/useCart';

const props = defineProps({
    mercadoPagoConfigured: { type: Boolean, default: false },
    gatewayEnabled: { type: Boolean, default: true },
});

const { items, itemCount, subtotal, total, clearCart } = useCart();

onMounted(() => {
    if (items.value.length === 0) {
        router.visit('/carrito');
    }
});

const form = useForm({
    customer_name: '',
    customer_phone: '',
    customer_email: '',
    street: '',
    exterior_number: '',
    interior_number: '',
    colonia: '',
    postal_code: '',
    city: '',
    state: '',
    notes: '',
    items: [],
});

const states = [
    'Aguascalientes', 'Baja California', 'Baja California Sur', 'Campeche', 'Chiapas', 'Chihuahua',
    'Ciudad de México', 'Coahuila', 'Colima', 'Durango', 'Estado de México', 'Guanajuato',
    'Guerrero', 'Hidalgo', 'Jalisco', 'Michoacán', 'Morelos', 'Nayarit', 'Nuevo León', 'Oaxaca',
    'Puebla', 'Querétaro', 'Quintana Roo', 'San Luis Potosí', 'Sinaloa', 'Sonora', 'Tabasco',
    'Tamaulipas', 'Tlaxcala', 'Veracruz', 'Yucatán', 'Zacatecas',
];

const amount = (value) =>
    new Intl.NumberFormat('es-MX', { style: 'currency', currency: 'MXN' }).format(Number(value) || 0);

const canPay = computed(
    () => items.value.length > 0 && (props.gatewayEnabled ? props.mercadoPagoConfigured : true) && !form.processing
);

const submit = () => {
    if (!canPay.value) return;

    form.items = items.value.map((item) => ({ id: item.id, quantity: item.quantity }));

    form.post(route('checkout.store'), {
        preserveScroll: true,
        onSuccess: () => clearCart(),
        onError: () => window.scrollTo({ top: 0, behavior: 'smooth' }),
    });
};

const inputClass = (field) =>
    `w-full rounded-xl border bg-white px-4 py-3 text-slate-700 outline-none transition-colors focus:ring-2 ${
        form.errors[field]
            ? 'border-red-300 focus:border-red-400 focus:ring-red-100'
            : 'border-slate-200 focus:border-[#4cc9f0] focus:ring-[#4cc9f0]/20'
    }`;
</script>

<template>
    <AppLayoutLanding>
        <Head title="Finalizar compra" />

        <div class="min-h-screen bg-slate-50 pb-20">
            <div class="relative bg-[#2f4b59] pt-32 pb-16 md:pt-40 md:pb-20 rounded-b-[50px] shadow-2xl overflow-hidden">
                <div class="absolute bottom-[-20%] right-[-10%] w-[420px] h-[420px] bg-[#4cc9f0] opacity-10 blur-[120px] rounded-full"></div>
                <div class="relative z-10 max-w-6xl mx-auto px-6">
                    <p class="text-[#4cc9f0] font-bold tracking-widest uppercase text-sm mb-3">Pago seguro</p>
                    <h1 class="text-4xl md:text-5xl font-extrabold text-white">Datos de entrega</h1>
                    <p class="text-slate-300 mt-4 max-w-2xl">
                        Completa tus datos y te llevaremos a Mercado Pago para finalizar el pago.
                    </p>
                </div>
            </div>

            <div class="max-w-6xl mx-auto px-6 -mt-10 relative z-10">
                <div v-if="gatewayEnabled && !mercadoPagoConfigured" class="mb-6 rounded-2xl border border-amber-200 bg-amber-50 p-4 text-sm text-amber-700">
                    <strong class="font-bold">Pasarela no configurada.</strong>
                    Agrega <code class="font-mono">MERCADOPAGO_ACCESS_TOKEN</code> en el archivo <code class="font-mono">.env</code> para habilitar el pago en línea.
                </div>

                <div v-if="!gatewayEnabled" class="mb-6 rounded-2xl border border-cyan-200 bg-cyan-50 p-4 text-sm text-cyan-700">
                    <strong class="font-bold">Modo desarrollo activo.</strong>
                    El pago se simulará sin contactar a Mercado Pago y el pedido se marcará como prueba.
                </div>

                <div v-if="form.errors.items" class="mb-6 rounded-2xl border border-red-200 bg-red-50 p-4 text-sm text-red-600">
                    {{ form.errors.items }}
                </div>
                <div v-if="form.errors.payment" class="mb-6 rounded-2xl border border-red-200 bg-red-50 p-4 text-sm text-red-600">
                    {{ form.errors.payment }}
                </div>

                <form class="grid grid-cols-1 lg:grid-cols-3 gap-8" @submit.prevent="submit">
                    <div class="lg:col-span-2 space-y-6">
                        <section class="bg-white rounded-2xl border border-slate-100 shadow-sm p-6">
                            <h2 class="text-xl font-bold text-[#2f4b59] mb-1">Contacto de quien recibe</h2>
                            <p class="text-sm text-slate-500 mb-5">El nombre y el teléfono son obligatorios.</p>

                            <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                                <div class="md:col-span-2">
                                    <label class="block text-sm font-semibold text-slate-600 mb-1">Nombre completo *</label>
                                    <input v-model="form.customer_name" type="text" autocomplete="name" :class="inputClass('customer_name')" placeholder="Nombre de la persona que recibe" />
                                    <p v-if="form.errors.customer_name" class="text-xs text-red-500 mt-1">{{ form.errors.customer_name }}</p>
                                </div>

                                <div>
                                    <label class="block text-sm font-semibold text-slate-600 mb-1">Teléfono *</label>
                                    <input v-model="form.customer_phone" type="tel" autocomplete="tel" :class="inputClass('customer_phone')" placeholder="33 1234 5678" />
                                    <p v-if="form.errors.customer_phone" class="text-xs text-red-500 mt-1">{{ form.errors.customer_phone }}</p>
                                </div>

                                <div>
                                    <label class="block text-sm font-semibold text-slate-600 mb-1">Correo electrónico <span class="text-slate-400 font-normal">(opcional)</span></label>
                                    <input v-model="form.customer_email" type="email" autocomplete="email" :class="inputClass('customer_email')" placeholder="correo@ejemplo.com" />
                                    <p v-if="form.errors.customer_email" class="text-xs text-red-500 mt-1">{{ form.errors.customer_email }}</p>
                                </div>
                            </div>
                        </section>

                        <section class="bg-white rounded-2xl border border-slate-100 shadow-sm p-6">
                            <h2 class="text-xl font-bold text-[#2f4b59] mb-1">Domicilio de entrega</h2>
                            <p class="text-sm text-slate-500 mb-5">Indica los datos completos para poder enviar tu pedido.</p>

                            <div class="grid grid-cols-1 md:grid-cols-6 gap-4">
                                <div class="md:col-span-4">
                                    <label class="block text-sm font-semibold text-slate-600 mb-1">Calle *</label>
                                    <input v-model="form.street" type="text" autocomplete="address-line1" :class="inputClass('street')" placeholder="Nombre de la calle" />
                                    <p v-if="form.errors.street" class="text-xs text-red-500 mt-1">{{ form.errors.street }}</p>
                                </div>

                                <div class="md:col-span-1">
                                    <label class="block text-sm font-semibold text-slate-600 mb-1">Núm. ext. *</label>
                                    <input v-model="form.exterior_number" type="text" :class="inputClass('exterior_number')" placeholder="123" />
                                    <p v-if="form.errors.exterior_number" class="text-xs text-red-500 mt-1">{{ form.errors.exterior_number }}</p>
                                </div>

                                <div class="md:col-span-1">
                                    <label class="block text-sm font-semibold text-slate-600 mb-1">Núm. int.</label>
                                    <input v-model="form.interior_number" type="text" :class="inputClass('interior_number')" placeholder="A" />
                                    <p v-if="form.errors.interior_number" class="text-xs text-red-500 mt-1">{{ form.errors.interior_number }}</p>
                                </div>

                                <div class="md:col-span-3">
                                    <label class="block text-sm font-semibold text-slate-600 mb-1">Colonia *</label>
                                    <input v-model="form.colonia" type="text" :class="inputClass('colonia')" placeholder="Colonia o fraccionamiento" />
                                    <p v-if="form.errors.colonia" class="text-xs text-red-500 mt-1">{{ form.errors.colonia }}</p>
                                </div>

                                <div class="md:col-span-1">
                                    <label class="block text-sm font-semibold text-slate-600 mb-1">C.P. *</label>
                                    <input v-model="form.postal_code" type="text" autocomplete="postal-code" inputmode="numeric" maxlength="10" :class="inputClass('postal_code')" placeholder="44100" />
                                    <p v-if="form.errors.postal_code" class="text-xs text-red-500 mt-1">{{ form.errors.postal_code }}</p>
                                </div>

                                <div class="md:col-span-2">
                                    <label class="block text-sm font-semibold text-slate-600 mb-1">Ciudad *</label>
                                    <input v-model="form.city" type="text" autocomplete="address-level2" :class="inputClass('city')" placeholder="Ciudad" />
                                    <p v-if="form.errors.city" class="text-xs text-red-500 mt-1">{{ form.errors.city }}</p>
                                </div>

                                <div class="md:col-span-3">
                                    <label class="block text-sm font-semibold text-slate-600 mb-1">Estado *</label>
                                    <select v-model="form.state" :class="inputClass('state')">
                                        <option value="" disabled>Selecciona tu estado</option>
                                        <option v-for="stateName in states" :key="stateName" :value="stateName">{{ stateName }}</option>
                                    </select>
                                    <p v-if="form.errors.state" class="text-xs text-red-500 mt-1">{{ form.errors.state }}</p>
                                </div>

                                <div class="md:col-span-6">
                                    <label class="block text-sm font-semibold text-slate-600 mb-1">Referencias o notas <span class="text-slate-400 font-normal">(opcional)</span></label>
                                    <textarea v-model="form.notes" rows="3" :class="inputClass('notes')" placeholder="Entre calles, color de fachada, indicaciones para la entrega..."></textarea>
                                    <p v-if="form.errors.notes" class="text-xs text-red-500 mt-1">{{ form.errors.notes }}</p>
                                </div>
                            </div>
                        </section>

                        <Link href="/carrito" class="inline-flex items-center gap-2 text-sm font-semibold text-[#2f4b59] hover:text-[#4cc9f0]">
                            ← Volver al carrito
                        </Link>
                    </div>

                    <div class="lg:col-span-1">
                        <div class="bg-white rounded-2xl border border-slate-100 shadow-lg p-6 sticky top-28">
                            <h2 class="text-xl font-bold text-[#2f4b59] mb-4">Tu pedido</h2>

                            <div class="space-y-3 max-h-72 overflow-y-auto pr-1">
                                <div v-for="item in items" :key="item.id" class="flex gap-3 items-center">
                                    <div class="w-12 h-12 rounded-lg overflow-hidden bg-slate-100 shrink-0">
                                        <img v-if="item.image" :src="item.image" :alt="item.name" class="w-full h-full object-cover" />
                                    </div>
                                    <div class="flex-1 min-w-0">
                                        <p class="text-sm font-semibold text-slate-700 truncate">{{ item.name }}</p>
                                        <p class="text-xs text-slate-400">{{ item.quantity }} × {{ amount(item.price) }}</p>
                                    </div>
                                    <span class="text-sm font-bold text-[#2f4b59]">{{ amount(item.price * item.quantity) }}</span>
                                </div>
                            </div>

                            <div class="border-t border-slate-100 mt-4 pt-4 space-y-2 text-sm text-slate-600">
                                <div class="flex justify-between">
                                    <span>Productos ({{ itemCount }})</span>
                                    <span class="font-semibold">{{ amount(subtotal) }}</span>
                                </div>
                                <div class="flex justify-between">
                                    <span>Envío</span>
                                    <span class="font-semibold">Por cotizar</span>
                                </div>
                            </div>

                            <div class="border-t border-slate-100 mt-4 pt-4 flex justify-between items-end">
                                <span class="text-slate-500 text-sm">Total</span>
                                <span class="text-2xl font-extrabold text-[#2f4b59]">{{ amount(total) }}</span>
                            </div>

                            <button
                                type="submit"
                                class="w-full mt-6 py-3.5 rounded-xl font-bold text-white transition-colors flex items-center justify-center gap-2"
                                :class="canPay ? 'bg-green-500 hover:bg-green-600 shadow-lg shadow-green-500/20' : 'bg-slate-300 cursor-not-allowed'"
                                :disabled="!canPay"
                            >
                                <svg v-if="!form.processing" class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 10h18M7 15h1m4 0h1m-7 4h12a3 3 0 003-3V8a3 3 0 00-3-3H6a3 3 0 00-3 3v8a3 3 0 003 3z" /></svg>
                                <svg v-else class="w-5 h-5 animate-spin" fill="none" viewBox="0 0 24 24"><circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle><path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v8H4z"></path></svg>
                                {{ form.processing ? 'Procesando…' : (gatewayEnabled ? 'Pagar con Mercado Pago' : 'Pagar (modo desarrollo)') }}
                            </button>

                            <p class="text-xs text-slate-400 mt-3 text-center">
                                {{ gatewayEnabled
                                    ? 'Serás redirigido a Mercado Pago para completar el pago de forma segura.'
                                    : 'Se simulará un pago aprobado y verás la confirmación de inmediato.' }}
                            </p>
                        </div>
                    </div>
                </form>
            </div>
        </div>
    </AppLayoutLanding>
</template>
