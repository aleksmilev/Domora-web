<?php
declare(strict_types=1);

return [
    'title' => 'payments.title',
    'metaDescription' => 'Начини на плащане и как работи поръчката през сайта.',
    'lead' => 'payments.lead',
    'sections' => [
        [
            'heading' => 'payments.s1.h',
            'id' => null,
            'blocks' => [
                [
                    'ul',
                    [
                        'payments.s1.li1',
                        'payments.s1.li2',
                        'payments.s1.li3',
                        'payments.s1.li4',
                    ],
                ],
            ],
        ],
        [
            'heading' => 'payments.s2.h',
            'id' => null,
            'blocks' => [
                [
                    'p',
                    [
                        [
                            't',
                            'payments.s2.p1.t1',
                        ],
                        [
                            'a',
                            'payments.s2.p1.a1',
                            '/stores',
                        ],
                        [
                            't',
                            'payments.s2.p1.t2',
                        ],
                    ],
                ],
            ],
        ],
    ],
];
