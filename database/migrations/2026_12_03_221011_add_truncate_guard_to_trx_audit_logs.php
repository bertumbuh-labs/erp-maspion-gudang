<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Trigger baris sudah menolak UPDATE dan DELETE; TRUNCATE tidak lewat trigger baris, jadi dijaga terpisah.
     * Pengosongan hanya lolos bila transaksi menyalakan app.allow_audit_truncate (dipakai master:reset --semua).
     */
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
            CREATE OR REPLACE FUNCTION trx_forbid_truncate() RETURNS trigger AS $$
            BEGIN
                IF current_setting('app.allow_audit_truncate', true) IS DISTINCT FROM 'on' THEN
                    RAISE EXCEPTION '% bersifat hanya-tambah: TRUNCATE tidak diizinkan', TG_TABLE_NAME;
                END IF;

                RETURN NULL;
            END;
            $$ LANGUAGE plpgsql
        SQL);

        DB::unprepared('CREATE TRIGGER trx_audit_logs_no_truncate BEFORE TRUNCATE ON trx_audit_logs FOR EACH STATEMENT EXECUTE FUNCTION trx_forbid_truncate()');
    }

    public function down(): void
    {
        DB::unprepared('DROP TRIGGER IF EXISTS trx_audit_logs_no_truncate ON trx_audit_logs');
        DB::unprepared('DROP FUNCTION IF EXISTS trx_forbid_truncate()');
    }
};
