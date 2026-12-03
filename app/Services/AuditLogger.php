<?php

namespace App\Services;

use App\Models\AuditLog;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Request;

class AuditLogger
{
    public function log(
        string $action,
        string $message,
        ?Model $auditable = null,
        ?string $module = null,
        array $meta = []
    ): AuditLog {
        return AuditLog::query()->create([
            'user_id' => Auth::id(),
            'action' => $action,
            'auditable_type' => $auditable ? $auditable::class : null,
            'auditable_id' => $auditable?->getKey(),
            'module' => $module,
            'message' => $message,
            'meta' => $meta ?: null,
            'ip_address' => Request::ip(),
        ]);
    }
}
