<script setup>
import { computed, ref } from 'vue';
import { router, usePage } from '@inertiajs/vue3';
import AppLayout from '@/Layouts/AppLayout.vue';
import { NCard, NSwitch, NAlert, NIcon, createDiscreteApi } from 'naive-ui';
import { CardOutline, TerminalOutline, AlertCircleOutline } from '@vicons/ionicons5';

const props = defineProps({
    settings: { type: Object, required: true },
});

const { notification } = createDiscreteApi(['notification']);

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
        notification.success({ content: 'Modo desarrollador desbloqueado', duration: 2500 });
    }
};

const saveSetting = (key, value, rollback) => {
    savingKey.value = key;

    router.put(route('settings.general.update'), { [key]: value }, {
        preserveScroll: true,
        preserveState: true,
        onSuccess: () => notification.success({ content: 'Configuración actualizada', duration: 2000 }),
        onError: () => {
            rollback();
            notification.error({ content: 'No se pudo guardar la configuración', duration: 3000 });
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
</script>

<template>
    <AppLayout title="Configuración General">
        <template #header>
            <div>
                <h2 class="text-xl font-bold text-slate-800 tracking-tight">Configuración General</h2>
                <p class="text-sm text-slate-500">Ajustes globales de la tienda y los pagos en línea.</p>
            </div>
        </template>

        <div class="max-w-4xl mx-auto space-y-6">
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
                <div v-if="showDeveloperSettings" class="bg-slate-900 border border-slate-800 rounded-2xl shadow-xl p-6 text-slate-100">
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
                                Opciones para probar el flujo posterior a la compra sin contactar a la pasarela de pago.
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
                </div>
            </transition>
        </div>
    </AppLayout>
</template>
