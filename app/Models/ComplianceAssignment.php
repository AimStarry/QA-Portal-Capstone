<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ComplianceAssignment extends Model
{
    use HasFactory;

    protected $fillable = [
        'compliance_record_id',
        'program_id',
        'responsible_unit_id',
        'school_name',
        'status',
        'approval_state',
        'document_link',
        'pending_document_link',
        'action_plan',
        'rejection_reason',
    ];

    protected $attributes = [
        'status' => 'Resolution and Tracking',
    ];

    /**
     * Get the compliance record for this assignment.
     */
    public function complianceRecord(): BelongsTo
    {
        return $this->belongsTo(ComplianceRecord::class, 'compliance_record_id', 'compliance_record_id');
    }

    /**
     * Get the program for this assignment.
     */
    public function program(): BelongsTo
    {
        return $this->belongsTo(Program::class, 'program_id', 'program_id');
    }

    /**
     * Get the responsible unit for this assignment.
     */
    public function responsibleUnit(): BelongsTo
    {
        return $this->belongsTo(ResponsibleUnit::class, 'responsible_unit_id', 'responsible_unit_id');
    }

    /**
     * Check if this cell submission is fully approved / accomplished.
     */
    public function isCompliant(): bool
    {
        return $this->status === 'Accomplished' && $this->approval_state !== 'Pending Approval';
    }

    /**
     * Check if this cell submission is pending QA Admin approval.
     */
    public function isPendingApproval(): bool
    {
        return $this->approval_state === 'Pending Approval';
    }

    /**
     * Check if this cell submission has been rejected and needs revision.
     */
    public function isRejected(): bool
    {
        return $this->approval_state === 'Rejected';
    }

    /**
     * Get the effective evidence link (approved document link or pending document link).
     */
    public function getEffectiveLink(): ?string
    {
        return $this->document_link ?: $this->pending_document_link;
    }
}
