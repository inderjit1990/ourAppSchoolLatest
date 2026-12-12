<?php

namespace Database\Seeders;

use App\Models\Plan;
use Illuminate\Database\Seeder;

class PlanSeeder extends Seeder
{
    public function run(): void
    {
        $plans = [
            [
                'name' => 'Starter Trial',
                'slug' => 'starter-trial',
                'price_monthly' => 299900, // ₹2,999.00 in paise
                'price_yearly' => 2999000,
                'trial_days' => 30,
                'max_students' => 200,
                'features' => [
                    'attendance' => true,
                    'fees' => true,
                    'bulk_import' => true,
                    'notices' => true,
                    'sms_alerts' => false,
                    'custom_domain' => true,
                    'digital_classroom' => false,
                ],
                'is_active' => true,
            ],
            [
                'name' => 'Growth',
                'slug' => 'growth',
                'price_monthly' => 599900, // ₹5,999.00 in paise
                'price_yearly' => 5999000,
                'trial_days' => 30,
                'max_students' => 600,
                'features' => [
                    'attendance' => true,
                    'fees' => true,
                    'bulk_import' => true,
                    'notices' => true,
                    'sms_alerts' => true,
                    'custom_domain' => true,
                    'digital_classroom' => true,
                ],
                'is_active' => true,
            ],
            [
                'name' => 'Enterprise',
                'slug' => 'enterprise',
                'price_monthly' => 1199900, // ₹11,999.00 in paise
                'price_yearly' => 11999000,
                'trial_days' => 30,
                'max_students' => 2000,
                'features' => [
                    'attendance' => true,
                    'fees' => true,
                    'bulk_import' => true,
                    'notices' => true,
                    'sms_alerts' => true,
                    'custom_domain' => true,
                    'digital_classroom' => true,
                    'ai_tutor' => true,
                ],
                'is_active' => true,
            ],
        ];

        foreach ($plans as $plan) {
            Plan::updateOrCreate(['slug' => $plan['slug']], $plan);
        }
    }
}
