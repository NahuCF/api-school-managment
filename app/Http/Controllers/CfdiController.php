<?php

namespace App\Http\Controllers;

use App\Enums\CfdiStatus;
use App\Enums\CfdiType;
use App\Enums\ChargeStatus;
use App\Http\Resources\CfdiDocumentResource;
use App\Models\CfdiDocument;
use App\Models\Charge;
use App\Models\Guardian;
use App\Services\CfdiService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Throwable;

class CfdiController extends Controller
{
    public function __construct(protected CfdiService $cfdi) {}

    public function index(Request $request)
    {
        $input = $request->validate([
            'type' => ['nullable', Rule::enum(CfdiType::class)],
            'status' => ['nullable', Rule::enum(CfdiStatus::class)],
            'student_id' => ['nullable', 'string'],
            'q' => ['nullable', 'string', 'max:255'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);

        $documents = CfdiDocument::query()
            ->with('student')
            ->when(data_get($input, 'type'), fn ($query, $type) => $query->where('type', $type))
            ->when(data_get($input, 'status'), fn ($query, $status) => $query->where('status', $status))
            ->when(data_get($input, 'student_id'), fn ($query, $studentId) => $query->where('student_id', $studentId))
            ->when(data_get($input, 'q'), function ($query, $q) {
                $query->where(function ($query) use ($q) {
                    $query->where('receptor_name', 'ilike', "%{$q}%")
                        ->orWhereRaw('uuid::text ilike ?', ["%{$q}%"]);
                });
            })
            ->latest()
            ->paginate(data_get($input, 'per_page', 15));

        return CfdiDocumentResource::collection($documents);
    }

    public function store(Request $request)
    {
        $input = $request->validate([
            'charge_ids' => ['required', 'array', 'min:1'],
            'charge_ids.*' => ['required', 'string'],
            'guardian_id' => ['required', 'string'],
            'payment_method' => ['required', Rule::in(['PUE', 'PPD'])],
            'payment_form' => ['nullable', Rule::in(['01', '02', '03', '04', '28', '99'])],
        ]);

        $guardian = Guardian::query()->findOrFail(data_get($input, 'guardian_id'));

        if (! $guardian->rfc) {
            return $this->error('The guardian has no RFC on file.', 'guardian_missing_rfc');
        }

        $chargeIds = array_values(array_unique(data_get($input, 'charge_ids')));
        $charges = Charge::query()->whereIn('id', $chargeIds)->get();

        if ($charges->count() !== count($chargeIds)) {
            return $this->error('One or more charges were not found.', 'charge_not_found', 404);
        }

        if ($charges->contains(fn (Charge $charge) => $charge->status === ChargeStatus::Cancelled->value)) {
            return $this->error('Cannot invoice a cancelled charge.', 'charge_cancelled');
        }

        $cfdi = $this->cfdi->buildIngreso(
            $chargeIds,
            $guardian,
            data_get($input, 'payment_method'),
            data_get($input, 'payment_form'),
        );

        return CfdiDocumentResource::make($cfdi);
    }

    public function stamp(string $id)
    {
        $cfdi = CfdiDocument::query()->findOrFail($id);

        if (! in_array($cfdi->status, [CfdiStatus::Draft->value, CfdiStatus::Failed->value], true)) {
            return $this->error('Only draft or failed CFDIs can be stamped.', 'cfdi_not_draft');
        }

        try {
            $this->cfdi->stamp($cfdi);
        } catch (Throwable $e) {
            return $this->error($e->getMessage(), 'cfdi_stamp_failed');
        }

        return CfdiDocumentResource::make($cfdi->refresh());
    }

    public function cancel(Request $request, string $id)
    {
        $input = $request->validate([
            'reason' => ['nullable', 'string', 'max:2'],
        ]);

        $cfdi = CfdiDocument::query()->findOrFail($id);

        if ($cfdi->status !== CfdiStatus::Stamped->value) {
            return $this->error('Only stamped CFDIs can be cancelled.', 'cfdi_not_stamped');
        }

        $this->cfdi->cancel($cfdi, data_get($input, 'reason') ?? '02');

        return CfdiDocumentResource::make($cfdi->refresh());
    }

    public function xml(string $id)
    {
        $cfdi = CfdiDocument::query()->findOrFail($id);

        if ($cfdi->status !== CfdiStatus::Stamped->value || ! $cfdi->xml_path || ! Storage::disk('local')->exists($cfdi->xml_path)) {
            return $this->error('CFDI has no stamped XML.', 'cfdi_xml_not_found', 404);
        }

        return Storage::disk('local')->download($cfdi->xml_path, ($cfdi->uuid ?? $cfdi->id).'.xml');
    }
}
