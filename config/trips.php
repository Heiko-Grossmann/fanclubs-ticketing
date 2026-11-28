<?php

return [

    /*
    | Default ticket categories for new trips, in this order. Each fanclub can
    | override them in its admin settings (fanclubs.settings.default_trip_categories).
    | quantity and price (EUR) are optional suggestions.
    */
    'default_categories' => [
        ['name' => 'Stehplatz', 'quantity' => null, 'price' => null],
        ['name' => 'Sitzplatz', 'quantity' => null, 'price' => null],
        ['name' => 'Sitzplatz ermäßigt', 'quantity' => null, 'price' => null],
    ],

    /** Upper bounds used in validation. */
    'max_categories' => 10,
    'max_bus_seats' => 500,

];
