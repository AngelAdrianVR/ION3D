<script setup>
import AppLayoutLanding from '@/Layouts/AppLayoutLanding.vue';
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import { computed, onMounted, reactive, ref } from 'vue';
import { useCart } from '@/Composables/useCart';
import CardBrandLogo from '@/Components/MyComponents/CardBrandLogo.vue';

const props = defineProps({
    mercadoPagoConfigured: { type: Boolean, default: false },
    configurationError: { type: String, default: null },
    gatewayEnabled: { type: Boolean, default: true },
    sandbox: { type: Boolean, default: false },
    publicKey: { type: String, default: null },
    minimumAmount: { type: Number, default: 5 },
    maxCoupons: { type: Number, default: 1 },
    testCardsEnabled: { type: Boolean, default: false },
    testCards: { type: Array, default: () => [] },
});

const { items, itemCount, subtotal, total } = useCart();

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
    payment_method: 'card',
    card_token: '',
    payment_method_id: '',
    installments: 1,
    items: [],
    coupons: [],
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

const paymentMethod = ref('card');
const selectedTestCardId = ref(null);
const tokenizing = ref(false);
let mercadoPagoSdkPromise = null;

const card = reactive({
    number: '',
    holder: '',
    expiration: '',
    cvv: '',
    type: 'credit',
    installments: 1,
});

const paymentMethods = [
    { value: 'card', label: 'Tarjeta' },
    { value: 'oxxo', label: 'OXXO' },
    { value: 'transfer', label: 'Transferencia' },
];

const lastFour = (value) => String(value || '').replace(/\D/g, '').slice(-4);

const parseExpiration = () => {
    const match = String(card.expiration).trim().match(/^(\d{1,2})\s*\/\s*(\d{2}|\d{4})$/);

    if (!match) return null;

    const month = Number(match[1]);
    let year = Number(match[2]);

    if (month < 1 || month > 12) return null;

    if (year < 100) year += 2000;

    return { month, year };
};

const onCardNumberInput = (event) => {
    const digits = event.target.value.replace(/\D/g, '').slice(0, 19);
    card.number = digits.replace(/(.{4})/g, '$1 ').trim();
};

const onExpirationInput = (event) => {
    let digits = event.target.value.replace(/\D/g, '').slice(0, 4);

    if (digits.length >= 3) {
        digits = `${digits.slice(0, 2)}/${digits.slice(2)}`;
    }

    card.expiration = digits;
};

const onCardTypeChange = () => {
    if (card.type !== 'credit') {
        card.installments = 1;
    }
};

const loadMercadoPagoClient = async () => {
    if (!props.publicKey) {
        throw new Error('Falta la Public Key de prueba de Mercado Pago.');
    }

    if (typeof window.MercadoPago !== 'function') {
        if (!mercadoPagoSdkPromise) {
            mercadoPagoSdkPromise = new Promise((resolve, reject) => {
                const script = document.createElement('script');
                script.src = 'https://sdk.mercadopago.com/js/v2';
                script.async = true;
                script.onload = () => {
                    if (typeof window.MercadoPago === 'function') {
                        resolve();
                    } else {
                        reject(new Error('No se pudo inicializar el servicio seguro de Mercado Pago.'));
                    }
                };
                script.onerror = () => reject(new Error('No se pudo cargar el servicio seguro de Mercado Pago.'));
                document.head.appendChild(script);
            }).catch((error) => {
                mercadoPagoSdkPromise = null;
                throw error;
            });
        }

        await mercadoPagoSdkPromise;
    }

    if (typeof window.MercadoPago !== 'function') {
        throw new Error('No se pudo inicializar el servicio seguro de Mercado Pago.');
    }

    return new window.MercadoPago(props.publicKey, { locale: 'es-MX' });
};

const mercadopagoAllowsHttp = computed(() => {
    if (typeof window === 'undefined') return true;

    return window.location.protocol === 'https:' || /^TEST/.test(props.publicKey || '');
});

const mercadoPagoErrorMessage = (error) => {
    if (typeof error === 'string') {
        if (/ssl|secure connection/i.test(error)) {
            return 'Mercado Pago exige HTTPS para validar tarjetas. Abre el checkout por HTTPS (o usa un túnel) e inténtalo de nuevo.';
        }

        return error;
    }

    if (Array.isArray(error)) {
        const messages = error
            .map((item) => item?.description || item?.message)
            .filter(Boolean);

        if (messages.length) {
            return messages.join(' ');
        }
    }

    return error?.message || null;
};

const paymentMethodIdForCard = () => {
    const number = card.number.replace(/\D/g, '');
    let brand = null;

    if (/^4/.test(number)) {
        brand = 'visa';
    } else if (/^3[47]/.test(number)) {
        brand = 'amex';
    } else if (/^5[1-5]/.test(number) || /^2(2[2-9]|[3-6]|7[01]|720)/.test(number)) {
        brand = 'mastercard';
    }

    if (!brand) {
        throw new Error('La marca de tarjeta no es compatible. Usa Visa, Mastercard o American Express.');
    }

    if (brand === 'amex') return 'amex';
    if (card.type === 'debit') return brand === 'visa' ? 'debvisa' : 'debmaster';

    return brand === 'mastercard' ? 'master' : 'visa';
};

const applyTestCard = (testCard) => {
    const [month, year] = String(testCard.expiration).split('/');

    paymentMethod.value = 'card';
    selectedTestCardId.value = testCard.id;
    card.number = testCard.number_formatted || testCard.number;
    card.holder = testCard.holder_name;
    card.expiration = `${month}/${year}`;
    card.cvv = String(testCard.security_code);
    card.type = testCard.card_type;
    card.installments = 1;
    form.clearErrors([
        'card_number',
        'card_holder',
        'card_expiration_month',
        'card_expiration_year',
        'card_security_code',
    ]);
};

/* ------------------------------------------------------------------
 * Cupones de descuento
 * ------------------------------------------------------------------ */
const couponInput = ref('');
const appliedCoupons = ref([]);
const couponError = ref(null);
const couponMinimumError = ref(null);
const couponProcessing = ref(false);

const couponDiscount = computed(() =>
    appliedCoupons.value.reduce((sum, coupon) => sum + Number(coupon.discount || 0), 0)
);

const discountedTotal = computed(() =>
    Math.max(0, Number(total.value) - couponDiscount.value)
);

const minimumError = computed(() => {
    if (!props.gatewayEnabled) return null;

    if (discountedTotal.value < props.minimumAmount) {
        return `El monto mínimo para pagar en línea es de ${amount(props.minimumAmount)} MXN (mínimo de Mercado Pago).`;
    }

    return couponMinimumError.value;
});

const validateCoupons = async (codes) => {
    couponProcessing.value = true;
    couponError.value = null;

    try {
        const { data } = await window.axios.post(route('checkout.coupons.validate'), {
            codes,
            subtotal: Number(total.value),
        });

        appliedCoupons.value = data.coupons || [];
        couponMinimumError.value = data.minimum_error || null;
    } catch (error) {
        couponError.value = error.response?.data?.errors?.coupons?.[0]
            || error.response?.data?.message
            || 'El cupón no es válido.';
    } finally {
        couponProcessing.value = false;
    }
};

const applyCoupon = async () => {
    const code = couponInput.value.trim().toUpperCase();

    if (!code) return;

    if (appliedCoupons.value.some((coupon) => coupon.code === code)) {
        couponError.value = 'Ese cupón ya está aplicado.';

        return;
    }

    if (appliedCoupons.value.length >= props.maxCoupons) {
        couponError.value = `Solo puedes aplicar ${props.maxCoupons} cupón${props.maxCoupons === 1 ? '' : 'es'} por venta.`;

        return;
    }

    const codes = [...appliedCoupons.value.map((coupon) => coupon.code), code];

    await validateCoupons(codes);

    if (!couponError.value) {
        couponInput.value = '';
    }
};

const removeCoupon = async (code) => {
    const codes = appliedCoupons.value
        .filter((coupon) => coupon.code !== code)
        .map((coupon) => coupon.code);

    if (codes.length === 0) {
        appliedCoupons.value = [];
        couponMinimumError.value = null;
        couponError.value = null;

        return;
    }

    await validateCoupons(codes);
};

const scrollToFirstError = (errors) => {
    const firstKey = Object.keys(errors || {})[0];

    if (!firstKey) {
        window.scrollTo({ top: 0, behavior: 'smooth' });

        return;
    }

    const element = document.querySelector(`[data-field="${firstKey}"]`);

    if (!element) {
        window.scrollTo({ top: 0, behavior: 'smooth' });

        return;
    }

    element.scrollIntoView({ behavior: 'smooth', block: 'center' });
    window.setTimeout(() => element.focus?.({ preventScroll: true }), 450);
};

const canPay = computed(() => {
    if (items.value.length === 0 || form.processing || tokenizing.value) return false;
    if (!props.gatewayEnabled) return true;
    if (props.configurationError || !props.mercadoPagoConfigured) return false;
    if (minimumError.value) return false;

    if (props.sandbox) {
        if (!form.customer_email) return false;

        if (paymentMethod.value === 'card') {
            if (!mercadopagoAllowsHttp.value) return false;

            const expiration = parseExpiration();

            return card.number.replace(/\D/g, '').length >= 13
                && card.holder.trim().length > 0
                && expiration !== null
                && /^\d{3,4}$/.test(card.cvv);
        }
    }

    return true;
});

const submit = async () => {
    if (!canPay.value || tokenizing.value) return;

    form.clearErrors('payment');
    form.card_token = '';
    form.payment_method_id = '';
    form.items = items.value.map((item) => ({ id: item.id, quantity: item.quantity }));
    form.coupons = appliedCoupons.value.map((coupon) => coupon.code);

    if (props.sandbox && props.gatewayEnabled) {
        form.payment_method = paymentMethod.value;

        if (paymentMethod.value === 'card') {
            if (!mercadopagoAllowsHttp.value) {
                form.setError('payment', 'Mercado Pago exige HTTPS para validar tarjetas. Abre el checkout por HTTPS (o usa un túnel) e inténtalo de nuevo.');

                return;
            }

            const expiration = parseExpiration();

            if (!expiration) {
                form.setError('payment', 'La fecha de vencimiento de la tarjeta no es válida.');

                return;
            }

            form.installments = card.installments;

            tokenizing.value = true;

            try {
                const mercadoPago = await loadMercadoPagoClient();
                const cardToken = await mercadoPago.createCardToken({
                    cardNumber: card.number.replace(/\D/g, ''),
                    cardholderName: card.holder.trim(),
                    cardExpirationMonth: String(expiration.month),
                    cardExpirationYear: String(expiration.year),
                    securityCode: card.cvv,
                });

                if (!cardToken?.id) {
                    throw new Error('Mercado Pago no devolvió el token de la tarjeta.');
                }

                if (cardToken.live_mode === true) {
                    console.warn('Mercado Pago generó un token live_mode. Verifica que la Public Key sea la del selector Prueba.');
                }

                form.card_token = cardToken.id;
                form.payment_method_id = paymentMethodIdForCard();
            } catch (error) {
                form.setError('payment', mercadoPagoErrorMessage(error) || 'No se pudo validar la tarjeta con Mercado Pago.');

                return;
            } finally {
                tokenizing.value = false;
            }
        }
    }

    form.post(route('checkout.store'), {
        preserveScroll: true,
        onSuccess: () => {
            // El carrito se vacía únicamente cuando el pedido queda pagado o
            // pendiente (ver Checkout/Result.vue), para no perderlo si el pago
            // es rechazado.
            window.scrollTo({ top: 0, left: 0, behavior: 'auto' });
        },
        onError: (errors) => scrollToFirstError(errors),
    });
};

const inputClass = (field) =>
    `w-full rounded-xl border bg-white px-4 py-3 text-slate-700 outline-none transition-colors focus:ring-2 ${
        form.errors[field]
            ? 'border-red-300 focus:border-red-400 focus:ring-red-100'
            : 'border-slate-200 focus:border-[#4cc9f0] focus:ring-[#4cc9f0]/20'
    }`;

const cardInputClass = (field) =>
    `w-full rounded-xl border bg-white px-3.5 py-2.5 text-slate-700 outline-none transition-colors focus:ring-2 ${
        form.errors[field]
            ? 'border-red-300 focus:border-red-400 focus:ring-red-100'
            : 'border-slate-200 focus:border-[#4cc9f0] focus:ring-[#4cc9f0]/20'
    }`;

const heroSubtitle = computed(() =>
    props.sandbox
        ? 'Completa tus datos y elige cómo pagar. En sandbox no se realizan cobros reales.'
        : 'Completa tus datos y te llevaremos a Mercado Pago para finalizar el pago.'
);
</script>

<template>
    <AppLayoutLanding>
        <Head title="Finalizar compra" />

        <div class="min-h-screen bg-slate-50 pb-20">
            <div class="relative bg-[#2f4b59] pt-32 pb-16 md:pt-40 md:pb-20 rounded-b-[50px] shadow-2xl overflow-hidden">
                <div class="absolute bottom-[-20%] right-[-10%] w-[420px] h-[420px] bg-[#4cc9f0] opacity-10 blur-[120px] rounded-full"></div>
                <div class="relative z-10 max-w-6xl mx-auto px-6">
                    <div class="flex flex-wrap items-center gap-3 mb-3">
                        <p class="text-[#4cc9f0] font-bold tracking-widest uppercase text-sm">Pago seguro</p>
                        <span v-if="sandbox" class="rounded-full border border-[#4cc9f0]/40 bg-[#4cc9f0]/10 px-2.5 py-1 text-[10px] font-black uppercase tracking-[0.2em] text-[#4cc9f0]">
                            Sandbox
                        </span>
                    </div>
                    <h1 class="text-4xl md:text-5xl font-extrabold text-white">Datos de entrega</h1>
                    <p class="text-slate-300 mt-4 max-w-2xl">{{ heroSubtitle }}</p>
                </div>
            </div>

            <div class="max-w-6xl mx-auto px-6 -mt-10 relative z-10">
                <div v-if="configurationError" class="mb-6 rounded-2xl border border-amber-200 bg-amber-50 p-4 text-sm text-amber-700">
                    <strong class="font-bold">Configuración de la pasarela.</strong>
                    {{ configurationError }}
                </div>

                <div v-if="gatewayEnabled && !mercadoPagoConfigured && !configurationError" class="mb-6 rounded-2xl border border-amber-200 bg-amber-50 p-4 text-sm text-amber-700">
                    <strong class="font-bold">Pasarela no configurada.</strong>
                    Agrega las credenciales de Mercado Pago en <code class="font-mono">Configuración → developers → Pasarela de pago</code>.
                </div>

                <div v-if="!gatewayEnabled" class="mb-6 rounded-2xl border border-cyan-200 bg-cyan-50 p-4 text-sm text-cyan-700">
                    <strong class="font-bold">Modo desarrollo activo.</strong>
                    El pago se simulará sin contactar a Mercado Pago y el pedido se marcará como prueba.
                </div>

                <div v-if="form.errors.items" data-field="items" class="mb-6 rounded-2xl border border-red-200 bg-red-50 p-4 text-sm text-red-600">
                    {{ form.errors.items }}
                </div>
                <div v-if="form.errors.payment" data-field="payment" class="mb-6 rounded-2xl border border-red-200 bg-red-50 p-4 text-sm text-red-600">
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
                                    <input v-model="form.customer_name" data-field="customer_name" type="text" autocomplete="name" :class="inputClass('customer_name')" placeholder="Nombre de la persona que recibe" />
                                    <p v-if="form.errors.customer_name" class="text-xs text-red-500 mt-1">{{ form.errors.customer_name }}</p>
                                </div>

                                <div>
                                    <label class="block text-sm font-semibold text-slate-600 mb-1">Teléfono *</label>
                                    <input v-model="form.customer_phone" data-field="customer_phone" type="tel" autocomplete="tel" :class="inputClass('customer_phone')" placeholder="33 1234 5678" />
                                    <p v-if="form.errors.customer_phone" class="text-xs text-red-500 mt-1">{{ form.errors.customer_phone }}</p>
                                </div>

                                <div>
                                    <label class="block text-sm font-semibold text-slate-600 mb-1">
                                        Correo electrónico
                                        <span v-if="sandbox" class="text-red-400">*</span>
                                        <span v-else class="text-slate-400 font-normal">(opcional)</span>
                                    </label>
                                    <input v-model="form.customer_email" data-field="customer_email" type="email" autocomplete="email" :class="inputClass('customer_email')" placeholder="correo@ejemplo.com" />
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
                                    <input v-model="form.street" data-field="street" type="text" autocomplete="address-line1" :class="inputClass('street')" placeholder="Nombre de la calle" />
                                    <p v-if="form.errors.street" class="text-xs text-red-500 mt-1">{{ form.errors.street }}</p>
                                </div>

                                <div class="md:col-span-1">
                                    <label class="block text-sm font-semibold text-slate-600 mb-1">Núm. ext. *</label>
                                    <input v-model="form.exterior_number" data-field="exterior_number" type="text" :class="inputClass('exterior_number')" placeholder="123" />
                                    <p v-if="form.errors.exterior_number" class="text-xs text-red-500 mt-1">{{ form.errors.exterior_number }}</p>
                                </div>

                                <div class="md:col-span-1">
                                    <label class="block text-sm font-semibold text-slate-600 mb-1">Núm. int.</label>
                                    <input v-model="form.interior_number" data-field="interior_number" type="text" :class="inputClass('interior_number')" placeholder="A" />
                                    <p v-if="form.errors.interior_number" class="text-xs text-red-500 mt-1">{{ form.errors.interior_number }}</p>
                                </div>

                                <div class="md:col-span-3">
                                    <label class="block text-sm font-semibold text-slate-600 mb-1">Colonia *</label>
                                    <input v-model="form.colonia" data-field="colonia" type="text" :class="inputClass('colonia')" placeholder="Colonia o fraccionamiento" />
                                    <p v-if="form.errors.colonia" class="text-xs text-red-500 mt-1">{{ form.errors.colonia }}</p>
                                </div>

                                <div class="md:col-span-1">
                                    <label class="block text-sm font-semibold text-slate-600 mb-1">C.P. *</label>
                                    <input v-model="form.postal_code" data-field="postal_code" type="text" autocomplete="postal-code" inputmode="numeric" maxlength="10" :class="inputClass('postal_code')" placeholder="44100" />
                                    <p v-if="form.errors.postal_code" class="text-xs text-red-500 mt-1">{{ form.errors.postal_code }}</p>
                                </div>

                                <div class="md:col-span-2">
                                    <label class="block text-sm font-semibold text-slate-600 mb-1">Ciudad *</label>
                                    <input v-model="form.city" data-field="city" type="text" autocomplete="address-level2" :class="inputClass('city')" placeholder="Ciudad" />
                                    <p v-if="form.errors.city" class="text-xs text-red-500 mt-1">{{ form.errors.city }}</p>
                                </div>

                                <div class="md:col-span-3">
                                    <label class="block text-sm font-semibold text-slate-600 mb-1">Estado *</label>
                                    <select v-model="form.state" data-field="state" :class="inputClass('state')">
                                        <option value="" disabled>Selecciona tu estado</option>
                                        <option v-for="stateName in states" :key="stateName" :value="stateName">{{ stateName }}</option>
                                    </select>
                                    <p v-if="form.errors.state" class="text-xs text-red-500 mt-1">{{ form.errors.state }}</p>
                                </div>

                                <div class="md:col-span-6">
                                    <label class="block text-sm font-semibold text-slate-600 mb-1">Referencias o notas <span class="text-slate-400 font-normal">(opcional)</span></label>
                                    <textarea v-model="form.notes" data-field="notes" rows="3" :class="inputClass('notes')" placeholder="Entre calles, color de fachada, indicaciones para la entrega..."></textarea>
                                    <p v-if="form.errors.notes" class="text-xs text-red-500 mt-1">{{ form.errors.notes }}</p>
                                </div>
                            </div>
                        </section>

                        <!-- MÉTODO DE PAGO (SANDBOX) -->
                        <section v-if="sandbox && gatewayEnabled" class="bg-white rounded-2xl border border-slate-100 shadow-sm p-6">
                            <div class="flex flex-wrap items-start justify-between gap-3">
                                <div>
                                    <h2 class="text-xl font-bold text-[#2f4b59] mb-1">Método de pago</h2>
                                    <p class="text-sm text-slate-500">Pago de prueba: no se realizan cobros reales.</p>
                                </div>
                                <span class="rounded-full bg-amber-50 px-2.5 py-1 text-[10px] font-black uppercase tracking-wider text-amber-600 ring-1 ring-amber-200">
                                    Sandbox
                                </span>
                            </div>

                            <div class="mt-4 grid grid-cols-3 gap-2">
                                <button
                                    v-for="method in paymentMethods"
                                    :key="method.value"
                                    type="button"
                                    class="rounded-xl border px-2 py-2.5 text-xs font-bold transition-colors"
                                    :class="paymentMethod === method.value
                                        ? 'border-[#2f4b59] bg-[#2f4b59] text-white'
                                        : 'border-slate-200 bg-white text-slate-600 hover:border-[#4cc9f0]'"
                                    @click="paymentMethod = method.value"
                                >
                                    {{ method.label }}
                                </button>
                            </div>

                            <div v-if="paymentMethod === 'card'" class="mt-4">
                                <div v-if="!mercadopagoAllowsHttp" class="mb-4 rounded-xl border border-amber-200 bg-amber-50 p-3 text-xs text-amber-700">
                                    <strong class="font-bold">Mercado Pago requiere HTTPS para validar tarjetas.</strong>
                                    Estás abriendo el checkout por <code class="font-mono">http://</code>. Usa una URL HTTPS
                                    (por ejemplo, un túnel) o una Public Key que empiece con <code class="font-mono">TEST-</code>.
                                    OXXO y transferencia SPEI sí funcionan sin HTTPS.
                                </div>

                                <div v-if="testCards.length" class="mb-4">
                                    <p class="mb-2 text-[11px] font-bold uppercase tracking-wider text-slate-400">Tarjetas de prueba</p>
                                    <div class="flex flex-wrap gap-2">
                                        <button
                                            v-for="testCard in testCards"
                                            :key="testCard.id"
                                            type="button"
                                            class="inline-flex items-center gap-2 rounded-xl border px-2.5 py-2 text-left transition-colors"
                                            :class="selectedTestCardId === testCard.id
                                                ? 'border-[#4cc9f0] bg-[#4cc9f0]/10'
                                                : 'border-slate-200 bg-white hover:border-slate-300'"
                                            @click="applyTestCard(testCard)"
                                        >
                                            <CardBrandLogo :brand="testCard.brand" size="sm" class="text-slate-700" />
                                            <span class="flex flex-col leading-tight">
                                                <span class="text-[11px] font-bold text-slate-700">
                                                    {{ testCard.card_type_label }} ···· {{ lastFour(testCard.number) }}
                                                </span>
                                                <span class="text-[10px] font-semibold uppercase tracking-wide text-slate-400">
                                                    {{ testCard.status_label }}
                                                </span>
                                            </span>
                                        </button>
                                    </div>
                                    <p class="mt-1.5 text-[11px] text-slate-400">Selecciona una para llenar el formulario automáticamente. El titular define el resultado de la prueba.</p>
                                </div>

                                <div class="space-y-3">
                                    <div>
                                        <label class="block text-xs font-semibold text-slate-600 mb-1">Número de tarjeta *</label>
                                        <input
                                            :value="card.number"
                                            data-field="card_number"
                                            type="text"
                                            inputmode="numeric"
                                            autocomplete="cc-number"
                                            maxlength="23"
                                            :class="cardInputClass('card_number')"
                                            placeholder="0000 0000 0000 0000"
                                            @input="onCardNumberInput"
                                        />
                                        <p v-if="form.errors.card_number" class="text-xs text-red-500 mt-1">{{ form.errors.card_number }}</p>
                                    </div>

                                    <div>
                                        <label class="block text-xs font-semibold text-slate-600 mb-1">Titular *</label>
                                        <input
                                            v-model="card.holder"
                                            data-field="card_holder"
                                            type="text"
                                            autocomplete="cc-name"
                                            :class="cardInputClass('card_holder')"
                                            placeholder="Como aparece en la tarjeta"
                                            style="text-transform: uppercase;"
                                        />
                                        <p v-if="form.errors.card_holder" class="text-xs text-red-500 mt-1">{{ form.errors.card_holder }}</p>
                                    </div>

                                    <div class="grid grid-cols-2 gap-2">
                                        <div>
                                            <label class="block text-xs font-semibold text-slate-600 mb-1">Vence *</label>
                                            <input
                                                :value="card.expiration"
                                                data-field="card_expiration_month"
                                                type="text"
                                                inputmode="numeric"
                                                autocomplete="cc-exp"
                                                maxlength="5"
                                                :class="cardInputClass('card_expiration_month')"
                                                placeholder="MM/AA"
                                                @input="onExpirationInput"
                                            />
                                            <p v-if="form.errors.card_expiration_month || form.errors.card_expiration_year" class="text-xs text-red-500 mt-1">
                                                {{ form.errors.card_expiration_month || form.errors.card_expiration_year }}
                                            </p>
                                        </div>
                                        <div>
                                            <label class="block text-xs font-semibold text-slate-600 mb-1">CVV *</label>
                                            <input
                                                v-model="card.cvv"
                                                data-field="card_security_code"
                                                type="text"
                                                inputmode="numeric"
                                                autocomplete="cc-csc"
                                                maxlength="4"
                                                :class="cardInputClass('card_security_code')"
                                                placeholder="123"
                                            />
                                            <p v-if="form.errors.card_security_code" class="text-xs text-red-500 mt-1">{{ form.errors.card_security_code }}</p>
                                        </div>
                                    </div>

                                    <div class="grid gap-2" :class="card.type === 'credit' ? 'grid-cols-2' : 'grid-cols-1'">
                                        <div>
                                            <label class="block text-xs font-semibold text-slate-600 mb-1">Tipo de tarjeta *</label>
                                            <select v-model="card.type" data-field="card_type" :class="cardInputClass('card_type')" @change="onCardTypeChange">
                                                <option value="credit">Crédito</option>
                                                <option value="debit">Débito</option>
                                            </select>
                                        </div>
                                        <div v-if="card.type === 'credit'">
                                            <label class="block text-xs font-semibold text-slate-600 mb-1">
                                                Forma de pago
                                                <span class="font-normal text-slate-400">(opcional)</span>
                                            </label>
                                            <select v-model.number="card.installments" data-field="installments" :class="cardInputClass('installments')">
                                                <option :value="1">Un solo pago (al contado)</option>
                                                <option v-for="n in 11" :key="n + 1" :value="n + 1">{{ n + 1 }} meses</option>
                                            </select>
                                            <p v-if="form.errors.installments" class="text-xs text-red-500 mt-1">{{ form.errors.installments }}</p>
                                        </div>
                                        <div v-else class="flex items-end">
                                            <p class="rounded-lg bg-slate-50 px-2.5 py-2 text-[10px] leading-tight text-slate-400">
                                                Con débito el cobro se realiza en un solo pago.
                                            </p>
                                        </div>
                                    </div>

                                    <p class="text-[10px] text-slate-400">
                                        {{ card.type === 'credit'
                                            ? 'Los meses se aplican sólo si tu banco ofrece esa opción; elige «Un solo pago» para pagar al contado.'
                                            : 'Usa las tarjetas de prueba de Mercado Pago.' }}
                                    </p>
                                </div>
                            </div>

                            <div v-else-if="paymentMethod === 'oxxo'" class="mt-4 rounded-xl border border-amber-100 bg-amber-50 p-4 text-sm text-amber-700">
                                <p class="font-bold">Ficha de pago OXXO</p>
                                <p class="mt-1 text-xs">Al confirmar el pedido generaremos una ficha con código de barras para pagar en OXXO. El pedido quedará pendiente hasta que se confirme el pago.</p>
                            </div>

                            <div v-else class="mt-4 rounded-xl border border-cyan-100 bg-cyan-50 p-4 text-sm text-cyan-700">
                                <p class="font-bold">Transferencia bancaria (SPEI)</p>
                                <p class="mt-1 text-xs">Al confirmar el pedido generaremos los datos de transferencia. El pedido quedará pendiente hasta que se confirme el pago.</p>
                            </div>
                        </section>

                        <section v-else-if="gatewayEnabled" class="bg-white rounded-2xl border border-slate-100 shadow-sm p-6">
                            <div class="flex items-start gap-3">
                                <div class="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-[#2f4b59]/10 text-[#2f4b59]">
                                    <svg class="h-5 w-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 10h18M7 15h1m4 0h1m-7 4h12a3 3 0 003-3V8a3 3 0 00-3-3H6a3 3 0 00-3 3v8a3 3 0 003 3z" />
                                    </svg>
                                </div>
                                <div class="flex-1">
                                    <h2 class="text-lg font-bold text-[#2f4b59]">Pago con Mercado Pago</h2>
                                    <p class="mt-1 text-sm text-slate-500">
                                        Serás redirigido para pagar con tarjeta, OXXO o transferencia. Mercado Pago
                                        gestiona el guardado y la verificación de tarjetas de forma segura.
                                    </p>
                                    <div class="mt-3 flex flex-wrap items-center gap-2">
                                        <span class="flex h-7 w-11 items-center justify-center rounded-md bg-slate-900">
                                            <CardBrandLogo brand="visa" size="sm" />
                                        </span>
                                        <span class="flex h-7 w-11 items-center justify-center rounded-md bg-slate-900">
                                            <CardBrandLogo brand="mastercard" size="sm" />
                                        </span>
                                        <span class="flex h-7 w-11 items-center justify-center rounded-md bg-slate-900">
                                            <CardBrandLogo brand="amex" size="sm" />
                                        </span>
                                        <span class="rounded-md bg-amber-50 px-2 py-1 text-[10px] font-black text-amber-700 ring-1 ring-amber-200">OXXO</span>
                                        <span class="rounded-md bg-cyan-50 px-2 py-1 text-[10px] font-black text-cyan-700 ring-1 ring-cyan-200">SPEI</span>
                                    </div>
                                </div>
                            </div>
                        </section>

                        <Link href="/carrito" class="inline-flex items-center gap-2 text-sm font-semibold text-[#2f4b59] hover:text-[#4cc9f0]">
                            ← Volver al carrito
                        </Link>
                    </div>

                    <div class="lg:col-span-1">
                        <div class="bg-white rounded-2xl border border-slate-100 shadow-lg p-6 sticky top-24 max-h-[calc(100vh-7rem)] overflow-y-auto">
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
                                <div v-if="couponDiscount > 0" class="flex justify-between text-emerald-600">
                                    <span>Descuento</span>
                                    <span class="font-bold">-{{ amount(couponDiscount) }}</span>
                                </div>
                                <div class="flex justify-between">
                                    <span>Envío</span>
                                    <span class="font-semibold">Por cotizar</span>
                                </div>
                            </div>

                            <div class="border-t border-slate-100 mt-4 pt-4">
                                <div class="flex items-center justify-between">
                                    <p class="text-[11px] font-bold uppercase tracking-wider text-slate-400">Cupones de descuento</p>
                                    <span class="text-[10px] text-slate-400">Máx. {{ maxCoupons }}</span>
                                </div>

                                <div v-if="appliedCoupons.length" class="mt-2 space-y-2">
                                    <div
                                        v-for="coupon in appliedCoupons"
                                        :key="coupon.code"
                                        class="flex items-center justify-between gap-2 rounded-xl border border-emerald-100 bg-emerald-50 px-3 py-2"
                                    >
                                        <div class="min-w-0">
                                            <p class="truncate font-mono text-xs font-bold text-emerald-700">{{ coupon.code }}</p>
                                            <p class="text-[10px] text-emerald-600">{{ coupon.label }} · -{{ amount(coupon.discount) }}</p>
                                        </div>
                                        <button
                                            type="button"
                                            class="shrink-0 rounded-lg px-1.5 py-0.5 text-emerald-600 transition-colors hover:bg-emerald-100 hover:text-emerald-800"
                                            @click="removeCoupon(coupon.code)"
                                        >
                                            ✕
                                        </button>
                                    </div>
                                </div>

                                <div v-if="appliedCoupons.length < maxCoupons" class="mt-2 flex gap-2">
                                    <input
                                        v-model="couponInput"
                                        data-field="coupons"
                                        type="text"
                                        maxlength="50"
                                        autocomplete="off"
                                        class="min-w-0 flex-1 rounded-xl border border-slate-200 px-3 py-2 text-sm uppercase outline-none transition-colors focus:border-[#4cc9f0] focus:ring-2 focus:ring-[#4cc9f0]/20"
                                        placeholder="CÓDIGO"
                                        @keyup.enter.prevent="applyCoupon"
                                    />
                                    <button
                                        type="button"
                                        class="rounded-xl bg-slate-800 px-3 py-2 text-xs font-bold text-white transition-colors hover:bg-slate-900 disabled:cursor-not-allowed disabled:opacity-50"
                                        :disabled="couponProcessing || !couponInput.trim()"
                                        @click="applyCoupon"
                                    >
                                        {{ couponProcessing ? '…' : 'Aplicar' }}
                                    </button>
                                </div>

                                <p v-if="couponError" class="mt-1.5 text-[11px] text-red-500">{{ couponError }}</p>
                                <p v-if="form.errors.coupons" data-field="coupons" class="mt-1.5 text-[11px] text-red-500">{{ form.errors.coupons }}</p>
                                <p v-if="!appliedCoupons.length" class="mt-1.5 text-[10px] text-slate-400">
                                    Si tienes un cupón, ingrésalo aquí.
                                </p>
                            </div>

                            <div class="border-t border-slate-100 mt-4 pt-4 flex justify-between items-end">
                                <span class="text-slate-500 text-sm">Total</span>
                                <span class="text-2xl font-extrabold text-[#2f4b59]">{{ amount(discountedTotal) }}</span>
                            </div>

                            <div v-if="minimumError" class="mt-3 rounded-xl border border-amber-200 bg-amber-50 p-3 text-[11px] font-semibold text-amber-700">
                                {{ minimumError }}
                            </div>

                            <button
                                type="submit"
                                class="w-full mt-6 py-3.5 rounded-xl font-bold text-white transition-colors flex items-center justify-center gap-2"
                                :class="canPay ? 'bg-green-500 hover:bg-green-600 shadow-lg shadow-green-500/20' : 'bg-slate-300 cursor-not-allowed'"
                                :disabled="!canPay"
                            >
                                <svg v-if="!form.processing && !tokenizing" class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 10h18M7 15h1m4 0h1m-7 4h12a3 3 0 003-3V8a3 3 0 00-3-3H6a3 3 0 00-3 3v8a3 3 0 003 3z" /></svg>
                                <svg v-else class="w-5 h-5 animate-spin" fill="none" viewBox="0 0 24 24"><circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle><path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v8H4z"></path></svg>
                                {{ tokenizing
                                    ? 'Validando tarjeta…'
                                    : (form.processing
                                        ? 'Procesando…'
                                        : (!gatewayEnabled
                                            ? 'Pagar (modo desarrollo)'
                                            : (sandbox
                                                ? `Pagar ${amount(discountedTotal)}`
                                                : 'Pagar con Mercado Pago'))) }}
                            </button>

                            <p class="text-xs text-slate-400 mt-3 text-center">
                                {{ !gatewayEnabled
                                    ? 'Se simulará un pago aprobado y verás la confirmación de inmediato.'
                                    : (sandbox
                                        ? 'Pago de prueba: la tarjeta no se cobra realmente.'
                                        : 'Serás redirigido a Mercado Pago para completar el pago de forma segura.') }}
                            </p>

                            <div class="mt-4 rounded-xl border border-emerald-100 bg-emerald-50 p-3">
                                <div class="flex items-start gap-2">
                                    <svg class="mt-0.5 h-4 w-4 shrink-0 text-emerald-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m5.618-4.016A11.955 11.955 0 0112 2.944a11.955 11.955 0 01-8.618 3.04A12.02 12.02 0 003 9c0 5.591 3.824 10.29 9 11.622 5.176-1.332 9-6.03 9-11.622 0-1.042-.133-2.052-.382-3.016z" />
                                    </svg>
                                    <p class="text-[11px] leading-relaxed text-emerald-700">
                                        <strong class="font-bold">Pago protegido.</strong>
                                        <template v-if="sandbox">
                                            Usamos tarjetas de prueba. En producción, Mercado Pago captura los datos y gestiona las tarjetas guardadas con su verificación.
                                        </template>
                                        <template v-else>
                                            Mercado Pago tokeniza y protege tu tarjeta; NODO 3D nunca recibe ni almacena el número. Si inicias sesión con tu cuenta de Mercado Pago, podrás guardarla y reutilizarla.
                                        </template>
                                    </p>
                                </div>
                            </div>
                        </div>
                    </div>
                </form>
            </div>
        </div>
    </AppLayoutLanding>
</template>
