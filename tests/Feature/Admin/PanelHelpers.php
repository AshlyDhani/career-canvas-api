<?php

use App\Models\User;

/*
| Helpers for the admin panel (Filament) tests. Required by each Panel*Test
| file; guarded so several requires never redeclare.
*/
if (! function_exists('panelAdmin')) {
    /** Create an admin and sign them in on the session guard the panel uses. */
    function panelAdmin(): User
    {
        $admin = User::factory()->admin()->create();
        test()->actingAs($admin);

        return $admin;
    }
}
