<?php
declare(strict_types=1);

use App\Services\ListingQuery;
use App\Services\ListingResult;

/** @var array<string, mixed> $data */
/** @var ListingResult $result */
$result = $data['result'];
/** @var ListingQuery $query */
$query = $data['query'];

$formatEuro = static function (?int $cents): string {
    if ($cents === null) {
        return '';
    }
    $neg = $cents < 0;
    $cents = abs($cents);
    $euros = intdiv($cents, 100);
    $frac = $cents % 100;
    $out = (string) $euros . ',' . sprintf('%02d', $frac);
    return $neg ? '-' . $out : $out;
};

$facetGroups = $result->facets;
$sizeFacets = $facetGroups['size'] ?? [];
$typeFacets = $facetGroups['type'] ?? [];
$firmnessFacets = $facetGroups['firmness'] ?? [];
$heightFacets = $facetGroups['height'] ?? [];
$stockFacets = $facetGroups['stock'] ?? [];

$renderFacet = static function (array $facet, string $name): void {
    $id = (string) $facet['id'];
    $value = (string) $facet['value'];
    $label = (string) $facet['label'];
    $count = (int) $facet['count'];
    $checked = !empty($facet['checked']);
    $disabled = !empty($facet['disabled']);
    $countId = 'facet-count-' . $id;
    ?>
<label class="label-109"><input class="input-110" type="checkbox" id="<?= e($id) ?>" name="<?= e($name) ?>" value="<?= e($value) ?>"<?= $checked ? ' checked' : '' ?><?= $disabled ? ' disabled' : '' ?> aria-label="<?= e($label) ?>" aria-describedby="<?= e($countId) ?>"><span><?= e($label) ?></span><span class="facet-count" id="<?= e($countId) ?>" aria-label="<?= e(plural_products($count)) ?>"><?= e((string) $count) ?></span></label>
    <?php
};
?>
<aside class="aside-105" id="catalog-filters" aria-label="Филтри">
<div class="layout-106">Филтри</div>
<?php if ($result->showMattressFilters && !$result->hideSizeFacet && $sizeFacets !== []): ?>
<fieldset class="fieldset-107 mattress-filter size-filter"><legend class="legend-108">Размер (см)</legend>
<?php foreach ($sizeFacets as $facet): $renderFacet($facet, 'size[]'); endforeach; ?>
</fieldset>
<?php endif; ?>
<?php if ($result->showMattressFilters && $typeFacets !== []): ?>
<fieldset class="fieldset-107 mattress-filter"><legend class="legend-108">Вид</legend>
<?php foreach ($typeFacets as $facet): $renderFacet($facet, 'type[]'); endforeach; ?>
</fieldset>
<?php endif; ?>
<?php if ($result->showMattressFilters && $firmnessFacets !== []): ?>
<fieldset class="fieldset-107 mattress-filter"><legend class="legend-108">Твърдост</legend>
<?php foreach ($firmnessFacets as $facet): $renderFacet($facet, 'firmness[]'); endforeach; ?>
</fieldset>
<?php endif; ?>
<?php if ($result->showMattressFilters && $heightFacets !== []): ?>
<fieldset class="fieldset-107 mattress-filter"><legend class="legend-108">Височина</legend>
<?php foreach ($heightFacets as $facet): $renderFacet($facet, 'height[]'); endforeach; ?>
</fieldset>
<?php endif; ?>
<?php if ($stockFacets !== []): ?>
<fieldset class="fieldset-107"><legend class="legend-108">Наличност</legend>
<?php foreach ($stockFacets as $facet): $renderFacet($facet, 'stock[]'); endforeach; ?>
</fieldset>
<?php endif; ?>
<div class="layout-111"><span class="text-112">Цена, €</span><div class="layout-113"><label class="label-011" for="pmin">Цена от</label><input class="input-114" id="pmin" name="min" type="text" inputmode="decimal" placeholder="от" value="<?= e($formatEuro($query->minCents)) ?>"<?= $result->priceError ? ' aria-invalid="true"' : '' ?>><span aria-hidden="true">–</span><label class="label-011" for="pmax">Цена до</label><input class="input-114" id="pmax" name="max" type="text" inputmode="decimal" placeholder="до" value="<?= e($formatEuro($query->maxCents)) ?>"<?= $result->priceError ? ' aria-invalid="true"' : '' ?>></div></div>
<p id="filter-error" class="filter-error" role="alert"<?= $result->priceError ? '' : ' hidden' ?>><?= $result->priceError ? e(ListingResult::PRICE_ERROR_TEXT) : '' ?></p>
<div class="layout-115"><button class="button-116" type="submit">Покажи резултатите</button><a class="button-117" href="<?= e($result->clearAllUrl) ?>">Изчисти филтрите</a></div>
</aside>
