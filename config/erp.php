<?php

return [

    /*
    | Password awal administrator pertama. Hanya dibaca oleh seeder dan
    | tidak boleh ditulis di kode atau repositori (docs 01 bagian 6).
    */
    'admin_initial_password' => env('ADMIN_INITIAL_PASSWORD'),

    /*
    | Data contoh untuk dashboard selama tabel transaksi belum ada.
    | Hanya boleh menyala di lingkungan pengembangan (docs 02 bagian 6, butir 12).
    */
    'dashboard_sample_data' => (bool) env('DASHBOARD_SAMPLE_DATA', false),

    'login' => [
        'max_attempts' => 5,
        'lockout_seconds' => 60,
        'remember_minutes' => 60 * 24 * 30,
    ],

    'password' => [
        'min_length' => 10,
    ],

    /*
    | AI Help: batas pemakaian per user dan ukuran percakapan yang dikirim ke model.
    */
    'ai_help' => [
        'knowledge_path' => base_path('knowlegde'),
        'max_question_length' => 1000,
        'max_history_messages' => 12,
        'max_output_tokens' => 900,
        'timeout_seconds' => 40,
        'per_minute' => 6,
        'per_day' => 150,
    ],

];
