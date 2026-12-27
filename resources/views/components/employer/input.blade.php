{{--
    A text input bound to `<form>.<name>` of the dashboard component. It marks
    itself touched on blur; errors come from `<form>Err(name)`. `check` shows a
    tick once a validated field looks right. `blur` is extra Alpine to run on blur.
--}}
@props(['label', 'form', 'name', 'type' => 'text', 'placeholder' => null, 'hint' => null, 'required' => false, 'inputmode' => null, 'autocomplete' => null, 'check' => false, 'blur' => null])
@php
    $id = $form.'-'.$name;
    $err = $form."Err('".$name."')";
    $good = $form."Good('".$name."')";
    $onBlur = $blur ?? $form."Touched['".$name."'] = true";
@endphp
<x-employer.field :label="$label" :for="$id" :hint="$hint" :error="$err" :required="$required" {{ $attributes }}>
    <div class="relative">
        <input id="{{ $id }}" type="{{ $type }}" x-model="{{ $form }}.{{ $name }}"
               @if ($inputmode) inputmode="{{ $inputmode }}" @endif
               @if ($autocomplete) autocomplete="{{ $autocomplete }}" @endif
               @if ($placeholder) placeholder="{{ $placeholder }}" @endif
               :disabled="{{ $form }}Pending" :aria-invalid="{{ $err }} ? 'true' : null"
               @blur="{{ $onBlur }}"
               class="{{ \App\Domains\Web\Support\FormUi::INPUT }}" @if ($check) :class="{{ $good }} && 'pr-9'" @endif>
        @if ($check)
            <span x-show="{{ $good }}" class="pointer-events-none absolute right-3 top-1/2 -translate-y-1/2 text-emerald-600" aria-label="Looks good">
                <x-icon name="check" class="size-4" />
            </span>
        @endif
    </div>
</x-employer.field>
