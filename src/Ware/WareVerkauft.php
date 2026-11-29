<?php

declare(strict_types=1);

namespace App\Ware;

/**
 * Eine verkaufte Ware ist weder änderbar noch löschbar.
 */
final class WareVerkauft extends \DomainException
{
    public function __construct()
    {
        parent::__construct('Ware bereits verkauft');
    }
}
