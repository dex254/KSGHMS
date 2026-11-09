<?php

namespace App\Http\Controllers\Operations;

use App\Enums\ConferenceStatus;
use App\Enums\OperationalModule;
use App\Http\Requests\Records\ConferenceRecordRequest;
use App\Http\Requests\Records\OperationalRecordRequest;
use App\Models\OperationalCategory;
use App\Models\RecordAttachment;
use App\Services\AuditLogger;
use App\Services\Auth\ResolvedRoleCentre;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ConferenceController extends OperationalRecordController
{
    protected function module(): OperationalModule
    {
        return OperationalModule::Conference;
    }

    protected function requestClass(): string
    {
        return ConferenceRecordRequest::class;
    }

    protected function newRecord(Request $request, ResolvedRoleCentre $resolved): Model
    {
        $record = parent::newRecord($request, $resolved);
        $record->start_date = $record->reporting_date;
        $record->end_date = $record->reporting_date;
        $record->conference_status = ConferenceStatus::Planned;

        return $record;
    }

    protected function formData(Model $record, ResolvedRoleCentre $resolved): array
    {
        return ['categories' => OperationalCategory::for(OperationalModule::Conference)->get()];
    }

    protected function persistChildren(Model $record, OperationalRecordRequest $request): void
    {
        foreach ($request->file('documents', []) as $file) {
            $path = $file->store('attachments/conferences/'.$record->id, 'local');
            $attachment = $record->attachments()->create([
                'original_name' => mb_substr($file->getClientOriginalName(), 0, 255),
                'path' => $path,
                'mime_type' => $file->getMimeType(),
                'size' => $file->getSize(),
                'uploaded_by' => $request->user()->id,
            ]);
            app(AuditLogger::class)->log('document_uploaded', 'conference', $record, 'Uploaded '.$attachment->original_name);
        }
    }

    protected function showRelations(): array
    {
        return ['category', 'attachments.uploader'];
    }

    /** Conference status can change after submission (e.g. ongoing → completed). */
    public function updateStatus(Request $request, int $record, AuditLogger $audit): RedirectResponse
    {
        $model = $this->find($record);
        $this->authorize('updateConferenceStatus', $model);
        $data = $request->validate(['conference_status' => ['required', Rule::enum(ConferenceStatus::class)]]);

        $old = $model->conference_status->value;
        $model->forceFill(['conference_status' => $data['conference_status'], 'updated_by' => $request->user()->id])->save();
        $audit->log('status_updated', 'conference', $model, 'Conference status changed', ['conference_status' => $old], ['conference_status' => $data['conference_status']]);

        return back()->with('status', 'Conference status updated.');
    }

    public function attachment(int $record, RecordAttachment $attachment, AuditLogger $audit): StreamedResponse
    {
        $model = $this->find($record);
        $this->authorize('view', $model);
        abort_unless($attachment->record_type === 'conference' && $attachment->record_id === $model->id, 404);

        $audit->log('document_downloaded', 'conference', $model, 'Downloaded '.$attachment->original_name);

        return Storage::disk('local')->download($attachment->path, $attachment->original_name);
    }
}
