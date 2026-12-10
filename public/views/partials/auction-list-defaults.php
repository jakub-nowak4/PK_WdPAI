<?php
/**
 * Zmienne bloku listy aukcji (docs/api.md 1.8 i 2.2).
 * Z kontrolera (T-028): $auctionCards (list<AuctionSummary>), $brandOptions (list<Brand>),
 * $filters (q, brand, priceMax, sort), $page, $pages, $total; opcjonalnie $perPage (domyslnie 12) i $now.
 * Ustawia: $auctions, $brands, $filters, $page, $pages, $total, $perPage.
 */
// Nazwy zmiennych z AuctionController/DefaultController (T-028): $auctionCards i $brandOptions.
if (isset($auctionCards)) {
    $auctions = $auctionCards;
    $brands = $brandOptions ?? [];
}

// Marki jako slug => nazwa (kontroler moze podac tez liste obiektow Brand).
$brandOptions = [];
foreach ($brands ?? [] as $slug => $brand) {
    if ($brand instanceof \App\Model\Brand) {
        $brandOptions[$brand->getSlug()] = $brand->getName();
    } else {
        $brandOptions[(string) $slug] = (string) $brand;
    }
}
$brands = $brandOptions;

$filters = array_merge(['q' => '', 'brand' => '', 'priceMax' => '', 'sort' => 'ending'], $filters ?? []);
$total = (int) ($total ?? count($auctions));
$perPage = (int) ($perPage ?? 12);
$pages = max(1, (int) ($pages ?? ceil($total / $perPage)));
$page = max(1, (int) ($page ?? 1));
