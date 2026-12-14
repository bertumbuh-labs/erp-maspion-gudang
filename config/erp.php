<?php

return [

    /*
    | Password awal administrator pertama. Hanya dibaca oleh seeder dan
    | tidak boleh ditulis di kode atau repositori (docs 01 bagian 6).
    */
    'admin_initial_password' => env('ADMIN_INITIAL_PASSWORD'),

    /*
    | Database yang bisa dipilih lewat `php artisan db:switch`. `dev` adalah salinan produksi
    | untuk demo dan percobaan, supaya transaksi percobaan tidak mengotori data asli.
    */
    'databases' => [
        'prod' => env('DB_NAME_PROD', 'erp_logamjawa'),
        'dev' => env('DB_NAME_DEV', 'erp_logamjawa_dev'),
    ],

    'login' => [
        'max_attempts' => 5,
        'lockout_seconds' => 60,
        'remember_minutes' => 60 * 24 * 30,
    ],

    'password' => [
        'min_length' => 10,
    ],

    /*
    | Bantuan: batas pemakaian per user dan ukuran percakapan yang dikirim ke model.
    */
    'chat' => [
        'retention_days' => 7,
        'max_message_length' => 1000,
        'history_limit' => 100,
        'per_minute' => 20,
        'assistant_history_pairs' => 6,
        'assistant_pending_minutes' => 2,
    ],

    'ai_help' => [
        'knowledge_path' => base_path('knowlegde'),
        'max_question_length' => 1000,
        'max_history_messages' => 12,
        'max_output_tokens' => 900,
        'timeout_seconds' => 40,
        'per_minute' => 6,
        'per_day' => 150,
    ],

    /*
    | Identitas perusahaan di dokumen yang dikirim keluar (PDF dan Excel order ke supplier).
    | Logo dibaca dari storage/app/public, lalu otomatis dipangkas dari ruang putih di sekelilingnya.
    */
    'company' => [
        'name' => 'PT Maspion',
        'address' => 'Sawo Tratap, Jl. Raya Taman Asri, Dusun Sawo, Sawotratap, Sidoarjo, Kabupaten Sidoarjo, Jawa Timur 61256',
        'phone' => '(031) 8531531',
        'email' => 'marketing@logamjawa.com',
        'logo' => storage_path('app/public/PT_MASPION_9f405975fa.webp'),
        'brand_red' => 'E31E24',
        'brand_deep' => '9E1022',
        'brand_tint' => 'FCEBEC',
    ],

];
