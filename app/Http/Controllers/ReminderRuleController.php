<?php

namespace App\Http\Controllers;

use App\Http\Resources\ReminderRuleResource;
use App\Models\ReminderRule;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;

class ReminderRuleController extends Controller
{
    public function index(): AnonymousResourceCollection
    {
        return ReminderRuleResource::collection(
            ReminderRule::query()->orderBy('offset_days')->get()
        );
    }

    public function store(Request $request): ReminderRuleResource
    {
        $input = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'offset_days' => ['required', 'integer', 'between:-30,60'],
            'template_key' => ['required', 'string', 'max:255'],
            'active' => ['sometimes', 'boolean'],
        ]);

        $rule = ReminderRule::query()->create([
            'name' => data_get($input, 'name'),
            'offset_days' => data_get($input, 'offset_days'),
            'template_key' => data_get($input, 'template_key'),
            'active' => data_get($input, 'active', true),
        ]);

        return ReminderRuleResource::make($rule);
    }

    public function update(Request $request, string $reminderRuleId): ReminderRuleResource
    {
        // Fetched explicitly (not implicit binding) so the tenant scope applies.
        $reminderRule = ReminderRule::query()->findOrFail($reminderRuleId);

        $input = $request->validate([
            'name' => ['sometimes', 'required', 'string', 'max:255'],
            'offset_days' => ['sometimes', 'required', 'integer', 'between:-30,60'],
            'template_key' => ['sometimes', 'required', 'string', 'max:255'],
            'active' => ['sometimes', 'boolean'],
        ]);

        $reminderRule->update($input);

        return ReminderRuleResource::make($reminderRule->refresh());
    }

    public function destroy(string $reminderRuleId): Response
    {
        // Fetched explicitly (not implicit binding) so the tenant scope applies.
        $reminderRule = ReminderRule::query()->findOrFail($reminderRuleId);

        $reminderRule->delete();

        return response()->noContent();
    }
}
