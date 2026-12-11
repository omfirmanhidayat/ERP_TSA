<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One thing someone did: logging in or out, or a change made on the web or in the app. Never edited. */
class ActivityLog extends Model
{
    public const UPDATED_AT = null;

    public const EVENTS = [
        'login' => 'Masuk', 'logout' => 'Keluar', 'login_failed' => 'Gagal masuk',
        'create' => 'Tambah', 'update' => 'Ubah', 'delete' => 'Hapus', 'decide' => 'Keputusan', 'action' => 'Tindakan',
    ];

    public const MODULES = ['account' => 'Akun', 'hris' => 'HRIS', 'asset' => 'Aset', 'inventory' => 'Inventory', 'accounting' => 'Accounting', 'project' => 'Project', 'access' => 'Role & akses', 'system' => 'Sistem'];

    public const CHANNELS = ['web' => 'Web', 'app' => 'Aplikasi'];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['properties' => 'array', 'created_at' => 'immutable_datetime'];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
