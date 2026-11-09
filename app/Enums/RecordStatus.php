<?php

namespace App\Enums;

enum RecordStatus: string
{
    case Draft = 'draft';
    case Submitted = 'submitted';
    case UnderReview = 'under_review';
    case Approved = 'approved';
    case Locked = 'locked';
    case CorrectionRequested = 'correction_requested';
    case Amended = 'amended';
    case Rejected = 'rejected';

    public function label(): string
    {
        return match ($this) {
            self::UnderReview => 'Under Review',
            self::CorrectionRequested => 'Correction Requested',
            default => ucfirst($this->value),
        };
    }

    /** Tailwind classes for the status badge. */
    public function badge(): string
    {
        return match ($this) {
            self::Draft => 'bg-neutral-100 text-neutral-700 ring-neutral-300',
            self::Submitted => 'bg-ksg-green-50 text-ksg-green ring-ksg-green/30',
            self::UnderReview => 'bg-sky-50 text-sky-800 ring-sky-300',
            self::Approved => 'bg-emerald-50 text-emerald-800 ring-emerald-300',
            self::Locked => 'bg-ksg-brown-50 text-ksg-brown ring-ksg-brown/30',
            self::CorrectionRequested => 'bg-amber-50 text-amber-800 ring-amber-300',
            self::Amended => 'bg-violet-50 text-violet-800 ring-violet-300',
            self::Rejected => 'bg-red-50 text-red-700 ring-red-300',
        };
    }

    /** Statuses that count as a completed (non-draft, non-rejected) submission. */
    public static function completed(): array
    {
        return [self::Submitted, self::UnderReview, self::Approved, self::Locked, self::CorrectionRequested, self::Amended];
    }

    public static function completedValues(): array
    {
        return array_map(fn (self $status) => $status->value, self::completed());
    }

    public static function options(): array
    {
        return collect(self::cases())->mapWithKeys(fn (self $s) => [$s->value => $s->label()])->all();
    }
}
