<?php
declare(strict_types=1);

return [
    'title' => 'terms.title',
    'metaDescription' => 'Общи условия за използване на сайта и изпращане на поръчки.',
    'lead' => 'terms.lead',
    'sections' => [
        [
            'heading' => 'terms.s1.h',
            'id' => null,
            'blocks' => [
                ['ul', [
                    [['t', 'terms.s1.li1'], ['s', 'shared.company']],
                    [['t', 'terms.s1.li2'], ['s', 'shared.address']],
                    [['t', 'terms.s1.li3'], ['s', 'shared.email']],
                    [['t', 'terms.s1.li4'], ['s', 'shared.phone']],
                ]],
            ],
        ],
        [
            'heading' => 'terms.s2.h',
            'id' => null,
            'blocks' => [
                ['p', 'terms.s2.p1'],
            ],
        ],
        [
            'heading' => 'terms.s3.h',
            'id' => null,
            'blocks' => [
                ['p', 'terms.s3.p1'],
                ['p', 'terms.s3.p2'],
            ],
        ],
        [
            'heading' => 'terms.s4.h',
            'id' => null,
            'blocks' => [
                ['p', 'terms.s4.p1'],
            ],
        ],
        [
            'heading' => 'terms.s5.h',
            'id' => null,
            'blocks' => [
                ['p', [['t', 'terms.s5.p1.t1'], ['a', 'terms.s5.p1.a1', '/payments'], ['t', 'terms.s5.p1.t2']]],
            ],
        ],
        [
            'heading' => 'terms.s6.h',
            'id' => null,
            'blocks' => [
                ['p', [['t', 'terms.s6.p1.t1'], ['a', 'terms.s6.p1.a1', '/delivery'], ['t', 'terms.s6.p1.t2']]],
            ],
        ],
        [
            'heading' => 'terms.s7.h',
            'id' => null,
            'blocks' => [
                ['p', 'terms.s7.p1'],
            ],
        ],
        [
            'heading' => 'terms.s8.h',
            'id' => null,
            'blocks' => [
                ['p', [['t', 'terms.s8.p1.t1'], ['a', 'terms.s8.p1.a1', '/returns'], ['t', 'terms.s8.p1.t2']]],
            ],
        ],
        [
            'heading' => 'terms.s9.h',
            'id' => null,
            'blocks' => [
                ['p', [['t', 'terms.s9.p1.t1'], ['a', 'terms.s9.p1.a1', '/privacy'], ['t', 'terms.s9.p1.t2']]],
            ],
        ],
    ],
];
