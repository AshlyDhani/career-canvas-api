{{--
    Country first, then a city list that follows the country, with "Other city"
    for the rest. Bound to `<form>.country / .city / .custom`. `needed` is an
    Alpine expression: true when the place is required.
--}}
@props(['form', 'needed' => 'false', 'cityLabel' => 'City'])
@php
    $show = $form.'Show';
    $pending = $form.'Pending';
    $countryErr = "countryError({$form}, {$show}, {$needed})";
    $cityErr = "cityError({$form}, {$show}, {$needed})";
    $serverErr = $form."Err('location')";
    $input = \App\Domains\Web\Support\FormUi::INPUT;
@endphp
<div class="grid gap-4 sm:grid-cols-2">
    <x-employer.field label="Country" for="{{ $form }}-country" :error="$countryErr" :required-x="$needed">
        <x-employer.select id="{{ $form }}-country" x-model="{{ $form }}.country" :empty="$form.'.country === \'\''"
                           @change="{{ $form }}.city = ''; {{ $form }}.custom = ''"
                           ::disabled="{{ $pending }}" ::aria-invalid="{{ $countryErr }} ? 'true' : null">
            <option value="">Select a country</option>
            <template x-for="name in countries" :key="name">
                <option :value="name" x-text="name" :selected="name === {{ $form }}.country" class="text-foreground"></option>
            </template>
        </x-employer.select>
    </x-employer.field>

    <div>
        <x-employer.field :label="$cityLabel" for="{{ $form }}-city" :required-x="$needed"
                          error="{{ $form }}.city !== otherCity ? {{ $cityErr }} : null">
            <x-employer.select id="{{ $form }}-city" x-model="{{ $form }}.city" :empty="$form.'.city === \'\''"
                               @change="if ({{ $form }}.city !== otherCity) {{ $form }}.custom = ''"
                               ::disabled="{{ $pending }} || !{{ $form }}.country">
                <option value="" x-text="{{ $form }}.country ? 'Select a city' : 'Choose a country first'"></option>
                <template x-for="name in cities({{ $form }}.country)" :key="name">
                    <option :value="name" x-text="name" :selected="name === {{ $form }}.city" class="text-foreground"></option>
                </template>
                <option :value="otherCity" :selected="{{ $form }}.city === otherCity" class="text-foreground">Other city...</option>
            </x-employer.select>
        </x-employer.field>
        <div x-show="{{ $form }}.city === otherCity" class="mt-2">
            <input aria-label="City name" x-model="{{ $form }}.custom" placeholder="Type the city"
                   :disabled="{{ $pending }}" :aria-invalid="{{ $cityErr }} ? 'true' : null" class="{{ $input }}">
            <p x-show="{{ $cityErr }}" x-text="{{ $cityErr }}" class="mt-1.5 text-xs text-destructive"></p>
        </div>
        <p x-show="{{ $serverErr }}" x-text="{{ $serverErr }}" class="mt-1.5 text-xs text-destructive"></p>
    </div>
</div>
