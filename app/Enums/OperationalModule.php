<?php

namespace App\Enums;

use App\Models\CateringDailyRecord;
use App\Models\ConferenceRecord;
use App\Models\HospitalityRecord;
use App\Models\HousekeepingDailyRecord;
use Illuminate\Database\Eloquent\Model;

/**
 * The four operational modules. Central place for each module's model,
 * permission, routes and reference prefix.
 */
enum OperationalModule: string
{
    case Catering = 'catering';
    case Housekeeping = 'housekeeping';
    case Hospitality = 'hospitality';
    case Conference = 'conference';

    public function label(): string
    {
        return ucfirst($this->value);
    }

    /** @return class-string<Model> */
    public function modelClass(): string
    {
        return match ($this) {
            self::Catering => CateringDailyRecord::class,
            self::Housekeeping => HousekeepingDailyRecord::class,
            self::Hospitality => HospitalityRecord::class,
            self::Conference => ConferenceRecord::class,
        };
    }

    public function table(): string
    {
        return (new ($this->modelClass()))->getTable();
    }

    public function entryPermission(): string
    {
        return $this->value.'.enter';
    }

    /** Route name prefix, e.g. "conferences" for conferences.show. */
    public function routePrefix(): string
    {
        return $this === self::Conference ? 'conferences' : $this->value;
    }

    public function referencePrefix(): string
    {
        return match ($this) {
            self::Catering => 'CAT',
            self::Housekeeping => 'HKP',
            self::Hospitality => 'HSP',
            self::Conference => 'CNF',
        };
    }

    /** Daily modules allow only one record per campus per date. */
    public function isDailyReport(): bool
    {
        return in_array($this, [self::Catering, self::Housekeeping], true);
    }

    public function categoryLabel(): string
    {
        return match ($this) {
            self::Catering => 'Participant categories',
            self::Housekeeping => 'Room categories',
            self::Hospitality => 'Hospitality service categories',
            self::Conference => 'Conference categories',
        };
    }

    public static function fromModel(Model $record): self
    {
        foreach (self::cases() as $module) {
            if ($record instanceof ($module->modelClass())) {
                return $module;
            }
        }

        throw new \InvalidArgumentException('Not an operational record: '.$record::class);
    }

    public static function options(): array
    {
        return collect(self::cases())->mapWithKeys(fn (self $m) => [$m->value => $m->label()])->all();
    }
}
