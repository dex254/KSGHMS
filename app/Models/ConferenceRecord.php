<?php

namespace App\Models;

use App\Enums\ConferencePackage;
use App\Enums\ConferenceStatus;
use App\Models\Concerns\IsOperationalRecord;
use App\Services\Records\Calculations;
use Database\Factories\ConferenceRecordFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphMany;

#[Fillable([
    'campus_id', 'reporting_date', 'name', 'organiser', 'organising_department', 'category_id', 'conference_package',
    'description', 'start_date', 'end_date', 'start_time', 'end_time', 'venue', 'room',
    'ksg_participants', 'external_participants', 'accommodation_required', 'rooms_required',
    'rooms_allocated', 'facilities_required', 'additional_requirements', 'catering_required',
    'breakfast_count', 'lunch_count', 'dinner_count', 'refreshments_count', 'special_catering',
    'conference_status', 'comments', 'responsible_staff_id',
])]
class ConferenceRecord extends Model
{
    /** @use HasFactory<ConferenceRecordFactory> */
    use HasFactory, IsOperationalRecord;

    protected function casts(): array
    {
        return [
            'start_date' => 'date',
            'end_date' => 'date',
            'accommodation_required' => 'boolean',
            'catering_required' => 'boolean',
            'conference_status' => ConferenceStatus::class,
            'conference_package' => ConferencePackage::class,
        ];
    }

    public static function correctableFields(): array
    {
        return [
            'name' => 'Conference name',
            'start_date' => 'Start date',
            'end_date' => 'End date',
            'venue' => 'Conference venue',
            'ksg_participants' => 'KSG participants',
            'external_participants' => 'External participants',
            'rooms_required' => 'Rooms required',
            'rooms_allocated' => 'Rooms allocated',
            'breakfast_count' => 'Breakfast requirements',
            'lunch_count' => 'Lunch requirements',
            'dinner_count' => 'Dinner requirements',
            'refreshments_count' => 'Refreshments',
            'comments' => 'Additional comments',
        ];
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(OperationalCategory::class, 'category_id');
    }

    public function attachments(): MorphMany
    {
        return $this->morphMany(RecordAttachment::class, 'record');
    }

    public function displayTitle(): string
    {
        return $this->name;
    }

    public function recalculate(): void
    {
        $this->total_participants = Calculations::sum($this->ksg_participants, $this->external_participants);
        $this->number_of_days = Calculations::days($this->start_date, $this->end_date);
    }

    /** upcoming | ongoing | completed | cancelled, from dates unless cancelled/completed explicitly. */
    public function timeline(): string
    {
        if ($this->conference_status === ConferenceStatus::Cancelled) {
            return 'cancelled';
        }
        if ($this->conference_status === ConferenceStatus::Completed) {
            return 'completed';
        }
        $today = today();
        $start = $this->start_date ?? $this->reporting_date;
        $end = $this->end_date ?? $start;

        return match (true) {
            $start->isAfter($today) => 'upcoming',
            $end->isBefore($today) => 'completed',
            default => 'ongoing',
        };
    }

    public function scopeNotCancelled(Builder $query): void
    {
        $query->where('conference_status', '!=', ConferenceStatus::Cancelled->value);
    }
}
