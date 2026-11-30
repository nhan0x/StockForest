<?php

namespace App\Modules\SharedKernel\Domain\Exception;

enum SharedError: string implements ErrorCode
{
    case InvalidReason = 'shared.invalid_reason';
    case PersonalDataNotAllowed = 'shared.personal_data_not_allowed';
    case DayClosed = 'shared.day_closed';
    case AppendOnlyViolation = 'shared.append_only_violation';
    case DuplicateSource = 'shared.duplicate_source';
    case AuditMissing = 'shared.audit_missing';
    case ValidationFailed = 'shared.validation_failed';
    case IdempotencyConflict = 'shared.idempotency_conflict';

    public function value(): string
    {
        return $this->value;
    }
}
