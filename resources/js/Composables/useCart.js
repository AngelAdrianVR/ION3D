import { computed, reactive, watch } from 'vue';

const STORAGE_KEY = 'nodo3d_cart_v1';

const normalizeItem = (item) => ({
    id: Number(item.id),
    name: String(item.name ?? ''),
    sku: item.sku ?? null,
    price: Number(item.price) || 0,
    image: item.image ?? null,
    stock: Number.isFinite(Number(item.stock)) ? Number(item.stock) : null,
    quantity: Math.max(1, Math.min(Number(item.quantity) || 1, Number(item.stock) || 999)),
});

const readStorage = () => {
    if (typeof window === 'undefined') return [];

    try {
        const raw = window.localStorage.getItem(STORAGE_KEY);
        const parsed = raw ? JSON.parse(raw) : [];

        if (!Array.isArray(parsed)) return [];

        return parsed
            .filter((item) => item && item.id && Number(item.quantity) > 0)
            .map(normalizeItem);
    } catch {
        return [];
    }
};

const state = reactive({ items: readStorage() });

watch(
    () => state.items,
    (items) => {
        if (typeof window === 'undefined') return;

        try {
            window.localStorage.setItem(STORAGE_KEY, JSON.stringify(items));
        } catch {
            // El almacenamiento puede estar lleno o bloqueado; el carrito sigue funcionando en memoria.
        }
    },
    { deep: true }
);

if (typeof window !== 'undefined') {
    window.addEventListener('storage', (event) => {
        if (event.key === STORAGE_KEY) {
            state.items = readStorage();
        }
    });
}

const items = computed(() => state.items);
const itemCount = computed(() => state.items.length);
const totalUnits = computed(() => state.items.reduce((total, item) => total + item.quantity, 0));
const subtotal = computed(() => state.items.reduce((total, item) => total + item.price * item.quantity, 0));
const total = computed(() => subtotal.value);

const maxStockFor = (item) => {
    const stock = Number(item.stock);

    return Number.isFinite(stock) && stock > 0 ? stock : 999;
};

const addItem = (product, quantity = 1) => {
    const stock = Number(product.stock ?? product.stock_quantity);
    const maxStock = Number.isFinite(stock) && stock > 0 ? stock : 999;
    const qtyToAdd = Math.max(1, Math.min(Number(quantity) || 1, maxStock));

    const existing = state.items.find((item) => item.id === Number(product.id));

    if (existing) {
        existing.quantity = Math.min(existing.quantity + qtyToAdd, maxStock);
        existing.stock = Number.isFinite(stock) && stock > 0 ? stock : existing.stock;
        existing.price = Number(product.price) || existing.price;
        existing.image = product.image ?? existing.image;

        return;
    }

    state.items.push(
        normalizeItem({
            id: product.id,
            name: product.name,
            sku: product.sku,
            price: product.price,
            image: product.image,
            stock: maxStock,
            quantity: qtyToAdd,
        })
    );
};

const updateQuantity = (id, quantity) => {
    const item = state.items.find((entry) => entry.id === Number(id));

    if (!item) return;

    const nextQuantity = Number(quantity);

    if (!Number.isFinite(nextQuantity) || nextQuantity <= 0) {
        removeItem(id);

        return;
    }

    item.quantity = Math.min(Math.floor(nextQuantity), maxStockFor(item));
};

const removeItem = (id) => {
    const index = state.items.findIndex((item) => item.id === Number(id));

    if (index !== -1) {
        state.items.splice(index, 1);
    }
};

const clearCart = () => {
    state.items.splice(0, state.items.length);
};

const isInCart = (id) => state.items.some((item) => item.id === Number(id));

export const useCart = () => ({
    items,
    itemCount,
    totalUnits,
    subtotal,
    total,
    addItem,
    updateQuantity,
    removeItem,
    clearCart,
    isInCart,
});
