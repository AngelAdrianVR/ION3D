<script setup>
import { computed } from 'vue';

const props = defineProps({
    brand: { type: String, default: 'generic' },
    size: { type: String, default: 'md' },
});

const dimensions = computed(() => {
    switch (props.size) {
        case 'sm':
            return { mastercard: 'h-5 w-8', visa: 'text-base', amex: 'text-[9px] px-1.5 py-0.5' };
        case 'lg':
            return { mastercard: 'h-9 w-14', visa: 'text-2xl', amex: 'text-sm px-2 py-1' };
        default:
            return { mastercard: 'h-7 w-11', visa: 'text-xl', amex: 'text-[11px] px-2 py-0.5' };
    }
});
</script>

<template>
    <div class="inline-flex items-center justify-end select-none" aria-hidden="true">
        <div v-if="brand === 'mastercard'" class="relative" :class="dimensions.mastercard">
            <span class="absolute left-0 top-0 h-full w-[62%] rounded-full bg-[#eb001b]"></span>
            <span class="absolute right-0 top-0 h-full w-[62%] rounded-full bg-[#f79e1b] mix-blend-screen"></span>
        </div>

        <span
            v-else-if="brand === 'visa'"
            class="font-black italic tracking-[-0.08em] text-current drop-shadow-sm"
            :class="dimensions.visa"
        >
            VISA
        </span>

        <span
            v-else-if="brand === 'amex'"
            class="rounded bg-[#016fd0] font-black uppercase tracking-tight text-white"
            :class="dimensions.amex"
        >
            AMEX
        </span>

        <svg v-else viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" class="h-6 w-8 opacity-70">
            <rect x="2.5" y="5" width="19" height="14" rx="2.5" />
            <path d="M2.5 10h19" />
            <path d="M6 15h3" />
        </svg>
    </div>
</template>
