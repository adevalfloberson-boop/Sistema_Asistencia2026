<?php

return [
    'api_token' => env('BIOMETRIC_API_TOKEN'),
    'email_notifications_enabled' => false,
    'insights' => [
        'weekly_absences' => 2,
        'monthly_absences' => 5,
        'yearly_absences' => 10,
        'consecutive_days' => 3,
        'risk_percentage' => 70,
        'decline_points' => 15,
        'school_year_start_month' => 8,
    ],
    'device_offline_after_minutes' => (int) env('BIOMETRIC_OFFLINE_AFTER_MINUTES', 10),
    'device_delayed_after_minutes' => (int) env('BIOMETRIC_DELAYED_AFTER_MINUTES', 2),
    'adms_recovery_interval_seconds' => (int) env('ADMS_RECOVERY_INTERVAL_SECONDS', 60),
];
