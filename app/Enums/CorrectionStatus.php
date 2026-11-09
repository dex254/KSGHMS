<?php

namespace App\Enums;

enum CorrectionStatus: string
{
    case Pending = 'pending';
    case Approved = 'approved';
    case Rejected = 'rejected';
    case Applied = 'applied';

    public function label(): string
    {
        return match ($this) {
            self::Pending => 'Pending Review',
            self::Approved => 'Approved – Awaiting Amendment',
            self::Rejected => 'Rejected',
            self::Applied => 'Amendment Applied',
        };
    }

    public function badge(): string
    {
        return match ($this) {
            self::Pending => 'bg-amber-50 text-amber-800 ring-amber-300',
            self::Approved => 'bg-sky-50 text-sky-800 ring-sky-300',
            self::Rejected => 'bg-red-50 text-red-700 ring-red-300',
            self::Applied => 'bg-ksg-green-50 text-ksg-green ring-ksg-green/30',
        };
    }
}
