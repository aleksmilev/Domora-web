<?php
declare(strict_types=1);

return [
    'title' => 'privacy.title',
    'metaDescription' => 'Как Домора обработва личните данни и използва бисквитки и съхранение в браузъра.',
    'lead' => 'privacy.lead',
    'sections' => [
        [
            'heading' => 'privacy.s1.h',
            'id' => null,
            'blocks' => [
                ['p', 'privacy.s1.p1'],
                ['ul', [
                    [['t', 'privacy.s1.li1'], ['s', 'shared.company']],
                    [['t', 'privacy.s1.li2'], ['s', 'shared.address']],
                    [['t', 'privacy.s1.li3'], ['s', 'shared.email']],
                    [['t', 'privacy.s1.li4'], ['s', 'shared.phone']],
                ]],
            ],
        ],
        [
            'heading' => 'privacy.s2.h',
            'id' => null,
            'blocks' => [
                ['p', 'privacy.s2.p1'],
                ['p', 'privacy.s2.p2'],
                ['p', 'privacy.s2.p3'],
            ],
        ],
        [
            'heading' => 'privacy.s3.h',
            'id' => null,
            'blocks' => [
                ['ul', ['privacy.s3.li1', 'privacy.s3.li2', 'privacy.s3.li3']],
            ],
        ],
        [
            'heading' => 'privacy.s4.h',
            'id' => null,
            'blocks' => [
                ['p', 'privacy.s4.p1'],
            ],
        ],
        [
            'heading' => 'privacy.s5.h',
            'id' => null,
            'blocks' => [
                ['p', 'privacy.s5.p1'],
                ['p', 'privacy.s5.p2'],
            ],
        ],
        [
            'heading' => 'privacy.s6.h',
            'id' => null,
            'blocks' => [
                ['p', 'privacy.s6.p1'],
                ['p', 'privacy.s6.p2'],
            ],
        ],
        [
            'heading' => 'privacy.s7.h',
            'id' => null,
            'blocks' => [
                ['p', 'privacy.s7.p1'],
                ['p', 'privacy.s7.p2'],
                ['p', 'privacy.s7.p3'],
            ],
        ],
        [
            'heading' => 'privacy.s8.h',
            'id' => null,
            'blocks' => [
                ['p', 'privacy.s8.p1'],
            ],
        ],
    ],
];
