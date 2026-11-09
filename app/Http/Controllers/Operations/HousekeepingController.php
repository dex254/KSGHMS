<?php

namespace App\Http\Controllers\Operations;

use App\Enums\OperationalModule;
use App\Http\Requests\Records\HousekeepingRecordRequest;
use App\Http\Requests\Records\OperationalRecordRequest;
use App\Models\Campus;
use App\Models\HousekeepingDailyRecord;
use App\Models\OperationalCategory;
use App\Services\Auth\ResolvedRoleCentre;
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
        $record->housekeeper_id = Campus::find($record->campus_id)?->housekeeper_id;

        // Carry forward the room inventory from the campus's last report.
        $previous = HousekeepingDailyRecord::where('campus_id', $record->campus_id)->latest('reporting_date')->first();
        if ($previous) {
            $record->total_rooms = $previous->total_rooms;
            $record->rooms_out_of_service = $previous->rooms_out_of_service;
        }

        return $record;
    }

    protected function formData(Model $record, ResolvedRoleCentre $resolved): array
    {
        return [
            'categories' => OperationalCategory::for(OperationalModule::Housekeeping)->get(),
            'breakdown' => $record->exists ? $record->roomFigures()->get()->keyBy('category_id') : collect(),
            'housekeepers' => $this->staffOptions($record, $resolved),
        ];
    }

    protected function persistChildren(Model $record, OperationalRecordRequest $request): void
    {
        /** @var HousekeepingRecordRequest $request */
        $record->roomFigures()->delete();
        foreach ($request->roomBreakdown() as $categoryId => $figures) {
            $record->roomFigures()->create(['category_id' => $categoryId] + $figures);
        }
    }

    protected function showRelations(): array
    {
        return ['roomFigures.category', 'housekeeper'];
    }
}
