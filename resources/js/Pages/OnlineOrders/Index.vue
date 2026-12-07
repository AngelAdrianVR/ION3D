<script setup>
import { computed, h, onMounted, ref } from 'vue';
import { router } from '@inertiajs/vue3';
import AppLayout from '@/Layouts/AppLayout.vue';
import {
    NAlert, NButton, NCard, NDataTable, NDescriptions, NDescriptionsItem, NDivider, NIcon, NModal,
    NPagination, NSelect, NTag, NTimeline, NTimelineItem, createDiscreteApi
} from 'naive-ui';
import { ArrowForwardOutline, EyeOutline } from '@vicons/ionicons5';
import { format } from 'date-fns';

const props = defineProps({
    orders: { type: Object, required: true },
    initialOrderId: { type: Number, default: null },
});

const { notification } = createDiscreteApi(['notification']);

const paymentStatusMap = {
    paid: { label: 'Pagado', type: 'success' },
    pending: { label: 'Pendiente', type: 'warning' },
    failed: { label: 'Fallido', type: 'error' },
    cancelled: { label: 'Cancelado', type: 'error' },
};

const fulfillmentSteps = [
    { key: 'payment_received', label: 'Pago recibido', column: 'payment_received_at' },
    { key: 'in_process', label: 'En proceso', column: 'in_process_at' },
    { key: 'ready', label: 'Producto listo', column: 'ready_at' },
    { key: 'shipped', label: 'Enviado', column: 'shipped_at' },
    { key: 'delivered', label: 'Entregado', column: 'delivered_at' },
];

const statusOptions = fulfillmentSteps.map((step) => ({ label: step.label, value: step.key }));

const selectedOrderId = ref(null);
const showModal = ref(false);
const updatingStatus = ref(false);

const selectedOrder = computed(
    () => props.orders.data.find((order) => order.id === selectedOrderId.value) ?? null
);

const statusIndex = (order) => {
    if (!order?.fulfillment_status) {
        return order?.status === 'paid' ? 0 : -1;
    }

    return fulfillmentSteps.findIndex((step) => step.key === order.fulfillment_status);
};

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

const openOrder = (order) => {
    selectedOrderId.value = order.id;
    showModal.value = true;
};

const goToPage = (page) => {
    router.get('/online-orders', { page }, { preserveState: true, preserveScroll: true });
};

const updateStatus = (order, value) => {
    if (!order || !value || value === order.fulfillment_status) return;

    updatingStatus.value = true;

    router.put(
        route('online-orders.update-status', order.id),
        { status: value },
        {
            preserveScroll: true,
            preserveState: true,
            onSuccess: () => notification.success({ content: 'Estado actualizado correctamente', duration: 2500 }),
            onError: (errors) =>
                notification.error({
                    content: errors.status || 'No se pudo actualizar el estado del pedido',
                    duration: 3000,
                }),
            onFinish: () => {
                updatingStatus.value = false;
            },
        }
    );
};

const nextStatusInfo = (order) => {
    if (order.status !== 'paid') return null;

    const keys = fulfillmentSteps.map((step) => step.key);
    const current = order.fulfillment_status ?? 'payment_received';
    const index = keys.indexOf(current);

    if (index === -1 || index >= keys.length - 1) return null;

    const next = fulfillmentSteps[index + 1];

    return { value: next.key, label: next.label };
};

const rowProps = (row) => ({
    style: 'cursor: pointer;',
    onClick: () => openOrder(row),
});

onMounted(() => {
    if (!props.initialOrderId) return;

    const order = props.orders.data.find((item) => item.id === props.initialOrderId);

    if (order) {
        openOrder(order);
    }
});

const columns = [
    {
        title: 'Folio',
        key: 'folio',
        render: (row) =>
            h('div', { class: 'flex flex-col items-start gap-1' }, [
                h('span', { class: 'font-mono text-sm font-bold text-slate-600' }, row.folio || row.reference.slice(0, 8).toUpperCase()),
                row.is_test
                    ? h(
                          NTag,
                          { size: 'small', type: 'warning', bordered: false, round: true },
                          { default: () => 'Prueba' }
                      )
                    : null,
            ]),
    },
    {
        title: 'Cliente',
        key: 'customer_name',
        render: (row) =>
            h('div', null, [
                h('p', { class: 'font-semibold text-slate-700' }, row.customer_name),
                h('p', { class: 'text-xs text-slate-400' }, row.customer_phone),
            ]),
    },
    {
        title: 'Pago',
        key: 'status',
        render: (row) => {
            const status = paymentStatusMap[row.status] ?? { label: row.status, type: 'default' };

            return h(NTag, { type: status.type, bordered: false, round: true }, { default: () => status.label });
        },
    },
    {
        title: 'Estado del pedido',
        key: 'fulfillment_status',
        render: (row) => {
            if (!row.fulfillment_status_label) {
                return h('span', { class: 'text-xs text-slate-400' }, '—');
            }

            return h(
                NTag,
                {
                    type: row.fulfillment_status === 'delivered' ? 'success' : 'info',
                    bordered: false,
                    round: true,
                },
                { default: () => row.fulfillment_status_label }
            );
        },
    },
    {
        title: 'Total',
        key: 'total',
        render: (row) => h('span', { class: 'font-bold text-[#2f4b59]' }, amount(row.total)),
    },
    {
        title: 'Fecha',
        key: 'created_at',
        render: (row) => h('span', { class: 'text-sm text-slate-500' }, formatDate(row.created_at)),
    },
    {
        title: '',
        key: 'actions',
        render: (row) => {
            const next = nextStatusInfo(row);

            return h('div', { class: 'flex items-center gap-1' }, [
                next
                    ? h(
                          NButton,
                          {
                              size: 'small',
                              quaternary: true,
                              circle: true,
                              type: 'primary',
                              title: `Pasar a ${next.label}`,
                              onClick: (event) => {
                                  event.stopPropagation();
                                  updateStatus(row, next.value);
                              },
                          },
                          { icon: () => h(NIcon, null, { default: () => h(ArrowForwardOutline) }) }
                      )
                    : null,
                h(
                    NButton,
                    {
                        size: 'small',
                        quaternary: true,
                        circle: true,
                        title: 'Ver detalle',
                        onClick: (event) => {
                            event.stopPropagation();
                            openOrder(row);
                        },
                    },
                    { icon: () => h(NIcon, null, { default: () => h(EyeOutline) }) }
                ),
            ]);
        },
    },
];
</script>

<template>
    <AppLayout title="Pedidos">
        <template #header>
            <div>
                <h2 class="text-xl font-bold text-slate-800 tracking-tight">Pedidos</h2>
                <p class="text-sm text-slate-500">Compras en línea, estados de pago, entrega y seguimiento.</p>
            </div>
        </template>

        <n-card class="!rounded-2xl shadow-sm">
            <n-data-table
                :columns="columns"
                :data="orders.data"
                :bordered="false"
                :row-key="(row) => row.id"
                :row-props="rowProps"
                :scroll-x="1100"
            />

            <div v-if="orders.data.length === 0" class="text-center py-10 text-slate-400">
                Aún no hay pedidos en línea.
            </div>

            <div v-if="orders.last_page > 1" class="flex justify-center mt-6">
                <n-pagination
                    :page="orders.current_page"
                    :page-count="orders.last_page"
                    @update:page="goToPage"
                />
            </div>
        </n-card>

        <n-modal v-model:show="showModal" preset="card" title="Detalle del pedido" class="w-full max-w-3xl">
            <div v-if="selectedOrder" class="space-y-6">
                <div class="flex items-start justify-between gap-4 flex-wrap">
                    <div>
                        <p class="text-xs uppercase tracking-wider text-slate-400">Folio</p>
                        <p class="font-mono text-base font-bold break-all text-slate-700">#{{ selectedOrder.folio || selectedOrder.reference.slice(0, 8).toUpperCase() }}</p>
                        <p class="text-xs text-slate-400 mt-1">Creado el {{ formatDate(selectedOrder.created_at) }}</p>
                    </div>
                    <div class="flex items-center gap-2">
                        <n-tag v-if="selectedOrder.is_test" type="warning" :bordered="false" round>Prueba</n-tag>
                        <n-tag
                            :type="(paymentStatusMap[selectedOrder.status] ?? {}).type ?? 'default'"
                            :bordered="false"
                            round
                        >
                            {{ (paymentStatusMap[selectedOrder.status] ?? {}).label ?? selectedOrder.status }}
                        </n-tag>
                    </div>
                </div>

                <n-descriptions label-placement="left" :column="1" bordered size="small">
                    <n-descriptions-item label="Cliente">{{ selectedOrder.customer_name }}</n-descriptions-item>
                    <n-descriptions-item label="Teléfono">{{ selectedOrder.customer_phone }}</n-descriptions-item>
                    <n-descriptions-item label="Correo">{{ selectedOrder.customer_email || '—' }}</n-descriptions-item>
                    <n-descriptions-item label="Domicilio">{{ addressText(selectedOrder.shipping_address) }}</n-descriptions-item>
                    <n-descriptions-item label="Notas">{{ selectedOrder.notes || '—' }}</n-descriptions-item>
                    <n-descriptions-item label="Método">
                        {{ selectedOrder.payment_method === 'development' ? 'Simulado (desarrollo)' : 'Mercado Pago' }}
                    </n-descriptions-item>
                    <n-descriptions-item label="Referencia MP">{{ selectedOrder.mp_payment_id || '—' }}</n-descriptions-item>
                    <n-descriptions-item v-if="selectedOrder.mp_order_id" label="Orden MP">{{ selectedOrder.mp_order_id }}</n-descriptions-item>
                    <n-descriptions-item v-if="selectedOrder.paid_at" label="Pagado el">{{ formatDate(selectedOrder.paid_at) }}</n-descriptions-item>
                </n-descriptions>

                <div>
                    <h4 class="font-bold text-slate-700 mb-3">Productos</h4>
                    <div class="space-y-2">
                        <div v-for="item in selectedOrder.items" :key="item.id" class="flex items-center justify-between gap-3 text-sm">
                            <div class="flex items-center gap-3 min-w-0">
                                <div class="w-10 h-10 rounded-lg overflow-hidden bg-slate-100 shrink-0">
                                    <img v-if="item.image_url" :src="item.image_url" :alt="item.name" class="w-full h-full object-cover" />
                                </div>
                                <div class="min-w-0">
                                    <p class="font-semibold text-slate-700 truncate">{{ item.name }}</p>
                                    <p class="text-xs text-slate-400">{{ item.quantity }} × {{ amount(item.unit_price) }}</p>
                                </div>
                            </div>
                            <span class="font-bold text-[#2f4b59]">{{ amount(item.unit_price * item.quantity) }}</span>
                        </div>
                    </div>

                    <n-divider />

                    <div class="flex justify-between items-end">
                        <span class="text-sm text-slate-500">Total</span>
                        <span class="text-xl font-extrabold text-[#2f4b59]">{{ amount(selectedOrder.total) }}</span>
                    </div>
                </div>

                <div>
                    <div class="flex items-center justify-between gap-4 mb-3 flex-wrap">
                        <h4 class="font-bold text-slate-700">Estado del pedido</h4>
                        <n-select
                            v-if="selectedOrder.status === 'paid'"
                            :value="selectedOrder.fulfillment_status || 'payment_received'"
                            :options="statusOptions"
                            size="small"
                            class="w-52"
                            :loading="updatingStatus"
                            :disabled="updatingStatus"
                            @update:value="(value) => updateStatus(selectedOrder, value)"
                        />
                    </div>

                    <n-alert v-if="selectedOrder.status !== 'paid'" type="warning" :bordered="false">
                        El pago aún no está confirmado. El estado del pedido se habilitará cuando se reciba el pago.
                    </n-alert>

                    <template v-else>
                        <n-timeline>
                            <n-timeline-item
                                v-for="(step, index) in fulfillmentSteps"
                                :key="step.key"
                                :type="index <= statusIndex(selectedOrder) ? 'success' : 'default'"
                                :title="step.label"
                                :content="selectedOrder[step.column] ? formatDate(selectedOrder[step.column]) : 'Pendiente'"
                            />
                        </n-timeline>

                        <p v-if="selectedOrder.status_updated_at" class="text-xs text-slate-400 mt-2">
                            Última actualización: {{ formatDate(selectedOrder.status_updated_at) }}
                            <span v-if="selectedOrder.status_updated_by_name">por {{ selectedOrder.status_updated_by_name }}</span>
                        </p>
                    </template>
                </div>
            </div>
        </n-modal>
    </AppLayout>
</template>
