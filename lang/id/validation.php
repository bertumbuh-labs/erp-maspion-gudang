<?php

return [
    'required' => ':Attribute wajib diisi.',
    'string' => ':Attribute harus berupa teks.',
    'max' => [
        'string' => ':Attribute maksimal :max karakter.',
    ],
    'min' => [
        'string' => ':Attribute minimal :min karakter.',
    ],
    'email' => ':Attribute harus berupa alamat email yang valid.',
    'unique' => ':Attribute sudah dipakai. Pilih yang lain.',
    'confirmed' => 'Konfirmasi :attribute tidak sama.',
    'different' => ':Attribute baru harus berbeda dari :other.',
    'exists' => ':Attribute yang dipilih tidak valid.',
    'in' => ':Attribute yang dipilih tidak valid.',
    'regex' => 'Format :attribute tidak valid.',
    'current_password' => 'Password saat ini salah.',
    'password' => [
        'letters' => ':Attribute harus mengandung huruf.',
        'numbers' => ':Attribute harus mengandung angka.',
        'mixed' => ':Attribute harus mengandung huruf besar dan huruf kecil.',
        'symbols' => ':Attribute harus mengandung simbol.',
        'uncompromised' => ':Attribute pernah bocor di internet. Pilih yang lain.',
    ],

    'attributes' => [
        'name' => 'Nama',
        'username' => 'Username',
        'email' => 'Email',
        'password' => 'Password',
        'current_password' => 'Password saat ini',
        'new_password' => 'Password baru',
        'new_password_confirmation' => 'Konfirmasi password baru',
        'role' => 'Level',
        'warehouse_id' => 'Gudang',
        'form.name' => 'Nama',
        'form.username' => 'Username',
        'form.email' => 'Email',
        'form.role' => 'Level',
        'form.warehouse_id' => 'Gudang',
    ],
];
