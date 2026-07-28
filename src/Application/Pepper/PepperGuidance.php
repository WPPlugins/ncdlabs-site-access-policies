<?php

declare(strict_types=1);

namespace WPAccessPolicyManager\Application\Pepper;

/**
 * Resolved PePper guidance (presentation consumes; engines do not).
 */
final readonly class PepperGuidance
{
    public function __construct(
        public string $messageKey,
        public PepperPoseId $pose,
        public string $title,
        public string $body,
        public string $severity,
        public bool $dismissible,
        public int $priority,
        public string $cta = '',
        public string $docsUrl = '',
        public string $motion = 'fade',
    ) {
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'message_key' => $this->messageKey,
            'pose' => $this->pose->value,
            'title' => $this->title,
            'body' => $this->body,
            'cta' => $this->cta,
            'severity' => $this->severity,
            'dismissible' => $this->dismissible,
            'priority' => $this->priority,
            'docs_url' => $this->docsUrl,
            'motion' => $this->motion,
        ];
    }
}
