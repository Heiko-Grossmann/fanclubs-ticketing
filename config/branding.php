<?php

/*
| Color schemes a fanclub can choose from. Named by colors only, never by clubs.
| Every combination is checked against WCAG AA (tests/Unit/ColorSchemesTest.php):
| - primary: header and dark buttons, white text on it
| - accent: primary buttons, chips, borders; on_accent is the text color on it
| - accent_ink: accent used as text/outline on white (equals accent unless that is too light)
*/

return [
    'default' => 'red-white',

    'schemes' => [
        'red-white' => ['label' => 'Rot-Weiß', 'primary' => '#9e0b26', 'accent' => '#dc052d', 'on_accent' => '#ffffff', 'accent_ink' => '#dc052d'],
        'red-black' => ['label' => 'Rot-Schwarz', 'primary' => '#1c1c1c', 'accent' => '#d0101e', 'on_accent' => '#ffffff', 'accent_ink' => '#d0101e'],
        'black-yellow' => ['label' => 'Schwarz-Gelb', 'primary' => '#1c1c1c', 'accent' => '#fdd800', 'on_accent' => '#1c1c1c', 'accent_ink' => '#7a5c00'],
        'blue-white' => ['label' => 'Blau-Weiß', 'primary' => '#0b3c84', 'accent' => '#1660c4', 'on_accent' => '#ffffff', 'accent_ink' => '#1660c4'],
        'navy-red' => ['label' => 'Navy-Rot', 'primary' => '#0c2043', 'accent' => '#d40c3c', 'on_accent' => '#ffffff', 'accent_ink' => '#d40c3c'],
        'blue-black' => ['label' => 'Blau-Schwarz', 'primary' => '#141a24', 'accent' => '#1660c4', 'on_accent' => '#ffffff', 'accent_ink' => '#1660c4'],
        'green-white' => ['label' => 'Grün-Weiß', 'primary' => '#0d5a35', 'accent' => '#12804a', 'on_accent' => '#ffffff', 'accent_ink' => '#12804a'],
        'black-green' => ['label' => 'Schwarz-Grün', 'primary' => '#1c1c1c', 'accent' => '#12804a', 'on_accent' => '#ffffff', 'accent_ink' => '#12804a'],
        'green-red' => ['label' => 'Grün-Rot', 'primary' => '#1f5a3a', 'accent' => '#c0282c', 'on_accent' => '#ffffff', 'accent_ink' => '#c0282c'],
        'black-white' => ['label' => 'Schwarz-Weiß', 'primary' => '#1c1c1c', 'accent' => '#52525b', 'on_accent' => '#ffffff', 'accent_ink' => '#52525b'],
    ],
];
