<?php

return [
    // Staff seats per shop (owner included) until plans set their own limits.
    'staff_seats' => (int) env('KOLEKODER_STAFF_SEATS', 5),
];
