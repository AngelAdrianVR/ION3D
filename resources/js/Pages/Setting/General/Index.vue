<script setup>
import { computed, reactive, ref, watch } from 'vue';
import { router, useForm, usePage } from '@inertiajs/vue3';
import AppLayout from '@/Layouts/AppLayout.vue';
import CardBrandLogo from '@/Components/MyComponents/CardBrandLogo.vue';
import {
    NCard,
    NSwitch,
    NAlert,
    NIcon,
    NModal,
    NTag,
    createDiscreteApi,
} from 'naive-ui';
import {
    CardOutline,
    TerminalOutline,
    AlertCircleOutline,
    EyeOutline,
    EyeOffOutline,
    LockClosedOutline,
    SaveOutline,
    AddOutline,
    CreateOutline,
    TrashOutline,
    KeyOutline,
    ShieldCheckmarkOutline,
} from '@vicons/ionicons5';
import { notification } from '@/Composables/useTimedNotification';

const props = defineProps({
    settings: { type: Object, required: true },
    gateway: { type: Object, required: true },
    testCards: { type: Array, default: () => [] },
});

const { dialog } = createDiscreteApi(['dialog']);

const page = usePage();
const canManage = computed(() => page.props.auth?.permissions?.includes('roles.index'));

const onlinePaymentsEnabled = ref(!!props.settings.online_payments_enabled);
const gatewayEnabled = ref(!!props.settings.payment_gateway_enabled);
const savingKey = ref(null);

const developerClicks = ref(0);
const showDeveloperSettings = ref(false);

const handleDeveloperClick = () => {
    developerClicks.value += 1;

    if (developerClicks.value >= 10 && !showDeveloperSettings.value) {
        showDeveloperSettings.value = true;
        notification.success({ content: 'Modo desarrollador desbloqueado' });
    }
};

const saveSetting = (key, value, rollback) => {
    savingKey.value = key;

    router.put(route('settings.general.update'), { [key]: value }, {
        preserveScroll: true,
        preserveState: true,
        onSuccess: () => notification.success({ content: 'Configuración actualizada' }),
        onError: () => {
            rollback();
            notification.error({ content: 'No se pudo guardar la configuración' });
        },
        onFinish: () => {
            if (savingKey.value === key) {
                savingKey.value = null;
            }
        },
    });
};

const handleOnlinePaymentsChange = (value) => {
    if (!canManage.value) return;

    const previous = onlinePaymentsEnabled.value;
    onlinePaymentsEnabled.value = value;
    saveSetting('online_payments_enabled', value, () => {
        onlinePaymentsEnabled.value = previous;
    });
};

const handleGatewayChange = (value) => {
    if (!canManage.value) return;

    const previous = gatewayEnabled.value;
    gatewayEnabled.value = value;
    saveSetting('payment_gateway_enabled', value, () => {
        gatewayEnabled.value = previous;
    });
};

/* ------------------------------------------------------------------
 * Pasarela de pago
 * ------------------------------------------------------------------ */
const publicKey = ref('');
const accessToken = ref('');
const credentialsRevealed = ref(false);
const savingGateway = ref(false);
const checkingGateway = ref(false);
const sandboxEnabled = ref(!!props.gateway.sandbox);
const savingSandbox = ref(false);

const hasAnyCredential = computed(
    () => props.gateway.has_public_key || props.gateway.has_access_token
);

const requestReveal = () => {
    if (credentialsRevealed.value) {
        credentialsRevealed.value = false;
        publicKey.value = '';
        accessToken.value = '';

        return;
    }

    if (!hasAnyCredential.value) {
        notification.warning({ content: 'Aún no hay credenciales guardadas.' });

        return;
    }

    revealForm.password = '';
    revealError.value = '';
    revealModalOpen.value = true;
};

const revealModalOpen = ref(false);
const revealForm = reactive({ password: '' });
const revealError = ref('');
const revealing = ref(false);

const confirmReveal = async () => {
    revealing.value = true;
    revealError.value = '';

    try {
        const { data } = await window.axios.post(route('settings.gateway.reveal'), {
            password: revealForm.password,
        });

        publicKey.value = data.public_key || '';
        accessToken.value = data.access_token || '';
        credentialsRevealed.value = true;
        revealModalOpen.value = false;
        notification.success({ content: 'Credenciales visibles. Recuerda ocultarlas al terminar.' });
    } catch (error) {
        revealError.value = error.response?.data?.errors?.password?.[0]
            || error.response?.data?.message
            || 'No se pudieron revelar las credenciales.';
    } finally {
        revealing.value = false;
    }
};

const saveGateway = () => {
    if (!canManage.value) return;

    if (!publicKey.value && !accessToken.value) {
        notification.warning({ content: 'Escribe las credenciales o usa «Mostrar» para editarlas.' });

        return;
    }

    savingGateway.value = true;

    router.put(route('settings.gateway.update'), {
        public_key: publicKey.value || null,
        access_token: accessToken.value || null,
    }, {
        preserveScroll: true,
        preserveState: true,
        onSuccess: () => {
            notification.success({ content: 'Credenciales guardadas y cifradas.' });
            publicKey.value = '';
            accessToken.value = '';
            credentialsRevealed.value = false;
        },
        onError: () => notification.error({ content: 'No se pudieron guardar las credenciales.' }),
        onFinish: () => {
            savingGateway.value = false;
        },
    });
};

const checkGatewayCredentials = async () => {
    if (!canManage.value) return;

    checkingGateway.value = true;

    try {
        const { data } = await window.axios.post(route('settings.gateway.check'));

        const account = data.account
            ? ` Cuenta: ${data.account.nickname || data.account.email || data.account.id}${data.account.site_id ? ` (${data.account.site_id})` : ''}.`
            : '';

        if (data.ok) {
            notification.success({ content: data.message + account });
        } else {
            notification.error({ content: data.message + account });
        }
    } catch (error) {
        notification.error({
            content: error.response?.data?.message || 'No se pudieron comprobar las credenciales.',
        });
    } finally {
        checkingGateway.value = false;
    }
};

const handleSandboxChange = (value) => {
    if (!canManage.value) return;

    const previous = sandboxEnabled.value;
    sandboxEnabled.value = value;
    savingSandbox.value = true;

    router.put(route('settings.gateway.update'), { sandbox: value }, {
        preserveScroll: true,
        preserveState: true,
        onSuccess: () => notification.success({
            content: value
                ? 'Sandbox activado. Usa el Access Token del selector Prueba.'
                : 'Sandbox desactivado. Usa el Access Token del selector Producción.',
        }),
        onError: () => {
            sandboxEnabled.value = previous;
            notification.error({ content: 'No se pudo cambiar el modo sandbox.' });
        },
        onFinish: () => {
            savingSandbox.value = false;
        },
    });
};

/* ------------------------------------------------------------------
 * Tarjetas de prueba
 * ------------------------------------------------------------------ */
const testCardsEnabled = ref(!!props.gateway.test_cards_enabled);
const savingTestCards = ref(false);

const handleTestCardsToggle = (value) => {
    if (!canManage.value) return;

    const previous = testCardsEnabled.value;
    testCardsEnabled.value = value;
    savingTestCards.value = true;

    router.put(route('settings.gateway.update'), { test_cards_enabled: value }, {
        preserveScroll: true,
        preserveState: true,
        onSuccess: () => notification.success({
            content: value ? 'Tarjetas de prueba habilitadas en el checkout.' : 'Tarjetas de prueba deshabilitadas.',
        }),
        onError: () => {
            testCardsEnabled.value = previous;
            notification.error({ content: 'No se pudo cambiar la opción de tarjetas de prueba.' });
        },
        onFinish: () => {
            savingTestCards.value = false;
        },
    });
};

const brandOptions = computed(() => Object.entries(props.gateway.brands || {}).map(([value, label]) => ({ value, label })));
const typeOptions = computed(() => Object.entries(props.gateway.card_types || {}).map(([value, label]) => ({ value, label })));
const statusOptions = computed(() => Object.entries(props.gateway.statuses || {}).map(([value, label]) => ({ value, label })));
const monthOptions = Array.from({ length: 12 }, (_, index) => ({ value: index + 1, label: String(index + 1).padStart(2, '0') }));

const cardModalOpen = ref(false);
const editingCard = ref(null);

const cardForm = useForm({
    brand: 'mastercard',
    card_type: 'credit',
    status: 'APRO',
    number: '',
    holder_name: 'APRO',
    expiration_month: 11,
    expiration_year: 30,
    security_code: '',
    is_active: true,
    sort_order: 0,
});

// Mercado Pago usa el titular como código de escenario, así que se
// mantiene sincronizado con el resultado mientras no se personalice.
watch(() => cardForm.status, (status, previous) => {
    const holder = String(cardForm.holder_name || '').trim().toUpperCase();

    if (holder === '' || holder === String(previous || '').toUpperCase()) {
        cardForm.holder_name = status;
    }
});

const openCreateCard = () => {
    editingCard.value = null;
    cardForm.reset();
    cardForm.clearErrors();
    cardForm.sort_order = props.testCards.length + 1;
    cardModalOpen.value = true;
};

const openEditCard = (card) => {
    editingCard.value = card;
    cardForm.clearErrors();

    Object.assign(cardForm, {
        brand: card.brand,
        card_type: card.card_type,
        status: card.status,
        number: card.number,
        holder_name: card.holder_name,
        expiration_month: card.expiration_month,
        expiration_year: card.expiration_year % 100,
        security_code: card.security_code,
        is_active: card.is_active,
        sort_order: card.sort_order,
    });

    cardModalOpen.value = true;
};

const submitCard = () => {
    const options = {
        preserveScroll: true,
        onSuccess: () => {
            cardModalOpen.value = false;
            notification.success({ content: editingCard.value ? 'Tarjeta de prueba actualizada.' : 'Tarjeta de prueba agregada.' });
        },
    };

    if (editingCard.value) {
        cardForm.put(route('settings.test-cards.update', editingCard.value.id), options);
    } else {
        cardForm.post(route('settings.test-cards.store'), options);
    }
};

const removeCard = (card) => {
    dialog.warning({
        title: 'Eliminar tarjeta de prueba',
        content: `¿Seguro que deseas eliminar la tarjeta ${card.number_masked}? Esta acción no se puede deshacer.`,
        positiveText: 'Eliminar',
        negativeText: 'Cancelar',
        onPositiveClick: () => {
            router.delete(route('settings.test-cards.destroy', card.id), {
                preserveScroll: true,
                onSuccess: () => notification.success({ content: 'Tarjeta de prueba eliminada.' }),
            });
        },
    });
};

const darkInput = 'w-full rounded-xl border border-slate-700 bg-slate-900/80 px-3.5 py-2.5 text-sm text-slate-100 placeholder:text-slate-500 outline-none transition-colors focus:border-cyan-400 focus:ring-2 focus:ring-cyan-400/20';
</script>

<template>
    <AppLayout title="Configuración General">
        <template #header>
            <div>
                <h2 class="text-xl font-bold text-slate-800 tracking-tight">Configuración General</h2>
                <p class="text-sm text-slate-500">Ajustes globales de la tienda y los pagos en línea.</p>
            </div>
        </template>

        <div class="max-w-5xl mx-auto space-y-6">
            <n-alert v-if="!canManage" type="warning" title="Modo lectura">
                No tienes permisos para modificar la configuración general.
            </n-alert>

            <n-card class="!rounded-2xl shadow-sm">
                <div class="flex items-start justify-between gap-6">
                    <div class="flex gap-4">
                        <div class="w-12 h-12 rounded-xl bg-[#2f4b59]/10 text-[#2f4b59] flex items-center justify-center shrink-0">
                            <n-icon size="24"><CardOutline /></n-icon>
                        </div>
                        <div>
                            <h3 class="text-lg font-bold text-slate-800">Habilitar pagos en línea</h3>
                            <p class="text-sm text-slate-500 mt-1 max-w-xl">
                                Cuando está activo, los productos muestran el botón «Agregar al carrito» y el pago se
                                procesa con Mercado Pago. Cuando está desactivado, las compras se realizan por WhatsApp.
                            </p>
                            <p class="text-xs text-slate-400 mt-2">
                                {{ onlinePaymentsEnabled ? 'El pago en línea está visible para los clientes.' : 'Los clientes compran por WhatsApp.' }}
                            </p>
                        </div>
                    </div>

                    <div class="flex flex-col items-end gap-2 shrink-0">
                        <n-switch
                            :value="onlinePaymentsEnabled"
                            size="large"
                            :loading="savingKey === 'online_payments_enabled'"
                            :disabled="!canManage || savingKey === 'online_payments_enabled'"
                            @update:value="handleOnlinePaymentsChange"
                        >
                            <template #checked>Activado</template>
                            <template #unchecked>Desactivado</template>
                        </n-switch>
                        <span v-if="savingKey === 'online_payments_enabled'" class="text-[11px] text-slate-400">Guardando…</span>
                    </div>
                </div>
            </n-card>

            <div class="flex justify-center pt-6 pb-2">
                <button
                    type="button"
                    class="text-[11px] font-mono uppercase tracking-[0.25em] text-slate-300 hover:text-slate-500 transition-colors select-none"
                    @click="handleDeveloperClick"
                >
                    developers
                </button>
            </div>

            <transition
                enter-active-class="transition duration-300 ease-out"
                enter-from-class="opacity-0 -translate-y-2"
                enter-to-class="opacity-100 translate-y-0"
                leave-active-class="transition duration-200 ease-in"
                leave-from-class="opacity-100 translate-y-0"
                leave-to-class="opacity-0 -translate-y-2"
            >
                <div v-if="showDeveloperSettings" class="bg-slate-900 border border-slate-800 rounded-3xl shadow-xl p-6 text-slate-100">
                    <div class="flex gap-4">
                        <div class="w-12 h-12 rounded-xl bg-cyan-400/10 text-cyan-300 flex items-center justify-center shrink-0 border border-cyan-400/20">
                            <n-icon size="24"><TerminalOutline /></n-icon>
                        </div>
                        <div>
                            <div class="flex items-center gap-2 flex-wrap">
                                <h3 class="text-lg font-bold">Modo desarrollador</h3>
                                <span class="text-[10px] font-mono font-bold uppercase tracking-widest px-2 py-0.5 rounded-full bg-cyan-400/10 text-cyan-300 border border-cyan-400/30">DEV</span>
                            </div>
                            <p class="text-sm text-slate-400 mt-1 max-w-xl">
                                Configuración de la pasarela y tarjetas de prueba.
                            </p>
                        </div>
                    </div>

                    <div class="mt-6 flex items-start justify-between gap-6 border-t border-slate-800 pt-5">
                        <div>
                            <h4 class="font-bold text-slate-100">Procesar pagos con la pasarela</h4>
                            <p class="text-sm text-slate-400 mt-1 max-w-xl">
                                Si se desactiva, el botón Pagar creará el pedido y simulará un pago aprobado sin llamar a
                                Mercado Pago. El pedido se marcará como <span class="text-cyan-300 font-semibold">Prueba</span> y se descontará stock.
                            </p>
                        </div>
                        <div class="flex flex-col items-end gap-2 shrink-0">
                            <n-switch
                                :value="gatewayEnabled"
                                size="large"
                                :loading="savingKey === 'payment_gateway_enabled'"
                                :disabled="!canManage || savingKey === 'payment_gateway_enabled'"
                                @update:value="handleGatewayChange"
                            />
                            <span v-if="savingKey === 'payment_gateway_enabled'" class="text-[11px] text-slate-500">Guardando…</span>
                        </div>
                    </div>

                    <div v-if="!gatewayEnabled" class="mt-5 rounded-xl border border-amber-500/30 bg-amber-500/10 p-4 text-sm text-amber-200">
                        <div class="flex items-center gap-2 font-semibold">
                            <n-icon><AlertCircleOutline /></n-icon>
                            Modo simulación activo
                        </div>
                        <p class="mt-1 text-amber-200/80">
                            Los próximos pagos no se procesarán con Mercado Pago. Se crearán pedidos pagados de prueba para validar la confirmación,
                            las notificaciones internas y la gestión de pedidos.
                        </p>
                    </div>

                    <!-- ============================ PASARELA DE PAGO ============================ -->
                    <div class="mt-6 rounded-2xl border border-slate-800 bg-slate-950/50 p-5">
                        <div class="flex flex-wrap items-start justify-between gap-4">
                            <div class="flex gap-3">
                                <div class="w-10 h-10 rounded-xl bg-emerald-400/10 text-emerald-300 flex items-center justify-center shrink-0 border border-emerald-400/20">
                                    <n-icon size="20"><KeyOutline /></n-icon>
                                </div>
                                <div>
                                    <h4 class="font-bold text-slate-100">Pasarela de pago</h4>
                                    <p class="text-sm text-slate-400 mt-1 max-w-xl">
                                        Credenciales de Mercado Pago. Se guardan cifradas con la APP_KEY y se usan
                                        directamente desde la base de datos. No se leen del archivo .env.
                                    </p>
                                </div>
                            </div>

                            <div class="flex flex-col items-end gap-2 shrink-0">
                                <n-switch
                                    :value="sandboxEnabled"
                                    size="large"
                                    :loading="savingSandbox"
                                    :disabled="!canManage || savingSandbox"
                                    @update:value="handleSandboxChange"
                                />
                                <span class="text-[11px] text-slate-500">{{ sandboxEnabled ? 'Sandbox activo' : 'Producción' }}</span>
                            </div>
                        </div>

                        <div v-if="gateway.warning" class="mt-4 rounded-xl border border-amber-500/30 bg-amber-500/10 p-3 text-xs text-amber-200">
                            {{ gateway.warning }}
                        </div>

                        <div class="mt-4 flex flex-wrap items-center gap-2 text-xs">
                            <span
                                class="inline-flex items-center gap-1.5 rounded-full px-2.5 py-1 font-semibold"
                                :class="gateway.has_access_token
                                    ? 'bg-emerald-400/10 text-emerald-300 border border-emerald-400/30'
                                    : 'bg-slate-800 text-slate-400 border border-slate-700'"
                            >
                                <span class="h-1.5 w-1.5 rounded-full" :class="gateway.has_access_token ? 'bg-emerald-400' : 'bg-slate-500'"></span>
                                Access Token {{ gateway.has_access_token ? 'configurado' : 'sin configurar' }}
                            </span>
                            <span
                                class="inline-flex items-center gap-1.5 rounded-full px-2.5 py-1 font-semibold"
                                :class="gateway.has_public_key
                                    ? 'bg-emerald-400/10 text-emerald-300 border border-emerald-400/30'
                                    : 'bg-slate-800 text-slate-400 border border-slate-700'"
                            >
                                <span class="h-1.5 w-1.5 rounded-full" :class="gateway.has_public_key ? 'bg-emerald-400' : 'bg-slate-500'"></span>
                                Public Key {{ gateway.has_public_key ? 'configurada' : 'sin configurar' }}
                            </span>
                            <span
                                class="inline-flex items-center gap-1.5 rounded-full px-2.5 py-1 font-semibold"
                                :class="sandboxEnabled
                                    ? 'bg-cyan-400/10 text-cyan-300 border border-cyan-400/30'
                                    : 'bg-amber-400/10 text-amber-300 border border-amber-400/30'"
                            >
                                {{ sandboxEnabled ? 'Credenciales de prueba' : 'Credenciales de producción' }}
                            </span>
                        </div>

                        <div class="mt-5 grid grid-cols-1 md:grid-cols-2 gap-4">
                            <div>
                                <label class="mb-1.5 block text-xs font-bold uppercase tracking-wider text-slate-400">Public Key</label>
                                <input
                                    v-model="publicKey"
                                    :type="credentialsRevealed ? 'text' : 'password'"
                                    :placeholder="gateway.public_key_masked || 'Sin configurar'"
                                    autocomplete="off"
                                    spellcheck="false"
                                    :class="darkInput"
                                />
                            </div>

                            <div>
                                <label class="mb-1.5 block text-xs font-bold uppercase tracking-wider text-slate-400">Access Token</label>
                                <input
                                    v-model="accessToken"
                                    :type="credentialsRevealed ? 'text' : 'password'"
                                    :placeholder="gateway.access_token_masked || 'Sin configurar'"
                                    autocomplete="off"
                                    spellcheck="false"
                                    :class="darkInput"
                                />
                            </div>
                        </div>

                        <p class="mt-2 text-[11px] text-slate-500">
                            Copia la <strong class="text-slate-300">Public Key</strong> y el
                            <strong class="text-slate-300">Access Token</strong> del mismo selector
                            <strong class="text-slate-300">Prueba</strong>. Si mezclas una Public Key de producción
                            con un Access Token de prueba, el token de tarjeta se genera como
                            <code class="rounded bg-slate-800 px-1 py-0.5 font-mono text-slate-400">live_mode</code>;
                            usa el par completo del selector Prueba.
                            Para probar tarjetas en local, abre el checkout por
                            <strong class="text-slate-300">HTTPS</strong>; Mercado Pago bloquea la tokenización en
                            <code class="rounded bg-slate-800 px-1 py-0.5 font-mono text-slate-400">http://</code>.
                        </p>

                        <div class="mt-4 flex flex-wrap items-center justify-between gap-3">
                            <button
                                type="button"
                                class="inline-flex items-center gap-2 rounded-xl border border-slate-700 bg-slate-900 px-3.5 py-2 text-xs font-bold text-slate-200 transition-colors hover:border-cyan-400/50 hover:text-cyan-300 disabled:cursor-not-allowed disabled:opacity-50"
                                :disabled="!canManage"
                                @click="requestReveal"
                            >
                                <n-icon size="16">
                                    <EyeOffOutline v-if="credentialsRevealed" />
                                    <EyeOutline v-else />
                                </n-icon>
                                {{ credentialsRevealed ? 'Ocultar' : 'Mostrar' }}
                            </button>

                            <div class="flex flex-wrap items-center gap-2">
                                <button
                                    type="button"
                                    class="inline-flex items-center gap-2 rounded-xl border border-slate-700 bg-slate-900 px-3.5 py-2 text-xs font-bold text-slate-200 transition-colors hover:border-cyan-400/50 hover:text-cyan-300 disabled:cursor-not-allowed disabled:opacity-50"
                                    :disabled="!canManage || checkingGateway"
                                    @click="checkGatewayCredentials"
                                >
                                    <n-icon size="16"><ShieldCheckmarkOutline /></n-icon>
                                    {{ checkingGateway ? 'Comprobando…' : 'Probar credenciales' }}
                                </button>

                                <button
                                    type="button"
                                    class="inline-flex items-center gap-2 rounded-xl bg-cyan-400 px-4 py-2 text-xs font-black uppercase tracking-wide text-slate-900 transition-colors hover:bg-cyan-300 disabled:cursor-not-allowed disabled:opacity-50"
                                    :disabled="!canManage || savingGateway"
                                    @click="saveGateway"
                                >
                                    <n-icon size="16"><SaveOutline /></n-icon>
                                    {{ savingGateway ? 'Guardando…' : 'Guardar credenciales' }}
                                </button>
                            </div>
                        </div>

                        <p class="mt-3 text-[11px] text-slate-500">
                            «Probar credenciales» valida las credenciales <strong class="text-slate-300">guardadas</strong>
                            e indica si el token es de prueba o de producción.
                        </p>

                        <p class="mt-3 text-[11px] text-slate-500">
                            Tanto las credenciales de <strong class="text-slate-300">Prueba</strong> como las de
                            <strong class="text-slate-300">Producción</strong> empiezan con
                            <code class="rounded bg-slate-800 px-1 py-0.5 font-mono text-slate-400">APP_USR-</code>.
                            No cambies el prefijo para “convertir” un token: Mercado Pago lo rechaza.
                            El entorno se elige con el selector <strong class="text-slate-300">Prueba / Producción</strong>
                            en
                            <a
                                href="https://www.mercadopago.com.mx/developers/panel/app"
                                target="_blank"
                                rel="noopener noreferrer"
                                class="text-cyan-400 underline decoration-cyan-400/40 hover:text-cyan-300"
                            >Integraciones</a>;
                            copia el Access Token completo del selector que corresponda.
                        </p>

                        <p class="mt-3 flex items-center gap-1.5 text-[11px] text-slate-500">
                            <n-icon size="13"><LockClosedOutline /></n-icon>
                            Para mostrar las credenciales se solicita la contraseña definida en
                            <code class="rounded bg-slate-800 px-1 py-0.5 font-mono text-slate-400">DEVELOPER_SETTINGS_PASSWORD</code>.
                        </p>
                    </div>

                    <!-- ============================ TARJETAS DE PRUEBA ============================ -->
                    <div class="mt-6 rounded-2xl border border-slate-800 bg-slate-950/50 p-5">
                        <div class="flex flex-wrap items-start justify-between gap-4">
                            <div class="flex gap-3">
                                <div class="w-10 h-10 rounded-xl bg-fuchsia-400/10 text-fuchsia-300 flex items-center justify-center shrink-0 border border-fuchsia-400/20">
                                    <n-icon size="20"><ShieldCheckmarkOutline /></n-icon>
                                </div>
                                <div>
                                    <h4 class="font-bold text-slate-100">Tarjetas de prueba</h4>
                                    <p class="text-sm text-slate-400 mt-1 max-w-xl">
                                        En sandbox se muestran como opciones compactas en el checkout y, al
                                        seleccionarlas, llenan automáticamente el formulario de tarjeta.
                                    </p>
                                    <p class="mt-1 text-[11px] text-amber-300/80">
                                        No agregues tarjetas reales. En producción Mercado Pago gestiona las tarjetas guardadas y su verificación.
                                    </p>
                                </div>
                            </div>

                            <div class="flex flex-col items-end gap-2 shrink-0">
                                <n-switch
                                    :value="testCardsEnabled"
                                    size="large"
                                    :loading="savingTestCards"
                                    :disabled="!canManage || savingTestCards"
                                    @update:value="handleTestCardsToggle"
                                />
                                <span class="text-[11px] text-slate-500">{{ testCardsEnabled ? 'Visibles en sandbox' : 'Ocultas' }}</span>
                            </div>
                        </div>

                        <div v-if="testCardsEnabled && !sandboxEnabled" class="mt-4 rounded-xl border border-amber-500/30 bg-amber-500/10 p-3 text-xs text-amber-200">
                            Las tarjetas de prueba solo se muestran cuando el sandbox está activo.
                        </div>

                        <div v-if="testCardsEnabled" class="mt-4 space-y-2">
                            <div
                                v-for="card in testCards"
                                :key="card.id"
                                class="flex items-center gap-3 rounded-xl border border-slate-800 bg-slate-900/60 px-3 py-2.5"
                            >
                                <div class="flex h-9 w-12 shrink-0 items-center justify-center rounded-lg bg-slate-800 ring-1 ring-white/5">
                                    <CardBrandLogo :brand="card.brand" size="sm" />
                                </div>

                                <div class="min-w-0 flex-1">
                                    <p class="truncate text-sm font-bold text-slate-100">
                                        {{ card.brand_label }} · {{ card.card_type_label }}
                                    </p>
                                    <p class="font-mono text-[11px] text-slate-400">
                                        {{ card.number_masked }} · {{ card.expiration }}
                                    </p>
                                </div>

                                <div class="hidden items-center gap-1.5 sm:flex">
                                    <n-tag size="small" round :bordered="false" type="info">{{ card.status }}</n-tag>
                                    <n-tag size="small" round :bordered="false" :type="card.is_active ? 'success' : 'default'">
                                        {{ card.is_active ? 'Activa' : 'Inactiva' }}
                                    </n-tag>
                                </div>

                                <div class="flex items-center gap-1.5">
                                    <button
                                        type="button"
                                        class="inline-flex items-center gap-1 rounded-lg border border-slate-700 px-2.5 py-1.5 text-[11px] font-bold text-slate-300 transition-colors hover:border-cyan-400/50 hover:text-cyan-300 disabled:cursor-not-allowed disabled:opacity-50"
                                        :disabled="!canManage"
                                        @click="openEditCard(card)"
                                    >
                                        <n-icon size="13"><CreateOutline /></n-icon>
                                        <span class="hidden sm:inline">Editar</span>
                                    </button>
                                    <button
                                        type="button"
                                        class="inline-flex items-center gap-1 rounded-lg border border-slate-700 px-2.5 py-1.5 text-[11px] font-bold text-slate-300 transition-colors hover:border-red-400/50 hover:text-red-300 disabled:cursor-not-allowed disabled:opacity-50"
                                        :disabled="!canManage"
                                        @click="removeCard(card)"
                                    >
                                        <n-icon size="13"><TrashOutline /></n-icon>
                                        <span class="hidden sm:inline">Eliminar</span>
                                    </button>
                                </div>
                            </div>

                            <button
                                type="button"
                                class="flex w-full items-center justify-center gap-2 rounded-xl border border-dashed border-slate-700 px-4 py-3 text-xs font-bold text-slate-400 transition-colors hover:border-cyan-400/50 hover:text-cyan-300 disabled:cursor-not-allowed disabled:opacity-50"
                                :disabled="!canManage"
                                @click="openCreateCard"
                            >
                                <n-icon size="16"><AddOutline /></n-icon>
                                Agregar tarjeta de prueba
                            </button>

                            <p v-if="testCards.length === 0" class="text-center text-xs text-slate-500">
                                Aún no hay tarjetas registradas.
                            </p>
                        </div>

                        <p v-else class="mt-4 text-xs text-slate-500">
                            Activa esta opción para mostrar las tarjetas de prueba en el checkout sandbox.
                        </p>
                    </div>
                </div>
            </transition>
        </div>

        <n-modal
            v-model:show="revealModalOpen"
            preset="card"
            title="Mostrar credenciales"
            class="!rounded-2xl"
            style="width: 420px; max-width: 95vw;"
            :bordered="false"
        >
            <div class="space-y-4">
                <div class="flex gap-3 rounded-xl border border-cyan-100 bg-cyan-50 p-3 text-xs text-cyan-700">
                    <n-icon size="18" class="shrink-0"><LockClosedOutline /></n-icon>
                    <p>Ingresa la contraseña de desarrollador para ver la Public Key y el Access Token actuales.</p>
                </div>

                <div>
                    <label class="mb-1 block text-sm font-semibold text-slate-600">Contraseña</label>
                    <input
                        v-model="revealForm.password"
                        type="password"
                        autocomplete="current-password"
                        class="w-full rounded-xl border border-slate-200 bg-white px-4 py-2.5 text-sm outline-none transition-colors focus:border-cyan-400 focus:ring-2 focus:ring-cyan-400/20"
                        placeholder="••••••••••••"
                        @keyup.enter="confirmReveal"
                    />
                    <p v-if="revealError" class="mt-1 text-xs text-red-500">{{ revealError }}</p>
                </div>

                <div class="flex justify-end gap-2">
                    <button
                        type="button"
                        class="rounded-xl border border-slate-200 px-4 py-2 text-sm font-semibold text-slate-600 hover:bg-slate-50"
                        @click="revealModalOpen = false"
                    >
                        Cancelar
                    </button>
                    <button
                        type="button"
                        class="inline-flex items-center gap-2 rounded-xl bg-[#2f4b59] px-4 py-2 text-sm font-bold text-white hover:bg-[#243a46] disabled:opacity-50"
                        :disabled="revealing || !revealForm.password"
                        @click="confirmReveal"
                    >
                        <n-icon size="16"><EyeOutline /></n-icon>
                        {{ revealing ? 'Verificando…' : 'Mostrar' }}
                    </button>
                </div>
            </div>
        </n-modal>

        <n-modal
            v-model:show="cardModalOpen"
            preset="card"
            :title="editingCard ? 'Editar tarjeta de prueba' : 'Nueva tarjeta de prueba'"
            class="!rounded-2xl"
            style="width: 720px; max-width: 95vw;"
            :bordered="false"
        >
            <form class="grid grid-cols-1 sm:grid-cols-2 gap-4" @submit.prevent="submitCard">
                <div>
                    <label class="mb-1 block text-sm font-semibold text-slate-600">Marca *</label>
                    <select v-model="cardForm.brand" class="w-full rounded-xl border border-slate-200 bg-white px-4 py-2.5 text-sm outline-none focus:border-cyan-400 focus:ring-2 focus:ring-cyan-400/20">
                        <option v-for="option in brandOptions" :key="option.value" :value="option.value">{{ option.label }}</option>
                    </select>
                    <p v-if="cardForm.errors.brand" class="mt-1 text-xs text-red-500">{{ cardForm.errors.brand }}</p>
                </div>

                <div>
                    <label class="mb-1 block text-sm font-semibold text-slate-600">Tipo de tarjeta *</label>
                    <select v-model="cardForm.card_type" class="w-full rounded-xl border border-slate-200 bg-white px-4 py-2.5 text-sm outline-none focus:border-cyan-400 focus:ring-2 focus:ring-cyan-400/20">
                        <option v-for="option in typeOptions" :key="option.value" :value="option.value">{{ option.label }}</option>
                    </select>
                    <p v-if="cardForm.errors.card_type" class="mt-1 text-xs text-red-500">{{ cardForm.errors.card_type }}</p>
                </div>

                <div class="sm:col-span-2">
                    <label class="mb-1 block text-sm font-semibold text-slate-600">Número de tarjeta *</label>
                    <input
                        v-model="cardForm.number"
                        type="text"
                        inputmode="numeric"
                        autocomplete="off"
                        maxlength="23"
                        class="w-full rounded-xl border border-slate-200 bg-white px-4 py-2.5 font-mono text-sm outline-none focus:border-cyan-400 focus:ring-2 focus:ring-cyan-400/20"
                        placeholder="5474 9254 3267 0366"
                    />
                    <p v-if="cardForm.errors.number" class="mt-1 text-xs text-red-500">{{ cardForm.errors.number }}</p>
                </div>

                <div class="sm:col-span-2">
                    <label class="mb-1 block text-sm font-semibold text-slate-600">Titular *</label>
                    <input
                        v-model="cardForm.holder_name"
                        type="text"
                        class="w-full rounded-xl border border-slate-200 bg-white px-4 py-2.5 text-sm uppercase outline-none focus:border-cyan-400 focus:ring-2 focus:ring-cyan-400/20"
                        placeholder="APRO"
                    />
                    <p v-if="cardForm.errors.holder_name" class="mt-1 text-xs text-red-500">{{ cardForm.errors.holder_name }}</p>
                    <p class="mt-1 text-xs text-slate-400">
                        Mercado Pago decide el resultado por este campo: APRO (aprobado), FUND (saldo insuficiente),
                        EXPI (vencimiento), SECU (CVV), OTHE (error general), CONT (pendiente), CALL, FORM, INST.
                    </p>
                </div>

                <div class="grid grid-cols-2 gap-3 sm:col-span-1">
                    <div>
                        <label class="mb-1 block text-sm font-semibold text-slate-600">Mes *</label>
                        <select v-model="cardForm.expiration_month" class="w-full rounded-xl border border-slate-200 bg-white px-3 py-2.5 text-sm outline-none focus:border-cyan-400 focus:ring-2 focus:ring-cyan-400/20">
                            <option v-for="month in monthOptions" :key="month.value" :value="month.value">{{ month.label }}</option>
                        </select>
                        <p v-if="cardForm.errors.expiration_month" class="mt-1 text-xs text-red-500">{{ cardForm.errors.expiration_month }}</p>
                    </div>
                    <div>
                        <label class="mb-1 block text-sm font-semibold text-slate-600">Año *</label>
                        <input
                            v-model.number="cardForm.expiration_year"
                            type="number"
                            min="0"
                            max="2100"
                            class="w-full rounded-xl border border-slate-200 bg-white px-3 py-2.5 text-sm outline-none focus:border-cyan-400 focus:ring-2 focus:ring-cyan-400/20"
                            placeholder="30"
                        />
                        <p v-if="cardForm.errors.expiration_year" class="mt-1 text-xs text-red-500">{{ cardForm.errors.expiration_year }}</p>
                    </div>
                </div>

                <div>
                    <label class="mb-1 block text-sm font-semibold text-slate-600">CVV *</label>
                    <input
                        v-model="cardForm.security_code"
                        type="text"
                        inputmode="numeric"
                        maxlength="4"
                        class="w-full rounded-xl border border-slate-200 bg-white px-4 py-2.5 font-mono text-sm outline-none focus:border-cyan-400 focus:ring-2 focus:ring-cyan-400/20"
                        placeholder="123"
                    />
                    <p v-if="cardForm.errors.security_code" class="mt-1 text-xs text-red-500">{{ cardForm.errors.security_code }}</p>
                </div>

                <div class="sm:col-span-2">
                    <label class="mb-1 block text-sm font-semibold text-slate-600">Resultado de la prueba *</label>
                    <select v-model="cardForm.status" class="w-full rounded-xl border border-slate-200 bg-white px-4 py-2.5 text-sm outline-none focus:border-cyan-400 focus:ring-2 focus:ring-cyan-400/20">
                        <option v-for="option in statusOptions" :key="option.value" :value="option.value">{{ option.value }} — {{ option.label }}</option>
                    </select>
                    <p v-if="cardForm.errors.status" class="mt-1 text-xs text-red-500">{{ cardForm.errors.status }}</p>
                </div>

                <div class="flex items-center justify-between rounded-xl border border-slate-200 px-4 py-3 sm:col-span-2">
                    <div>
                        <p class="text-sm font-semibold text-slate-700">Tarjeta activa</p>
                        <p class="text-xs text-slate-400">Solo las tarjetas activas se muestran en el checkout.</p>
                    </div>
                    <n-switch v-model:value="cardForm.is_active" />
                </div>

                <div class="flex justify-end gap-2 border-t border-slate-100 pt-4 sm:col-span-2">
                    <button
                        type="button"
                        class="rounded-xl border border-slate-200 px-4 py-2 text-sm font-semibold text-slate-600 hover:bg-slate-50"
                        @click="cardModalOpen = false"
                    >
                        Cancelar
                    </button>
                    <button
                        type="submit"
                        class="inline-flex items-center gap-2 rounded-xl bg-[#2f4b59] px-4 py-2 text-sm font-bold text-white hover:bg-[#243a46] disabled:opacity-50"
                        :disabled="cardForm.processing"
                    >
                        <n-icon size="16"><SaveOutline /></n-icon>
                        {{ cardForm.processing ? 'Guardando…' : 'Guardar tarjeta' }}
                    </button>
                </div>
            </form>
        </n-modal>
    </AppLayout>
</template>
