<?php

use App\Models\User;
use App\Support\UserPermissions;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            if (! Schema::hasColumn('users', 'permissions')) {
                $table->json('permissions')->nullable()->after('has_admin_access');
            }
        });

        User::query()
            ->where('role', 'secretary')
            ->whereNull('permissions')
            ->each(function (User $user) {
                $user->forceFill([
                    'permissions' => UserPermissions::defaultsForRole('secretary'),
                ])->save();
            });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            if (Schema::hasColumn('users', 'permissions')) {
                $table->dropColumn('permissions');
            }
        });
    }
};
