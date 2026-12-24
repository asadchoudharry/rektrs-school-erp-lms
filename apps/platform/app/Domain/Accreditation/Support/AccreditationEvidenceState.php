<?php

namespace App\Domain\Accreditation\Support;

final class AccreditationEvidenceState
{
    public const SUBMITTED = 'submitted';

    public const ACCEPTED = 'accepted';

    public const REVISION_REQUIRED = 'revision_required';

    public const REJECTED = 'rejected';

    public static function canTransition(?string $from, string $to): bool
    {
        return match ($from) {
            null => $to === self::SUBMITTED,
            self::SUBMITTED => in_array($to, [
                self::ACCEPTED,
                self::REVISION_REQUIRED,
                self::REJECTED,
            ], true),
            self::REVISION_REQUIRED => $to === self::SUBMITTED,
            default => false,
        };
    }

    /** @return list<string> */
    public static function statuses(): array
    {
        return [
            self::SUBMITTED,
            self::ACCEPTED,
            self::REVISION_REQUIRED,
            self::REJECTED,
        ];
    }
}
