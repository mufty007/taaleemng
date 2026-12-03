<?php

namespace App\Support\Messaging;

/**
 * What to tell a parent, written once for email (subject, paragraphs and a button) and
 * once for SMS (one short text).
 */
final readonly class ParentMessage
{
    /**
     * @param  list<string>  $paragraphs
     */
    public function __construct(
        public string $subject,
        public array $paragraphs,
        public string $sms,
        public ?string $actionText = null,
        public ?string $actionUrl = null,
    ) {}
}
