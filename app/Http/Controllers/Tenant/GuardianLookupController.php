<?php

namespace App\Http\Controllers\Tenant;

use App\Http\Controllers\Controller;
use App\Models\Guardian;
use App\Support\CountryHelper;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class GuardianLookupController extends Controller
{
    public function lookup(Request $request): JsonResponse
    {
        $phone = trim((string) $request->query('phone'));
        $dialCode = trim((string) $request->query('dial_code', ''));

        if (empty($phone)) {
            return response()->json(['found' => false, 'message' => 'Phone number is required.'], 400);
        }

        $tenant = app('currentTenant');
        $normalized = CountryHelper::normalizePhone($dialCode, $phone);

        $guardian = Guardian::where('tenant_id', $tenant->id)
            ->where(function ($q) use ($phone, $normalized) {
                $q->where('phone', $phone);
                if ($normalized && $normalized !== $phone) {
                    $q->orWhere('phone', $normalized);
                }
                $digitsOnly = preg_replace('/[^0-9]/', '', $phone);
                if (strlen($digitsOnly) >= 7) {
                    $q->orWhere('phone', 'LIKE', "%{$digitsOnly}");
                }
            })
            ->first();

        if (!$guardian) {
            return response()->json(['found' => false, 'message' => 'No guardian record found with this phone number.']);
        }

        return response()->json([
            'found' => true,
            'guardian' => [
                'id' => $guardian->id,
                'full_name' => $guardian->full_name,
                'relationship' => $guardian->relationship,
                'phone' => $guardian->phone,
                'email' => $guardian->email,
                'occupation' => $guardian->occupation,
                'address' => $guardian->address,
            ],
        ]);
    }
}
