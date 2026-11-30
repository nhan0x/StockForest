<?php

namespace App\Modules\SharedKernel\Infrastructure\Persistence;

use App\Modules\SharedKernel\Domain\Exception\DomainException;
use App\Modules\SharedKernel\Domain\Exception\SharedError;

/**
 * Eloquent guard cưỡng chế bảng chỉ-thêm (ADR-0004): chặn mọi update/delete ở tầng ứng dụng.
 */
trait AppendOnlyRecord
{
    public static function bootAppendOnlyRecord(): void
    {
        static::updating(static function (): never {
            throw new DomainException(SharedError::AppendOnlyViolation, 'Bảng chỉ-thêm không cho phép sửa bản ghi.');
        });

        static::deleting(static function (): never {
            throw new DomainException(SharedError::AppendOnlyViolation, 'Bảng chỉ-thêm không cho phép xoá bản ghi.');
        });
    }
}
