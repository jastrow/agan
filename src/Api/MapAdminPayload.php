<?php

declare(strict_types=1);

namespace App\Api;

use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\Validator\Constraints\GroupSequence;

/**
 * JSON-Payload der Admin-API. Unbekannte Felder (Mass Assignment) ergeben einen Feldfehler (422),
 * der Controller wird dann nicht erreicht.
 */
#[\Attribute(\Attribute::TARGET_PARAMETER)]
final class MapAdminPayload extends MapRequestPayload
{
    /**
     * @param string|GroupSequence|array<string>|null $validationGroups
     */
    public function __construct(string|GroupSequence|array|null $validationGroups = null)
    {
        parent::__construct(
            acceptFormat: 'json',
            serializationContext: ['allow_extra_attributes' => false, 'collect_extra_attributes_errors' => true],
            validationGroups: $validationGroups,
        );
    }
}
