<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        if (!Schema::hasColumn('parents', 'emergency_contact')) {
            Schema::table('parents', function (Blueprint $table) {
                $table->string('emergency_contact', 30)->nullable();
            });
        }

        if (Schema::hasColumn('parent_profiles', 'emergency_contact')) {
            $columns = ['id', 'parent_id', 'user_id', 'emergency_contact'];
            if (Schema::hasColumn('parent_profiles', 'emergency_phone')) {
                $columns[] = 'emergency_phone';
            }
            DB::table('parent_profiles')->select($columns)->chunkByIdDesc(250, function ($profiles) {
                foreach ($profiles as $profile) {
                    $contact = trim((string) $profile->emergency_contact);
                    if ($contact === '') {
                        $contact = trim((string) ($profile->emergency_phone ?? ''));
                    }
                    if ($contact === '') {
                        continue;
                    }
                    $parents = DB::table('parents');
                    if ($profile->parent_id) {
                        $parents->where('id', $profile->parent_id);
                        if ($profile->user_id) {
                            $parents->where(fn ($q) => $q->whereNull('login_user_id')
                                ->orWhere('login_user_id', $profile->user_id));
                        }
                    } elseif ($profile->user_id) {
                        $parents->where('login_user_id', $profile->user_id);
                        if ($parents->count() !== 1) {
                            continue;
                        }
                    } else {
                        continue;
                    }
                    $parents->whereNull('emergency_contact')->update(['emergency_contact' => $contact]);
                }
            });
        }

        if (Schema::hasColumn('parents', 'emergency_phone')) {
            DB::table('parents')->whereNull('emergency_contact')->whereNotNull('emergency_phone')
                ->update(['emergency_contact' => DB::raw('emergency_phone')]);
        }
    }

    public function down(): void
    {
        Schema::table('parents', function (Blueprint $table) {
            $table->dropColumn('emergency_contact');
        });
    }
};
