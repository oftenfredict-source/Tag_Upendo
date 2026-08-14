<?php

use App\Models\Member;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    public function up(): void
    {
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
        // Phone numbers copied from parents cannot be restored reliably.
    }
};
