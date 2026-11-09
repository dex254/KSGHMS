<?php

namespace App\Enums;

enum ComplianceStatus: string
{
    case Submitted = 'submitted';
    case Missing = 'missing';
    case Incomplete = 'incomplete';
    case SubmittedLate = 'submitted_late';
    case Locked = 'locked';
    case Amended = 'amended';
    case NotYetDue = 'not_yet_due';
    case NotApplicable = 'not_applicable';

    public function label(): string
    {
        return match ($this) {
            self::SubmittedLate => 'Submitted Late',
            self::NotYetDue => 'Not Yet Due',
            self::NotApplicable => 'Not Applicable',
            default => ucfirst($this->value),
        };
    }

    /** Counts toward the denominator of the compliance percentage. */
    public function isRequired(): bool
    {
        return ! in_array($this, [self::NotYetDue, self::NotApplicable], true);
    }

    /** Counts toward the numerator of the compliance percentage. */
    public function isComplete(): bool
    {
        return in_array($this, [self::Submitted, self::SubmittedLate, self::Locked, self::Amended], true);
    }

    /** green | amber | red | grey */
    public function indicator(): string
    {
        return match ($this) {
            self::Submitted, self::Locked, self::Amended => 'green',
            self::SubmittedLate, self::Incomplete => 'amber',
            self::Missing => 'red',
            self::NotYetDue, self::NotApplicable => 'grey',
        };
    }

    public function short(): string
    {
        return match ($this) {
            self::Submitted => 'S',
            self::Missing => 'M',
            self::Incomplete => 'I',
            self::SubmittedLate => 'L',
            self::Locked => 'K',
            self::Amended => 'A',
            self::NotYetDue => '·',
            self::NotApplicable => '–',
        };
    }
}
