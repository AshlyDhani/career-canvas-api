{{--
    Label + control + hint or error. `error`, `hint-x` and `required-x` are
    Alpine expressions; `hint` is plain text.
--}}
@props(['label', 'for' => null, 'hint' => null, 'hintX' => null, 'error' => null, 'required' => false, 'requiredX' => null])
<div {{ $attributes }}>
    <label @if ($for) for="{{ $for }}" @endif class="mb-1.5 block text-[13px] font-semibold text-foreground">
        {{ $label }}@if ($required || $requiredX)<span class="ml-0.5 text-destructive" aria-hidden="true" @if ($requiredX) x-show="{{ $requiredX }}" @endif>*</span>@endif
    </label>
    {{ $slot }}
    @if ($error)
        <p x-show="{{ $error }}" role="alert" class="mt-1.5 flex items-start gap-1.5 text-xs text-destructive">
            <x-icon name="alert-circle" class="mt-px size-3.5 shrink-0" /> <span x-text="{{ $error }}"></span>
        </p>
    @endif
    @if ($hint || $hintX)
        <p class="mt-1.5 text-xs text-muted-foreground" @if ($error) x-show="!({{ $error }})" @endif @if ($hintX) x-text="{{ $hintX }}" @endif>{{ $hint }}</p>
    @endif
</div>
