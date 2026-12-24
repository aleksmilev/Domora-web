<?php
declare(strict_types=1);

return [
    'title' => 'terms.title',
    'metaDescription' => 'Проект на общите условия за каталога на Домора.',
    'lead' => 'terms.lead',
    'sections' => [
        [
            'heading' => 'terms.s1.h',
            'id' => null,
            'blocks' => [
                [
                    'p',
                    'terms.s1.p1',
                ],
                [
                    'p',
                    'terms.s1.p2',
                ],
            ],
        ],
        [
            'heading' => 'terms.s2.h',
            'id' => null,
            'blocks' => [
                [
                    'p',
                    'terms.s2.p1',
                ],
            ],
        ],
        [
            'heading' => 'terms.s3.h',
            'id' => null,
            'blocks' => [
                [
                    'p',
                    [
                        [
                            't',
                            'terms.s3.p1.t1',
                        ],
                        [
                            'a',
                            'terms.s3.p1.a1',
                            '/delivery',
                        ],
                        [
                            't',
                            'terms.s3.p1.t2',
                        ],
                        [
                            'a',
                            'terms.s3.p1.a2',
                            '/payments',
                        ],
                        [
                            't',
                            'terms.s3.p1.t3',
                        ],
                        [
                            'a',
                            'terms.s3.p1.a3',
                            '/returns',
                        ],
                        [
                            't',
                            'terms.s3.p1.t4',
                        ],
                    ],
                ],
            ],
        ],
        [
            'heading' => 'terms.s4.h',
            'id' => null,
            'blocks' => [
                [
                    'p',
                    [
                        [
                            't',
                            'terms.s4.p1.t1',
                        ],
                        [
                            'a',
                            'terms.s4.p1.a1',
                            '/privacy',
                        ],
                        [
                            't',
                            'terms.s4.p1.t2',
                        ],
                    ],
                ],
            ],
        ],
    ],
];
