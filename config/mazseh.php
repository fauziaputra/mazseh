<?php

return [
    'payment_expiry_hours' => max(1, (int) env('PAYMENT_EXPIRY_HOURS', 12)),
    'payment_reminder_hours' => max(0, (int) env('PAYMENT_REMINDER_HOURS', 2)),
    'bank_name' => (string) env('MAZSEH_BANK_NAME', 'BCA'),
    'bank_account_number' => (string) env('MAZSEH_BANK_ACCOUNT_NUMBER', '800-992-1234'),
    'bank_account_holder' => (string) env('MAZSEH_BANK_ACCOUNT_HOLDER', 'PT MAZSEH RENTAL NUSANTARA'),
    'kasir_hours' => (string) env('MAZSEH_KASIR_HOURS', '07.00 – 22.00 WIB'),
];
