<?php

declare(strict_types=1);

namespace App\Web\Order;

enum OrderStage
{
    case None;
    case InProgress;
    case Expired;
    case Canceled;
    case Completed;
}
