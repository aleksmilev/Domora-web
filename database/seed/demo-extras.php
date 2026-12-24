<?php
declare(strict_types=1);

return [
    'category_alts' => [
        'mattresses' => 'Бял матрак на легло, примерна продуктова снимка',
        'beds' => 'Тапицирано двойно легло в светла спалня',
        'bedrooms' => 'Модерна спалня с дървен интериор',
        'sofas' => 'Сив ъглов диван в дневна',
        'wardrobes' => 'Гардероб с плъзгащи врати в модерен интериор',
        'dining' => 'Трапезна маса със столове в неутрални тонове',
    ],
    'pocket_gallery' => [
        ['mattress-detail', 'Капитонирана повърхност на бял матрак'],
        ['foam-cutaway', 'Примерен напречен разрез на матрак със слоеве пяна'],
        ['mattress-alt', 'Бял капитониран матрак в съвременна спалня'],
    ],
    'cutout_images' => ['mattress'],
    'default_sizes' => ['pocket' => '160/200'],
    'standard_sizes' => ['82/190', '90/200', '120/200', '140/200', '160/200', '180/200'],
    'size_factors' => [1, 1.08, 1.24, 1.37, 1.48, 1.65],
    'content_images' => [
        'home.hero' => ['hero', 'Светла спалня с уютно двойно легло'],
        'home.banner.0' => ['bedroom', 'Модерна спалня с дървен интериор'],
        'home.banner.1' => ['sofa', 'Сив ъглов диван в дневна'],
        'shared.showroom' => ['showroom', 'Примерен интериор на мебелен шоурум'],
    ],
    'home' => [
        'sections' => ['hero', 'services', 'categories', 'offers', 'guides', 'popular', 'stores'],
        'hidden' => [],
        'featured' => ['pocket', 'storage-bed', 'corner-sofa', 'sliding-wardrobe'],
        'popular' => ['bonnell', 'cold-foam', 'coconut', 'topper'],
    ],
];
