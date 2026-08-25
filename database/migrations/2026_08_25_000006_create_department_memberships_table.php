<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('department_memberships', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('department_id')->constrained()->cascadeOnDelete();
            $table->string('access_level', 20)->default('member');
            $table->timestamps();

            $table->unique(['user_id', 'department_id']);
            $table->index(['department_id', 'access_level']);
        });

        DB::table('users')
            ->whereIn('role', ['admin', 'manager', 'agent'])
            ->whereNotNull('department_id')
            ->orderBy('id')
            ->get(['id', 'role', 'department_id'])
            ->each(function ($user): void {
                DB::table('department_memberships')->insertOrIgnore([
                    'user_id' => $user->id,
                    'department_id' => $user->department_id,
                    'access_level' => $user->role === 'manager' ? 'manager' : 'member',
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            });
    }

    public function down(): void
    {
        Schema::dropIfExists('department_memberships');
    }
};
