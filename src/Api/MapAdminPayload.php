<?php

declare(strict_types=1);

namespace App\Api;

use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\Validator\Constraints\GroupSequence;

/**
 * JSON payload of the admin API. Unknown fields (mass assignment) result in a field error (422);
 * the controller is then not reached.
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
