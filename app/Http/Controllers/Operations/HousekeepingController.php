<?php

namespace App\Http\Controllers\Operations;

use App\Enums\OperationalModule;
use App\Http\Requests\Records\HousekeepingRecordRequest;
use App\Http\Requests\Records\OperationalRecordRequest;
use App\Models\Hostel;
use App\Models\HousekeepingDailyRecord;
use App\Models\OperationalCategory;
use App\Services\Auth\ResolvedRoleCentre;
use App\Services\Pricing\PricingCalculator;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;

class HousekeepingController extends OperationalRecordController
{
    protected function module(): OperationalModule
    {
        return OperationalModule::Housekeeping;
    }

    protected function requestClass(): string
    {
        return HousekeepingRecordRequest::class;
    }

    protected function newRecord(Request $request, ResolvedRoleCentre $resolved): Model
    {
        $record = parent::newRecord($request, $resolved);

        // Carry forward the room inventory from the campus's last report.
        $previous = HousekeepingDailyRecord::where('campus_id', $record->campus_id)->latest('reporting_date')->first();
        if ($previous) {
            $record->total_rooms = $previous->total_rooms;
            $record->rooms_out_of_service = $previous->rooms_out_of_service;
        }

        return $record;
    }

    /**
     * Hostels and room rates of every campus the form can be filed for. Rates
     * are the campus price list for the record's date, or those fixed when
     * the record was submitted.
     */
    protected function formData(Model $record, ResolvedRoleCentre $resolved): array
    {
        $pricing = app(PricingCalculator::class);
        $campusIds = $record->exists ? [$record->campus_id] : $resolved->entryCampuses()->pluck('id')->all();
        $roomRates = collect($campusIds)->mapWithKeys(fn (int $campusId) => [$campusId => $pricing->sheetFor($record->exists
            ? $record
            : new HousekeepingDailyRecord(['campus_id' => $campusId, 'reporting_date' => $record->reporting_date]))['rates'] ?? []]);

        return [
            'hostels' => Hostel::whereIn('campus_id', $campusIds)->with('categories')->orderBy('name')->get()->groupBy('campus_id'),
            'hostelLines' => $record->exists ? $record->hostelLines()->get()->groupBy('hostel_id') : collect(),
            'roomCategories' => OperationalCategory::for(OperationalModule::Housekeeping)->pluck('name', 'id'),
            'roomRates' => $roomRates,
        ];
    }

    protected function persistChildren(Model $record, OperationalRecordRequest $request): void
    {
        /** @var HousekeepingRecordRequest $request */
        $record->hostelLines()->delete();

        foreach ($request->hostelBreakdown() as $key => $hostel) {
            if (str_starts_with((string) $key, 'new_')) {
                $created = Hostel::firstOrCreate(['campus_id' => $record->campus_id, 'name' => $hostel['name']], ['created_by' => $request->user()->id]);
                // The room category is set once, by whoever names the hostel; administrators change it later.
                if ($created->wasRecentlyCreated) {
                    $created->categories()->attach($hostel['category_id']);
                }
                $hostelId = $created->id;
            } else {
                $hostelId = (int) $key;
            }

            foreach ($hostel['lines'] as $line) {
                $record->hostelLines()->create(['hostel_id' => $hostelId] + $line);
            }
        }
    }

    protected function showRelations(): array
    {
        return ['hostelLines.hostel', 'hostelLines.category'];
    }
}
