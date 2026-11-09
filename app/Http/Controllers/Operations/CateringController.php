<?php

namespace App\Http\Controllers\Operations;

use App\Enums\OperationalModule;
use App\Http\Requests\Records\CateringRecordRequest;
use App\Http\Requests\Records\OperationalRecordRequest;
use App\Models\OperationalCategory;
use App\Services\Auth\ResolvedRoleCentre;
use Illuminate\Database\Eloquent\Model;

class CateringController extends OperationalRecordController
{
    protected function module(): OperationalModule
    {
        return OperationalModule::Catering;
    }

    protected function requestClass(): string
    {
        return CateringRecordRequest::class;
    }

    protected function formData(Model $record, ResolvedRoleCentre $resolved): array
    {
        return [
            'categories' => OperationalCategory::for(OperationalModule::Catering)->get(),
            'breakdown' => $record->exists ? $record->participantCounts()->pluck('participants', 'category_id') : collect(),
        ];
    }

    protected function persistChildren(Model $record, OperationalRecordRequest $request): void
    {
        /** @var CateringRecordRequest $request */
        $record->participantCounts()->delete();
        foreach ($request->participantBreakdown() as $categoryId => $participants) {
            $record->participantCounts()->create(['category_id' => $categoryId, 'participants' => $participants]);
        }
    }

    protected function showRelations(): array
    {
        return ['participantCounts.category'];
    }
}
