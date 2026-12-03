<?php

namespace App\Support;

use Closure;

/**
 * Membaca aturan validasi sebuah isian untuk menentukan apakah isian itu wajib diisi.
 * Tanda bintang merah di form mengikuti aturan yang sama dengan validasi di server.
 */
final class FieldRules
{
    /**
     * Wajib bila aturannya memuat `required` tanpa syarat. `required_if` dan sejenisnya dianggap
     * tidak wajib karena bergantung pada isian lain.
     *
     * @param  list<mixed>|Closure|string|null  $rules
     */
    public static function isRequired(array|Closure|string|null $rules): bool
    {
        if ($rules instanceof Closure || $rules === null) {
            return false;
        }

        $rules = is_string($rules) ? explode('|', $rules) : $rules;

        return in_array('required', $rules, true);
    }
}
