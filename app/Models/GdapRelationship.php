<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class GdapRelationship extends Model
{
    protected $fillable = [
        'client_id',
        'customer_tenant_id',
        'relationship_id',
        'display_name',
        'status',
        'duration',
        'auto_extend_duration',
        'created_at_graph',
        'activated_at_graph',
        'end_at_graph',
        'etag',
        'roles_json',
        'access_assignments_json',
        'approval_url',
        'synced_at',
    ];

    protected function casts(): array
    {
        return [
            'created_at_graph' => 'datetime',
            'activated_at_graph' => 'datetime',
            'end_at_graph' => 'datetime',
            'synced_at' => 'datetime',
            'roles_json' => 'array',
            'access_assignments_json' => 'array',
        ];
    }

    public function client(): BelongsTo
    {
        return $this->belongsTo(Client::class);
    }

    /**
     * Normalized shape shared with GdapRelationshipAssessor.
     *
     * @return array<string, mixed>
     */
    public function toAssessorArray(): array
    {
        return [
            'id' => $this->relationship_id,
            'etag' => $this->etag,
            'display_name' => $this->display_name,
            'status' => $this->status,
            'customer_tenant_id' => $this->customer_tenant_id,
            'duration' => $this->duration,
            'auto_extend' => (string) ($this->auto_extend_duration ?? ''),
            'created_at' => $this->created_at_graph?->toIso8601String(),
            'activated_at' => $this->activated_at_graph?->toIso8601String(),
            'end_at' => $this->end_at_graph?->toIso8601String(),
            'role_ids' => is_array($this->roles_json) ? $this->roles_json : [],
            'approval_url' => $this->approval_url,
        ];
    }
}
