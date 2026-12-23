<script setup>
import { nextTick, onMounted, ref, watch } from "vue";

const props = defineProps({
    modelValue: {
        type: String,
        default: "",
    },
    length: {
        type: Number,
        default: 6,
    },
    idPrefix: {
        type: String,
        default: "otp_digit",
    },
    autofocus: {
        type: Boolean,
        default: false,
    },
    disabled: {
        type: Boolean,
        default: false,
    },
    hasError: {
        type: Boolean,
        default: false,
    },
});

const emit = defineEmits(["update:modelValue", "complete"]);

const inputRefs = ref([]);
const digits = ref(Array(props.length).fill(""));

function syncFromModel(val) {
    const clean = String(val || "")
        .replace(/\D/g, "")
        .slice(0, props.length);
    digits.value = Array.from({ length: props.length }, (_, i) => clean[i] || "");
}

watch(
    () => props.modelValue,
    (val) => {
        const joined = digits.value.join("");
        const normalized = String(val || "").replace(/\D/g, "").slice(0, props.length);
        if (normalized !== joined) {
            syncFromModel(normalized);
        }
    },
    { immediate: true },
);

onMounted(() => {
    if (props.autofocus) {
        nextTick(() => {
            inputRefs.value[0]?.focus();
        });
    }
});

function emitValue() {
    const value = digits.value.join("");
    emit("update:modelValue", value);
    if (value.length === props.length) {
        emit("complete", value);
    }
}

function focusBox(index) {
    const clamped = Math.max(0, Math.min(props.length - 1, index));
    nextTick(() => {
        const el = inputRefs.value[clamped];
        if (el) {
            el.focus();
            el.select();
        }
    });
}

function focusFirstEmpty() {
    const emptyIdx = digits.value.findIndex((d) => !d);
    focusBox(emptyIdx === -1 ? props.length - 1 : emptyIdx);
}

function handleInput(index, event) {
    const raw = String(event.target.value || "").replace(/\D/g, "");

    if (!raw) {
        digits.value[index] = "";
        emitValue();
        return;
    }

    // Jika menerima tempelan multi-digit / AutoFill lengkap (6 digit)
    if (raw.length >= props.length) {
        const cleanFull = raw.slice(0, props.length);
        for (let i = 0; i < props.length; i++) {
            digits.value[i] = cleanFull[i] || "";
        }
        emitValue();
        focusBox(props.length - 1);
        return;
    }

    // Jika beberapa digit ditempel sekaligus atau mobile keyboard menambahkan karakter ke nilai lama
    const prev = digits.value[index];
    if (raw.length > 1 && prev && raw.length === 2 && raw[0] === prev) {
        digits.value[index] = raw[1];
        emitValue();
        if (index < props.length - 1) {
            focusBox(index + 1);
        }
        return;
    }

    if (raw.length > 1) {
        for (let offset = 0; offset < raw.length && index + offset < props.length; offset++) {
            digits.value[index + offset] = raw[offset];
        }
        emitValue();
        focusBox(Math.min(props.length - 1, index + raw.length));
        return;
    }

    digits.value[index] = raw;
    emitValue();
    if (index < props.length - 1) {
        focusBox(index + 1);
    }
}

function handleKeydown(index, event) {
    if (event.key === "Backspace") {
        if (digits.value[index]) {
            digits.value[index] = "";
            emitValue();
        } else if (index > 0) {
            digits.value[index - 1] = "";
            emitValue();
            focusBox(index - 1);
        }
        event.preventDefault();
        return;
    }

    if (event.key === "ArrowLeft") {
        if (index > 0) focusBox(index - 1);
        event.preventDefault();
        return;
    }

    if (event.key === "ArrowRight") {
        if (index < props.length - 1) focusBox(index + 1);
        event.preventDefault();
    }
}

function handlePaste(index, event) {
    event.preventDefault();
    const pasted = (event.clipboardData?.getData("text") || "").replace(/\D/g, "");
    if (!pasted) return;

    const startIdx = pasted.length >= props.length ? 0 : index;
    for (let offset = 0; offset < pasted.length && startIdx + offset < props.length; offset++) {
        digits.value[startIdx + offset] = pasted[offset];
    }
    emitValue();
    focusBox(Math.min(props.length - 1, startIdx + pasted.length));
}

function handleFocus(event) {
    event.target.select();
}

defineExpose({
    focusFirstEmpty,
    focus: () => focusBox(0),
});
</script>

<template>
    <div
        role="group"
        aria-label="Kode autentikasi 6 digit"
        class="grid grid-cols-6 gap-2 sm:gap-2.5"
    >
        <input
            v-for="(_, idx) in length"
            :key="idx"
            :id="`${idPrefix}_${idx}`"
            :ref="(el) => { if (el) inputRefs[idx] = el; }"
            :value="digits[idx]"
            type="text"
            inputmode="numeric"
            :autocomplete="idx === 0 ? 'one-time-code' : 'off'"
            maxlength="6"
            placeholder="0"
            :disabled="disabled"
            :aria-label="`Digit ke-${idx + 1} dari ${length}`"
            @input="handleInput(idx, $event)"
            @keydown="handleKeydown(idx, $event)"
            @paste="handlePaste(idx, $event)"
            @focus="handleFocus"
            :class="[
                'w-full h-12 rounded-xl border text-center text-lg font-mono font-bold transition-colors focus:outline-none focus:ring-2',
                hasError
                    ? 'border-rose-400 bg-rose-50/40 text-rose-900 focus:border-rose-600 focus:ring-rose-600/20'
                    : digits[idx]
                      ? 'border-blue-500/80 bg-white text-slate-900 focus:border-blue-600 focus:ring-blue-600/20'
                      : 'border-slate-300 bg-[#f8fafc] hover:bg-slate-100/70 focus:bg-white text-slate-900 placeholder:text-slate-400 focus:border-blue-600 focus:ring-blue-600/20',
            ]"
        />
    </div>
</template>
