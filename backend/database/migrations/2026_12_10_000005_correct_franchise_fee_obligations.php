<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration {
    public function up(): void
    {
        DB::table('franchise_registration_fee_obligations')
            ->where('approved_amount_paise', 0)
            ->update(['base_fee_paise' => 5000000, 'gst_rate' => '18.00', 'gst_amount_paise' => 900000, 'total_amount_paise' => 5900000]);
    }

    public function down(): void
    {
        // Do not restore the obsolete fee after a correction has been applied.
    }
};
