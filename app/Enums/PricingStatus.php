<?php

namespace App\Enums;

/**
 * Lifecycle of a campus price list: configured as a draft, submitted for
 * approval, approved, then activated. An active list applies from its
 * effective start date until its effective end date.
 */
enum PricingStatus: string
{
    case Draft = 'draft';
    case PendingApproval = 'pending_approval';
    case Approved = 'approved';
    case Active = 'active';
    case Superseded = 'superseded';
    case Rejected = 'rejected';

    public function label(): string
    {
        return match ($this) {
            self::PendingApproval => 'Pending approval',
            default => ucfirst($this->value),
        };
    }

    /** Tailwind classes for the status badge. */
    public function badge(): string
    {
        return match ($this) {
            self::Draft => 'bg-neutral-100 text-neutral-700 ring-neutral-300',
            self::PendingApproval => 'bg-amber-50 text-amber-800 ring-amber-300',
            self::Approved => 'bg-sky-50 text-sky-800 ring-sky-300',
            self::Active => 'bg-emerald-50 text-emerald-800 ring-emerald-300',
            self::Superseded => 'bg-ksg-brown-50 text-ksg-brown ring-ksg-brown/30',
            self::Rejected => 'bg-red-50 text-red-700 ring-red-300',
        };
    }

    /** Statuses whose prices may still be changed by the configuring officer. */
    public function isEditable(): bool
    {
        return in_array($this, [self::Draft, self::Rejected], true);
    }

    public static function options(): array
    {
        return collect(self::cases())->mapWithKeys(fn (self $s) => [$s->value => $s->label()])->all();
    }
}
