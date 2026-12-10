<?php

declare(strict_types=1);

namespace App\Service;

use App\Model\Auction;
use App\Model\Bid;
use App\Model\Money;

/*
Czyste reguły oferty (docs/motobid.md, reguły 2 i 4): bez bazy, transakcji i tłumaczeń, tylko modele i czas
przekazany z zewnątrz. Dzięki temu da się je testować jednostkowo. Kolejność kroków transakcji, blokady i komunikaty
błędów zostają w BidService. Kwoty w groszach.
*/
final class BidRules
{
    // Oferta przyjęta, gdy do końca zostało nie więcej niż tyle sekund, przedłuża aukcję o EXTEND_SECONDS.
    public const EXTEND_WINDOW_SECONDS = 30;
    public const EXTEND_SECONDS = 30;

    /**
     * Najmniejsza przyjęta oferta: pierwsza musi osiągnąć cenę wywoławczą, kolejne cenę prowadzącego + minimalny krok.
     * Wynik nie przekracza Money::MAX_GROSZE (gdy lider jest blisko granicy, nikt już go nie przebije).
     */
    public function minNextBid(Auction $auction, ?Bid $leading): int
    {
        $min = $leading === null
            ? $auction->getStartingPrice()->grosze()
            : $leading->getAmount()->grosze() + $auction->getMinIncrement()->grosze();

        return min($min, Money::MAX_GROSZE);
    }

    /**
     * Największa przyjęta oferta: po zapisie widok auction_summary liczy minNextBid = oferta + krok, a Money nie
     * przyjmuje więcej niż MAX_GROSZE, więc większa oferta byłaby odrzucona. Nigdy ujemna.
     */
    public function maxAllowed(Auction $auction): int
    {
        return max(0, Money::MAX_GROSZE - $auction->getMinIncrement()->grosze());
    }

    // Anti-sniping liczy od końca zapisanego w bazie i czasu bazy, nie przeglądarki.
    public function shouldExtend(\DateTimeImmutable $endsAt, \DateTimeImmutable $now): bool
    {
        return $endsAt <= $now->modify('+' . self::EXTEND_WINDOW_SECONDS . ' seconds');
    }
}
