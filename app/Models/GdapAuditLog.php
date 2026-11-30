<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class GdapAuditLog extends Model
{
    public $timestamps = false;

    protected $fillable = [
        'client_id',
        'user_id',
        'customer_tenant_id',
        'relationship_id',
        'action',
        'from_status',
        'to_status',
        'request_summary',
        'response_summary',
        'created_at',
    ];

    protected function casts(): array
    {
        return [
            'request_summary' => 'array',
            'response_summary' => 'array',
            'created_at' => 'datetime',
        ];
    }

    public function client(): BelongsTo
    {
        return $this->belongsTo(Client::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
