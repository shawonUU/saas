<?php

// Codes refer to Accounting::DEFAULTS. Category keys are business_categories.slug.
$trade = [
    1150, 1230, 1300, 1440, 2100, 2200, 4000, 4100, 4200, 4210,
    5000, 5100, 6110, 6130,
];
$retail = [...$trade, 4010, 5070, 5080, 6100];
$onlineRetail = [...$retail, 1120, 1340, 5060, 6120];
$education = [
    1360, 2220, 3060, 3070, 3080, 4040, 4050, 4060, 4110, 4120,
    4130, 4140, 4150, 4190, 6070, 6200, 6210, 6220, 6240,
];

return [
    // Businesses without a matching category start with this same basic chart.
    'common' => [
        1000, 1010, 1100, 1110, 1200, 2000, 3000, 3010, 3030, 3040, 4230,
        6000, 6010, 6020, 6030, 6050, 6140,
    ],
    'categories' => [
        'retail' => $retail,
        'general-retail' => $retail,
        'ecommerce' => $onlineRetail,
        'online-store' => $onlineRetail,
        'clothing' => [...$retail, 1340, 5060],
        'grocery' => [...$retail, 1340, 5060, 5090],
        'pharmacy' => [...$trade, 1370, 4080, 5050, 5090],
        'restaurant' => [...$trade, 1310, 1340, 4030, 5040, 5060, 5090, 5120, 6040, 6230],

        // These profiles also work if the administrator adds a category with this slug.
        'education' => $education,
        'school' => $education,
        'college' => $education,
        'manufacturing' => [
            ...$trade, 1310, 1320, 1330, 1350, 1540, 4090, 5010, 5020,
            5030, 5060, 5070, 5110, 5120, 6090, 6250,
        ],
        'healthcare' => [1370, 1540, 4020, 4070, 4080, 5050, 6220, 6230],
        'service' => [2210, 4020, 6060, 6100, 6150],
    ],
];
