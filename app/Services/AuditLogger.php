<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\Company;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;

class AuditLogger
{
    /**
     * @param  array<string, mixed>|null  $metadata
     */
    public function log(
        ?Company $company,
        ?User $actor,
        string $action,
        ?Model $subject = null,
        ?array $metadata = null,
    ): AuditLog {
        return AuditLog::create([
            'company_id' => $company?->id,
            'actor_id' => $actor?->id,
            'action' => $action,
            'subject_type' => $subject ? $subject::class : null,
            'subject_id' => $subject?->getKey(),
            'metadata' => $metadata,
            'created_at' => now(),
        ]);
    }
}
