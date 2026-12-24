<?php
declare(strict_types=1);

return [
    'title' => 'about.title',
    'metaDescription' => 'За Домора и каталога на мебели и матраци.',
    'lead' => 'about.lead',
    'sections' => [
        [
            'heading' => 'about.s1.h',
            'id' => null,
            'blocks' => [
                [
                    'p',
                    'about.s1.p1',
                ],
            ],
        ],
        [
            'heading' => 'about.s2.h',
            'id' => null,
            'blocks' => [
                [
                    'p',
                    'about.s2.p1',
                ],
            ],
        ],
        [
            'heading' => 'about.s3.h',
            'id' => null,
            'blocks' => [
                [
                    'p',
                    [
                        [
                            't',
                            'about.s3.p1.t1',
                        ],
                        [
                            'a',
                            'about.s3.p1.a1',
                            '/stores',
                        ],
                    ],
                ],
            ],
        ],
    ],
];
