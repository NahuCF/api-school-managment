<?php

namespace App\Http\Controllers;

use App\Models\Tenant;
use App\Support\TenantContext;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class FiscalSettingsController extends Controller
{
    public function show(TenantContext $context)
    {
        return $this->data($this->fiscalPayload($context->get()));
    }

    public function update(Request $request, TenantContext $context)
    {
        $input = $request->validate([
            'rfc' => ['nullable', 'string', 'max:13'],
            'legal_name' => ['nullable', 'string', 'max:255'],
            'tax_regime' => ['nullable', 'string', 'max:3'],
            'tax_zip_code' => ['nullable', 'string', 'max:5'],
            'rvoe_by_level' => ['nullable', 'array'],
            'rvoe_by_level.*' => ['nullable', 'string', 'max:255'],
            'pac_driver' => ['nullable', Rule::in(['fake', 'facturama'])],
        ]);

        $tenant = $context->get();

        foreach (['rfc', 'legal_name', 'tax_regime', 'tax_zip_code', 'rvoe_by_level', 'pac_driver'] as $field) {
            if (array_key_exists($field, $input)) {
                $tenant->{$field} = data_get($input, $field);
            }
        }

        $tenant->save();

        return $this->data($this->fiscalPayload($tenant));
    }

    public function uploadCsd(Request $request, TenantContext $context)
    {
        $input = $request->validate([
            'certificate' => ['required', 'file', 'extensions:cer'],
            'key' => ['required', 'file', 'extensions:key'],
            'passphrase' => ['required', 'string', 'max:255'],
        ]);

        $tenant = $context->get();

        $certificatePath = data_get($input, 'certificate')
            ->storeAs("csd/{$tenant->id}", 'csd.cer', 'local');
        $keyPath = data_get($input, 'key')
            ->storeAs("csd/{$tenant->id}", 'csd.key', 'local');

        $tenant->forceFill([
            'csd_certificate_path' => $certificatePath,
            'csd_key_path' => $keyPath,
            'csd_passphrase' => encrypt(data_get($input, 'passphrase')),
            'csd_uploaded_at' => now(),
        ])->save();

        return $this->data($this->fiscalPayload($tenant));
    }

    protected function fiscalPayload(Tenant $tenant): array
    {
        return [
            'rfc' => $tenant->rfc,
            'legal_name' => $tenant->legal_name,
            'tax_regime' => $tenant->tax_regime,
            'tax_zip_code' => $tenant->tax_zip_code,
            'rvoe_by_level' => $tenant->rvoe_by_level,
            'pac_driver' => $tenant->pac_driver,
            'csd_uploaded_at' => $tenant->csd_uploaded_at,
        ];
    }
}
