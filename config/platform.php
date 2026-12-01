<?php

return [
    /*
    | Suggestions for the plan field of a fanclub (free text; billing is manual for now).
    */
    'plans' => ['Testphase', 'Basis', 'Standard', 'Premium'],

    /*
    | Support sessions (platform staff in a fanclub's admin area) end automatically after this time.
    */
    'support_session_minutes' => (int) env('SUPPORT_SESSION_MINUTES', 120),
];
