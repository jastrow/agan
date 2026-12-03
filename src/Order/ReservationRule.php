<?php

declare(strict_types=1);

namespace App\Order;

use App\Entity\Article;
use App\Entity\Order;

/** Decides whether an article can be reserved for an order start. */
final readonly class ReservationRule
{
    /**
     * @param ?Order $ownExisting running order of the buyer that is canceled on restart
     *
     * @return ?UnavailabilityReason null if the article can be reserved
     */
    public function evaluate(?Article $article, \DateTimeImmutable $now, ?Order $ownExisting): ?UnavailabilityReason
    {
        if ($article === null) {
            return UnavailabilityReason::Unknown;
        }
        if ($article->isDeleted()) {
            return UnavailabilityReason::Deleted;
        }
        if ($article->isSold()) {
            return UnavailabilityReason::Sold;
        }

        $reservingOrder = $article->getActiveReservationOrder($now);
        if (
            $reservingOrder === null
            || ($ownExisting !== null && $reservingOrder->getId()->equals($ownExisting->getId()))
        ) {
            return null;
        }

        return UnavailabilityReason::Reserved;
    }
}
