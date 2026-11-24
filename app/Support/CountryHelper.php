<?php

namespace App\Support;

class CountryHelper
{
    public static function all(): array
    {
        return config('countries.list', []);
    }

    public static function find(string $countryCode): ?array
    {
        $countries = self::all();
        return $countries[strtoupper($countryCode)] ?? null;
    }

    public static function dialCodes(): array
    {
        $codes = [];
        foreach (self::all() as $iso => $data) {
            $codes[$data['dial_code'] . " ({$iso})"] = [
                'dial_code' => $data['dial_code'],
                'country' => $data['name'],
                'iso' => $iso,
                'flag' => $data['flag'] ?? '',
                'label' => "{$data['flag']} {$data['dial_code']} ({$data['name']})",
            ];
        }
        return $codes;
    }

    /**
     * Normalize a phone number with country dial code to E.164 compatible format
     */
    public static function normalizePhone(?string $dialCode, ?string $phone): ?string
    {
        if (empty($phone)) {
            return null;
        }

        $phone = trim($phone);

        // If phone already starts with '+', clean whitespace/hyphens and return
        if (str_starts_with($phone, '+')) {
            return preg_replace('/[^\+0-9]/', '', $phone);
        }

        // Clean any non-digit chars from dial code and number
        $cleanDial = $dialCode ? preg_replace('/[^0-9]/', '', $dialCode) : '';
        $cleanNumber = preg_replace('/[^0-9]/', '', $phone);

        if (!empty($cleanDial)) {
            // Remove leading zero if present in local number (e.g. 050 -> 50 in UK/UAE)
            if (str_starts_with($cleanNumber, '0') && strlen($cleanNumber) > 9) {
                $cleanNumber = substr($cleanNumber, 1);
            }
            return '+' . $cleanDial . $cleanNumber;
        }

        return $cleanNumber;
    }

    public static function currencies(): array
    {
        return [
            'USD' => ['name' => 'US Dollar ($)', 'symbol' => '$'],
            'EUR' => ['name' => 'Euro (€)', 'symbol' => '€'],
            'GBP' => ['name' => 'British Pound (£)', 'symbol' => '£'],
            'AED' => ['name' => 'UAE Dirham (AED)', 'symbol' => 'AED'],
            'SAR' => ['name' => 'Saudi Riyal (SAR)', 'symbol' => 'SAR'],
            'CAD' => ['name' => 'Canadian Dollar (CA$)', 'symbol' => 'CA$'],
            'AUD' => ['name' => 'Australian Dollar (A$)', 'symbol' => 'A$'],
            'INR' => ['name' => 'Indian Rupee (₹)', 'symbol' => '₹'],
            'SGD' => ['name' => 'Singapore Dollar (S$)', 'symbol' => 'S$'],
            'MYR' => ['name' => 'Malaysian Ringgit (RM)', 'symbol' => 'RM'],
            'QAR' => ['name' => 'Qatari Riyal (QR)', 'symbol' => 'QR'],
            'KWD' => ['name' => 'Kuwaiti Dinar (KD)', 'symbol' => 'KD'],
            'OMR' => ['name' => 'Omani Rial (OMR)', 'symbol' => 'OMR'],
            'BHD' => ['name' => 'Bahraini Dinar (BD)', 'symbol' => 'BD'],
            'ZAR' => ['name' => 'South African Rand (R)', 'symbol' => 'R'],
            'NGN' => ['name' => 'Nigerian Naira (₦)', 'symbol' => '₦'],
            'KES' => ['name' => 'Kenyan Shilling (KSh)', 'symbol' => 'KSh'],
            'PHP' => ['name' => 'Philippine Peso (₱)', 'symbol' => '₱'],
            'PKR' => ['name' => 'Pakistani Rupee (Rs)', 'symbol' => 'Rs'],
            'BDT' => ['name' => 'Bangladeshi Taka (৳)', 'symbol' => '৳'],
            'NZD' => ['name' => 'New Zealand Dollar (NZ$)', 'symbol' => 'NZ$'],
        ];
    }
}
