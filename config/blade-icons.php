<?php

/*
| blade-ui-kit/blade-icons arrives with the admin panel (Filament) and would
| register its own <x-icon> component, which is the name of this site's icon
| component (resources/views/components/icon.blade.php). Give the package's
| component another name so ours keeps working. Only this key is overridden;
| the rest of the package config applies as shipped.
*/

return [
    'components' => [
        'disabled' => false,
        'default' => 'blade-icon',
    ],
];
