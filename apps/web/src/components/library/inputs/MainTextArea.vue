<template>
    <div class="main-textarea">
        <label class="title--small" :for="resolvedInputId">
            {{ title }}
        </label>
        <div class="inner-textarea padding--x-small"
            :class="`brs--${borderRadius} ${readonly ? 'disabled' : ''}`">
            <textarea
                :id="resolvedInputId"
                :name="name || undefined"
                :maxLength="maxLength"
                :rows="rows"
                v-model="localValue"
                ref="textarea"
                :readonly="readonly"
                :placeholder="placeholder"
                :aria-description="toolParamDescription || undefined"
                :toolparamdescription="toolParamDescription || undefined"
                class="width--full"
                @input="updateValue($event?.target?.value)"
            />
        </div>
    </div>
</template>

<script lang="ts">
import { defineComponent } from 'vue';

export default defineComponent({
    name: 'MainTextArea',

    components: {
    },

    props: {
        borderRadius: {
            type: String,
            default: 'small'
        },

        title: {
            type: String
        },

        name: {
            type: String,
            default: ""
        },

        inputId: {
            type: String,
            default: undefined
        },

        toolParamDescription: {
            type: String,
            default: ""
        },

        maxLength: {
            type: Number,
            default: 1000
        },

        rows: {
            type: Number,
            default: 5
        },

        placeholder: {
            type: String
        },

        readonly: {
            type: Boolean,
            default: false
        },
        
        modelValue: {
            type: String,
        },
    },

    data() {
        return {
            autoInputId: `main-textarea-${Math.random().toString(36).slice(2, 9)}`,
        };
    },

    computed: {
        resolvedInputId(): string {
            if (this.inputId) return this.inputId;
            if (this.name) return `main-textarea-${this.name}`;
            return this.autoInputId;
        },
        localValue: {
            get(): any {
                return this.modelValue;
            },

            set(value: any) {
                this.$emit('update:modelValue', value);
            },
        },
    },

    methods: {
        updateValue(value: any) {
            this.localValue = value;
        },
    }
});
</script>

<style lang="scss" scoped>
.main-textarea {
    p,
    label.title--small {
        display: block;
        margin-bottom: 5px;
    }

    .inner-textarea {
        padding: 10px 15px;
        position: relative;
        background-color: white;

        textarea {
            font-size: .9em;
            background-color: white;
            outline: none;
            border: none;
            resize: none;
        }

        .textarea-icon-wrapper {
            position: absolute;
            top: 7px;
            left: 10px;
        }

        .textarea-filler {
            min-height: 22px;
        }
    }
}
</style>