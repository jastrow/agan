<?php

declare(strict_types=1);

namespace App\Article;

/** A sold article can neither be changed nor deleted. */
final class ArticleSold extends \DomainException
{
    public function __construct()
    {
        parent::__construct('Ware bereits verkauft');
    }
}
