<script setup>
import { computed, ref } from 'vue';
import { Link, router, useForm } from '@inertiajs/vue3';
import AppLayout from '@/Layouts/AppLayout.vue';
import {
    NModal,
    NSwitch,
    NIcon,
    NSelect,
    createDiscreteApi,
} from 'naive-ui';
import {
    AddOutline,
    ArrowForwardOutline,
    CreateOutline,
    CubeOutline,
    TrashOutline,
    TicketOutline,
    SaveOutline,
    ListOutline,
    SettingsOutline,
} from '@vicons/ionicons5';

const props = defineProps({
    coupons: { type: Array, default: () => [] },
    types: { type: Object, required: true },
    settings: { type: Object, required: true },
});

const { notification, dialog } = createDiscreteApi(['notification', 'dialog']);

const typeOptions = computed(() =>
    Object.entries(props.types).map(([value, label]) => ({ value, label }))
);

const maxCoupons = ref(props.settings.max_coupons_per_sale);
const savingSettings = ref(false);

const maxOptions = computed(() =>
    props.settings.max_options.map((value) => ({
        value,
        label: `${value} cupón${value === 1 ? '' : 'es'} por venta`,
    }))
);

const saveSettings = () => {
    savingSettings.value = true;

    router.put(route('coupons.settings.update'), {
        max_coupons_per_sale: maxCoupons.value,
    }, {
        preserveScroll: true,
        preserveState: true,
        onSuccess: () => notification.success({ content: 'Configuración de cupones actualizada.' }),
        onError: () => notification.error({ content: 'No se pudo guardar la configuración.' }),
        onFinish: () => {
            savingSettings.value = false;
        },
    });
};

const modalOpen = ref(false);
const editingCoupon = ref(null);

const form = useForm({
    code: '',
    discount_type: 'percentage',
    discount_value: 10,
    is_active: true,
});

const openCreate = () => {
    editingCoupon.value = null;
    form.reset();
    form.clearErrors();
    form.code = '';
    form.discount_type = 'percentage';
    form.discount_value = 10;
    form.is_active = true;
    modalOpen.value = true;
};

const openEdit = (coupon) => {
    editingCoupon.value = coupon;
    form.clearErrors();
    form.code = coupon.code;
    form.discount_type = coupon.discount_type;
    form.discount_value = coupon.discount_value;
    form.is_active = coupon.is_active;
    modalOpen.value = true;
};

const submit = () => {
    const options = {
        preserveScroll: true,
        onSuccess: () => {
            modalOpen.value = false;
            notification.success({
                content: editingCoupon.value ? 'Cupón actualizado correctamente.' : 'Cupón creado correctamente.',
            });
        },
    };

    if (editingCoupon.value) {
        form.put(route('coupons.update', editingCoupon.value.id), options);
    } else {
        form.post(route('coupons.store'), options);
    }
};

const usagesModalOpen = ref(false);
const usagesCoupon = ref(null);

const openUsages = (coupon) => {
    usagesCoupon.value = coupon;
    usagesModalOpen.value = true;
};

const removeCoupon = (coupon) => {
    if (coupon.usage_count > 0) {
        notification.warning({
            content: 'Este cupón ya tiene usos registrados. Desactívalo en lugar de eliminarlo.',
            duration: 4000,
        });

        return;
    }

    dialog.warning({
        title: 'Eliminar cupón',
        content: `¿Seguro que deseas eliminar el cupón "${coupon.code}"?`,
        positiveText: 'Eliminar',
        negativeText: 'Cancelar',
        onPositiveClick: () => {
            router.delete(route('coupons.destroy', coupon.id), {
                preserveScroll: true,
                onSuccess: () => notification.success({ content: 'Cupón eliminado.' }),
                onError: (errors) => notification.error({
                    content: errors.coupon || 'No se pudo eliminar el cupón.',
                }),
            });
        },
    });
};

const valueLabel = computed(() =>
    form.discount_type === 'percentage' ? 'Porcentaje de descuento (%)' : 'Monto de descuento ($ MXN)'
);

const togglingId = ref(null);

const toggleCoupon = (coupon, value) => {
    if (togglingId.value !== null) return;

    togglingId.value = coupon.id;

    router.patch(route('coupons.toggle', coupon.id), {}, {
        preserveScroll: true,
        onSuccess: () => notification.success({
            content: value ? 'Cupón activado.' : 'Cupón desactivado.',
            duration: 2000,
        }),
        onError: () => notification.error({ content: 'No se pudo actualizar el cupón.' }),
        onFinish: () => {
            togglingId.value = null;
        },
    });
};

const amount = (value) =>
    new Intl.NumberFormat('es-MX', { style: 'currency', currency: 'MXN' }).format(Number(value) || 0);

const formatDate = (value) => {
    if (!value) return '';

    try {
        return new Date(value).toLocaleString('es-MX', {
            day: '2-digit',
            month: 'short',
            year: 'numeric',
            hour: '2-digit',
            minute: '2-digit',
        });
    } catch {
        return value;
    }
};
</script>

<template>
    <AppLayout title="Cupones de descuento">
        <template #header>
            <div class="flex items-center justify-between gap-4 w-full">
                <div>
                    <h2 class="text-xl font-bold text-slate-800 tracking-tight">Cupones de descuento</h2>
                    <p class="text-sm text-slate-500">Administra los cupones para compras en línea.</p>
                </div>
                <button
                    type="button"
                    class="inline-flex items-center gap-2 rounded-xl bg-[#2f4b59] px-4 py-2.5 text-sm font-bold text-white transition-colors hover:bg-[#243a46]"
                    @click="openCreate"
                >
                    <n-icon size="18"><AddOutline /></n-icon>
                    Nuevo cupón
                </button>
            </div>
        </template>

        <div class="max-w-6xl mx-auto space-y-6">
            <div class="bg-white rounded-2xl border border-slate-100 shadow-sm p-5">
                <div class="flex flex-wrap items-center justify-between gap-4">
                    <div class="flex items-start gap-3">
                        <div class="w-10 h-10 rounded-xl bg-[#2f4b59]/10 text-[#2f4b59] flex items-center justify-center shrink-0">
                            <n-icon size="20"><SettingsOutline /></n-icon>
                        </div>
                        <div>
                            <h3 class="font-bold text-slate-800">Cupones por venta</h3>
                            <p class="text-sm text-slate-500">Define cuántos cupones se pueden aplicar en una misma compra en línea.</p>
                        </div>
                    </div>

                    <div class="flex items-center gap-3">
                        <n-select
                            v-model:value="maxCoupons"
                            :options="maxOptions"
                            class="w-56"
                        />
                        <button
                            type="button"
                            class="inline-flex items-center gap-2 rounded-xl bg-[#2f4b59] px-4 py-2.5 text-sm font-bold text-white transition-colors hover:bg-[#243a46] disabled:opacity-50"
                            :disabled="savingSettings"
                            @click="saveSettings"
                        >
                            <n-icon size="16"><SaveOutline /></n-icon>
                            Guardar
                        </button>
                    </div>
                </div>
            </div>

            <div class="bg-white rounded-2xl border border-slate-100 shadow-sm overflow-hidden">
                <div class="overflow-x-auto">
                    <table class="w-full text-sm">
                        <thead class="bg-slate-50 text-left text-xs uppercase tracking-wider text-slate-500">
                            <tr>
                                <th class="px-5 py-3 font-bold">Código</th>
                                <th class="px-5 py-3 font-bold">Tipo</th>
                                <th class="px-5 py-3 font-bold">Descuento</th>
                                <th class="px-5 py-3 font-bold">Usos</th>
                                <th class="px-5 py-3 font-bold">Estado</th>
                                <th class="px-5 py-3 font-bold text-right">Acciones</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">
                            <tr v-for="coupon in coupons" :key="coupon.id" class="hover:bg-slate-50/60">
                                <td class="px-5 py-3">
                                    <div class="flex items-center gap-2">
                                        <n-icon size="18" class="text-[#2f4b59]"><TicketOutline /></n-icon>
                                        <span class="font-mono font-bold text-slate-800">{{ coupon.code }}</span>
                                    </div>
                                </td>
                                <td class="px-5 py-3 text-slate-600">{{ coupon.discount_type_label }}</td>
                                <td class="px-5 py-3 font-bold text-slate-800">{{ coupon.discount_label }}</td>
                                <td class="px-5 py-3">
                                    <button
                                        type="button"
                                        class="inline-flex items-center gap-1 rounded-lg px-2 py-1 text-xs font-bold text-[#2f4b59] hover:bg-[#2f4b59]/10"
                                        @click="openUsages(coupon)"
                                    >
                                        {{ coupon.usage_count }} uso{{ coupon.usage_count === 1 ? '' : 's' }}
                                    </button>
                                </td>
                                <td class="px-5 py-3">
                                    <div class="flex items-center gap-2">
                                        <n-switch
                                            :value="coupon.is_active"
                                            size="small"
                                            :loading="togglingId === coupon.id"
                                            @update:value="(value) => toggleCoupon(coupon, value)"
                                        />
                                        <span
                                            class="text-xs font-semibold"
                                            :class="coupon.is_active ? 'text-emerald-600' : 'text-slate-400'"
                                        >
                                            {{ coupon.is_active ? 'Activo' : 'Inactivo' }}
                                        </span>
                                    </div>
                                </td>
                                <td class="px-5 py-3">
                                    <div class="flex items-center justify-end gap-2">
                                        <button
                                            type="button"
                                            class="inline-flex items-center gap-1 rounded-lg border border-slate-200 px-2.5 py-1.5 text-xs font-bold text-slate-600 hover:border-[#2f4b59]/40 hover:text-[#2f4b59]"
                                            @click="openEdit(coupon)"
                                        >
                                            <n-icon size="14"><CreateOutline /></n-icon>
                                            Editar
                                        </button>
                                        <button
                                            type="button"
                                            class="inline-flex items-center gap-1 rounded-lg border border-slate-200 px-2.5 py-1.5 text-xs font-bold text-slate-600 hover:border-red-300 hover:text-red-600 disabled:cursor-not-allowed disabled:opacity-40"
                                            :disabled="coupon.usage_count > 0"
                                            :title="coupon.usage_count > 0 ? 'Desactívalo en lugar de eliminarlo' : 'Eliminar cupón'"
                                            @click="removeCoupon(coupon)"
                                        >
                                            <n-icon size="14"><TrashOutline /></n-icon>
                                            Eliminar
                                        </button>
                                    </div>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>

                <div v-if="coupons.length === 0" class="p-10 text-center text-sm text-slate-400">
                    No hay cupones registrados. Crea el primero con el botón «Nuevo cupón».
                </div>
            </div>
        </div>

        <n-modal
            v-model:show="modalOpen"
            preset="card"
            :title="editingCoupon ? 'Editar cupón' : 'Nuevo cupón'"
            class="!rounded-2xl"
            style="width: 520px; max-width: 95vw;"
            :bordered="false"
        >
            <form class="space-y-4" @submit.prevent="submit">
                <div>
                    <label class="mb-1 block text-sm font-semibold text-slate-600">Código *</label>
                    <input
                        v-model="form.code"
                        type="text"
                        maxlength="50"
                        autocomplete="off"
                        class="w-full rounded-xl border border-slate-200 bg-white px-4 py-2.5 font-mono text-sm uppercase outline-none focus:border-[#4cc9f0] focus:ring-2 focus:ring-[#4cc9f0]/20"
                        placeholder="EJ. NODO10"
                    />
                    <p v-if="form.errors.code" class="mt-1 text-xs text-red-500">{{ form.errors.code }}</p>
                </div>

                <div>
                    <label class="mb-1 block text-sm font-semibold text-slate-600">Tipo de descuento *</label>
                    <n-select v-model:value="form.discount_type" :options="typeOptions" />
                    <p v-if="form.errors.discount_type" class="mt-1 text-xs text-red-500">{{ form.errors.discount_type }}</p>
                </div>

                <div>
                    <label class="mb-1 block text-sm font-semibold text-slate-600">{{ valueLabel }} *</label>
                    <input
                        v-model.number="form.discount_value"
                        type="number"
                        min="0.01"
                        step="0.01"
                        :max="form.discount_type === 'percentage' ? 100 : undefined"
                        class="w-full rounded-xl border border-slate-200 bg-white px-4 py-2.5 text-sm outline-none focus:border-[#4cc9f0] focus:ring-2 focus:ring-[#4cc9f0]/20"
                    />
                    <p v-if="form.errors.discount_value" class="mt-1 text-xs text-red-500">{{ form.errors.discount_value }}</p>
                </div>

                <div class="flex items-center justify-between rounded-xl border border-slate-200 px-4 py-3">
                    <div>
                        <p class="text-sm font-semibold text-slate-700">Cupón activo</p>
                        <p class="text-xs text-slate-400">Solo los cupones activos se pueden aplicar en el checkout.</p>
                    </div>
                    <n-switch v-model:value="form.is_active" />
                </div>

                <div class="flex justify-end gap-2 border-t border-slate-100 pt-4">
                    <button
                        type="button"
                        class="rounded-xl border border-slate-200 px-4 py-2 text-sm font-semibold text-slate-600 hover:bg-slate-50"
                        @click="modalOpen = false"
                    >
                        Cancelar
                    </button>
                    <button
                        type="submit"
                        class="inline-flex items-center gap-2 rounded-xl bg-[#2f4b59] px-4 py-2 text-sm font-bold text-white hover:bg-[#243a46] disabled:opacity-50"
                        :disabled="form.processing"
                    >
                        <n-icon size="16"><SaveOutline /></n-icon>
                        {{ form.processing ? 'Guardando…' : 'Guardar cupón' }}
                    </button>
                </div>
            </form>
        </n-modal>

        <n-modal
            v-model:show="usagesModalOpen"
            preset="card"
            :title="`Usos del cupón ${usagesCoupon?.code ?? ''}`"
            class="!rounded-2xl"
            style="width: 640px; max-width: 95vw;"
            :bordered="false"
        >
            <div v-if="usagesCoupon?.usages?.length" class="max-h-[70vh] space-y-3 overflow-y-auto pr-1">
                <div
                    v-for="usage in usagesCoupon.usages"
                    :key="usage.id"
                    class="rounded-xl border border-slate-200"
                >
                    <div class="flex flex-wrap items-center justify-between gap-2 border-b border-slate-100 bg-slate-50/70 px-4 py-2.5">
                        <div class="flex items-center gap-2">
                            <n-icon size="18" class="text-slate-400"><ListOutline /></n-icon>
                            <div>
                                <p class="font-mono text-sm font-bold text-slate-700">Folio {{ usage.folio }}</p>
                                <p class="text-[11px] text-slate-400">
                                    {{ usage.order?.paid_at ? `Pagado el ${formatDate(usage.order.paid_at)}` : formatDate(usage.created_at) }}
                                </p>
                            </div>
                        </div>
                        <Link
                            v-if="usage.order"
                            :href="route('online-orders.index', { order: usage.order.id })"
                            class="inline-flex items-center gap-1 rounded-lg border border-slate-200 px-2.5 py-1.5 text-[11px] font-bold text-[#2f4b59] transition-colors hover:border-[#2f4b59]/40 hover:bg-[#2f4b59]/5"
                        >
                            Ver pedido
                            <n-icon size="13"><ArrowForwardOutline /></n-icon>
                        </Link>
                    </div>

                    <div class="space-y-3 px-4 py-3">
                        <p v-if="usage.order?.customer_name" class="text-xs text-slate-500">
                            Comprador:
                            <span class="font-semibold text-slate-700">{{ usage.order.customer_name }}</span>
                        </p>

                        <div v-if="usage.order?.items?.length" class="space-y-2">
                            <div
                                v-for="item in usage.order.items"
                                :key="item.id"
                                class="flex items-center gap-2.5"
                            >
                                <div class="flex h-9 w-9 shrink-0 items-center justify-center overflow-hidden rounded-lg bg-slate-100 text-slate-300">
                                    <img v-if="item.image_url" :src="item.image_url" :alt="item.name" class="h-full w-full object-cover" />
                                    <n-icon v-else size="16"><CubeOutline /></n-icon>
                                </div>
                                <p class="min-w-0 flex-1 truncate text-xs font-medium text-slate-600">{{ item.name }}</p>
                                <span class="shrink-0 text-[11px] text-slate-400">
                                    {{ item.quantity }} × {{ amount(item.unit_price) }}
                                </span>
                            </div>
                        </div>

                        <div class="space-y-1 border-t border-slate-100 pt-2 text-xs">
                            <div class="flex justify-between text-slate-500">
                                <span>Total sin descuento</span>
                                <span class="font-semibold">{{ amount(usage.order?.subtotal) }}</span>
                            </div>
                            <div class="flex justify-between text-emerald-600">
                                <span>Descuento aplicado</span>
                                <span class="font-bold">-{{ amount(usage.discount_amount) }}</span>
                            </div>
                            <div class="flex justify-between text-slate-800">
                                <span class="font-semibold">Total con descuento</span>
                                <span class="font-bold">{{ amount(usage.order?.total) }}</span>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
            <p v-else class="py-6 text-center text-sm text-slate-400">Este cupón aún no tiene usos.</p>
        </n-modal>
    </AppLayout>
</template>
