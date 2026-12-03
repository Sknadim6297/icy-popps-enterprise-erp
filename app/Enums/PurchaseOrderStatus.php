<?php

namespace App\Enums;

enum PurchaseOrderStatus: string
{
    case Draft = 'draft';
    case PendingApproval = 'pending_approval';
    case Approved = 'approved';
    case SentToSupplier = 'sent_to_supplier';
    case Confirmed = 'confirmed';
    case PartiallyReceived = 'partially_received';
    case FullyReceived = 'fully_received';
    case Cancelled = 'cancelled';
    case Closed = 'closed';
    case Rejected = 'rejected';

    public function label(): string
    {
        return match ($this) {
            self::Draft => 'Draft',
            self::PendingApproval => 'Pending Approval',
            self::Approved => 'Approved - Awaiting GRN',
            self::SentToSupplier => 'Sent to Supplier',
            self::Confirmed => 'Confirmed',
            self::PartiallyReceived => 'Partially Received',
            // Match original Module 2/3 wording ("GRN Completed")
            self::FullyReceived => 'GRN Completed',
            self::Cancelled => 'Cancelled',
            self::Closed => 'Closed',
            self::Rejected => 'Rejected',
        };
    }

    public function badgeClass(): string
    {
        return match ($this) {
            self::Draft => 'badge-sky',
            self::PendingApproval => 'badge-amber',
            self::Approved, self::SentToSupplier, self::Confirmed => 'badge-emerald',
            self::PartiallyReceived => 'badge-sky',
            self::FullyReceived => 'badge-sky',
            self::Cancelled, self::Rejected => 'badge-rose',
            self::Closed => 'badge-slate', // present in app.css
        };
    }

    /** @return list<self> */
    public function allowedTransitions(): array
    {
        // Prototype flow: Approve → Receive GRN (no mandatory Send/Confirm).
        // Send/Confirm remain optional procurement steps before GRN.
        return match ($this) {
            self::Draft => [self::PendingApproval, self::Cancelled],
            self::PendingApproval => [self::Approved, self::Rejected, self::Cancelled],
            self::Approved => [self::SentToSupplier, self::PartiallyReceived, self::FullyReceived, self::Cancelled],
            self::SentToSupplier => [self::Confirmed, self::PartiallyReceived, self::FullyReceived, self::Cancelled],
            self::Confirmed => [self::PartiallyReceived, self::FullyReceived, self::Cancelled],
            self::PartiallyReceived => [self::FullyReceived, self::Closed],
            self::FullyReceived => [self::Closed],
            self::Rejected, self::Cancelled, self::Closed => [],
        };
    }

    public function canTransitionTo(self $target): bool
    {
        return in_array($target, $this->allowedTransitions(), true);
    }

    public function isEditable(): bool
    {
        return $this === self::Draft;
    }

    public function isReceivingStatus(): bool
    {
        return in_array($this, [self::PartiallyReceived, self::FullyReceived], true);
    }
}
