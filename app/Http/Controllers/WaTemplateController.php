<?php

namespace App\Http\Controllers;

use App\Http\Resources\WaTemplateResource;
use App\Models\WaTemplate;
use App\Support\TenantContext;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Validation\Rule;

class WaTemplateController extends Controller
{
    public function __construct(protected TenantContext $context) {}

    public function index(): AnonymousResourceCollection
    {
        return WaTemplateResource::collection(
            WaTemplate::query()->orderBy('name')->get()
        );
    }

    public function store(Request $request): WaTemplateResource
    {
        $input = $request->validate([
            'key' => [
                'required', 'string', 'max:255',
                Rule::unique('wa_templates', 'key')->where('tenant_id', $this->context->id()),
            ],
            'name' => ['required', 'string', 'max:255'],
            'body' => ['required', 'string'],
            'language' => ['sometimes', 'string', 'max:5'],
            'status' => ['sometimes', 'string', Rule::in(['active', 'inactive'])],
        ]);

        $template = WaTemplate::query()->create([
            'key' => data_get($input, 'key'),
            'name' => data_get($input, 'name'),
            'body' => data_get($input, 'body'),
            'language' => data_get($input, 'language', 'es'),
            'status' => data_get($input, 'status', 'active'),
        ]);

        return WaTemplateResource::make($template);
    }

    public function update(Request $request, string $templateId): WaTemplateResource
    {
        // Fetched explicitly (not implicit binding) so the tenant scope applies.
        $template = WaTemplate::query()->findOrFail($templateId);

        $input = $request->validate([
            'key' => [
                'sometimes', 'required', 'string', 'max:255',
                Rule::unique('wa_templates', 'key')
                    ->where('tenant_id', $this->context->id())
                    ->ignore($template->id),
            ],
            'name' => ['sometimes', 'required', 'string', 'max:255'],
            'body' => ['sometimes', 'required', 'string'],
            'language' => ['sometimes', 'string', 'max:5'],
            'status' => ['sometimes', 'string', Rule::in(['active', 'inactive'])],
        ]);

        $template->update($input);

        return WaTemplateResource::make($template->refresh());
    }

    public function destroy(string $templateId): Response
    {
        // Fetched explicitly (not implicit binding) so the tenant scope applies.
        $template = WaTemplate::query()->findOrFail($templateId);

        $template->delete();

        return response()->noContent();
    }
}
