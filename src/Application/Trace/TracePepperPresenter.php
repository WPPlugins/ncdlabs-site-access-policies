<?php

declare(strict_types=1);

namespace WPAccessPolicyManager\Application\Trace;

use WPAccessPolicyManager\Application\Pepper\PepperContext;
use WPAccessPolicyManager\Application\Pepper\PepperContextService;

/**
 * Maps Evaluation Trace outcomes to PePper via the shared PepperContextService.
 */
final class TracePepperPresenter implements TracePresentationPort
{
    public function __construct(
        private readonly PepperContextService $pepper = new PepperContextService(),
    ) {
    }

    public function pepperForOutcome(?string $outcome): array
    {
        $guidance = $this->pepper->resolve(new PepperContext(
            page: 'trace',
            outcome: $outcome,
        ));

        if ($guidance === null) {
            return ['pose' => 'checklist', 'caption' => ''];
        }

        return [
            'pose' => $guidance->pose->value,
            'caption' => $guidance->title,
            'message_key' => $guidance->messageKey,
            'body' => $guidance->body,
        ];
    }
}
