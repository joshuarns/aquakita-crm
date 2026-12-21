<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Avatar del widget subido como imagen (base64 en la BD, igual que el logo de la empresa).
     */
    public function up(): void
    {
        Schema::table('lead_forms', function (Blueprint $table) {
            $table->longText('launcher_avatar_image')->nullable()->after('launcher_avatar');
            $table->string('launcher_avatar_mime', 40)->nullable()->after('launcher_avatar_image');
        });
    }

    public function down(): void
    {
        Schema::table('lead_forms', function (Blueprint $table) {
            $table->dropColumn(['launcher_avatar_image', 'launcher_avatar_mime']);
        });
    }
};
