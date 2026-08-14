<?php

use App\Models\Member;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::statement('ALTER TABLE members MODIFY phone_number VARCHAR(255) NULL');

        Member::query()
            ->whereNotNull('phone_number')
            ->where(function ($query) {
                $query->whereNotNull('parent_id')
                    ->orWhere(function ($guardian) {
                        $guardian->whereNotNull('guardian_name')
                            ->where('guardian_name', '!=', '');
                    })
                    ->orWhere(function ($childAge) {
                        $childAge->whereNotNull('date_of_birth')
                            ->whereRaw('TIMESTAMPDIFF(YEAR, date_of_birth, CURDATE()) <= ?', [Member::MAX_CHILD_AGE]);
                    });
            })
            ->update(['phone_number' => null]);
    }

    public function down(): void
    {
        DB::table('members')
            ->whereNull('phone_number')
            ->update(['phone_number' => '']);

        DB::statement('ALTER TABLE members MODIFY phone_number VARCHAR(255) NOT NULL');
    }
};
