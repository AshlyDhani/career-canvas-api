{{--
    Drag-and-drop uploader (Alpine `fileUpload`). `model` is the Alpine path that
    holds the hosted URL; `error` is an Alpine expression for a server error.
--}}
@props(['kind', 'label', 'model', 'error' => 'null', 'pending' => 'false'])
<div x-data="fileUpload('{{ $kind }}')" x-modelable="value" x-model="{{ $model }}">
    <span class="mb-1.5 block text-[13px] font-semibold text-foreground">{{ $label }}</span>

    <div x-show="value" class="flex items-center gap-4 rounded-xl border border-border bg-background p-3">
        <span x-show="isPdf" class="flex size-16 shrink-0 items-center justify-center rounded-lg bg-brand-soft text-brand">
            <x-icon name="file-text" class="size-7" />
        </span>
        <template x-if="value && !isPdf">
            <img :src="value" alt="{{ $label }} preview" class="size-16 shrink-0 rounded-lg border border-border bg-white object-contain">
        </template>
        <div class="min-w-0 flex-1">
            <p class="text-sm font-semibold text-foreground" x-text="isPdf ? 'PDF flyer attached' : 'Image uploaded'"></p>
            <a :href="value" target="_blank" rel="noreferrer" class="block truncate text-xs text-brand hover:underline">View file</a>
        </div>
        <button type="button" :disabled="busy || {{ $pending }}" @click="pick()"
                class="rounded-lg border border-border px-3 py-1.5 text-xs font-semibold hover:border-brand/40 hover:text-brand disabled:opacity-60">
            <span x-text="busy ? 'Uploading...' : 'Replace'"></span>
        </button>
        <button type="button" :disabled="busy || {{ $pending }}" @click="remove()" aria-label="Remove {{ strtolower($label) }}"
                class="rounded-lg border border-border p-2 text-muted-foreground hover:border-destructive/40 hover:text-destructive disabled:opacity-60">
            <x-icon name="trash-2" class="size-4" />
        </button>
    </div>

    <button x-show="!value" type="button" :disabled="busy || {{ $pending }}" @click="pick()"
            @dragover.prevent="over = true" @dragleave="over = false" @drop.prevent="over = false; handle($event.dataTransfer.files[0])"
            class="flex w-full flex-col items-center justify-center gap-2 rounded-xl border-2 border-dashed px-4 py-7 text-center transition disabled:opacity-60"
            :class="over ? 'border-brand bg-brand-soft' : 'border-border bg-background hover:border-brand/50 hover:bg-brand-soft/40'">
        <span x-show="busy" class="text-brand"><x-icon name="loader-2" class="size-6 animate-spin" /></span>
        <span x-show="!busy" class="text-muted-foreground"><x-icon :name="$kind === 'logo' ? 'image-plus' : 'upload-cloud'" class="size-6" /></span>
        <span class="text-sm font-semibold text-foreground" x-text="busy ? 'Uploading...' : 'Click to upload or drag a file here'"></span>
    </button>

    <input x-ref="input" type="file" :accept="accept" class="sr-only" tabindex="-1" @change="handle($event.target.files[0])">

    <p x-show="error || {{ $error }}" role="alert" class="mt-1.5 flex items-start gap-1.5 text-xs text-destructive">
        <x-icon name="alert-circle" class="mt-px size-3.5 shrink-0" /> <span x-text="error || {{ $error }}"></span>
    </p>
    <p x-show="!(error || {{ $error }})" class="mt-1.5 text-xs text-muted-foreground" x-text="help"></p>
</div>
