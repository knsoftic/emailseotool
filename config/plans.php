<?php

return [

    /*
    | Shown before plan prices: "Rs 1,500". Prices are whole numbers and are
    | not charged online; the admin gives the plan after being paid.
    */

    'currency' => env('PLAN_CURRENCY', 'Rs'),

];
