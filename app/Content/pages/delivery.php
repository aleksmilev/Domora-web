<?php
declare(strict_types=1);

return [
    'title' => 'delivery.title',
    'metaDescription' => 'Информация за доставка, монтаж и получаване от магазин.',
    'lead' => 'delivery.lead',
    'sections' => [
        [
            'heading' => 'delivery.s1.h',
            'id' => null,
            'blocks' => [
                [
                    'p',
                    'delivery.s1.p1',
                ],
                [
                    'p',
                    'delivery.s1.p2',
                ],
            ],
        ],
        [
            'heading' => 'delivery.s2.h',
            'id' => 'assembly',
            'blocks' => [
                [
                    'p',
                    'delivery.s2.p1',
                ],
                [
                    'p',
                    'delivery.s2.p2',
                ],
            ],
        ],
        [
            'heading' => 'delivery.s3.h',
            'id' => null,
            'blocks' => [
                [
                    'p',
                    [
                        [
                            't',
                            'delivery.s3.p1.t1',
                        ],
                        [
                            'a',
                            'delivery.s3.p1.a1',
                            '/stores',
                        ],
                        [
                            't',
                            'delivery.s3.p1.t2',
                        ],
                    ],
                ],
            ],
        ],
    ],
];
