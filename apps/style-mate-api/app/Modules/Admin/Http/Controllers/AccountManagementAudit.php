<?php

namespace App\Modules\Admin\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class AccountManagementAudit
{
    /**
     * @param  array<string, mixed>  $old
     * @param  array<string, mixed>  $new
     */
    public static function record(Request $request, string $action, string $type, int $id, array $old, array $new): void
    {
        DB::table('admin_audit_logs')->insert([
            'manager_id' => $request->user()->id,
            'action' => $action,
            'subject_type' => $type,
            'subject_id' => (string) $id,
            'old_values' => json_encode($old, JSON_THROW_ON_ERROR),
            'new_values' => json_encode($new, JSON_THROW_ON_ERROR),
            'ip_address' => $request->ip(),
            'created_at' => now(),
        ]);
    }
}
