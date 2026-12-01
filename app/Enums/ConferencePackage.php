<?php

namespace App\Enums;

/**
 * How a conference is charged under the KSG charge sheet: a per-participant
 * day package (conference room, equipment, tea breaks and lunch included)
 * or hall hire by group size with meals charged per serving.
 */
enum ConferencePackage: string
{
    case FullDay = 'full_day';
    case HalfDay = 'half_day';
    case VenueHire = 'venue_hire';

    public function label(): string
    {
        return match ($this) {
            self::FullDay => 'Full-day conference package',
            self::HalfDay => 'Half-day conference package',
            self::VenueHire => 'Hall and venue hire (meals charged separately)',
        };
    }

    /** @return array<string, string> */
    public static function options(): array
    {
        return collect(self::cases())->mapWithKeys(fn (self $p) => [$p->value => $p->label()])->all();
    }
}
