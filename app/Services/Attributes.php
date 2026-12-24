<?php
declare(strict_types=1);

namespace App\Services;

final class Attributes
{
    /** @var array<string, string> */
    public const TYPES = [
        'ty0' => 'Покет пружини',
        'ty1' => 'Бонел пружини',
        'ty2' => 'Пяна и мемори пяна',
        'ty3' => 'Латекс и кокос',
    ];

    /** @var array<string, string> */
    public const FIRMNESS = [
        'fm0' => 'Мек',
        'fm1' => 'Среден',
        'fm2' => 'Твърд',
    ];

    /** @var array<string, string> */
    public const HEIGHTS = [
        'ht0' => 'до 20 см',
        'ht1' => '21–24 см',
        'ht2' => 'над 24 см',
    ];

    /** @var array<string, string> */
    public const STOCK = [
        'st0' => 'В наличност',
        'st1' => 'По поръчка',
    ];

    /** @var list<string> */
    public const STANDARD_SIZES = ['82/190', '90/200', '120/200', '140/200', '160/200', '180/200'];

    /** Sort labels copied verbatim from demo/category.html `#srt` options. */
    /** @var array<int, string> */
    public const SORTS = [
        0 => 'Препоръчани',
        1 => 'Цена: възходящо',
        2 => 'Цена: низходящо',
        3 => 'Най-голямо намаление',
    ];

    /** @var list<string> */
    public const RESERVED_CATEGORY_SLUGS = ['offers', 'unknown', 'all', 'home'];
}
